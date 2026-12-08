<?php
/**
 * Modern Navy-Blue Sidebar Navigation
 */

declare(strict_types=1);
?>
<aside class="app-sidebar" id="appSidebar">
    <div class="sidebar-header">
        <a href="<?= h(appUrl('pages/dashboard.php')) ?>" class="sidebar-brand text-decoration-none">
            <div class="brand-logo-box">
                <i class="bi bi-mortarboard-fill"></i>
            </div>
            <div>
                <div class="brand-title"><?= h(APP_NAME) ?></div>
                <div class="brand-sub">UNSOED STEP Prep</div>
            </div>
        </a>
        <button class="btn btn-sm text-white-50 d-lg-none" id="sidebarCloseBtn" type="button" aria-label="Close Sidebar">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <div class="sidebar-section-label">Menu Utama</div>
    <nav class="sidebar-nav">
        <a href="<?= h(appUrl('pages/dashboard.php')) ?>" class="sidebar-link <?= $activePage === 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-grid-1x2-fill"></i>
            <span>Dashboard</span>
        </a>
        <a href="<?= h(appUrl('pages/practice.php')) ?>" class="sidebar-link <?= $activePage === 'practice' ? 'active' : '' ?>">
            <i class="bi bi-journal-check"></i>
            <span>Practice Test</span>
        </a>
        <a href="<?= h(appUrl('pages/practice.php?tab=simulation')) ?>" class="sidebar-link <?= $activePage === 'simulation' ? 'active' : '' ?>">
            <i class="bi bi-stopwatch-fill"></i>
            <span>Exam Simulation</span>
            <span class="badge-pill-orange ms-auto">90 Soal</span>
        </a>
        <a href="<?= h(appUrl('pages/progress.php')) ?>" class="sidebar-link <?= $activePage === 'progress' ? 'active' : '' ?>">
            <i class="bi bi-bar-chart-line-fill"></i>
            <span>Learning Progress</span>
        </a>
        <a href="<?= h(appUrl('pages/history.php')) ?>" class="sidebar-link <?= $activePage === 'history' ? 'active' : '' ?>">
            <i class="bi bi-clock-history"></i>
            <span>Practice History</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-tip-card">
            <div class="small fw-semibold text-white mb-1"><i class="bi bi-award text-accent me-1"></i>Target STEP</div>
            <p class="mb-0 text-white-50" style="font-size: 0.76rem; line-height: 1.4;">
                Latih 30 Listening, 30 Structure, dan 30 Reading secara konsisten.
            </p>
        </div>
        <form action="<?= h(appUrl('auth/logout.php')) ?>" method="POST" class="mt-3">
            <?= csrfField() ?>
            <button type="submit" class="sidebar-link sidebar-logout w-100 border-0 bg-transparent text-start">
                <i class="bi bi-box-arrow-left"></i>
                <span>Logout</span>
            </button>
        </form>
    </div>
</aside>
<div class="sidebar-backdrop d-lg-none" id="sidebarBackdrop"></div>
