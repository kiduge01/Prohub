<?php $days = [1 => t('Monday'), t('Tuesday'), t('Wednesday'), t('Thursday'), t('Friday'), t('Saturday'), t('Sunday')] ?>
<div class="wrap page">
    <?php require __DIR__ . '/tabs.php' ?>
    <form class="narrow stack" method="post" action="/pro/hours">
        <?= csrf_field() ?>
        <h1><?= e(t('Working hours')) ?></h1>
        <p><?= e(t('Clients can only pick times inside these hours.')) ?></p>
        <div class="hours">
            <?php foreach ($days as $n => $day): $open = $hours[$n] ?? null ?>
                <div>
                    <label class="open"><input type="checkbox" name="open[<?= $n ?>]" value="1"<?= $open ? ' checked' : '' ?>><?= e($day) ?></label>
                    <input type="time" name="starts[<?= $n ?>]" value="<?= e(substr($open['starts'] ?? '08:00', 0, 5)) ?>" aria-label="<?= e(t('{day} from', ['day' => $day])) ?>">
                    <input type="time" name="ends[<?= $n ?>]" value="<?= e(substr($open['ends'] ?? '17:00', 0, 5)) ?>" aria-label="<?= e(t('{day} until', ['day' => $day])) ?>">
                </div>
            <?php endforeach ?>
        </div>
        <button class="button"><?= e(t('Save hours')) ?></button>
    </form>
    <section class="section narrow">
        <h2><?= e(t('Days off')) ?></h2>
        <form class="row" method="post" action="/pro/days-off"><?= csrf_field() ?>
            <label class="field"><span><?= e(t('Date')) ?></span><input type="date" name="day" required></label>
            <button class="button plain"><?= e(t('Add day off')) ?></button></form>
        <ul class="rows section">
            <?php foreach ($blocked as $day): ?>
                <li><form class="row between" method="post" action="/pro/days-off/remove"><?= csrf_field() ?><input type="hidden" name="day" value="<?= e($day) ?>">
                    <span><?= e(date('D j M Y', strtotime($day))) ?></span><button class="link danger"><?= icon('remove') ?><?= e(t('Remove')) ?></button></form></li>
            <?php endforeach ?>
        </ul>
    </section>
</div>
