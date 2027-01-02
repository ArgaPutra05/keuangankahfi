<?php
/**
 * Helper Umum: Format Rupiah, Generator Nomor Invoice, Filter Tanggal, CSRF, Flash, & Auth Hook
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Identitas usaha default (digunakan di kop invoice & header)
 */
define('APP_NAME', getenv('APP_NAME') ?: 'Kahfi Konveksi');
define('APP_TAGLINE', getenv('APP_TAGLINE') ?: 'Garment • Sablon • Jersey Full-Print Sublimation');
define('APP_ADDRESS', getenv('APP_ADDRESS') ?: 'Jl. Raya Konveksi No. 18, Indonesia');
define('APP_PHONE', getenv('APP_PHONE') ?: '0812-0000-0000');

/**
 * Integrasi proteksi sesi opsional jika terdapat modul login PHP eksisting.
 * Tidak mengubah kontrak login eksisting jika ada.
 */
function check_existing_auth(): void
{
    $authFile = __DIR__ . '/../config/auth.php';
    if (file_exists($authFile)) {
        require_once $authFile;
    }
}

/**
 * Escaping output untuk mencegah XSS.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Format angka ke mata uang Rupiah (contoh: Rp 1.250.000).
 */
function format_rupiah(float|int|string $amount): string
{
    $num = (float)$amount;
    $prefix = $num < 0 ? '-Rp ' : 'Rp ';
    return $prefix . number_format(abs($num), 0, ',', '.');
}

/**
 * Parsing input angka Rupiah/desimal dari form menjadi float aman.
 */
function parse_money(mixed $input): float
{
    if (is_int($input) || is_float($input)) {
        return max(0.0, (float)$input);
    }
    $raw = trim((string)$input);
    if ($raw === '') {
        return 0.0;
    }
    // Hapus Rp, spasi, dan pemisah ribuan titik jika format Indonesia
    $cleaned = str_replace(['Rp', 'rp', ' ', '.'], '', $raw);
    $cleaned = str_replace(',', '.', $cleaned);
    $val = is_numeric($cleaned) ? (float)$cleaned : 0.0;
    return max(0.0, $val);
}

/**
 * Generator nomor invoice format KHF-YYYYMM-XXXX secara berurutan.
 * Sebaiknya dipanggil di dalam transaksi database.
 */
function generate_invoice_no(PDO $pdo, string $invoiceDate): string
{
    $ts = strtotime($invoiceDate) ?: time();
    $ym = date('Ym', $ts);
    $prefix = 'KHF-' . $ym . '-';

    $stmt = $pdo->prepare(
        "SELECT invoice_no FROM invoices WHERE invoice_no LIKE :prefix ORDER BY invoice_no DESC LIMIT 1 FOR UPDATE"
    );
    $stmt->execute([':prefix' => $prefix . '%']);
    $lastNo = $stmt->fetchColumn();

    $nextSeq = 1;
    if (is_string($lastNo) && str_starts_with($lastNo, $prefix)) {
        $seqPart = (int)substr($lastNo, strlen($prefix));
        $nextSeq = $seqPart + 1;
    }

    return $prefix . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT);
}

/**
 * Helper filter tanggal Harian (YYYY-MM-DD), Bulanan (YYYY-MM), atau Rentang Tanggal (start_date - end_date).
 */
function get_date_filter(array $query, string $column = 'entry_date'): array
{
    $rawMode = (string)($query['mode'] ?? 'monthly');
    $mode = in_array($rawMode, ['daily', 'monthly', 'range'], true) ? $rawMode : 'monthly';
    $date = trim((string)($query['date'] ?? date('Y-m-d')));
    $month = trim((string)($query['month'] ?? date('Y-m')));
    $startDate = trim((string)($query['start_date'] ?? date('Y-m-01')));
    $endDate = trim((string)($query['end_date'] ?? date('Y-m-d')));

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
        $startDate = date('Y-m-01');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        $endDate = date('Y-m-d');
    }
    if ($startDate > $endDate) {
        [$startDate, $endDate] = [$endDate, $startDate];
    }

    if ($mode === 'daily') {
        return [
            'mode'       => 'daily',
            'date'       => $date,
            'month'      => substr($date, 0, 7),
            'start_date' => $date,
            'end_date'   => $date,
            'sql'        => "{$column} = :filter_date",
            'params'     => [':filter_date' => $date],
            'label'      => 'Harian: ' . date('d M Y', strtotime($date)),
        ];
    }

    if ($mode === 'range') {
        return [
            'mode'       => 'range',
            'date'       => $date,
            'month'      => substr($startDate, 0, 7),
            'start_date' => $startDate,
            'end_date'   => $endDate,
            'sql'        => "{$column} BETWEEN :start_date AND :end_date",
            'params'     => [
                ':start_date' => $startDate,
                ':end_date'   => $endDate,
            ],
            'label'      => 'Rentang: ' . date('d M Y', strtotime($startDate)) . ' s/d ' . date('d M Y', strtotime($endDate)),
        ];
    }

    $mStart = $month . '-01';
    $mEnd = date('Y-m-t', strtotime($mStart));

    return [
        'mode'       => 'monthly',
        'date'       => $date,
        'month'      => $month,
        'start_date' => $mStart,
        'end_date'   => $mEnd,
        'sql'        => "{$column} BETWEEN :start_date AND :end_date",
        'params'     => [
            ':start_date' => $mStart,
            ':end_date'   => $mEnd,
        ],
        'label'      => 'Bulanan: ' . date('F Y', strtotime($mStart)),
    ];
}

/**
 * Hitung subtotal baris item nota dengan dukungan harga berbeda per ukuran (S - XXXXL).
 */
