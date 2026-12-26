<?php /** @var array $rows @var array $counts @var string $status */ ?>
<h1 class="h4 mb-3"><?= e(t('Messages')) ?></h1>
<ul class="nav nav-pills mb-3">
    <?php foreach (['' => 'All', 'new' => 'New', 'answered' => 'Answered', 'closed' => 'Closed'] as $k => $label): ?>
        <li class="nav-item"><a class="nav-link <?= $status === $k ? 'active' : '' ?>" href="<?= e(url('admin/messages' . ($k !== '' ? '?status=' . $k : ''))) ?>"><?= e(t($label)) ?><?php if ($k !== ''): ?> <span class="badge text-bg-secondary"><?= (int) ($counts[$k] ?? 0) ?></span><?php endif; ?></a></li>
    <?php endforeach; ?>
</ul>
<div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th><?= e(t('From')) ?></th><th><?= e(t('About')) ?></th><th><?= e(t('Message')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Received')) ?></th></tr></thead><tbody>
    <?php if (!$rows): ?><tr><td colspan="5" class="text-body-secondary p-3"><?= e(t('No messages here.')) ?></td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><a class="fw-semibold" href="<?= e(url('admin/messages/' . (int) $r['id'])) ?>"><?= e($r['name']) ?></a><div class="small text-body-secondary"><?= e($r['email']) ?></div></td>
            <td class="small"><?= e(\App\Services\ContactRules::TOPICS[$r['topic']] ?? 'Other') ?></td>
            <td class="small"><?= e(mb_strimwidth((string) $r['message'], 0, 90, '…')) ?></td>
            <td><span class="badge text-bg-<?= $r['status'] === 'new' ? 'warning' : ($r['status'] === 'answered' ? 'success' : 'secondary') ?>"><?= e(t(ucfirst($r['status']))) ?></span></td>
            <td class="small text-nowrap"><?= e(human_date($r['created_at'], user_tz())) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
