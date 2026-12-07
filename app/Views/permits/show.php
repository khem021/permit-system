<?php
/**
 * One permit type in full: requirements, review path, fees.
 *
 * @var array $type
 * @var array $requirements  permit_type_documents rows
 * @var array $routes        permit_type_routes + office
 * @var array $fees          fee_schedule + collecting office code
 */
$months   = (int) $type['validity_months'];
$validity = $months >= 12 && $months % 12 === 0
    ? intdiv($months, 12) . ' year' . (intdiv($months, 12) > 1 ? 's' : '')
    : $months . ' months';

$groups = ['both' => [], 'new' => [], 'renewal' => []];
foreach ($requirements as $r) {
    $groups[$r['applies_to']][] = $r;
}
$basisLabel = [
    'fixed'                  => 'Fixed amount',
    'per_worker'             => 'Per worker',
    'per_sqm'                => 'Per square metre',
    'gross_receipts_bracket' => 'Graduated on gross receipts',
    'percent_of_subtotal'    => 'Percentage of the fees charged',
];
?>
<div class="public-main">
  <nav class="crumbs">
    <a href="<?= e(url('/')) ?>">Home</a><span class="sep">/</span>
    <a href="<?= e(url('/permits')) ?>">Permits</a><span class="sep">/</span><?= e($type['code']) ?>
  </nav>

  <div class="doc-head">
    <span class="chip busy"><?= e($type['code']) ?></span>
    <h1><?= e($type['name']) ?></h1>
    <?php if ($type['legal_basis']): ?>
      <p class="basis">Issued under <?= e($type['legal_basis']) ?>.</p>
    <?php endif; ?>
    <div class="facts">
      <div>Validity<b><?= e($validity) ?></b></div>
      <div>Charter period<b><?= (int) $type['prescribed_days'] ?> working days</b></div>
      <div>Renewable<b><?= (int) $type['renewable'] === 1 ? 'Yes' : 'No' ?></b></div>
      <div>Inspection<b><?= (int) $type['requires_inspection'] === 1 ? 'Required' : 'Not required' ?></b></div>
      <div>Requirements<b><?= count($requirements) ?> documents</b></div>
    </div>
  </div>

  <div class="grid two">
    <div>
      <div class="card">
        <h2>What you need to submit</h2>
        <p class="lede" style="font-size:.86rem">Mandatory items must all be uploaded before an
           application can be submitted. Optional items help the reviewing office but will not block you.</p>

        <?php foreach (['both' => 'Required for every application',
                        'new' => 'New applications only',
                        'renewal' => 'Renewals only'] as $key => $heading): ?>
          <?php if ($groups[$key] === []) { continue; } ?>
          <h3 style="margin-top:1.1rem"><?= e($heading) ?></h3>
          <ul class="checklist">
            <?php foreach ($groups[$key] as $r): ?>
              <li>
                <span class="mark <?= (int) $r['is_mandatory'] === 1 ? 'in' : 'out' ?>"><?= (int) $r['is_mandatory'] === 1 ? '&#10003;' : '&#9675;' ?></span>
                <div class="body">
                  <div class="name"><?= e($r['name']) ?></div>
                  <div class="meta">
                    <?= (int) $r['is_mandatory'] === 1 ? 'Mandatory' : 'Optional' ?>
                    &middot; <code><?= e($r['code']) ?></code>
                  </div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endforeach; ?>
      </div>

      <div class="card">
        <h2>Schedule of fees</h2>
        <p class="lede" style="font-size:.86rem">Fees are set by ordinance and computed from your
           declaration. Use the <a href="<?= e(url('/fees/calculator?permit_type_id=' . (int) $type['permit_type_id'])) ?>">calculator</a>
           to estimate your own total.</p>
        <div class="table-scroll">
          <table>
            <thead><tr><th>Fee</th><th>How it is computed</th><th>Collected by</th><th class="num">Rate</th></tr></thead>
            <tbody>
            <?php foreach ($fees as $f): ?>
              <tr>
                <td><?= e($f['name']) ?><?php if ($f['legal_basis']): ?><br><span class="meta muted-text" style="font-size:.76rem"><?= e($f['legal_basis']) ?></span><?php endif; ?></td>
                <td><?= e($basisLabel[$f['basis']] ?? $f['basis']) ?></td>
                <td><?= e($f['office_code'] ?? '—') ?></td>
                <td class="num">
                  <?php if ($f['basis'] === 'percent_of_subtotal'): ?>
                    <?= e(rtrim(rtrim(number_format((float) $f['rate_percent'], 3, '.', ''), '0'), '.')) ?>%
                  <?php elseif ($f['basis'] === 'gross_receipts_bracket'): ?>
                    graduated
                  <?php else: ?>
                    <?= e(peso($f['amount'])) ?>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div>
      <div class="card">
        <h2>Who reviews it</h2>
        <p class="lede" style="font-size:.86rem">Your application moves through these offices in order.
           It reaches the next one only when the previous office endorses it.</p>
        <ul class="timeline">
          <?php foreach ($routes as $r): ?>
            <li>
              <div class="when">Step <?= (int) $r['step_no'] ?> &middot; <?= (int) $r['sla_days'] ?> working day<?= (int) $r['sla_days'] === 1 ? '' : 's' ?></div>
              <div class="what"><?= e($r['office_code']) ?>
                <?php if ((int) $r['is_external'] === 1): ?><span class="chip muted">external agency</span><?php endif; ?>
              </div>
              <div class="who"><?= e($r['action_label']) ?></div>
              <div class="who muted-text" style="font-size:.78rem"><?= e($r['office_name']) ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>

      <div class="card">
        <h2>Processing time</h2>
        <p class="lede" style="font-size:.86rem">
          The Citizen's Charter allows <b><?= (int) $type['prescribed_days'] ?> working days</b> for this
          permit, counted from the day a complete application is received. Days on which the
          application is returned to you for compliance do not count against the city.
        </p>
        <p class="note">Track your own application at any time from
           <a href="<?= e(url('/track')) ?>">the tracker</a> using its reference number.</p>
      </div>
    </div>
  </div>

  <div style="margin-top:1rem"><?php require __DIR__ . '/../partials/guest_cta.php'; ?></div>
</div>
