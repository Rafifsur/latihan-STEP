<?php
/**
 * Shared Footer & Scripts
 */

declare(strict_types=1);

$user = currentUser();
$isExamPage = $isExamPage ?? false;
$extraScripts = $extraScripts ?? [];
?>
<?php if ($user !== null && !$isExamPage): ?>
        </main>
        <footer class="app-footer">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
                <span>&copy; <?= date('Y') ?> <strong><?= h(APP_NAME) ?></strong> &mdash; <?= h(APP_SUBTITLE) ?> (UPT Bahasa UNSOED Practice Booklet)</span>
                <span class="text-muted small"><?= h(APP_TAGLINE) ?></span>
            </div>
        </footer>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= h(appUrl('assets/js/main.js')) ?>"></script>
<?php foreach ($extraScripts as $scriptPath): ?>
<script src="<?= h(appUrl($scriptPath)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
