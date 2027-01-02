<?php
/**
 * Menu: Jurnal Harian (Laporan Transaksi Harian & Daftar Nota Terhubung)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$pdo = get_pdo();
$accounts = get_accounts($pdo);

$tab = ($_GET['tab'] ?? 'transaksi') === 'nota' ? 'nota' : 'transaksi';
$date = trim((string)($_GET['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}
$accountId = (int)($_GET['account_id'] ?? 0);
$paymentMethod = trim((string)($_GET['payment_method'] ?? 'ALL'));

// Query Laporan Transaksi Harian
$where = ['j.entry_date = :entry_date'];
$params = [':entry_date' => $date];

if ($accountId > 0) {
    $where[] = 'j.account_id = :account_id';
    $params[':account_id'] = $accountId;
}
if ($paymentMethod !== 'ALL' && $paymentMethod !== '') {
    if ($paymentMethod === 'Tunai') {
        $where[] = "j.payment_method IN ('Tunai', 'Cash')";
    } else {
        $where[] = 'j.payment_method = :payment_method';
        $params[':payment_method'] = $paymentMethod;
    }
}

$sqlTx = "SELECT j.*, a.code AS account_code, a.name AS account_name, i.invoice_no
          FROM journal_entries j
          INNER JOIN accounts a ON a.id = j.account_id
          LEFT JOIN invoices i ON i.id = j.invoice_id
          WHERE " . implode(' AND ', $where) . "
          ORDER BY j.id ASC";
$stmtTx = $pdo->prepare($sqlTx);
$stmtTx->execute($params);
$transactions = $stmtTx->fetchAll();

// Export CSV Transaksi Harian
if (($_GET['export'] ?? '') === 'csv') {
    $filename = 'jurnal-harian-' . $date . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Tanggal', 'No. Invoice / Ref', 'Kode Rek', 'Nama Rekening', 'Kategori', 'Uraian', 'Metode', 'Debit (Masuk)', 'Kredit (Keluar)', 'Saldo Berjalan']);
    $running = 0.0;
    foreach ($transactions as $row) {
        $running += ((float)$row['debit'] - (float)$row['credit']);
        fputcsv($out, [
            $row['entry_date'],
            $row['invoice_no'] ?: ($row['ref_no'] ?? ''),
            $row['account_code'],
            $row['account_name'],
            $row['category'],
            $row['description'],
            $row['payment_method'],
            (float)$row['debit'],
            (float)$row['credit'],
            $running,
        ]);
    }
    fclose($out);
    exit;
}

$totalIn = 0.0;
$totalOut = 0.0;
foreach ($transactions as $tx) {
    $totalIn += (float)$tx['debit'];
    $totalOut += (float)$tx['credit'];
}
$netDay = $totalIn - $totalOut;

// Query Nota yang terhubung ke transaksi harian (dibuat pada tanggal tsb ATAU ada pembayaran/jurnal pada tanggal tsb)
$stmtInvoices = $pdo->prepare(
    "SELECT DISTINCT i.*
     FROM invoices i
     LEFT JOIN invoice_payments p ON p.invoice_id = i.id AND p.payment_date = :p_date
     LEFT JOIN journal_entries j ON j.invoice_id = i.id AND j.entry_date = :j_date
     WHERE i.invoice_date = :i_date OR p.id IS NOT NULL OR j.id IS NOT NULL
     ORDER BY i.id DESC"
);
$stmtInvoices->execute([
    ':p_date' => $date,
    ':j_date' => $date,
    ':i_date' => $date,
]);
$dailyInvoices = $stmtInvoices->fetchAll();

$pageTitle = 'Jurnal Harian';
$activePage = 'journal_daily';
require __DIR__ . '/../includes/header.php';
?>

<form method="get" class="filter-bar">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="form-group">
        <label class="form-label" for="dateInput">Tanggal Harian</label>
        <input type="date" name="date" id="dateInput" class="form-control" value="<?= e($date) ?>">
    </div>
    <div class="form-group">
        <label class="form-label" for="accountSelect">Akun Rek (TAHUN 2026)</label>
        <select name="account_id" id="accountSelect" class="form-control">
            <option value="0">Semua Rekening</option>
            <?php foreach ($accounts as $acc): ?>
                <option value="<?= (int)$acc['id'] ?>" <?= $accountId === (int)$acc['id'] ? 'selected' : '' ?>>
                    <?= e($acc['code'] . ' - ' . $acc['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label class="form-label" for="pmSelect">Metode Bayar</label>
        <select name="payment_method" id="pmSelect" class="form-control">
            <option value="ALL" <?= $paymentMethod === 'ALL' ? 'selected' : '' ?>>Semua Metode</option>
            <option value="Tunai" <?= $paymentMethod === 'Tunai' ? 'selected' : '' ?>>Cash / Tunai</option>
            <option value="Transfer Bank" <?= $paymentMethod === 'Transfer Bank' ? 'selected' : '' ?>>Transfer Bank</option>
            <option value="QRIS" <?= $paymentMethod === 'QRIS' ? 'selected' : '' ?>>QRIS</option>
        </select>
    </div>
    <button type="submit" class="btn btn-primary">Terapkan</button>
    <a href="journal_daily.php?<?= e(http_build_query(['tab' => $tab, 'date' => $date, 'account_id' => $accountId, 'payment_method' => $paymentMethod, 'export' => 'csv'])) ?>"
       class="btn btn-dark">Export CSV</a>
</form>

<div class="kpi-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));">
    <div class="kpi-card">
        <div class="kpi-label">Total Masuk Harian (Debit)</div>
        <div class="kpi-value"><?= e(format_rupiah($totalIn)) ?></div>
        <div class="kpi-sub"><?= e(date('d M Y', strtotime($date))) ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Total Keluar Harian (Kredit)</div>
        <div class="kpi-value"><?= e(format_rupiah($totalOut)) ?></div>
        <div class="kpi-sub"><?= e(date('d M Y', strtotime($date))) ?></div>
    </div>
    <div class="kpi-card kpi-highlight">
        <div class="kpi-label">Saldo Bersih Hari Ini</div>
        <div class="kpi-value"><?= e(format_rupiah($netDay)) ?></div>
        <div class="kpi-sub"><?= count($transactions) ?> mutasi &bull; <?= count($dailyInvoices) ?> nota terhubung</div>
    </div>
</div>

<!-- Tab Navigation -->
<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap;">
    <a href="journal_daily.php?<?= e(http_build_query(['tab' => 'transaksi', 'date' => $date, 'account_id' => $accountId, 'payment_method' => $paymentMethod])) ?>"
       class="btn <?= $tab === 'transaksi' ? 'btn-primary' : 'btn-outline' ?>">
        Laporan Transaksi Harian (<?= count($transactions) ?>)
    </a>
    <a href="journal_daily.php?<?= e(http_build_query(['tab' => 'nota', 'date' => $date, 'account_id' => $accountId, 'payment_method' => $paymentMethod])) ?>"
       class="btn <?= $tab === 'nota' ? 'btn-primary' : 'btn-outline' ?>">
        Nota Terhubung Hari Ini (<?= count($dailyInvoices) ?>)
    </a>
    <a href="invoice_create.php" class="btn btn-dark" style="margin-left:auto;">+ Buat Nota Baru</a>
</div>

<?php if ($tab === 'transaksi'): ?>
    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Laporan Transaksi Harian &mdash; <?= e(date('d M Y', strtotime($date))) ?></h2>
            <a href="journal.php#form-jurnal" class="btn btn-primary btn-sm">+ Catat Transaksi</a>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>Ref / No. Invoice</th>
                    <th>Rekening (Rek 2026)</th>
                    <th>Kategori</th>
                    <th>Uraian</th>
                    <th>Metode</th>
                    <th class="num">Debit (Masuk)</th>
                    <th class="num">Kredit (Keluar)</th>
                    <th class="num">Saldo Berjalan</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$transactions): ?>
                    <tr>
                        <td colspan="8" class="text-center">Belum ada transaksi harian pada tanggal <?= e(date('d/m/Y', strtotime($date))) ?>.</td>
                    </tr>
                <?php else: ?>
                    <?php $running = 0.0; ?>
                    <?php foreach ($transactions as $row): ?>
                        <?php $running += ((float)$row['debit'] - (float)$row['credit']); ?>
                        <tr>
                            <td>
                                <?php if (!empty($row['receipt_image'])): ?>
                                    <button type="button" class="btn btn-outline btn-sm view-receipt-btn"
                                            data-img="<?= e($row['receipt_image']) ?>">Lihat Nota</button>
                                <?php elseif (!empty($row['invoice_id']) && !empty($row['invoice_no'])): ?>
                                    <a href="invoice_print.php?id=<?= (int)$row['invoice_id'] ?>" target="_blank" style="text-decoration:underline;font-weight:700;">
                                        <?= e($row['invoice_no']) ?>
                                    </a>
                                <?php else: ?>
                                    <?= e($row['ref_no'] ?: '-') ?>
                                <?php endif; ?>
                            </td>
                            <td><strong><?= e($row['account_code']) ?></strong> &mdash; <?= e($row['account_name']) ?></td>
                            <td><?= e($row['category']) ?></td>
                            <td><?= e($row['description']) ?></td>
                            <td><?= e($row['payment_method']) ?></td>
                            <td class="num"><?= (float)$row['debit'] > 0 ? e(format_rupiah($row['debit'])) : '-' ?></td>
                            <td class="num"><?= (float)$row['credit'] > 0 ? e(format_rupiah($row['credit'])) : '-' ?></td>
                            <td class="num"><strong><?= e(format_rupiah($running)) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Daftar Nota Terhubung Tanggal <?= e(date('d M Y', strtotime($date))) ?></h2>
            <a href="invoice_create.php" class="btn btn-primary btn-sm">+ Buat Nota Baru</a>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>No. Invoice</th>
                    <th>Pelanggan / Instansi</th>
                    <th class="text-center">Status</th>
                    <th class="num">Total Nota</th>
                    <th class="num">Sudah Dibayar</th>
                    <th class="num">Sisa Kekurangan</th>
                    <th class="text-center">Aksi Cepat</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$dailyInvoices): ?>
                    <tr>
                        <td colspan="7" class="text-center">Tidak ada nota yang dibuat atau dibayar pada tanggal ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($dailyInvoices as $inv): ?>
                        <tr class="<?= $inv['status'] !== 'Lunas' ? 'row-highlight' : '' ?>">
                            <td>
                                <strong><?= e($inv['invoice_no']) ?></strong><br>
                                <small><?= e(date('d/m/Y', strtotime($inv['invoice_date']))) ?></small>
                            </td>
                            <td>
                                <strong><?= e($inv['customer_name']) ?></strong>
                                <?php if (!empty($inv['institution_name'])): ?>
                                    <br><small><?= e($inv['institution_name']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="badge <?= e(status_badge_class($inv['status'])) ?>"><?= e($inv['status']) ?></span>
                            </td>
                            <td class="num"><?= e(format_rupiah($inv['grand_total'])) ?></td>
                            <td class="num"><?= e(format_rupiah($inv['paid_amount'])) ?></td>
                            <td class="num"><strong><?= e(format_rupiah($inv['remaining_amount'])) ?></strong></td>
                            <td class="text-center" style="white-space:nowrap;">
                                <a href="invoice_print.php?id=<?= (int)$inv['id'] ?>" target="_blank" class="btn btn-outline btn-sm">Cetak Nota</a>
                                <?php if ((float)$inv['remaining_amount'] > 0): ?>
                                    <a href="invoice_pay.php?id=<?= (int)$inv['id'] ?>" class="btn btn-primary btn-sm">Input Pelunasan</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
