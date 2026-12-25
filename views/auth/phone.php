<div class="page narrow"><form class="card stack" method="post" action="/login">
    <?= csrf_field() ?>
    <h1><?= e(t('Sign in or join')) ?></h1>
    <p><?= e(t('Enter your phone number and we will send you a code by SMS. There is no password.')) ?></p>
    <?php require ROOT . '/views/partials/error.php' ?>
    <label class="field"><span><?= e(t('Phone number')) ?></span>
        <input type="tel" name="phone" value="<?= e($phone) ?>" autocomplete="tel" placeholder="0712 345 678" required autofocus></label>
    <button class="button"><?= e(t('Send code')) ?></button>
</form></div>
