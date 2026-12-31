<?php
/**
 * Cetak Nota / Invoice (A4 & Thermal 80mm) Berkop Logo Kahfi Konveksi
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$pdo = get_pdo();
$invoiceId = (int)($_GET['id'] ?? 0);
$format = ($_GET['format'] ?? 'a4') === 'thermal' ? 'thermal' : 'a4';

$stmtInv = $pdo->prepare("SELECT * FROM invoices WHERE id = :id LIMIT 1");
$stmtInv->execute([':id' => $invoiceId]);
$invoice = $stmtInv->fetch();

if (!$invoice) {
    die('Nota tidak ditemukan.');
}

$stmtItems = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id = :id ORDER BY id ASC");
$stmtItems->execute([':id' => $invoiceId]);
$items = $stmtItems->fetchAll();

$stmtPay = $pdo->prepare("SELECT * FROM invoice_payments WHERE invoice_id = :id ORDER BY payment_date ASC, id ASC");
$stmtPay->execute([':id' => $invoiceId]);
$payments = $stmtPay->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Nota <?= e($invoice['invoice_no']) ?> &mdash; <?= e(APP_NAME) ?></title>
    <?php if ($format === 'thermal'): ?>
        <link rel="stylesheet" href="../assets/css/invoice-print-thermal.css?v=2">
    <?php else: ?>
        <link rel="stylesheet" href="../assets/css/invoice-print.css?v=2">
    <?php endif; ?>
</head>
<body>

<div class="print-toolbar">
    <div>
        <strong><?= e($invoice['invoice_no']) ?></strong> &bull; Mode: <?= e(strtoupper($format)) ?>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="invoice_print.php?id=<?= (int)$invoiceId ?>&format=a4" class="btn-secondary">Format A4</a>
        <a href="invoice_print.php?id=<?= (int)$invoiceId ?>&format=thermal" class="btn-secondary">Format Thermal 80mm</a>
        <button type="button" class="btn-secondary copy-wa-btn" data-wa="<?= e(build_wa_invoice_summary($invoice)) ?>">Copy WA</button>
        <button type="button" class="btn-print" onclick="window.print()">Cetak Sekarang</button>
        <a href="invoices.php" class="btn-secondary">Kembali</a>
    </div>
</div>

<div class="invoice-sheet <?= $format === 'thermal' ? 'mode-thermal' : '' ?>">
    <header class="kop-header">
        <div class="kop-brand">
            <img src="../assets/img/logo-kahfi.png?v=2" alt="Logo Kahfi Konveksi" class="kop-logo" onerror="this.style.display='none';">
            <div>
                <h1 class="kop-title"><?= e(strtoupper(APP_NAME)) ?></h1>
                <p class="kop-sub"><?= e(APP_TAGLINE) ?></p>
                <p class="kop-sub"><?= e(APP_ADDRESS) ?> &bull; WA: <?= e(APP_PHONE) ?></p>
            </div>
        </div>
        <div class="kop-invoice-badge">
            <span class="doc-label">NOTA PESANAN</span>
            <div class="doc-no"><?= e($invoice['invoice_no']) ?></div>
            <div style="margin-top:4px;">
                <span class="status-pill status-<?= e($invoice['status']) ?>"><?= e(strtoupper($invoice['status'])) ?></span>
            </div>
        </div>
    </header>

    <section class="meta-grid">
        <div>
            <div class="meta-label">Kepada Yth.</div>
            <div class="meta-value"><?= e($invoice['customer_name']) ?></div>
            <?php if (!empty($invoice['institution_name'])): ?>
                <div>Instansi: <strong><?= e($invoice['institution_name']) ?></strong></div>
            <?php endif; ?>
            <?php if (!empty($invoice['customer_phone'])): ?>
                <div>Telp/WA: <?= e($invoice['customer_phone']) ?></div>
            <?php endif; ?>
            <?php if (!empty($invoice['customer_address'])): ?>
                <div><?= e($invoice['customer_address']) ?></div>
            <?php endif; ?>
        </div>
        <div>
            <div class="meta-label">Detail Transaksi</div>
            <div>Tanggal Nota: <strong><?= e(date('d M Y', strtotime($invoice['invoice_date']))) ?></strong></div>
            <?php if (!empty($invoice['due_date'])): ?>
                <div>Jatuh Tempo: <strong><?= e(date('d M Y', strtotime($invoice['due_date']))) ?></strong></div>
            <?php endif; ?>
            <div>Kategori: <strong><?= e($invoice['category']) ?></strong></div>
        </div>
    </section>

    <table class="items-table">
        <thead>
        <tr>
            <th>No</th>
            <th>Produk &amp; Spesifikasi</th>
            <th class="center size-col">S</th>
            <th class="center size-col">M</th>
            <th class="center size-col">L</th>
            <th class="center size-col">XL</th>
            <th class="center size-col">XXL</th>
            <th class="center size-col">3XL</th>
            <th class="center size-col">4XL</th>
            <th class="num">Qty</th>
            <th class="num">Harga</th>
            <th class="num">Total</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($items as $idx => $it): ?>
            <?php
            $spList = !empty($it['size_prices_json']) ? json_decode((string)$it['size_prices_json'], true) : [];
            $spLabels = [];
            if (is_array($spList)) {
                foreach ($spList as $szKey => $szPrice) {
                    if ((float)$szPrice > 0) {
                        $spLabels[] = strtoupper($szKey) . ': ' . format_rupiah($szPrice);
                    }
                }
            }
            ?>
            <tr>
                <td class="center"><?= $idx + 1 ?></td>
                <td>
                    <strong><?= e($it['product_name']) ?></strong><br>
                    <small><?= e($it['category']) ?><?= !empty($it['material_note']) ? ' &bull; ' . e($it['material_note']) : '' ?></small>
                    <?php if ($spLabels): ?>
                        <br><small><em>Harga khusus: <?= e(implode(', ', $spLabels)) ?></em></small>
                    <?php endif; ?>
                </td>
                <td class="center size-col"><?= (int)$it['qty_s'] ?: '-' ?></td>
                <td class="center size-col"><?= (int)$it['qty_m'] ?: '-' ?></td>
                <td class="center size-col"><?= (int)$it['qty_l'] ?: '-' ?></td>
                <td class="center size-col"><?= (int)$it['qty_xl'] ?: '-' ?></td>
                <td class="center size-col"><?= (int)$it['qty_xxl'] ?: '-' ?></td>
                <td class="center size-col"><?= (int)$it['qty_xxxl'] ?: '-' ?></td>
                <td class="center size-col"><?= (int)$it['qty_xxxxl'] ?: '-' ?></td>
                <td class="num"><strong><?= (int)$it['total_qty'] ?></strong></td>
                <td class="num"><?= e(format_rupiah($it['unit_price'])) ?></td>
                <td class="num"><strong><?= e(format_rupiah($it['line_total'])) ?></strong></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <section class="bottom-grid">
        <div>
            <div class="note-panel">
                <strong>Catatan &amp; Riwayat Bayar:</strong>
                <?php if (!empty($invoice['notes'])): ?>
                    <p style="margin:6px 0;"><?= nl2br(e($invoice['notes'])) ?></p>
                <?php else: ?>
                    <p style="margin:6px 0;">Terima kasih telah mempercayakan produksi konveksi Anda kepada Kahfi Konveksi.</p>
                <?php endif; ?>

                <?php if (!empty($invoice['reject_note'])): ?>
                    <div style="margin:6px 0;padding:6px;border:1px solid #0B0B0C;background:#FFFFFF;">
                        <strong>Catatan Retur / Reject Produksi:</strong><br>
                        <?= nl2br(e($invoice['reject_note'])) ?>
                    </div>
                <?php endif; ?>

                <div style="margin-top:8px;border-top:1px dashed #0B0B0C;padding-top:6px;">
                    <strong>Sambungan Nota (DP &rarr; Kekurangan &rarr; Lunas):</strong>
                    <?php
                    $dpPayments = array_filter($payments, static fn($p) => $p['payment_type'] === 'DP');
                    $cicilanPayments = array_filter($payments, static fn($p) => $p['payment_type'] === 'Cicilan');
                    $lunasPayments = array_filter($payments, static fn($p) => $p['payment_type'] === 'Pelunasan');
                    ?>
                    <div>
                        &bull; <strong>DP Tgl:</strong>
                        <?php if ($dpPayments): ?>
                            <?php foreach ($dpPayments as $dp): ?>
                                <?= e(date('d/m/Y', strtotime($dp['payment_date']))) ?> (<?= e(format_rupiah($dp['amount'])) ?> - <?= e($dp['payment_method']) ?>)
                            <?php endforeach; ?>
                        <?php elseif (!empty($invoice['dp_date'])): ?>
                            <?= e(date('d/m/Y', strtotime($invoice['dp_date']))) ?>
                        <?php else: ?>
                            Belum ada DP
                        <?php endif; ?>
                    </div>
                    <?php if ($cicilanPayments): ?>
                        <?php foreach ($cicilanPayments as $cic): ?>
                            <div>
                                &bull; <strong>Kekurangan Dibayar Tgl:</strong>
                                <?= e(date('d/m/Y', strtotime($cic['payment_date']))) ?>
                                (<?= e(format_rupiah($cic['amount'])) ?> - <?= e($cic['payment_method']) ?>)
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <div>
                        &bull; <strong>Akhir Lunas:</strong>
                        <?php if ($invoice['status'] === 'Lunas'): ?>
                            <?php
                            $lunasDate = $invoice['settlement_date'] ?: ($lunasPayments ? end($lunasPayments)['payment_date'] : $invoice['invoice_date']);
                            ?>
                            <strong>LUNAS Tgl <?= e(date('d/m/Y', strtotime($lunasDate))) ?></strong>
                            <?php if ($lunasPayments): ?>
                                (<?= e(format_rupiah(end($lunasPayments)['amount'])) ?>)
                            <?php endif; ?>
                        <?php else: ?>
                            Belum Lunas (Sisa Kekurangan: <strong><?= e(format_rupiah($invoice['remaining_amount'])) ?></strong>)
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div>
            <table class="totals-table">
                <tr>
                    <td>Subtotal</td>
                    <td class="num"><?= e(format_rupiah($invoice['subtotal'])) ?></td>
                </tr>
                <?php if ((float)$invoice['discount'] > 0): ?>
                    <tr>
                        <td>Diskon</td>
                        <td class="num">-<?= e(format_rupiah($invoice['discount'])) ?></td>
                    </tr>
                <?php endif; ?>
                <tr class="grand-row">
                    <td>GRAND TOTAL</td>
                    <td class="num"><?= e(format_rupiah($invoice['grand_total'])) ?></td>
                </tr>
                <tr>
                    <td>DP / Sudah Dibayar</td>
                    <td class="num"><strong><?= e(format_rupiah($invoice['paid_amount'])) ?></strong></td>
                </tr>
                <tr class="remaining-row">
                    <td>Sisa Kekurangan</td>
                    <td class="num"><?= e(format_rupiah($invoice['remaining_amount'])) ?></td>
                </tr>
            </table>
        </div>
    </section>

    <div class="signature-row">
        <div class="sig-box">Pelanggan / Pemesan</div>
        <div class="sig-box">Hormat Kami, <?= e(APP_NAME) ?></div>
    </div>
</div>

<script src="../assets/js/app.js?v=2"></script>
</body>
</html>
