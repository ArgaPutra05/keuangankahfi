<?php
/**
 * Sidebar Navigasi - Kahfi Konveksi
 */
$navItems = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'index.php', 'icon' => '&#9635;'],
    ['key' => 'invoice_create', 'label' => 'Buat Nota / Invoice', 'href' => 'invoice_create.php', 'icon' => '&#43;'],
    ['key' => 'invoices', 'label' => 'Daftar Nota & Piutang', 'href' => 'invoices.php', 'icon' => '&#9776;'],
    ['key' => 'journal_daily', 'label' => 'Jurnal Harian', 'href' => 'journal_daily.php', 'icon' => '&#9783;'],
    ['key' => 'sales_report', 'label' => 'Laporan Penjualan', 'href' => 'sales_report.php', 'icon' => '&#9733;'],
    ['key' => 'report_monthly', 'label' => 'Laporan Bulanan', 'href' => 'report_monthly.php', 'icon' => '&#9636;'],
    ['key' => 'journal', 'label' => 'Buku Kas / Jurnal', 'href' => 'journal.php', 'icon' => '&#9998;'],
    ['key' => 'fabric_calc', 'label' => 'Kalkulator Kain', 'href' => 'fabric_calc.php', 'icon' => '&#9881;'],
    ['key' => 'audit_backup', 'label' => 'Audit & Backup SQL', 'href' => 'audit_backup.php', 'icon' => '&#128190;'],
];
?>
<aside class="sidebar" id="appSidebar">
    <div class="sidebar-brand">
        <a href="index.php" class="brand-link">
            <img src="../assets/img/logo-kahfi.png?v=2" alt="Logo Kahfi Konveksi" class="brand-logo" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
            <span class="brand-logo-fallback" style="display:none;">K</span>
            <div class="brand-text">
                <span class="brand-name">KAHFI KONVEKSI</span>
                <span class="brand-meta">Keuangan &amp; Operasional</span>
            </div>
        </a>
        <button type="button" class="sidebar-close-btn" id="sidebarClose" aria-label="Tutup Menu">&times;</button>
    </div>

    <nav class="sidebar-nav" aria-label="Menu Utama">
        <div class="nav-section-label">MENU UTAMA</div>
        <?php foreach ($navItems as $item): ?>
            <a href="<?= e($item['href']) ?>"
               class="nav-link <?= ($activePage === $item['key']) ? 'active' : '' ?>">
                <span class="nav-icon"><?= $item['icon'] ?></span>
                <span class="nav-label"><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="fiscal-pill">
            <span class="dot-yellow"></span>
            <span>User: <strong><?= e(current_actor_name()) ?></strong> &bull; <strong>2026</strong></span>
        </div>
        <a href="logout.php" class="btn btn-outline btn-sm"
           style="width:100%;margin-top:8px;background:#FFFFFF;color:#0B0B0C;"
           onclick="return confirm('Keluar dari sistem?');">Keluar (Logout)</a>
        <p class="sidebar-note" style="margin-top:8px;">Jersey: Full-Print Sublimation<br>Kaos: Katun / Non-Katun</p>
    </div>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
