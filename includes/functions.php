<?php
/**
 * Shared Domain, Formatting, and Analytics Helper Functions
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * HTML-escape helper against XSS.
 */
function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Score interpretation badge and label (personal practice indicator, not official STEP passing standard).
 */
function getScoreInterpretation(float $score): array
{
    if ($score >= 90.0) {
        return ['label' => 'Excellent', 'badge' => 'success', 'color' => '#16a34a', 'note' => 'Penguasaan materi sangat kuat. Pertahankan konsistensi latihan!'];
    }
    if ($score >= 80.0) {
        return ['label' => 'Very Good', 'badge' => 'primary', 'color' => '#2563eb', 'note' => 'Performa sangat baik. Evaluasi beberapa soal yang masih keliru.'];
    }
    if ($score >= 70.0) {
        return ['label' => 'Good', 'badge' => 'info', 'color' => '#0284c7', 'note' => 'Pemahaman cukup baik. Tingkatkan ketelitian pada skill yang lemah.'];
    }
    if ($score >= 60.0) {
        return ['label' => 'Fair', 'badge' => 'warning', 'color' => '#d97706', 'note' => 'Cukup, namun masih perlu penguatan latihan terarah per kategori.'];
    }
    return ['label' => 'Needs Improvement', 'badge' => 'danger', 'color' => '#dc2626', 'note' => 'Perlu latihan lebih intensif dan peninjauan ulang konsep dasar.'];
}

/**
 * Format seconds into HH:MM:SS or MM min SS sec.
 */
function formatDuration(int $seconds): string
{
    $seconds = max(0, $seconds);
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    if ($h > 0) {
        return sprintf('%d jam %02d mnt %02d dtk', $h, $m, $s);
    }
    if ($m > 0) {
        return sprintf('%d mnt %02d dtk', $m, $s);
    }
    return sprintf('%d detik', $s);
}

/**
 * Format Error Identification sentences safely with underlined A/B/C/D target phrases.
 * Works after htmlspecialchars() so XSS protection remains intact.
 */
function renderErrorIdentificationHtml(string $questionText, array $options): string
{
    $safe = h($questionText);

    // Map option labels to their exact phrase
    foreach ($options as $opt) {
        $label = $opt['option_label'];
        $phrase = trim((string) $opt['option_text']);
        if ($phrase === '') {
            continue;
        }
        $safePhrase = h($phrase);

        // Special case for Q48: "one of the (A) largest (B) island" where (B) precedes "island"
        if ($label === 'B' && preg_match('/largest\s+\(B\)\s+' . preg_quote($safePhrase, '/') . '/u', $safe)) {
            $safe = preg_replace(
                '/largest\s+\(B\)\s+(' . preg_quote($safePhrase, '/') . ')/u',
                'largest <span class="err-marker">(B)</span> <span class="err-underline">$1</span>',
                $safe,
                1
            );
            continue;
        }

        // Special case for Q58: "a (C) truth" where (C) sits between "a" and "truth"
        if ($label === 'C' && $phrase === 'a truth' && preg_match('/a\s+\(C\)\s+truth/u', $safe)) {
            $safe = preg_replace(
                '/\b(a)\s+\(C\)\s+(truth)\b/u',
                '<span class="err-underline">$1</span> <span class="err-marker">(C)</span> <span class="err-underline">$2</span>',
                $safe,
                1
            );
            continue;
        }

        // Standard pattern: "<phrase> (X)"
        $pattern = '/(' . preg_quote($safePhrase, '/') . ')\s*\((' . preg_quote($label, '/') . ')\)/u';
        if (preg_match($pattern, $safe)) {
            $safe = preg_replace(
                $pattern,
                '<span class="err-underline">$1</span> <span class="err-marker">($2)</span>',
                $safe,
                1
            );
        }
    }

    return $safe;
}

/**
 * Render dialogue/monologue transcript with styled speaker names.
 */
