<?php
/**
 * Server-Side Scoring Engine
 * Computes results strictly from answer_options.is_correct in MySQL.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

/**
 * Evaluates all user_answers in a session against answer_options and finalizes exam_sessions.
 */
function finalizeAndScoreSession(PDO $pdo, int $sessionId, int $userId): array
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM exam_sessions WHERE id = :id AND user_id = :uid FOR UPDATE');
        $stmt->execute([':id' => $sessionId, ':uid' => $userId]);
        $session = $stmt->fetch();

        if (!$session) {
            $pdo->rollBack();
            throw new RuntimeException('Sesi latihan tidak ditemukan.');
        }

        if ($session['status'] === 'completed') {
            $pdo->commit();
            return $session;
        }

        // Grade every answer server-side; NULL selected_option always receives is_correct = 0
        $gradeSql = "
            UPDATE user_answers ua
            LEFT JOIN answer_options ao
                ON ao.question_id = ua.question_id
               AND ao.option_label = ua.selected_option
               AND ao.is_correct = 1
            SET ua.is_correct = CASE
                WHEN ua.selected_option IS NOT NULL AND ao.id IS NOT NULL THEN 1
                ELSE 0
            END
            WHERE ua.session_id = :session_id
        ";
        $gradeStmt = $pdo->prepare($gradeSql);
        $gradeStmt->execute([':session_id' => $sessionId]);

        // Aggregate totals
        $aggSql = "
            SELECT
                COUNT(*) AS total_questions,
                SUM(CASE WHEN selected_option IS NOT NULL AND is_correct = 1 THEN 1 ELSE 0 END) AS total_correct,
                SUM(CASE WHEN selected_option IS NOT NULL AND is_correct = 0 THEN 1 ELSE 0 END) AS total_wrong,
                SUM(CASE WHEN selected_option IS NULL THEN 1 ELSE 0 END) AS total_unanswered
            FROM user_answers
            WHERE session_id = :session_id
        ";
        $aggStmt = $pdo->prepare($aggSql);
        $aggStmt->execute([':session_id' => $sessionId]);
        $agg = $aggStmt->fetch();

        $totalQ = (int) $agg['total_questions'];
        $totalCorrect = (int) $agg['total_correct'];
        $totalWrong = (int) $agg['total_wrong'];
        $totalUnanswered = (int) $agg['total_unanswered'];
        $finalScore = $totalQ > 0 ? round(($totalCorrect / $totalQ) * 100, 2) : 0.00;

        // Calculate duration via MySQL TIMESTAMPDIFF for timezone consistency
        $durStmt = $pdo->prepare('SELECT GREATEST(1, TIMESTAMPDIFF(SECOND, start_time, NOW())) AS elapsed FROM exam_sessions WHERE id = :id');
        $durStmt->execute([':id' => $sessionId]);
        $elapsed = (int) $durStmt->fetchColumn();
        $timeLimit = (int) $session['time_limit'];
        if ($timeLimit > 0 && $elapsed > $timeLimit) {
            $elapsed = $timeLimit;
        }

        $updSql = "
            UPDATE exam_sessions
            SET
                end_time = NOW(),
                duration = :duration,
                total_questions = :total_questions,
                total_correct = :total_correct,
                total_wrong = :total_wrong,
                total_unanswered = :total_unanswered,
                final_score = :final_score,
                status = 'completed'
            WHERE id = :id AND user_id = :uid
        ";
        $updStmt = $pdo->prepare($updSql);
        $updStmt->execute([
            ':duration'         => $elapsed,
            ':total_questions'  => $totalQ,
            ':total_correct'    => $totalCorrect,
            ':total_wrong'      => $totalWrong,
            ':total_unanswered' => $totalUnanswered,
            ':final_score'      => $finalScore,
            ':id'               => $sessionId,
            ':uid'              => $userId,
        ]);

        $pdo->commit();

        $stmt = $pdo->prepare('SELECT * FROM exam_sessions WHERE id = :id AND user_id = :uid');
        $stmt->execute([':id' => $sessionId, ':uid' => $userId]);
        return $stmt->fetch() ?: $session;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
