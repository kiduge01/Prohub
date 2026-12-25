<div class="page narrow"><form class="card stack" method="post" action="/join">
    <?= csrf_field() ?>
    <h1><?= e(t('Create your account')) ?></h1>
    <?php require ROOT . '/views/partials/error.php' ?>
    <label class="field"><span><?= e(t('Your full name')) ?></span>
        <input name="name" value="<?= e($name) ?>" autocomplete="name" maxlength="100" required autofocus></label>
    <fieldset>
        <legend><?= e(t('What brings you here?')) ?></legend>
        <label class="choice"><input type="radio" name="role" value="client"<?= $role === 'client' ? ' checked' : '' ?>>
            <span><b><?= e(t('I need a professional')) ?></b><?= e(t('Find, compare and book people.')) ?></span></label>
        <label class="choice"><input type="radio" name="role" value="pro"<?= $role === 'pro' ? ' checked' : '' ?>>
            <span><b><?= e(t('I am a professional')) ?></b><?= e(t('Show your work and get booked. You can still book others.')) ?></span></label>
    </fieldset>
    <button class="button"><?= e(t('Create account')) ?></button>
</form></div>
