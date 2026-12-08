<?php
/**
 * AJAX Endpoint: Save User Answer & Mark-for-Review State
 * Security: Never returns is_correct or explanation during Exam Simulation!
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!verifyCsrfToken()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$rawBody = file_get_contents('php://input');
$data = json_decode($rawBody ?: '{}', true);
if (!is_array($data)) {
    $data = $_POST;
}

$user = currentUser();
$userId = $user['id'];
$sessionId = (int) ($data['session_id'] ?? 0);
$questionId = (int) ($data['question_id'] ?? 0);

if ($sessionId <= 0 || $questionId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid session or question ID']);
    exit;
}

$pdo = getDB();

// Verify ownership and active status
$sessStmt = $pdo->prepare('SELECT id, exam_mode, status, time_limit, TIMESTAMPDIFF(SECOND, start_time, NOW()) AS elapsed FROM exam_sessions WHERE id = :sid AND user_id = :uid LIMIT 1');
$sessStmt->execute([':sid' => $sessionId, ':uid' => $userId]);
$session = $sessStmt->fetch();

if (!$session) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Session not found']);
    exit;
}

if ($session['status'] !== 'in_progress') {
    http_response_code(409);
    echo json_encode(['ok' => false, 'error' => 'Sesi ujian sudah diselesaikan.']);
    exit;
}

// Check if question belongs to this session
$uaStmt = $pdo->prepare('SELECT id, selected_option, is_marked FROM user_answers WHERE session_id = :sid AND question_id = :qid LIMIT 1');
$uaStmt->execute([':sid' => $sessionId, ':qid' => $questionId]);
$ua = $uaStmt->fetch();

if (!$ua) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Soal tidak terdaftar pada sesi ini']);
    exit;
}

$newOption = $ua['selected_option'];
$newMarked = (int) $ua['is_marked'];

if (array_key_exists('selected_option', $data)) {
    $opt = $data['selected_option'];
    if ($opt === null || $opt === '') {
        $newOption = null;
    } else {
        $opt = strtoupper(trim((string) $opt));
        if (!in_array($opt, ['A', 'B', 'C', 'D'], true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Pilihan jawaban tidak valid']);
            exit;
        }
        $newOption = $opt;
    }
}

if (array_key_exists('is_marked', $data)) {
    $newMarked = !empty($data['is_marked']) ? 1 : 0;
}

$upd = $pdo->prepare('UPDATE user_answers SET selected_option = :opt, is_marked = :marked WHERE id = :id');
$upd->execute([
    ':opt'    => $newOption,
    ':marked' => $newMarked,
    ':id'     => (int) $ua['id'],
]);

$response = [
    'ok'              => true,
    'question_id'     => $questionId,
    'selected_option' => $newOption,
    'is_marked'       => (bool) $newMarked,
];

// Practice Mode ONLY: allow checking explanation after answering an individual question
$reveal = !empty($data['reveal_explanation']);
if ($reveal) {
    if ($session['exam_mode'] === 'simulation') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Pembahasan tidak dapat dilihat selama Exam Simulation berlangsung.']);
        exit;
    }
    if ($newOption === null) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Pilih jawaban terlebih dahulu sebelum melihat pembahasan.']);
        exit;
    }

    $qInfoStmt = $pdo->prepare("
        SELECT q.skill, q.explanation, ao.option_label AS correct_option
        FROM questions q
        JOIN answer_options ao ON ao.question_id = q.id AND ao.is_correct = 1
        WHERE q.id = :qid
        LIMIT 1
    ");
    $qInfoStmt->execute([':qid' => $questionId]);
    $qInfo = $qInfoStmt->fetch();

    if ($qInfo) {
        $response['practice_feedback'] = [
            'correct_option' => $qInfo['correct_option'],
            'is_correct'     => ($newOption === $qInfo['correct_option']),
            'skill'          => $qInfo['skill'],
            'explanation'    => $qInfo['explanation'],
        ];
    }
}

echo json_encode($response);
