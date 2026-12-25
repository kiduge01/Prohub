<div class="page narrow">
    <form class="card stack" method="post" action="/jobs/new" data-max="<?= e($max) ?>">
        <?= csrf_field() ?>
        <h1><?= e(t('Post a job')) ?></h1>
        <p><?= e(t('Professionals with the right skills send you their price. You choose one, and nobody sees your phone number before that.')) ?></p>
        <?php require ROOT . '/views/partials/error.php' ?>
        <label class="field"><span><?= e(t('What do you need done?')) ?></span>
            <input name="title" value="<?= e($values['title'] ?? '') ?>" minlength="5" maxlength="100" placeholder="<?= e(t('Office network for 12 computers')) ?>" required></label>
        <label class="field"><span><?= e(t('Describe the job')) ?></span>
            <textarea name="details" minlength="20" maxlength="3000" required><?= e($values['details'] ?? '') ?></textarea>
            <small><?= e(t('Sizes, materials, what is there now. The more they know, the better the price.')) ?></small></label>
        <fieldset>
            <legend><?= e(t('Skills it needs, 1 to {max}', ['max' => $max])) ?></legend>
            <?php foreach ($fields as $name => $lists): ?>
                <details class="fold"<?= array_intersect($chosen, array_column(array_merge(...array_values($lists)), 'id')) ? ' open' : '' ?>>
                    <summary><?= e($name) ?></summary>
                    <div class="stack"><?php require ROOT . '/views/partials/skill-chips.php' ?></div>
                </details>
            <?php endforeach ?>
            <?php if ($direct): ?><p class="small"><?= e(t('Booked directly, not by bids: {list}.', ['list' => implode(', ', $direct)])) ?> <a href="/search"><?= e(t('Find a professional')) ?></a></p><?php endif ?>
        </fieldset>
        <div class="pair">
            <label class="field"><span><?= e(t('Region')) ?></span>
                <select name="region_id" required><option value=""><?= e(t('Choose')) ?></option><?php $selected = $values['region_id'] ?? null; require ROOT . '/views/partials/region-options.php' ?></select></label>
            <label class="field"><span><?= e(t('Area (optional)')) ?></span>
                <input name="area" value="<?= e($values['area'] ?? '') ?>" maxlength="80" placeholder="Mikocheni"></label>
            <label class="field"><span><?= e(t('Your budget in {currency} (optional)', ['currency' => $user['currency']])) ?></span>
                <input name="budget" inputmode="numeric" value="<?= e($values['budget'] ?? '') ?>" placeholder="800,000"></label>
            <label class="field"><span><?= e(t('Wanted by (optional)')) ?></span>
                <input type="date" name="preferred_date" min="<?= e($today) ?>" value="<?= e($values['preferred_date'] ?? '') ?>"></label>
        </div>
        <label class="field"><span><?= e(t('How long can professionals bid?')) ?></span>
            <select name="open_days"><?php foreach (Hub\Work\JobService::OPEN_DAYS as $days): ?><option value="<?= $days ?>"<?= (int) ($values['open_days'] ?? 7) === $days ? ' selected' : '' ?>><?= e(t('{n} days', ['n' => $days])) ?></option><?php endforeach ?></select></label>
        <button class="button"><?= icon('send') ?><?= e(t('Post the job')) ?></button>
    </form>
</div>
