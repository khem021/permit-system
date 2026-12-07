<?php
/**
 * @var ?App\Core\Paginator $queue
 * @var array $types
 * @var array $filters
 */
$u    = user();
$role = $u['role_code'] ?? '';
$scope = $role === 'APPROVER'
    ? 'Applications awaiting signature, city-wide'
    : ($role === 'ADMIN' ? 'Every application in flight' : ($u['office_name'] ?? 'Your office'));
?>
<div class="page-head">
  <div>
    <h1>Queue</h1>
    <p><?= e($scope) ?>. Oldest first, so the longest-waiting applicant is served first.</p>
  </div>
  <div class="spacer"></div>
  <div class="actions"><a class="btn ghost small" href="<?= e(url('/dashboard')) ?>">Dashboard</a></div>
</div>

<div class="card card-tight">
  <form method="get" action="<?= e(url('/queue')) ?>" class="inline">
    <div class="field" style="min-width:12rem">
      <label for="permit_type_id">Permit type</label>
      <select id="permit_type_id" name="permit_type_id">
        <option value="">All types</option>
        <?php foreach ($types as $t): ?>
          <option value="<?= (int) $t['permit_type_id'] ?>"<?= (int) $filters['permit_type_id'] === (int) $t['permit_type_id'] ? ' selected' : '' ?>>
            <?= e($t['code']) ?> — <?= e($t['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field" style="min-width:12rem">
      <label for="reference">Reference number</label>
      <input id="reference" name="reference" type="text" value="<?= e($filters['reference']) ?>" placeholder="BP-2026-000471">
    </div>
    <button class="btn" type="submit">Filter</button>
    <a class="btn ghost" href="<?= e(url('/queue')) ?>">Clear</a>
  </form>
</div>

<div class="card">
  <?php if ($queue === null): ?>
    <div class="empty">Your account is not assigned to an office, so there is no queue to show.</div>
  <?php elseif ($queue->rows === []): ?>
    <div class="empty">Nothing is waiting on you right now.</div>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <thead>
          <tr><th>Reference</th><th>Permit</th><th>Applicant / business</th>
              <th>Status</th><th>With</th><th class="num">Days waiting</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($queue->rows as $row):
          $days = $row['submitted_at'] ? (int) floor((time() - strtotime($row['submitted_at'])) / 86400) : 0;
          $late = $days > (int) $row['prescribed_days'];
        ?>
          <tr>
            <td class="ref"><a href="<?= e(url('/queue/' . (int) $row['application_id'])) ?>"><?= e($row['reference_no']) ?></a></td>
            <td><span class="chip busy"><?= e($row['permit_code']) ?></span></td>
            <td><?= e($row['trade_name'] ?? '—') ?></td>
            <td><span class="chip <?= e(statusClass($row['status'])) ?>"><?= e(statusLabel($row['status'])) ?></span></td>
            <td><?= e($row['office_code'] ?? '—') ?></td>
            <td class="num"><?= $days ?><?php if ($late): ?> <span class="chip warn">over</span><?php endif; ?></td>
            <td class="num"><a class="btn ghost small" href="<?= e(url('/queue/' . (int) $row['application_id'])) ?>">Open</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php $pager = $queue; $base = url('/queue'); require __DIR__ . '/../partials/pager.php'; ?>
  <?php endif; ?>
</div>
