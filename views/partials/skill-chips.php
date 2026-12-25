<?php /** @var array $lists skills under the name of their profession @var int[] $chosen */ ?>
<?php foreach ($lists as $profession => $skills): ?>
    <fieldset>
        <legend><?= e($profession) ?></legend>
        <div class="chips"><?php foreach ($skills as $skill): ?><label><input type="checkbox" name="skills[]" value="<?= e($skill['id']) ?>"<?= in_array($skill['id'], $chosen, true) ? ' checked' : '' ?>><span><?= e($skill['name']) ?></span></label><?php endforeach ?></div>
    </fieldset>
<?php endforeach ?>
