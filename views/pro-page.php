<div class="page">
    <?php if ($isOwner): ?>
        <p class="notice info"><?= e($pro['published_at'] ? t('This is how clients see your page.') : t('Only you can see this page until you publish it.')) ?> <a href="/pro/profile"><?= e(t('Edit your page')) ?></a></p>
    <?php endif ?>
    <section class="card who">
        <div class="face t-<?= e($pro['field']) ?>"><?php if ($pro['photo']): ?><img src="/uploads/<?= e(Hub\Core\Images::thumb($pro['photo'])) ?>" alt="<?= e($pro['display_name']) ?>"><?php else: ?><?= icon($pro['field']) ?><?php endif ?></div>
        <div>
            <h1><?= e($pro['display_name']) ?></h1>
            <p><?= e($pro['headline']) ?></p>
            <p class="muted"><?= icon('location') ?> <?= e(t('{profession} in {place}', ['profession' => $pro['category'], 'place' => $pro['area'] ? $pro['area'] . ', ' . $pro['region'] : $pro['region']])) ?></p>
            <p class="pills">
                <?php if ($pro['trust_level'] === 'verified'): ?><span class="pill dark"><?= icon('verified') ?> <?= e(t('Verified by Professional Hub')) ?></span><?php else: ?><span class="pill line"><?= e(t('Not verified yet')) ?></span><?php endif ?>
                <?php if ($jobsDone): ?><span class="pill"><?= e($jobsDone === 1 ? t('1 job done') : t('{n} jobs done', ['n' => $jobsDone])) ?></span><?php endif ?>
            </p>
        </div>
    </section>

    <section class="card">
        <h2><?= e(t('Services and prices')) ?></h2>
        <?php if (!$services): ?><p><?= e(t('No services yet.')) ?></p><?php endif ?>
        <ul class="lines offers">
            <?php foreach ($services as $service): ?>
                <li>
                    <div>
                        <h3><?= e($service['title']) ?></h3>
                        <?php if ($service['description'] !== ''): ?><p class="preline small"><?= e($service['description']) ?></p><?php endif ?>
                        <?php if ($service['duration_minutes']): ?><small><?= e(t('Takes {n} minutes', ['n' => $service['duration_minutes']])) ?></small><?php endif ?>
                    </div>
                    <span class="price"><?= e(price_label($service)) ?></span>
                    <a class="button" href="/book/<?= e($service['id']) ?>"><?= icon($service['booking_style'] === 'slot' ? 'calendar' : 'message') ?><?= e($service['booking_style'] === 'slot' ? t('Book a time') : t('Ask for a price')) ?></a>
                </li>
            <?php endforeach ?>
        </ul>
    </section>

    <?php if ($skills): ?>
        <section class="card">
            <h2><?= e(t('Skills')) ?></h2>
            <p class="pills"><?php foreach ($skills as $skill): ?><span class="pill"><?= e($skill['name']) ?></span><?php endforeach ?></p>
        </section>
    <?php endif ?>

    <?php if ($portfolio): ?>
        <section class="card">
            <h2><?= e(t('Past work')) ?></h2>
            <ul class="works"><?php foreach ($portfolio as $item): ?><li><?php require ROOT . '/views/partials/work.php' ?></li><?php endforeach ?></ul>
        </section>
    <?php endif ?>

    <?php if ($pro['bio'] !== ''): ?>
        <section class="card">
            <h2><?= e(t('About')) ?></h2>
            <p class="preline"><?= e($pro['bio']) ?></p>
        </section>
    <?php endif ?>

    <?php if ($reviews): ?>
        <section class="card">
            <h2><?= e(count($reviews) > 1 ? t('Reviews, {n} out of 5 on average', ['n' => number_format(array_sum(array_column($reviews, 'stars')) / count($reviews), 1)]) : t('Reviews')) ?></h2>
            <ul class="lines">
                <?php foreach ($reviews as $review): ?>
                    <li><div><p><span class="pill line"><?= e(t('{n} out of 5', ['n' => $review['stars']])) ?></span> <?= e($review['comment']) ?></p>
                        <small><?= e($review['name']) ?>, <?= e($review['service_title']) ?></small></div></li>
                <?php endforeach ?>
            </ul>
        </section>
    <?php endif ?>
</div>
