<div class="page narrow"><form class="card stack" method="post" action="/book/<?= e($service['id']) ?>">
    <?= csrf_field() ?>
    <p><a href="/p/<?= e($service['slug']) ?>"><?= e($service['display_name']) ?></a></p>
    <h1><?= e($service['title']) ?></h1>
    <p><?= e(price_label($service)) ?>. <?= e(t('Describe the job and they will send you a price. You decide after you see it.')) ?></p>
    <?php require ROOT . '/views/partials/error.php' ?>
    <label class="field"><span><?= e(t('What do you need done?')) ?></span>
        <textarea name="details" minlength="10" maxlength="2000" required><?= e($values['details'] ?? '') ?></textarea></label>
    <div class="pair">
        <label class="field"><span><?= e(t('Where? (optional)')) ?></span>
            <input name="location" value="<?= e($values['location'] ?? '') ?>" maxlength="190"></label>
        <label class="field"><span><?= e(t('When would you like it? (optional)')) ?></span>
            <input type="date" name="preferred_date" min="<?= e($today) ?>" value="<?= e($values['preferred_date'] ?? '') ?>"></label>
    </div>
    <button class="button"><?= icon('send') ?><?= e(t('Send request')) ?></button>
</form></div>
