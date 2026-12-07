<?php /** @var App\Core\Paginator $applications */
$statuses = ['DRAFT','SUBMITTED','UNDER_REVIEW','FOR_INSPECTION','RETURNED_FOR_COMPLIANCE','FOR_PAYMENT','PAID','APPROVED','RELEASED','DENIED','CANCELLED','EXPIRED'];
?>
<div class="page-head">
  <div>
    <h1>My applications</h1>
    <p>Drafts stay editable until you submit them. Once submitted, each office's action appears on the application's own page.</p>
  </div>
  <div class="spacer"></div>
  <a class="btn" href="<?= e(url('/my/applications/new')) ?>">File an application</a>
</div>

<div class="card">
  <form method="get" action="<?= e(url('/my/applications')) ?>" class="inline" style="margin-bottom:.8rem">
    <div class="field" style="width:16rem">
      <label for="status">Status</label>
      <select id="status" name="status">
        <option value="">All</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>"<?= $status === $s ? ' selected' : '' ?>><?= e(statusLabel($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn ghost" type="submit">Filter</button>
  </form>

  <?php if ($applications->rows === []): ?>
    <div class="empty">No applications yet. <a href="<?= e(url('/my/applications/new')) ?>">File your first one.</a></div>
  <?php else: ?>
    <div class="table-scroll">
    <table>
      <thead><tr><th>Reference</th><th>Permit</th><th>Business</th><th>Type</th><th>Status</th><th>With</th><th class="num">Assessed</th><th>Filed</th></tr></thead>
      <tbody>
      <?php foreach ($applications->rows as $row): ?>
        <tr>
          <td><a class="ref" href="<?= e(url('/my/applications/' . $row['application_id'])) ?>"><?= e($row['reference_no']) ?></a></td>
          <td><?= e($row['permit_code']) ?></td>
          <td><?= e($row['trade_name'] ?? '—') ?></td>
          <td><?= e(ucfirst($row['application_kind'])) ?></td>
          <td><span class="chip <?= e(statusClass($row['status'])) ?>"><?= e(statusLabel($row['status'])) ?></span></td>
          <td style="font-size:.84rem"><?= e($row['office_code'] ?? '—') ?></td>
          <td class="num"><?= (float) $row['assessed_amount'] > 0 ? e(peso($row['assessed_amount'])) : '—' ?></td>
          <td style="font-size:.84rem"><?= e($row['submitted_at'] ? shortDate($row['submitted_at']) : 'not submitted') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php $pager = $applications; $base = url('/my/applications?status=' . urlencode($status)); require __DIR__ . '/../partials/pager.php'; ?>
  <?php endif; ?>
</div>

<?php if ($businesses !== []): ?>
<div class="card">
  <h2>My registered businesses</h2>
  <div class="table-scroll">
  <table>
    <thead><tr><th>Trade name</th><th>Line of business</th><th>Location</th><th class="num">Workers</th></tr></thead>
    <tbody>
    <?php foreach ($businesses as $b): ?>
      <tr>
        <td><?= e($b['trade_name']) ?></td>
        <td style="font-size:.84rem"><?= e($b['psic_description'] ?? $b['psic_code']) ?></td>
        <td style="font-size:.84rem"><?= e(trim(($b['barangay'] ?? '') . ', ' . ($b['city_municipality'] ?? ''), ', ')) ?></td>
        <td class="num"><?= (int) $b['no_of_workers'] ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<?php endif; ?>
