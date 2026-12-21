<?php
/**
 * Pelunasan / Tambah Bayar Bertahap Nota (dengan DB Transaction)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$pdo = get_pdo();
$invoiceId = (int)($_GET['id'] ?? $_POST['invoice_id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM invoices WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $invoiceId]);
$invoice = $stmt->fetch();

if (!$invoice) {
    flash_set('error', 'Nota tidak ditemukan.');
    header('Location: invoices.php');
    exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Sesi formulir tidak valid.';
    } else {
        $payDate = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
        $payAmount = parse_money($_POST['amount'] ?? 0);
        $payMethod = trim((string)($_POST['payment_method'] ?? 'Transfer Bank'));
        $payNotes = trim((string)($_POST['notes'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payDate)) {
            $errors[] = 'Tanggal pembayaran tidak valid.';
        }
        if ($payAmount <= 0) {
            $errors[] = 'Nominal pembayaran harus lebih dari Rp 0.';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();

                $lockStmt = $pdo->prepare("SELECT * FROM invoices WHERE id = :id LIMIT 1 FOR UPDATE");
                $lockStmt->execute([':id' => $invoiceId]);
                $lockedInv = $lockStmt->fetch();

                if (!$lockedInv) {
                    throw new RuntimeException('Data nota tidak ditemukan.');
                }

                $currentRemaining = (float)$lockedInv['remaining_amount'];
                if ($currentRemaining <= 0) {
                    throw new RuntimeException('Nota ini sudah berstatus Lunas.');
                }
                if ($payAmount > $currentRemaining) {
                    throw new RuntimeException('Nominal bayar melebihi sisa kekurangan (' . format_rupiah($currentRemaining) . ').');
                }

                $newPaid = (float)$lockedInv['paid_amount'] + $payAmount;
                $newRemaining = max(0.0, (float)$lockedInv['grand_total'] - $newPaid);
                $newStatus = ($newRemaining <= 0.0) ? 'Lunas' : 'Cicilan';
                $paymentType = ($newRemaining <= 0.0) ? 'Pelunasan' : 'Cicilan';
                $newSettledAmount = (float)($lockedInv['settled_amount'] ?? 0) + $payAmount;
                $dpDate = $lockedInv['dp_date'] ?: ($newRemaining > 0.0 ? $payDate : null);
                $settlementDate = ($newRemaining <= 0.0) ? $payDate : $lockedInv['settlement_date'];

                $stmtPay = $pdo->prepare(
                    "INSERT INTO invoice_payments (invoice_id, payment_date, amount, payment_method, payment_type, notes)
                     VALUES (:invoice_id, :payment_date, :amount, :payment_method, :payment_type, :notes)"
                );
                $stmtPay->execute([
                    ':invoice_id'     => $invoiceId,
                    ':payment_date'   => $payDate,
                    ':amount'         => $payAmount,
                    ':payment_method' => $payMethod,
                    ':payment_type'   => $paymentType,
                    ':notes'          => $payNotes !== '' ? $payNotes : "{$paymentType} {$lockedInv['invoice_no']}",
                ]);

                $stmtUpd = $pdo->prepare(
                    "UPDATE invoices
                     SET paid_amount = :paid_amount,
                         remaining_amount = :remaining_amount,
                         dp_date = :dp_date,
                         settlement_date = :settlement_date,
                         settled_amount = :settled_amount,
                         status = :status
                     WHERE id = :id"
                );
                $stmtUpd->execute([
                    ':paid_amount'      => $newPaid,
                    ':remaining_amount' => $newRemaining,
                    ':dp_date'          => $dpDate,
                    ':settlement_date'  => $settlementDate,
                    ':settled_amount'   => $newSettledAmount,
                    ':status'           => $newStatus,
                    ':id'               => $invoiceId,
                ]);

                // Catat kas masuk ke akun Piutang agar tidak menduplikasi omzet Penjualan awal
                $piutangAccId = get_account_id_by_name($pdo, 'Piutang') ?? get_account_id_by_name($pdo, 'Penjualan');
                if ($piutangAccId === null) {
                    throw new RuntimeException('Akun Piutang / Penjualan belum tersedia.');
                }

                $stmtJournal = $pdo->prepare(
                    "INSERT INTO journal_entries (entry_date, ref_no, invoice_id, account_id, category, description, debit, credit, payment_method)
                     VALUES (:entry_date, :ref_no, :invoice_id, :account_id, :category, :description, :debit, 0.00, :payment_method)"
                );
                $stmtJournal->execute([
                    ':entry_date'     => $payDate,
                    ':ref_no'         => $lockedInv['invoice_no'],
                    ':invoice_id'     => $invoiceId,
                    ':account_id'     => $piutangAccId,
                    ':category'       => $lockedInv['category'],
                    ':description'    => "{$paymentType} Nota {$lockedInv['invoice_no']} - {$lockedInv['customer_name']}",
                    ':debit'          => $payAmount,
                    ':payment_method' => $payMethod,
                ]);

                log_audit(
                    $pdo,
                    'PAY_INVOICE',
                    'invoices',
                    $invoiceId,
                    [
                        'paid_amount' => (float)$lockedInv['paid_amount'],
                        'remaining'   => (float)$lockedInv['remaining_amount'],
                        'status'      => $lockedInv['status'],
                    ],
                    [
                        'paid_amount' => $newPaid,
                        'remaining'   => $newRemaining,
                        'status'      => $newStatus,
                        'payment'     => $payAmount,
                    ]
                );

                $pdo->commit();
                flash_set('success', "Pembayaran " . format_rupiah($payAmount) . " berhasil dicatat. Status Nota: {$newStatus}.");
                header('Location: invoice_pay.php?id=' . $invoiceId);
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = $e->getMessage();
            }
        }
    }
}

// Refresh riwayat pembayaran
$stmtHist = $pdo->prepare("SELECT * FROM invoice_payments WHERE invoice_id = :id ORDER BY payment_date ASC, id ASC");
$stmtHist->execute([':id' => $invoiceId]);
$payments = $stmtHist->fetchAll();

$pageTitle = 'Pelunasan Nota ' . $invoice['invoice_no'];
$activePage = 'invoices';
require __DIR__ . '/../includes/header.php';
?>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <div>
            <?php foreach ($errors as $err): ?>
                <div><?= e($err) ?></div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div class="two-col-layout">
    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Input Pembayaran / Pelunasan</h2>
            <span class="badge <?= e(status_badge_class($invoice['status'])) ?>"><?= e($invoice['status']) ?></span>
        </div>
        <div class="card-body">
            <div class="note-box" style="margin-bottom:16px;">
                <div><strong>Pelanggan:</strong> <?= e($invoice['customer_name']) ?></div>
                <div><strong>Grand Total:</strong> <?= e(format_rupiah($invoice['grand_total'])) ?></div>
                <div><strong>Sudah Dibayar:</strong> <?= e(format_rupiah($invoice['paid_amount'])) ?></div>
                <div><strong>Sisa Kekurangan:</strong> <strong style="font-size:16px;"><?= e(format_rupiah($invoice['remaining_amount'])) ?></strong></div>
                <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;">
                    <button type="button" class="btn btn-primary btn-sm copy-wa-btn"
                            data-wa="<?= e(build_wa_invoice_summary($invoice)) ?>">Copy Ringkasan WA</button>
                    <a href="invoice_edit.php?id=<?= (int)$invoice['id'] ?>" class="btn btn-outline btn-sm">Revisi Nota</a>
                </div>
            </div>

            <?php if ((float)$invoice['remaining_amount'] > 0): ?>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="invoice_id" value="<?= (int)$invoice['id'] ?>">

                    <div class="form-grid">
                        <div class="form-group col-6">
                            <label class="form-label" for="payDate">Tanggal Bayar *</label>
                            <input type="date" name="payment_date" id="payDate" class="form-control" required
                                   value="<?= e($_POST['payment_date'] ?? date('Y-m-d')) ?>">
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label" for="payMethod">Metode Pembayaran *</label>
                            <select name="payment_method" id="payMethod" class="form-control">
                                <?php foreach (['Transfer Bank', 'Tunai', 'QRIS', 'Lainnya'] as $pm): ?>
                                    <option value="<?= e($pm) ?>"><?= e($pm) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group col-12">
                            <label class="form-label" for="payAmount">Nominal Pembayaran (Rp) *</label>
                            <input type="number" min="1" max="<?= (int)ceil((float)$invoice['remaining_amount']) ?>" step="100"
                                   name="amount" id="payAmount" class="form-control text-right" required
                                   value="<?= e($_POST['amount'] ?? (string)(int)$invoice['remaining_amount']) ?>">
                            <span class="form-hint">Maksimal <?= e(format_rupiah($invoice['remaining_amount'])) ?>.</span>
                        </div>
                        <div class="form-group col-12">
                            <label class="form-label" for="payNotes">Catatan</label>
                            <input type="text" name="notes" id="payNotes" class="form-control"
                                   placeholder="Misal: Pelunasan tahap 2 via BCA">
                        </div>
                        <div class="col-12" style="display:flex;gap:10px;">
                            <button type="submit" class="btn btn-primary">Simpan Pembayaran</button>
                            <a href="invoice_print.php?id=<?= (int)$invoice['id'] ?>" target="_blank" class="btn btn-dark">Cetak Nota</a>
                            <a href="invoices.php" class="btn btn-outline">Kembali</a>
                        </div>
                    </div>
                </form>
            <?php else: ?>
                <div class="alert alert-success">Nota ini sudah <strong>LUNAS</strong>.</div>
                <a href="invoice_print.php?id=<?= (int)$invoice['id'] ?>" target="_blank" class="btn btn-primary">Cetak Nota Lunas</a>
                <a href="invoices.php" class="btn btn-outline">Kembali ke Daftar</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Riwayat Pembayaran</h2>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Jenis</th>
                    <th>Metode</th>
                    <th class="num">Nominal</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$payments): ?>
                    <tr><td colspan="4" class="text-center">Belum ada pembayaran tercatat.</td></tr>
                <?php else: ?>
                    <?php foreach ($payments as $p): ?>
                        <tr>
                            <td><?= e(date('d/m/Y', strtotime($p['payment_date']))) ?></td>
                            <td><span class="badge badge-dp"><?= e($p['payment_type']) ?></span></td>
                            <td><?= e($p['payment_method']) ?></td>
                            <td class="num"><strong><?= e(format_rupiah($p['amount'])) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
