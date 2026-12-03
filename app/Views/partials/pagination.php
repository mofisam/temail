<?php
/** @var int $page @var int $pages @var array $query  (query params to keep, without "page") @var string $path */
if ($pages <= 1) { return; }
$link = fn(int $p) => url($path) . '?' . http_build_query($query + ['page' => $p]);
$from = max(1, $page - 2);
$to = min($pages, $page + 2);
?>
<nav aria-label="Pages">
    <ul class="pagination pagination-sm justify-content-center mb-0">
        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($link(max(1, $page - 1))) ?>">&laquo;</a></li>
        <?php if ($from > 1): ?>
            <li class="page-item"><a class="page-link" href="<?= e($link(1)) ?>">1</a></li>
            <?php if ($from > 2): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
        <?php endif; ?>
        <?php for ($p = $from; $p <= $to; $p++): ?>
            <li class="page-item <?= $p === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e($link($p)) ?>"><?= $p ?></a></li>
        <?php endfor; ?>
        <?php if ($to < $pages): ?>
            <?php if ($to < $pages - 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
            <li class="page-item"><a class="page-link" href="<?= e($link($pages)) ?>"><?= $pages ?></a></li>
        <?php endif; ?>
        <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($link(min($pages, $page + 1))) ?>">&raquo;</a></li>
    </ul>
</nav>
