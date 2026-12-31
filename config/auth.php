<?php
/**
 * Proteksi Autentikasi & Sesi Berbasis Cookie HMAC (Aman untuk XAMPP & Vercel Serverless)
 * Sistem Keuangan & Operasional Kahfi Konveksi
 */

declare(strict_types=1);

define('AUTH_COOKIE_NAME', 'kahfi_auth');
define('AUTH_TTL_SECONDS', 86400); // 24 jam

function auth_secret_key(): string
{
    $envSecret = getenv('APP_AUTH_SECRET');
    if (is_string($envSecret) && $envSecret !== '') {
        return $envSecret;
    }
    $dbPass = defined('DB_PASS') ? (string)DB_PASS : '';
    $dbUrl = getenv('DATABASE_URL') ?: '';
    return hash('sha256', 'kahfi-konveksi-auth-v1|' . $dbUrl . '|' . $dbPass);
}

function auth_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}

function auth_configured_user(): string
{
    $envUser = getenv('APP_ADMIN_USER');
    return (is_string($envUser) && trim($envUser) !== '') ? trim($envUser) : 'admin';
}

function auth_verify_credentials(string $username, string $password): bool
{
    $expectedUser = auth_configured_user();
    if (!hash_equals($expectedUser, trim($username))) {
        return false;
    }

    $envHash = getenv('APP_ADMIN_PASS_HASH');
    if (is_string($envHash) && $envHash !== '') {
        return password_verify($password, $envHash);
    }

    $envPass = getenv('APP_ADMIN_PASS');
    $expectedPass = (is_string($envPass) && $envPass !== '') ? $envPass : 'kahfi2026';
    return hash_equals($expectedPass, $password);
}

function auth_create_token(string $username): string
{
    $exp = time() + AUTH_TTL_SECONDS;
    $payload = base64_encode(json_encode([
        'u'   => $username,
        'exp' => $exp,
    ], JSON_UNESCAPED_UNICODE) ?: '{}');
    $sig = hash_hmac('sha256', $payload, auth_secret_key());
    return $payload . '.' . $sig;
}

function auth_parse_token(string $token): ?array
{
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2) {
        return null;
    }
    [$payload, $sig] = $parts;
    $expectedSig = hash_hmac('sha256', $payload, auth_secret_key());
    if (!hash_equals($expectedSig, $sig)) {
        return null;
    }
    $raw = base64_decode($payload, true);
    if ($raw === false) {
        return null;
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['u']) || empty($data['exp'])) {
        return null;
    }
    if ((int)$data['exp'] < time()) {
        return null;
    }
    return $data;
}

function auth_current_user(): ?string
{
    $cookie = $_COOKIE[AUTH_COOKIE_NAME] ?? '';
    if (!is_string($cookie) || $cookie === '') {
        return null;
    }
    $data = auth_parse_token($cookie);
    if ($data === null) {
        return null;
    }
    return (string)$data['u'];
}

function auth_login(string $username): void
{
    $token = auth_create_token($username);
    setcookie(AUTH_COOKIE_NAME, $token, [
        'expires'  => time() + AUTH_TTL_SECONDS,
        'path'     => '/',
        'secure'   => auth_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[AUTH_COOKIE_NAME] = $token;
    $_SESSION['username'] = $username;
    $_SESSION['user_name'] = $username;
}

function auth_logout(): void
{
    setcookie(AUTH_COOKIE_NAME, '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'secure'   => auth_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[AUTH_COOKIE_NAME], $_SESSION['username'], $_SESSION['user_name']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

// Jalankan guard otomatis untuk semua halaman kecuali login.php dan logout.php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
$currentScript = basename($currentPath !== '' ? $currentPath : ($_SERVER['SCRIPT_NAME'] ?? ''));

$activeAuthUser = auth_current_user();
if ($activeAuthUser !== null) {
    $_SESSION['username'] = $activeAuthUser;
    $_SESSION['user_name'] = $activeAuthUser;
}

if (!in_array($currentScript, ['login.php', 'logout.php'], true) && $activeAuthUser === null) {
    header('Location: login.php');
    exit;
}
