<div class="wrap page narrow stack"<?= $waiting && !$testMode ? ' data-refresh="5"' : '' ?>>
    <p><a href="/bookings/<?= e($booking['reference']) ?>"><?= e(t('Back to the booking')) ?></a></p>
    <h1><?= e($booking['service_title']) ?></h1>
    <?php require ROOT . '/views/partials/error.php' ?>
    <?php if ($waiting): ?>
        <section class="offer stack">
            <h2><?= e(t('Check your phone')) ?></h2>
            <p class="amount"><?= e(money($waiting['amount'], $waiting['currency'])) ?></p>
            <p><?= e(t('We sent a request to {phone}. Enter your mobile money PIN there to approve it.', ['phone' => Hub\Accounts\Phone::pretty($waiting['phone'])])) ?></p>
            <?php if (!$testMode): ?><p class="small"><?= e(t('This page updates by itself. If no request comes within 10 minutes, open this page again to retry.')) ?></p><?php endif ?>
        </section>
        <?php if ($testMode) { require ROOT . '/views/partials/test-payment.php'; } ?>
    <?php else: ?>
        <form class="stack" method="post" action="/bookings/<?= e($booking['reference']) ?>/pay">
            <?= csrf_field() ?>
            <section class="offer">
                <h2><?= e($booking['status'] === 'awaiting_payment' ? t('Pay to confirm your booking') : t('Pay what is left')) ?></h2>
                <p class="amount"><?= e(money($due, $booking['currency'])) ?></p>
                <p><?= e(t('We hold this money. {name} gets it only when the job is done.', ['name' => $booking['display_name']])) ?></p>
            </section>
            <?php if ($booking['pay_by']): ?><p><?= e(t('Pay by {time}, or the booking is cancelled.', ['time' => local_time($booking['pay_by'], $booking['timezone'], 'D j M, H:i')])) ?></p><?php endif ?>
            <label class="field"><span><?= e(t('Mobile money number')) ?></span>
                <input type="tel" name="phone" value="<?= e(preg_replace('/^255/', '0', $phone)) ?>" autocomplete="tel" required></label>
            <button class="button"><?= icon('phone') ?><?= e(t('Pay {price}', ['price' => money($due, $booking['currency'])])) ?></button>
        </form>
    <?php endif ?>
</div>
