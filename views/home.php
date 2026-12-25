<section class="kanga cloth-all">
    <div class="field-cloth">
        <div class="inner">
            <h1><?= e(t('Find someone good for the job')) ?></h1>
            <p><?= e(t('See their work and prices, then book a time or ask for a price.')) ?></p>
            <form class="finder" action="/search">
                <label class="field"><span><?= e(t('What do you need?')) ?></span>
                    <input name="q" placeholder="<?= e(t('Plumber, daktari, logo')) ?>" maxlength="100"></label>
                <label class="field"><span><?= e(t('Where?')) ?></span>
                    <select name="region"><option value=""><?= e(t('Anywhere in Tanzania')) ?></option><?php $selected = null; require ROOT . '/views/partials/region-options.php' ?></select></label>
                <button class="button"><?= icon('search') ?><?= e(t('Search')) ?></button>
            </form>
        </div>
    </div>
</section>

<div class="wrap page">
    <section>
        <h2><?= e(t('Browse by profession')) ?></h2>
        <ul class="trades">
            <?php foreach ($tree as $group): ?>
                <li class="trade">
                    <div class="badge cloth-<?= e($group['slug']) ?>"><?= icon($group['slug']) ?></div>
                    <div>
                        <h3><a href="/search?category=<?= e($group['slug']) ?>"><?= e($group['name']) ?></a></h3>
                        <ul>
                            <?php foreach ($group['children'] as $child): ?>
                                <li><a href="/search?category=<?= e($child['slug']) ?>"><?= e($child['name']) ?></a></li>
                            <?php endforeach ?>
                        </ul>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
    </section>
    <?php if ($pros): ?>
        <section class="section">
            <h2><?= e(t('New on Professional Hub')) ?></h2>
            <?php require ROOT . '/views/partials/pros.php' ?>
        </section>
    <?php endif ?>
</div>

<?php if (!$user): ?>
    <section class="invite">
        <div class="wrap">
            <div>
                <h2><?= e(t('Are you a professional?')) ?></h2>
                <p><?= e(t('Get your own page with your services, prices and past work, and let clients book you.')) ?></p>
            </div>
            <a class="button" href="/login?as=pro"><?= e(t('Create your page')) ?></a>
        </div>
    </section>
<?php endif ?>
