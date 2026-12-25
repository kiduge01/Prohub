<?php
/** How to pay, when online payment is open. @var int $price @var int $percent @var string $currency */
use Hub\Payments\Payments;
?>
<?php if (Payments::canPayOnline($price)):
    $online = Payments::dueFirst($price, $percent, 'online');
    $cash = Payments::dueFirst($price, $percent, 'cash');
    $method = $values['pay_method'] ?? 'online'; ?>
    <fieldset>
        <legend><?= e(t('How will you pay?')) ?></legend>
        <label class="choice"><input type="radio" name="pay_method" value="online"<?= $method !== 'cash' ? ' checked' : '' ?>>
            <span><b><?= icon('verified') ?> <?= e(t('Mobile money, protected')) ?></b>
                <?= e($online === $price
                    ? t('Pay {price} now. We hold it until the job is done, and you can get it back if something goes wrong.', ['price' => money($price, $currency)])
                    : t('Pay {deposit} now and {rest} before the job ends. We hold it until the job is done, and you can get it back if something goes wrong.', ['deposit' => money($online, $currency), 'rest' => money($price - $online, $currency)])) ?></span></label>
        <label class="choice"><input type="radio" name="pay_method" value="cash"<?= $method === 'cash' ? ' checked' : '' ?>>
            <span><b><?= icon('cash') ?> <?= e(t('Cash, not protected')) ?></b>
                <?= e($cash === 0
                    ? t('Pay the professional {price} yourself. We cannot refund cash.', ['price' => money($price, $currency)])
                    : t('Pay a deposit of {deposit} now by mobile money, and the rest in cash. We cannot refund the cash part.', ['deposit' => money($cash, $currency)])) ?></span></label>
    </fieldset>
<?php endif ?>
