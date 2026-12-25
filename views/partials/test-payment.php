<form class="notice info stack" method="post" action="/test-payments/<?= e($waiting['id']) ?>">
    <?= csrf_field() ?>
    <p><?= e(t('Test mode: no real money moves. Choose what happens on the phone.')) ?></p>
    <div class="row">
        <button class="button slim" name="result" value="approve"><?= e(t('Approve')) ?></button>
        <button class="button slim plain" name="result" value="decline"><?= e(t('Decline')) ?></button>
    </div>
</form>
