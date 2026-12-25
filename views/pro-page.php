<div class="banner cloth-<?= e($pro['cloth']) ?>"></div>
<div class="jina">
    <div class="wrap">
        <?php if ($pro['photo']): ?>
            <div class="portrait"><img src="/uploads/<?= e(Hub\Core\Images::thumb($pro['photo'])) ?>" alt="<?= e($pro['display_name']) ?>"></div>
        <?php endif ?>
        <div class="who">
            <h1><?= e($pro['display_name']) ?></h1>
            <p><?= e($pro['headline']) ?></p>
            <p class="muted">
                <?= icon('location') ?> <?= e(t('{profession} in {place}', ['profession' => $pro['category'], 'place' => $pro['area'] ? $pro['area'] . ', ' . $pro['region'] : $pro['region']])) ?>.
                <?php if ($pro['trust_level'] === 'verified'): ?><span class="verified"><?= icon('verified') ?> <?= e(t('Verified by Professional Hub.')) ?></span><?php else: ?><?= e(t('Not verified yet.')) ?><?php endif ?>
            </p>
        </div>
    </div>
</div>
<div class="wrap page">
    <?php if ($isOwner): ?>
        <p class="notice info"><?= e($pro['published_at'] ? t('This is how clients see your page.') : t('Only you can see this page until you publish it.')) ?> <a href="/pro"><?= e(t('Edit your page')) ?></a></p>
    <?php endif ?>

    <section class="<?= $isOwner ? 'section' : '' ?>">
        <h2><?= e(t('Services and prices')) ?></h2>
        <ul class="pricelist">
            <?php foreach ($services as $service): ?>
                <li>
                    <div>
                        <h3><?= e($service['title']) ?></h3>
                        <?php if ($service['description'] !== ''): ?><p class="preline"><?= e($service['description']) ?></p><?php endif ?>
                        <?php if ($service['duration_minutes']): ?><p class="muted small"><?= icon('clock') ?> <?= e(t('Takes {n} minutes', ['n' => $service['duration_minutes']])) ?></p><?php endif ?>
                    </div>
                    <span class="price"><?= e(price_label($service)) ?></span>
                    <a class="button slim" href="/book/<?= e($service['id']) ?>"><?= icon($service['booking_style'] === 'slot' ? 'calendar' : 'message') ?><?= e($service['booking_style'] === 'slot' ? t('Book a time') : t('Ask for a price')) ?></a>
                </li>
            <?php endforeach ?>
        </ul>
        <?php if (!$services): ?><p><?= e(t('No services yet.')) ?></p><?php endif ?>
    </section>

    <?php if ($portfolio): ?>
        <section class="section">
            <h2><?= e(t('Past work')) ?></h2>
            <ul class="works"><?php foreach ($portfolio as $item): ?><li class="work"><?php require ROOT . '/views/partials/work.php' ?></li><?php endforeach ?></ul>
        </section>
    <?php endif ?>

    <?php if ($pro['bio'] !== ''): ?>
        <section class="section">
            <h2><?= e(t('About')) ?></h2>
            <p class="preline"><?= e($pro['bio']) ?></p>
        </section>
    <?php endif ?>

    <?php if ($reviews): ?>
        <section class="section">
            <h2><?= e(t('Reviews')) ?></h2>
            <?php if (count($reviews) > 1): ?><p><?= e(t('{n} out of 5 on average', ['n' => number_format(array_sum(array_column($reviews, 'stars')) / count($reviews), 1)])) ?></p><?php endif ?>
            <ul class="rows">
                <?php foreach ($reviews as $review): ?>
                    <li>
                        <p><b><?= e(t('{n} out of 5', ['n' => $review['stars']])) ?></b> <?= e($review['comment']) ?></p>
                        <p class="muted small"><?= e($review['name']) ?>, <?= e($review['service_title']) ?></p>
                    </li>
                <?php endforeach ?>
            </ul>
        </section>
    <?php endif ?>
</div>
