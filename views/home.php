<div class="landing">
    <header>
        <a class="brand" href="/">Professional Hub</a>
        <a class="link" href="/login"><?= icon('user') ?><?= e(t('Sign in')) ?></a>
    </header>
    <main id="main">
        <div>
            <h1><?= e(t('Who do you need today?')) ?></h1>
            <p><?= e(t('See their work and prices, then book. Or post the job and let professionals send you their price.')) ?></p>
            <form class="ask" action="/search">
                <label><input name="q" aria-label="<?= e(t('What do you need?')) ?>" placeholder="<?= e(t('Plumber, tailor, dentist')) ?>" maxlength="100"></label>
                <button class="button"><?= icon('search') ?><?= e(t('Search')) ?></button>
            </form>
            <div class="go">
                <a class="button red" href="/jobs/new"><?= e(t('Post a job')) ?></a>
                <a class="button plain" href="/login?as=pro"><?= e(t('Earn as a professional')) ?></a>
            </div>
        </div>
        <nav class="tiles" aria-label="<?= e(t('Professions')) ?>"><?php require ROOT . '/views/partials/field-tiles.php' ?></nav>
    </main>
    <footer class="foot"><span>Professional Hub, Tanzania</span><span><?= e(t('Icons by')) ?> <a href="https://streamlinehq.com">Streamline</a></span></footer>
</div>
