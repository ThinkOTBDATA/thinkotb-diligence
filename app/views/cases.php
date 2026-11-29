<?php $title = 'Cases'; ?>
<header class="page-head reveal">
  <div><p class="eyebrow">Register</p><h1>Cases</h1></div>
  <?php if (can('edit')): ?><a class="btn btn-primary" href="<?= url('new') ?>">New screening</a><?php endif; ?>
</header>
<form class="filters card reveal" method="get">
  <input type="hidden" name="p" value="cases">
  <input type="search" name="q" data-live-filter placeholder="Type to filter instantly…" value="<?= e($f['q']) ?>">
  <select name="type"><option value="">All types</option>
    <?php foreach (['company' => 'Companies', 'individual' => 'Individuals', 'website' => 'Websites'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['type'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
  </select>
  <select name="band"><option value="">All risk levels</option>
    <?php foreach (['low' => 'Low risk', 'moderate' => 'Moderate', 'elevated' => 'Elevated', 'high' => 'High risk', 'pending' => 'Pending'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['band'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
  </select>
  <select name="status"><option value="">All statuses</option>
    <?php foreach (['queued', 'review', 'approved', 'rejected', 'escalated', 'error'] as $s): ?><option value="<?= $s ?>" <?= $f['status'] === $s ? 'selected' : '' ?>><?= e(status_label($s)) ?></option><?php endforeach; ?>
  </select>
  <button class="btn">Filter</button>
</form>
<section class="card reveal" style="animation-delay:.1s">
  <?php if (!$cases): ?><p class="empty">No cases match these filters.</p><?php else: $list = $cases; require APP_DIR . '/views/partials/case_table.php'; endif; ?>
</section>
