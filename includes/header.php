<?php
/**
 * Header Layout Utama - Kahfi Konveksi
 */
$pageTitle = $pageTitle ?? 'Dashboard Keuangan';
$activePage = $activePage ?? 'dashboard';
$flash = flash_get();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/app.css?v=2">
</head>
<body>
<div class="app-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="app-main">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="btn-icon mobile-menu-btn" id="sidebarToggle" aria-label="Buka Menu">
                    &#9776;
                </button>
                <div>
                    <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
                    <p class="topbar-subtitle"><?= e(APP_NAME) ?> &bull; Tahun Buku 2026</p>
                </div>
            </div>
            <div class="topbar-actions">
                <a href="invoice_create.php" class="btn btn-primary btn-sm">+ Buat Nota</a>
                <a href="journal.php#form-jurnal" class="btn btn-dark btn-sm">+ Catat Kas</a>
                <a href="logout.php" class="btn btn-outline btn-sm" onclick="return confirm('Keluar dari sistem?');">Keluar</a>
            </div>
        </header>

        <main class="content-area">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                    <span><?= e($flash['message']) ?></span>
                    <button type="button" class="alert-close" onclick="this.parentElement.remove()">&times;</button>
                </div>
            <?php endif; ?>
