<div class="page">
    <div class="row between"><h1><?= e($title) ?></h1>
        <?php if ($side === 'client'): ?><a class="button" href="/jobs/new"><?= icon('add') ?><?= e(t('Post a job')) ?></a><?php endif ?></div>
    <?php if ($side === 'pro' && $direct): ?>
        <section class="card stack"><p><?= e(t('Clients book your profession directly, so posted jobs and bids are not used. They find you in search and on your page.')) ?></p>
            <p><a class="button" href="/pro/services"><?= icon('tag') ?><?= e(t('Your services')) ?></a></p></section>
    <?php elseif ($side === 'pro'): ?>
        <nav class="tabs" aria-label="<?= e(t('Where')) ?>">
            <a href="/pro/jobs"<?= $anyRegion ? '' : ' aria-current="page"' ?>><?= e(t('In your region')) ?></a>
            <a href="/pro/jobs?all=1"<?= $anyRegion ? ' aria-current="page"' : '' ?>><?= e(t('All of Tanzania')) ?></a>
        </nav>
        <?php if (!$skills): ?>
            <section class="card stack"><p><?= e(t('Choose your skills first. You then see every posted job you can do.')) ?></p>
                <p><a class="button" href="/pro/skills"><?= icon('skills') ?><?= e(t('Choose your skills')) ?></a></p></section>
        <?php elseif (!$jobs): ?>
            <section class="card"><p><?= e($anyRegion ? t('No open job needs only your skills right now. Look again later.') : t('No open job in your region matches your skills right now. Look at all of Tanzania.')) ?></p></section>
        <?php endif ?>
    <?php elseif (!$jobs): ?>
        <section class="card stack"><p><?= e(t('Say what you need done. Professionals with the right skills send you their price, and you choose one.')) ?></p></section>
    <?php endif ?>
    <?php foreach ($jobs as $job): ?>
        <article class="card stack">
            <div class="row between"><h2><a href="/jobs/<?= e($job['reference']) ?>"><?= e($job['title']) ?></a></h2>
                <?php if ($side === 'client'): ?><span class="status <?= e($job['status']) ?>"><?= e(Hub\Work\JobService::statusLabel($job)) ?></span>
                <?php elseif ($job['my_status'] === 'sent'): ?><span class="pill dark"><?= e(t('You bid {price}', ['price' => money($job['my_amount'], $job['currency'])])) ?></span><?php endif ?></div>
            <p class="muted small"><?= e($job['area'] ? $job['area'] . ', ' . $job['region'] : $job['region']) ?>. <?= e($job['bids'] === 1 ? t('1 bid') : t('{n} bids', ['n' => $job['bids']])) ?><?php if ($job['status'] === 'open' && $job['closes_at'] > utc_now()): ?>, <?= e(t('open until {date}', ['date' => local_time($job['closes_at'], $user['timezone'], 'D j M, H:i')])) ?><?php endif ?></p>
            <p class="pills"><?php foreach ($job['skills'] as $skill): ?><span class="pill"><?= e($skill) ?></span><?php endforeach ?></p>
        </article>
    <?php endforeach ?>
</div>
