<?php
[$heading, $help] = match ($status) {
    403 => [t('This page is not for your account'), t('Sign in with the account that owns it.')],
    404 => [t('We cannot find that page'), t('The link may be old, or the professional may have hidden their page.')],
    413 => [t('Those photos are too big together'), t('Go back and add fewer photos at a time.')],
    419 => [t('This form was open for too long'), t('Go back, reload the page and send it again.')],
    default => [t('That did not work'), t('Go back and try again.')],
};
?>
<div class="page narrow"><div class="card stack">
    <h1><?= e($heading) ?></h1>
    <p><?= e($help) ?></p>
    <p><a class="button" href="/search"><?= e(t('Find a professional')) ?></a></p>
</div></div>
