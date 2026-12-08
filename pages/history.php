<?php
/**
 * Practice & Exam Simulation History Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAuth();

$user = currentUser();
$userId = $user['id'];
$pdo = getDB();

$modeFilter = trim((string) ($_GET['mode'] ?? 'all'));
$allowedModes = ['all', 'practice', 'simulation', 'retry_incorrect'];
if (!in_array($modeFilter, $allowedModes, true)) {
    $modeFilter = 'all';
}

$sql = "
    SELECT id, exam_mode, package_id, title, start_time, end_time, duration, total_questions,
           total_correct, total_wrong, total_unanswered, final_score, status
    FROM exam_sessions
    WHERE user_id = :uid
";
$params = [':uid' => $userId];
if ($modeFilter !== 'all') {
    $sql .= " AND exam_mode = :mode";
    $params[':mode'] = $modeFilter;
}
$sql .= " ORDER BY start_time DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sessions = $stmt->fetchAll();

$completedIds = array_map(
    fn($s) => (int) $s['id'],
    array_filter($sessions, fn($s) => $s['status'] === 'completed')
);
$stepBySession = getStepScoresForSessions($pdo, $completedIds);

$pageTitle = 'Practice History';
$activePage = 'history';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h2 class="h4 fw-bold text-navy mb-1">Riwayat Latihan &amp; Simulasi</h2>
        <p class="text-muted small mb-0">Buka kembali hasil ujian sebelumnya beserta kunci jawaban dan pembahasan akademisnya.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= h(appUrl('pages/history.php?mode=all')) ?>" class="btn btn-sm <?= $modeFilter === 'all' ? 'btn-navy' : 'btn-outline-secondary' ?>">Semua</a>
        <a href="<?= h(appUrl('pages/history.php?mode=practice')) ?>" class="btn btn-sm <?= $modeFilter === 'practice' ? 'btn-navy' : 'btn-outline-secondary' ?>">Practice</a>
        <a href="<?= h(appUrl('pages/history.php?mode=simulation')) ?>" class="btn btn-sm <?= $modeFilter === 'simulation' ? 'btn-navy' : 'btn-outline-secondary' ?>">Simulation</a>
        <a href="<?= h(appUrl('pages/history.php?mode=retry_incorrect')) ?>" class="btn btn-sm <?= $modeFilter === 'retry_incorrect' ? 'btn-navy' : 'btn-outline-secondary' ?>">Retry Incorrect</a>
    </div>
</div>

<div class="step-card p-4">
    <?php if (empty($sessions)): ?>
        <div class="text-center py-5 text-muted">
            <i class="bi bi-clock-history fs-1 d-block mb-2 opacity-50"></i>
            <p class="mb-3">Belum ada riwayat latihan pada kategori ini.</p>
            <a href="<?= h(appUrl('pages/practice.php')) ?>" class="btn btn-accent">Mulai Latihan Sekarang</a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr class="small text-muted text-uppercase">
                        <th>Tanggal Latihan</th>
                        <th>Jenis Latihan</th>
                        <th class="text-center">Total Soal</th>
                        <th class="text-center">Jumlah Benar</th>
                        <th class="text-center">Skor STEP (/600)</th>
                        <th class="text-center">Nilai (%)</th>
                        <th class="text-center">Durasi</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $s): ?>
                        <?php
                        $sid = (int) $s['id'];
                        $isDone = $s['status'] === 'completed';
                        $scoreVal = (float) $s['final_score'];
                        $interp = getScoreInterpretation($scoreVal);
                        $stepInfo = $stepBySession[$sid] ?? null;
                        $modeBadge = match ($s['exam_mode']) {
                            'simulation'      => '<span class="badge bg-warning text-dark">Simulation</span>',
                            'retry_incorrect' => '<span class="badge bg-info text-dark">Retry</span>',
                            default           => '<span class="badge bg-primary bg-opacity-10 text-primary">Practice</span>',
                        };
                        ?>
                        <tr>
                            <td class="small text-nowrap"><?= h(date('d M Y, H:i', strtotime($s['start_time']))) ?></td>
                            <td>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="badge bg-navy"><?= h(formatPackageShortLabel($s['package_id'] !== null ? (int) $s['package_id'] : 1)) ?></span>
                                    <?= $modeBadge ?>
                                    <span class="fw-semibold text-navy small"><?= h(formatExamModeLabel($s['exam_mode'], $s['title'])) ?></span>
                                </div>
                            </td>
                            <td class="text-center small"><?= (int) $s['total_questions'] ?></td>
                            <td class="text-center small">
                                <?= $isDone ? '<strong class="text-success">' . (int) $s['total_correct'] . '</strong>' : '<span class="text-muted">-</span>' ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isDone && $stepInfo): ?>
                                    <?php $stepLvl = getStepScaleInterpretation($stepInfo['step_score']); ?>
                                    <span class="fw-bold text-accent"><?= $stepInfo['step_score'] ?></span><span class="small text-muted">/600</span>
                                    <div class="small text-muted" style="font-size: 0.72rem;">
                                        <?= $stepInfo['is_full_step'] ? h($stepLvl['label']) : 'Estimasi Skala' ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isDone): ?>
                                    <span class="fw-bold text-navy"><?= number_format($scoreVal, 1) ?>%</span>
                                    <div class="small text-<?= h($interp['badge']) ?>" style="font-size: 0.72rem;"><?= h($interp['label']) ?></div>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">In Progress</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center small text-nowrap">
                                <?= $isDone ? h(formatDuration((int) $s['duration'])) : '-' ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if ($isDone): ?>
                                    <a href="<?= h(appUrl('pages/result.php?session_id=' . (int) $s['id'])) ?>" class="btn btn-sm btn-navy">
                                        <i class="bi bi-bar-chart-fill me-1"></i>View Result
                                    </a>
                                    <a href="<?= h(appUrl('pages/review.php?session_id=' . (int) $s['id'])) ?>" class="btn btn-sm btn-outline-navy ms-1" title="Review Pembahasan">
                                        Review
                                    </a>
                                <?php else: ?>
                                    <a href="<?= h(appUrl('pages/exam.php?session_id=' . (int) $s['id'])) ?>" class="btn btn-sm btn-accent">
                                        <i class="bi bi-play-fill me-1"></i>Lanjutkan
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
