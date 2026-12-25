<div class="page">
    <h1><?= e(t('Find a professional')) ?></h1>
    <form class="finder" action="/search">
        <label><?= icon('search') ?><input name="q" value="<?= e($query) ?>" maxlength="100" aria-label="<?= e(t('What do you need?')) ?>" placeholder="<?= e(t('Plumber, tailor, dentist')) ?>"></label>
        <label><?= icon('tag') ?><select name="category" aria-label="<?= e(t('Profession')) ?>">
                <option value=""><?= e(t('All professions')) ?></option>
                <?php foreach ($tree as $group): ?>
                    <optgroup label="<?= e($group['name']) ?>">
                        <?php foreach ([['slug' => $group['slug'], 'name' => t('All: {group}', ['group' => $group['name']])], ...$group['children']] as $child): ?>
                            <option value="<?= e($child['slug']) ?>"<?= $child['slug'] === $category ? ' selected' : '' ?>><?= e($child['name']) ?></option>
                        <?php endforeach ?>
                    </optgroup>
                <?php endforeach ?>
            </select></label>
        <label><?= icon('location') ?><select name="region" aria-label="<?= e(t('Where?')) ?>"><option value=""><?= e(t('Anywhere in Tanzania')) ?></option><?php $selected = $region; require ROOT . '/views/partials/region-options.php' ?></select></label>
        <button class="button"><?= e(t('Search')) ?></button>
    </form>

    <?php $group = array_column($tree, null, 'slug')[$category] ?? null ?>
    <?php if ($group): ?>
        <nav class="pills" aria-label="<?= e($group['name']) ?>">
            <?php foreach ($group['children'] as $child): ?><a class="pill" href="/search?category=<?= e($child['slug']) ?>"><?= e($child['name']) ?></a><?php endforeach ?>
        </nav>
    <?php elseif ($query === '' && $category === '' && !$region): ?>
        <nav class="tiles" aria-label="<?= e(t('Professions')) ?>">
            <?php require ROOT . '/views/partials/field-tiles.php' ?>
            <a class="tile t-plain" href="/jobs/new"><?= icon('jobs') ?><span><?= e(t('Not sure? Post the job')) ?></span></a>
        </nav>
    <?php endif ?>

    <?php if ($total > 0): ?>
        <h2><?= e($total === 1 ? t('1 professional') : t('{n} professionals', ['n' => $total])) ?></h2>
        <?php require ROOT . '/views/partials/pros.php' ?>
        <nav class="pager" aria-label="<?= e(t('Pages')) ?>">
            <?php $link = fn (int $n) => '/search?' . http_build_query(['q' => $query, 'category' => $category, 'region' => $region ?: '', 'page' => $n]) ?>
            <span><?php if ($page > 1): ?><a href="<?= e($link($page - 1)) ?>"><?= e(t('Previous page')) ?></a><?php endif ?></span>
            <span><?php if ($page < $pages): ?><a href="<?= e($link($page + 1)) ?>"><?= e(t('Next page')) ?></a><?php endif ?></span>
        </nav>
    <?php else: ?>
        <section class="card stack">
            <h2><?= e(t('No one matches that yet')) ?></h2>
            <p><?= e(t('Try a simpler word, such as the profession. Or post the job, and professionals with the right skills can find you.')) ?></p>
            <p><a class="button" href="/jobs/new"><?= icon('jobs') ?><?= e(t('Post a job')) ?></a></p>
        </section>
    <?php endif ?>
</div>
