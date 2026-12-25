<div class="page">
    <h1><?= e($title) ?></h1>
    <div class="card stack">
        <?php if ($bookings): require __DIR__ . '/rows.php'; elseif ($side === 'pro'): ?>
            <p><?= e(t('No bookings yet. Share the link to your page with your clients to get the first one.')) ?></p>
        <?php else: ?>
            <p><?= e(t('You have not booked anyone yet.')) ?></p>
            <p><a class="button" href="/search"><?= e(t('Find a professional')) ?></a></p>
        <?php endif ?>
    </div>
</div>
