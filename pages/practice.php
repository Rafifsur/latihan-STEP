<?php
/**
 * Practice Mode & Exam Simulation Selection Page (Supports 3 Question Packages)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireAuth();

$user = currentUser();
$userId = $user['id'];
$pdo = getDB();

$tab = ($_GET['tab'] ?? '') === 'simulation' ? 'simulation' : 'practice';
$activePage = $tab === 'simulation' ? 'simulation' : 'practice';
$pageTitle = $tab === 'simulation' ? 'Exam Simulation' : 'Practice Test';

$packages = getPackages($pdo);
$packageIds = array_map(fn($p) => (int) $p['id'], $packages);
$selectedPackageId = isset($_GET['package_id']) ? (int) $_GET['package_id'] : 1;
if (!in_array($selectedPackageId, $packageIds, true)) {
    $selectedPackageId = $packageIds[0] ?? 1;
}
$selectedPackage = getPackageById($pdo, $selectedPackageId) ?? ($packages[0] ?? null);

// Completed session count per package for current user
$pkgStatsStmt = $pdo->prepare("
    SELECT package_id, COUNT(*) AS completed_count, MAX(final_score) AS best_pct
    FROM exam_sessions
    WHERE user_id = :uid AND status = 'completed'
    GROUP BY package_id
");
$pkgStatsStmt->execute([':uid' => $userId]);
$pkgStats = [];
foreach ($pkgStatsStmt->fetchAll() as $row) {
    $pkgStats[(int) $row['package_id']] = $row;
}

// Fetch reading passage titles for the currently selected package
$rPassStmt = $pdo->prepare("
    SELECT id, title
    FROM passages
    WHERE package_id = :pid AND category_id = 3
    ORDER BY id ASC
");
$rPassStmt->execute([':pid' => $selectedPackageId]);
$readingPassages = $rPassStmt->fetchAll();

$catStmt = $pdo->query("SELECT * FROM categories ORDER BY id ASC");
$categories = $catStmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h2 class="h4 fw-bold text-navy mb-1">Pilih Paket &amp; Mode Latihan STEP</h2>
        <p class="text-muted small mb-0">Tersedia <strong><?= count($packages) ?> Paket Soal</strong> (270 soal total: masing-masing 90 soal Listening, Structure, &amp; Reading).</p>
    </div>
    <ul class="nav nav-pills bg-white p-1 rounded-3 border shadow-sm">
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'practice' ? 'active bg-navy' : 'text-navy' ?>"
               href="<?= h(appUrl('pages/practice.php?package_id=' . $selectedPackageId)) ?>">
                <i class="bi bi-journal-check me-1"></i>Practice Mode
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $tab === 'simulation' ? 'active bg-accent text-white' : 'text-navy' ?>"
               href="<?= h(appUrl('pages/practice.php?tab=simulation&package_id=' . $selectedPackageId)) ?>">
                <i class="bi bi-stopwatch-fill me-1"></i>Exam Simulation (90 Soal)
            </a>
        </li>
    </ul>
</div>

<!-- PACKAGE SELECTOR (PAKET 1 / PAKET 2 / PAKET 3) -->
<section class="mb-4">
    <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="small fw-bold text-navy text-uppercase">
            <i class="bi bi-collection-fill text-accent me-1"></i>1. Pilih Paket Soal
        </span>
        <span class="badge bg-navy px-3 py-1">
            Paket Aktif: <?= h(formatPackageShortLabel($selectedPackageId)) ?>
        </span>
    </div>
    <div class="row g-3">
        <?php foreach ($packages as $pkg): ?>
            <?php
            $pid = (int) $pkg['id'];
            $isSelected = ($pid === $selectedPackageId);
            $st = $pkgStats[$pid] ?? null;
            $pkgUrl = appUrl('pages/practice.php?' . ($tab === 'simulation' ? 'tab=simulation&' : '') . 'package_id=' . $pid);
            ?>
            <div class="col-md-4">
                <a href="<?= h($pkgUrl) ?>" class="text-decoration-none d-block h-100">
                    <div class="step-card p-3 h-100 transition <?= $isSelected ? 'border-2 border-warning shadow-sm' : '' ?>"
                         style="<?= $isSelected ? 'background: linear-gradient(135deg, #fff7ed 0%, #ffffff 100%); border-color: #f97316 !important;' : '' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge <?= $isSelected ? 'bg-accent text-white' : 'bg-navy text-white' ?> px-3 py-1">
                                <?= h(formatPackageShortLabel($pid)) ?>
                            </span>
                            <?php if ($isSelected): ?>
                                <span class="small fw-bold text-accent"><i class="bi bi-check-circle-fill me-1"></i>Dipilih</span>
                            <?php elseif ($st): ?>
                                <span class="small text-success fw-medium"><i class="bi bi-check2 me-1"></i><?= (int) $st['completed_count'] ?>x selesai</span>
                            <?php else: ?>
                                <span class="small text-muted">Belum dikerjakan</span>
                            <?php endif; ?>
                        </div>
                        <div class="fw-bold text-navy small mb-1"><?= h($pkg['package_name']) ?></div>
                        <div class="text-muted" style="font-size: 0.78rem; line-height: 1.4;">
                            <?= h($pkg['description']) ?>
                        </div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<div class="d-flex align-items-center justify-content-between mb-3">
    <span class="small fw-bold text-navy text-uppercase">
        <i class="bi bi-sliders text-accent me-1"></i>2. Mulai <?= $tab === 'simulation' ? 'Exam Simulation' : 'Practice Mode' ?> &mdash; <?= h(formatPackageShortLabel($selectedPackageId)) ?>
    </span>
</div>

<?php if ($tab === 'simulation'): ?>
<!-- EXAM SIMULATION PANEL -->
<div class="step-card p-4 p-lg-5">
    <div class="row align-items-center g-4">
        <div class="col-lg-8">
            <div class="d-flex flex-wrap gap-2 mb-3">
                <span class="badge bg-accent text-white fw-semibold px-3 py-2 rounded-pill">
                    <i class="bi bi-collection me-1"></i><?= h(formatPackageShortLabel($selectedPackageId)) ?>
                </span>
                <span class="badge bg-warning text-dark fw-semibold px-3 py-2 rounded-pill">
                    <i class="bi bi-shield-check me-1"></i>Mode Ujian Lengkap
                </span>
            </div>
            <h3 class="fw-bold text-navy mb-2">Simulasi Ujian STEP Lengkap (90 Soal)</h3>
            <p class="text-muted mb-4">
                Anda akan mengerjakan <strong><?= h($selectedPackage['package_name'] ?? formatPackageShortLabel($selectedPackageId)) ?></strong> dengan urutan kategori standar, penghitung waktu mundur, serta penilaian otomatis di server setelah selesai.
            </p>

            <div class="row g-3 mb-4">
                <div class="col-sm-4">
                    <div class="p-3 rounded-3 bg-light border h-100">
                        <div class="small text-muted">Section I (Soal 1–30)</div>
                        <div class="fw-bold text-navy mt-1"><i class="bi bi-headphones text-accent me-1"></i>Listening</div>
                        <div class="small text-muted mt-1">Part A, Part B, Part C</div>
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="p-3 rounded-3 bg-light border h-100">
                        <div class="small text-muted">Section II (Soal 31–60)</div>
                        <div class="fw-bold text-navy mt-1"><i class="bi bi-diagram-3 text-accent me-1"></i>Structure</div>
                        <div class="small text-muted mt-1">Completion &amp; Error ID</div>
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="p-3 rounded-3 bg-light border h-100">
                        <div class="small text-muted">Section III (Soal 61–90)</div>
                        <div class="fw-bold text-navy mt-1"><i class="bi bi-book text-accent me-1"></i>Reading</div>
                        <div class="small text-muted mt-1">3 Academic Passages</div>
                    </div>
                </div>
            </div>

            <div class="bg-light rounded-3 p-3 border small">
                <div class="fw-bold text-navy mb-2"><i class="bi bi-info-circle-fill text-accent me-1"></i>Ketentuan Exam Simulation:</div>
                <ul class="mb-0 ps-3 text-muted">
                    <li>Waktu pengerjaan: <strong>120 menit</strong> (auto-submit otomatis saat waktu habis).</li>
                    <li>Jawaban tersimpan otomatis saat memilih opsi atau berpindah soal.</li>
                    <li>Anda dapat menggunakan tombol <strong>Previous</strong>, <strong>Next</strong>, panel nomor soal, dan <strong>Mark for Review</strong>.</li>
                    <li>Kunci jawaban dan pembahasan tidak ditampilkan selama ujian berlangsung.</li>
                    <li>Soal yang tidak dijawab tidak dihitung sebagai benar.</li>
                </ul>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="p-4 rounded-4 text-white" style="background: linear-gradient(155deg, #0f2744, #1f4778);">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-white-50 small">Ringkasan Simulasi</span>
                    <span class="badge bg-accent"><?= h(formatPackageShortLabel($selectedPackageId)) ?></span>
                </div>
                <h4 class="fw-bold mb-3">90 Soal Lengkap</h4>
                <ul class="list-unstyled small mb-4 d-flex flex-column gap-2">
                    <li><i class="bi bi-collection me-2 text-accent"></i>Paket: <?= h(formatPackageShortLabel($selectedPackageId)) ?></li>
                    <li><i class="bi bi-clock me-2 text-accent"></i>Durasi: 120 Menit</li>
                    <li><i class="bi bi-list-ol me-2 text-accent"></i>Urutan: Listening (30) &rarr; Structure (30) &rarr; Reading (30)</li>
                    <li><i class="bi bi-award me-2 text-accent"></i>Skor Maksimal: 600 (200 per kategori &times; 3)</li>
                </ul>
                <form method="POST" action="<?= h(appUrl('actions/start_exam.php')) ?>">
                    <?= csrfField() ?>
                    <input type="hidden" name="exam_mode" value="simulation">
                    <input type="hidden" name="package_id" value="<?= $selectedPackageId ?>">
                    <button type="submit" class="btn btn-accent w-100 py-2 fs-6">
                        <i class="bi bi-play-fill me-1"></i>Mulai Simulasi <?= h(formatPackageShortLabel($selectedPackageId)) ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php else: ?>
<!-- PRACTICE MODE CARDS -->
<div class="row g-4">
    <!-- Category 1: Listening -->
    <div class="col-lg-4">
        <div class="step-card p-4 h-100 d-flex flex-column">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="stat-icon-box bg-primary bg-opacity-10 text-primary">
                    <i class="bi bi-headphones"></i>
                </div>
                <div>
                    <span class="badge bg-accent text-white me-1"><?= h(formatPackageShortLabel($selectedPackageId)) ?></span>
                    <span class="badge bg-primary bg-opacity-10 text-primary mb-1">Section I &bull; 1–30</span>
                    <h5 class="fw-bold text-navy mb-0">Listening Comprehension</h5>
                </div>
            </div>
            <p class="small text-muted">
                <?= h($categories[0]['description'] ?? '') ?>
            </p>
            <div class="small text-muted bg-light rounded-3 p-2 px-3 mb-3 border">
                <i class="bi bi-volume-up text-accent me-1"></i>
                Dilengkapi skrip dialog tertulis &amp; fitur bantu Text-to-Speech (Web Speech API).
            </div>

            <form method="POST" action="<?= h(appUrl('actions/start_exam.php')) ?>" class="mt-auto">
                <?= csrfField() ?>
                <input type="hidden" name="exam_mode" value="practice">
                <input type="hidden" name="package_id" value="<?= $selectedPackageId ?>">
                <input type="hidden" name="category_id" value="1">
                <label class="form-label small fw-semibold text-navy">Pilih Bagian Materi:</label>
                <select name="scope" class="form-select form-select-sm mb-3">
                    <option value="all">Semua Soal Listening (Soal 1–30)</option>
                    <option value="part_a">Part A: Short Conversations (Soal 1–15)</option>
                    <option value="part_b">Part B: Extended Conversations (Soal 16–22)</option>
                    <option value="part_c">Part C: Long Talks &amp; Monologues (Soal 23–30)</option>
                </select>
                <button type="submit" class="btn btn-navy w-100">
                    <i class="bi bi-play-fill me-1"></i>Mulai Listening (<?= h(formatPackageShortLabel($selectedPackageId)) ?>)
                </button>
            </form>
        </div>
    </div>

    <!-- Category 2: Structure -->
    <div class="col-lg-4">
        <div class="step-card p-4 h-100 d-flex flex-column">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="stat-icon-box" style="background: rgba(249, 115, 22, 0.14); color: #ea580c;">
                    <i class="bi bi-diagram-3-fill"></i>
                </div>
                <div>
                    <span class="badge bg-accent text-white me-1"><?= h(formatPackageShortLabel($selectedPackageId)) ?></span>
                    <span class="badge bg-warning bg-opacity-15 text-dark mb-1">Section II &bull; 31–60</span>
                    <h5 class="fw-bold text-navy mb-0">Structure &amp; Written Expression</h5>
                </div>
            </div>
            <p class="small text-muted">
                <?= h($categories[1]['description'] ?? '') ?>
            </p>
            <div class="small text-muted bg-light rounded-3 p-2 px-3 mb-3 border">
                <i class="bi bi-check2-circle text-accent me-1"></i>
                Mencakup Sentence Completion (31–45) dan Error Identification bergaris bawah (46–60).
            </div>

            <form method="POST" action="<?= h(appUrl('actions/start_exam.php')) ?>" class="mt-auto">
                <?= csrfField() ?>
                <input type="hidden" name="exam_mode" value="practice">
                <input type="hidden" name="package_id" value="<?= $selectedPackageId ?>">
                <input type="hidden" name="category_id" value="2">
                <label class="form-label small fw-semibold text-navy">Pilih Bagian Materi:</label>
                <select name="scope" class="form-select form-select-sm mb-3">
                    <option value="all">Semua Soal Structure (Soal 31–60)</option>
                    <option value="part_a">Part A: Sentence Completion (Soal 31–45)</option>
                    <option value="part_b">Part B: Error Identification (Soal 46–60)</option>
                </select>
                <button type="submit" class="btn btn-navy w-100">
                    <i class="bi bi-play-fill me-1"></i>Mulai Structure (<?= h(formatPackageShortLabel($selectedPackageId)) ?>)
                </button>
            </form>
        </div>
    </div>

    <!-- Category 3: Reading -->
    <div class="col-lg-4">
        <div class="step-card p-4 h-100 d-flex flex-column">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="stat-icon-box bg-success bg-opacity-10 text-success">
                    <i class="bi bi-book-half"></i>
                </div>
                <div>
                    <span class="badge bg-accent text-white me-1"><?= h(formatPackageShortLabel($selectedPackageId)) ?></span>
                    <span class="badge bg-success bg-opacity-10 text-success mb-1">Section III &bull; 61–90</span>
                    <h5 class="fw-bold text-navy mb-0">Reading Comprehension</h5>
                </div>
            </div>
            <p class="small text-muted">
                <?= h($categories[2]['description'] ?? '') ?>
            </p>
            <div class="small text-muted bg-light rounded-3 p-2 px-3 mb-3 border">
                <i class="bi bi-file-text text-accent me-1"></i>
                3 Teks Akademis lengkap dengan tampilan split-screen agar nyaman dibaca.
            </div>

            <form method="POST" action="<?= h(appUrl('actions/start_exam.php')) ?>" class="mt-auto">
                <?= csrfField() ?>
                <input type="hidden" name="exam_mode" value="practice">
                <input type="hidden" name="package_id" value="<?= $selectedPackageId ?>">
                <input type="hidden" name="category_id" value="3">
                <label class="form-label small fw-semibold text-navy">Pilih Teks Bacaan:</label>
                <select name="scope" class="form-select form-select-sm mb-3">
                    <option value="all">Semua Teks Reading (Soal 61–90)</option>
                    <option value="text_1"><?= h($readingPassages[0]['title'] ?? 'Passage 1') ?> (61–70)</option>
                    <option value="text_2"><?= h($readingPassages[1]['title'] ?? 'Passage 2') ?> (71–80)</option>
                    <option value="text_3"><?= h($readingPassages[2]['title'] ?? 'Passage 3') ?> (81–90)</option>
                </select>
                <button type="submit" class="btn btn-navy w-100">
                    <i class="bi bi-play-fill me-1"></i>Mulai Reading (<?= h(formatPackageShortLabel($selectedPackageId)) ?>)
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Quick CTA to Full Simulation -->
<div class="step-card p-4 mt-4 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 bg-white">
    <div>
        <h6 class="fw-bold text-navy mb-1"><i class="bi bi-stopwatch-fill text-accent me-2"></i>Siap menguji ketahanan ujian penuh pada <?= h(formatPackageShortLabel($selectedPackageId)) ?>?</h6>
        <p class="small text-muted mb-0">Coba <strong>Exam Simulation (90 Soal)</strong> dengan timer 120 menit dan rekap nilai per kategori (maks. 600).</p>
    </div>
    <a href="<?= h(appUrl('pages/practice.php?tab=simulation&package_id=' . $selectedPackageId)) ?>" class="btn btn-accent px-4 flex-shrink-0">
        Buka Simulasi <?= h(formatPackageShortLabel($selectedPackageId)) ?>
    </a>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
