<?php
$labels = [
    'held' => t('Paid by the client, held'), 'released' => t('Released to you'), 'commission' => t('Commission'),
    'cash_commission' => t('Commission on cash'), 'refund' => t('Refunded to the client'), 'reversal' => t('Payment taken back by the network'),
    'payout' => t('Cash-out'), 'payout_fee' => t('Cash-out fee'), 'payout_returned' => t('Cash-out returned'), 'top_up' => t('Top-up'),
];
$payoutLabels = ['pending' => t('On its way'), 'sending' => t('On its way'), 'sent' => t('On its way'), 'paid' => t('Sent'), 'failed' => t('Failed, returned'), 'manual' => t('We are checking it')];
$currency = $user['currency'];
$local = fn (string $phone) => preg_replace('/^255/', '0', $phone);
$debt = max(0, -$balances['available']);
?>
<div class="wrap page"<?= $waiting && !$testMode ? ' data-refresh="5"' : '' ?>>
    <?php require ROOT . '/views/pro/tabs.php' ?>
    <h1><?= e(t('Wallet')) ?></h1>
    <?php require ROOT . '/views/partials/error.php' ?>
    <?php if ($blocked): ?><p class="notice error"><?= e(t('You cannot get new bookings until you pay the commission you owe. Top up at least {price}.', ['price' => money($debt - $limit, $currency)])) ?></p><?php endif ?>

    <div class="purse">
        <div class="main">
            <span><?= e($debt ? t('You owe') : t('Your balance')) ?></span>
            <b><?= e(money(abs($balances['available']), $currency)) ?></b>
            <?php if ($debt): ?><span class="small"><?= e(t('Commission from cash jobs. New earnings pay it off.')) ?></span><?php endif ?>
        </div>
        <div><span><?= e(t('Ready to cash out')) ?></span><b><?= e(money($balances['withdrawable'], $currency)) ?></b></div>
        <div><span><?= e(t('Held until jobs are done')) ?></span><b><?= e(money($balances['held'], $currency)) ?></b></div>
    </div>
    <?php if (!$verified && $balances['available'] > $balances['withdrawable']): ?><p class="small muted"><?= e(t('New professionals can cash out 24 hours after each job. Verified professionals can do it at once.')) ?></p><?php endif ?>

    <?php if (!$gateway): ?>
        <p class="notice info section"><?= e(t('Online payment is not open yet. Clients pay you in cash.')) ?></p>
    <?php else: ?>
        <div class="pair section">
            <form class="stack" method="post" action="/pro/wallet/cash-out">
                <?= csrf_field() ?>
                <h2><?= e(t('Cash out')) ?></h2>
                <?php if ($balances['withdrawable'] >= $gateway->minSend() + $fee): ?>
                    <label class="field"><span><?= e(t('Amount in {currency}', ['currency' => $currency])) ?></span>
                        <input name="amount" inputmode="numeric" value="<?= e($values['amount'] ?? number_format($balances['withdrawable'] - $fee)) ?>" required>
                        <small><?= e($fee ? t('From {min}. The fee is {fee}.', ['min' => money($gateway->minSend(), $currency), 'fee' => money($fee, $currency)]) : t('From {min}.', ['min' => money($gateway->minSend(), $currency)])) ?></small></label>
                    <label class="field"><span><?= e(t('Send to this mobile money number')) ?></span>
                        <input type="tel" name="phone" value="<?= e($values['phone'] ?? $local($user['phone'])) ?>" required></label>
                    <button class="button"><?= icon('send') ?><?= e(t('Cash out')) ?></button>
                <?php else: ?>
                    <p><?= e(t('You can cash out once {price} or more is ready.', ['price' => money($gateway->minSend() + $fee, $currency)])) ?></p>
                <?php endif ?>
            </form>
            <?php if ($waiting): ?>
                <div class="stack">
                    <h2><?= e(t('Check your phone')) ?></h2>
                    <p><?= e(t('Approve the top-up of {price} on {phone}.', ['price' => money($waiting['amount'], $waiting['currency']), 'phone' => Hub\Accounts\Phone::pretty($waiting['phone'])])) ?></p>
                    <?php if ($testMode) { require ROOT . '/views/partials/test-payment.php'; } ?>
                </div>
            <?php else: ?>
                <form class="stack" method="post" action="/pro/wallet/top-up">
                    <?= csrf_field() ?>
                    <h2><?= e(t('Top up')) ?></h2>
                    <label class="field"><span><?= e(t('Amount in {currency}', ['currency' => $currency])) ?></span>
                        <input name="amount" inputmode="numeric" value="<?= e($debt ?: '') ?>" placeholder="10,000" required>
                        <small><?= e(t('Use this to pay commission you owe from cash jobs.')) ?></small></label>
                    <label class="field"><span><?= e(t('Pay from this mobile money number')) ?></span>
                        <input type="tel" name="phone" value="<?= e($local($user['phone'])) ?>" required></label>
                    <button class="button plain"><?= icon('add') ?><?= e(t('Top up')) ?></button>
                </form>
            <?php endif ?>
        </div>
    <?php endif ?>

    <?php if ($payouts): ?>
        <section class="section">
            <h2><?= e(t('Cash-outs')) ?></h2>
            <ul class="money"><?php foreach ($payouts as $p): ?>
                <li><span><?= e(Hub\Accounts\Phone::pretty($p['phone'])) ?><small><?= e(local_time($p['created_at'], $user['timezone'])) ?>, <?= e($payoutLabels[$p['status']]) ?></small></span><b><?= e(money($p['amount'], $p['currency'])) ?></b></li>
            <?php endforeach ?></ul>
        </section>
    <?php endif ?>
    <section class="section">
        <h2><?= e(t('Every movement')) ?></h2>
        <?php if (!$entries): ?><p><?= e(t('Nothing yet. Money from your first job will show here.')) ?></p><?php endif ?>
        <ul class="money"><?php foreach ($entries as $entry): ?>
            <li class="<?= $entry['pot'] ?>"><span><?= e($labels[$entry['type']]) ?>
                <small><?= e(local_time($entry['created_at'], $user['timezone'])) ?><?php if ($entry['reference']): ?>, <a href="/bookings/<?= e($entry['reference']) ?>"><?= e($entry['service_title']) ?></a><?php endif ?></small></span>
                <b><?= $entry['amount'] < 0 ? '−' : '+' ?> <?= e(money(abs($entry['amount']), $entry['currency'])) ?></b></li>
        <?php endforeach ?></ul>
    </section>
</div>
