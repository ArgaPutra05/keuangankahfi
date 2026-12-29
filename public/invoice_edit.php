<?php
/**
 * Revisi Nota / Invoice Setelah DP (Tanpa Menghapus Histori Pembayaran)
 * Mendukung Tambah/Ubah Item (S - XXXXL) & Catatan Retur/Reject Produksi
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$pdo = get_pdo();
$invoiceId = (int)($_GET['id'] ?? $_POST['invoice_id'] ?? 0);

$stmtInv = $pdo->prepare("SELECT * FROM invoices WHERE id = :id LIMIT 1");
$stmtInv->execute([':id' => $invoiceId]);
$invoice = $stmtInv->fetch();

if (!$invoice) {
    flash_set('error', 'Nota tidak ditemukan.');
    header('Location: invoices.php');
    exit;
}

$stmtItems = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id = :id ORDER BY id ASC");
$stmtItems->execute([':id' => $invoiceId]);
$existingItems = $stmtItems->fetchAll();

$stmtPay = $pdo->prepare("SELECT * FROM invoice_payments WHERE invoice_id = :id ORDER BY payment_date ASC, id ASC");
$stmtPay->execute([':id' => $invoiceId]);
$payments = $stmtPay->fetchAll();

$categories = get_business_categories();
$sizes = get_garment_sizes();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
    } else {
        $invoiceDate = trim((string)($_POST['invoice_date'] ?? $invoice['invoice_date']));
        $dueDate = trim((string)($_POST['due_date'] ?? ''));
        $customerName = trim((string)($_POST['customer_name'] ?? ''));
        $institutionName = trim((string)($_POST['institution_name'] ?? ''));
        $customerPhone = trim((string)($_POST['customer_phone'] ?? ''));
        $customerAddress = trim((string)($_POST['customer_address'] ?? ''));
        $invoiceCategory = trim((string)($_POST['invoice_category'] ?? 'Penjualan'));
        $notes = trim((string)($_POST['notes'] ?? ''));
        $rejectNote = trim((string)($_POST['reject_note'] ?? ''));
        $discount = parse_money($_POST['discount'] ?? 0);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $invoiceDate)) {
            $errors[] = 'Tanggal nota tidak valid.';
        }
        if ($dueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
            $errors[] = 'Tanggal jatuh tempo tidak valid.';
        }
        if ($customerName === '') {
            $errors[] = 'Nama pelanggan wajib diisi.';
        }

        $productNames = $_POST['product_name'] ?? [];
        $itemCategories = $_POST['item_category'] ?? [];
        $materialNotes = $_POST['material_note'] ?? [];
        $unitPrices = $_POST['unit_price'] ?? [];

        $newItems = [];
        $subtotal = 0.0;

        if (is_array($productNames)) {
            $count = count($productNames);
            for ($i = 0; $i < $count; $i++) {
                $pName = trim((string)($productNames[$i] ?? ''));
                if ($pName === '') {
                    continue;
                }
                $qtyMap = [];
                $sizePrices = [];
                $rowQty = 0;
                foreach (array_keys($sizes) as $szKey) {
                    $q = max(0, (int)($_POST['qty_' . $szKey][$i] ?? 0));
                    $sp = parse_money($_POST['price_' . $szKey][$i] ?? 0);
                    $qtyMap[$szKey] = $q;
                    if ($sp > 0) {
                        $sizePrices[$szKey] = $sp;
                    }
                    $rowQty += $q;
                }
                $price = parse_money($unitPrices[$i] ?? 0);
                if ($rowQty <= 0) {
                    $errors[] = "Item \"{$pName}\" harus memiliki minimal 1 pcs ukuran S–XXXXL.";
                    continue;
                }
                $lineTotal = calculate_item_line_total($qtyMap, $price, $sizePrices);
                $subtotal += $lineTotal;

                $newItems[] = [
                    'product_name'     => $pName,
                    'category'         => trim((string)($itemCategories[$i] ?? $invoiceCategory)),
                    'material_note'    => trim((string)($materialNotes[$i] ?? '')),
                    'qty'              => $qtyMap,
                    'size_prices_json' => $sizePrices ? json_encode($sizePrices, JSON_UNESCAPED_UNICODE) : null,
                    'total_qty'        => $rowQty,
                    'unit_price'       => $price,
                    'line_total'       => $lineTotal,
                ];
            }
        }

        if (!$newItems && !$errors) {
            $errors[] = 'Minimal harus ada 1 item pesanan yang valid.';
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

                // Histori invoice_payments TIDAK pernah dihapus saat revisi
                $stmtSumPay = $pdo->prepare("SELECT COALESCE(SUM(amount), 0), COUNT(*) FROM invoice_payments WHERE invoice_id = :id");
                $stmtSumPay->execute([':id' => $invoiceId]);
                [$paidSum, $payCount] = $stmtSumPay->fetch(PDO::FETCH_NUM);
                $paidAmount = (float)$paidSum;
                $payCount = (int)$payCount;

                $grandTotal = max(0.0, $subtotal - $discount);
                $remaining = max(0.0, $grandTotal - $paidAmount);

                if ($grandTotal > 0 && $remaining <= 0.0) {
                    $status = 'Lunas';
                } elseif ($payCount > 1 || (float)$lockedInv['settled_amount'] > 0) {
                    $status = 'Cicilan';
                } else {
                    $status = 'DP';
                }

                $stmtUpd = $pdo->prepare(
                    "UPDATE invoices
                     SET invoice_date = :invoice_date,
                         due_date = :due_date,
                         customer_name = :customer_name,
                         institution_name = :institution_name,
                         customer_phone = :customer_phone,
                         customer_address = :customer_address,
                         category = :category,
                         notes = :notes,
                         reject_note = :reject_note,
                         subtotal = :subtotal,
                         discount = :discount,
                         grand_total = :grand_total,
                         paid_amount = :paid_amount,
                         remaining_amount = :remaining_amount,
                         status = :status
                     WHERE id = :id"
                );
                $stmtUpd->execute([
                    ':invoice_date'     => $invoiceDate,
                    ':due_date'         => $dueDate !== '' ? $dueDate : null,
                    ':customer_name'    => $customerName,
                    ':institution_name' => $institutionName !== '' ? $institutionName : null,
                    ':customer_phone'   => $customerPhone !== '' ? $customerPhone : null,
                    ':customer_address' => $customerAddress !== '' ? $customerAddress : null,
                    ':category'         => $invoiceCategory,
                    ':notes'            => $notes !== '' ? $notes : null,
                    ':reject_note'      => $rejectNote !== '' ? $rejectNote : null,
                    ':subtotal'         => $subtotal,
                    ':discount'         => $discount,
                    ':grand_total'      => $grandTotal,
                    ':paid_amount'      => $paidAmount,
                    ':remaining_amount' => $remaining,
                    ':status'           => $status,
                    ':id'               => $invoiceId,
                ]);

                // Perbarui item pesanan saja; invoice_payments tetap utuh
                $pdo->prepare("DELETE FROM invoice_items WHERE invoice_id = :id")->execute([':id' => $invoiceId]);

                $stmtItem = $pdo->prepare(
                    "INSERT INTO invoice_items
                     (invoice_id, product_name, category, material_note, qty_s, qty_m, qty_l, qty_xl, qty_xxl, qty_xxxl, qty_xxxxl, total_qty, unit_price, size_prices_json, line_total)
                     VALUES
                     (:invoice_id, :product_name, :category, :material_note, :qty_s, :qty_m, :qty_l, :qty_xl, :qty_xxl, :qty_xxxl, :qty_xxxxl, :total_qty, :unit_price, :size_prices_json, :line_total)"
                );
                foreach ($newItems as $it) {
                    $stmtItem->execute([
                        ':invoice_id'       => $invoiceId,
                        ':product_name'     => $it['product_name'],
                        ':category'         => $it['category'],
                        ':material_note'    => $it['material_note'] !== '' ? $it['material_note'] : null,
                        ':qty_s'            => $it['qty']['s'],
                        ':qty_m'            => $it['qty']['m'],
                        ':qty_l'            => $it['qty']['l'],
                        ':qty_xl'           => $it['qty']['xl'],
                        ':qty_xxl'          => $it['qty']['xxl'],
                        ':qty_xxxl'         => $it['qty']['xxxl'],
                        ':qty_xxxxl'        => $it['qty']['xxxxl'],
                        ':total_qty'        => $it['total_qty'],
                        ':unit_price'       => $it['unit_price'],
                        ':size_prices_json' => $it['size_prices_json'],
                        ':line_total'       => $it['line_total'],
                    ]);
                }

                log_audit(
                    $pdo,
                    'REVISE_INVOICE',
                    'invoices',
                    $invoiceId,
                    [
                        'grand_total' => (float)$lockedInv['grand_total'],
                        'remaining'   => (float)$lockedInv['remaining_amount'],
                        'status'      => $lockedInv['status'],
                        'reject_note' => $lockedInv['reject_note'] ?? null,
                        'item_count'  => count($existingItems),
                    ],
                    [
                        'grand_total' => $grandTotal,
                        'remaining'   => $remaining,
                        'status'      => $status,
                        'reject_note' => $rejectNote !== '' ? $rejectNote : null,
                        'item_count'  => count($newItems),
                    ]
                );

                $pdo->commit();
                flash_set('success', "Revisi Nota {$lockedInv['invoice_no']} berhasil disimpan. Histori pembayaran tetap terjaga.");
                header('Location: invoice_edit.php?id=' . $invoiceId);
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Gagal menyimpan revisi nota: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Revisi Nota ' . $invoice['invoice_no'];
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

<form method="post" id="invoiceEditForm">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="invoice_id" value="<?= (int)$invoice['id'] ?>">

    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Revisi Nota <?= e($invoice['invoice_no']) ?> (Histori DP/Cicilan Aman)</h2>
            <div style="display:flex;gap:8px;align-items:center;">
                <span class="badge <?= e(status_badge_class($invoice['status'])) ?>"><?= e($invoice['status']) ?></span>
                <button type="button" class="btn btn-primary btn-sm copy-wa-btn"
                        data-wa="<?= e(build_wa_invoice_summary($invoice)) ?>">Copy Ringkasan WA</button>
            </div>
        </div>
        <div class="card-body">
            <div class="note-box" style="margin-bottom:16px;">
                <strong>Sudah Dibayar (<?= count($payments) ?> transaksi):</strong>
                <?= e(format_rupiah($invoice['paid_amount'])) ?> &bull;
                <strong>Sisa Kekurangan Saat Ini:</strong> <?= e(format_rupiah($invoice['remaining_amount'])) ?>.
                Revisi item akan menghitung ulang total tagihan &amp; sisa bayar tanpa menghapus histori pembayaran.
            </div>

            <div class="form-grid">
                <div class="form-group col-3">
                    <label class="form-label" for="invoiceDateEdit">Tanggal Nota *</label>
                    <input type="date" name="invoice_date" id="invoiceDateEdit" class="form-control" required value="<?= e($invoice['invoice_date']) ?>">
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="dueDate">Jatuh Tempo</label>
                    <input type="date" name="due_date" id="dueDate" class="form-control" value="<?= e($invoice['due_date'] ?? '') ?>">
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="invoiceCategory">Kategori Utama *</label>
                    <select name="invoice_category" id="invoiceCategory" class="form-control">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat) ?>" <?= ($invoice['category'] === $cat) ? 'selected' : '' ?>>
                                <?= e($cat) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="discountInput">Diskon (Rp)</label>
                    <input type="number" min="0" step="100" name="discount" id="discountInput" class="form-control text-right"
                           value="<?= e((string)(int)$invoice['discount']) ?>">
                </div>

                <div class="form-group col-3">
                    <label class="form-label" for="customerName">Nama Pelanggan *</label>
                    <input type="text" name="customer_name" id="customerName" class="form-control" required value="<?= e($invoice['customer_name']) ?>">
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="institutionName">Instansi / Komunitas</label>
                    <input type="text" name="institution_name" id="institutionName" class="form-control" value="<?= e($invoice['institution_name'] ?? '') ?>">
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="customerPhone">No. WhatsApp / HP</label>
                    <input type="text" name="customer_phone" id="customerPhone" class="form-control" value="<?= e($invoice['customer_phone'] ?? '') ?>">
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="customerAddress">Alamat</label>
                    <input type="text" name="customer_address" id="customerAddress" class="form-control" value="<?= e($invoice['customer_address'] ?? '') ?>">
                </div>
            </div>
        </div>
    </div>

    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Item Pesanan (Ukuran S &ndash; XXXXL)</h2>
            <button type="button" id="addItemRow" class="btn btn-primary btn-sm">+ Tambah Baris Item</button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                    <tr>
                        <th style="min-width:170px;">Nama Produk / Order</th>
                        <th style="min-width:150px;">Kategori &amp; Catatan Bahan</th>
                        <th class="text-center">S</th>
                        <th class="text-center">M</th>
                        <th class="text-center">L</th>
                        <th class="text-center">XL</th>
                        <th class="text-center">XXL</th>
                        <th class="text-center">XXXL</th>
                        <th class="text-center">XXXXL</th>
                        <th class="num">Qty</th>
                        <th class="num" style="min-width:120px;">Harga Satuan (Rp)</th>
                        <th class="num" style="min-width:125px;">Subtotal</th>
                        <th class="text-center">Hapus</th>
                    </tr>
                    </thead>
                    <tbody id="invoiceItemsBody">
                    <?php
                    $rowsToRender = $existingItems ?: [[
                        'product_name' => '', 'category' => $invoice['category'], 'material_note' => '',
                        'qty_s' => 0, 'qty_m' => 0, 'qty_l' => 0, 'qty_xl' => 0, 'qty_xxl' => 0, 'qty_xxxl' => 0, 'qty_xxxxl' => 0,
                        'total_qty' => 0, 'unit_price' => 0, 'line_total' => 0,
                    ]];
                    ?>
                    <?php foreach ($rowsToRender as $it): ?>
                        <?php
                        $decodedPrices = !empty($it['size_prices_json']) ? json_decode((string)$it['size_prices_json'], true) : [];
                        if (!is_array($decodedPrices)) {
                            $decodedPrices = [];
                        }
                        $hasSizePrices = count(array_filter($decodedPrices, static fn($v) => (float)$v > 0)) > 0;
                        ?>
                        <tr class="item-row">
                            <td>
                                <input type="text" name="product_name[]" class="form-control" required value="<?= e($it['product_name']) ?>">
                            </td>
                            <td>
                                <select name="item_category[]" class="form-control" style="margin-bottom:6px;">
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= e($cat) ?>" <?= ($it['category'] === $cat) ? 'selected' : '' ?>><?= e($cat) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="text" name="material_note[]" class="form-control" value="<?= e($it['material_note'] ?? '') ?>"
                                       placeholder="Full-Print Sublimation / Non-Katun">
                            </td>
                            <?php foreach (array_keys($sizes) as $szKey): ?>
                                <td>
                                    <input type="number" min="0" name="qty_<?= e($szKey) ?>[]" data-size="<?= e($szKey) ?>" class="form-control size-input"
                                           value="<?= (int)($it['qty_' . $szKey] ?? 0) ?>">
                                </td>
                            <?php endforeach; ?>
                            <td class="num"><strong class="row-total-qty"><?= (int)$it['total_qty'] ?></strong></td>
                            <td>
                                <input type="number" min="0" step="100" name="unit_price[]" class="form-control unit-price-input text-right"
                                       value="<?= (int)$it['unit_price'] ?>" style="margin-bottom:4px;">
                                <button type="button" class="btn btn-outline btn-sm toggle-size-price-btn" style="width:100%;font-size:11px;">Harga Beda</button>
                            </td>
                            <td class="num"><strong class="row-line-total"><?= e(format_rupiah($it['line_total'])) ?></strong></td>
                            <td class="text-center">
                                <button type="button" class="btn btn-outline btn-sm remove-item-btn">&times;</button>
                            </td>
                        </tr>
                        <tr class="size-price-row row-highlight" style="display:<?= $hasSizePrices ? 'table-row' : 'none' ?>;">
                            <td colspan="2" style="font-size:11.5px;">
                                <strong>Tabel Harga Berbeda per Ukuran (Rp)</strong><br>
                                <small>Kosongkan / 0 jika ikut Harga Satuan utama</small>
                            </td>
                            <?php foreach (array_keys($sizes) as $szKey): ?>
                                <td>
                                    <input type="number" min="0" step="500" name="price_<?= e($szKey) ?>[]" data-size="<?= e($szKey) ?>"
                                           class="form-control size-price-input text-right" style="width:74px;padding:4px;font-size:11.5px;"
                                           value="<?= (int)($decodedPrices[$szKey] ?? 0) ?>" placeholder="0">
                                </td>
                            <?php endforeach; ?>
                            <td colspan="4" style="font-size:11.5px;color:#52525B;">
                                Otomatis mengalikan Qty &times; Harga per ukuran
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="two-col-layout">
        <div class="card card-strict">
            <div class="card-header">
                <h2 class="card-title">Catatan Umum &amp; Retur / Reject Produksi</h2>
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group col-12">
                        <label class="form-label" for="notesInput">Catatan Pesanan</label>
                        <textarea name="notes" id="notesInput" rows="2" class="form-control"><?= e($invoice['notes'] ?? '') ?></textarea>
                    </div>
                    <div class="form-group col-12">
                        <label class="form-label" for="rejectNoteInput">Catatan Retur / Reject Produksi</label>
                        <textarea name="reject_note" id="rejectNoteInput" rows="3" class="form-control"
                                  placeholder="Catat jika ada barang reject, revisi sablon/bordir, atau retur ukuran..."><?= e($invoice['reject_note'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="summary-box">
            <h3 style="margin:0 0 12px;color:#FACC15;">Simulasi Revisi Tagihan</h3>
            <input type="hidden" id="dpAmountInput" value="<?= e((string)(float)$invoice['paid_amount']) ?>">
            <div class="summary-row">
                <span>Subtotal Item Baru</span>
                <strong id="summarySubtotal"><?= e(format_rupiah($invoice['subtotal'])) ?></strong>
            </div>
            <div class="summary-row total">
                <span>Grand Total Baru</span>
                <span id="summaryGrandTotal"><?= e(format_rupiah($invoice['grand_total'])) ?></span>
            </div>
            <div class="summary-row">
                <span>Sudah Dibayar (Tetap)</span>
                <strong id="summaryPaid"><?= e(format_rupiah($invoice['paid_amount'])) ?></strong>
            </div>
            <div class="summary-row" style="color:#FEF9C3;">
                <span>Sisa Kekurangan Baru</span>
                <strong id="summaryRemaining"><?= e(format_rupiah($invoice['remaining_amount'])) ?></strong>
            </div>

            <div style="margin-top:18px;display:flex;gap:10px;flex-wrap:wrap;">
                <button type="submit" class="btn btn-primary" style="flex:1;">Simpan Revisi Nota</button>
                <a href="invoice_print.php?id=<?= (int)$invoice['id'] ?>" target="_blank" class="btn btn-outline" style="background:#fff;">Cetak Nota</a>
                <a href="invoices.php" class="btn btn-outline" style="background:#fff;">Kembali</a>
            </div>
        </div>
    </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>
