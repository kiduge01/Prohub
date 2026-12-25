<div class="wrap page">
    <?php require __DIR__ . '/tabs.php' ?>
    <form class="narrow stack" method="post" action="/pro/portfolio" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <h1><?= e(t('Past work')) ?></h1>
        <p><?= e(t('Clients choose people whose work they can see. Add photos of jobs you finished.')) ?></p>
        <?php require ROOT . '/views/partials/error.php' ?>
        <label class="field"><span><?= e(t('Title')) ?></span><input name="title" value="<?= e($values['title'] ?? '') ?>" maxlength="100" required></label>
        <label class="field"><span><?= e(t('What you did (optional)')) ?></span><textarea name="description" maxlength="2000"><?= e($values['description'] ?? '') ?></textarea></label>
        <label class="field"><span><?= e(t('Photos')) ?></span><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required>
            <small><?= e(t('Up to {max} photos.', ['max' => Hub\Profiles\ProfileService::MAX_IMAGES_PER_ITEM])) ?></small></label>
        <button class="button"><?= icon('photo') ?><?= e(t('Add work')) ?></button>
    </form>
    <?php if ($items): ?>
        <ul class="works section">
            <?php foreach ($items as $item): ?>
                <li class="work"><?php require ROOT . '/views/partials/work.php' ?>
                    <form method="post" action="/pro/portfolio/<?= e($item['id']) ?>/remove" data-confirm="<?= e(t('Remove {title} and its photos?', ['title' => $item['title']])) ?>"><?= csrf_field() ?><button class="link danger"><?= icon('remove') ?><?= e(t('Remove')) ?></button></form></li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</div>
