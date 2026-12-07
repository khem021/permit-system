<?php /** @var array $counts @var ?App\Core\Paginator $queue */
$u = user();
$pending = array_sum(array_diff_key($counts, array_flip(['DRAFT','RELEASED','DENIED','CANCELLED','EXPIRED'])));
?>
<div class="page-head">
  <div>
    <h1><?= e($u['office_name'] ?? 'Dashboard') ?></h1>
    <p>Applications routed to your office, oldest first. Nothing reaches this list until the previous office endorses it.</p>
  </div>
</div>

<div class="grid four" style="margin-bottom:1.1rem">
  <div class="stat"><span class="n"><?= number_format($pending) ?></span><span class="l">With your office</span></div>
  <div class="stat"><span class="n"><?= number_format($counts['FOR_INSPECTION'] ?? 0) ?></span><span class="l">For inspection</span></div>
  <div class="stat"><span class="n"><?= number_format($counts['RETURNED_FOR_COMPLIANCE'] ?? 0) ?></span><span class="l">Returned, awaiting applicant</span></div>
  <div class="stat"><span class="n"><?= number_format($overall['RELEASED'] ?? 0) ?></span><span class="l">Released, city-wide</span></div>
</div>

<div class="grid two">
  <div class="card">
    <h2>Your queue</h2>
    <?php if ($queue === null): ?>
      <div class="empty">Your account is not assigned to an office.</div>
    <?php elseif ($queue->rows === []): ?>
      <div class="empty">Nothing is waiting on your office right now.</div>
    <?php else: ?>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Reference</th><th>Permit</th><th>Applicant / business</th><th>Status</th><th class="num">Days waiting</th></tr></thead>
        <tbody>
        <?php foreach ($queue->rows as $row):
          $days = $row['submitted_at'] ? (int) floor((time() - strtotime($row['submitted_at'])) / 86400) : 0;
          $late = $days > (int) $row['prescribed_days'];
        ?>
          <tr>
            <td class="ref"><?= e($row['reference_no']) ?></td>
            <td><?= e($row['permit_code']) ?></td>
            <td><?= e($row['trade_name'] ?? '—') ?></td>
            <td><span class="chip <?= e(statusClass($row['status'])) ?>"><?= e(statusLabel($row['status'])) ?></span></td>
            <td class="num"><?= $days ?><?php if ($late): ?> <span class="chip warn">over</span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php $pager = $queue; $base = url('/dashboard'); require __DIR__ . '/partials/pager.php'; ?>
      <div class="actions" style="margin-top:.9rem"><a class="btn" href="<?= e(url('/queue')) ?>">Open the full queue</a></div>
    <?php endif; ?>
  </div>

  <div>
    <div class="card">
      <h2>Where applications are sitting</h2>
      <table>
        <thead><tr><th>Office</th><th class="num">Pending</th></tr></thead>
        <tbody>
        <?php foreach ($workload as $row): ?>
          <tr><td><?= e($row['code']) ?> <span class="meta" style="color:var(--ink-faint)"><?= e($row['name']) ?></span></td><td class="num"><?= number_format((int) $row['pending']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card">
      <h2>Recent months</h2>
      <p class="lede" style="font-size:.82rem;margin-top:-.3rem">Read from <code>report_monthly_summary</code>, rebuilt nightly, so this never scans the audit trail.</p>
      <table>
        <thead><tr><th>Period</th><th class="num">Filings</th><th class="num">Collected</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $row): ?>
          <tr><td><?= e($row['period_ym']) ?></td><td class="num"><?= number_format((int) $row['filings']) ?></td><td class="num"><?= e(peso($row['collected'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
