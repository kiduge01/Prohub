<div class="wrap page">
    <h1><?= e(t('Find a professional')) ?></h1>
    <form class="finder" action="/search">
        <label class="field"><span><?= e(t('What do you need?')) ?></span>
            <input name="q" value="<?= e($query) ?>" maxlength="100"></label>
        <label class="field"><span><?= e(t('Where?')) ?></span>
            <select name="region"><option value=""><?= e(t('Anywhere in Tanzania')) ?></option><?php $selected = $region; require ROOT . '/views/partials/region-options.php' ?></select></label>
        <button class="button"><?= icon('search') ?><?= e(t('Search')) ?></button>
        <label class="field"><span><?= e(t('Profession')) ?></span>
            <select name="category">
                <option value=""><?= e(t('All professions')) ?></option>
                <?php foreach ($tree as $group): ?>
                    <optgroup label="<?= e($group['name']) ?>">
                        <?php foreach ([['slug' => $group['slug'], 'name' => t('All: {group}', ['group' => $group['name']])], ...$group['children']] as $child): ?>
                            <option value="<?= e($child['slug']) ?>"<?= $child['slug'] === $category ? ' selected' : '' ?>><?= e($child['name']) ?></option>
                        <?php endforeach ?>
                    </optgroup>
                <?php endforeach ?>
            </select></label>
    </form>

    <section class="section">
        <?php if ($total > 0): ?>
            <h2><?= e($total === 1 ? t('1 professional') : t('{n} professionals', ['n' => $total])) ?></h2>
            <?php require ROOT . '/views/partials/pros.php' ?>
            <nav class="pager" aria-label="<?= e(t('Pages')) ?>">
                <?php $link = fn (int $n) => '/search?' . http_build_query(['q' => $query, 'category' => $category, 'region' => $region ?: '', 'page' => $n]) ?>
                <span><?php if ($page > 1): ?><a href="<?= e($link($page - 1)) ?>"><?= e(t('Previous page')) ?></a><?php endif ?></span>
                <span><?php if ($page < $pages): ?><a href="<?= e($link($page + 1)) ?>"><?= e(t('Next page')) ?></a><?php endif ?></span>
            </nav>
        <?php else: ?>
            <h2><?= e(t('No one matches that yet')) ?></h2>
            <p><?= e(t('Try a simpler word, such as the profession, or search anywhere in Tanzania.')) ?></p>
        <?php endif ?>
    </section>
</div>
