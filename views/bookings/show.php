<?php
$status = $booking['status'];
$other = $isPro ? $booking['client_name'] : $booking['display_name'];
$phone = $isPro ? $booking['client_phone'] : $booking['pro_phone'];
$expired = $quote && $quote['status'] === 'sent' && $quote['expires_at'] < utc_now();
$canCancel = in_array($status, ['requested', 'quoted', 'confirmed'], true) && ($booking['starts_at'] === null || $booking['starts_at'] > utc_now());
$action = '/bookings/' . $booking['reference'];
?>
<div class="wrap page narrow">
    <p><a href="<?= $isPro ? '/pro/bookings' : '/bookings' ?>"><?= e(t('All bookings')) ?></a></p>
    <h1><?= e($booking['service_title']) ?></h1>
    <p><span class="status <?= e($status) ?>"><?= e(status_label($status)) ?></span></p>
    <?php require ROOT . '/views/partials/error.php' ?>

    <dl class="facts">
        <dt><?= e($isPro ? t('Client') : t('Professional')) ?></dt>
        <dd><?php if ($isPro): ?><?= e($other) ?><?php else: ?><a href="/p/<?= e($booking['slug']) ?>"><?= e($other) ?></a><?php endif ?></dd>
        <?php if ($booking['starts_at']): ?><dt><?= icon('clock') ?> <?= e(t('Time')) ?></dt><dd><?= e(local_time($booking['starts_at'], $booking['timezone'])) ?></dd><?php endif ?>
        <?php if ($booking['agreed_price'] !== null): ?><dt><?= icon('cash') ?> <?= e(t('Agreed price')) ?></dt><dd><?= e(t('{price}, paid in cash', ['price' => money($booking['agreed_price'], $booking['currency'])])) ?></dd><?php endif ?>
        <?php if ($status === 'confirmed'): ?><dt><?= icon('phone') ?> <?= e(t('Phone')) ?></dt><dd><a href="tel:+<?= e($phone) ?>"><?= e(Hub\Accounts\Phone::pretty($phone)) ?></a></dd><?php endif ?>
        <?php if ($booking['preferred_date']): ?><dt><?= e(t('Wanted on')) ?></dt><dd><?= e(date('D j M Y', strtotime($booking['preferred_date']))) ?></dd><?php endif ?>
        <?php if ($booking['location'] !== ''): ?><dt><?= icon('location') ?> <?= e(t('Where')) ?></dt><dd><?= e($booking['location']) ?></dd><?php endif ?>
        <?php if ($booking['details'] !== ''): ?><dt><?= e($booking['style'] === 'quote' ? t('The job') : t('Note')) ?></dt><dd class="preline"><?= e($booking['details']) ?></dd><?php endif ?>
        <?php if ($status === 'cancelled'): ?><dt><?= e(t('Cancelled by')) ?></dt><dd><?= e($booking['cancelled_by'] === $user['id'] ? t('You') : $other) ?><?= $booking['cancel_reason'] ? e(': ' . $booking['cancel_reason']) : '' ?></dd><?php endif ?>
        <dt><?= e(t('Reference')) ?></dt><dd><?= e($booking['reference']) ?></dd>
    </dl>

    <?php if ($status === 'quoted' && $quote): ?>
        <section class="offer stack">
            <h2><?= e($isPro ? t('Your price') : t('Their price')) ?></h2>
            <p class="amount"><?= e(money($quote['amount'], $quote['currency'])) ?></p>
            <?php if ($quote['message'] !== ''): ?><p class="preline"><?= e($quote['message']) ?></p><?php endif ?>
            <p class="small"><?= e($expired ? t('This price has expired.') : t('Valid until {date}', ['date' => local_time($quote['expires_at'], $booking['timezone'], 'D j M, H:i')])) ?></p>
            <?php if (!$isPro && !$expired): ?>
                <form method="post" action="<?= e($action) ?>/accept"><?= csrf_field() ?><input type="hidden" name="quote_id" value="<?= e($quote['id']) ?>">
                    <button class="button"><?= icon('check') ?><?= e(t('Accept {price}', ['price' => money($quote['amount'], $quote['currency'])])) ?></button></form>
            <?php endif ?>
        </section>
    <?php endif ?>

    <?php if ($isPro && in_array($status, ['requested', 'quoted'], true)): ?>
        <form class="section stack" method="post" action="<?= e($action) ?>/quote">
            <?= csrf_field() ?>
            <h2><?= e($status === 'requested' ? t('Send your price') : t('Change your price')) ?></h2>
            <div class="pair">
                <label class="field"><span><?= e(t('Price in {currency}', ['currency' => $booking['currency']])) ?></span>
                    <input name="amount" inputmode="numeric" value="<?= e($values['amount'] ?? '') ?>" placeholder="150,000" required></label>
                <label class="field"><span><?= e(t('Valid for')) ?></span>
                    <select name="valid_days"><?php foreach ([3, 7, 14] as $days): ?><option value="<?= $days ?>"<?= (int) ($values['valid_days'] ?? 7) === $days ? ' selected' : '' ?>><?= e(t('{n} days', ['n' => $days])) ?></option><?php endforeach ?></select></label>
            </div>
            <label class="field"><span><?= e(t('What the price covers (optional)')) ?></span><textarea name="message" maxlength="2000"><?= e($values['message'] ?? '') ?></textarea></label>
            <button class="button"><?= icon('send') ?><?= e(t('Send price')) ?></button>
        </form>
    <?php endif ?>

    <?php if ($canCancel): ?>
        <form class="section stack" method="post" action="<?= e($action) ?>/cancel" data-confirm="<?= e(t('Cancel this booking?')) ?>">
            <?= csrf_field() ?>
            <label class="field"><span><?= e($isPro ? t('Cannot do it? Tell the client why (optional)') : t('Changed your mind? Say why (optional)')) ?></span><input name="reason" maxlength="255"></label>
            <button class="button plain"><?= e($status === 'confirmed' ? t('Cancel booking') : ($isPro ? t('Turn down request') : t('Cancel request'))) ?></button>
        </form>
    <?php endif ?>
</div>
