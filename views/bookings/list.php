<div class="wrap page">
    <?php if ($side === 'pro') { require ROOT . '/views/pro/tabs.php'; } ?>
    <h1><?= e($title) ?></h1>
    <div class="section">
        <?php if ($bookings): require __DIR__ . '/rows.php'; elseif ($side === 'pro'): ?>
            <p><?= e(t('No bookings yet. Share the link to your page with your clients to get the first one.')) ?></p>
        <?php else: ?>
            <p><?= e(t('You have not booked anyone yet.')) ?></p>
            <p class="section"><a class="button" href="/search"><?= e(t('Find a professional')) ?></a></p>
        <?php endif ?>
    </div>
</div>
