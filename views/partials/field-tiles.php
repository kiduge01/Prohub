<?php foreach ($tree as $group): ?>
    <a class="tile t-<?= e($group['slug']) ?>" href="/search?category=<?= e($group['slug']) ?>"><?= icon($group['slug']) ?><span><?= e($group['name']) ?></span></a>
<?php endforeach ?>
