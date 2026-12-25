<ul class="lines">
    <?php foreach ($bookings as $b): ?>
        <li><a class="line" href="/bookings/<?= e($b['reference']) ?>">
            <span><b><?= e($b['service_title']) ?></b>
                <small><?= e($side === 'client' ? t('With {name}', ['name' => $b['other_name']]) : t('For {name}', ['name' => $b['other_name']])) ?><?php if ($b['starts_at']): ?>, <?= e(local_time($b['starts_at'], $user['timezone'])) ?><?php endif ?></small></span>
            <?php if ($b['agreed_price'] !== null): ?><span class="price"><?= e(money($b['agreed_price'], $b['currency'])) ?></span><?php endif ?>
            <span class="status <?= e($b['status']) ?>"><?= e($side === 'client' && $b['status'] === 'quoted' ? t('Price to check') : status_label($b['status'])) ?></span>
        </a></li>
    <?php endforeach ?>
</ul>
