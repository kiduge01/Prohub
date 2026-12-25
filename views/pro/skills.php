<div class="page">
    <?php require __DIR__ . '/tabs.php' ?>
    <form class="card stack" method="post" action="/pro/skills" data-max="<?= e($max) ?>">
        <?= csrf_field() ?>
        <h1><?= e(t('Skills')) ?></h1>
        <p><?= e(t('You can bid on a posted job only when you have every skill it needs. Choose up to {max}, the ones you do best.', ['max' => $max])) ?></p>
        <?php require ROOT . '/views/partials/error.php' ?>
        <?php require ROOT . '/views/partials/skill-chips.php' ?>
        <button class="button"><?= e(t('Save skills')) ?></button>
    </form>
</div>
