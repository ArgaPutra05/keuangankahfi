<?php
/**
 * Kalkulator Kebutuhan Kain & Belanja (Rumus Paten Spreadsheet + Multi-Warna)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$sizes = get_garment_sizes();
$products = [
    'PDH Lengan Panjang',
    'PDH Lengan Pendek',
    'PDH 2 Warna Lengan Panjang',
    'PDH 2 Warna Lengan Pendek',
    'PDH 2IN1',
    'Jasket',
    'Jaket Biasa',
    'Jaket Parka Kerodong',
    'Jaket Parka',
    'Jaket Bolak Balik',
    'Kaos Lengan Panjang',
    'Kaos Lengan Pendek',
    'Kaos Tunik',
    'Kaos Polo Lengan Panjang',
    'Kaos Polo Lengan Pendek',
    'Rompi Kerodong',
    'Rompi',
    'Almamater',
    'Jersey Full-Print Sublimation',
    'Lab Coat',
];

$fabrics = [
    ['name' => 'American', 'price' => 29500],
    ['name' => 'Nagata', 'price' => 41000],
    ['name' => 'Japan Drill', 'price' => 36000],
    ['name' => 'Sergio', 'price' => 46000],
    ['name' => 'Ripstok Ferlando / Halus / Tipis', 'price' => 45000],
    ['name' => 'Ripstok RO / Tebal', 'price' => 36000],
    ['name' => 'Twis', 'price' => 27000],
    ['name' => 'ERO', 'price' => 26000],
    ['name' => 'Lainnya (Manual)', 'price' => 45000],
];

$pageTitle = 'Kalkulator Kebutuhan Kain (Rumus Paten)';
$activePage = 'fabric_calc';
require __DIR__ . '/../includes/header.php';
?>

<div class="two-col-layout">
    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Rumus Paten Spreadsheet &mdash; Parameter Pesanan</h2>
        </div>
        <div class="card-body">
            <form id="fabricCalcForm" onsubmit="return false;">
                <div class="form-grid">
                    <div class="form-group col-12">
                        <label class="form-label" for="fcOrderName">Nama Pesanan (Pesanan Siapa) *</label>
                        <input type="text" id="fcOrderName" class="form-control" placeholder="Nama customer / instansi / komunitas">
                    </div>

                    <div class="form-group col-6">
                        <label class="form-label" for="fcProduct">Jenis Pesanan (Sheet RUMUS)</label>
                        <select id="fcProduct" class="form-control">
                            <?php foreach ($products as $prod): ?>
                                <option value="<?= e($prod) ?>" <?= $prod === 'PDH Lengan Pendek' ? 'selected' : '' ?>>
                                    <?= e($prod) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group col-4">
                        <label class="form-label" for="fcFabricType">Jenis Kain (Sheet Harga Kain)</label>
                        <select id="fcFabricType" class="form-control">
                            <?php foreach ($fabrics as $fb): ?>
                                <option value="<?= e($fb['name']) ?>" data-price="<?= (int)$fb['price'] ?>">
                                    <?= e($fb['name']) ?> (<?= e(format_rupiah($fb['price'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group col-2">
                        <label class="form-label" for="fcTolerance">Susut (%)</label>
                        <input type="number" id="fcTolerance" class="form-control text-right" min="0" max="30" step="0.5" value="0">
                    </div>

                    <div class="col-12">
                        <div class="form-label" style="margin-bottom:8px;">Jumlah Pesanan per Ukuran (S &ndash; XXXXL)</div>
                        <div style="display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:8px;">
                            <?php foreach ($sizes as $szKey => $szLabel): ?>
                                <div class="form-group">
                                    <label class="form-label text-center" for="fc_qty_<?= e($szKey) ?>"><?= e($szLabel) ?></label>
                                    <input type="number" min="0" id="fc_qty_<?= e($szKey) ?>" class="form-control text-center"
                                           value="<?= $szKey === 'l' ? '22' : '0' ?>">
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="col-12" style="margin-top:8px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;gap:8px;flex-wrap:wrap;">
                            <div class="form-label" style="margin:0;">Kombinasi Warna &amp; Lebar Kain (bisa tambah &gt; 1 warna)</div>
                            <button type="button" id="addFabricColorBtn" class="btn btn-primary btn-sm">+ Tambah Warna</button>
                        </div>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                <tr>
                                    <th>Warna Kain</th>
                                    <th class="num" style="width:120px;">Lebar Kain (cm)</th>
                                    <th class="num" style="width:110px;">Porsi (%)</th>
                                    <th class="num" style="width:135px;">Harga / Unit (Rp)</th>
                                    <th class="num" style="width:120px;">Kebutuhan</th>
                                    <th class="text-center" style="width:55px;">Hapus</th>
                                </tr>
                                </thead>
                                <tbody id="fabricColorsBody">
                                <tr class="fc-color-row">
                                    <td>
                                        <input type="text" class="form-control fc-color-name" placeholder="Contoh: Hitam" value="Utama">
                                    </td>
                                    <td>
                                        <input type="number" min="90" max="240" class="form-control text-right fc-color-width" value="150">
                                    </td>
                                    <td>
                                        <input type="number" min="1" max="100" step="1" class="form-control text-right fc-color-share" value="100">
                                    </td>
                                    <td>
                                        <input type="number" min="0" step="1" class="form-control text-right fc-color-price" value="29500">
                                    </td>
                                    <td class="num"><strong class="fc-color-out">0.00 m</strong></td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-outline btn-sm fc-remove-color">&times;</button>
                                    </td>
                                </tr>
                                </tbody>
                            </table>
                        </div>
                        <span class="form-hint">Untuk kombinasi 2 warna, klik <strong>+ Tambah Warna</strong> lalu atur porsi masing-masing (misal 70% badan dan 30% kombinasi).</span>
                    </div>
                </div>
            </form>

            <div class="note-box" style="margin-top:16px;">
                <strong>Rumus Paten Aktif:</strong>
                Standar sheet <code>RUMUS</code> &amp; <code>Harga Kain dll</code>
                (<code>PDH Lengan Pendek &times; 22 pcs = 26,4 m kain &amp; 176 kancing</code>;
                <code>Peles Rp 11.000/m</code>, <code>Furing Rp 20.000/m</code>, <code>Kancing Rp 63/pcs</code>, <code>Gabus Rp 1.000/pcs</code>).
            </div>
        </div>
    </div>

    <div class="summary-box">
        <h3 style="margin:0 0 14px;color:#FACC15;">Kebutuhan per @ (Hasil Paten)</h3>
        <div class="summary-row">
            <span>Nama Pesanan</span>
            <strong id="fcOutOrderName">-</strong>
        </div>
        <div class="summary-row">
            <span>Total Jumlah Pakaian</span>
            <strong id="fcOutQty">0 pcs</strong>
        </div>
        <div class="summary-row total">
            <span>Total Kebutuhan Kain</span>
            <span id="fcOutMeters">0.00 meter</span>
        </div>
        <div class="summary-row">
            <span>Konversi Yard (jika meter)</span>
            <strong id="fcOutYards">0.00 yard</strong>
        </div>

        <div id="fcOutColorList" style="margin:10px 0;padding:10px;background:rgba(255,255,255,0.07);border-radius:6px;font-size:12.5px;"></div>

        <div class="summary-row">
            <span>Kancing (Biasa / Besar / Kecil)</span>
            <strong id="fcOutButtons">0 pcs</strong>
        </div>
        <div class="summary-row">
            <span>Slerekan / Resleting</span>
            <strong id="fcOutZipper">-</strong>
        </div>
        <div class="summary-row">
            <span>Bahan Dalam (Peles / Furing)</span>
            <strong id="fcOutLining">-</strong>
        </div>
        <div class="summary-row">
            <span>Lain-Lain (Gabus Pundak)</span>
            <strong id="fcOutOther">-</strong>
        </div>
        <div class="summary-row total" style="color:#FEF9C3;">
            <span>Estimasi Total Belanja</span>
            <span id="fcOutCost">Rp 0</span>
        </div>

        <div style="margin-top:20px;display:flex;flex-direction:column;gap:10px;">
            <a id="copyToJournalBtn" href="journal.php#form-jurnal" class="btn btn-primary">
                Salin ke Belanja Kain &rarr;
            </a>
            <a href="invoice_create.php" class="btn btn-outline" style="background:#FFFFFF;color:#0B0B0C;">
                Buat Nota Pesanan
            </a>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
