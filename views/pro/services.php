<div class="page">
    <?php require __DIR__ . '/tabs.php' ?>
    <div class="row between"><h1><?= e(t('Services')) ?></h1><a class="button" href="/pro/services/new"><?= icon('add') ?><?= e(t('Add a service')) ?></a></div>
    <section class="card">
        <?php if ($services): ?>
            <ul class="lines">
                <?php foreach ($services as $service): ?>
                    <li>
                        <div><h3><?= e($service['title']) ?></h3>
                            <small><?= e($service['booking_style'] === 'slot' ? t('Clients pick a time, {n} minutes', ['n' => $service['duration_minutes']]) : t('Clients ask for a price')) ?></small></div>
                        <span class="price"><?= e(price_label($service)) ?></span>
                        <div class="row"><a class="link" href="/pro/services/<?= e($service['id']) ?>"><?= icon('edit') ?><?= e(t('Edit')) ?></a>
                            <form method="post" action="/pro/services/<?= e($service['id']) ?>/remove" data-confirm="<?= e(t('Remove {title}?', ['title' => $service['title']])) ?>"><?= csrf_field() ?><button class="link danger"><?= icon('remove') ?><?= e(t('Remove')) ?></button></form></div>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php else: ?>
            <p><?= e(t('Add what you sell and how you charge for it. Clients see this first.')) ?></p>
        <?php endif ?>
    </section>
</div>
