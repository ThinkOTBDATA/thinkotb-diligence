<?php $title = 'Users'; ?>
<header class="page-head reveal"><div><p class="eyebrow">Administration</p><h1>Users</h1></div></header>
<div class="grid-2 wide-left">
<section class="card reveal" style="animation-delay:.1s">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Name</th><th>Role</th><th>Last sign-in</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr class="<?= $u['active'] ? '' : 'inactive' ?>">
        <td><strong><?= e($u['name']) ?></strong><small class="muted block"><?= e($u['email']) ?></small></td>
        <td><?= e(ucfirst($u['role'])) ?><?= $u['active'] ? '' : ' <small class="muted">(disabled)</small>' ?></td>
        <td class="muted"><?= e(fmt_date($u['last_login'], true)) ?></td>
        <td class="actions">
          <?php if ((int) $u['id'] !== (int) current_user()['id']): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><button class="link-btn"><?= $u['active'] ? 'Disable' : 'Enable' ?></button></form>
          <?php endif; ?>
          <form method="post" class="inline pw"><?= csrf_field() ?><input type="hidden" name="action" value="password"><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><input type="password" name="password" placeholder="New password" minlength="10" required><button class="link-btn">Set</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<section class="card">
  <h2>Add user</h2>
  <form method="post" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <label>Name<input name="name" required></label>
    <label>Email<input type="email" name="email" required></label>
    <label>Temporary password<input type="password" name="password" minlength="10" required></label>
    <label>Role<select name="role"><option value="analyst">Analyst: screens and decides</option><option value="viewer">Viewer: read only</option><option value="admin">Admin: everything, plus users and audit</option></select></label>
    <button class="btn btn-primary">Add user</button>
  </form>
</section>
</div>
