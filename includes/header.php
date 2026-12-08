<?php
/**
 * Shared HTML Header & Top Navigation Bar
 */

declare(strict_types=1);

$pageTitle = $pageTitle ?? APP_NAME;
$activePage = $activePage ?? '';
$user = currentUser();
$isExamPage = $isExamPage ?? false;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle) ?> — <?= h(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= h(appUrl('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="<?= $isExamPage ? 'exam-mode-body' : 'app-body' ?>">

<?php if ($user !== null && !$isExamPage): ?>
<div class="app-wrapper">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="main-content-area">
        <header class="topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-icon d-lg-none" id="sidebarToggleBtn" type="button" aria-label="Toggle Menu">
                    <i class="bi bi-list fs-4"></i>
                </button>
                <div class="d-flex align-items-center gap-2 d-lg-none">
                    <span class="brand-badge-sm">SM</span>
                    <span class="fw-bold text-navy"><?= h(APP_NAME) ?></span>
                </div>
                <div class="d-none d-lg-block">
                    <span class="topbar-page-label"><?= h($pageTitle) ?></span>
                </div>
            </div>

            <div class="d-flex align-items-center gap-3">
                <a href="<?= h(appUrl('pages/practice.php')) ?>" class="btn btn-sm btn-accent d-none sm-inline-flex d-md-inline-flex align-items-center gap-2">
                    <i class="bi bi-lightning-charge-fill"></i>
                    <span>Mulai Latihan</span>
                </a>
                <div class="dropdown">
                    <button class="btn profile-pill dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar-circle">
                            <?= h(strtoupper(substr($user['name'], 0, 1))) ?>
                        </span>
                        <span class="d-none d-sm-inline text-start">
                            <span class="d-block fw-semibold lh-1 profile-name"><?= h($user['name']) ?></span>
                            <small class="text-muted profile-email"><?= h($user['email']) ?></small>
                        </span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 mt-2">
                        <li class="px-3 py-2 border-bottom">
                            <div class="fw-semibold text-navy small"><?= h($user['name']) ?></div>
                            <div class="text-muted" style="font-size: 0.75rem;"><?= h($user['email']) ?></div>
                        </li>
                        <li>
                            <a class="dropdown-item py-2" href="<?= h(appUrl('pages/progress.php')) ?>">
                                <i class="bi bi-graph-up-arrow me-2 text-accent"></i>Learning Progress
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item py-2" href="<?= h(appUrl('pages/history.php')) ?>">
                                <i class="bi bi-clock-history me-2 text-navy"></i>Practice History
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form action="<?= h(appUrl('auth/logout.php')) ?>" method="POST" class="m-0">
                                <?= csrfField() ?>
                                <button type="submit" class="dropdown-item py-2 text-danger">
                                    <i class="bi bi-box-arrow-right me-2"></i>Logout
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <main class="page-container">
            <?php if ($msg = getFlash('success')): ?>
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?= h($msg) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if ($msg = getFlash('error')): ?>
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?= h($msg) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
<?php endif; ?>
