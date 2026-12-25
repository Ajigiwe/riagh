<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
admin_require_super();

$permCatalog = admin_permission_list();
$validPerms  = array_keys($permCatalog);
$allAdmins   = db_admins_all();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('admins.php');
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $username    = trim((string) ($_POST['username'] ?? ''));
        $displayName = trim((string) ($_POST['display_name'] ?? ''));
        $password    = (string) ($_POST['password'] ?? '');
        $perms       = array_values(array_intersect(array_map('strval', (array) ($_POST['permissions'] ?? [])), $validPerms));

        if ($username === '' || strlen($username) < 3) {
            admin_flash('error', 'Username must be at least 3 characters.');
            admin_redirect('admins.php?new=1');
        }
        if (db_admin_find($username) !== null) {
            admin_flash('error', "An admin with username '{$username}' already exists.");
            admin_redirect('admins.php?new=1');
        }
        if (strlen($password) < 8) {
            admin_flash('error', 'Password must be at least 8 characters.');
            admin_redirect('admins.php?new=1');
        }
        if (db_admin_save($username, $password, 'admin', $perms, $displayName)) {
            admin_flash('success', "Created admin account '{$username}' with " . count($perms) . ' permission(s).');
        } else {
            admin_flash('error', 'Could not create admin account.');
        }
        admin_redirect('admins.php');
    }

    if ($action === 'update') {
        $username    = trim((string) ($_POST['username'] ?? ''));
        $displayName = trim((string) ($_POST['display_name'] ?? ''));
        $newPass     = (string) ($_POST['password'] ?? '');
        $perms       = array_values(array_intersect(array_map('strval', (array) ($_POST['permissions'] ?? [])), $validPerms));

        $target = db_admin_find($username);
        if (!$target) {
            admin_flash('error', 'Admin account not found.');
            admin_redirect('admins.php');
        }
        if ($target['role'] === 'super_admin') {
            admin_flash('error', 'Super Admin permissions cannot be restricted.');
            admin_redirect('admins.php');
        }
        if ($newPass !== '' && strlen($newPass) < 8) {
            admin_flash('error', 'New password must be at least 8 characters (or leave blank to keep current).');
            admin_redirect('admins.php?edit=' . urlencode($username));
        }

        if (db_admin_update_meta($username, $displayName, $perms, $newPass !== '' ? $newPass : null)) {
            admin_flash('success', "Updated permissions for '{$username}'.");
        } else {
            admin_flash('error', 'Could not update admin account.');
        }
        admin_redirect('admins.php');
    }

    if ($action === 'delete') {
        $username = trim((string) ($_POST['username'] ?? ''));
        if ($username === $_SESSION['admin_user']) {
            admin_flash('error', 'You cannot delete your own account.');
            admin_redirect('admins.php');
        }
        $target = db_admin_find($username);
        if (!$target || $target['role'] === 'super_admin') {
            admin_flash('error', 'Super Admin accounts cannot be deleted.');
            admin_redirect('admins.php');
        }
        if (db_admin_delete($username)) {
            admin_flash('success', "Deleted admin '{$username}'.");
        } else {
            admin_flash('error', 'Could not delete admin.');
        }
        admin_redirect('admins.php');
    }
}

