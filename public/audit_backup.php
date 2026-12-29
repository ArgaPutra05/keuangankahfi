<?php
/**
 * Audit Log & Backup Database (.sql) Satu Klik - Kahfi Konveksi
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$pdo = get_pdo();
$errors = [];

// Backup .sql satu klik via POST + CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'backup_sql') {
    if (!verify_csrf()) {
        $errors[] = 'Sesi formulir tidak valid.';
    } else {
        log_audit($pdo, 'BACKUP_SQL', 'database', null, null, ['exported_at' => date('Y-m-d H:i:s')]);

        $filename = 'backup-kahfi-keuangan-' . date('Ymd-His') . '.sql';
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $out = fopen('php://output', 'w');
        fwrite($out, "-- Backup Database: " . DB_NAME . " (" . DB_DRIVER . ")\n");
        fwrite($out, "-- Tanggal Export: " . date('Y-m-d H:i:s') . "\n\n");

        if (db_is_pgsql()) {
            $tables = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename ASC")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                $safeTable = str_replace('"', '""', (string)$table);
                $rows = $pdo->query("SELECT * FROM \"{$safeTable}\"")->fetchAll(PDO::FETCH_ASSOC);
                if ($rows) {
                    $cols = array_map(static fn(string $c): string => '"' . str_replace('"', '""', $c) . '"', array_keys($rows[0]));
                    $colList = implode(', ', $cols);
                    foreach ($rows as $r) {
                        $vals = [];
                        foreach ($r as $v) {
                            $vals[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
                        }
                        fwrite($out, "INSERT INTO \"{$safeTable}\" ({$colList}) VALUES (" . implode(', ', $vals) . ");\n");
                    }
                    fwrite($out, "\n");
                }
            }
        } else {
            fwrite($out, "SET FOREIGN_KEY_CHECKS=0;\n\n");
            $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                $safeTable = str_replace('`', '``', (string)$table);
                $createRow = $pdo->query("SHOW CREATE TABLE `{$safeTable}`")->fetch(PDO::FETCH_NUM);
                if ($createRow && isset($createRow[1])) {
                    fwrite($out, "DROP TABLE IF EXISTS `{$safeTable}`;\n");
                    fwrite($out, $createRow[1] . ";\n\n");
                }

                $rows = $pdo->query("SELECT * FROM `{$safeTable}`")->fetchAll(PDO::FETCH_ASSOC);
                if ($rows) {
                    $cols = array_map(static fn(string $c): string => '`' . str_replace('`', '``', $c) . '`', array_keys($rows[0]));
                    $colList = implode(', ', $cols);

                    foreach ($rows as $r) {
                        $vals = [];
                        foreach ($r as $v) {
                            $vals[] = $v === null ? 'NULL' : $pdo->quote((string)$v);
                        }
                        fwrite($out, "INSERT INTO `{$safeTable}` ({$colList}) VALUES (" . implode(', ', $vals) . ");\n");
                    }
                    fwrite($out, "\n");
                }
            }
            fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\n");
        }
        fclose($out);
        exit;
    }
}

$logs = $pdo->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 100")->fetchAll();

$pageTitle = 'Audit Log & Backup SQL';
$activePage = 'audit_backup';
require __DIR__ . '/../includes/header.php';
?>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <div><?php foreach ($errors as $err) echo '<div>' . e($err) . '</div>'; ?></div>
    </div>
<?php endif; ?>

<div class="card card-strict">
    <div class="card-header card-header-dark">
        <h2 class="card-title">Backup Database (.sql) Satu Klik</h2>
    </div>
    <div class="card-body" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
        <div>
            <strong>Unduh Salinan Lengkap Database <code>kahfi_keuangan</code></strong>
            <p style="margin:4px 0 0;color:#52525B;">
                Mencakup seluruh tabel (<code>accounts</code>, <code>invoices</code>, <code>invoice_items</code>,
                <code>invoice_payments</code>, <code>journal_entries</code>, <code>order_hpp_costs</code>, dan <code>audit_logs</code>).
            </p>
        </div>
        <form method="post" data-allow-resubmit="1">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="backup_sql">
            <button type="submit" class="btn btn-primary">Download Backup .SQL</button>
        </form>
    </div>
</div>

<div class="card card-strict">
    <div class="card-header card-header-dark">
        <h2 class="card-title">Riwayat Audit Log (100 Aktivitas Terakhir)</h2>
    </div>
    <div class="table-responsive">
        <table class="table">
            <thead>
            <tr>
                <th>Waktu</th>
                <th>User</th>
                <th>Aksi</th>
                <th>Entitas</th>
                <th>Nilai Lama</th>
                <th>Nilai Baru</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!$logs): ?>
                <tr><td colspan="6" class="text-center">Belum ada aktivitas tercatat di audit_logs.</td></tr>
            <?php else: ?>
                <?php foreach ($logs as $lg): ?>
                    <tr>
                        <td style="white-space:nowrap;"><?= e(date('d/m/Y H:i:s', strtotime($lg['created_at']))) ?></td>
                        <td><strong><?= e($lg['actor_name']) ?></strong></td>
                        <td><span class="badge badge-dp"><?= e($lg['action']) ?></span></td>
                        <td><?= e($lg['entity_type']) ?><?= $lg['entity_id'] ? ' #' . (int)$lg['entity_id'] : '' ?></td>
                        <td><small style="word-break:break-word;"><?= e($lg['old_values'] ?: '-') ?></small></td>
                        <td><small style="word-break:break-word;"><?= e($lg['new_values'] ?: '-') ?></small></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
