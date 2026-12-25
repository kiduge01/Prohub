<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$landing ??= false;
// [address, icon, words, other addresses that belong to it, only in the menu on wide screens]
$menu = match ($user['role'] ?? null) {
    null => [
        ['/search', 'search', t('Find'), ['/p/', '/book/'], false],
        ['/jobs/new', 'jobs', t('Post a job'), [], false],
        ['/login', 'user', t('Sign in'), ['/join'], false],
    ],
    'pro' => [
        ['/pro', 'home', t('Overview'), [], false],
        ['/pro/jobs', 'jobs', t('Jobs'), [], false],
        ['/pro/bookings', 'calendar', t('Bookings'), [], false],
        ['/pro/wallet', 'wallet', t('Wallet'), [], false],
        ['/pro/profile', 'user', t('Your page'), ['/pro/skills', '/pro/services', '/pro/portfolio', '/pro/hours'], false],
        ['/search', 'search', t('Find a professional'), ['/p/', '/book/'], true],
        ['/jobs', 'message', t('Jobs you posted'), [], true],
        ['/bookings', 'clock', t('People you booked'), [], true],
    ],
    default => array_filter([
        $user['role'] === 'admin' ? ['/admin', 'verified', t('Admin'), [], false] : null,
        ['/search', 'search', t('Find'), ['/p/', '/book/'], false],
        ['/jobs', 'jobs', t('Your jobs'), [], false],
        ['/bookings', 'calendar', t('Bookings'), [], false],
    ]),
};
$current = null;
foreach ($menu as [$address, , , $also]) {
    foreach ([$address, ...$also] as $start) {
        if (($path === $start || str_starts_with($path, rtrim($start, '/') . '/')) && strlen($start) > strlen($current[1] ?? '')) {
            $current = [$address, $start];
        }
    }
}
// A page can say where it belongs, such as a booking a pro got rather than made.
$here = $menuAddress ?? $current[0] ?? null;
?>
<!DOCTYPE html>
<html lang="<?= e(Hub\Core\Lang::current()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= isset($title) ? e($title) . ' | ' : '' ?>Professional Hub</title>
    <link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/app.css?v=<?= filemtime(ROOT . '/public/assets/app.css') ?>">
    <script src="/assets/app.js?v=<?= filemtime(ROOT . '/public/assets/app.js') ?>" defer></script>
</head>
<body>
<a class="skip" href="#main"><?= e(t('Skip to content')) ?></a>
<?php if ($landing): ?>
    <?= $content ?>
<?php else: ?>
<div class="app">
    <header class="side"><div>
        <a class="brand" href="/">Professional Hub</a>
        <nav class="menu" aria-label="<?= e(t('Main')) ?>">
            <?php foreach ($menu as [$address, $icon, $words, , $second]): ?>
                <a href="<?= e($address) ?>"<?= $second ? ' class="second"' : '' ?><?= $address === $here ? ' aria-current="page"' : '' ?>><?= icon($icon) ?><?= e($words) ?></a>
            <?php endforeach ?>
        </nav>
        <?php if ($user): ?><form method="post" action="/logout"><?= csrf_field() ?><button class="out"><?= icon('logout') ?><?= e(t('Sign out')) ?></button></form><?php endif ?>
    </div></header>
    <div class="body">
        <main id="main">
            <?php if ($flash): ?><p class="notice flash <?= $flash['kind'] === 'error' ? 'error' : '' ?>" role="status"><?= e($flash['message']) ?></p><?php endif ?>
            <?= $content ?>
        </main>
        <footer class="foot">
            <?php if (($user['role'] ?? null) === 'pro'): ?>
                <a class="second" href="/search"><?= e(t('Find a professional')) ?></a><a class="second" href="/jobs"><?= e(t('Jobs you posted')) ?></a><a class="second" href="/bookings"><?= e(t('People you booked')) ?></a>
            <?php elseif (!$user): ?><a href="/login?as=pro"><?= e(t('Earn as a professional')) ?></a><?php endif ?>
            <span><?= e(t('Icons by')) ?> <a href="https://streamlinehq.com">Streamline</a></span>
        </footer>
    </div>
</div>
<?php endif ?>
</body>
</html>
