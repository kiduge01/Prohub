<?php
$status = $booking['status'];
$other = $isPro ? $booking['client_name'] : $booking['display_name'];
$phone = $isPro ? $booking['client_phone'] : $booking['pro_phone'];
$expired = $quote && $quote['status'] === 'sent' && $quote['expires_at'] < utc_now();
$canCancel = Hub\Bookings\BookingService::canCancel($booking, $isPro);
$started = $booking['starts_at'] === null || $booking['starts_at'] <= utc_now();
$action = '/bookings/' . $booking['reference'];
?>
<div class="page narrow">
    <p><a href="<?= $isPro ? '/pro/bookings' : '/bookings' ?>"><?= e(t('All bookings')) ?></a></p>
    <?php require ROOT . '/views/partials/error.php' ?>
    <section class="card stack">
    <div class="row between"><h1><?= e($booking['service_title']) ?></h1>
        <span class="status <?= e($status) ?>"><?= e(status_label($status)) ?></span></div>
    <dl class="facts">
        <dt><?= e($isPro ? t('Client') : t('Professional')) ?></dt>
        <dd><?php if ($isPro): ?><?= e($other) ?><?php else: ?><a href="/p/<?= e($booking['slug']) ?>"><?= e($other) ?></a><?php endif ?></dd>
        <?php if ($booking['starts_at']): ?><dt><?= icon('clock') ?> <?= e(t('Time')) ?></dt><dd><?= e(local_time($booking['starts_at'], $booking['timezone'])) ?></dd><?php endif ?>
        <?php if ($booking['agreed_price'] !== null): ?><dt><?= icon('cash') ?> <?= e(t('Agreed price')) ?></dt><dd><?= e($booking['pay_method'] === 'online' ? t('{price}, by mobile money', ['price' => money($booking['agreed_price'], $booking['currency'])]) : t('{price}, in cash', ['price' => money($booking['agreed_price'], $booking['currency'])])) ?>
            <?php if ($paid): ?><br><?= e(t('{price} paid online', ['price' => money($paid, $booking['currency'])])) ?><?= $held ? e(t(', held until the job is done')) : '' ?><?php endif ?></dd><?php endif ?>
        <?php if (in_array($status, ['confirmed', 'done', 'disputed'], true)): ?><dt><?= icon('phone') ?> <?= e(t('Phone')) ?></dt><dd><a href="tel:+<?= e($phone) ?>"><?= e(Hub\Accounts\Phone::pretty($phone)) ?></a></dd><?php endif ?>
        <?php if ($booking['preferred_date']): ?><dt><?= e(t('Wanted on')) ?></dt><dd><?= e(date('D j M Y', strtotime($booking['preferred_date']))) ?></dd><?php endif ?>
        <?php if ($booking['location'] !== ''): ?><dt><?= icon('location') ?> <?= e(t('Where')) ?></dt><dd><?= e($booking['location']) ?></dd><?php endif ?>
        <?php if ($booking['details'] !== ''): ?><dt><?= e($booking['style'] !== 'slot' ? t('The job') : t('Note')) ?></dt><dd class="preline"><?= e($booking['details']) ?></dd><?php endif ?>
        <?php if ($status === 'cancelled'): ?><dt><?= e(t('Cancelled by')) ?></dt><dd><?= e(match ($booking['cancelled_by']) { null => t('Professional Hub'), $user['id'] => t('You'), default => $other }) ?><?= $booking['cancel_reason'] ? e(': ' . $booking['cancel_reason']) : '' ?></dd><?php endif ?>
        <dt><?= e(t('Reference')) ?></dt><dd><?= e($booking['reference']) ?></dd>
    </dl>
    </section>

    <?php if ($status === 'quoted' && $quote): ?>
        <section class="card stack">
            <h2><?= e($isPro ? t('Your price') : t('Their price')) ?></h2>
            <p class="amount"><?= e(money($quote['amount'], $quote['currency'])) ?></p>
            <?php if ($quote['message'] !== ''): ?><p class="preline"><?= e($quote['message']) ?></p><?php endif ?>
            <p class="small"><?= e($expired ? t('This price has expired.') : t('Valid until {date}', ['date' => local_time($quote['expires_at'], $booking['timezone'], 'D j M, H:i')])) ?></p>
            <?php if (!$isPro && !$expired): ?>
                <form class="stack" method="post" action="<?= e($action) ?>/accept"><?= csrf_field() ?><input type="hidden" name="quote_id" value="<?= e($quote['id']) ?>">
                    <?php [$price, $currency] = [$quote['amount'], $quote['currency']]; require ROOT . '/views/partials/pay-choice.php' ?>
                    <button class="button"><?= icon('check') ?><?= e(t('Accept {price}', ['price' => money($quote['amount'], $quote['currency'])])) ?></button></form>
            <?php endif ?>
        </section>
    <?php endif ?>

    <?php if ($isPro && in_array($status, ['requested', 'quoted'], true)): ?>
        <form class="card stack" method="post" action="<?= e($action) ?>/quote">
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

    <?php if (!$isPro && $due > 0): ?>
        <section class="card stack">
            <h2><?= e($status === 'awaiting_payment' ? t('Pay to confirm your booking') : t('Left to pay')) ?></h2>
            <p class="amount"><?= e(money($due, $booking['currency'])) ?></p>
            <p><a class="button" href="<?= e($action) ?>/pay"><?= icon('phone') ?><?= e(t('Pay now')) ?></a></p>
        </section>
    <?php endif ?>

    <?php if ($isPro && $status === 'awaiting_payment'): ?><p class="notice info"><?= e(t('The client agreed. Do not start until their payment arrives and this says Confirmed.')) ?></p><?php endif ?>

    <?php if ($isPro && $status === 'confirmed' && $started): ?>
        <form class="card stack" method="post" action="<?= e($action) ?>/finish">
            <?= csrf_field() ?>
            <h2><?= e(t('Is the job finished?')) ?></h2>
            <?php if ($due > 0): ?>
                <p><?= e(t('The client still has {price} to pay online. Ask them to pay it now.', ['price' => money($due, $booking['currency'])])) ?></p>
                <label class="row"><input type="checkbox" name="rest_in_cash" value="1"> <?= e(t('They paid me the rest in cash')) ?></label>
            <?php else: ?>
                <p><?= e($held ? t('You get a code to show the client. When they confirm, the money goes to your wallet.') : t('You get a code to show the client.')) ?></p>
            <?php endif ?>
            <button class="button"><?= icon('check') ?><?= e(t('Job finished')) ?></button>
        </form>
    <?php endif ?>

    <?php if ($status === 'done' && $isPro): ?>
        <section class="card stack">
            <h2><?= e(t('Show this code to the client')) ?></h2>
            <p class="amount digits"><?= e($booking['completion_code']) ?></p>
            <p><?= e(t('If they do nothing, the job completes by itself on {time}.', ['time' => local_time(gmdate('Y-m-d H:i:s', strtotime($booking['done_at'] . ' UTC') + Hub\Bookings\BookingService::RELEASE_HOURS * 3600), $booking['timezone'], 'D j M, H:i')])) ?></p>
        </section>
    <?php elseif (!$isPro && ($status === 'done' || ($status === 'confirmed' && $started && $due === 0))): ?>
        <section class="card stack">
            <h2><?= e(t('Is the job done?')) ?></h2>
            <?php if ($status === 'done'): ?>
                <form class="stack" method="post" action="<?= e($action) ?>/done"><?= csrf_field() ?>
                    <label class="field"><span><?= e(t('Code from the professional')) ?></span><input class="code" name="code" inputmode="numeric" maxlength="4" autocomplete="off" required></label>
                    <button class="button"><?= icon('check') ?><?= e(t('Confirm with code')) ?></button></form>
            <?php endif ?>
            <form method="post" action="<?= e($action) ?>/done" data-confirm="<?= e(t('Confirm that the job is done?')) ?>"><?= csrf_field() ?><button class="button <?= $status === 'done' ? 'plain' : '' ?>"><?= e($status === 'done' ? t('Job done, I have no code') : t('Job done')) ?></button></form>
            <?php if ($held): ?><p class="small"><?= e(t('This pays the professional. Confirm only when you are happy with the work.')) ?></p><?php endif ?>
        </section>
    <?php endif ?>

    <?php if ($status === 'disputed'): ?><p class="notice info"><?= e(t('A problem was reported. The money for this job is on hold while we look into it.')) ?></p><?php endif ?>
    <?php if ($problem && $problem['status'] === 'resolved'): ?>
        <p class="notice"><?= e(t('Problem settled. {price} was refunded to the client.', ['price' => money($problem['refund_amount'], $booking['currency'])])) ?> <?= e($problem['note']) ?></p>
    <?php endif ?>

    <?php if ($review): ?>
        <section class="card"><h2><?= e($isPro ? t('Their review') : t('Your review')) ?></h2><p><b><?= e(t('{n} out of 5', ['n' => $review['stars']])) ?></b> <span class="preline"><?= e($review['comment']) ?></span></p></section>
    <?php elseif ($status === 'completed' && !$isPro): ?>
        <form class="card stack" method="post" action="<?= e($action) ?>/review">
            <?= csrf_field() ?>
            <h2><?= e(t('How was it?')) ?></h2>
            <fieldset><legend><?= e(t('From 1 (bad) to 5 (excellent)')) ?></legend>
                <div class="times"><?php for ($n = 1; $n <= 5; $n++): ?><label><input type="radio" name="stars" value="<?= $n ?>" required<?= ($values['stars'] ?? '') === (string) $n ? ' checked' : '' ?>><span><?= $n ?></span></label><?php endfor ?></div></fieldset>
            <label class="field"><span><?= e(t('Tell others about it (optional)')) ?></span><textarea name="comment" maxlength="2000"><?= e($values['comment'] ?? '') ?></textarea></label>
            <button class="button"><?= e(t('Publish review')) ?></button>
        </form>
    <?php endif ?>

    <?php if ($canCancel): ?>
        <form class="card stack" method="post" action="<?= e($action) ?>/cancel" data-confirm="<?= e(t('Cancel this booking?')) ?>">
            <?= csrf_field() ?>
            <label class="field"><span><?= e($isPro ? t('Cannot do it? Tell the client why (optional)') : t('Changed your mind? Say why (optional)')) ?></span><input name="reason" maxlength="255"></label>
            <button class="button plain"><?= e($status === 'confirmed' ? t('Cancel booking') : ($isPro ? t('Turn down request') : t('Cancel request'))) ?></button>
        </form>
    <?php endif ?>

    <?php if ($held > 0 && in_array($status, ['confirmed', 'done'], true)): ?>
        <details class="card stack">
            <summary><?= icon('problem') ?> <?= e(t('Something is wrong')) ?></summary>
            <form class="stack" method="post" action="<?= e($action) ?>/problem"><?= csrf_field() ?>
                <label class="field"><span><?= e(t('What went wrong?')) ?></span><textarea name="problem" minlength="10" maxlength="2000" required><?= e($values['problem'] ?? '') ?></textarea>
                    <small><?= e(t('The money for this job stays on hold until we decide. Nothing else is affected.')) ?></small></label>
                <button class="button plain"><?= e(t('Report the problem')) ?></button></form>
        </details>
    <?php endif ?>
</div>
