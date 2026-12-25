<div class="page">
    <h1><?= e(t('Admin')) ?></h1>
    <section class="card">
        <h2><?= e(t('Problems to settle')) ?></h2>
        <?php if (!$problems): ?><p><?= e(t('None. Jobs with a reported problem show here.')) ?></p><?php endif ?>
        <?php foreach ($problems as $d): ?>
            <form class="stack problem" method="post" action="/admin/problems/<?= e($d['id']) ?>" data-confirm="<?= e(t('Settle this? It cannot be undone.')) ?>">
                <?= csrf_field() ?>
                <h3><?= e($d['service_title']) ?>, <?= e($d['reference']) ?></h3>
                <p><b><?= e($d['opener'] ?? t('The system')) ?>:</b> <span class="preline"><?= e($d['reason']) ?></span></p>
                <p class="small"><?= e(t('Client')) ?>: <?= e($d['client']) ?>, <?= e(Hub\Accounts\Phone::pretty($d['client_phone'])) ?><br>
                    <?= e(t('Professional')) ?>: <?= e($d['pro']) ?>, <?= e(Hub\Accounts\Phone::pretty($d['pro_phone'])) ?><br>
                    <?= e(t('Agreed price {price}. Held now: {held}.', ['price' => money($d['agreed_price'], $d['currency']), 'held' => money($d['held'], $d['currency'])])) ?></p>
                <div class="pair">
                    <label class="field"><span><?= e(t('Refund to the client, {currency}', ['currency' => $d['currency']])) ?></span>
                        <input name="refund" inputmode="numeric" required>
                        <small><?= e(t('0 pays it all to the professional. {held} refunds it all.', ['held' => number_format((int) $d['held'])])) ?></small></label>
                    <label class="field"><span><?= e(t('Why you decided this')) ?></span><input name="note" maxlength="2000" required></label>
                </div>
                <button class="button"><?= e(t('Settle')) ?></button>
            </form>
        <?php endforeach ?>
    </section>
    <?php if ($manual): ?>
        <section class="card">
            <h2><?= e(t('Money to send by hand')) ?></h2>
            <p><?= e(t('The payment provider could not send these. Check with the provider that it was not sent, send it yourself, then mark it.')) ?></p>
            <ul class="lines"><?php foreach ($manual as $p): ?>
                <li><span><?= e($p['name']) ?>, <?= e(Hub\Accounts\Phone::pretty($p['phone'])) ?><small><?= e($p['kind'] === 'refund' ? t('Refund, {ref}', ['ref' => $p['reference']]) : t('Cash-out')) ?></small></span>
                    <b><?= e(money($p['amount'], $p['currency'])) ?></b>
                    <form method="post" action="/admin/payouts/<?= e($p['id']) ?>/paid" data-confirm="<?= e(t('Did you send this money?')) ?>"><?= csrf_field() ?><button class="button plain"><?= e(t('Mark as sent')) ?></button></form></li>
            <?php endforeach ?></ul>
        </section>
    <?php endif ?>
    <section class="card">
        <h2><?= e(t('Platform numbers')) ?></h2>
        <form class="stack" method="post" action="/admin/settings">
            <?= csrf_field() ?>
            <p><?= e(t('Leave a box empty to switch that rule off.')) ?></p>
            <div class="pair">
                <?php foreach ($fields as $name => [$kind, $label]): $value = $settings[$name] ?? null ?>
                    <label class="field"><span><?= e($label) ?></span><input name="<?= e($name) ?>" inputmode="decimal" value="<?= e($value !== null && $kind === 'percent' ? (string) ($value / 100) : $value) ?>"></label>
                <?php endforeach ?>
            </div>
            <button class="button"><?= e(t('Save numbers')) ?></button>
        </form>
    </section>
    <section class="card">
        <h2><?= e(t('Who takes bids')) ?></h2>
        <form class="stack" method="post" action="/admin/bidding">
            <?= csrf_field() ?>
            <p><?= e(t('Clients can post jobs for the marked professions. The others are booked directly.')) ?></p>
            <?php foreach ($tree as $field): ?>
                <fieldset>
                    <legend><?= e($field['name']) ?></legend>
                    <div class="chips"><?php foreach ($field['children'] as $p): ?><label><input type="checkbox" name="professions[]" value="<?= e($p['id']) ?>"<?= $p['takes_bids'] ? ' checked' : '' ?>><span><?= e($p['name']) ?></span></label><?php endforeach ?></div>
                </fieldset>
            <?php endforeach ?>
            <button class="button"><?= e(t('Save who takes bids')) ?></button>
        </form>
    </section>
    <section class="card">
        <h2><?= e(t('Professionals')) ?></h2>
        <ul class="lines"><?php foreach ($pros as $p): $verified = $p['trust_level'] === 'verified' ?>
            <li><span><a href="/p/<?= e($p['slug']) ?>"><?= e($p['display_name']) ?></a><small><?= e($p['category']) ?>, <?= e(Hub\Accounts\Phone::pretty($p['phone'])) ?>, <?= e(t('{n} jobs done', ['n' => $p['jobs']])) ?></small></span>
                <form method="post" action="/admin/pros/<?= e($p['id']) ?>/trust"><?= csrf_field() ?><input type="hidden" name="level" value="<?= $verified ? 'new' : 'verified' ?>">
                    <button class="button plain"><?= e($verified ? t('Remove verified badge') : t('Mark as verified')) ?></button></form></li>
        <?php endforeach ?></ul>
    </section>
</div>