function renderTranscriptHtml(?string $transcript): string
{
    if ($transcript === null || trim($transcript) === '') {
        return '';
    }
    $lines = preg_split('/\r\n|\r|\n/', trim($transcript));
    $html = '';
    foreach ($lines as $idx => $line) {
        $trimmed = trim($line);
        if ($trimmed === '') {
            continue;
        }
        if (preg_match('/^(Context|Man(?:\s*\([^)]+\))?|Woman(?:\s*\([^)]+\))?|Professor|Lecturer|Announcer|Maya|Rafi|Nanda|Archivist|Sinta|Bimo|Farah|Technician):\s*(.*)$/i', $trimmed, $m)) {
            $speaker = h($m[1]);
            $speech  = h($m[2]);
            $isContext = (strcasecmp($m[1], 'Context') === 0);
            $cls = $isContext ? 'transcript-line transcript-context' : 'transcript-line';
            $html .= '<div class="' . $cls . '" data-line-index="' . $idx . '">'
                   . '<span class="speaker-tag">' . $speaker . ':</span> '
                   . '<span class="speech-text">' . $speech . '</span>'
                   . '</div>';
        } else {
            $html .= '<div class="transcript-line" data-line-index="' . $idx . '">' . h($trimmed) . '</div>';
        }
    }
    return $html;
}

/**
 * Render multi-paragraph reading passage safely.
 */
function renderPassageHtml(?string $passageText): string
{
    if ($passageText === null || trim($passageText) === '') {
        return '';
    }
    $paragraphs = preg_split('/\r\n\r\n|\n\n/', trim($passageText));
    $out = '';
    foreach ($paragraphs as $p) {
        $p = trim($p);
        if ($p !== '') {
            $out .= '<p class="passage-paragraph">' . nl2br(h($p)) . '</p>';
        }
    }
    return $out;
}

/**
 * Human-readable label for exam mode.
 */
function formatExamModeLabel(string $mode, ?string $title = null): string
{
    if ($title !== null && trim($title) !== '') {
        return $title;
    }
    return match ($mode) {
        'simulation'      => 'Exam Simulation (90 Soal)',
        'practice'        => 'Practice Mode',
        'retry_incorrect' => 'Retry Incorrect Questions',
        default           => ucfirst($mode),
    };
}

/**
 * Compute per-category scores for a completed session.
 */
function getSessionCategoryBreakdown(PDO $pdo, int $sessionId): array
{
    $sql = "
        SELECT
            c.id AS category_id,
            c.category_name,
            COUNT(ua.id) AS total_questions,
            SUM(CASE WHEN ua.selected_option IS NOT NULL AND ua.is_correct = 1 THEN 1 ELSE 0 END) AS total_correct,
            SUM(CASE WHEN ua.selected_option IS NOT NULL AND ua.is_correct = 0 THEN 1 ELSE 0 END) AS total_wrong,
            SUM(CASE WHEN ua.selected_option IS NULL THEN 1 ELSE 0 END) AS total_unanswered
        FROM user_answers ua
        JOIN questions q ON q.id = ua.question_id
        JOIN categories c ON c.id = q.category_id
        WHERE ua.session_id = :session_id
        GROUP BY c.id, c.category_name
        ORDER BY c.id ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':session_id' => $sessionId]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $total = (int) $r['total_questions'];
        $corr  = (int) $r['total_correct'];
        $r['total_questions']  = $total;
        $r['total_correct']    = $corr;
        $r['total_wrong']      = (int) $r['total_wrong'];
        $r['total_unanswered'] = (int) $r['total_unanswered'];
        $r['score']            = $total > 0 ? round(($corr / $total) * 100, 2) : 0.0;
    }
    unset($r);

    return $rows;
}

/**
 * Convert raw section score (30 questions per category) to STEP 200-point section scale.
 * 3 categories × 200 max = 600 max total score (90 questions total: 30 Listening + 30 Structure + 30 Reading).
 */
