<?php
$title = 'New screening';
$o = fn($k, $d = '') => e($old[$k] ?? $d);
?>
<header class="page-head">
  <div><p class="eyebrow">Screening</p><h1>New screening</h1></div>
</header>

<?php if ($errors): ?>
  <div class="flash flash-error"><?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<div class="type-picker" role="tablist">
  <?php foreach (['company' => ['Company', 'Registry, ownership, sanctions, financial and reputation checks'],
                  'individual' => ['Individual', 'Identity, sanctions and PEP, adverse media'],
                  'website' => ['Website', 'Domain age, SSL, security headers, email spoofing, scam reports']] as $k => [$l, $d]): ?>
    <a href="<?= url('new', ['type' => $k]) ?>" class="type-card <?= $type === $k ? 'active' : '' ?>">
      <strong><?= $l ?></strong><span><?= $d ?></span>
    </a>
  <?php endforeach; ?>
</div>

<form method="post" action="<?= url('new') ?>" class="card form-grid">
  <?= csrf_field() ?>
  <input type="hidden" name="subject_type" value="<?= e($type) ?>">

  <?php if ($type === 'website'): ?>
    <label class="span-2">Website address<input name="name" required placeholder="example.com" value="<?= $o('name') ?>"></label>
    <label>Operator name (if known)<input name="role_or_industry" placeholder="Company that runs the site" value="<?= $o('role_or_industry') ?>"></label>
    <label>Country<input name="country" placeholder="e.g. Malta" value="<?= $o('country') ?>"></label>
  <?php elseif ($type === 'company'): ?>
    <label class="span-2">Registered company name<input name="name" required value="<?= $o('name') ?>"></label>
    <label>Country of registration<input name="country" placeholder="e.g. Malta" value="<?= $o('country') ?>"></label>
    <label>Registration number<input name="reg_number" placeholder="e.g. C 12345" value="<?= $o('reg_number') ?>"></label>
    <label>Website<input name="website" placeholder="example.com" value="<?= $o('website') ?>"></label>
    <label>Industry<input name="role_or_industry" value="<?= $o('role_or_industry') ?>"></label>
  <?php else: ?>
    <label class="span-2">Full name<input name="name" required value="<?= $o('name') ?>"></label>
    <label>Date of birth<input name="date_of_birth" type="date" value="<?= $o('date_of_birth') ?>"></label>
    <label>Nationality<input name="nationality" value="<?= $o('nationality') ?>"></label>
    <label>Country of residence<input name="country" value="<?= $o('country') ?>"></label>
    <label>Role or occupation<input name="role_or_industry" placeholder="e.g. Director of Acme Ltd" value="<?= $o('role_or_industry') ?>"></label>
    <label>Email<input name="email" type="email" value="<?= $o('email') ?>"></label>
    <label>Personal or company website<input name="website" value="<?= $o('website') ?>"></label>
    <label class="span-2">Lawful basis for screening (GDPR)
      <select name="lawful_basis" required>
        <option value="">Choose…</option>
        <?php foreach (['Legal obligation (AML/KYC)', 'Legitimate interest (assessed)', 'Consent of the individual', 'Contract (pre-contract checks)'] as $lb): ?>
          <option <?= ($old['lawful_basis'] ?? '') === $lb ? 'selected' : '' ?>><?= e($lb) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="muted">Recorded on the case and in the audit log. Data is kept until the retention date shown on the case.</small>
    </label>
  <?php endif; ?>

  <label class="span-2">Context for the analyst and AI
    <textarea name="context" rows="3" placeholder="Why are we checking this subject? e.g. Prospective supplier for a public tender, contract value €250k"><?= $o('context') ?></textarea>
  </label>
  <label>Due diligence level
    <select name="tier">
      <option value="standard">Standard</option>
      <option value="enhanced" <?= ($old['tier'] ?? '') === 'enhanced' ? 'selected' : '' ?>>Enhanced</option>
      <option value="critical" <?= ($old['tier'] ?? '') === 'critical' ? 'selected' : '' ?>>Critical third party</option>
    </select>
  </label>
  <label>Ongoing monitoring
    <select name="review_every_days">
      <option value="0">Off</option>
      <option value="30">Re-screen monthly</option>
      <option value="90">Re-screen quarterly</option>
      <option value="365">Re-screen yearly</option>
    </select>
  </label>
  <div class="span-2 form-actions">
    <button class="btn btn-primary">Run screening</button>
    <span class="muted">Screening takes one to three minutes.</span>
  </div>
</form>
