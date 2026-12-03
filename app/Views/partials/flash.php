<?php foreach (\App\Core\Session::messages() as $m): ?>
    <div class="alert alert-<?= e($m['type']) ?> alert-dismissible fade show" role="alert">
        <?= e($m['text']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endforeach; ?>
