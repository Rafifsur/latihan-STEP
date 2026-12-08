<?php
/**
 * STEP MASTER - Database & Application Configuration
 * PHP Native + PDO (MySQL)
 */

declare(strict_types=1);

define('APP_NAME', 'STEP MASTER');
define('APP_SUBTITLE', 'English Proficiency Practice');
define('APP_TAGLINE', 'Practice Smarter, Improve Your English, Achieve Your Target Score.');

// Database configuration (Laragon / XAMPP default)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'step_practice_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Auto-detect BASE_URL regardless of folder name (/STEP, /step-master, or document root)
if (!defined('BASE_URL')) {
    $projectRootFs = str_replace('\\', '/', realpath(__DIR__ . '/..'));
    $docRootFs = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'])) : '';
    $baseUrl = '';
    if ($docRootFs !== '' && strpos($projectRootFs, $docRootFs) === 0) {
        $baseUrl = substr($projectRootFs, strlen($docRootFs));
    }
    $baseUrl = '/' . trim($baseUrl, '/');
    if ($baseUrl === '/') {
        $baseUrl = '';
    }
    define('BASE_URL', $baseUrl);
}

/**
 * Returns a shared PDO instance configured with strict error handling and prepared statements.
 */
function getDB(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        http_response_code(500);
        exit('Koneksi database gagal. Pastikan MySQL aktif dan database step_practice_db sudah diimpor.');
    }

    return $pdo;
}
