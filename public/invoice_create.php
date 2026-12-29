<?php
/**
 * Buat Nota / Invoice Multi-Item (S - XXXXL) + DP Otomatis
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$pdo = get_pdo();
$categories = get_business_categories();
$sizes = get_garment_sizes();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
    } else {
        $invoiceDate = trim((string)($_POST['invoice_date'] ?? date('Y-m-d')));
        $dueDate = trim((string)($_POST['due_date'] ?? ''));
        $customerName = trim((string)($_POST['customer_name'] ?? ''));
        $institutionName = trim((string)($_POST['institution_name'] ?? ''));
        $customerPhone = trim((string)($_POST['customer_phone'] ?? ''));
        $customerAddress = trim((string)($_POST['customer_address'] ?? ''));
        $invoiceCategory = trim((string)($_POST['invoice_category'] ?? 'Penjualan'));
        $notes = trim((string)($_POST['notes'] ?? ''));
        $discount = parse_money($_POST['discount'] ?? 0);
        $dpAmount = parse_money($_POST['dp_amount'] ?? 0);
        $paymentMethod = trim((string)($_POST['payment_method'] ?? 'Transfer Bank'));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $invoiceDate)) {
            $errors[] = 'Tanggal nota tidak valid.';
        }
        if ($dueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
            $errors[] = 'Tanggal jatuh tempo tidak valid.';
        }
        if ($customerName === '') {
            $errors[] = 'Nama pelanggan / instansi wajib diisi.';
        }

        // Kumpulkan item
        $productNames = $_POST['product_name'] ?? [];
        $itemCategories = $_POST['item_category'] ?? [];
        $materialNotes = $_POST['material_note'] ?? [];
        $unitPrices = $_POST['unit_price'] ?? [];

        $items = [];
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

                $items[] = [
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

        if (!$items && !$errors) {
            $errors[] = 'Minimal harus ada 1 item pesanan yang valid.';
        }

        $grandTotal = max(0.0, $subtotal - $discount);
        if ($dpAmount > $grandTotal) {
            $errors[] = 'Nominal DP tidak boleh melebihi Grand Total (' . format_rupiah($grandTotal) . ').';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();

                $invoiceNo = generate_invoice_no($pdo, $invoiceDate);
                $remaining = max(0.0, $grandTotal - $dpAmount);
                $status = ($grandTotal > 0 && $remaining <= 0.0) ? 'Lunas' : 'DP';
                $dpDate = $dpAmount > 0 ? $invoiceDate : null;
                $settlementDate = ($status === 'Lunas' && $dpAmount > 0) ? $invoiceDate : null;
                $settledAmount = ($status === 'Lunas' && $dpAmount > 0) ? $dpAmount : 0.0;

                $stmtInv = $pdo->prepare(
                    "INSERT INTO invoices
                     (invoice_no, invoice_date, due_date, customer_name, institution_name, customer_phone, customer_address, category, notes, subtotal, discount, grand_total, paid_amount, remaining_amount, dp_date, settlement_date, settled_amount, status)
                     VALUES
                     (:invoice_no, :invoice_date, :due_date, :customer_name, :institution_name, :customer_phone, :customer_address, :category, :notes, :subtotal, :discount, :grand_total, :paid_amount, :remaining_amount, :dp_date, :settlement_date, :settled_amount, :status)"
                );
                $stmtInv->execute([
                    ':invoice_no'       => $invoiceNo,
                    ':invoice_date'     => $invoiceDate,
                    ':due_date'         => $dueDate !== '' ? $dueDate : null,
                    ':customer_name'    => $customerName,
                    ':institution_name' => $institutionName !== '' ? $institutionName : null,
                    ':customer_phone'   => $customerPhone !== '' ? $customerPhone : null,
                    ':customer_address' => $customerAddress !== '' ? $customerAddress : null,
                    ':category'         => $invoiceCategory,
                    ':notes'            => $notes !== '' ? $notes : null,
                    ':subtotal'         => $subtotal,
                    ':discount'         => $discount,
                    ':grand_total'      => $grandTotal,
                    ':paid_amount'      => $dpAmount,
                    ':remaining_amount' => $remaining,
                    ':dp_date'          => $dpDate,
                    ':settlement_date'  => $settlementDate,
                    ':settled_amount'   => $settledAmount,
                    ':status'           => $status,
                ]);
                $invoiceId = (int)$pdo->lastInsertId();

                $stmtItem = $pdo->prepare(
                    "INSERT INTO invoice_items
                     (invoice_id, product_name, category, material_note, qty_s, qty_m, qty_l, qty_xl, qty_xxl, qty_xxxl, qty_xxxxl, total_qty, unit_price, size_prices_json, line_total)
                     VALUES
                     (:invoice_id, :product_name, :category, :material_note, :qty_s, :qty_m, :qty_l, :qty_xl, :qty_xxl, :qty_xxxl, :qty_xxxxl, :total_qty, :unit_price, :size_prices_json, :line_total)"
                );

                foreach ($items as $it) {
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

                // Catat DP / Pembayaran awal ke invoice_payments & journal_entries (tanpa duplikasi omzet)
                if ($dpAmount > 0) {
                    $paymentType = ($remaining <= 0.0) ? 'Pelunasan' : 'DP';
                    $stmtPay = $pdo->prepare(
                        "INSERT INTO invoice_payments (invoice_id, payment_date, amount, payment_method, payment_type, notes)
                         VALUES (:invoice_id, :payment_date, :amount, :payment_method, :payment_type, :notes)"
                    );
                    $stmtPay->execute([
                        ':invoice_id'     => $invoiceId,
                        ':payment_date'   => $invoiceDate,
                        ':amount'         => $dpAmount,
                        ':payment_method' => $paymentMethod,
                        ':payment_type'   => $paymentType,
                        ':notes'          => "Pembayaran awal {$invoiceNo}",
                    ]);

                    $salesAccountId = get_account_id_by_name($pdo, 'Penjualan');
                    if ($salesAccountId === null) {
                        throw new RuntimeException('Akun "Penjualan" belum tersedia di tabel accounts.');
                    }

                    $stmtJournal = $pdo->prepare(
                        "INSERT INTO journal_entries (entry_date, ref_no, invoice_id, account_id, category, description, debit, credit, payment_method)
                         VALUES (:entry_date, :ref_no, :invoice_id, :account_id, :category, :description, :debit, 0.00, :payment_method)"
                    );
                    $stmtJournal->execute([
                        ':entry_date'     => $invoiceDate,
                        ':ref_no'         => $invoiceNo,
                        ':invoice_id'     => $invoiceId,
                        ':account_id'     => $salesAccountId,
                        ':category'       => $invoiceCategory,
                        ':description'    => "{$paymentType} Nota {$invoiceNo} - {$customerName}",
                        ':debit'          => $dpAmount,
                        ':payment_method' => $paymentMethod,
                    ]);
                }

                log_audit(
                    $pdo,
                    'CREATE_INVOICE',
                    'invoices',
                    $invoiceId,
                    null,
                    [
                        'invoice_no'  => $invoiceNo,
                        'customer'    => $customerName,
                        'grand_total' => $grandTotal,
                        'dp_amount'   => $dpAmount,
                        'status'      => $status,
                    ]
                );

                $pdo->commit();
                flash_set('success', "Nota {$invoiceNo} berhasil disimpan (Status: {$status}).");
                header('Location: invoice_print.php?id=' . $invoiceId);
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Gagal menyimpan nota: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Buat Nota / Invoice';
$activePage = 'invoice_create';
require __DIR__ . '/../includes/header.php';
?>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <div>
            <strong>Periksa input berikut:</strong>
            <ul style="margin:6px 0 0 18px;padding:0;">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form method="post" id="invoiceCreateForm">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Informasi Pelanggan &amp; Pesanan</h2>
            <span class="badge badge-dp">Nomor Nota Otomatis (KHF-YYYYMM-XXXX)</span>
        </div>
        <div class="card-body">
            <div class="form-grid">
                <div class="form-group col-3">
                    <label class="form-label" for="invoiceDate">Tanggal Nota *</label>
                    <input type="date" name="invoice_date" id="invoiceDate" class="form-control" required
                           value="<?= e($_POST['invoice_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="dueDate">Jatuh Tempo (Opsional)</label>
                    <input type="date" name="due_date" id="dueDate" class="form-control"
                           value="<?= e($_POST['due_date'] ?? '') ?>">
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="invoiceCategory">Kategori Utama *</label>
                    <select name="invoice_category" id="invoiceCategory" class="form-control">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat) ?>" <?= (($_POST['invoice_category'] ?? 'Penjualan') === $cat) ? 'selected' : '' ?>>
                                <?= e($cat) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="paymentMethod">Metode Bayar DP</label>
                    <select name="payment_method" id="paymentMethod" class="form-control">
                        <?php foreach (['Transfer Bank', 'Tunai', 'QRIS', 'Lainnya'] as $pm): ?>
                            <option value="<?= e($pm) ?>" <?= (($_POST['payment_method'] ?? 'Transfer Bank') === $pm) ? 'selected' : '' ?>>
                                <?= e($pm) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group col-3">
                    <label class="form-label" for="customerName">Nama Pelanggan *</label>
                    <input type="text" name="customer_name" id="customerName" class="form-control" required
                           placeholder="Contoh: Budi Santoso"
                           value="<?= e($_POST['customer_name'] ?? '') ?>">
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="institutionName">Instansi / Komunitas</label>
                    <input type="text" name="institution_name" id="institutionName" class="form-control"
                           placeholder="Contoh: HMJ Teknik / SMA 1"
                           value="<?= e($_POST['institution_name'] ?? '') ?>">
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="customerPhone">No. WhatsApp / HP</label>
                    <input type="text" name="customer_phone" id="customerPhone" class="form-control"
                           placeholder="08xxxxxxxxxx"
                           value="<?= e($_POST['customer_phone'] ?? '') ?>">
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="customerAddress">Alamat</label>
                    <input type="text" name="customer_address" id="customerAddress" class="form-control"
                           placeholder="Alamat pengiriman / instansi"
                           value="<?= e($_POST['customer_address'] ?? '') ?>">
                </div>
            </div>
        </div>
    </div>

    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Detail Item Pesanan (Ukuran S &ndash; XXXXL)</h2>
            <button type="button" id="addItemRow" class="btn btn-primary btn-sm">+ Tambah Baris Item</button>
        </div>
        <div class="card-body">
            <div class="note-box" style="margin-bottom:14px;">
                <strong>Catatan Domain Kahfi Konveksi:</strong>
                <strong>Jersey</strong> merujuk pada <em>Jersey Full-Print Sublimation</em>. Untuk <strong>Kaos</strong> non-katun (mis. PE/Dryfit/Hyget), tuliskan keterangan material di kolom <em>Catatan Bahan</em>.
            </div>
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
                    <tr class="item-row">
                        <td>
                            <input type="text" name="product_name[]" class="form-control" required
                                   placeholder="Misal: Jersey Futsal / PDH">
                        </td>
                        <td>
                            <select name="item_category[]" class="form-control" style="margin-bottom:6px;">
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="material_note[]" class="form-control"
                                   placeholder="Catatan: Full-Print Sublimation / Non-Katun">
                        </td>
                        <?php foreach (array_keys($sizes) as $szKey): ?>
                            <td>
                                <input type="number" min="0" name="qty_<?= e($szKey) ?>[]" data-size="<?= e($szKey) ?>" class="form-control size-input" value="0">
                            </td>
                        <?php endforeach; ?>
                        <td class="num"><strong class="row-total-qty">0</strong></td>
                        <td>
                            <input type="number" min="0" step="100" name="unit_price[]" class="form-control unit-price-input text-right" value="0" style="margin-bottom:4px;">
                            <button type="button" class="btn btn-outline btn-sm toggle-size-price-btn" style="width:100%;font-size:11px;">Harga Beda</button>
                        </td>
                        <td class="num"><strong class="row-line-total">Rp 0</strong></td>
                        <td class="text-center">
                            <button type="button" class="btn btn-outline btn-sm remove-item-btn">&times;</button>
                        </td>
                    </tr>
                    <tr class="size-price-row row-highlight" style="display:none;">
                        <td colspan="2" style="font-size:11.5px;">
                            <strong>Tabel Harga Berbeda per Ukuran (Rp)</strong><br>
                            <small>Kosongkan / 0 jika ikut Harga Satuan utama</small>
                        </td>
                        <?php foreach (array_keys($sizes) as $szKey): ?>
                            <td>
                                <input type="number" min="0" step="500" name="price_<?= e($szKey) ?>[]" data-size="<?= e($szKey) ?>"
                                       class="form-control size-price-input text-right" style="width:74px;padding:4px;font-size:11.5px;" value="0" placeholder="0">
                            </td>
                        <?php endforeach; ?>
                        <td colspan="4" style="font-size:11.5px;color:#52525B;">
                            Otomatis mengalikan Qty &times; Harga per ukuran
                        </td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="two-col-layout">
        <div class="card card-strict">
            <div class="card-header">
                <h2 class="card-title">Diskon, DP &amp; Catatan Nota</h2>
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="form-group col-6">
                        <label class="form-label" for="discountInput">Diskon (Rp)</label>
                        <input type="number" min="0" step="100" name="discount" id="discountInput" class="form-control text-right"
                               value="<?= e($_POST['discount'] ?? '0') ?>">
                    </div>
                    <div class="form-group col-6">
                        <label class="form-label" for="dpAmountInput">DP / Pembayaran Awal (Rp)</label>
                        <input type="number" min="0" step="100" name="dp_amount" id="dpAmountInput" class="form-control text-right"
                               value="<?= e($_POST['dp_amount'] ?? '0') ?>">
                        <span class="form-hint">Isi 0 jika belum ada DP, atau isi penuh jika langsung Lunas.</span>
                    </div>
                    <div class="form-group col-12">
                        <label class="form-label" for="notesInput">Catatan Produksi / Pembayaran</label>
                        <textarea name="notes" id="notesInput" rows="3" class="form-control"
                                  placeholder="Misal: Deadline produksi 14 hari kerja, spesifikasi bordir/sablon..."><?= e($_POST['notes'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="summary-box">
            <h3 style="margin:0 0 12px;color:#FACC15;">Ringkasan Tagihan Nota</h3>
            <div class="summary-row">
                <span>Subtotal Item</span>
                <strong id="summarySubtotal">Rp 0</strong>
            </div>
            <div class="summary-row total">
                <span>Grand Total</span>
                <span id="summaryGrandTotal">Rp 0</span>
            </div>
            <div class="summary-row">
                <span>DP / Dibayar Awal</span>
                <strong id="summaryPaid">Rp 0</strong>
            </div>
            <div class="summary-row" style="color:#FEF9C3;">
                <span>Sisa Kekurangan</span>
                <strong id="summaryRemaining">Rp 0</strong>
            </div>
            <div class="summary-row">
                <span>Status Otomatis</span>
                <span class="badge badge-dp" id="summaryStatus">DP</span>
            </div>

            <div style="margin-top:18px;display:flex;gap:10px;">
                <button type="submit" class="btn btn-primary" style="flex:1;">Simpan &amp; Cetak Nota</button>
                <a href="invoices.php" class="btn btn-outline">Batal</a>
            </div>
        </div>
    </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>
