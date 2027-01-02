<?php
/**
 * Dashboard Keuangan & Operasional - Kahfi Konveksi
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$pdo = get_pdo();
$filter = get_date_filter($_GET, 'j.entry_date');

// Ringkasan Kas (Debit, Kredit, Saldo Bersih) sesuai periode filter
$stmtSum = $pdo->prepare(
    "SELECT
        COALESCE(SUM(j.debit), 0) AS total_debit,
        COALESCE(SUM(j.credit), 0) AS total_credit
     FROM journal_entries j
     WHERE {$filter['sql']}"
);
$stmtSum->execute($filter['params']);
$cashSummary = $stmtSum->fetch() ?: ['total_debit' => 0, 'total_credit' => 0];
$totalDebit = (float)$cashSummary['total_debit'];
$totalCredit = (float)$cashSummary['total_credit'];
$netBalance = $totalDebit - $totalCredit;

// Total Piutang Aktif (semua nota berstatus DP / Cicilan)
$stmtPiutang = $pdo->query(
    "SELECT COUNT(*) AS cnt, COALESCE(SUM(remaining_amount), 0) AS total_remaining
     FROM invoices
     WHERE status IN ('DP', 'Cicilan') AND remaining_amount > 0"
);
$piutangSummary = $stmtPiutang->fetch() ?: ['cnt' => 0, 'total_remaining' => 0];

// Breakdown per Rek pada periode aktif
$stmtRek = $pdo->prepare(
    "SELECT a.code, a.name,
            COALESCE(SUM(j.debit), 0) AS sum_debit,
            COALESCE(SUM(j.credit), 0) AS sum_credit
     FROM journal_entries j
     INNER JOIN accounts a ON a.id = j.account_id
     WHERE {$filter['sql']}
     GROUP BY a.id, a.code, a.name
     ORDER BY (COALESCE(SUM(j.debit), 0) + COALESCE(SUM(j.credit), 0)) DESC"
);
$stmtRek->execute($filter['params']);
$rekBreakdown = $stmtRek->fetchAll();

// Daftar Piutang Aktif Terbaru
$activeReceivables = $pdo->query(
    "SELECT id, invoice_no, invoice_date, customer_name, grand_total, paid_amount, remaining_amount, status
     FROM invoices
     WHERE status IN ('DP', 'Cicilan') AND remaining_amount > 0
     ORDER BY invoice_date DESC, id DESC
     LIMIT 10"
)->fetchAll();

// Data Grafik Dashboard: Arus Kas Harian pada bulan aktif + Distribusi Status Nota
$chartMonth = $filter['month'];
$chartStart = $chartMonth . '-01';
$chartEnd = date('Y-m-t', strtotime($chartStart));
$daysInChartMonth = (int)date('t', strtotime($chartStart));

$stmtDailyCash = $pdo->prepare(
    "SELECT entry_date,
            COALESCE(SUM(debit), 0) AS sum_debit,
            COALESCE(SUM(credit), 0) AS sum_credit
     FROM journal_entries
     WHERE entry_date BETWEEN :start_date AND :end_date
     GROUP BY entry_date
     ORDER BY entry_date ASC"
);
$stmtDailyCash->execute([':start_date' => $chartStart, ':end_date' => $chartEnd]);
$dailyCashRows = $stmtDailyCash->fetchAll();

$cashMap = [];
foreach ($dailyCashRows as $dcr) {
    $cashMap[$dcr['entry_date']] = [
        'debit'  => (float)$dcr['sum_debit'],
        'credit' => (float)$dcr['sum_credit'],
    ];
}

$dashLabels = [];
$dashDebits = [];
$dashCredits = [];
for ($d = 1; $d <= $daysInChartMonth; $d++) {
    $dKey = sprintf('%s-%02d', $chartMonth, $d);
    $dashLabels[] = (string)$d;
    $dashDebits[] = $cashMap[$dKey]['debit'] ?? 0.0;
    $dashCredits[] = $cashMap[$dKey]['credit'] ?? 0.0;
}

$statusCounts = ['Lunas' => 0, 'DP' => 0, 'Cicilan' => 0];
$statusRows = $pdo->query("SELECT status, COUNT(*) AS cnt FROM invoices GROUP BY status")->fetchAll();
foreach ($statusRows as $sr) {
    if (isset($statusCounts[$sr['status']])) {
        $statusCounts[$sr['status']] = (int)$sr['cnt'];
    }
}

$dashChartPayload = [
    'labels'       => $dashLabels,
    'debits'       => $dashDebits,
    'credits'      => $dashCredits,
    'statusCounts' => $statusCounts,
];

$pageTitle = 'Dashboard Keuangan';
$activePage = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<form method="get" class="filter-bar">
    <div class="form-group">
        <label class="form-label" for="modeSelect">Mode Laporan</label>
        <select name="mode" id="modeSelect" class="form-control" onchange="this.form.submit()">
            <option value="daily" <?= $filter['mode'] === 'daily' ? 'selected' : '' ?>>Laporan Harian</option>
            <option value="monthly" <?= $filter['mode'] === 'monthly' ? 'selected' : '' ?>>Rekap Bulanan</option>
        </select>
    </div>

    <?php if ($filter['mode'] === 'daily'): ?>
        <div class="form-group">
            <label class="form-label" for="dateInput">Tanggal</label>
            <input type="date" name="date" id="dateInput" class="form-control" value="<?= e($filter['date']) ?>">
        </div>
    <?php else: ?>
        <div class="form-group">
            <label class="form-label" for="monthInput">Bulan</label>
            <input type="month" name="month" id="monthInput" class="form-control" value="<?= e($filter['month']) ?>">
        </div>
    <?php endif; ?>

    <button type="submit" class="btn btn-primary">Terapkan Filter</button>
    <a href="journal.php?<?= e(http_build_query(['mode' => $filter['mode'], 'date' => $filter['date'], 'month' => $filter['month'], 'export' => 'csv'])) ?>"
       class="btn btn-outline">Export CSV Periode</a>
</form>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Total Debit (Kas Masuk)</div>
        <div class="kpi-value"><?= e(format_rupiah($totalDebit)) ?></div>
        <div class="kpi-sub"><?= e($filter['label']) ?></div>
    </div>

    <div class="kpi-card">
        <div class="kpi-label">Total Kredit (Kas Keluar)</div>
        <div class="kpi-value"><?= e(format_rupiah($totalCredit)) ?></div>
        <div class="kpi-sub"><?= e($filter['label']) ?></div>
    </div>

    <div class="kpi-card kpi-highlight">
        <div class="kpi-label">Saldo Bersih Periode</div>
        <div class="kpi-value"><?= e(format_rupiah($netBalance)) ?></div>
        <div class="kpi-sub">Selisih Debit &minus; Kredit</div>
    </div>

    <div class="kpi-card kpi-yellow">
        <div class="kpi-label">Piutang Aktif Nota</div>
        <div class="kpi-value"><?= e(format_rupiah($piutangSummary['total_remaining'])) ?></div>
        <div class="kpi-sub"><?= (int)$piutangSummary['cnt'] ?> nota belum lunas</div>
    </div>
</div>

<div class="two-col-layout" style="margin-bottom:20px;">
    <div class="card card-strict" style="margin-bottom:0;">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Grafik Arus Kas Harian (<?= e(date('F Y', strtotime($chartStart))) ?>)</h2>
            <a href="report_monthly.php?month=<?= e($chartMonth) ?>" class="btn btn-primary btn-sm">Laporan Bulanan</a>
        </div>
        <div class="card-body">
            <div style="height:260px;"><canvas id="dashCashflowChart"></canvas></div>
        </div>
    </div>

    <div class="card card-strict" style="margin-bottom:0;">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Komposisi Status Nota</h2>
            <a href="invoices.php" class="btn btn-outline btn-sm" style="background:#fff;">Daftar Nota</a>
        </div>
        <div class="card-body">
            <div style="height:260px;"><canvas id="dashStatusChart"></canvas></div>
        </div>
    </div>
</div>

<div class="two-col-layout">
    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Piutang Aktif Nota (DP &amp; Cicilan)</h2>
            <a href="invoices.php?status=DP" class="btn btn-primary btn-sm">Lihat Semua</a>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>No. Nota</th>
                    <th>Pelanggan</th>
                    <th>Status</th>
                    <th class="num">Sisa Bayar</th>
                    <th class="text-center">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$activeReceivables): ?>
                    <tr>
                        <td colspan="5" class="text-center">Tidak ada piutang aktif saat ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($activeReceivables as $inv): ?>
                        <tr class="row-highlight">
                            <td>
                                <strong><?= e($inv['invoice_no']) ?></strong><br>
                                <small><?= e(date('d/m/Y', strtotime($inv['invoice_date']))) ?></small>
                            </td>
                            <td><?= e($inv['customer_name']) ?></td>
                            <td><span class="badge <?= e(status_badge_class($inv['status'])) ?>"><?= e($inv['status']) ?></span></td>
                            <td class="num"><strong><?= e(format_rupiah($inv['remaining_amount'])) ?></strong></td>
                            <td class="text-center">
                                <a href="invoice_pay.php?id=<?= (int)$inv['id'] ?>" class="btn btn-primary btn-sm">Bayar</a>
                                <a href="invoice_print.php?id=<?= (int)$inv['id'] ?>" target="_blank" class="btn btn-outline btn-sm">Cetak</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Breakdown Per Rekening (<?= e($filter['label']) ?>)</h2>
            <a href="journal.php" class="btn btn-outline btn-sm">Buka Jurnal</a>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>Rekening (2026)</th>
                    <th class="num">Debit</th>
                    <th class="num">Kredit</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$rekBreakdown): ?>
                    <tr>
                        <td colspan="3" class="text-center">Belum ada transaksi pada periode ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rekBreakdown as $rek): ?>
                        <tr>
                            <td><strong><?= e($rek['code']) ?></strong> &mdash; <?= e($rek['name']) ?></td>
                            <td class="num"><?= e(format_rupiah($rek['sum_debit'])) ?></td>
                            <td class="num"><?= e(format_rupiah($rek['sum_credit'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script id="dashboardChartData" type="application/json"><?= json_encode($dashChartPayload, JSON_UNESCAPED_UNICODE) ?></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="../assets/js/charts.js?v=3"></script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
