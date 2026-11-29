<?php $typeIcon = ['company' => 'M3 21h18M5 21V7l7-4 7 4v14M9 9h1M9 13h1M14 9h1M14 13h1', 'individual' => 'M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0zM4 21a8 8 0 0 1 16 0', 'website' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18']; ?>
<div class="table-wrap">
<table class="table" data-table>
  <thead><tr><th>Subject</th><th>Type</th><th>Trust Score</th><th>Status</th><th>Updated</th></tr></thead>
  <tbody>
  <?php foreach ($list as $c): $sc = $c['trust_score'] !== null ? (int) $c['trust_score'] : null; $bk = risk_band($sc)['key']; ?>
    <tr data-href="<?= url('case', ['id' => $c['id']]) ?>" data-search="<?= e(strtolower($c['name'] . ' ' . $c['ref'] . ' ' . ($c['website'] ?? '') . ' ' . ($c['country'] ?? ''))) ?>">
      <td><a href="<?= url('case', ['id' => $c['id']]) ?>" class="strong"><?= e($c['name']) ?></a><span class="ref block"><?= e($c['ref']) ?><?= $c['country'] ? ' · ' . e($c['country']) : '' ?></span></td>
      <td><span class="type"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="<?= $typeIcon[$c['subject_type']] ?? '' ?>"/></svg><?= e(subject_label($c['subject_type'])) ?></span></td>
      <td><div class="scorebar"><?php $pillScore = $sc; require APP_DIR . '/views/partials/pill.php'; ?><span class="bar-track"><span class="bar-fill band-<?= $bk ?>" data-w="<?= (int) ($sc ?? 0) ?>"></span></span></div></td>
      <td><span class="status status-<?= e($c['status']) ?>"><?= e(status_label($c['status'])) ?></span></td>
      <td class="muted mono small"><?= e(fmt_date($c['updated_at'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
