<?php
/**
 * Exam / Practice Result Summary Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAuth();

$user = currentUser();
$userId = $user['id'];
$pdo = getDB();

$sessionId = isset($_GET['session_id']) ? (int) $_GET['session_id'] : 0;
if ($sessionId <= 0) {
    setFlash('error', 'ID hasil ujian tidak valid.');
    redirectTo('pages/history.php');
}

$stmt = $pdo->prepare('SELECT * FROM exam_sessions WHERE id = :sid AND user_id = :uid LIMIT 1');
$stmt->execute([':sid' => $sessionId, ':uid' => $userId]);
$session = $stmt->fetch();

if (!$session) {
    setFlash('error', 'Hasil ujian tidak ditemukan.');
    redirectTo('pages/history.php');
}

if ($session['status'] !== 'completed') {
    redirectTo('pages/exam.php?session_id=' . $sessionId);
}

$finalScore = (float) $session['final_score'];
$interp = getScoreInterpretation($finalScore);
$stepSummary = calculateStepScoreSummary($pdo, $sessionId);
$breakdown = $stepSummary['sections'];
$stepScore = $stepSummary['step_score'];
$stepLevel = $stepSummary['level'];
$isFullStep = $stepSummary['is_full_step'];

$totalQ = (int) $session['total_questions'];
$totalCorrect = (int) $session['total_correct'];
$totalWrong = (int) $session['total_wrong'];
$totalUnanswered = (int) $session['total_unanswered'];
$incorrectOrEmpty = $totalWrong + $totalUnanswered;

$pageTitle = 'Hasil Latihan';
$activePage = 'history';
require __DIR__ . '/../includes/header.php';
?>

<!-- Score Hero Card -->
<section class="step-card p-4 p-lg-5 mb-4">
    <div class="row align-items-center g-4">
        <div class="col-lg-5 text-center border-end-lg">
            <div class="row g-3 align-items-center">
                <div class="col-6 border-end">
                    <div class="small text-muted text-uppercase fw-semibold mb-1">
                        <?= $isFullStep ? 'Skor STEP' : 'Estimasi Skala 600' ?>
                    </div>
                    <div class="display-4 fw-extrabold text-accent mb-1" style="font-family: 'Plus Jakarta Sans', sans-serif;">
                        <?= $stepScore ?>
                    </div>
                    <div class="small text-muted mb-2">Maksimal 600</div>
                    <span class="badge bg-<?= h($stepLevel['badge']) ?> bg-opacity-10 text-<?= h($stepLevel['badge']) ?> border border-<?= h($stepLevel['badge']) ?> border-opacity-25 px-2 py-1">
                        <?= h($stepLevel['label']) ?>
                    </span>
                </div>
                <div class="col-6">
                    <div class="small text-muted text-uppercase fw-semibold mb-1">Akurasi Nilai</div>
                    <div class="display-4 fw-extrabold text-navy mb-1" style="font-family: 'Plus Jakarta Sans', sans-serif;">
                        <?= number_format($finalScore, 1) ?><span class="fs-4 text-muted">%</span>
                    </div>
                    <div class="small text-muted mb-2"><?= $totalCorrect ?> / <?= $totalQ ?> Benar</div>
                    <span class="badge bg-<?= h($interp['badge']) ?> px-3 py-1 rounded-pill">
                        <?= h($interp['label']) ?>
                    </span>
                </div>
            </div>
            <p class="small text-muted mb-0 mt-3 pt-3 border-top"><?= h($interp['note']) ?></p>
        </div>

        <div class="col-lg-7">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <span class="badge bg-accent text-white me-1 mb-1" style="background-color: #f97316 !important;">
                        <?= h(formatPackageShortLabel($session['package_id'] !== null ? (int) $session['package_id'] : 1)) ?>
                    </span>
                    <span class="badge bg-navy mb-1">
                        <?= $session['exam_mode'] === 'simulation' ? 'Exam Simulation' : 'Practice Mode' ?>
                    </span>
                    <h4 class="fw-bold text-navy mb-1"><?= h(formatExamModeLabel($session['exam_mode'], $session['title'])) ?></h4>
                    <div class="small text-muted">
                        <i class="bi bi-calendar3 me-1"></i><?= h(date('d M Y, H:i', strtotime($session['start_time']))) ?>
                        &bull;
                        <i class="bi bi-clock me-1"></i>Durasi: <strong><?= h(formatDuration((int) $session['duration'])) ?></strong>
                    </div>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-6 col-sm-3">
                    <div class="p-3 rounded-3 bg-light border text-center">
                        <div class="fw-bold fs-4 text-navy"><?= $totalQ ?></div>
                        <div class="small text-muted">Total Soal</div>
                    </div>
                </div>
                <div class="col-6 col-sm-3">
                    <div class="p-3 rounded-3 bg-success bg-opacity-10 border border-success border-opacity-25 text-center">
                        <div class="fw-bold fs-4 text-success"><?= $totalCorrect ?></div>
                        <div class="small text-success fw-medium">Benar</div>
                    </div>
                </div>
                <div class="col-6 col-sm-3">
                    <div class="p-3 rounded-3 bg-danger bg-opacity-10 border border-danger border-opacity-25 text-center">
                        <div class="fw-bold fs-4 text-danger"><?= $totalWrong ?></div>
                        <div class="small text-danger fw-medium">Salah</div>
                    </div>
                </div>
                <div class="col-6 col-sm-3">
                    <div class="p-3 rounded-3 bg-secondary bg-opacity-10 border text-center">
                        <div class="fw-bold fs-4 text-secondary"><?= $totalUnanswered ?></div>
                        <div class="small text-secondary fw-medium">Kosong</div>
                    </div>
                </div>
            </div>

            <div class="alert alert-light border small text-muted mb-0 py-2">
                <i class="bi bi-info-circle text-accent me-1"></i>
                Rumus Nilai: <code>(<?= $totalCorrect ?> / <?= $totalQ ?>) &times; 600 = <?= $stepScore ?></code> (Skala maksimal 600: 200 poin per kategori &times; 3 kategori). Interpretasi nilai merupakan indikator latihan pribadi, bukan sertifikat resmi STEP.
            </div>
        </div>
    </div>
</section>

<!-- Category Breakdown & Performance Chart -->
<section class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="step-card p-4 h-100">
            <h5 class="fw-bold text-navy mb-3">Score Breakdown per Kategori</h5>
            <?php foreach ($breakdown as $cat): ?>
                <?php
                $cScore = (float) $cat['score'];
                $cInterp = getScoreInterpretation($cScore);
                ?>
                <div class="p-3 rounded-3 border bg-light bg-opacity-50 mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="fw-bold text-navy"><?= h($cat['category_name']) ?></div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-navy px-2 py-1">
                                Skor: <?= number_format((float) $cat['step_section_score'], 1) ?> / <?= (int) $cat['max_scale'] ?>
                            </span>
                            <span class="fw-bold text-navy fs-5"><?= number_format($cScore, 1) ?>%</span>
                        </div>
                    </div>
                    <div class="progress progress-modern mb-2">
                        <div class="progress-bar bg-<?= h($cInterp['badge']) ?>" role="progressbar"
                             style="width: <?= min(100, max(0, $cScore)) ?>%"></div>
                    </div>
                    <div class="d-flex flex-wrap gap-3 small text-muted">
                        <span><i class="bi bi-check-circle-fill text-success me-1"></i>Benar: <strong><?= $cat['total_correct'] ?></strong></span>
                        <span><i class="bi bi-x-circle-fill text-danger me-1"></i>Salah: <strong><?= $cat['total_wrong'] ?></strong></span>
                        <span><i class="bi bi-dash-circle-fill text-secondary me-1"></i>Kosong: <strong><?= $cat['total_unanswered'] ?></strong></span>
                        <span class="ms-auto">Total: <strong><?= $cat['total_questions'] ?> soal</strong></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="step-card p-4 h-100">
            <h5 class="fw-bold text-navy mb-3">Grafik Performa</h5>
            <div style="position: relative; height: 260px;">
                <canvas id="resultChart"></canvas>
            </div>
        </div>
    </div>
</section>

<!-- Cara Perhitungan Skor STEP (Maksimal 600) -->
<section class="step-card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold text-navy mb-1">
                <i class="bi bi-calculator text-accent me-2"></i>Cara Perhitungan Skor (90 Soal &bull; Maksimal 600)
            </h5>
            <p class="small text-muted mb-0">
                Ujian STEP terdiri dari <strong>3 kategori dengan masing-masing 30 soal</strong> (total 90 soal). Setiap kategori memiliki bobot maksimal <strong>200 poin</strong> dengan rumus <code>(Benar / Jumlah Soal Kategori) &times; 200</code>, sehingga skor total maksimal adalah <strong>200 + 200 + 200 = 600</strong> (setara <code>(Total Benar / 90) &times; 600</code>).
            </p>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle mb-2">
            <thead class="table-light small text-navy">
                <tr>
                    <th>Kategori (30 Soal)</th>
                    <th class="text-center">Jawaban Benar</th>
                    <th class="text-center">Persentase</th>
                    <th class="text-center">Skor Kategori (Maks. 200)</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php foreach ($breakdown as $sec): ?>
                <tr>
                    <td class="fw-semibold text-navy"><?= h($sec['category_name']) ?></td>
                    <td class="text-center"><?= (int) $sec['total_correct'] ?> / <?= (int) $sec['total_questions'] ?></td>
                    <td class="text-center"><?= number_format((float) $sec['score'], 1) ?>%</td>
                    <td class="text-center fw-bold text-accent"><?= number_format((float) $sec['step_section_score'], 1) ?> <span class="text-muted fw-normal">/ 200</span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light small">
                <tr>
                    <th colspan="3" class="text-end text-navy">
                        <?php if ($isFullStep): ?>
                            Total Skor Akhir: <code>(<?= $totalCorrect ?> / <?= $totalQ ?>) &times; 600</code> (atau <code><?= implode(' + ', array_map(fn($s) => number_format((float) $s['step_section_score'], 1), $breakdown)) ?></code>)
                        <?php else: ?>
                            Estimasi Skala 600 (berdasarkan <?= $stepSummary['section_count'] ?> kategori yang dikerjakan):
                        <?php endif; ?>
                    </th>
                    <th class="text-center fs-6 text-navy"><?= $stepScore ?> <span class="fw-normal text-muted">/ 600</span></th>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<!-- Action Buttons -->
<section class="step-card p-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= h(appUrl('pages/review.php?session_id=' . $sessionId)) ?>" class="btn btn-navy px-4">
            <i class="bi bi-journal-text me-2"></i>Review All Answers
        </a>

        <?php if ($incorrectOrEmpty > 0): ?>
        <form method="POST" action="<?= h(appUrl('actions/start_exam.php')) ?>" class="m-0">
            <?= csrfField() ?>
            <input type="hidden" name="exam_mode" value="retry_incorrect">
            <input type="hidden" name="source_session_id" value="<?= $sessionId ?>">
            <button type="submit" class="btn btn-accent px-4">
                <i class="bi bi-arrow-repeat me-2"></i>Retry Incorrect Questions (<?= $incorrectOrEmpty ?>)
            </button>
        </form>
        <?php endif; ?>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="<?= h(appUrl('pages/practice.php')) ?>" class="btn btn-outline-navy">
            <i class="bi bi-play-circle me-1"></i>Practice Again
        </a>
        <a href="<?= h(appUrl('pages/dashboard.php')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-house me-1"></i>Back to Dashboard
        </a>
    </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('resultChart');
    if (!ctx) return;

    const breakdown = <?= json_encode($breakdown, JSON_UNESCAPED_UNICODE) ?>;
    if (breakdown.length > 1) {
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: breakdown.map(b => b.category_name.replace(' Comprehension', '').replace(' & Written Expression', '')),
                datasets: [{
                    label: 'Skor Kategori (%)',
                    data: breakdown.map(b => b.score),
                    backgroundColor: ['#0f2744', '#f97316', '#16a34a'],
                    borderRadius: 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true, max: 100, ticks: { callback: v => v + '%' } }
                },
                plugins: { legend: { display: false } }
            }
        });
    } else {
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Benar', 'Salah', 'Kosong'],
                datasets: [{
                    data: [<?= $totalCorrect ?>, <?= $totalWrong ?>, <?= $totalUnanswered ?>],
                    backgroundColor: ['#16a34a', '#dc2626', '#94a3b8'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '64%',
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
