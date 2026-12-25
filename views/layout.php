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
<header class="top">
    <div class="wrap">
        <a class="brand" href="/">Professional Hub</a>
        <nav aria-label="<?= e(t('Main')) ?>">
            <a href="/search"><?= icon('search') ?><?= e(t('Find a professional')) ?></a>
            <?php if ($user): ?>
                <?php if ($user['role'] === 'pro'): ?><a href="/pro"><?= icon('user') ?><?= e(t('Your page')) ?></a><?php endif ?>
                <?php if ($user['role'] === 'admin'): ?><a href="/admin"><?= icon('verified') ?><?= e(t('Admin')) ?></a><?php endif ?>
                <a href="/bookings"><?= icon('calendar') ?><?= e(t('Your bookings')) ?></a>
                <form method="post" action="/logout"><?= csrf_field() ?><button class="link"><?= icon('logout') ?><?= e(t('Sign out')) ?></button></form>
            <?php else: ?>
                <a href="/login"><?= icon('user') ?><?= e(t('Sign in')) ?></a>
            <?php endif ?>
        </nav>
    </div>
</header>
<main id="main">
    <?php if ($flash): ?>
        <div class="wrap"><p class="notice flash <?= $flash['kind'] === 'error' ? 'error' : '' ?>" role="status"><?= e($flash['message']) ?></p></div>
    <?php endif ?>
    <?= $content ?>
</main>
<footer class="foot">
    <div class="wrap">
        <span>Professional Hub, Tanzania</span>
        <span><?= e(t('Icons by')) ?> <a href="https://streamlinehq.com">Streamline</a></span>
        <a href="/login?as=pro"><?= e(t('Offer your services')) ?></a>
    </div>
</footer>
</body>
</html>