function calculate_item_line_total(array $qtyMap, float $basePrice, array $sizePrices): float
{
    $total = 0.0;
    foreach ($qtyMap as $sz => $qty) {
        $q = max(0, (int)$qty);
        $override = isset($sizePrices[$sz]) ? (float)$sizePrices[$sz] : 0.0;
        $effectivePrice = $override > 0 ? $override : $basePrice;
        $total += ($q * $effectivePrice);
    }
    return $total;
}

/**
 * Daftar klasifikasi penjualan & produksi resmi Kahfi Konveksi.
 * (Produksi Kaos disatukan menjadi 1 kategori)
 */
function get_business_categories(): array
{
    return [
        'Penjualan',
        'Belanja Kain',
        'Belanja Bahan',
        'Produksi Jahit',
        'Produksi Bordir',
        'Produksi Jersey (Full-Print Sublimation)',
        'Produksi Kaos',
        'Produksi Sablon',
        'Produksi Lanyard',
        'Operasional & Umum',
    ];
}

/**
 * Daftar kategori klasifikasi untuk form Jurnal Harian (Pendapatan / Pengeluaran).
 */
function get_journal_categories(): array
{
    return ['Pendapatan', 'Pengeluaran'];
}

/**
 * Daftar kategori untuk Nota / Invoice (hanya Penjualan).
 */
function get_invoice_categories(): array
{
    return ['Penjualan'];
}

/**
 * Daftar ukuran standar konveksi.
 */
function get_garment_sizes(): array
{
    return ['s' => 'S', 'm' => 'M', 'l' => 'L', 'xl' => 'XL', 'xxl' => 'XXL', 'xxxl' => 'XXXL', 'xxxxl' => 'XXXXL'];
}

/**
 * Mengambil seluruh akun aktif TAHUN 2026 dari database.
 */
function get_accounts(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT id, code, name, type, normal_balance FROM accounts WHERE is_active = 1 ORDER BY code ASC, id ASC");
    return $stmt->fetchAll();
}

/**
 * Mencari ID akun berdasarkan nama persis.
 */
function get_account_id_by_name(PDO $pdo, string $name): ?int
{
    $stmt = $pdo->prepare("SELECT id FROM accounts WHERE name = :name LIMIT 1");
    $stmt->execute([':name' => $name]);
    $id = $stmt->fetchColumn();
    return $id !== false ? (int)$id : null;
}

/**
 * Badge class semantik monokrom-kuning untuk status invoice.
 */
function status_badge_class(string $status): string
{
    return match ($status) {
        'Lunas'   => 'badge-lunas',
        'DP'      => 'badge-dp',
        'Cicilan' => 'badge-cicilan',
        default   => 'badge-dp',
    };
}

/**
 * CSRF token helpers.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Flash message helpers.
 */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Mengambil nama user aktif dari sesi login eksisting (atau fallback 'Admin').
 */
function current_actor_name(): string
{
    foreach (['user_name', 'username', 'nama', 'name', 'admin_name'] as $key) {
        if (!empty($_SESSION[$key]) && is_string($_SESSION[$key])) {
            return trim($_SESSION[$key]);
        }
    }
    return 'Admin';
}

/**
 * Mencatat audit log (user, aksi, waktu, nilai lama & nilai baru).
 */
function log_audit(
    PDO $pdo,
    string $action,
    string $entityType,
    ?int $entityId = null,
    mixed $oldValues = null,
    mixed $newValues = null
): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO audit_logs (actor_name, action, entity_type, entity_id, old_values, new_values)
             VALUES (:actor_name, :action, :entity_type, :entity_id, :old_values, :new_values)"
        );
        $stmt->execute([
            ':actor_name'  => current_actor_name(),
            ':action'      => $action,
            ':entity_type' => $entityType,
            ':entity_id'   => $entityId,
            ':old_values'  => $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
            ':new_values'  => $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
        ]);
    } catch (Throwable) {
        // Jangan gagalkan transaksi utama jika tabel audit belum siap
    }
}

/**
 * Menentukan apakah akun termasuk akun non-tunai (Piutang, Hutang, CASHBACK, POIN)
 * agar kas aktual tidak tercampur saldo non-tunai.
 */
function is_non_cash_account_name(string $accountName): bool
{
    return in_array($accountName, ['Piutang', 'Hutang', 'CASHBACK', 'POIN'], true);
}

/**
 * Membentuk teks ringkasan tagihan siap salin untuk WhatsApp.
 */
function build_wa_invoice_summary(array $inv): string
{
    $lines = [
        '*RINGKASAN TAGIHAN - ' . strtoupper(APP_NAME) . '*',
        'No. Nota: *' . ($inv['invoice_no'] ?? '-') . '*',
        'Pelanggan: ' . ($inv['customer_name'] ?? '-'),
    ];
    if (!empty($inv['institution_name'])) {
        $lines[] = 'Instansi: ' . $inv['institution_name'];
    }
    $lines[] = 'Total Tagihan: *' . format_rupiah($inv['grand_total'] ?? 0) . '*';
    $lines[] = 'Sudah Dibayar (DP/Cicilan): ' . format_rupiah($inv['paid_amount'] ?? 0);
    $lines[] = 'Sisa Kekurangan: *' . format_rupiah($inv['remaining_amount'] ?? 0) . '*';
    $lines[] = 'Status: *' . strtoupper((string)($inv['status'] ?? 'DP')) . '*';
    if (!empty($inv['reject_note'])) {
        $lines[] = 'Catatan Retur/Reject: ' . $inv['reject_note'];
    }
    $lines[] = 'Terima kasih telah mempercayakan produksi konveksi Anda kepada kami.';

    return implode("\n", $lines);
}
