<?php
/**
 * Logout Admin - Menghapus Cookie Autentikasi & Sesi
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

$user = auth_current_user();
if ($user !== null) {
    try {
        $pdo = get_pdo();
        log_audit($pdo, 'LOGOUT', 'auth', null, ['username' => $user], null);
    } catch (Throwable) {
        // Abaikan error audit saat logout
    }
}

auth_logout();
header('Location: login.php?logged_out=1');
exit;
