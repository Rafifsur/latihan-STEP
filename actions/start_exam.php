<?php
/**
 * Start Practice, Exam Simulation, or Retry Incorrect Session
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectTo('pages/practice.php');
}

if (!verifyCsrfToken()) {
    setFlash('error', 'Token keamanan tidak valid. Silakan coba lagi.');
    redirectTo('pages/practice.php');
}

$user = currentUser();
$userId = $user['id'];
$pdo = getDB();

$examMode = trim((string) ($_POST['exam_mode'] ?? 'practice'));
$packageId = isset($_POST['package_id']) && $_POST['package_id'] !== '' ? (int) $_POST['package_id'] : 1;
$categoryId = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? (int) $_POST['category_id'] : null;
$scope = trim((string) ($_POST['scope'] ?? 'all'));
$sourceSessionId = isset($_POST['source_session_id']) ? (int) $_POST['source_session_id'] : 0;

if ($examMode !== 'retry_incorrect') {
    $pkg = getPackageById($pdo, $packageId);
    if (!$pkg) {
        setFlash('error', 'Paket soal tidak ditemukan.');
        redirectTo('pages/practice.php');
    }
    $pkgShort = formatPackageShortLabel($packageId);
}

$questionIds = [];
$sessionTitle = '';
$timeLimit = 0;

if ($examMode === 'simulation') {
    $categoryId = null;
    $sessionTitle = $pkgShort . ' — Full Exam Simulation (90 Soal)';
    $timeLimit = 7200; // 120 minutes total

    // Strict order: Category 1 (Listening 1-30), Category 2 (Structure 31-60), Category 3 (Reading 61-90)
    $stmt = $pdo->prepare('SELECT id FROM questions WHERE package_id = :pid ORDER BY category_id ASC, question_number ASC');
    $stmt->execute([':pid' => $packageId]);
    $questionIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
} elseif ($examMode === 'retry_incorrect') {
    $examMode = 'retry_incorrect';
    $chkStmt = $pdo->prepare('SELECT id, package_id, title, category_id FROM exam_sessions WHERE id = :sid AND user_id = :uid AND status = "completed"');
    $chkStmt->execute([':sid' => $sourceSessionId, ':uid' => $userId]);
    $srcSession = $chkStmt->fetch();

    if (!$srcSession) {
        setFlash('error', 'Sesi sumber untuk mengulang soal salah tidak ditemukan.');
        redirectTo('pages/history.php');
    }

    $qStmt = $pdo->prepare("
        SELECT ua.question_id
        FROM user_answers ua
        JOIN questions q ON q.id = ua.question_id
        WHERE ua.session_id = :sid
          AND (ua.selected_option IS NULL OR ua.is_correct = 0)
        ORDER BY q.question_number ASC
    ");
    $qStmt->execute([':sid' => $sourceSessionId]);
    $questionIds = array_map('intval', $qStmt->fetchAll(PDO::FETCH_COLUMN));

    if (empty($questionIds)) {
        setFlash('success', 'Hebat! Tidak ada soal yang salah atau kosong pada sesi tersebut.');
        redirectTo('pages/result.php?session_id=' . $sourceSessionId);
    }

    $packageId = $srcSession['package_id'] !== null ? (int) $srcSession['package_id'] : 1;
    $pkgShort = formatPackageShortLabel($packageId);
    $categoryId = $srcSession['category_id'] !== null ? (int) $srcSession['category_id'] : null;
    $sessionTitle = $pkgShort . ' — Retry Incorrect Questions (' . count($questionIds) . ' Soal)';
    $timeLimit = 0;
} else {
    $examMode = 'practice';
    if ($categoryId === null || !in_array($categoryId, [1, 2, 3], true)) {
        setFlash('error', 'Kategori latihan tidak valid.');
        redirectTo('pages/practice.php?package_id=' . $packageId);
    }

    $catStmt = $pdo->prepare('SELECT category_name FROM categories WHERE id = :id');
    $catStmt->execute([':id' => $categoryId]);
    $catName = (string) $catStmt->fetchColumn();

    $where = 'package_id = :pid AND category_id = :cid';
    $params = [':pid' => $packageId, ':cid' => $categoryId];
    $scopeLabel = 'Semua Soal';

    if ($categoryId === 1) {
        if ($scope === 'part_a') {
            $where .= ' AND question_number BETWEEN 1 AND 15';
            $scopeLabel = 'Part A: Short Conversations (1–15)';
        } elseif ($scope === 'part_b') {
            $where .= ' AND question_number BETWEEN 16 AND 22';
            $scopeLabel = 'Part B: Extended Conversations (16–22)';
        } elseif ($scope === 'part_c') {
            $where .= ' AND question_number BETWEEN 23 AND 30';
            $scopeLabel = 'Part C: Long Talks & Monologues (23–30)';
        } else {
            $scopeLabel = 'Full Section (1–30)';
        }
    } elseif ($categoryId === 2) {
        if ($scope === 'part_a') {
            $where .= ' AND question_number BETWEEN 31 AND 45';
            $scopeLabel = 'Part A: Sentence Completion (31–45)';
        } elseif ($scope === 'part_b') {
            $where .= ' AND question_number BETWEEN 46 AND 60';
            $scopeLabel = 'Part B: Error Identification (46–60)';
        } else {
            $scopeLabel = 'Full Section (31–60)';
        }
    } elseif ($categoryId === 3) {
        if ($scope === 'text_1') {
            $where .= ' AND question_number BETWEEN 61 AND 70';
            $scopeLabel = 'Passage 1 (61–70)';
        } elseif ($scope === 'text_2') {
            $where .= ' AND question_number BETWEEN 71 AND 80';
            $scopeLabel = 'Passage 2 (71–80)';
        } elseif ($scope === 'text_3') {
            $where .= ' AND question_number BETWEEN 81 AND 90';
            $scopeLabel = 'Passage 3 (81–90)';
        } else {
            $scopeLabel = 'Full Section (61–90)';
        }
    }

    $qStmt = $pdo->prepare("SELECT id FROM questions WHERE {$where} ORDER BY question_number ASC");
    $qStmt->execute($params);
    $questionIds = array_map('intval', $qStmt->fetchAll(PDO::FETCH_COLUMN));
    $sessionTitle = $pkgShort . ' — Practice: ' . $catName . ' — ' . $scopeLabel;
}

if (empty($questionIds)) {
    setFlash('error', 'Soal untuk sesi ini tidak ditemukan.');
    redirectTo('pages/practice.php?package_id=' . $packageId);
}

$pdo->beginTransaction();
try {
    $insSession = $pdo->prepare("
        INSERT INTO exam_sessions (user_id, exam_mode, package_id, category_id, title, start_time, time_limit, total_questions, status)
        VALUES (:uid, :mode, :pid, :cid, :title, NOW(), :time_limit, :total_q, 'in_progress')
    ");
    $insSession->execute([
        ':uid'        => $userId,
        ':mode'       => $examMode,
        ':pid'        => $packageId,
        ':cid'        => $categoryId,
        ':title'      => $sessionTitle,
        ':time_limit' => $timeLimit,
        ':total_q'    => count($questionIds),
    ]);
    $sessionId = (int) $pdo->lastInsertId();

    $insAns = $pdo->prepare("
        INSERT INTO user_answers (session_id, question_id, question_order, selected_option, is_correct, is_marked)
        VALUES (:sid, :qid, :qorder, NULL, 0, 0)
    ");
    foreach ($questionIds as $idx => $qid) {
        $insAns->execute([
            ':sid'    => $sessionId,
            ':qid'    => $qid,
            ':qorder' => $idx + 1,
        ]);
    }

    $pdo->commit();
    redirectTo('pages/exam.php?session_id=' . $sessionId);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('start_exam failed: ' . $e->getMessage());
    setFlash('error', 'Gagal memulai sesi latihan. Silakan coba lagi.');
    redirectTo('pages/practice.php');
}