function convertSectionToStep200(int $correct, int $total): array
{
    $maxScale = 200;
    $exactScore = $total > 0 ? ($correct / $total) * $maxScale : 0.0;

    return [
        'scaled'      => round($exactScore, 1),
        'scaled_int'  => (int) round($exactScore),
        'exact_score' => $exactScore,
        'max_scale'   => $maxScale,
    ];
}

/**
 * Interpretation descriptor for STEP 0 - 600 scale.
 */
function getStepScaleInterpretation(int $stepScore): array
{
    if ($stepScore >= 540) {
        return ['label' => 'Excellent', 'badge' => 'success', 'short' => '540–600 • Excellent'];
    }
    if ($stepScore >= 480) {
        return ['label' => 'Very Good', 'badge' => 'primary', 'short' => '480–539 • Very Good'];
    }
    if ($stepScore >= 420) {
        return ['label' => 'Good', 'badge' => 'info', 'short' => '420–479 • Good'];
    }
    if ($stepScore >= 360) {
        return ['label' => 'Fair', 'badge' => 'warning', 'short' => '360–419 • Fair'];
    }
    return ['label' => 'Needs Improvement', 'badge' => 'danger', 'short' => '< 360 • Perlu Latihan'];
}

/**
 * Calculate STEP score breakdown (Max 600 for 90 questions: 30 Listening + 30 Structure + 30 Reading).
 */
function calculateStepScoreSummary(PDO $pdo, int $sessionId): array
{
    $breakdown = getSessionCategoryBreakdown($pdo, $sessionId);
    $sections = [];
    $exactSum = 0.0;
    $totalCorrectAll = 0;
    $totalQuestionsAll = 0;

    foreach ($breakdown as $row) {
        $cid = (int) $row['category_id'];
        $corr = (int) $row['total_correct'];
        $tot  = (int) $row['total_questions'];
        $conv = convertSectionToStep200($corr, $tot);

        $row['step_section_score'] = $conv['scaled'];
        $row['step_section_int']   = $conv['scaled_int'];
        $row['exact_score']        = $conv['exact_score'];
        $row['max_scale']          = $conv['max_scale'];

        $sections[$cid] = $row;
        $exactSum += $conv['exact_score'];
        $totalCorrectAll += $corr;
        $totalQuestionsAll += $tot;
    }

    $hasAllThree = isset($sections[1], $sections[2], $sections[3]);
    $countSections = count($sections);

    if ($hasAllThree && $totalQuestionsAll > 0) {
        // S1 (max 200) + S2 (max 200) + S3 (max 200) = max 600
        // For 30+30+30 = 90 questions, this equals (Total Benar / 90) * 600
        $stepTotal = (int) round($exactSum);
        $stepTotal = max(0, min(600, $stepTotal));
    } elseif ($countSections > 0 && $totalQuestionsAll > 0) {
        // Partial / single-category practice: estimate equivalent 600-scale score
        $stepTotal = (int) round(($exactSum / $countSections) * 3);
        $stepTotal = max(0, min(600, $stepTotal));
    } else {
        $stepTotal = 0;
    }

    return [
        'is_full_step'        => $hasAllThree,
        'step_score'          => $stepTotal,
        'max_score'           => 600,
        'level'               => getStepScaleInterpretation($stepTotal),
        'sections'            => array_values($sections),
        'section_count'       => $countSections,
        'total_correct_all'   => $totalCorrectAll,
        'total_questions_all' => $totalQuestionsAll,
    ];
}

/**
 * Batch-compute STEP scores (max 600) for multiple completed sessions (for History/Dashboard).
 */
