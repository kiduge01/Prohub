<nav class="tabs" aria-label="<?= e(t('Your page')) ?>">
    <?php $here = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?>
    <?php foreach (['/pro/profile' => ['user', t('Profile')], '/pro/skills' => ['skills', t('Skills')], '/pro/services' => ['tag', t('Services')], '/pro/portfolio' => ['photo', t('Past work')], '/pro/hours' => ['clock', t('Working hours')]] as $path => [$icon, $label]): ?>
        <a href="<?= $path ?>"<?= str_starts_with($here, $path) ? ' aria-current="page"' : '' ?>><?= icon($icon) ?><?= e($label) ?></a>
    <?php endforeach ?>
</nav>
