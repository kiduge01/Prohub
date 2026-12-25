<?php
$style = $values['booking_style'] ?? 'quote';
$pricing = $values['pricing'] ?? 'from';
?>
<div class="wrap page">
    <?php require __DIR__ . '/tabs.php' ?>
    <form class="narrow stack" method="post" action="/pro/services/<?= e($id) ?>" data-service-form>
        <?= csrf_field() ?>
        <h1><?= e($title) ?></h1>
        <?php require ROOT . '/views/partials/error.php' ?>
        <label class="field"><span><?= e(t('Service name')) ?></span>
            <input name="title" value="<?= e($values['title'] ?? '') ?>" maxlength="100" placeholder="<?= e(t('Logo design')) ?>" required></label>
        <label class="field"><span><?= e(t('Profession')) ?></span>
            <select name="category_id" required><?php $selected = $values['category_id'] ?? null; require ROOT . '/views/partials/profession-options.php' ?></select></label>
        <label class="field"><span><?= e(t('What is included (optional)')) ?></span>
            <textarea name="description" maxlength="2000"><?= e($values['description'] ?? '') ?></textarea></label>
        <fieldset>
            <legend><?= e(t('How do clients book it?')) ?></legend>
            <label class="choice"><input type="radio" name="booking_style" value="slot"<?= $style === 'slot' ? ' checked' : '' ?>>
                <span><b><?= e(t('They pick a time')) ?></b><?= e(t('For visits and appointments with a set price.')) ?></span></label>
            <label class="choice"><input type="radio" name="booking_style" value="quote"<?= $style === 'quote' ? ' checked' : '' ?>>
                <span><b><?= e(t('They describe the job and you send a price')) ?></b><?= e(t('For work where every job is different.')) ?></span></label>
        </fieldset>
        <div data-for="quote">
            <label class="field"><span><?= e(t('Price to show')) ?></span>
                <select name="pricing">
                    <?php foreach (['from' => t('A starting price'), 'fixed' => t('A fixed price'), 'quote' => t('No price, only on request')] as $key => $label): ?>
                        <option value="<?= $key ?>"<?= $pricing === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach ?>
                </select></label>
        </div>
        <label class="field" data-for="price"><span><?= e(t('Price in {currency}', ['currency' => $user['currency']])) ?></span>
            <input name="price" inputmode="numeric" value="<?= e($values['price'] ?? '') ?>" placeholder="15,000"></label>
        <label class="field" data-for="slot"><span><?= e(t('How many minutes does it take?')) ?></span>
            <input type="number" name="duration_minutes" min="15" max="600" step="5" value="<?= e($values['duration_minutes'] ?? 60) ?>"></label>
        <label class="field"><span><?= e(t('Deposit, percent of the price')) ?></span>
            <input type="number" name="deposit_percent" min="0" max="<?= e($maxDeposit) ?>" value="<?= e($values['deposit_percent'] ?? 0) ?>">
            <small><?= e(Hub\Payments\Payments::gateway()
                ? t('Clients pay this by mobile money when they book, also for cash jobs. We hold it until the job is done.')
                : t('Used once online payment opens. Until then clients pay you in cash and no deposit is taken.')) ?></small></label>
        <button class="button"><?= e(t('Save service')) ?></button>
    </form>
</div>
