<?php /** @var array $tree @var int|string|null $selected */ ?>
<?php foreach ($tree as $group): ?>
    <optgroup label="<?= e($group['name']) ?>">
        <?php foreach ($group['children'] as $child): ?>
            <option value="<?= e($child['id']) ?>"<?= (string) $child['id'] === (string) $selected ? ' selected' : '' ?>><?= e($child['name']) ?></option>
        <?php endforeach ?>
    </optgroup>
<?php endforeach ?>
