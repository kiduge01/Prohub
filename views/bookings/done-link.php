<div class="page narrow"><div class="card stack">
    <h1><?= e($booking['status'] === 'done' ? t('Is the job done?') : $booking['service_title']) ?></h1>
    <?php if ($booking['status'] === 'done'): ?>
        <p><?= e(t('{name} says {service} is finished.', ['name' => $booking['display_name'], 'service' => $booking['service_title']])) ?></p>
        <form method="post" action="/done/<?= e($token) ?>"><?= csrf_field() ?><button class="button"><?= icon('check') ?><?= e(t('Yes, the job is done')) ?></button></form>
        <p><?= e(t('If something is wrong, do not confirm.')) ?> <a href="/bookings/<?= e($booking['reference']) ?>"><?= e(t('Sign in and report a problem')) ?></a></p>
    <?php elseif ($booking['status'] === 'completed'): ?>
        <p class="notice"><?= e(t('This job is complete. Thank you.')) ?></p>
        <p><a href="/bookings/<?= e($booking['reference']) ?>"><?= e(t('Sign in to leave a review')) ?></a></p>
    <?php else: ?>
        <p><?= e(t('This booking has changed.')) ?> <a href="/bookings/<?= e($booking['reference']) ?>"><?= e(t('Sign in to see it')) ?></a></p>
    <?php endif ?>
</div></div>
