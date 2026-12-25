<ul class="pros">
    <?php foreach ($pros as $pro): ?>
        <li class="pro">
            <div class="face cloth-<?= e($pro['cloth']) ?>">
                <?php if ($pro['photo']): ?><img src="/uploads/<?= e(Hub\Core\Images::thumb($pro['photo'])) ?>" alt="" loading="lazy"><?php endif ?>
            </div>
            <div>
                <h3><a href="/p/<?= e($pro['slug']) ?>"><?= e($pro['display_name']) ?></a></h3>
                <p class="small"><?= icon('location') ?> <?= e(t('{profession} in {place}', ['profession' => $pro['category'], 'place' => $pro['region']])) ?><?php if ($pro['trust_level'] === 'verified'): ?>, <span class="verified"><?= icon('verified') ?> <?= e(t('verified')) ?></span><?php endif ?></p>
                <ul class="prices">
                    <?php foreach ($pro['services'] as $service): ?>
                        <li><span><?= e($service['title']) ?></span><span><?= e(price_label($service)) ?></span></li>
                    <?php endforeach ?>
                </ul>
            </div>
        </li>
    <?php endforeach ?>
</ul>
