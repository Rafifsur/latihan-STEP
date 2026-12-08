<?php
/**
 * Learning Progress & Skill Analytics Page
 * Uses actual user practice/simulation data from MySQL.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAuth();

$user = currentUser();
$userId = $user['id'];
$pdo = getDB();

$packages = getPackages($pdo);
$packageIds = array_map(fn($p) => (int) $p['id'], $packages);
$packageFilter = isset($_GET['package_id']) && $_GET['package_id'] !== 'all' ? (int) $_GET['package_id'] : null;
if ($packageFilter !== null && !in_array($packageFilter, $packageIds, true)) {
    $packageFilter = null;
}

// 1. Category averages (Listening, Structure, Reading)
$catStats = getUserCategoryStats($pdo, $userId, $packageFilter);
$catMap = [];
foreach ($catStats as $c) {
    $catMap[(int) $c['category_id']] = $c;
}

// 2. Per-skill performance across completed sessions
$pkgCondQ = $packageFilter !== null ? ' AND q.package_id = :pid' : '';
$skillSql = "
    SELECT
        q.skill,
        q.category_id,
        c.category_name,
        COUNT(ua.id) AS total_attempts,
        SUM(CASE WHEN ua.selected_option IS NOT NULL AND ua.is_correct = 1 THEN 1 ELSE 0 END) AS correct_count,
        SUM(CASE WHEN ua.selected_option IS NULL OR ua.is_correct = 0 THEN 1 ELSE 0 END) AS wrong_or_empty_count
    FROM user_answers ua
    JOIN exam_sessions es ON es.id = ua.session_id
    JOIN questions q ON q.id = ua.question_id
    JOIN categories c ON c.id = q.category_id
    WHERE es.user_id = :uid AND es.status = 'completed'{$pkgCondQ}
    GROUP BY q.skill, q.category_id, c.category_name
    ORDER BY (SUM(CASE WHEN ua.selected_option IS NOT NULL AND ua.is_correct = 1 THEN 1 ELSE 0 END) / COUNT(ua.id)) DESC, total_attempts DESC
";
$skillStmt = $pdo->prepare($skillSql);
$skillParams = [':uid' => $userId];
if ($packageFilter !== null) {
    $skillParams[':pid'] = $packageFilter;
}
$skillStmt->execute($skillParams);
$skillRows = $skillStmt->fetchAll();

foreach ($skillRows as &$sr) {
    $att = (int) $sr['total_attempts'];
    $cor = (int) $sr['correct_count'];
    $sr['total_attempts'] = $att;
    $sr['correct_count'] = $cor;
    $sr['wrong_or_empty_count'] = (int) $sr['wrong_or_empty_count'];
    $sr['accuracy'] = $att > 0 ? round(($cor / $att) * 100, 1) : 0.0;
}
unset($sr);

// Best skill & Most missed skill
$bestSkill = null;
$weakestSkill = null;
if (!empty($skillRows)) {
    $bestSkill = $skillRows[0];

    // Most frequently wrong: sort by wrong_or_empty_count DESC, then lowest accuracy ASC
    $sortedWeak = $skillRows;
    usort($sortedWeak, function ($a, $b) {
        if ($b['wrong_or_empty_count'] !== $a['wrong_or_empty_count']) {
            return $b['wrong_or_empty_count'] <=> $a['wrong_or_empty_count'];
        }
        return $a['accuracy'] <=> $b['accuracy'];
    });
    if ($sortedWeak[0]['wrong_or_empty_count'] > 0) {
        $weakestSkill = $sortedWeak[0];
    }
}

// 3. Score progression over time
$pkgCondS = $packageFilter !== null ? ' AND package_id = :pid' : '';
$histStmt = $pdo->prepare("
    SELECT start_time, final_score, exam_mode, title
    FROM exam_sessions
    WHERE user_id = :uid AND status = 'completed'{$pkgCondS}
    ORDER BY start_time ASC
    LIMIT 20
");
$histParams = [':uid' => $userId];
if ($packageFilter !== null) {
    $histParams[':pid'] = $packageFilter;
}
$histStmt->execute($histParams);
$historyRows = $histStmt->fetchAll();

$chartLabels = [];
$chartScores = [];
foreach ($historyRows as $hr) {
    $chartLabels[] = date('d M H:i', strtotime($hr['start_time']));
    $chartScores[] = (float) $hr['final_score'];
}

// 4. Build concrete recommendations based on weak skills & low category averages
$recommendations = [];
if (!empty($skillRows)) {
    $weakSkills = array_filter($skillRows, fn($s) => $s['wrong_or_empty_count'] > 0 && $s['accuracy'] < 80.0);
    usort($weakSkills, fn($a, $b) => $a['accuracy'] <=> $b['accuracy']);
    foreach (array_slice($weakSkills, 0, 3) as $ws) {
        $recommendations[] = [
            'category_id'   => (int) $ws['category_id'],
            'category_name' => $ws['category_name'],
            'skill'         => $ws['skill'],
            'accuracy'      => $ws['accuracy'],
            'mistakes'      => $ws['wrong_or_empty_count'],
        ];
    }
}

$pageTitle = 'Learning Progress';
$activePage = 'progress';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h2 class="h4 fw-bold text-navy mb-1">Learning Progress &amp; Analisis Skill</h2>
        <p class="text-muted small mb-0">Statistik aktual dari seluruh sesi latihan dan simulasi ujian yang telah Anda selesaikan.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= h(appUrl('pages/progress.php')) ?>" class="btn btn-sm <?= $packageFilter === null ? 'btn-navy' : 'btn-outline-secondary' ?>">Semua Paket</a>
        <?php foreach ($packages as $pkg): ?>
            <?php $pid = (int) $pkg['id']; ?>
            <a href="<?= h(appUrl('pages/progress.php?package_id=' . $pid)) ?>"
               class="btn btn-sm <?= $packageFilter === $pid ? 'btn-accent' : 'btn-outline-secondary' ?>">
                <?= h(formatPackageShortLabel($pid)) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Category Averages -->
<section class="row g-3 mb-4">
    <?php
    $catCards = [
        1 => ['icon' => 'bi-headphones', 'color' => 'primary', 'label' => 'Rata-rata Listening'],
        2 => ['icon' => 'bi-diagram-3-fill', 'color' => 'warning', 'label' => 'Rata-rata Structure'],
        3 => ['icon' => 'bi-book-half', 'color' => 'success', 'label' => 'Rata-rata Reading'],
    ];
    foreach ($catCards as $cid => $meta):
        $data = $catMap[$cid] ?? ['accuracy' => 0, 'correct_count' => 0, 'attempts' => 0, 'unique_questions' => 0];
        $avgCatConv = convertSectionToStep200((int) $data['correct_count'], (int) $data['attempts']);
    ?>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div>
                    <div class="small text-muted fw-medium"><?= h($meta['label']) ?></div>
                    <div class="stat-value mt-1"><?= number_format((float) $data['accuracy'], 1) ?>%</div>
                </div>
                <div class="stat-icon-box bg-<?= $meta['color'] ?> bg-opacity-10 text-<?= $meta['color'] ?>">
                    <i class="bi <?= $meta['icon'] ?>"></i>
                </div>
            </div>
            <div class="progress progress-modern mb-2">
                <div class="progress-bar bg-<?= $meta['color'] ?>" style="width: <?= min(100, (float) $data['accuracy']) ?>%"></div>
            </div>
            <div class="d-flex justify-content-between small text-muted">
                <span><?= (int) $data['correct_count'] ?> / <?= (int) $data['attempts'] ?> benar</span>
                <span>Skor Bagian: <strong class="text-navy"><?= (int) $data['attempts'] > 0 ? number_format((float) $avgCatConv['scaled'], 1) . '/200' : '-' ?></strong></span>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</section>

<?php
$hasAllAvg = (($catMap[1]['attempts'] ?? 0) > 0) && (($catMap[2]['attempts'] ?? 0) > 0) && (($catMap[3]['attempts'] ?? 0) > 0);
if ($hasAllAvg):
    $s1 = convertSectionToStep200((int) $catMap[1]['correct_count'], (int) $catMap[1]['attempts'])['exact_score'];
    $s2 = convertSectionToStep200((int) $catMap[2]['correct_count'], (int) $catMap[2]['attempts'])['exact_score'];
    $s3 = convertSectionToStep200((int) $catMap[3]['correct_count'], (int) $catMap[3]['attempts'])['exact_score'];
    $avgStepTotal = max(0, min(600, (int) round($s1 + $s2 + $s3)));
    $avgLevel = getStepScaleInterpretation($avgStepTotal);
?>
<section class="step-card p-4 mb-4 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
    <div>
        <div class="small text-muted fw-semibold text-uppercase">Estimasi Skor STEP Berdasarkan Rata-rata Semua Sesi (Maks. 600)</div>
        <div class="d-flex align-items-center gap-3 mt-1">
            <span class="display-6 fw-extrabold text-accent" style="font-family: 'Plus Jakarta Sans', sans-serif;"><?= $avgStepTotal ?><span class="fs-5 text-muted fw-normal"> / 600</span></span>
            <span class="badge bg-<?= h($avgLevel['badge']) ?> bg-opacity-10 text-<?= h($avgLevel['badge']) ?> border border-<?= h($avgLevel['badge']) ?> border-opacity-25 px-3 py-2">
                <?= h($avgLevel['short']) ?>
            </span>
        </div>
    </div>
    <div class="small text-muted">
        Listening: <strong><?= number_format($s1, 1) ?>/200</strong> &bull; Structure: <strong><?= number_format($s2, 1) ?>/200</strong> &bull; Reading: <strong><?= number_format($s3, 1) ?>/200</strong>
        <div style="font-size: 0.78rem;">Rumus: <code>(Benar / 30) &times; 200</code> per kategori &bull; Total maks. 600</div>
    </div>
</section>
<?php endif; ?>

<!-- Best Skill vs Most Frequently Wrong Skill -->
<section class="row g-4 mb-4">
    <div class="col-md-6">
        <div class="step-card p-4 h-100 border-start border-4 border-success">
            <div class="small text-success fw-bold text-uppercase mb-1">
                <i class="bi bi-award-fill me-1"></i>Skill dengan Performa Terbaik
            </div>
            <?php if ($bestSkill): ?>
                <h5 class="fw-bold text-navy mb-1"><?= h($bestSkill['skill']) ?></h5>
                <div class="small text-muted mb-2"><?= h($bestSkill['category_name']) ?></div>
                <div class="d-flex align-items-center gap-3">
                    <span class="badge bg-success fs-6 px-3 py-2"><?= number_format($bestSkill['accuracy'], 1) ?>% Akurasi</span>
                    <span class="small text-muted"><?= $bestSkill['correct_count'] ?> / <?= $bestSkill['total_attempts'] ?> benar</span>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-0">Belum ada data. Selesaikan minimal 1 sesi latihan untuk melihat skill terbaik Anda.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-md-6">
        <div class="step-card p-4 h-100 border-start border-4 border-danger">
            <div class="small text-danger fw-bold text-uppercase mb-1">
                <i class="bi bi-exclamation-triangle-fill me-1"></i>Skill yang Paling Sering Salah
            </div>
            <?php if ($weakestSkill): ?>
                <h5 class="fw-bold text-navy mb-1"><?= h($weakestSkill['skill']) ?></h5>
                <div class="small text-muted mb-2"><?= h($weakestSkill['category_name']) ?></div>
                <div class="d-flex align-items-center gap-3">
                    <span class="badge bg-danger fs-6 px-3 py-2"><?= $weakestSkill['wrong_or_empty_count'] ?> Kali Salah/Kosong</span>
                    <span class="small text-muted">Akurasi <?= number_format($weakestSkill['accuracy'], 1) ?>%</span>
                </div>
            <?php elseif (!empty($skillRows)): ?>
                <h5 class="fw-bold text-success mb-1">Tidak Ada Kesalahan!</h5>
                <p class="text-muted small mb-0">Semua soal yang telah Anda kerjakan sejauh ini dijawab dengan benar.</p>
            <?php else: ?>
                <p class="text-muted small mb-0">Belum ada data kesalahan karena Anda belum menyelesaikan sesi latihan.</p>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Charts & Practice Recommendations -->
<section class="row g-4 mb-4">
    <div class="col-lg-7">
        <div class="step-card p-4 h-100">
            <h5 class="fw-bold text-navy mb-1">Grafik Perkembangan Nilai</h5>
            <p class="small text-muted mb-3">Tren skor Anda dari 20 sesi terakhir yang telah diselesaikan.</p>
            <?php if (empty($chartScores)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-graph-up fs-1 d-block mb-2 opacity-50"></i>
                    Belum ada data riwayat nilai untuk ditampilkan.
                </div>
            <?php else: ?>
                <div style="position: relative; height: 270px;">
                    <canvas id="progressTrendChart"></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="step-card p-4 h-100">
            <h5 class="fw-bold text-navy mb-1">Rekomendasi Latihan</h5>
            <p class="small text-muted mb-3">Prioritas latihan yang disarankan berdasarkan analisis kesalahan Anda.</p>

            <?php if (empty($skillRows)): ?>
                <div class="bg-light rounded-3 p-3 border small text-muted mb-3">
                    Selesaikan satu paket Practice atau Exam Simulation agar sistem dapat mendeteksi pola kesalahan Anda dan memberi rekomendasi spesifik.
                </div>
                <a href="<?= h(appUrl('pages/practice.php')) ?>" class="btn btn-accent btn-sm">Mulai Latihan Sekarang</a>
            <?php elseif (empty($recommendations)): ?>
                <div class="alert alert-success border-0 small">
                    <i class="bi bi-check-circle-fill me-1"></i>
                    Semua skill yang sudah Anda kerjakan memiliki akurasi &ge; 80%! Tantang diri Anda dengan <strong>Exam Simulation (90 Soal)</strong>.
                </div>
                <a href="<?= h(appUrl('pages/practice.php?tab=simulation')) ?>" class="btn btn-navy btn-sm">Coba Exam Simulation</a>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($recommendations as $rec): ?>
                        <div class="p-3 rounded-3 bg-light border">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <div class="fw-bold text-navy small"><?= h($rec['skill']) ?></div>
                                <span class="badge bg-danger bg-opacity-10 text-danger"><?= number_format($rec['accuracy'], 0) ?>%</span>
                            </div>
                            <div class="small text-muted mb-2">
                                Kategori: <?= h($rec['category_name']) ?> &bull; <?= $rec['mistakes'] ?> kesalahan
                            </div>
                            <form method="POST" action="<?= h(appUrl('actions/start_exam.php')) ?>" class="m-0">
                                <?= csrfField() ?>
                                <input type="hidden" name="exam_mode" value="practice">
                                <input type="hidden" name="package_id" value="<?= $packageFilter ?? 1 ?>">
                                <input type="hidden" name="category_id" value="<?= $rec['category_id'] ?>">
                                <input type="hidden" name="scope" value="all">
                                <button type="submit" class="btn btn-sm btn-outline-navy">
                                    <i class="bi bi-play-fill me-1"></i>Latih Kategori Ini (<?= h(formatPackageShortLabel($packageFilter ?? 1)) ?>)
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Detailed Skill Breakdown Table -->
<section class="step-card p-4">
    <h5 class="fw-bold text-navy mb-3">Rincian Performa per Skill</h5>
    <?php if (empty($skillRows)): ?>
        <div class="text-center py-4 text-muted small">Belum ada data skill yang tercatat.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr class="small text-muted text-uppercase">
                        <th>Skill</th>
                        <th>Kategori</th>
                        <th class="text-center">Dikerjakan</th>
                        <th class="text-center">Benar</th>
                        <th class="text-center">Salah/Kosong</th>
                        <th style="width: 180px;">Akurasi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($skillRows as $sr): ?>
                        <?php
                        $acc = (float) $sr['accuracy'];
                        $barCls = $acc >= 80 ? 'bg-success' : ($acc >= 60 ? 'bg-warning' : 'bg-danger');
                        ?>
                        <tr>
                            <td class="fw-semibold text-navy small"><?= h($sr['skill']) ?></td>
                            <td class="small text-muted"><?= h($sr['category_name']) ?></td>
                            <td class="text-center small"><?= $sr['total_attempts'] ?></td>
                            <td class="text-center small text-success fw-semibold"><?= $sr['correct_count'] ?></td>
                            <td class="text-center small text-danger fw-semibold"><?= $sr['wrong_or_empty_count'] ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress progress-modern flex-grow-1" style="height: 8px;">
                                        <div class="progress-bar <?= $barCls ?>" style="width: <?= $acc ?>%"></div>
                                    </div>
                                    <span class="small fw-bold text-navy" style="min-width: 44px;"><?= number_format($acc, 0) ?>%</span>
                                </div>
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
    const ctx = document.getElementById('progressTrendChart');
    if (!ctx) return;
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>,
            datasets: [{
                label: 'Nilai (%)',
                data: <?= json_encode($chartScores) ?>,
                borderColor: '#0f2744',
                backgroundColor: 'rgba(15, 39, 68, 0.1)',
                borderWidth: 3,
                pointBackgroundColor: '#f97316',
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
                y: { beginAtZero: true, max: 100, ticks: { callback: v => v + '%' } }
            },
            plugins: { legend: { display: false } }
        }
    });
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
