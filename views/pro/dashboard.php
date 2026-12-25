<?php
$published = $pro['published_at'] !== null;
$steps = [
    [true, t('Profile'), '/pro/profile', t('Edit')],
    [$counts['services'] > 0, t('Services and prices'), '/pro/services', $counts['services'] > 0 ? t('Edit') : t('Add')],
    [$counts['works'] > 0, t('Photos of past work'), '/pro/portfolio', $counts['works'] > 0 ? t('Edit') : t('Add')],
];
if ($counts['slot_services'] > 0) {
    $steps[] = [$counts['open_days'] > 0, t('Working hours, so clients can pick a time'), '/pro/hours', $counts['open_days'] > 0 ? t('Edit') : t('Add')];
}
?>
<div class="wrap page">
    <?php require __DIR__ . '/tabs.php' ?>
    <div class="row between">
        <h1><?= e($pro['display_name']) ?></h1>
        <a href="/p/<?= e($pro['slug']) ?>"><?= icon('view') ?> <?= e($published ? t('See your public page') : t('Preview your page')) ?></a>
    </div>

    <?php if ($next): ?>
        <section class="section">
            <h2><?= e($counts['waiting'] ? t('Waiting for your price, and coming up') : t('Coming up')) ?></h2>
            <?php $bookings = $next; $side = 'pro'; require ROOT . '/views/bookings/rows.php' ?>
        </section>
    <?php endif ?>

    <section class="section">
        <h2><?= e($published ? t('Your page is live') : t('Get your page ready')) ?></h2>
        <ul class="steps">
            <?php foreach ($steps as [$done, $label, $path, $action]): ?>
                <li><span class="tick <?= $done ? 'yes' : '' ?>" aria-hidden="true"><?= $done ? icon('check') : '' ?></span>
                    <span><?= e($label) ?><?php if (!$done): ?> <span class="muted small"><?= e(t('not added yet')) ?></span><?php endif ?></span>
                    <a href="<?= $path ?>"><?= e($action) ?></a></li>
            <?php endforeach ?>
        </ul>
        <?php if ($published): ?>
            <form class="section" method="post" action="/pro/unpublish" data-confirm="<?= e(t('Hide your page from clients?')) ?>"><?= csrf_field() ?><button class="link danger"><?= e(t('Hide my page')) ?></button></form>
        <?php else: ?>
            <form class="stack" method="post" action="/pro/publish"><?= csrf_field() ?>
                <p><button class="button"<?= $counts['services'] > 0 ? '' : ' disabled' ?>><?= e(t('Publish my page')) ?></button></p>
                <?php if (!$counts['services']): ?><p class="muted"><?= e(t('You need at least one service before you can publish.')) ?></p><?php endif ?>
            </form>
        <?php endif ?>
    </section>
</div>
