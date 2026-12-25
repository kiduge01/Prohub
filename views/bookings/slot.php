<div class="page narrow"><form class="card stack" method="post" action="/book/<?= e($service['id']) ?>">
    <?= csrf_field() ?>
    <p><a href="/p/<?= e($service['slug']) ?>"><?= e($service['display_name']) ?></a></p>
    <h1><?= e($service['title']) ?></h1>
    <p><?= e(t('{price}, takes {n} minutes.', ['price' => money($service['price'], $service['currency']), 'n' => $service['duration_minutes']])) ?></p>
    <?php require ROOT . '/views/partials/error.php' ?>
    <?php if ($days): ?>
        <fieldset>
            <legend><?= e(t('Pick a time')) ?></legend>
            <?php $chosen = $values['starts_at'] ?? null; $first = array_key_first($days) ?>
            <?php foreach ($days as $date => $times): ?>
                <details class="fold"<?= $date === $first || in_array($chosen, $times, true) ? ' open' : '' ?>>
                    <summary><?= e(date('l j F', strtotime($date))) ?></summary>
                    <div class="times">
                        <?php foreach ($times as $time): ?>
                            <label><input type="radio" name="starts_at" value="<?= e($time) ?>" required<?= $time === $chosen ? ' checked' : '' ?>><span><?= e(local_time($time, $service['timezone'], 'H:i')) ?></span></label>
                        <?php endforeach ?>
                    </div>
                </details>
            <?php endforeach ?>
        </fieldset>
        <label class="field"><span><?= e(t('Anything they should know? (optional)')) ?></span>
            <textarea name="details" maxlength="2000"><?= e($values['details'] ?? '') ?></textarea></label>
        <?php [$price, $percent, $currency] = [$service['price'], $service['deposit_percent'], $service['currency']]; require ROOT . '/views/partials/pay-choice.php' ?>
        <button class="button"><?= icon('calendar') ?><?= e(t('Confirm booking')) ?></button>
    <?php else: ?>
        <p class="notice info"><?= e(t('There are no free times in the next three weeks. Check again later.')) ?></p>
    <?php endif ?>
</form></div>