/* Add / Edit form */
$editUser = isset($_GET['edit']) ? trim((string) $_GET['edit']) : '';
$isNew    = isset($_GET['new']);
if ($isNew || $editUser !== '') {
    $target = $editUser !== '' ? db_admin_find($editUser) : null;
    if ($editUser !== '' && (!$target || $target['role'] === 'super_admin')) {
        admin_flash('error', $target ? 'Super Admin has full access to everything.' : 'Admin not found.');
        admin_redirect('admins.php');
    }
    $selPerms = $target ? (array) $target['permissions'] : ['orders', 'products'];

    admin_header($target ? 'Edit ' . $target['username'] : 'Add Admin', 'admins');
    ?>
    <div class="adm-head">
      <div>
        <p style="margin-bottom:6px"><a href="<?= e(admin_url('admins.php')) ?>" class="muted" style="font-size:.86rem">← All admins</a></p>
        <h1><?= $target ? 'Edit admin: ' . e($target['username']) : 'Create new admin' ?></h1>
      </div>
    </div>

    <div class="card">
      <div class="card__body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="<?= $target ? 'update' : 'create' ?>">
          <?php if ($target): ?>
            <input type="hidden" name="username" value="<?= e($target['username']) ?>">
          <?php endif; ?>

          <div class="form-grid">
            <div class="field">
              <label for="adUser">Username / Email *</label>
              <input id="adUser" type="text" name="username" value="<?= e($target['username'] ?? '') ?>" <?= $target ? 'disabled' : 'required' ?> placeholder="e.g. staff@riahgh.com">
            </div>
            <div class="field">
              <label for="adName">Display name</label>
              <input id="adName" type="text" name="display_name" value="<?= e($target['display_name'] ?? '') ?>" placeholder="e.g. Ama (Orders)">
            </div>
            <div class="field field--full">
              <label for="adPass"><?= $target ? 'Reset password (optional)' : 'Password *' ?></label>
              <input id="adPass" type="password" name="password" minlength="8" <?= $target ? '' : 'required' ?> placeholder="<?= $target ? 'Leave blank to keep current password' : 'Minimum 8 characters' ?>" autocomplete="new-password">
            </div>
            <div class="field field--full">
              <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:8px">
                <label style="margin:0">Section access permissions</label>
                <div style="display:flex;gap:8px">
                  <button class="btn btn--outline btn--sm" type="button" onclick="document.querySelectorAll('.perm-cb').forEach(c => c.checked = true);">Select all</button>
                  <button class="btn btn--outline btn--sm" type="button" onclick="document.querySelectorAll('.perm-cb').forEach(c => c.checked = false);">Clear</button>
                </div>
              </div>
              <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:10px">
                <?php foreach ($permCatalog as $key => $meta): ?>
                  <label class="check-item" style="align-items:flex-start;padding:12px 14px;border:1px solid var(--line);border-radius:12px;background:var(--ivory)">
                    <input class="perm-cb" type="checkbox" name="permissions[]" value="<?= e($key) ?>"<?= in_array($key, $selPerms, true) ? ' checked' : '' ?> style="margin-top:3px">
                    <span>
                      <strong style="display:block;color:var(--olive-ink)"><?= e($meta['label']) ?></strong>
                      <small class="muted" style="font-size:.76rem;line-height:1.35;display:block"><?= e($meta['desc']) ?></small>
                    </span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>

          <div class="form-actions">
            <a class="btn btn--outline" href="<?= e(admin_url('admins.php')) ?>">Cancel</a>
            <button class="btn btn--primary" type="submit"><?= $target ? 'Save permissions' : 'Create admin' ?></button>
          </div>
        </form>
      </div>
    </div>
    <?php
    admin_footer();
    exit;
}

/* Admins list */
admin_header('Manage Admins', 'admins');
?>
<div class="adm-head">
  <div>
    <h1>Admins &amp; Permissions</h1>
    <p class="adm-head__sub">You are signed in as <strong>Super Admin</strong>. Create staff admins and choose exactly which sections they can access.</p>
  </div>
  <div class="adm-head__actions">
    <a class="btn btn--primary" href="<?= e(admin_url('admins.php?new=1')) ?>"><?= icon('plus', 'icon-sm') ?> Add admin</a>
  </div>
</div>

<div class="card">
  <div class="table-wrap">
    <table class="adm-table adm-table--cards">
      <thead>
        <tr>
          <th>Admin</th>
          <th>Role</th>
          <th>Access permissions</th>
          <th>Updated</th>
          <th class="cell-actions">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($allAdmins as $a):
            $isSuper = $a['role'] === 'super_admin'; ?>
          <tr>
            <td class="cell-primary">
              <strong><?= e($a['display_name'] ?: $a['username']) ?></strong>
              <?php if ($a['display_name'] !== ''): ?>
                <div class="muted" style="font-size:.78rem"><?= e($a['username']) ?></div>
              <?php endif; ?>
            </td>
            <td data-label="Role">
              <span class="pill pill--<?= $isSuper ? 'olive' : 'muted' ?>"><?= $isSuper ? 'Super Admin' : 'Admin' ?></span>
            </td>
            <td data-label="Access">
              <?php if ($isSuper): ?>
                <span class="pill pill--green">All sections</span>
              <?php elseif (empty($a['permissions'])): ?>
                <span class="pill pill--red">No access</span>
              <?php else: ?>
                <div style="display:flex;flex-wrap:wrap;gap:4px;justify-content:flex-end">
                  <?php foreach ($a['permissions'] as $pk): ?>
                    <span class="pill pill--olive" style="font-size:.7rem"><?= e($permCatalog[$pk]['label'] ?? $pk) ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </td>
            <td data-label="Updated" class="muted"><?= e(admin_date($a['updated_at'] ?: null)) ?></td>
            <td class="cell-actions">
              <?php if (!$isSuper): ?>
                <div style="display:inline-flex;gap:6px">
                  <a class="btn btn--outline btn--sm" href="<?= e(admin_url('admins.php?edit=' . urlencode($a['username']))) ?>">Edit</a>
                  <form method="post" style="display:inline" onsubmit="return confirm('Delete admin <?= e($a['username']) ?>?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="username" value="<?= e($a['username']) ?>">
                    <button class="btn btn--danger btn--sm" type="submit" aria-label="Delete"><?= icon('trash', 'icon-xs') ?></button>
                  </form>
                </div>
              <?php else: ?>
                <span class="muted" style="font-size:.78rem">Owner</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php admin_footer(); ?>
