<?php
/**
 * Authentication, Session Management, and CSRF Protection
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => BASE_URL !== '' ? BASE_URL . '/' : '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Build an application URL relative to BASE_URL.
 */
function appUrl(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return (BASE_URL !== '' ? BASE_URL : '') . '/' . $clean;
}

/**
 * Redirect helper.
 */
function redirectTo(string $path): never
{
    header('Location: ' . appUrl($path));
    exit;
}

/**
 * Check if a user is currently authenticated.
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']) && is_int($_SESSION['user_id']) && $_SESSION['user_id'] > 0;
}

/**
 * Require authentication; redirects to login page if not signed in.
 */
function requireAuth(): void
{
    if (!isLoggedIn()) {
        $_SESSION['flash_error'] = 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.';
        redirectTo('auth/login.php');
    }
}

/**
 * Redirect authenticated users away from guest-only pages (login/register).
 */
function requireGuest(): void
{
    if (isLoggedIn()) {
        redirectTo('pages/dashboard.php');
    }
}

/**
 * Return current authenticated user info from session (or refresh from DB if needed).
 */
function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }
    return [
        'id'    => (int) $_SESSION['user_id'],
        'name'  => (string) ($_SESSION['user_name'] ?? 'Pengguna'),
        'email' => (string) ($_SESSION['user_email'] ?? ''),
    ];
}

/**
 * Log in user and regenerate session ID to prevent session fixation.
 */
function loginUser(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']    = (int) $user['id'];
    $_SESSION['user_name']  = (string) $user['name'];
    $_SESSION['user_email'] = (string) $user['email'];
}

/**
 * Generate or return the session CSRF token.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Render hidden CSRF input field for HTML forms.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Verify CSRF token from POST body or X-CSRF-Token header.
 */
function verifyCsrfToken(?string $token = null): bool
{
    if ($token === null) {
        $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }
    if (!is_string($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Flash message helpers.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash_' . $type] = $message;
}

function getFlash(string $type): ?string
{
    $key = 'flash_' . $type;
    if (!isset($_SESSION[$key])) {
        return null;
    }
    $msg = (string) $_SESSION[$key];
    unset($_SESSION[$key]);
    return $msg;
}
