<?php
/**
 * Halaman Login Admin - Sistem Keuangan & Operasional Kahfi Konveksi
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
check_existing_auth();

// Jika sudah login, langsung ke dashboard
if (auth_current_user() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';
$usernameVal = '';
$loggedOut = isset($_GET['logged_out']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameVal = trim((string)($_POST['username'] ?? ''));
    $passwordVal = (string)($_POST['password'] ?? '');

    if ($usernameVal === '' || $passwordVal === '') {
        $error = 'Username dan password wajib diisi.';
    } elseif (auth_verify_credentials($usernameVal, $passwordVal)) {
        auth_login($usernameVal);
        try {
            $pdo = get_pdo();
            log_audit($pdo, 'LOGIN', 'auth', null, null, ['username' => $usernameVal]);
        } catch (Throwable) {
            // Abaikan error audit agar login tetap lancar
        }
        header('Location: index.php');
        exit;
    } else {
        $error = 'Username atau password salah.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin &mdash; <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/app.css?v=2">
    <style>
        body.login-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--kahfi-black);
            padding: 20px;
        }
        .login-card {
            width: 100%;
            max-width: 410px;
            background: var(--kahfi-white);
            border: 2px solid var(--kahfi-yellow);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: 0 20px 45px rgba(0, 0, 0, 0.45);
        }
        .login-head {
            background: var(--kahfi-charcoal);
            color: var(--kahfi-white);
            padding: 24px 26px;
            border-bottom: 4px solid var(--kahfi-yellow);
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .login-head img {
            width: 52px;
            height: 52px;
            object-fit: contain;
            border-radius: 10px;
            border: 1.5px solid var(--kahfi-yellow);
            background: var(--kahfi-black);
            padding: 3px;
        }
        .login-head h1 {
            margin: 0;
            font-size: 18px;
            font-weight: 800;
            letter-spacing: 0.03em;
        }
        .login-head p {
            margin: 3px 0 0;
            font-size: 12px;
            color: var(--kahfi-yellow);
            font-weight: 600;
        }
        .login-body {
            padding: 26px;
        }
        .login-footer {
            margin-top: 16px;
            text-align: center;
            font-size: 11.5px;
            color: var(--kahfi-muted);
        }
        .pw-wrap {
            position: relative;
        }
        .pw-toggle {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: transparent;
            border: none;
            font-size: 12px;
            font-weight: 700;
            color: var(--kahfi-muted);
            cursor: pointer;
        }
    </style>
</head>
<body class="login-page">
    <div class="login-card">
        <div class="login-head">
            <img src="../assets/img/logo-kahfi.png?v=2" alt="Logo Kahfi Konveksi"
                 onerror="this.style.display='none';">
            <div>
                <h1>KAHFI KONVEKSI</h1>
                <p>Sistem Keuangan &amp; Operasional</p>
            </div>
        </div>
        <div class="login-body">
            <?php if ($loggedOut): ?>
                <div class="alert alert-success" style="margin-bottom:14px;">
                    <span>Anda berhasil keluar (logout).</span>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" style="margin-bottom:14px;">
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" autocomplete="off">
                <div class="form-group" style="margin-bottom:14px;">
                    <label class="form-label" for="usernameInput">Username</label>
                    <input type="text" name="username" id="usernameInput" class="form-control" required autofocus
                           placeholder="Masukkan username" value="<?= e($usernameVal) ?>">
                </div>

                <div class="form-group" style="margin-bottom:18px;">
                    <label class="form-label" for="passwordInput">Password</label>
                    <div class="pw-wrap">
                        <input type="password" name="password" id="passwordInput" class="form-control" required
                               placeholder="Masukkan password" style="padding-right:64px;">
                        <button type="button" class="pw-toggle" onclick="const p=document.getElementById('passwordInput');const s=p.type==='password';p.type=s?'text':'password';this.textContent=s?'Sembunyi':'Lihat';">
                            Lihat
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%;padding:11px 16px;font-size:14px;">
                    Masuk ke Dashboard
                </button>
            </form>

            <p class="login-footer">
                Akses terlindungi &bull; Tahun Buku 2026
            </p>
        </div>
    </div>
</body>
</html>
