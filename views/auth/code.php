<div class="page narrow"><div class="card stack">
    <form class="stack" method="post" action="/login/code">
        <?= csrf_field() ?>
        <h1><?= e(t('Enter your code')) ?></h1>
        <p><?= e(t('We sent a 6-digit code to {phone}.', ['phone' => Hub\Accounts\Phone::pretty($phone)])) ?> <a href="/login"><?= e(t('Use another number')) ?></a></p>
        <?php if ($localCode): ?><p class="notice info"><?= e(t('Test mode: no SMS is sent. Your code is {code}.', ['code' => $localCode])) ?></p><?php endif ?>
        <?php require ROOT . '/views/partials/error.php' ?>
        <label class="field"><span><?= e(t('Code')) ?></span>
            <input class="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus></label>
        <button class="button"><?= e(t('Continue')) ?></button>
    </form>
    <form method="post" action="/login">
        <?= csrf_field() ?><input type="hidden" name="phone" value="<?= e($phone) ?>">
        <button class="link"><?= e(t('Send a new code')) ?></button>
    </form>
</div></div>
