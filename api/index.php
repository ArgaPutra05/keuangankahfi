<?php
/**
 * Vercel Serverless PHP Dispatcher
 * Mengarahkan request /public/*.php ke file di direktori public/
 */

declare(strict_types=1);

$allowedPages = [
    'index.php',
    'invoice_create.php',
    'invoice_edit.php',
    'invoice_pay.php',
    'invoice_print.php',
    'invoices.php',
    'journal.php',
    'journal_daily.php',
    'sales_report.php',
    'report_monthly.php',
    'fabric_calc.php',
    'audit_backup.php',
];

$reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/public/index.php', PHP_URL_PATH) ?: '/public/index.php';
$page = basename($reqPath);

if ($page === '' || $page === 'public' || !str_ends_with($page, '.php')) {
    $page = 'index.php';
}

if (!in_array($page, $allowedPages, true)) {
    http_response_code(404);
    echo 'Halaman tidak ditemukan.';
    exit;
}

$targetFile = __DIR__ . '/../public/' . $page;
if (!file_exists($targetFile)) {
    http_response_code(404);
    echo 'File halaman tidak ditemukan.';
    exit;
}

chdir(__DIR__ . '/../public');
require $targetFile;
