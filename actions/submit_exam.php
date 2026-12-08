<?php
/**
 * Submit Exam / Practice Session and Redirect to Server-Scored Results
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/calculate_score.php';

requireAuth();

$isAjax = (
    !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
) || (
    isset($_SERVER['CONTENT_TYPE']) && stripos($_SERVER['CONTENT_TYPE'], 'application/json') !== false
);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($isAjax) {
        http_response_code(405);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
        exit;
    }
    redirectTo('pages/dashboard.php');
}

if (!verifyCsrfToken()) {
    if ($isAjax) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
        exit;
    }
    setFlash('error', 'Token keamanan tidak valid.');
    redirectTo('pages/dashboard.php');
}

$rawBody = file_get_contents('php://input');
$jsonBody = json_decode($rawBody ?: '{}', true);
$sessionId = (int) ($_POST['session_id'] ?? ($jsonBody['session_id'] ?? 0));

if ($sessionId <= 0) {
    if ($isAjax) {
        http_response_code(400);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Invalid session ID']);
        exit;
    }
    setFlash('error', 'ID sesi tidak valid.');
    redirectTo('pages/dashboard.php');
}

$user = currentUser();
$pdo = getDB();

try {
    finalizeAndScoreSession($pdo, $sessionId, $user['id']);
    $redirectUrl = appUrl('pages/result.php?session_id=' . $sessionId);

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'redirect_url' => $redirectUrl]);
        exit;
    }
    header('Location: ' . $redirectUrl);
    exit;
} catch (Throwable $e) {
    error_log('submit_exam error: ' . $e->getMessage());
    if ($isAjax) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Gagal menghitung nilai ujian.']);
        exit;
    }
    setFlash('error', 'Gagal menyelesaikan sesi ujian.');
    redirectTo('pages/dashboard.php');
}
