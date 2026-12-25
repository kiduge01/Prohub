<div class="shots">
    <?php foreach ($item['images'] ?? [] as $i => $file): ?>
        <a href="/uploads/<?= e($file) ?>"><img src="/uploads/<?= e(Hub\Core\Images::thumb($file)) ?>" alt="<?= e(t('{title}, photo {n}', ['title' => $item['title'], 'n' => $i + 1])) ?>" loading="lazy"></a>
    <?php endforeach ?>
</div>
<h3><?= e($item['title']) ?></h3>
<?php if ($item['description'] !== ''): ?><p class="preline small"><?= e($item['description']) ?></p><?php endif ?>
