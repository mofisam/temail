<?php /** @var array $users @var array $me */ $tz = user_tz(); ?>
<h1 class="h4 mb-3">Users</h1>
<div class="mb-3" style="max-width:22rem"><input class="form-control form-control-sm" type="search" placeholder="Filter by name, email or company" aria-label="Filter users" data-table-filter="#usersTable"></div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="usersTable">
            <thead class="table-light">
                <tr><th>User</th><th>Company</th><th>Role</th><th>Plan</th><th>License</th><th>Last login</th><th>Status</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= e($u['name']) ?><div class="small text-body-secondary"><?= e($u['email']) ?></div></td>
                    <td>
                        <?php if ($u['owner_id'] !== null): ?>
                            <?= e($u['owner_company'] ?: 'No company set') ?>
                            <div class="small text-body-secondary">Team of <?= e($u['owner_name']) ?></div>
                        <?php elseif ($u['role'] === 'super_admin'): ?>—
                        <?php else: ?>
                            <?= e($u['company'] ?: 'No company set') ?>
                            <?php if ((int) $u['team_count'] > 0): ?><div class="small text-body-secondary"><?= (int) $u['team_count'] ?> team member<?= (int) $u['team_count'] === 1 ? '' : 's' ?></div><?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td><?= e(str_replace('_', ' ', $u['role'])) ?><?= $u['owner_id'] !== null ? ' (team)' : '' ?></td>
                    <td><?= e($u['plan_name'] ?? '—') ?></td>
                    <td>
                        <?php if ($u['token_status']): ?>
                            <?= status_badge($u['token_status']) ?>
                            <div class="small text-body-secondary font-monospace">••••<?= e($u['token_hint']) ?></div>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td class="small"><?= e(human_date($u['last_login_at'], $tz)) ?></td>
                    <td><?= status_badge($u['status']) ?></td>
                    <td class="text-end">
                        <?php if ($u['role'] !== 'super_admin'): ?>
                            <?php if ($u['status'] === 'active'): ?>
                                <form method="post" action="<?= e(url('admin/users/' . (int) $u['id'] . '/suspend')) ?>" class="d-inline" data-confirm="Suspend <?= e($u['email']) ?>?">
                                    <?= csrf_field() ?><button class="btn btn-sm btn-outline-warning">Suspend</button>
                                </form>
                            <?php else: ?>
                                <form method="post" action="<?= e(url('admin/users/' . (int) $u['id'] . '/activate')) ?>" class="d-inline">
                                    <?= csrf_field() ?><button class="btn btn-sm btn-outline-success">Activate</button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
