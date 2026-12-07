<?php /** @var App\Core\Paginator $users */ ?>
<div class="page-head">
  <div>
    <h1>Staff accounts</h1>
    <p>Accounts for the permitting offices. Applicants are not listed here — they register themselves and are linked to an applicant record.</p>
  </div>
</div>

<div class="grid two">
  <div class="card">
    <form method="get" action="<?= e(url('/admin/users')) ?>" class="inline" style="margin-bottom:.8rem">
      <div class="field" style="flex:1;min-width:12rem">
        <label for="q">Search name or email</label>
        <input id="q" name="q" value="<?= e($search) ?>">
      </div>
      <div class="field" style="width:11rem">
        <label for="role">Role</label>
        <select id="role" name="role">
          <option value="">All roles</option>
          <?php foreach ($roles as $r): if ($r['code'] === 'APPLICANT') continue; ?>
            <option value="<?= e($r['code']) ?>"<?= $role === $r['code'] ? ' selected' : '' ?>><?= e($r['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn ghost" type="submit">Filter</button>
    </form>

    <div class="table-scroll">
    <table>
      <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Office</th><th>Last sign-in</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($users->rows as $row): ?>
        <tr>
          <td><?= e($row['full_name']) ?></td>
          <td style="font-size:.84rem"><?= e($row['email']) ?></td>
          <td><?= e($row['role_name']) ?></td>
          <td><?= e($row['office_code'] ?? '—') ?></td>
          <td style="font-size:.82rem;color:var(--ink-soft)"><?= e($row['last_login_at'] ? shortDate($row['last_login_at']) : 'never') ?></td>
          <td style="text-align:right">
            <form method="post" action="<?= e(url('/admin/users/' . $row['user_id'] . '/toggle')) ?>">
              <?= csrf() ?>
              <button class="btn <?= (int) $row['is_active'] === 1 ? 'danger' : 'ghost' ?> small" type="submit">
                <?= (int) $row['is_active'] === 1 ? 'Deactivate' : 'Reactivate' ?>
              </button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php $pager = $users; $base = url('/admin/users?q=' . urlencode($search) . '&role=' . urlencode($role)); require __DIR__ . '/../partials/pager.php'; ?>
  </div>

  <div class="card">
    <h2>Create a staff account</h2>
    <form method="post" action="<?= e(url('/admin/users')) ?>">
      <?= csrf() ?>
      <div class="field<?= errorFor('full_name') ? ' bad' : '' ?>">
        <label for="full_name">Full name</label>
        <input id="full_name" name="full_name" value="<?= e(old('full_name')) ?>">
        <?php if ($m = errorFor('full_name')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
      </div>
      <div class="field<?= errorFor('email') ? ' bad' : '' ?>">
        <label for="uemail">Email</label>
        <input id="uemail" name="email" type="email" value="<?= e(old('email')) ?>">
        <?php if ($m = errorFor('email')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
      </div>
      <div class="field">
        <label for="mobile_no">Mobile number</label>
        <input id="mobile_no" name="mobile_no" value="<?= e(old('mobile_no')) ?>" placeholder="09xxxxxxxxx">
      </div>
      <div class="inline">
        <div class="field<?= errorFor('role_id') ? ' bad' : '' ?>" style="flex:1">
          <label for="role_id">Role</label>
          <select id="role_id" name="role_id">
            <option value="">Choose…</option>
            <?php foreach ($roles as $r): if ($r['code'] === 'APPLICANT') continue; ?>
              <option value="<?= (int) $r['role_id'] ?>"<?= old('role_id') === (string) $r['role_id'] ? ' selected' : '' ?>><?= e($r['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($m = errorFor('role_id')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
        </div>
        <div class="field<?= errorFor('office_id') ? ' bad' : '' ?>" style="flex:1">
          <label for="office_id">Office</label>
          <select id="office_id" name="office_id">
            <option value="">Choose…</option>
            <?php foreach ($offices as $o): ?>
              <option value="<?= (int) $o['office_id'] ?>"<?= old('office_id') === (string) $o['office_id'] ? ' selected' : '' ?>><?= e($o['code']) ?> — <?= e($o['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($m = errorFor('office_id')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
        </div>
      </div>
      <div class="field<?= errorFor('password') ? ' bad' : '' ?>">
        <label for="upassword">Temporary password</label>
        <input id="upassword" name="password" type="password" autocomplete="new-password">
        <div class="hint">At least 10 characters. The holder should change it on first sign-in.</div>
        <?php if ($m = errorFor('password')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
      </div>
      <button class="btn" type="submit">Create account</button>
    </form>
  </div>
</div>