function getStepScoresForSessions(PDO $pdo, array $sessionIds): array
{
    $sessionIds = array_values(array_unique(array_filter(array_map('intval', $sessionIds), fn($id) => $id > 0)));
    if (empty($sessionIds)) {
        return [];
    }

    $ph = implode(',', array_fill(0, count($sessionIds), '?'));
    $sql = "
        SELECT
            ua.session_id,
            q.category_id,
            COUNT(ua.id) AS total_questions,
            SUM(CASE WHEN ua.selected_option IS NOT NULL AND ua.is_correct = 1 THEN 1 ELSE 0 END) AS total_correct
        FROM user_answers ua
        JOIN questions q ON q.id = ua.question_id
        WHERE ua.session_id IN ({$ph})
        GROUP BY ua.session_id, q.category_id
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($sessionIds);

    $grouped = [];
    foreach ($stmt->fetchAll() as $row) {
        $sid = (int) $row['session_id'];
        $cid = (int) $row['category_id'];
        $conv = convertSectionToStep200((int) $row['total_correct'], (int) $row['total_questions']);
        $grouped[$sid][$cid] = $conv['exact_score'];
    }

    $results = [];
    foreach ($grouped as $sid => $cats) {
        $hasAllThree = isset($cats[1], $cats[2], $cats[3]);
        $cnt = count($cats);
        $sum = array_sum($cats);
        if ($hasAllThree) {
            $total = (int) round($sum);
        } elseif ($cnt > 0) {
            $total = (int) round(($sum / $cnt) * 3);
        } else {
            $total = 0;
        }
        $total = max(0, min(600, $total));
        $results[$sid] = [
            'step_score'   => $total,
            'is_full_step' => $hasAllThree,
            'sections'     => $cats,
        ];
    }

    return $results;
}

/**
 * Return all active question packages.
 */
function getPackages(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT * FROM packages WHERE is_active = 1 ORDER BY id ASC');
    return $stmt->fetchAll();
}

/**
 * Fetch a single package by ID.
 */
function getPackageById(PDO $pdo, int $packageId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM packages WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $packageId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Short package badge label (e.g. "Paket 1").
 */
function formatPackageShortLabel(?int $packageId): string
{
    if ($packageId === null || $packageId <= 0) {
        return 'Paket 1';
    }
    return 'Paket ' . $packageId;
}

/**
 * Fetch user's category average scores across completed sessions (optionally filtered by package).
 */
function getUserCategoryStats(PDO $pdo, int $userId, ?int $packageId = null): array
{
    $pkgFilter = '';
    $params = [':user_id' => $userId];
    if ($packageId !== null && $packageId > 0) {
        $pkgFilter = ' AND q.package_id = :package_id';
        $params[':package_id'] = $packageId;
        $totalPerCategory = 30;
    } else {
        $pkgCount = (int) $pdo->query('SELECT COUNT(*) FROM packages WHERE is_active = 1')->fetchColumn();
        $totalPerCategory = max(1, $pkgCount) * 30;
    }

    $sql = "
        SELECT
            c.id AS category_id,
            c.category_name,
            COALESCE(stats.attempts, 0) AS attempts,
            COALESCE(stats.correct_count, 0) AS correct_count,
            COALESCE(stats.unique_questions, 0) AS unique_questions
        FROM categories c
        LEFT JOIN (
            SELECT
                q.category_id,
                COUNT(ua.id) AS attempts,
                SUM(CASE WHEN ua.selected_option IS NOT NULL AND ua.is_correct = 1 THEN 1 ELSE 0 END) AS correct_count,
                COUNT(DISTINCT CASE WHEN ua.selected_option IS NOT NULL THEN q.id END) AS unique_questions
            FROM user_answers ua
            JOIN exam_sessions es ON es.id = ua.session_id
            JOIN questions q ON q.id = ua.question_id
            WHERE es.user_id = :user_id AND es.status = 'completed'{$pkgFilter}
            GROUP BY q.category_id
        ) stats ON stats.category_id = c.id
        ORDER BY c.id ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $attempts = (int) $r['attempts'];
        $correct  = (int) $r['correct_count'];
        $r['attempts']           = $attempts;
        $r['correct_count']      = $correct;
        $r['unique_questions']   = (int) $r['unique_questions'];
        $r['total_in_bank']      = $totalPerCategory;
        $r['accuracy']           = $attempts > 0 ? round(($correct / $attempts) * 100, 1) : 0.0;
        $r['coverage']           = round(($r['unique_questions'] / $totalPerCategory) * 100, 1);
    }
    unset($r);

    return $rows;
}
