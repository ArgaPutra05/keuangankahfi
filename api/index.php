<?php
/**
 * Vercel Serverless PHP Dispatcher
 * Mengarahkan request /public/*.php dan /assets/* ke file proyek
 */

declare(strict_types=1);

$reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/public/index.php', PHP_URL_PATH) ?: '/public/index.php';

// Layani file statis di /assets/* (CSS, JS, PNG)
if (str_starts_with($reqPath, '/assets/')) {
    $relPath = substr($reqPath, strlen('/assets/'));
    if ($relPath === '' || str_contains($relPath, '..')) {
        http_response_code(403);
        exit;
    }
    $assetFile = __DIR__ . '/../assets/' . $relPath;
    if (!is_file($assetFile)) {
        http_response_code(404);
        echo 'Asset not found.';
        exit;
    }
    $ext = strtolower(pathinfo($assetFile, PATHINFO_EXTENSION));
    $mime = match ($ext) {
        'css'  => 'text/css; charset=utf-8',
        'js'   => 'application/javascript; charset=utf-8',
        'png'  => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'svg'  => 'image/svg+xml',
        default => 'application/octet-stream',
    };
    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=3600');
    readfile($assetFile);
    exit;
}

$allowedPages = [
    'login.php',
    'logout.php',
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
