<ul class="pros">
    <?php foreach ($pros as $pro): ?>
        <li class="pro">
            <div class="face t-<?= e($pro['field']) ?>">
                <?php if ($pro['cover']): ?><img src="/uploads/<?= e(Hub\Core\Images::thumb($pro['cover'])) ?>" alt="" loading="lazy"><?php else: ?><?= icon($pro['field']) ?><?php endif ?>
            </div>
            <div class="in">
                <h3><a href="/p/<?= e($pro['slug']) ?>"><?= e($pro['display_name']) ?></a></h3>
                <p class="small muted"><?= e($pro['category']) ?>, <?= e($pro['region']) ?></p>
                <p class="pills"><span class="pill"><?= e($pro['from_price'] !== null ? t('From {price}', ['price' => money($pro['from_price'], $pro['currency'])]) : t('Price on request')) ?></span>
                    <?php if ($pro['trust_level'] === 'verified'): ?><span class="pill dark"><?= e(t('Verified')) ?></span><?php endif ?></p>
            </div>
        </li>
    <?php endforeach ?>
</ul>
