<?php
/**
 * Review Answers & Academic Explanations Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAuth();

$user = currentUser();
$userId = $user['id'];
$pdo = getDB();

$sessionId = isset($_GET['session_id']) ? (int) $_GET['session_id'] : 0;
$filter = trim((string) ($_GET['filter'] ?? 'all')); // all | incorrect | correct

if ($sessionId <= 0) {
    setFlash('error', 'ID sesi tidak valid.');
    redirectTo('pages/history.php');
}

$sessStmt = $pdo->prepare('SELECT * FROM exam_sessions WHERE id = :sid AND user_id = :uid LIMIT 1');
$sessStmt->execute([':sid' => $sessionId, ':uid' => $userId]);
$session = $sessStmt->fetch();

if (!$session) {
    setFlash('error', 'Sesi tidak ditemukan.');
    redirectTo('pages/history.php');
}

if ($session['status'] !== 'completed') {
    redirectTo('pages/exam.php?session_id=' . $sessionId);
}

$sql = "
    SELECT
        ua.question_order,
        ua.selected_option,
        ua.is_correct,
        ua.is_marked,
        q.id AS question_id,
        q.category_id,
        c.category_name,
        q.passage_id,
        p.title AS passage_title,
        p.passage_text,
        q.question_number,
        q.skill,
        q.question_text,
        q.question_type,
        q.transcript,
        q.explanation
    FROM user_answers ua
    JOIN questions q ON q.id = ua.question_id
    JOIN categories c ON c.id = q.category_id
    LEFT JOIN passages p ON p.id = q.passage_id
    WHERE ua.session_id = :sid
    ORDER BY ua.question_order ASC
";
$stmt = $pdo->prepare($sql);
$stmt->execute([':sid' => $sessionId]);
$rows = $stmt->fetchAll();

// Fetch options including is_correct (safe because session is completed!)
$qIds = array_map(fn($r) => (int) $r['question_id'], $rows);
$optionsByQid = [];
if (!empty($qIds)) {
    $ph = implode(',', array_fill(0, count($qIds), '?'));
    $optStmt = $pdo->prepare("
        SELECT question_id, option_label, option_text, is_correct
        FROM answer_options
        WHERE question_id IN ({$ph})
        ORDER BY question_id ASC, option_label ASC
    ");
    $optStmt->execute($qIds);
    foreach ($optStmt->fetchAll() as $opt) {
        $optionsByQid[(int) $opt['question_id']][] = $opt;
    }
}

$incorrectCount = (int) $session['total_wrong'] + (int) $session['total_unanswered'];

// Filter items in PHP while preserving total counts
$filteredRows = array_filter($rows, function ($r) use ($filter) {
    if ($filter === 'incorrect') {
        return $r['selected_option'] === null || (int) $r['is_correct'] === 0;
    }
    if ($filter === 'correct') {
        return $r['selected_option'] !== null && (int) $r['is_correct'] === 1;
    }
    return true;
});

$pageTitle = 'Review & Pembahasan';
$activePage = 'history';
require __DIR__ . '/../includes/header.php';
?>

<!-- Top Summary & Actions -->
<div class="step-card p-4 mb-4">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <a href="<?= h(appUrl('pages/result.php?session_id=' . $sessionId)) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Ringkasan Skor
                </a>
                <span class="badge bg-accent text-white" style="background-color: #f97316 !important;">
                    <?= h(formatPackageShortLabel($session['package_id'] !== null ? (int) $session['package_id'] : 1)) ?>
                </span>
                <span class="badge bg-navy">Nilai: <?= number_format((float) $session['final_score'], 1) ?>%</span>
            </div>
            <h4 class="fw-bold text-navy mb-1"><?= h(formatExamModeLabel($session['exam_mode'], $session['title'])) ?></h4>
            <div class="small text-muted">
                <span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i><?= (int) $session['total_correct'] ?> Benar</span> &bull;
                <span class="text-danger fw-semibold"><i class="bi bi-x-circle-fill me-1"></i><?= (int) $session['total_wrong'] ?> Salah</span> &bull;
                <span class="text-secondary fw-semibold"><i class="bi bi-dash-circle-fill me-1"></i><?= (int) $session['total_unanswered'] ?> Kosong</span>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <?php if ($incorrectCount > 0): ?>
            <form method="POST" action="<?= h(appUrl('actions/start_exam.php')) ?>" class="m-0">
                <?= csrfField() ?>
                <input type="hidden" name="exam_mode" value="retry_incorrect">
                <input type="hidden" name="source_session_id" value="<?= $sessionId ?>">
                <button type="submit" class="btn btn-accent btn-sm px-3">
                    <i class="bi bi-arrow-repeat me-1"></i>Retry Incorrect Questions (<?= $incorrectCount ?>)
                </button>
            </form>
            <?php endif; ?>
            <a href="<?= h(appUrl('pages/practice.php')) ?>" class="btn btn-outline-navy btn-sm px-3">Practice Again</a>
            <a href="<?= h(appUrl('pages/dashboard.php')) ?>" class="btn btn-outline-secondary btn-sm px-3">Back to Dashboard</a>
        </div>
    </div>

    <!-- Filter Pills -->
    <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
        <a href="<?= h(appUrl('pages/review.php?session_id=' . $sessionId . '&filter=all')) ?>"
           class="btn btn-sm <?= $filter === 'all' ? 'btn-navy' : 'btn-outline-secondary' ?>">
            Review All Answers (<?= count($rows) ?>)
        </a>
        <a href="<?= h(appUrl('pages/review.php?session_id=' . $sessionId . '&filter=incorrect')) ?>"
           class="btn btn-sm <?= $filter === 'incorrect' ? 'btn-danger' : 'btn-outline-danger' ?>">
            Salah &amp; Kosong (<?= $incorrectCount ?>)
        </a>
        <a href="<?= h(appUrl('pages/review.php?session_id=' . $sessionId . '&filter=correct')) ?>"
           class="btn btn-sm <?= $filter === 'correct' ? 'btn-success' : 'btn-outline-success' ?>">
            Benar (<?= (int) $session['total_correct'] ?>)
        </a>
    </div>
</div>

<!-- Question Review List -->
<?php if (empty($filteredRows)): ?>
    <div class="step-card p-5 text-center text-muted">
        Tidak ada soal pada filter ini.
    </div>
<?php else: ?>
    <?php $lastPassageId = null; ?>
    <?php foreach ($filteredRows as $item): ?>
        <?php
        $qid = (int) $item['question_id'];
        $opts = $optionsByQid[$qid] ?? [];
        $selected = $item['selected_option'];
        $isCorrect = ($selected !== null && (int) $item['is_correct'] === 1);
        $isUnanswered = ($selected === null);

        $statusClass = $isUnanswered ? 'status-unanswered' : ($isCorrect ? 'status-correct' : 'status-wrong');
        $statusBadge = $isUnanswered
            ? '<span class="badge bg-secondary"><i class="bi bi-dash-circle me-1"></i>Tidak Dijawab</span>'
            : ($isCorrect
                ? '<span class="badge bg-success"><i class="bi bi-check-circle-fill me-1"></i>Benar</span>'
                : '<span class="badge bg-danger"><i class="bi bi-x-circle-fill me-1"></i>Salah</span>');

        $correctLabel = '';
        foreach ($opts as $o) {
            if ((int) $o['is_correct'] === 1) {
                $correctLabel = $o['option_label'];
                break;
            }
        }
        ?>

        <!-- Show Shared Passage once when entering a new passage group -->
        <?php if ($item['passage_id'] !== null && (int) $item['passage_id'] !== $lastPassageId): ?>
            <?php $lastPassageId = (int) $item['passage_id']; ?>
            <div class="step-card p-4 mb-3 border-start border-4 border-warning">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <h6 class="fw-bold text-navy mb-0">
                        <i class="bi bi-file-text text-accent me-2"></i><?= h($item['passage_title']) ?>
                    </h6>
                    <?php if ((int) $item['category_id'] === 1): ?>
                        <button type="button" class="btn btn-sm btn-outline-navy review-tts-btn"
                                data-transcript="<?= h($item['passage_text']) ?>">
                            <i class="bi bi-volume-up-fill me-1"></i>Putar Audio (TTS)
                        </button>
                    <?php endif; ?>
                </div>
                <div class="small text-muted" style="max-height: 280px; overflow-y: auto;">
                    <?= ((int) $item['category_id'] === 1) ? renderTranscriptHtml($item['passage_text']) : renderPassageHtml($item['passage_text']) ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="review-card <?= $statusClass ?> p-4 mb-3 shadow-sm">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="badge bg-navy">Soal #<?= (int) $item['question_number'] ?></span>
                    <span class="badge bg-light text-navy border"><?= h($item['category_name']) ?></span>
                    <span class="badge bg-warning bg-opacity-15 text-dark"><?= h($item['skill']) ?></span>
                </div>
                <div><?= $statusBadge ?></div>
            </div>

            <!-- Short Listening Transcript (Part A) -->
            <?php if ($item['passage_id'] === null && (int) $item['category_id'] === 1 && !empty($item['transcript'])): ?>
                <div class="transcript-box mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-bold text-navy">Dialogue Transcript</span>
                        <button type="button" class="btn btn-sm btn-outline-navy review-tts-btn"
                                data-transcript="<?= h($item['transcript']) ?>">
                            <i class="bi bi-volume-up-fill me-1"></i>Putar (TTS)
                        </button>
                    </div>
                    <?= renderTranscriptHtml($item['transcript']) ?>
                </div>
            <?php endif; ?>

            <!-- Question Text -->
            <div class="fw-semibold text-navy mb-3" style="font-size: 1.03rem; line-height: 1.65;">
                <?php if ($item['question_type'] === 'error_identification'): ?>
                    <?= renderErrorIdentificationHtml($item['question_text'], $opts) ?>
                <?php else: ?>
                    <?= nl2br(h($item['question_text'])) ?>
                <?php endif; ?>
            </div>

            <!-- Options A-D with Visual Indicators -->
            <div class="mb-3">
                <?php foreach ($opts as $opt): ?>
                    <?php
                    $lbl = $opt['option_label'];
                    $optIsCorrect = ((int) $opt['is_correct'] === 1);
                    $optIsSelected = ($selected === $lbl);

                    $rowClass = 'bg-white border';
                    if ($optIsCorrect) {
                        $rowClass = 'bg-success bg-opacity-10 border border-success';
                    } elseif ($optIsSelected && !$optIsCorrect) {
                        $rowClass = 'bg-danger bg-opacity-10 border border-danger';
                    }
                    ?>
                    <div class="d-flex align-items-center justify-content-between gap-2 p-2 px-3 rounded-3 mb-2 <?= $rowClass ?>">
                        <div class="d-flex align-items-start gap-2">
                            <span class="fw-bold <?= $optIsCorrect ? 'text-success' : ($optIsSelected ? 'text-danger' : 'text-navy') ?>">
                                <?= h($lbl) ?>.
                            </span>
                            <span><?= h($opt['option_text']) ?></span>
                        </div>
                        <div class="d-flex gap-1 flex-shrink-0">
                            <?php if ($optIsSelected): ?>
                                <span class="badge <?= $optIsCorrect ? 'bg-success' : 'bg-danger' ?>">Jawaban Anda</span>
                            <?php endif; ?>
                            <?php if ($optIsCorrect): ?>
                                <span class="badge bg-success"><i class="bi bi-check-lg me-1"></i>Kunci Jawaban</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Summary Row & Academic Explanation -->
            <div class="d-flex flex-wrap gap-3 small text-muted mb-2">
                <span>Jawaban Anda: <strong class="<?= $isUnanswered ? 'text-secondary' : ($isCorrect ? 'text-success' : 'text-danger') ?>"><?= $isUnanswered ? 'Tidak dijawab' : h($selected) ?></strong></span>
                <span>Kunci Benar: <strong class="text-success"><?= h($correctLabel) ?></strong></span>
            </div>

            <div class="explanation-box small">
                <div class="fw-bold mb-1"><i class="bi bi-lightbulb-fill text-accent me-1"></i>Pembahasan Akademis:</div>
                <div><?= h($item['explanation']) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.review-tts-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const txt = btn.dataset.transcript || '';
            if (btn.dataset.playing === '1') {
                window.StepTTS.stop();
                btn.dataset.playing = '0';
                btn.innerHTML = '<i class="bi bi-volume-up-fill me-1"></i>Putar (TTS)';
                return;
            }
            document.querySelectorAll('.review-tts-btn').forEach(b => {
                b.dataset.playing = '0';
                b.innerHTML = '<i class="bi bi-volume-up-fill me-1"></i>Putar (TTS)';
            });
            btn.dataset.playing = '1';
            btn.innerHTML = '<i class="bi bi-stop-fill me-1"></i>Stop TTS';
            window.StepTTS.play(txt, {
                onStatusChange: status => {
                    if (status === 'stopped') {
                        btn.dataset.playing = '0';
                        btn.innerHTML = '<i class="bi bi-volume-up-fill me-1"></i>Putar (TTS)';
                    }
                }
            });
        });
    });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
