<?php
/**
 * Buku Kas / Jurnal Harian & Bulanan, Saldo Berjalan, Breakdown Rek, & Export CSV
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$pdo = get_pdo();
$accounts = get_accounts($pdo);
$categories = get_journal_categories();
$recentInvoices = $pdo->query("SELECT id, invoice_no, customer_name FROM invoices ORDER BY invoice_date DESC, id DESC LIMIT 100")->fetchAll();
$errors = [];

// Simpan entri jurnal baru
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Sesi formulir tidak valid.';
    } else {
        $entryDate = trim((string)($_POST['entry_date'] ?? date('Y-m-d')));
        $accountId = (int)($_POST['account_id'] ?? 0);
        $linkedInvoiceId = (int)($_POST['invoice_id'] ?? 0);
        $category = trim((string)($_POST['category'] ?? 'Pengeluaran'));
        $description = trim((string)($_POST['description'] ?? ''));
        $txType = ($_POST['tx_type'] ?? 'credit') === 'debit' ? 'debit' : 'credit';
        $amount = parse_money($_POST['amount'] ?? 0);
        $paymentMethod = trim((string)($_POST['payment_method'] ?? 'Tunai'));
        $receiptDataUri = null;

        if (!in_array($category, ['Pendapatan', 'Pengeluaran'], true)) {
            $category = $txType === 'debit' ? 'Pendapatan' : 'Pengeluaran';
        }

        // Upload foto nota opsional (disimpan sebagai base64 data URI agar aman di XAMPP & Vercel)
        if (!empty($_FILES['receipt_image']['tmp_name']) && is_uploaded_file($_FILES['receipt_image']['tmp_name'])) {
            $fileSize = (int)($_FILES['receipt_image']['size'] ?? 0);
            if ($fileSize > 2 * 1024 * 1024) {
                $errors[] = 'Ukuran foto nota maksimal 2 MB.';
            } else {
                $mime = '';
                if (function_exists('finfo_open')) {
                    $fi = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = $fi ? (string)finfo_file($fi, $_FILES['receipt_image']['tmp_name']) : '';
                    if ($fi) {
                        finfo_close($fi);
                    }
                } else {
                    $imgInfo = @getimagesize($_FILES['receipt_image']['tmp_name']);
                    $mime = is_array($imgInfo) ? (string)($imgInfo['mime'] ?? '') : '';
                }
                $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
                if (!in_array($mime, $allowedMimes, true)) {
                    $errors[] = 'Format foto nota harus JPG, PNG, atau WebP.';
                } else {
                    $rawImg = file_get_contents($_FILES['receipt_image']['tmp_name']);
                    if ($rawImg !== false) {
                        $receiptDataUri = 'data:' . $mime . ';base64,' . base64_encode($rawImg);
                    }
                }
            }
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $entryDate)) {
            $errors[] = 'Tanggal transaksi tidak valid.';
        }
        if ($accountId <= 0) {
            $errors[] = 'Pilih Rekening (Rek) terlebih dahulu.';
        }
        if ($description === '') {
            $errors[] = 'Keterangan / uraian transaksi wajib diisi.';
        }
        if ($amount <= 0) {
            $errors[] = 'Nominal transaksi harus lebih dari Rp 0.';
        }

        if (!$errors) {
            $stmtAccName = $pdo->prepare("SELECT name FROM accounts WHERE id = :id LIMIT 1");
            $stmtAccName->execute([':id' => $accountId]);
            $accName = (string)($stmtAccName->fetchColumn() ?: '');

            $debit = $txType === 'debit' ? $amount : 0.0;
            $credit = $txType === 'credit' ? $amount : 0.0;

            $stmt = $pdo->prepare(
                "INSERT INTO journal_entries (entry_date, invoice_id, account_id, category, description, debit, credit, payment_method, receipt_image, is_non_cash, is_correction)
                 VALUES (:entry_date, :invoice_id, :account_id, :category, :description, :debit, :credit, :payment_method, :receipt_image, 0, 0)"
            );
            $stmt->execute([
                ':entry_date'     => $entryDate,
                ':invoice_id'     => $linkedInvoiceId > 0 ? $linkedInvoiceId : null,
                ':account_id'     => $accountId,
                ':category'       => $category,
                ':description'    => $description,
                ':debit'          => $debit,
                ':credit'         => $credit,
                ':payment_method' => $paymentMethod,
                ':receipt_image'  => $receiptDataUri,
            ]);
            $newJournalId = (int)$pdo->lastInsertId();

            log_audit(
                $pdo,
                'CREATE_JOURNAL',
                'journal_entries',
                $newJournalId,
                null,
                [
                    'entry_date' => $entryDate,
                    'account'    => $accName,
                    'invoice_id' => $linkedInvoiceId > 0 ? $linkedInvoiceId : null,
                    'category'   => $category,
                    'debit'      => $debit,
                    'credit'     => $credit,
                ]
            );

            flash_set('success', 'Transaksi berhasil dicatat ke jurnal.');
            header('Location: journal.php?' . http_build_query([
                'mode'       => $_GET['mode'] ?? 'monthly',
                'date'       => $_GET['date'] ?? date('Y-m-d'),
                'month'      => $_GET['month'] ?? date('Y-m'),
                'start_date' => $_GET['start_date'] ?? date('Y-m-01'),
                'end_date'   => $_GET['end_date'] ?? date('Y-m-d'),
            ]));
            exit;
        }
    }
}

$filter = get_date_filter($_GET, 'j.entry_date');
$accountFilter = (int)($_GET['account_id'] ?? 0);

$where = [$filter['sql']];
$params = $filter['params'];

if ($accountFilter > 0) {
    $where[] = 'j.account_id = :account_filter';
    $params[':account_filter'] = $accountFilter;
}

$sqlEntries = "SELECT j.*, a.code AS account_code, a.name AS account_name
               FROM journal_entries j
               INNER JOIN accounts a ON a.id = j.account_id
               WHERE " . implode(' AND ', $where) . "
               ORDER BY j.entry_date ASC, j.id ASC";
$stmtEntries = $pdo->prepare($sqlEntries);
$stmtEntries->execute($params);
$entries = $stmtEntries->fetchAll();

// Export CSV jika diminta
if (($_GET['export'] ?? '') === 'csv') {
    $suffix = match ($filter['mode']) {
        'daily' => $filter['date'],
        'range' => $filter['start_date'] . '-sd-' . $filter['end_date'],
        default => $filter['month'],
    };
    $filename = 'jurnal-kahfi-' . $suffix . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM untuk Excel
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Tanggal', 'No. Ref', 'Kode Rek', 'Nama Rekening', 'Kategori', 'Uraian', 'Metode', 'Debit (Masuk)', 'Kredit (Keluar)', 'Saldo Berjalan']);

    $running = 0.0;
    foreach ($entries as $row) {
        $running += ((float)$row['debit'] - (float)$row['credit']);
        fputcsv($out, [
            $row['entry_date'],
            $row['ref_no'] ?? '',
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

// Saldo Awal Kas Aktual (hanya is_non_cash = 0 sebelum periode aktif)
$openingStartDate = $filter['start_date'];
$stmtOpenCash = $pdo->prepare(
    "SELECT COALESCE(SUM(debit - credit), 0) FROM journal_entries
     WHERE entry_date < :start_date AND is_non_cash = 0"
);
$stmtOpenCash->execute([':start_date' => $openingStartDate]);
$openingCashBalance = (float)$stmtOpenCash->fetchColumn();

// Hitung ringkasan Kas Aktual vs Non-Tunai (Piutang/Hutang/CASHBACK/POIN) & breakdown per Rek
$totalDebit = 0.0;
$totalCredit = 0.0;
$nonCashDebit = 0.0;
$nonCashCredit = 0.0;
$rekSummary = [];

foreach ($entries as $row) {
    $d = (float)$row['debit'];
    $c = (float)$row['credit'];
    if ((int)($row['is_non_cash'] ?? 0) === 1) {
        $nonCashDebit += $d;
        $nonCashCredit += $c;
    } else {
        $totalDebit += $d;
        $totalCredit += $c;
    }

    $rekKey = $row['account_code'] . ' - ' . $row['account_name'];
    if (!isset($rekSummary[$rekKey])) {
        $rekSummary[$rekKey] = ['debit' => 0.0, 'credit' => 0.0];
    }
    $rekSummary[$rekKey]['debit'] += $d;
    $rekSummary[$rekKey]['credit'] += $c;
}
$netBalance = $openingCashBalance + $totalDebit - $totalCredit;

// Prefill dari Kalkulator Kain (jika ada)
$prefillCategory = trim((string)($_GET['prefill_category'] ?? ''));
$prefillAccount = trim((string)($_GET['prefill_account'] ?? ''));
$prefillDesc = trim((string)($_GET['prefill_desc'] ?? ''));
$prefillCredit = trim((string)($_GET['prefill_credit'] ?? ''));

$pageTitle = 'Buku Kas / Jurnal Keuangan';
$activePage = 'journal';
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

<form method="get" class="filter-bar">
    <div class="form-group">
        <label class="form-label" for="modeSelect">Mode Laporan</label>
        <select name="mode" id="modeSelect" class="form-control" onchange="this.form.submit()">
            <option value="daily" <?= $filter['mode'] === 'daily' ? 'selected' : '' ?>>Laporan Harian</option>
            <option value="range" <?= $filter['mode'] === 'range' ? 'selected' : '' ?>>Rentang Tanggal</option>
            <option value="monthly" <?= $filter['mode'] === 'monthly' ? 'selected' : '' ?>>Rekap Bulanan</option>
        </select>
    </div>

    <?php if ($filter['mode'] === 'daily'): ?>
        <div class="form-group">
            <label class="form-label" for="dateInput">Tanggal</label>
            <input type="date" name="date" id="dateInput" class="form-control" value="<?= e($filter['date']) ?>">
        </div>
    <?php elseif ($filter['mode'] === 'range'): ?>
        <div class="form-group">
            <label class="form-label" for="startDateInput">Dari Tanggal</label>
            <input type="date" name="start_date" id="startDateInput" class="form-control" value="<?= e($filter['start_date']) ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="endDateInput">Sampai Tanggal</label>
            <input type="date" name="end_date" id="endDateInput" class="form-control" value="<?= e($filter['end_date']) ?>">
        </div>
    <?php else: ?>
        <div class="form-group">
            <label class="form-label" for="monthInput">Bulan</label>
            <input type="month" name="month" id="monthInput" class="form-control" value="<?= e($filter['month']) ?>">
        </div>
    <?php endif; ?>

    <div class="form-group">
        <label class="form-label" for="accountFilter">Filter Rekening (2026)</label>
        <select name="account_id" id="accountFilter" class="form-control">
            <option value="0">Semua Rekening</option>
            <?php foreach ($accounts as $acc): ?>
                <option value="<?= (int)$acc['id'] ?>" <?= $accountFilter === (int)$acc['id'] ? 'selected' : '' ?>>
                    <?= e($acc['code'] . ' - ' . $acc['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <button type="submit" class="btn btn-primary">Terapkan</button>
    <a href="journal.php?<?= e(http_build_query(['mode' => $filter['mode'], 'date' => $filter['date'], 'month' => $filter['month'], 'start_date' => $filter['start_date'], 'end_date' => $filter['end_date'], 'account_id' => $accountFilter, 'export' => 'csv'])) ?>"
       class="btn btn-dark">Export CSV</a>
</form>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Kas Aktual Masuk (Debit)</div>
        <div class="kpi-value"><?= e(format_rupiah($totalDebit)) ?></div>
        <div class="kpi-sub">Saldo Awal: <?= e(format_rupiah($openingCashBalance)) ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Kas Aktual Keluar (Kredit)</div>
        <div class="kpi-value"><?= e(format_rupiah($totalCredit)) ?></div>
        <div class="kpi-sub"><?= e($filter['label']) ?></div>
    </div>
    <div class="kpi-card kpi-highlight">
        <div class="kpi-label">Saldo Kas Aktual Akhir</div>
        <div class="kpi-value"><?= e(format_rupiah($netBalance)) ?></div>
        <div class="kpi-sub">Tidak tercampur saldo non-tunai</div>
    </div>
    <div class="kpi-card kpi-yellow">
        <div class="kpi-label">Mutasi Non-Tunai</div>
        <div class="kpi-value"><?= e(format_rupiah($nonCashDebit - $nonCashCredit)) ?></div>
        <div class="kpi-sub">Piutang / Hutang / CASHBACK / POIN</div>
    </div>
</div>

<div class="card card-strict" id="form-jurnal">
    <div class="card-header card-header-dark">
        <h2 class="card-title">Catat Transaksi Kas / Belanja / Produksi</h2>
    </div>
    <div class="card-body">
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div class="form-grid">
                <div class="form-group col-2">
                    <label class="form-label" for="entryDate">Tanggal *</label>
                    <input type="date" name="entry_date" id="entryDate" class="form-control" required
                           value="<?= e($_POST['entry_date'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="form-group col-2">
                    <label class="form-label" for="txType">Jenis Arus Kas *</label>
                    <select name="tx_type" id="txType" class="form-control">
                        <option value="credit" <?= ($prefillCredit !== '' || ($_POST['tx_type'] ?? 'credit') === 'credit') ? 'selected' : '' ?>>
                            Kredit (Uang Keluar)
                        </option>
                        <option value="debit" <?= (($_POST['tx_type'] ?? '') === 'debit' && $prefillCredit === '') ? 'selected' : '' ?>>
                            Debit (Uang Masuk)
                        </option>
                    </select>
                </div>
                <div class="form-group col-4">
                    <label class="form-label" for="accountId">Rekening (Rek) TAHUN 2026 *</label>
                    <select name="account_id" id="accountId" class="form-control" required>
                        <option value="">-- Pilih Rekening --</option>
                        <?php foreach ($accounts as $acc): ?>
                            <?php
                            $isSelected = false;
                            if (isset($_POST['account_id'])) {
                                $isSelected = ((int)$_POST['account_id'] === (int)$acc['id']);
                            } elseif ($prefillAccount !== '') {
                                $isSelected = (strcasecmp($prefillAccount, $acc['name']) === 0);
                            }
                            ?>
                            <option value="<?= (int)$acc['id'] ?>" <?= $isSelected ? 'selected' : '' ?>>
                                <?= e($acc['code'] . ' — ' . $acc['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group col-4">
                    <label class="form-label" for="categorySelect">Kategori Klasifikasi *</label>
                    <select name="category" id="categorySelect" class="form-control">
                        <?php foreach ($categories as $cat): ?>
                            <?php
                            $catSel = $_POST['category'] ?? ($prefillCategory === 'Penjualan' ? 'Pendapatan' : 'Pengeluaran');
                            ?>
                            <option value="<?= e($cat) ?>" <?= $catSel === $cat ? 'selected' : '' ?>>
                                <?= e($cat) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group col-3">
                    <label class="form-label" for="receiptImage">Upload Foto Nota (Opsional)</label>
                    <input type="file" name="receipt_image" id="receiptImage" class="form-control" accept="image/jpeg,image/png,image/webp">
                    <span class="form-hint">JPG / PNG / WebP, maks. 2 MB</span>
                </div>
                <div class="form-group col-4">
                    <label class="form-label" for="descInput">Uraian / Keterangan *</label>
                    <input type="text" name="description" id="descInput" class="form-control" required
                           placeholder="Tulis keterangan transaksi"
                           value="<?= e($_POST['description'] ?? $prefillDesc) ?>">
                </div>
                <div class="form-group col-3">
                    <label class="form-label" for="amountInput">Nominal (Rp) *</label>
                    <input type="number" min="1" step="1" name="amount" id="amountInput" class="form-control text-right" required
                           placeholder="0"
                           value="<?= e($_POST['amount'] ?? $prefillCredit) ?>">
                </div>
                <div class="form-group col-2">
                    <label class="form-label" for="pmSelect">Metode</label>
                    <select name="payment_method" id="pmSelect" class="form-control">
                        <?php foreach (['Tunai', 'Transfer Bank', 'QRIS'] as $pm): ?>
                            <option value="<?= e($pm) ?>"><?= e($pm) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group col-6">
                    <label class="form-label" for="linkedInvoiceId">Sambungkan ke Nota Penjualan (Opsional, untuk HPP)</label>
                    <select name="invoice_id" id="linkedInvoiceId" class="form-control">
                        <option value="0">-- Tidak disambungkan ke Nota tertentu --</option>
                        <?php foreach ($recentInvoices as $rinv): ?>
                            <option value="<?= (int)$rinv['id'] ?>">
                                <?= e($rinv['invoice_no'] . ' — ' . $rinv['customer_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-hint">Pilih nota jika ini biaya Belanja / Jahit / Bordir / Jersey / Kaos / Lanyard agar otomatis masuk HPP Laporan Penjualan.</span>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Simpan ke Buku Kas</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card card-strict">
    <div class="card-header card-header-dark">
        <h2 class="card-title">Buku Kas &amp; Saldo Berjalan (<?= e($filter['label']) ?>)</h2>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
            <tr>
                <th>Tanggal</th>
                <th>Foto Nota</th>
                <th>Rekening (Rek)</th>
                <th>Kategori</th>
                <th>Uraian</th>
                <th class="num">Debit (Masuk)</th>
                <th class="num">Kredit (Keluar)</th>
                <th class="num">Saldo Berjalan</th>
            </tr>
            </thead>
            <tbody>
            <tr class="row-highlight">
                <td colspan="7"><strong>Saldo Awal Kas Aktual (Sebelum <?= e(date('d/m/Y', strtotime($openingStartDate))) ?>)</strong></td>
                <td class="num"><strong><?= e(format_rupiah($openingCashBalance)) ?></strong></td>
            </tr>
            <?php if (!$entries): ?>
                <tr><td colspan="8" class="text-center">Belum ada transaksi pada periode ini.</td></tr>
            <?php else: ?>
                <?php $runningBalance = $openingCashBalance; ?>
                <?php foreach ($entries as $row): ?>
                    <?php
                    $isNonCashRow = (int)($row['is_non_cash'] ?? 0) === 1;
                    $isCorrRow = (int)($row['is_correction'] ?? 0) === 1;
                    if (!$isNonCashRow) {
                        $runningBalance += ((float)$row['debit'] - (float)$row['credit']);
                    }
                    ?>
                    <tr class="<?= $isNonCashRow ? 'row-highlight' : '' ?>">
                        <td><?= e(date('d/m/Y', strtotime($row['entry_date']))) ?></td>
                        <td class="text-center">
                            <?php if (!empty($row['receipt_image'])): ?>
                                <button type="button" class="btn btn-outline btn-sm view-receipt-btn"
                                        data-img="<?= e($row['receipt_image']) ?>">Lihat Nota</button>
                            <?php else: ?>
                                <small><?= e($row['ref_no'] ?: '-') ?></small>
                            <?php endif; ?>
                        </td>
                        <td><strong><?= e($row['account_code']) ?></strong> &mdash; <?= e($row['account_name']) ?></td>
                        <td><?= e($row['category']) ?></td>
                        <td>
                            <?= e($row['description']) ?>
                            <?php if ($isNonCashRow): ?>
                                <span class="badge badge-cicilan">NON-TUNAI</span>
                            <?php endif; ?>
                            <?php if ($isCorrRow): ?>
                                <span class="badge badge-dp">KOREKSI</span>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= (float)$row['debit'] > 0 ? e(format_rupiah($row['debit'])) : '-' ?></td>
                        <td class="num"><?= (float)$row['credit'] > 0 ? e(format_rupiah($row['credit'])) : '-' ?></td>
                        <td class="num">
                            <?= $isNonCashRow ? '<small>(Non-Tunai)</small>' : '<strong>' . e(format_rupiah($runningBalance)) . '</strong>' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($rekSummary): ?>
    <div class="card card-strict">
        <div class="card-header">
            <h2 class="card-title">Rekapitulasi Per Rekening (<?= e($filter['label']) ?>)</h2>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>Rekening</th>
                    <th class="num">Total Debit</th>
                    <th class="num">Total Kredit</th>
                    <th class="num">Selisih (Debit &minus; Kredit)</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rekSummary as $rekName => $vals): ?>
                    <tr>
                        <td><strong><?= e($rekName) ?></strong></td>
                        <td class="num"><?= e(format_rupiah($vals['debit'])) ?></td>
                        <td class="num"><?= e(format_rupiah($vals['credit'])) ?></td>
                        <td class="num"><strong><?= e(format_rupiah($vals['debit'] - $vals['credit'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
