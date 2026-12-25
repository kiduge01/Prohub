<?php /** @var array $regions @var int|string|null $selected */ ?>
<?php foreach ($regions as $item): ?>
    <option value="<?= e($item['id']) ?>"<?= (string) $item['id'] === (string) $selected ? ' selected' : '' ?>><?= e($item['name']) ?></option>
<?php endforeach ?>
