<?php
/**
 * Application Entry Point
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    redirectTo('pages/dashboard.php');
}

redirectTo('auth/login.php');
