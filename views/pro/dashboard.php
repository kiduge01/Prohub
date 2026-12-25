<?php
$published = $pro['published_at'] !== null;
$steps = [
    [true, t('Profile'), '/pro/profile'],
    [$counts['services'] > 0, t('Services and prices'), '/pro/services'],
    [$counts['skills'] > 0, $direct ? t('Skills, so clients can find you') : t('Skills, so you can bid on posted jobs'), '/pro/skills'],
    [$counts['works'] > 0, t('Photos of past work'), '/pro/portfolio'],
];
if ($counts['slot_services'] > 0) {
    $steps[] = [$counts['open_days'] > 0, t('Working hours, so clients can pick a time'), '/pro/hours'];
}
$short = fn (int $amount) => $amount < 0 ? '−' . number_format(-$amount) : number_format($amount);
?>
<div class="page">
    <div class="row between">
        <h1><?= e($pro['display_name']) ?></h1>
        <a class="link" href="/p/<?= e($pro['slug']) ?>"><?= icon('view') ?><?= e($published ? t('See your public page') : t('Preview your page')) ?></a>
    </div>
    <div class="tiles">
        <a class="tile t-red" href="/pro/wallet"><span><?= e(t('Ready to cash out')) ?></span><b><?= e($short($balances['withdrawable'])) ?></b></a>
        <a class="tile t-blue" href="/pro/wallet"><span><?= e(t('Held until done')) ?></span><b><?= e($short($balances['held'])) ?></b></a>
        <a class="tile t-navy" href="/pro/bookings"><span><?= e(t('Jobs this month')) ?></span><b><?= e($counts['this_month']) ?></b></a>
        <a class="tile t-teal" href="/p/<?= e($pro['slug']) ?>"><span><?= e(t('Average review')) ?></span><b><?= e($counts['stars'] ?? t('None yet')) ?></b></a>
    </div>
    <?php if ($jobs): ?>
        <p class="notice row between"><span><b><?= e($jobs === 1 ? t('1 posted job matches your skills.') : t('{n} posted jobs match your skills.', ['n' => $jobs])) ?></b></span> <a class="button" href="/pro/jobs"><?= e(t('See jobs')) ?></a></p>
    <?php endif ?>

    <?php if ($next): ?>
        <section class="card">
            <h2><?= e($counts['waiting'] ? t('Waiting for your price, and coming up') : t('Coming up')) ?></h2>
            <?php $bookings = $next; $side = 'pro'; require ROOT . '/views/bookings/rows.php' ?>
        </section>
    <?php endif ?>

    <div class="<?= $months ? 'two' : '' ?>">
        <?php if ($months): ?>
            <section class="card">
                <h2><?= e(t('Completed jobs, {currency} thousands', ['currency' => $user['currency']])) ?></h2>
                <p class="key"><span><i class="a"></i><?= e(t('Mobile money')) ?></span><span><i class="b"></i><?= e(t('Cash')) ?></span></p>
                <?php $top = max(1, ...array_column($months, 'online'), ...array_column($months, 'cash')); $x = 0 ?>
                <svg class="chart" viewBox="0 0 480 200" role="img" aria-label="<?= e(implode('. ', array_map(fn ($month, $sums) => date('F', strtotime("$month-01")) . ': ' . money($sums['online'] + $sums['cash'], $user['currency']), array_keys($months), $months))) ?>">
                    <line x1="0" x2="480" y1="172.5" y2="172.5"/>
                    <?php foreach ($months as $month => $sums): ?>
                        <?php foreach (['online' => 12, 'cash' => 41] as $method => $left): $height = round($sums[$method] / $top * 145, 1) ?>
                            <?php if ($height > 0): ?><rect class="<?= $method === 'online' ? 'a' : 'b' ?>" x="<?= $x + $left ?>" y="<?= 172 - $height ?>" width="26" height="<?= $height ?>" rx="3"/>
                                <text x="<?= $x + $left + 13 ?>" y="<?= 166 - $height ?>"><?= e(number_format($sums[$method] / 1000)) ?></text><?php endif ?>
                        <?php endforeach ?>
                        <text x="<?= $x + 40 ?>" y="192"><?= e(date('M', strtotime("$month-01"))) ?></text>
                    <?php $x += 80; endforeach ?>
                </svg>
            </section>
        <?php endif ?>
        <section class="card stack">
            <h2><?= e($published ? t('Your page is live') : t('Get your page ready')) ?></h2>
            <ul class="lines">
                <?php foreach ($steps as [$done, $label, $path]): ?>
                    <li><span class="step"><span class="tick <?= $done ? 'yes' : '' ?>" aria-hidden="true"><?= $done ? icon('check') : '' ?></span><span><?= e($label) ?></span></span>
                        <a href="<?= $path ?>"><?= e($done ? t('Edit') : t('Add')) ?></a></li>
                <?php endforeach ?>
            </ul>
            <?php if ($published): ?>
                <form method="post" action="/pro/unpublish" data-confirm="<?= e(t('Hide your page from clients?')) ?>"><?= csrf_field() ?><button class="link"><?= e(t('Hide my page')) ?></button></form>
            <?php else: ?>
                <form class="stack" method="post" action="/pro/publish"><?= csrf_field() ?>
                    <button class="button"<?= $counts['services'] > 0 ? '' : ' disabled' ?>><?= e(t('Publish my page')) ?></button>
                    <?php if (!$counts['services']): ?><p class="muted"><?= e(t('You need at least one service before you can publish.')) ?></p><?php endif ?>
                </form>
            <?php endif ?>
        </section>
    </div>
</div>
