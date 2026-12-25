<div class="wrap page">
    <?php if ($user['pro_id'] !== null) { require __DIR__ . '/tabs.php'; } ?>
    <form class="narrow stack" method="post" action="/pro/profile" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <h1><?= e($user['pro_id'] === null ? t('Start your page') : t('Profile')) ?></h1>
        <?php require ROOT . '/views/partials/error.php' ?>
        <label class="field"><span><?= e(t('Name clients see')) ?></span>
            <input name="display_name" value="<?= e($values['display_name'] ?? '') ?>" maxlength="80" required>
            <small><?= e(t('Your own name or your business name.')) ?></small></label>
        <div class="pair">
            <label class="field"><span><?= e(t('Profession')) ?></span>
                <select name="category_id" required><option value=""><?= e(t('Choose')) ?></option><?php $selected = $values['category_id'] ?? null; require ROOT . '/views/partials/profession-options.php' ?></select></label>
            <label class="field"><span><?= e(t('Region')) ?></span>
                <select name="region_id" required><option value=""><?= e(t('Choose')) ?></option><?php $selected = $values['region_id'] ?? null; require ROOT . '/views/partials/region-options.php' ?></select></label>
        </div>
        <label class="field"><span><?= e(t('Area (optional)')) ?></span>
            <input name="area" value="<?= e($values['area'] ?? '') ?>" maxlength="80" placeholder="Kinondoni"></label>
        <label class="field"><span><?= e(t('What you do, in one line')) ?></span>
            <input name="headline" value="<?= e($values['headline'] ?? '') ?>" maxlength="120" placeholder="<?= e(t('House wiring and solar installation')) ?>" required></label>
        <label class="field"><span><?= e(t('About you (optional)')) ?></span>
            <textarea name="bio" maxlength="3000"><?= e($values['bio'] ?? '') ?></textarea>
            <small><?= e(t('Your experience, training and how you work.')) ?></small></label>
        <label class="field"><span><?= e(empty($values['photo']) ? t('Your photo or logo (optional)') : t('Change your photo or logo')) ?></span>
            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
        <button class="button"><?= e($user['pro_id'] === null ? t('Save and add a service') : t('Save profile')) ?></button>
    </form>
</div>
