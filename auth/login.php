<?php
/**
 * Login Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireGuest();

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $errors[] = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Masukkan alamat email yang valid.';
        }
        if ($password === '') {
            $errors[] = 'Password wajib diisi.';
        }

        if (empty($errors)) {
            $pdo = getDB();
            $stmt = $pdo->prepare('SELECT id, name, email, password FROM users WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                loginUser($user);
                setFlash('success', 'Selamat datang kembali, ' . $user['name'] . '!');
                redirectTo('pages/dashboard.php');
            } else {
                $errors[] = 'Email atau password salah.';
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
    <title>Login — <?= h(APP_NAME) ?></title>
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
                <h2 class="fw-bold mb-3" style="line-height: 1.3;">Persiapan Mandiri Ujian STEP UNSOED</h2>
                <p class="text-white-50 mb-4">
                    <?= h(APP_TAGLINE) ?>
                </p>
                <div class="d-flex flex-column gap-3 small">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-check-circle-fill text-accent"></i>
                        <span>90 Soal Asli Practice Booklet (Listening, Structure, Reading)</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-check-circle-fill text-accent"></i>
                        <span>Simulasi Ujian dengan Timer &amp; Penilaian Otomatis</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-check-circle-fill text-accent"></i>
                        <span>Pembahasan Akademis &amp; Pelacakan Perkembangan Skill</span>
                    </div>
                </div>
            </div>
            <div class="pt-4 border-top border-white border-opacity-10 small text-white-50">
                UPT Bahasa UNSOED &bull; Practice Booklet Edition
            </div>
        </div>

        <div class="col-lg-7 auth-form-panel">
            <div class="d-flex align-items-center gap-2 mb-4 d-lg-none">
                <div class="brand-logo-box" style="width:36px;height:36px;font-size:1rem;">
                    <i class="bi bi-mortarboard-fill"></i>
                </div>
                <span class="fw-bold fs-5 text-navy"><?= h(APP_NAME) ?></span>
            </div>

            <h3 class="fw-bold text-navy mb-1">Masuk ke Akun Anda</h3>
            <p class="text-muted mb-4">Lanjutkan latihan dan pantau skor persiapan STEP Anda.</p>

            <?php if ($msg = getFlash('success')): ?>
                <div class="alert alert-success border-0 small"><i class="bi bi-check-circle-fill me-2"></i><?= h($msg) ?></div>
            <?php endif; ?>
            <?php if ($msg = getFlash('error')): ?>
                <div class="alert alert-warning border-0 small"><i class="bi bi-exclamation-circle-fill me-2"></i><?= h($msg) ?></div>
            <?php endif; ?>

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
                    <label for="email" class="form-label fw-semibold small text-navy">Email</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-envelope text-muted"></i></span>
                        <input type="email" class="form-control border-start-0" id="email" name="email"
                               value="<?= h($email) ?>" placeholder="nama@unsoed.ac.id" required autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label fw-semibold small text-navy">Password</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-lock text-muted"></i></span>
                        <input type="password" class="form-control border-start-0" id="password" name="password"
                               placeholder="Masukkan password" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-navy w-100 py-2 mb-3">
                    <i class="bi bi-box-arrow-in-right me-2"></i>Login Sekarang
                </button>
            </form>

            <div class="bg-light rounded-3 p-3 small mb-3 border">
                <div class="fw-semibold text-navy mb-1"><i class="bi bi-info-circle text-accent me-1"></i>Akun Uji Coba (Demo):</div>
                <div>Email: <code>student@unsoed.ac.id</code> &bull; Password: <code>stepmaster123</code></div>
            </div>

            <div class="text-center small text-muted">
                Belum punya akun?
                <a href="<?= h(appUrl('auth/register.php')) ?>" class="fw-semibold text-accent text-decoration-none">Daftar Akun Baru</a>
            </div>
        </div>
    </div>
</body>
</html>
