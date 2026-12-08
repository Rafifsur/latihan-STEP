<?php
/**
 * User Registration Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireGuest();

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $errors[] = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if ($name === '' || mb_strlen($name) < 2) {
            $errors[] = 'Nama lengkap minimal 2 karakter.';
        } elseif (mb_strlen($name) > 120) {
            $errors[] = 'Nama maksimal 120 karakter.';
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Alamat email tidak valid.';
        }

        if (strlen($password) < 6) {
            $errors[] = 'Password minimal 6 karakter.';
        }

        if ($password !== $confirm) {
            $errors[] = 'Konfirmasi password tidak cocok.';
        }

        if (empty($errors)) {
            $pdo = getDB();
            $check = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $check->execute([':email' => $email]);
            if ($check->fetch()) {
                $errors[] = 'Email ini sudah terdaftar. Silakan login atau gunakan email lain.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('INSERT INTO users (name, email, password) VALUES (:name, :email, :password)');
                $stmt->execute([
                    ':name'     => $name,
                    ':email'    => $email,
                    ':password' => $hash,
                ]);
                $newId = (int) $pdo->lastInsertId();
                loginUser([
                    'id'    => $newId,
                    'name'  => $name,
                    'email' => $email,
                ]);
                setFlash('success', 'Registrasi berhasil! Selamat belajar di STEP MASTER.');
                redirectTo('pages/dashboard.php');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun — <?= h(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= h(appUrl('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="auth-page">
    <div class="auth-card row g-0">
        <div class="col-lg-5 auth-hero-panel d-none d-lg-flex">
            <div>
                <div class="d-flex align-items-center gap-3 mb-4">
                    <div class="brand-logo-box">
                        <i class="bi bi-mortarboard-fill"></i>
                    </div>
                    <div>
                        <div class="brand-title fs-4"><?= h(APP_NAME) ?></div>
                        <div class="brand-sub"><?= h(APP_SUBTITLE) ?></div>
                    </div>
                </div>
                <h2 class="fw-bold mb-3" style="line-height: 1.3;">Mulai Perjalanan Target Skor STEP Anda</h2>
                <p class="text-white-50 mb-4">
                    Buat akun pribadi untuk menyimpan riwayat latihan, menganalisis kelemahan per skill, dan meninjau pembahasan lengkap.
                </p>
                <div class="d-flex flex-column gap-3 small">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-headphones text-accent"></i>
                        <span>Listening Comprehension (Soal 1–30 + TTS Practice)</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-diagram-3 text-accent"></i>
                        <span>Structure &amp; Written Expression (Soal 31–60)</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-book text-accent"></i>
                        <span>Reading Comprehension (3 Teks Akademis, Soal 61–90)</span>
                    </div>
                </div>
            </div>
            <div class="pt-4 border-top border-white border-opacity-10 small text-white-50">
                <?= h(APP_TAGLINE) ?>
            </div>
        </div>

        <div class="col-lg-7 auth-form-panel">
            <div class="d-flex align-items-center gap-2 mb-4 d-lg-none">
                <div class="brand-logo-box" style="width:36px;height:36px;font-size:1rem;">
                    <i class="bi bi-mortarboard-fill"></i>
                </div>
                <span class="fw-bold fs-5 text-navy"><?= h(APP_NAME) ?></span>
            </div>

            <h3 class="fw-bold text-navy mb-1">Buat Akun Baru</h3>
            <p class="text-muted mb-4">Gratis untuk belajar mandiri persiapan ujian STEP UNSOED.</p>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger border-0 small">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= h($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="" novalidate>
                <?= csrfField() ?>
                <div class="mb-3">
                    <label for="name" class="form-label fw-semibold small text-navy">Nama Lengkap</label>
                    <input type="text" class="form-control" id="name" name="name"
                           value="<?= h($name) ?>" placeholder="Contoh: Budi Santoso" required autofocus>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label fw-semibold small text-navy">Email</label>
                    <input type="email" class="form-control" id="email" name="email"
                           value="<?= h($email) ?>" placeholder="nama@unsoed.ac.id" required>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-sm-6">
                        <label for="password" class="form-label fw-semibold small text-navy">Password</label>
                        <input type="password" class="form-control" id="password" name="password"
                               placeholder="Minimal 6 karakter" required>
                    </div>
                    <div class="col-sm-6">
                        <label for="confirm_password" class="form-label fw-semibold small text-navy">Konfirmasi Password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                               placeholder="Ulangi password" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-accent w-100 py-2 mb-3">
                    <i class="bi bi-person-plus-fill me-2"></i>Daftar &amp; Masuk
                </button>
            </form>

            <div class="text-center small text-muted">
                Sudah memiliki akun?
                <a href="<?= h(appUrl('auth/login.php')) ?>" class="fw-semibold text-navy text-decoration-none">Login di sini</a>
            </div>
        </div>
    </div>
</body>
</html>
