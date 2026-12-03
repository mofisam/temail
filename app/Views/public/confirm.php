<?php /** @var string $token */ ?>
<div class="card shadow-sm"><div class="card-body p-4 text-center">
    <h2 class="h5">Confirm your subscription</h2>
    <p class="text-body-secondary">Click the button to start receiving emails.</p>
    <form method="post" action="<?= e(url('f/confirm/' . $token)) ?>"><button class="btn btn-primary">Yes, subscribe me</button></form>
</div></div>
