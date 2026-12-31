<?php
/**
 * Menu: Laporan Bulanan Terstruktur (5 Bagian + Chart.js)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$pdo = get_pdo();
$month = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$startDate = $month . '-01';
$endDate = date('Y-m-t', strtotime($startDate));
$monthLabel = date('F Y', strtotime($startDate));

// ---------------------------------------------------------------------------
// 1. Jurnal Harian Bulan Terpilih + Saldo Awal & Saldo Akhir Bulan
// ---------------------------------------------------------------------------
$stmtOpening = $pdo->prepare(
    "SELECT COALESCE(SUM(debit - credit), 0) AS opening_balance
     FROM journal_entries
     WHERE entry_date < :start_date AND is_non_cash = 0"
);
$stmtOpening->execute([':start_date' => $startDate]);
$openingBalance = (float)$stmtOpening->fetchColumn();

$stmtJournal = $pdo->prepare(
    "SELECT j.*, a.code AS account_code, a.name AS account_name
     FROM journal_entries j
     INNER JOIN accounts a ON a.id = j.account_id
     WHERE j.entry_date BETWEEN :start_date AND :end_date
     ORDER BY j.entry_date ASC, j.id ASC"
);
$stmtJournal->execute([':start_date' => $startDate, ':end_date' => $endDate]);
$monthlyJournal = $stmtJournal->fetchAll();

$monthDebit = 0.0;
$monthCredit = 0.0;
foreach ($monthlyJournal as $mj) {
    if ((int)($mj['is_non_cash'] ?? 0) === 0) {
        $monthDebit += (float)$mj['debit'];
        $monthCredit += (float)$mj['credit'];
    }
}
$closingBalance = $openingBalance + $monthDebit - $monthCredit;

// ---------------------------------------------------------------------------
// 2. Laporan per Akun (Rek TAHUN 2026)
// ---------------------------------------------------------------------------
$stmtAcc = $pdo->prepare(
    "SELECT a.id, a.code, a.name, a.type, a.normal_balance,
            COALESCE(SUM(j.debit), 0) AS sum_debit,
            COALESCE(SUM(j.credit), 0) AS sum_credit
     FROM accounts a
     LEFT JOIN journal_entries j
       ON j.account_id = a.id AND j.entry_date BETWEEN :start_date AND :end_date
     WHERE a.is_active = 1
     GROUP BY a.id, a.code, a.name, a.type, a.normal_balance
     ORDER BY a.code ASC, a.id ASC"
);
$stmtAcc->execute([':start_date' => $startDate, ':end_date' => $endDate]);
$accountReport = $stmtAcc->fetchAll();

// ---------------------------------------------------------------------------
// 3. Laporan Laba Rugi Per Bulan
// ---------------------------------------------------------------------------
$revenueAccounts = ['Penjualan', 'Pendapatan Lain - Lain'];
$hppAccountNames = [
    'Biaya Produksi Jahit',
    'Biaya Produksi Bordir',
    'Biaya Produksi Sablon / Jersey / Kaos / Cetak Batik',
];
$opexAccountNames = [
    'Biaya Gaji', 'Biaya Wifi', 'Biaya Listrik', 'Biaya Admin', 'Biaya Iklan',
    'Biaya Operasional', 'Biaya Marketing', 'Biaya Belanja', 'Biaya Media',
    'Rapat Koordinasi', 'Infaq / Sponsorship / Donatur', 'Biaya Lain - Lain',
    'CASHBACK', 'POIN',
];

$revenueItems = [];
$hppItems = [];
$opexItems = [];
$totalRevenue = 0.0;
$totalHppJournal = 0.0;
$totalOpex = 0.0;

// Belanja Kain & Belanja Bahan dari jurnal (meski dicatat ke Biaya Belanja, pisahkan kategori Belanja Kain/Bahan untuk HPP)
$stmtBelanjaHpp = $pdo->prepare(
    "SELECT COALESCE(SUM(credit), 0) FROM journal_entries
     WHERE entry_date BETWEEN :start_date AND :end_date
       AND category IN ('Belanja Kain', 'Belanja Bahan')"
);
$stmtBelanjaHpp->execute([':start_date' => $startDate, ':end_date' => $endDate]);
$belanjaKainBahan = (float)$stmtBelanjaHpp->fetchColumn();

foreach ($accountReport as $ar) {
    $name = $ar['name'];
    $debit = (float)$ar['sum_debit'];
    $credit = (float)$ar['sum_credit'];

    if (in_array($name, $revenueAccounts, true)) {
        // Pada buku kas aplikasi ini, kas masuk Penjualan/Pendapatan dicatat di kolom Debit
        $val = $debit > 0 ? $debit : $credit;
        $revenueItems[] = ['name' => $name, 'amount' => $val];
        $totalRevenue += $val;
    } elseif (in_array($name, $hppAccountNames, true)) {
        $val = $credit;
        $hppItems[] = ['name' => $name, 'amount' => $val];
        $totalHppJournal += $val;
    } elseif (in_array($name, $opexAccountNames, true)) {
        $val = in_array($name, ['CASHBACK', 'POIN'], true) ? ($credit > 0 ? $credit : $debit) : $credit;
        // Hindari double count jika Belanja Kain/Bahan masuk ke Biaya Belanja
        if ($name === 'Biaya Belanja' && $belanjaKainBahan > 0) {
            $val = max(0.0, $credit - $belanjaKainBahan);
        }
        $opexItems[] = ['name' => $name, 'amount' => $val];
        $totalOpex += $val;
    }
}

if ($belanjaKainBahan > 0) {
    array_unshift($hppItems, ['name' => 'Belanja Kain & Belanja Bahan', 'amount' => $belanjaKainBahan]);
    $totalHppJournal += $belanjaKainBahan;
}

// ---------------------------------------------------------------------------
// 4. Laporan Penjualan Bulanan + Komposisi HPP Order
// ---------------------------------------------------------------------------
$orderTypesExpr = db_is_pgsql()
    ? "STRING_AGG(DISTINCT it.product_name, ', ')"
    : "GROUP_CONCAT(DISTINCT it.product_name ORDER BY it.id ASC SEPARATOR ', ')";

$stmtSales = $pdo->prepare(
    "SELECT
        i.*,
        COALESCE(SUM(it.total_qty), 0) AS total_pcs,
        {$orderTypesExpr} AS order_types,
        (SELECT COALESCE(SUM(p.amount), 0) FROM invoice_payments p WHERE p.invoice_id = i.id AND p.payment_type = 'DP') AS dp_amount,
        COALESCE(MAX(h.belanja_amount), 0) AS hpp_belanja,
        COALESCE(MAX(h.jahit_amount), 0) AS hpp_jahit,
        COALESCE(MAX(h.bordir_amount), 0) AS hpp_bordir,
        COALESCE(MAX(h.jersey_amount), 0) AS hpp_jersey
     FROM invoices i
     LEFT JOIN invoice_items it ON it.invoice_id = i.id
     LEFT JOIN order_hpp_costs h ON h.invoice_id = i.id
     WHERE i.invoice_date BETWEEN :start_date AND :end_date
     GROUP BY i.id
     ORDER BY i.invoice_date ASC, i.id ASC"
);
$stmtSales->execute([':start_date' => $startDate, ':end_date' => $endDate]);
$salesRows = $stmtSales->fetchAll();

$salesTotal = 0.0;
$hppBelanjaTotal = 0.0;
$hppJahitTotal = 0.0;
$hppBordirTotal = 0.0;
$hppJerseyTotal = 0.0;

// Data harian untuk grafik
$daysInMonth = (int)date('t', strtotime($startDate));
$dailyLabels = [];
$dailySalesMap = [];
for ($d = 1; $d <= $daysInMonth; $d++) {
    $dStr = sprintf('%s-%02d', $month, $d);
    $dailyLabels[] = (string)$d;
    $dailySalesMap[$dStr] = 0.0;
}

foreach ($salesRows as &$sr) {
    $gt = (float)$sr['grand_total'];
    $salesTotal += $gt;
    if (isset($dailySalesMap[$sr['invoice_date']])) {
        $dailySalesMap[$sr['invoice_date']] += $gt;
    }
    $hppBelanjaTotal += (float)$sr['hpp_belanja'];
    $hppJahitTotal   += (float)$sr['hpp_jahit'];
    $hppBordirTotal  += (float)$sr['hpp_bordir'];
    $hppJerseyTotal  += (float)$sr['hpp_jersey'];

    $pcs = (int)$sr['total_pcs'];
    $sr['_pcs'] = $pcs;
    $sr['_avg_price'] = $pcs > 0 ? ($gt / $pcs) : 0.0;
    $sr['_hpp_total'] = (float)$sr['hpp_belanja'] + (float)$sr['hpp_jahit'] + (float)$sr['hpp_bordir'] + (float)$sr['hpp_jersey'];
}
unset($sr);

$totalHppOrder = $hppBelanjaTotal + $hppJahitTotal + $hppBordirTotal + $hppJerseyTotal;
$effectiveHpp = $totalHppJournal > 0 ? $totalHppJournal : $totalHppOrder;
$netProfit = $totalRevenue - $effectiveHpp - $totalOpex;

$chartPayload = [
    'dailyLabels' => $dailyLabels,
    'dailySales'  => array_values($dailySalesMap),
    'comparison'  => [
        'revenue'   => $totalRevenue,
        'hpp'       => $effectiveHpp,
        'opex'      => $totalOpex,
        'netProfit' => $netProfit,
    ],
    'hppBreakdown' => [
        'belanja' => $hppBelanjaTotal > 0 ? $hppBelanjaTotal : $belanjaKainBahan,
        'jahit'   => $hppJahitTotal,
        'bordir'  => $hppBordirTotal,
        'jersey'  => $hppJerseyTotal,
    ],
];

$pageTitle = 'Laporan Bulanan';
$activePage = 'report_monthly';
require __DIR__ . '/../includes/header.php';
?>

<form method="get" class="filter-bar">
    <div class="form-group">
        <label class="form-label" for="monthInput">Periode Bulan</label>
        <input type="month" name="month" id="monthInput" class="form-control" value="<?= e($month) ?>">
    </div>
    <button type="submit" class="btn btn-primary">Tampilkan Laporan</button>
    <button type="button" onclick="window.print()" class="btn btn-dark">Cetak Laporan</button>
    <a href="journal.php?mode=monthly&month=<?= e($month) ?>&export=csv" class="btn btn-outline">Export Jurnal CSV</a>
</form>

<!-- 5. Grafik Penjualan & Laporan Bulanan -->
<div class="card card-strict">
    <div class="card-header card-header-dark">
        <h2 class="card-title">5. Grafik Penjualan &amp; Laporan Bulanan (<?= e($monthLabel) ?>)</h2>
    </div>
    <div class="card-body">
        <div class="form-grid">
            <div class="col-6">
                <h3 style="margin:0 0 10px;font-size:14px;">Tren Penjualan Harian (1 Bulan)</h3>
                <div style="height:260px;"><canvas id="chartDailySales"></canvas></div>
            </div>
            <div class="col-3">
                <h3 style="margin:0 0 10px;font-size:14px;">Penjualan vs HPP &amp; Laba Rugi</h3>
                <div style="height:260px;"><canvas id="chartSalesVsHpp"></canvas></div>
            </div>
            <div class="col-3">
                <h3 style="margin:0 0 10px;font-size:14px;">Komposisi HPP Produksi</h3>
                <div style="height:260px;"><canvas id="chartHppComposition"></canvas></div>
            </div>
        </div>
    </div>
</div>

<!-- 3. Laporan Laba Rugi Per Bulan -->
<div class="card card-strict">
    <div class="card-header card-header-dark">
        <h2 class="card-title">3. Laporan Laba Rugi Per Bulan &mdash; <?= e($monthLabel) ?></h2>
    </div>
    <div class="card-body">
        <div class="two-col-layout">
            <div>
                <table class="table">
                    <thead>
                    <tr><th colspan="2">Pendapatan</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($revenueItems as $ri): ?>
                        <tr>
                            <td><?= e($ri['name']) ?></td>
                            <td class="num"><?= e(format_rupiah($ri['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="row-highlight">
                        <td><strong>Total Pendapatan</strong></td>
                        <td class="num"><strong><?= e(format_rupiah($totalRevenue)) ?></strong></td>
                    </tr>
                    </tbody>
                </table>

                <table class="table" style="margin-top:16px;">
                    <thead>
                    <tr><th colspan="2">HPP / Biaya Produksi</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($hppItems as $hi): ?>
                        <tr>
                            <td><?= e($hi['name']) ?></td>
                            <td class="num"><?= e(format_rupiah($hi['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="row-highlight">
                        <td><strong>Total HPP Produksi</strong></td>
                        <td class="num"><strong><?= e(format_rupiah($effectiveHpp)) ?></strong></td>
                    </tr>
                    </tbody>
                </table>
            </div>

            <div>
                <table class="table">
                    <thead>
                    <tr><th colspan="2">Beban Operasional</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($opexItems as $oi): ?>
                        <tr>
                            <td><?= e($oi['name']) ?></td>
                            <td class="num"><?= e(format_rupiah($oi['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="row-highlight">
                        <td><strong>Total Beban Operasional</strong></td>
                        <td class="num"><strong><?= e(format_rupiah($totalOpex)) ?></strong></td>
                    </tr>
                    </tbody>
                </table>

                <div class="summary-box" style="margin-top:16px;">
                    <div class="summary-row">
                        <span>Total Pendapatan</span>
                        <strong><?= e(format_rupiah($totalRevenue)) ?></strong>
                    </div>
                    <div class="summary-row">
                        <span>Total HPP Produksi</span>
                        <strong>&minus; <?= e(format_rupiah($effectiveHpp)) ?></strong>
                    </div>
                    <div class="summary-row">
                        <span>Total Beban Operasional</span>
                        <strong>&minus; <?= e(format_rupiah($totalOpex)) ?></strong>
                    </div>
                    <div class="summary-row total">
                        <span>Laba / Rugi Bersih Bulanan</span>
                        <span><?= e(format_rupiah($netProfit)) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2. Laporan per Akun -->
<div class="card card-strict">
    <div class="card-header card-header-dark">
        <h2 class="card-title">2. Laporan Per Akun (Rek TAHUN 2026) &mdash; <?= e($monthLabel) ?></h2>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
            <tr>
                <th>Kode</th>
                <th>Nama Rekening</th>
                <th>Tipe</th>
                <th class="num">Total Debit</th>
                <th class="num">Total Kredit</th>
                <th class="num">Saldo Mutasi</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($accountReport as $ar): ?>
                <?php $saldoMutasi = (float)$ar['sum_debit'] - (float)$ar['sum_credit']; ?>
                <tr>
                    <td><strong><?= e($ar['code']) ?></strong></td>
                    <td><?= e($ar['name']) ?></td>
                    <td><?= e(strtoupper($ar['type'])) ?></td>
                    <td class="num"><?= e(format_rupiah($ar['sum_debit'])) ?></td>
                    <td class="num"><?= e(format_rupiah($ar['sum_credit'])) ?></td>
                    <td class="num"><strong><?= e(format_rupiah($saldoMutasi)) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- 1. Jurnal Harian dalam Bulan Terpilih -->
<div class="card card-strict">
    <div class="card-header card-header-dark">
        <h2 class="card-title">1. Jurnal Harian Bulan <?= e($monthLabel) ?></h2>
        <span class="badge badge-dp">Saldo Awal: <?= e(format_rupiah($openingBalance)) ?> &bull; Saldo Akhir: <?= e(format_rupiah($closingBalance)) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
            <tr>
                <th>Tanggal</th>
                <th>Ref</th>
                <th>Rekening</th>
                <th>Uraian</th>
                <th class="num">Debit</th>
                <th class="num">Kredit</th>
                <th class="num">Saldo Berjalan</th>
            </tr>
            </thead>
            <tbody>
            <tr class="row-highlight">
                <td colspan="6"><strong>Saldo Awal Bulan (Sebelum <?= e(date('d/m/Y', strtotime($startDate))) ?>)</strong></td>
                <td class="num"><strong><?= e(format_rupiah($openingBalance)) ?></strong></td>
            </tr>
            <?php if (!$monthlyJournal): ?>
                <tr><td colspan="7" class="text-center">Belum ada mutasi jurnal pada bulan ini.</td></tr>
            <?php else: ?>
                <?php $running = $openingBalance; ?>
                <?php foreach ($monthlyJournal as $mj): ?>
                    <?php $running += ((float)$mj['debit'] - (float)$mj['credit']); ?>
                    <tr>
                        <td><?= e(date('d/m/Y', strtotime($mj['entry_date']))) ?></td>
                        <td><?= e($mj['ref_no'] ?: '-') ?></td>
                        <td><strong><?= e($mj['account_code']) ?></strong> &mdash; <?= e($mj['account_name']) ?></td>
                        <td><?= e($mj['description']) ?></td>
                        <td class="num"><?= (float)$mj['debit'] > 0 ? e(format_rupiah($mj['debit'])) : '-' ?></td>
                        <td class="num"><?= (float)$mj['credit'] > 0 ? e(format_rupiah($mj['credit'])) : '-' ?></td>
                        <td class="num"><strong><?= e(format_rupiah($running)) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            <tr class="row-highlight">
                <td colspan="4"><strong>Total Mutasi &amp; Saldo Akhir Bulan</strong></td>
                <td class="num"><strong><?= e(format_rupiah($monthDebit)) ?></strong></td>
                <td class="num"><strong><?= e(format_rupiah($monthCredit)) ?></strong></td>
                <td class="num"><strong><?= e(format_rupiah($closingBalance)) ?></strong></td>
            </tr>
            </tbody>
        </table>
    </div>
</div>

<!-- 4. Laporan Penjualan Bulanan -->
<div class="card card-strict">
    <div class="card-header card-header-dark">
        <h2 class="card-title">4. Laporan Penjualan Detail &mdash; <?= e($monthLabel) ?></h2>
        <a href="sales_report.php?start_date=<?= e($startDate) ?>&end_date=<?= e($endDate) ?>" class="btn btn-primary btn-sm">Kelola HPP &amp; Detail</a>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
            <tr>
                <th>Customer</th>
                <th>Instansi</th>
                <th>Jenis Pesanan</th>
                <th class="num">Pcs</th>
                <th class="num">Harga/Pcs</th>
                <th class="num">Total Penjualan</th>
                <th>Tgl DP</th>
                <th class="num">DP</th>
                <th class="num">HPP (Blj/Jht/Brd/Jrs)</th>
                <th>Tgl Pelunasan</th>
                <th class="num">Total Pelunasan</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$salesRows): ?>
                <tr><td colspan="11" class="text-center">Belum ada pesanan pada bulan ini.</td></tr>
            <?php else: ?>
                <?php foreach ($salesRows as $sr): ?>
                    <tr>
                        <td><strong><?= e($sr['customer_name']) ?></strong></td>
                        <td><?= e($sr['institution_name'] ?: '-') ?></td>
                        <td><?= e($sr['order_types'] ?: $sr['category']) ?></td>
                        <td class="num"><?= (int)$sr['_pcs'] ?></td>
                        <td class="num"><?= e(format_rupiah($sr['_avg_price'])) ?></td>
                        <td class="num"><strong><?= e(format_rupiah($sr['grand_total'])) ?></strong></td>
                        <td><?= $sr['dp_date'] ? e(date('d/m/Y', strtotime($sr['dp_date']))) : '-' ?></td>
                        <td class="num"><?= e(format_rupiah($sr['dp_amount'])) ?></td>
                        <td class="num">
                            <strong><?= e(format_rupiah($sr['_hpp_total'])) ?></strong><br>
                            <small>
                                <?= e(format_rupiah($sr['hpp_belanja'])) ?> /
                                <?= e(format_rupiah($sr['hpp_jahit'])) ?> /
                                <?= e(format_rupiah($sr['hpp_bordir'])) ?> /
                                <?= e(format_rupiah($sr['hpp_jersey'])) ?>
                            </small>
                        </td>
                        <td><?= $sr['settlement_date'] ? e(date('d/m/Y', strtotime($sr['settlement_date']))) : '-' ?></td>
                        <td class="num"><?= e(format_rupiah($sr['settled_amount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script id="monthlyChartData" type="application/json"><?= json_encode($chartPayload, JSON_UNESCAPED_UNICODE) ?></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="../assets/js/charts.js?v=2"></script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
