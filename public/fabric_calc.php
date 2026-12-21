<?php
/**
 * Kalkulator Kebutuhan Kain & Salin ke Belanja Kain
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$sizes = get_garment_sizes();
$products = [
    'PDH',
    'PDL',
    'Almamater',
    'Jersey Full-Print Sublimation',
    'Kaos (Non-Katun)',
    'Vest',
    'Lab Coat',
];

$pageTitle = 'Kalkulator Kebutuhan Kain';
$activePage = 'fabric_calc';
require __DIR__ . '/../includes/header.php';
?>

<div class="two-col-layout">
    <div class="card card-strict">
        <div class="card-header card-header-dark">
            <h2 class="card-title">Parameter Produksi &amp; Qty Ukuran (S &ndash; XXXXL)</h2>
        </div>
        <div class="card-body">
            <form id="fabricCalcForm" onsubmit="return false;">
                <div class="form-grid">
                    <div class="form-group col-6">
                        <label class="form-label" for="fcProduct">Jenis Produk</label>
                        <select id="fcProduct" class="form-control">
                            <?php foreach ($products as $prod): ?>
                                <option value="<?= e($prod) ?>"><?= e($prod) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group col-3">
                        <label class="form-label" for="fcWidth">Lebar Kain (cm)</label>
                        <input type="number" id="fcWidth" class="form-control text-right" min="90" max="240" value="150">
                    </div>
                    <div class="form-group col-3">
                        <label class="form-label" for="fcTolerance">Toleransi Susut (%)</label>
                        <input type="number" id="fcTolerance" class="form-control text-right" min="0" max="30" step="0.5" value="5">
                    </div>

                    <div class="form-group col-12">
                        <label class="form-label" for="fcPricePerMeter">Estimasi Harga Kain per Meter (Rp, Opsional)</label>
                        <input type="number" id="fcPricePerMeter" class="form-control text-right" min="0" step="500" value="45000">
                    </div>

                    <div class="col-12">
                        <div class="form-label" style="margin-bottom:8px;">Jumlah Pesanan per Ukuran (pcs)</div>
                        <div style="display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:8px;">
                            <?php foreach ($sizes as $szKey => $szLabel): ?>
                                <div class="form-group">
                                    <label class="form-label text-center" for="fc_qty_<?= e($szKey) ?>"><?= e($szLabel) ?></label>
                                    <input type="number" min="0" id="fc_qty_<?= e($szKey) ?>" class="form-control text-center"
                                           value="<?= $szKey === 'l' ? '10' : '0' ?>">
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </form>

            <div class="note-box" style="margin-top:16px;">
                <strong>Catatan Perhitungan:</strong>
                Estimasi memperhitungkan konsumsi standar per jenis produk, faktor skala ukuran S&ndash;XXXXL, rasio lebar kain terhadap standar 150 cm, serta cadangan potong/susut (%).
            </div>
        </div>
    </div>

    <div class="summary-box">
        <h3 style="margin:0 0 14px;color:#FACC15;">Hasil Estimasi Kebutuhan Kain</h3>
        <div class="summary-row">
            <span>Total Jumlah Pakaian</span>
            <strong id="fcOutQty">0 pcs</strong>
        </div>
        <div class="summary-row total">
            <span>Kebutuhan Kain (Meter)</span>
            <span id="fcOutMeters">0.00 meter</span>
        </div>
        <div class="summary-row">
            <span>Konversi Yard (1 m = 1.09361 yd)</span>
            <strong id="fcOutYards">0.00 yard</strong>
        </div>
        <div class="summary-row" style="color:#FEF9C3;">
            <span>Estimasi Biaya Belanja Kain</span>
            <strong id="fcOutCost">Rp 0</strong>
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
