<?php $title = 'Audit log'; ?>
<header class="page-head reveal"><div><p class="eyebrow">Administration</p><h1>Audit log</h1><p class="muted">Last 300 events. Every view, screening, upload and decision is recorded.</p></div></header>
<section class="card reveal" style="animation-delay:.1s"><div class="table-wrap"><table class="table">
  <thead><tr><th>When</th><th>User</th><th>Action</th><th>Case</th><th>Detail</th><th>IP</th></tr></thead>
  <tbody><?php foreach ($log as $l): ?>
    <tr><td class="muted nowrap"><?= e(fmt_date($l['created_at'], true)) ?></td><td><?= e($l['user_name'] ?? '—') ?></td><td><code><?= e($l['action']) ?></code></td>
    <td><?php if ($l['case_id']): ?><a href="<?= url('case', ['id' => $l['case_id']]) ?>"><?= e($l['ref']) ?></a><?php endif; ?></td><td class="small"><?= e($l['detail']) ?></td><td class="muted small"><?= e($l['ip']) ?></td></tr>
  <?php endforeach; ?></tbody>
</table></div></section>
