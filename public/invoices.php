<?php
/**
 * Daftar Nota / Invoice & Filter Status (DP / Cicilan / Lunas)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$pdo = get_pdo();
$statusFilter = trim((string)($_GET['status'] ?? 'ALL'));
$search = trim((string)($_GET['q'] ?? ''));

$where = ['1=1'];
$params = [];

if (in_array($statusFilter, ['DP', 'Cicilan', 'Lunas'], true)) {
    $where[] = 'status = :status';
    $params[':status'] = $statusFilter;
}

if ($search !== '') {
    $where[] = '(invoice_no LIKE :q OR customer_name LIKE :q)';
    $params[':q'] = '%' . $search . '%';
}

$sql = "SELECT * FROM invoices WHERE " . implode(' AND ', $where) . " ORDER BY invoice_date DESC, id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$invoices = $stmt->fetchAll();

$pageTitle = 'Daftar Nota & Piutang';
$activePage = 'invoices';
require __DIR__ . '/../includes/header.php';
?>

<form method="get" class="filter-bar">
    <div class="form-group">
        <label class="form-label" for="statusFilter">Filter Status</label>
        <select name="status" id="statusFilter" class="form-control" onchange="this.form.submit()">
            <option value="ALL" <?= $statusFilter === 'ALL' ? 'selected' : '' ?>>Semua Status</option>
            <option value="DP" <?= $statusFilter === 'DP' ? 'selected' : '' ?>>DP</option>
            <option value="Cicilan" <?= $statusFilter === 'Cicilan' ? 'selected' : '' ?>>Cicilan</option>
            <option value="Lunas" <?= $statusFilter === 'Lunas' ? 'selected' : '' ?>>Lunas</option>
        </select>
    </div>
    <div class="form-group" style="min-width:240px;flex:1;">
        <label class="form-label" for="qInput">Cari No. Nota / Pelanggan</label>
        <input type="text" name="q" id="qInput" class="form-control" placeholder="KHF-2026... atau Nama" value="<?= e($search) ?>">
    </div>
    <button type="submit" class="btn btn-primary">Cari</button>
    <a href="invoice_create.php" class="btn btn-dark">+ Buat Nota Baru</a>
</form>

<div class="card card-strict">
    <div class="card-header card-header-dark">
        <h2 class="card-title">Daftar Nota / Invoice (<?= count($invoices) ?> data)</h2>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
            <tr>
                <th>No. Nota</th>
                <th>Tanggal</th>
                <th>Pelanggan</th>
                <th>Kategori</th>
                <th class="num">Grand Total</th>
                <th class="num">Sudah Dibayar</th>
                <th class="num">Sisa Kekurangan</th>
                <th>Sambungan (DP / Lunas)</th>
                <th class="text-center">Status</th>
                <th class="text-center">Aksi</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$invoices): ?>
                <tr>
                    <td colspan="10" class="text-center">Belum ada data nota yang sesuai filter.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($invoices as $inv): ?>
                    <tr class="<?= $inv['status'] !== 'Lunas' ? 'row-highlight' : '' ?>">
                        <td><strong><?= e($inv['invoice_no']) ?></strong></td>
                        <td><?= e(date('d/m/Y', strtotime($inv['invoice_date']))) ?></td>
                        <td>
                            <?= e($inv['customer_name']) ?>
                            <?php if (!empty($inv['customer_phone'])): ?>
                                <br><small><?= e($inv['customer_phone']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?= e($inv['category']) ?></td>
                        <td class="num"><?= e(format_rupiah($inv['grand_total'])) ?></td>
                        <td class="num"><?= e(format_rupiah($inv['paid_amount'])) ?></td>
                        <td class="num"><strong><?= e(format_rupiah($inv['remaining_amount'])) ?></strong></td>
                        <td>
                            <small>
                                DP: <?= !empty($inv['dp_date']) ? e(date('d/m/Y', strtotime($inv['dp_date']))) : '-' ?><br>
                                Lunas: <?= !empty($inv['settlement_date']) ? e(date('d/m/Y', strtotime($inv['settlement_date']))) : ($inv['status'] === 'Lunas' ? 'Lunas' : 'Belum') ?>
                            </small>
                        </td>
                        <td class="text-center">
                            <span class="badge <?= e(status_badge_class($inv['status'])) ?>"><?= e($inv['status']) ?></span>
                        </td>
                        <td class="text-center" style="white-space:nowrap;">
                            <?php if ((float)$inv['remaining_amount'] > 0): ?>
                                <a href="invoice_pay.php?id=<?= (int)$inv['id'] ?>" class="btn btn-primary btn-sm">Pelunasan</a>
                            <?php endif; ?>
                            <a href="invoice_edit.php?id=<?= (int)$inv['id'] ?>" class="btn btn-outline btn-sm">Revisi</a>
                            <button type="button" class="btn btn-outline btn-sm copy-wa-btn"
                                    data-wa="<?= e(build_wa_invoice_summary($inv)) ?>">Copy WA</button>
                            <a href="invoice_print.php?id=<?= (int)$inv['id'] ?>" target="_blank" class="btn btn-outline btn-sm">Cetak A4</a>
                            <a href="invoice_print.php?id=<?= (int)$inv['id'] ?>&format=thermal" target="_blank" class="btn btn-dark btn-sm">Thermal</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
