<?php /** @var array $users @var array $me */ $tz = user_tz(); ?>
<h1 class="h4 mb-3"><?= e(t('Users')) ?></h1>
<div class="mb-3" style="max-width:22rem"><input class="form-control form-control-sm" type="search" placeholder="<?= e(t('Filter by name, email or company')) ?>" aria-label="<?= e(t('Filter users')) ?>" data-table-filter="#usersTable"></div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="usersTable">
            <thead class="table-light">
                <tr><th><?= e(t('User')) ?></th><th><?= e(t('Company')) ?></th><th><?= e(t('Role')) ?></th><th><?= e(t('Plan')) ?></th><th><?= e(t('License')) ?></th><th><?= e(t('Last login')) ?></th><th><?= e(t('Status')) ?></th><th class="text-end"><?= e(t('Actions')) ?></th></tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= e($u['name']) ?><div class="small text-body-secondary"><?= e($u['email']) ?></div></td>
                    <td>
                        <?php if ($u['owner_id'] !== null): ?>
                            <?= e($u['owner_company'] ?: t('No company set')) ?>
                            <div class="small text-body-secondary"><?= e(t('Team of :name', ['name' => $u['owner_name']])) ?></div>
                        <?php else: ?>
                            <?= e($u['company'] ?: t('No company set')) ?>
                            <?php if ((int) $u['team_count'] > 0): ?><div class="small text-body-secondary"><?= e(t(':n team member(s)', ['n' => (int) $u['team_count']])) ?></div><?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td><?= e(t(str_replace('_', ' ', $u['role']))) ?><?= $u['owner_id'] !== null ? ' ' . e(t('(team)')) : '' ?></td>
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
                        <?php if (true): ?>
                            <?php if ($u['status'] === 'active'): ?>
                                <form method="post" action="<?= e(url('admin/users/' . (int) $u['id'] . '/suspend')) ?>" class="d-inline" data-confirm="<?= e(t('Suspend :email?', ['email' => $u['email']])) ?>">
                                    <?= csrf_field() ?><button class="btn btn-sm btn-outline-warning"><?= e(t('Suspend')) ?></button>
                                </form>
                            <?php else: ?>
                                <form method="post" action="<?= e(url('admin/users/' . (int) $u['id'] . '/activate')) ?>" class="d-inline">
                                    <?= csrf_field() ?><button class="btn btn-sm btn-outline-success"><?= e(t('Activate')) ?></button>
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
