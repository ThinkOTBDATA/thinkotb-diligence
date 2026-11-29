<div class="table-wrap">
<table class="table">
  <thead><tr><th>Subject</th><th>Type</th><th>Trust Score</th><th>Status</th><th>Updated</th></tr></thead>
  <tbody>
  <?php foreach ($list as $c): ?>
    <tr onclick="location.href='<?= url('case', ['id' => $c['id']]) ?>'">
      <td><a href="<?= url('case', ['id' => $c['id']]) ?>" class="strong"><?= e($c['name']) ?></a><small class="muted block"><?= e($c['ref']) ?><?= $c['country'] ? ' · ' . e($c['country']) : '' ?></small></td>
      <td><span class="type type-<?= e($c['subject_type']) ?>"><?= e(subject_label($c['subject_type'])) ?></span></td>
      <td><?php $pillScore = $c['trust_score'] !== null ? (int) $c['trust_score'] : null; require APP_DIR . '/views/partials/pill.php'; ?></td>
      <td><span class="status status-<?= e($c['status']) ?>"><?= e(status_label($c['status'])) ?></span></td>
      <td class="muted"><?= e(fmt_date($c['updated_at'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
