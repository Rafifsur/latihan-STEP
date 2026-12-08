<?php
/**
 * Main Dashboard
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAuth();

$user = currentUser();
$userId = $user['id'];
$pdo = getDB();

// 1. Overall Statistics
$statStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_sessions,
        COALESCE(SUM(total_correct + total_wrong), 0) AS total_answered,
        COALESCE(AVG(final_score), 0) AS avg_score,
        COALESCE(MAX(final_score), 0) AS best_score
    FROM exam_sessions
    WHERE user_id = :uid AND status = 'completed'
");
$statStmt->execute([':uid' => $userId]);
$stats = $statStmt->fetch();

$totalSessions = (int) $stats['total_sessions'];
$totalAnswered = (int) $stats['total_answered'];
$avgScore = round((float) $stats['avg_score'], 1);
$bestScore = round((float) $stats['best_score'], 1);

// 2. Check if there is an in-progress session to resume
$activeStmt = $pdo->prepare("
    SELECT id, exam_mode, package_id, title, start_time, total_questions
    FROM exam_sessions
    WHERE user_id = :uid AND status = 'in_progress'
    ORDER BY start_time DESC
    LIMIT 1
");
$activeStmt->execute([':uid' => $userId]);
$inProgressSession = $activeStmt->fetch();

// 3. Subject Progress (Listening, Structure, Reading across all 3 packages)
$subjectStats = getUserCategoryStats($pdo, $userId);

// 4. Recent Practice History (last 6 sessions)
$recentStmt = $pdo->prepare("
    SELECT id, exam_mode, package_id, title, start_time, total_questions, total_correct, final_score, status
    FROM exam_sessions
    WHERE user_id = :uid
    ORDER BY start_time DESC
    LIMIT 6
");
$recentStmt->execute([':uid' => $userId]);
$recentSessions = $recentStmt->fetchAll();

// Batch compute STEP scores (max 600) for completed sessions
$allCompletedIdsStmt = $pdo->prepare("SELECT id FROM exam_sessions WHERE user_id = :uid AND status = 'completed'");
$allCompletedIdsStmt->execute([':uid' => $userId]);
$allCompletedIds = array_map('intval', $allCompletedIdsStmt->fetchAll(PDO::FETCH_COLUMN));
$stepBySession = getStepScoresForSessions($pdo, $allCompletedIds);

$bestStepScore = 0;
foreach ($stepBySession as $sInfo) {
    if ($sInfo['step_score'] > $bestStepScore) {
        $bestStepScore = $sInfo['step_score'];
    }
}

// 5. Performance Chart Data (chronological last 12 completed sessions)
$chartStmt = $pdo->prepare("
    SELECT id, title, exam_mode, start_time, final_score
    FROM exam_sessions
    WHERE user_id = :uid AND status = 'completed'
    ORDER BY start_time ASC
    LIMIT 12
");
$chartStmt->execute([':uid' => $userId]);
$chartRows = $chartStmt->fetchAll();

$chartLabels = [];
$chartScores = [];
foreach ($chartRows as $row) {
    $chartLabels[] = date('d M H:i', strtotime($row['start_time']));
    $chartScores[] = (float) $row['final_score'];
}

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<?php if ($inProgressSession): ?>
<div class="alert alert-warning border-0 shadow-sm d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4" style="border-radius: 14px;">
    <div>
        <div class="fw-bold text-navy"><i class="bi bi-hourglass-split text-accent me-2"></i>Anda memiliki sesi yang belum selesai</div>
        <div class="small text-dark">
            <?= h(formatExamModeLabel($inProgressSession['exam_mode'], $inProgressSession['title'])) ?>
            &bull; Dimulai <?= h(date('d M Y, H:i', strtotime($inProgressSession['start_time']))) ?>
        </div>
    </div>
    <a href="<?= h(appUrl('pages/exam.php?session_id=' . (int) $inProgressSession['id'])) ?>" class="btn btn-accent btn-sm px-3">
        <i class="bi bi-play-fill me-1"></i>Lanjutkan Sesi
    </a>
</div>
<?php endif; ?>

<!-- Welcome Section -->
<section class="welcome-banner mb-4">
    <div class="row align-items-center g-4">
        <div class="col-lg-8">
            <span class="badge bg-warning text-dark fw-semibold mb-2 px-3 py-2 rounded-pill">
                <i class="bi bi-stars me-1"></i>UPT Bahasa UNSOED &bull; 3 Paket (270 Soal)
            </span>
            <h1 class="h3 fw-bold mb-2">Selamat datang, <?= h($user['name']) ?>!</h1>
            <p class="mb-0 text-white-50" style="max-width: 650px;">
                <strong>STEP MASTER</strong> adalah platform latihan mandiri persiapan ujian
                <em>Soedirman Test of English Proficiency (STEP)</em>. Asah kemampuan Listening, Structure, dan Reading Anda secara terstruktur.
            </p>
        </div>
        <div class="col-lg-4 d-flex flex-wrap gap-2 justify-content-lg-end">
            <a href="<?= h(appUrl('pages/practice.php')) ?>" class="btn btn-accent px-4 py-2">
                <i class="bi bi-play-circle-fill me-2"></i>Start Practice
            </a>
            <a href="<?= h(appUrl('pages/practice.php?tab=simulation')) ?>" class="btn btn-outline-light px-3 py-2">
                <i class="bi bi-stopwatch me-1"></i>Exam Simulation
            </a>
        </div>
    </div>
</section>

<!-- Statistics Cards -->
<section class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <div class="text-muted small fw-medium">Total Latihan Selesai</div>
                    <div class="stat-value mt-1"><?= $totalSessions ?></div>
                </div>
                <div class="stat-icon-box bg-primary bg-opacity-10 text-primary">
                    <i class="bi bi-journal-check"></i>
                </div>
            </div>
            <div class="small text-muted">Sesi Practice &amp; Simulation</div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <div class="text-muted small fw-medium">Total Soal Dijawab</div>
                    <div class="stat-value mt-1"><?= $totalAnswered ?></div>
                </div>
                <div class="stat-icon-box" style="background: rgba(249, 115, 22, 0.14); color: #ea580c;">
                    <i class="bi bi-check2-square"></i>
                </div>
            </div>
            <div class="small text-muted">Dari 270 bank soal (3 Paket STEP)</div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <div class="text-muted small fw-medium">Rata-rata Nilai</div>
                    <div class="stat-value mt-1"><?= number_format($avgScore, 1) ?>%</div>
                </div>
                <div class="stat-icon-box bg-info bg-opacity-10 text-info">
                    <i class="bi bi-bar-chart-fill"></i>
                </div>
            </div>
            <div class="small text-muted">
                <?php $interpAvg = getScoreInterpretation($avgScore); ?>
                <?= $totalSessions > 0 ? 'Kategori: ' . h($interpAvg['label']) : 'Belum ada data nilai' ?>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <div class="text-muted small fw-medium">Nilai Tertinggi</div>
                    <div class="stat-value mt-1"><?= number_format($bestScore, 1) ?>%</div>
                </div>
                <div class="stat-icon-box bg-success bg-opacity-10 text-success">
                    <i class="bi bi-trophy-fill"></i>
                </div>
            </div>
            <div class="small text-muted">
                <?= $bestStepScore > 0 ? 'Skor STEP Tertinggi: <strong class="text-accent">' . $bestStepScore . '</strong> / 600' : 'Pencapaian terbaik Anda' ?>
            </div>
        </div>
    </div>
</section>

<!-- Subject Progress & Performance Chart -->
<section class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="step-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-navy mb-0">Subject Progress</h5>
                <a href="<?= h(appUrl('pages/progress.php')) ?>" class="small fw-semibold text-accent text-decoration-none">Detail &rarr;</a>
            </div>
            <p class="small text-muted mb-4">Akurasi jawaban benar berdasarkan seluruh sesi yang telah diselesaikan.</p>

            <?php
            $barColors = [
                1 => 'bg-primary',
                2 => 'bg-warning',
                3 => 'bg-success',
            ];
            $catIcons = [
                1 => 'bi-headphones',
                2 => 'bi-diagram-3',
                3 => 'bi-book',
            ];
            foreach ($subjectStats as $sub):
                $cid = (int) $sub['category_id'];
                $acc = (float) $sub['accuracy'];
                $cov = (float) $sub['coverage'];
            ?>
            <div class="mb-4">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="fw-semibold small text-navy">
                        <i class="bi <?= $catIcons[$cid] ?? 'bi-circle' ?> me-1 text-accent"></i>
                        <?= h($sub['category_name']) ?>
                    </span>
                    <span class="fw-bold small text-navy"><?= number_format($acc, 1) ?>%</span>
                </div>
                <div class="progress progress-modern mb-1">
                    <div class="progress-bar <?= $barColors[$cid] ?? 'bg-primary' ?>" role="progressbar"
                         style="width: <?= min(100, max(0, $acc)) ?>%" aria-valuenow="<?= $acc ?>" aria-valuemin="0" aria-valuemax="100"></div>
                </div>
                <div class="d-flex justify-content-between text-muted" style="font-size: 0.75rem;">
                    <span><?= (int) $sub['correct_count'] ?> / <?= (int) $sub['attempts'] ?> jawaban benar</span>
                    <span>Cakupan soal: <?= (int) $sub['unique_questions'] ?>/<?= (int) ($sub['total_in_bank'] ?? 90) ?> (<?= number_format($cov, 0) ?>%)</span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="step-card p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold text-navy mb-0">Performance Chart</h5>
                    <small class="text-muted">Perkembangan nilai latihan Anda dari waktu ke waktu</small>
                </div>
                <span class="badge bg-light text-navy border">12 Sesi Terakhir</span>
            </div>

            <?php if (empty($chartScores)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-graph-up fs-1 d-block mb-2 opacity-50"></i>
                    <p class="mb-3">Belum ada riwayat nilai. Mulai latihan pertama Anda untuk melihat grafik perkembangan.</p>
                    <a href="<?= h(appUrl('pages/practice.php')) ?>" class="btn btn-sm btn-navy">Mulai Latihan Pertama</a>
                </div>
            <?php else: ?>
                <div style="position: relative; height: 265px;">
                    <canvas id="dashboardPerformanceChart"></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Recent Practice History -->
<section class="step-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="fw-bold text-navy mb-0">Recent Practice History</h5>
            <small class="text-muted">Daftar sesi latihan dan simulasi ujian terakhir</small>
        </div>
        <a href="<?= h(appUrl('pages/history.php')) ?>" class="btn btn-sm btn-outline-navy">Lihat Semua Riwayat</a>
    </div>

    <?php if (empty($recentSessions)): ?>
        <div class="text-center py-4 text-muted">
            Belum ada aktivitas latihan. Klik <strong>Start Practice</strong> di atas untuk memulai.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr class="small text-muted text-uppercase">
                        <th>Tanggal</th>
                        <th>Kategori / Mode</th>
                        <th class="text-center">Jumlah Soal</th>
                        <th class="text-center">Skor (/600)</th>
                        <th class="text-center">Nilai</th>
                        <th class="text-center">Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentSessions as $sess): ?>
                        <?php
                        $sid = (int) $sess['id'];
                        $isDone = $sess['status'] === 'completed';
                        $scoreVal = (float) $sess['final_score'];
                        $interp = getScoreInterpretation($scoreVal);
                        $stepInfo = $stepBySession[$sid] ?? null;
                        ?>
                        <tr>
                            <td class="small text-nowrap"><?= h(date('d M Y, H:i', strtotime($sess['start_time']))) ?></td>
                            <td>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="badge bg-navy"><?= h(formatPackageShortLabel($sess['package_id'] !== null ? (int) $sess['package_id'] : 1)) ?></span>
                                    <span class="fw-semibold text-navy small"><?= h(formatExamModeLabel($sess['exam_mode'], $sess['title'])) ?></span>
                                </div>
                            </td>
                            <td class="text-center small"><?= (int) $sess['total_questions'] ?></td>
                            <td class="text-center">
                                <?php if ($isDone && $stepInfo): ?>
                                    <span class="fw-bold text-accent"><?= $stepInfo['step_score'] ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isDone): ?>
                                    <span class="fw-bold text-navy"><?= number_format($scoreVal, 1) ?>%</span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isDone): ?>
                                    <span class="badge bg-<?= h($interp['badge']) ?> bg-opacity-10 text-<?= h($interp['badge']) ?> border border-<?= h($interp['badge']) ?> border-opacity-25">
                                        Selesai &bull; <?= h($interp['label']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Sedang Berjalan</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($isDone): ?>
                                    <a href="<?= h(appUrl('pages/result.php?session_id=' . (int) $sess['id'])) ?>" class="btn btn-sm btn-outline-navy">
                                        View Result
                                    </a>
                                <?php else: ?>
                                    <a href="<?= h(appUrl('pages/exam.php?session_id=' . (int) $sess['id'])) ?>" class="btn btn-sm btn-accent">
                                        Lanjutkan
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if (!empty($chartScores)): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('dashboardPerformanceChart');
    if (!ctx) return;
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>,
            datasets: [{
                label: 'Nilai (%)',
                data: <?= json_encode($chartScores) ?>,
                borderColor: '#f97316',
                backgroundColor: 'rgba(249, 115, 22, 0.12)',
                borderWidth: 3,
                pointBackgroundColor: '#0f2744',
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
                pointRadius: 5,
                tension: 0.3,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    max: 100,
                    ticks: { callback: v => v + '%' },
                    grid: { color: '#f1f5f9' }
                },
                x: {
                    grid: { display: false }
                }
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: ctx => 'Nilai: ' + ctx.parsed.y.toFixed(1) + '%'
                    }
                }
            }
        }
    });
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
