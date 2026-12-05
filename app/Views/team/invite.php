<?php /** @var ?array $inv @var string $token */ ?>
<?php if (!$inv): ?>
    <h1 class="h4 mb-1">This invitation is no longer valid</h1>
    <p class="text-body-secondary">It may have expired (links last <?= (int) \App\Services\TeamRules::INVITE_DAYS ?> days), been used already, or been cancelled. Ask the account owner to send you a new one.</p>
    <a class="btn btn-outline-secondary" href="<?= e(url('login')) ?>">Go to sign in</a>
<?php else: ?>
    <h1 class="h4 mb-1">Join <?= e($inv['owner_name']) ?>'s account</h1>
    <p class="text-body-secondary">You were invited as <strong><?= e(\App\Services\TeamRules::ROLES[$inv['team_role']][0] ?? 'member') ?></strong> using <strong><?= e($inv['email']) ?></strong>. Choose a password to finish.</p>
    <form method="post" action="<?= e(url('invite/' . $token)) ?>" class="vstack gap-3">
        <?= csrf_field() ?>
        <div><label class="form-label" for="name">Your name</label><input class="form-control" id="name" name="name" value="<?= e(old('name', $inv['name'])) ?>" required maxlength="120" autocomplete="name"></div>
        <div><label class="form-label" for="pw">Password</label><input class="form-control" id="pw" type="password" name="password" required minlength="8" autocomplete="new-password"><div class="form-text">At least 8 characters, with a letter and a number.</div></div>
        <div><label class="form-label" for="pw2">Repeat password</label><input class="form-control" id="pw2" type="password" name="password_confirm" required autocomplete="new-password"></div>
        <button class="btn btn-primary btn-lg" type="submit">Create my login</button>
    </form>
<?php endif; ?>
