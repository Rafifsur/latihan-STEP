<?php
/**
 * Interactive Practice & Exam Simulation Runner
 * Security: Never sends correct answers or explanations to client during active session.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../actions/calculate_score.php';

requireAuth();

$user = currentUser();
$userId = $user['id'];
$pdo = getDB();

$sessionId = isset($_GET['session_id']) ? (int) $_GET['session_id'] : 0;
if ($sessionId <= 0) {
    setFlash('error', 'Sesi latihan tidak ditemukan.');
    redirectTo('pages/practice.php');
}

$sessStmt = $pdo->prepare("
    SELECT es.id, es.user_id, es.exam_mode, es.package_id, es.category_id, es.title, es.start_time, es.time_limit, es.total_questions, es.status,
           p.package_name,
           GREATEST(0, TIMESTAMPDIFF(SECOND, es.start_time, NOW())) AS elapsed_seconds
    FROM exam_sessions es
    LEFT JOIN packages p ON p.id = es.package_id
    WHERE es.id = :sid AND es.user_id = :uid
    LIMIT 1
");
$sessStmt->execute([':sid' => $sessionId, ':uid' => $userId]);
$session = $sessStmt->fetch();

if (!$session) {
    setFlash('error', 'Sesi latihan tidak ditemukan atau bukan milik Anda.');
    redirectTo('pages/dashboard.php');
}

if ($session['status'] === 'completed') {
    redirectTo('pages/result.php?session_id=' . $sessionId);
}

$timeLimit = (int) $session['time_limit'];
$elapsedSeconds = (int) $session['elapsed_seconds'];

// Server-side auto-submit if simulation timer already expired
if ($session['exam_mode'] === 'simulation' && $timeLimit > 0 && $elapsedSeconds >= $timeLimit) {
    finalizeAndScoreSession($pdo, $sessionId, $userId);
    setFlash('error', 'Waktu simulasi ujian telah habis. Jawaban Anda telah dikumpulkan otomatis.');
    redirectTo('pages/result.php?session_id=' . $sessionId);
}

$remainingSeconds = $timeLimit > 0 ? max(0, $timeLimit - $elapsedSeconds) : 0;

// Fetch ordered questions for this session (WITHOUT is_correct or explanation!)
$qSql = "
    SELECT
        ua.question_order,
        ua.selected_option,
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
        q.transcript
    FROM user_answers ua
    JOIN questions q ON q.id = ua.question_id
    JOIN categories c ON c.id = q.category_id
    LEFT JOIN passages p ON p.id = q.passage_id
    WHERE ua.session_id = :sid
    ORDER BY ua.question_order ASC
";
$qStmt = $pdo->prepare($qSql);
$qStmt->execute([':sid' => $sessionId]);
$rawQuestions = $qStmt->fetchAll();

if (empty($rawQuestions)) {
    setFlash('error', 'Tidak ada soal pada sesi ini.');
    redirectTo('pages/practice.php');
}

// Fetch answer options WITHOUT is_correct
$questionIds = array_map(fn($r) => (int) $r['question_id'], $rawQuestions);
$placeholders = implode(',', array_fill(0, count($questionIds), '?'));
$optStmt = $pdo->prepare("
    SELECT question_id, option_label, option_text
    FROM answer_options
    WHERE question_id IN ({$placeholders})
    ORDER BY question_id ASC, option_label ASC
");
$optStmt->execute($questionIds);
$optionsByQid = [];
foreach ($optStmt->fetchAll() as $opt) {
    $qid = (int) $opt['question_id'];
    $optionsByQid[$qid][] = [
        'option_label' => $opt['option_label'],
        'option_text'  => $opt['option_text'],
    ];
}

// Build safe frontend payload
$questionsPayload = [];
foreach ($rawQuestions as $row) {
    $qid = (int) $row['question_id'];
    $opts = $optionsByQid[$qid] ?? [];
    $qType = $row['question_type'];

    if ($qType === 'error_identification') {
        $questionHtml = renderErrorIdentificationHtml($row['question_text'], $opts);
    } else {
        $questionHtml = nl2br(h($row['question_text']));
    }

    $questionsPayload[] = [
        'order'            => (int) $row['question_order'],
        'question_id'      => $qid,
        'question_number'  => (int) $row['question_number'],
        'category_id'      => (int) $row['category_id'],
        'category_name'    => $row['category_name'],
        'question_type'    => $qType,
        'skill'            => $row['skill'],
        'question_html'    => $questionHtml,
        'transcript_raw'   => $row['transcript'],
        'transcript_html'  => renderTranscriptHtml($row['transcript']),
        'passage_id'       => $row['passage_id'] !== null ? (int) $row['passage_id'] : null,
        'passage_title'    => $row['passage_title'],
        'passage_html'     => ((int) $row['category_id'] === 1)
                                ? renderTranscriptHtml($row['passage_text'])
                                : renderPassageHtml($row['passage_text']),
        'passage_raw'      => $row['passage_text'],
        'selected_option'  => $row['selected_option'],
        'is_marked'        => (bool) $row['is_marked'],
        'options'          => $opts,
    ];
}

$packageId = $session['package_id'] !== null ? (int) $session['package_id'] : 1;
$packageBadgeLabel = formatPackageShortLabel($packageId);
$packageFullName = (string) ($session['package_name'] ?? $packageBadgeLabel);

$examConfig = [
    'session_id'        => $sessionId,
    'package_id'        => $packageId,
    'package_label'     => $packageBadgeLabel,
    'exam_mode'         => $session['exam_mode'],
    'title'             => formatExamModeLabel($session['exam_mode'], $session['title']),
    'time_limit'        => $timeLimit,
    'remaining_seconds' => $remainingSeconds,
    'elapsed_seconds'   => $elapsedSeconds,
    'csrf_token'        => csrfToken(),
    'save_url'          => appUrl('actions/save_answer.php'),
    'submit_url'        => appUrl('actions/submit_exam.php'),
    'questions'         => $questionsPayload,
];

$isExamPage = true;
$pageTitle = formatExamModeLabel($session['exam_mode'], $session['title']);
$extraScripts = ['assets/js/exam.js'];

require __DIR__ . '/../includes/header.php';
?>

<!-- Sticky Exam Header -->
<header class="exam-header">
    <div class="container-fluid px-lg-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-3">
                <a href="<?= h(appUrl('pages/dashboard.php')) ?>" class="btn btn-sm btn-outline-light border-opacity-25" title="Kembali ke Dashboard (jawaban tersimpan)">
                    <i class="bi bi-arrow-left"></i>
                </a>
                <div>
                    <div class="fw-bold d-flex flex-wrap align-items-center gap-2">
                        <span><?= h(APP_NAME) ?></span>
                        <span class="badge bg-accent text-white px-2 py-1" style="background-color: #f97316 !important;">
                            <i class="bi bi-collection-fill me-1"></i><?= h(strtoupper($packageBadgeLabel)) ?>
                        </span>
                        <span class="badge <?= $session['exam_mode'] === 'simulation' ? 'bg-warning text-dark' : 'bg-info text-dark' ?>">
                            <?= $session['exam_mode'] === 'simulation' ? 'Exam Simulation' : 'Practice Mode' ?>
                        </span>
                    </div>
                    <div class="small text-white-50 text-truncate" style="max-width: 440px;">
                        <?= h($packageFullName) ?> &bull; <?= h(formatExamModeLabel($session['exam_mode'], $session['title'])) ?>
                    </div>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 gap-md-3">
                <div class="d-none d-md-flex align-items-center gap-2 small text-white-50">
                    <span id="headerAnsweredCount" class="fw-bold text-white">0</span>
                    <span>/ <?= count($questionsPayload) ?> Dijawab</span>
                </div>

                <div class="exam-timer-pill d-flex align-items-center gap-2" id="examTimerBox">
                    <i class="bi bi-stopwatch"></i>
                    <span id="examTimerDisplay">--:--:--</span>
                </div>

                <button type="button" class="btn btn-accent btn-sm px-3 py-2" id="openSubmitModalBtn">
                    <i class="bi bi-send-check-fill me-1"></i>
                    <span><?= $session['exam_mode'] === 'simulation' ? 'Submit Exam' : 'Selesai' ?></span>
                </button>
            </div>
        </div>
    </div>
</header>

<!-- Main Exam Workspace -->
<div class="container-fluid px-lg-4 py-4 flex-grow-1">
    <div class="row g-4" id="examWorkspaceRow">
        <!-- Left Split Pane: Passage or Extended Listening Script (dynamically toggled by JS) -->
        <div class="col-lg-5 d-none" id="passageColumn">
            <div class="passage-pane shadow-sm">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <div>
                        <span class="badge bg-navy text-white mb-1" id="passageCategoryBadge">Reading Passage</span>
                        <h6 class="fw-bold text-navy mb-0" id="passageTitle">Passage</h6>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="togglePassageTranscriptBtn">
                        <i class="bi bi-eye-slash me-1"></i>Sembunyikan Skrip
                    </button>
                </div>

                <!-- TTS Player for Part B/C Listening Passages -->
                <div class="tts-player-bar mb-3 d-none" id="passageTtsBar">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-navy" id="passageTtsPlayBtn">
                                <i class="bi bi-volume-up-fill me-1"></i>Putar Audio (TTS)
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger d-none" id="passageTtsStopBtn">
                                <i class="bi bi-stop-fill"></i> Stop
                            </button>
                        </div>
                        <select class="form-select form-select-sm w-auto" id="passageTtsRate">
                            <option value="0.85">0.85x (Lambat)</option>
                            <option value="1" selected>1.0x (Normal)</option>
                            <option value="1.15">1.15x (Cepat)</option>
                        </select>
                    </div>
                    <div class="text-muted mt-2" style="font-size: 0.74rem;">
                        <i class="bi bi-info-circle me-1"></i>Fitur Text-to-Speech browser (Web Speech API) untuk latihan mendengar. Bukan rekaman audio asli ujian STEP.
                    </div>
                </div>

                <div id="passageBody"></div>
            </div>
        </div>

        <!-- Center Question Column -->
        <div class="col-lg-8" id="questionColumn">
            <div class="question-card mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge bg-accent text-white px-2 py-2" style="background-color: #f97316 !important;"><?= h($packageBadgeLabel) ?></span>
                        <span class="badge bg-navy px-3 py-2" id="qNumberBadge">Soal #1</span>
                        <span class="badge bg-light text-navy border" id="qCategoryBadge">Listening</span>
                        <span class="badge bg-warning bg-opacity-15 text-dark" id="qSkillBadge">Skill</span>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-warning text-dark fw-semibold" id="markReviewBtn">
                        <i class="bi bi-bookmark me-1"></i><span>Mark for Review</span>
                    </button>
                </div>

                <!-- Short Conversation Transcript + TTS (Listening Part A only) -->
                <div class="mb-4 d-none" id="shortTranscriptWrapper">
                    <div class="tts-player-bar mb-2">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-navy" id="shortTtsPlayBtn">
                                    <i class="bi bi-volume-up-fill me-1"></i>Putar Percakapan (TTS)
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger d-none" id="shortTtsStopBtn">
                                    <i class="bi bi-stop-fill"></i> Stop
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="toggleShortTranscriptBtn">
                                    <i class="bi bi-eye-slash me-1"></i>Sembunyikan Transkrip
                                </button>
                            </div>
                            <select class="form-select form-select-sm w-auto" id="shortTtsRate">
                                <option value="0.85">0.85x</option>
                                <option value="1" selected>1.0x</option>
                                <option value="1.15">1.15x</option>
                            </select>
                        </div>
                        <div class="text-muted mt-1" style="font-size: 0.74rem;">
                            <i class="bi bi-info-circle me-1"></i>Simulasi suara Text-to-Speech browser (bukan audio asli ujian STEP).
                        </div>
                    </div>
                    <div class="transcript-box" id="shortTranscriptBox"></div>
                </div>

                <!-- Error Identification Instruction Hint -->
                <div class="alert alert-light border small py-2 px-3 mb-3 d-none" id="errorIdHint">
                    <i class="bi bi-pencil-square text-accent me-1"></i>
                    <strong>Error Identification:</strong> Pilih huruf (A, B, C, atau D) yang menunjukkan bagian kalimat bergaris bawah yang salah secara gramatikal.
                </div>

                <!-- Question Stem -->
                <div class="question-stem mb-4" id="questionStem"></div>

                <!-- Options A-D -->
                <div id="optionsContainer"></div>

                <!-- Save status & Clear selection -->
                <div class="d-flex justify-content-between align-items-center mt-3 pt-2">
                    <button type="button" class="btn btn-link btn-sm text-muted text-decoration-none p-0 d-none" id="clearOptionBtn">
                        <i class="bi bi-x-circle me-1"></i>Kosongkan Jawaban
                    </button>
                    <span class="small text-muted ms-auto" id="saveStatusText"></span>
                </div>

                <!-- Practice Mode Only: Check Explanation Immediately -->
                <?php if ($session['exam_mode'] !== 'simulation'): ?>
                <div class="mt-3 pt-3 border-top">
                    <button type="button" class="btn btn-sm btn-outline-navy" id="checkPracticeAnswerBtn">
                        <i class="bi bi-lightbulb-fill text-accent me-1"></i>Cek Jawaban &amp; Lihat Pembahasan
                    </button>
                    <div class="mt-3 d-none" id="practiceFeedbackBox"></div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Previous / Next Controls -->
            <div class="d-flex justify-content-between align-items-center gap-2">
                <button type="button" class="btn btn-outline-navy px-4" id="prevQuestionBtn">
                    <i class="bi bi-chevron-left me-1"></i>Previous
                </button>
                <span class="small text-muted fw-medium" id="progressOrderLabel">Soal 1 dari <?= count($questionsPayload) ?></span>
                <button type="button" class="btn btn-navy px-4" id="nextQuestionBtn">
                    Next<i class="bi bi-chevron-right ms-1"></i>
                </button>
            </div>
        </div>

        <!-- Right Question Navigator Column -->
        <div class="col-lg-4" id="navigatorColumn">
            <div class="nav-panel-card shadow-sm sticky-lg-top" style="top: 86px;">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold text-navy mb-0"><i class="bi bi-grid-3x3-gap-fill text-accent me-2"></i>Navigasi Soal &bull; <?= h($packageBadgeLabel) ?></h6>
                    <span class="small text-muted" id="navSummaryBadge">0/<?= count($questionsPayload) ?></span>
                </div>

                <div id="questionNavigatorGrid" class="mb-3" style="max-height: 54vh; overflow-y: auto; padding-right: 4px;"></div>

                <!-- Legend -->
                <div class="border-top pt-3 small text-muted">
                    <div class="row g-2 mb-3">
                        <div class="col-6 d-flex align-items-center gap-2">
                            <span class="d-inline-block rounded" style="width:14px;height:14px;background:#0f2744;"></span>
                            <span>Sudah Dijawab</span>
                        </div>
                        <div class="col-6 d-flex align-items-center gap-2">
                            <span class="d-inline-block rounded border" style="width:14px;height:14px;background:#f8fafc;"></span>
                            <span>Belum Dijawab</span>
                        </div>
                        <div class="col-6 d-flex align-items-center gap-2">
                            <span class="d-inline-block rounded" style="width:14px;height:14px;background:#f97316;"></span>
                            <span>Ditandai Review</span>
                        </div>
                        <div class="col-6 d-flex align-items-center gap-2">
                            <span class="d-inline-block rounded" style="width:14px;height:14px;border:2.5px solid #f97316;"></span>
                            <span>Soal Aktif</span>
                        </div>
                    </div>

                    <button type="button" class="btn btn-accent w-100" id="navSubmitBtn">
                        <i class="bi bi-check2-circle me-1"></i>
                        <?= $session['exam_mode'] === 'simulation' ? 'Akhiri & Submit Ujian' : 'Selesaikan Latihan' ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Submit Confirmation Modal -->
<div class="modal fade" id="submitConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow" style="border-radius: 16px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-navy">
                    <i class="bi bi-exclamation-circle-fill text-accent me-2"></i>Konfirmasi Pengumpulan
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">
                    Pastikan Anda sudah memeriksa jawaban Anda sebelum mengakhiri sesi ini. Setelah dikumpulkan, nilai akan langsung dihitung oleh server.
                </p>
                <div class="row g-2 text-center mb-2">
                    <div class="col-4">
                        <div class="p-2 rounded-3 bg-light border">
                            <div class="fw-bold fs-5 text-navy" id="modalAnsweredCount">0</div>
                            <div class="small text-muted">Dijawab</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 rounded-3 bg-light border">
                            <div class="fw-bold fs-5 text-danger" id="modalUnansweredCount">0</div>
                            <div class="small text-muted">Kosong</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="p-2 rounded-3 bg-light border">
                            <div class="fw-bold fs-5 text-accent" id="modalMarkedCount">0</div>
                            <div class="small text-muted">Ditandai</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Kembali Mengerjakan</button>
                <form method="POST" action="<?= h(appUrl('actions/submit_exam.php')) ?>" id="finalSubmitForm" class="m-0">
                    <?= csrfField() ?>
                    <input type="hidden" name="session_id" value="<?= $sessionId ?>">
                    <button type="submit" class="btn btn-accent px-4" id="confirmSubmitExamBtn">
                        Ya, Kumpulkan Sekarang
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
window.EXAM_CONFIG = <?= json_encode($examConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
