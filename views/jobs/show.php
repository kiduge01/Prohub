<?php
$action = '/jobs/' . $job['reference'];
$isClient = $job['bids'] !== null;
$mine = $job['my_bid'];
$open = $job['status'] === 'open';
$taking = $open && $job['closes_at'] > utc_now();
$sent = $mine && $mine['status'] === 'sent';
?>
<div class="page">
    <?php require ROOT . '/views/partials/error.php' ?>
    <section class="card stack">
        <div class="row between"><h1><?= e($job['title']) ?></h1><span class="status <?= e($job['status']) ?>"><?= e(Hub\Work\JobService::statusLabel($job)) ?></span></div>
        <p class="preline"><?= e($job['details']) ?></p>
        <p class="pills"><?php foreach ($job['skills'] as $skill): ?><span class="pill"><?= e($skill) ?></span><?php endforeach ?></p>
        <dl class="facts">
            <dt><?= e(t('Where')) ?></dt><dd><?= e($job['area'] ? $job['area'] . ', ' . $job['region'] : $job['region']) ?></dd>
            <?php if ($job['budget'] !== null): ?><dt><?= e(t('Budget')) ?></dt><dd><?= e(money($job['budget'], $job['currency'])) ?></dd><?php endif ?>
            <?php if ($job['preferred_date']): ?><dt><?= e(t('Wanted by')) ?></dt><dd><?= e(date('D j M Y', strtotime($job['preferred_date']))) ?></dd><?php endif ?>
            <?php if ($taking): ?><dt><?= e(t('Bids close')) ?></dt><dd><?= e(local_time($job['closes_at'], $user['timezone'], 'D j M, H:i')) ?></dd><?php endif ?>
        </dl>
        <?php if ($booking): ?><p><a class="button" href="/bookings/<?= e($booking) ?>"><?= icon('calendar') ?><?= e(t('Open the booking')) ?></a></p><?php endif ?>
        <?php if ($isClient && $open): ?><form method="post" action="<?= e($action) ?>/cancel" data-confirm="<?= e(t('Take this job down? The bids go with it.')) ?>"><?= csrf_field() ?><button class="link danger"><?= icon('remove') ?><?= e(t('Take this job down')) ?></button></form><?php endif ?>
    </section>

    <?php if ($isClient): ?>
        <h2><?= e(count($job['bids']) === 1 ? t('1 bid') : t('{n} bids', ['n' => count($job['bids'])])) ?></h2>
        <?php if (!$job['bids']): ?><section class="card"><p><?= e($taking ? t('No bids yet. You get an SMS when the first one comes.') : t('Nobody bid on this job.')) ?></p></section>
        <?php elseif ($open): ?><p class="muted"><?= e(t('Verified and best reviewed professionals come first. You both see phone numbers once you accept.')) ?></p><?php endif ?>
        <?php foreach ($job['bids'] as $bid): ?>
            <article class="card stack bid">
                <div class="top">
                    <div><h3><a href="/p/<?= e($bid['slug']) ?>"><?= e($bid['display_name']) ?></a></h3>
                        <small><?= e($bid['jobs_done'] ? ($bid['stars'] !== null ? t('{stars} out of 5, {n} jobs done', ['stars' => $bid['stars'], 'n' => $bid['jobs_done']]) : t('{n} jobs done', ['n' => $bid['jobs_done']])) : t('New here')) ?></small></div>
                    <div><?= e(money($bid['amount'], $bid['currency'])) ?><small><?= e($bid['days'] === 1 ? t('in 1 day') : t('in {n} days', ['n' => $bid['days']])) ?></small></div>
                </div>
                <?php if ($bid['trust_level'] === 'verified' || $bid['status'] === 'accepted'): ?><p class="pills"><?php if ($bid['trust_level'] === 'verified'): ?><span class="pill dark"><?= e(t('Verified')) ?></span><?php endif ?>
                    <?php if ($bid['status'] === 'accepted'): ?><span class="pill"><?= e(t('You chose this one')) ?></span><?php endif ?></p><?php endif ?>
                <p class="preline"><?= e($bid['message']) ?></p>
                <?php if ($open): ?>
                    <details>
                        <summary class="button"><?= e(t('Accept this bid')) ?></summary>
                        <form class="stack" method="post" action="<?= e($action) ?>/accept"><?= csrf_field() ?>
                            <input type="hidden" name="bid_id" value="<?= e($bid['id']) ?>"><input type="hidden" name="version" value="<?= e($bid['version']) ?>">
                            <?php [$price, $percent, $currency] = [$bid['amount'], $bid['deposit_percent'], $bid['currency']]; require ROOT . '/views/partials/pay-choice.php' ?>
                            <button class="button"><?= icon('check') ?><?= e(t('Book {name} for {price}', ['name' => $bid['display_name'], 'price' => money($bid['amount'], $bid['currency'])])) ?></button></form>
                    </details>
                <?php endif ?>
            </article>
        <?php endforeach ?>
    <?php else: ?>
        <?php if ($sent): ?>
            <section class="card stack bid">
                <div class="top"><h2><?= e(t('Your bid')) ?></h2><div><?= e(money($mine['amount'], $mine['currency'])) ?><small><?= e($mine['days'] === 1 ? t('in 1 day') : t('in {n} days', ['n' => $mine['days']])) ?></small></div></div>
                <p class="preline"><?= e($mine['message']) ?></p>
                <?php if ($open): ?><form method="post" action="<?= e($action) ?>/withdraw" data-confirm="<?= e(t('Take your bid back?')) ?>"><?= csrf_field() ?><button class="link danger"><?= icon('remove') ?><?= e(t('Take my bid back')) ?></button></form>
                <?php else: ?><p><?= e(t('The client chose someone else, or took the job down.')) ?></p><?php endif ?>
            </section>
        <?php endif ?>
        <?php if ($taking): $form = $values + ($mine ?? []) ?>
            <form class="card stack" method="post" action="<?= e($action) ?>/bid">
                <?= csrf_field() ?>
                <h2><?= e($sent ? t('Change your bid') : t('Send your bid')) ?></h2>
                <div class="pair">
                    <label class="field"><span><?= e(t('Your price in {currency}', ['currency' => $job['currency']])) ?></span>
                        <input name="amount" inputmode="numeric" value="<?= e($form['amount'] ?? '') ?>" placeholder="850,000" required></label>
                    <label class="field"><span><?= e(t('Days you need')) ?></span>
                        <input type="number" name="days" min="1" max="365" value="<?= e($form['days'] ?? '') ?>" required></label>
                    <label class="field"><span><?= e(t('Deposit, percent of the price')) ?></span>
                        <input type="number" name="deposit_percent" min="0" max="<?= e($maxDeposit) ?>" value="<?= e($form['deposit_percent'] ?? 0) ?>"></label>
                </div>
                <label class="field"><span><?= e(t('How will you do it?')) ?></span>
                    <textarea name="message" minlength="10" maxlength="2000" required><?= e($form['message'] ?? '') ?></textarea>
                    <small><?= e(t('Say what the price covers. Leave out your phone number: the client gets it when they accept.')) ?></small></label>
                <button class="button"><?= icon('send') ?><?= e($sent ? t('Save the change') : t('Send bid')) ?></button>
            </form>
        <?php endif ?>
    <?php endif ?>
</div>
