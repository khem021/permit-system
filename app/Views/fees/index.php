<?php
/**
 * @var array $types     active permit types
 * @var array $fees      every fee_schedule row + permit code + collecting office
 * @var array $brackets  gross_receipts_brackets
 */
$byType = [];
foreach ($fees as $f) {
    $byType[(int) $f['permit_type_id']][] = $f;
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
  <nav class="crumbs"><a href="<?= e(url('/')) ?>">Home</a><span class="sep">/</span>Fees</nav>

  <div class="doc-head">
    <h1>Schedule of fees</h1>
    <p class="basis">Every fee this city charges on a permit, what it is computed from, which office
       collects it, and the law that authorises it. To estimate your own total, use the
       <a href="<?= e(url('/fees/calculator')) ?>">fee calculator</a>.</p>
  </div>

  <div class="note" style="margin-bottom:1.4rem">
    Fees marked <b>percentage of the fees charged</b> are computed on everything assessed before
    them, which is why the Fire Safety Inspection Fee is always the last line.
  </div>

  <?php foreach ($types as $t): ?>
    <?php $rows = $byType[(int) $t['permit_type_id']] ?? []; if ($rows === []) { continue; } ?>
    <div class="card">
      <h2><span class="chip busy"><?= e($t['code']) ?></span> <?= e($t['name']) ?></h2>
      <div class="table-scroll">
        <table>
          <thead><tr><th>Fee</th><th>Basis</th><th>Collected by</th><th>Legal basis</th><th class="num">Amount / rate</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $f): ?>
            <tr>
              <td><?= e($f['name']) ?></td>
              <td><?= e($basisLabel[$f['basis']] ?? $f['basis']) ?></td>
              <td><?= e($f['office_code'] ?? '—') ?></td>
              <td class="muted-text" style="font-size:.8rem"><?= e($f['legal_basis'] ?? '—') ?></td>
              <td class="num">
                <?php if ($f['basis'] === 'percent_of_subtotal'): ?>
                  <?= e(rtrim(rtrim(number_format((float) $f['rate_percent'], 3, '.', ''), '0'), '.')) ?>%
                <?php elseif ($f['basis'] === 'gross_receipts_bracket'): ?>
                  see table below
                <?php else: ?>
                  <?= e(peso($f['amount'])) ?>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="actions" style="margin-top:.9rem">
        <a class="btn ghost small" href="<?= e(url('/permits/' . strtolower((string) $t['code']))) ?>">Requirements</a>
        <a class="btn ghost small" href="<?= e(url('/fees/calculator?permit_type_id=' . (int) $t['permit_type_id'])) ?>">Estimate this permit</a>
      </div>
    </div>
  <?php endforeach; ?>

  <div class="card">
    <h2>Local business tax — graduated schedule</h2>
    <p class="lede" style="font-size:.86rem">Patterned on RA 7160 s.143. The tax is charged on gross
       receipts for a renewal, or on capital investment for a newly established business.</p>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Gross receipts</th><th class="num">Tax</th></tr></thead>
        <tbody>
        <?php foreach ($brackets as $b): ?>
          <tr>
            <td>
              <?php if ($b['max_gross'] === null): ?>
                Over <?= e(peso($b['min_gross'])) ?>
              <?php else: ?>
                <?= e(peso($b['min_gross'])) ?> &ndash; <?= e(peso($b['max_gross'])) ?>
              <?php endif; ?>
            </td>
            <td class="num">
              <?= e(peso($b['fixed_tax'])) ?>
              <?php if ((float) $b['excess_rate'] > 0): ?>
                + <?= e(rtrim(rtrim(number_format((float) $b['excess_rate'], 4, '.', ''), '0'), '.')) ?>% of the excess
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php $type = null; require __DIR__ . '/../partials/guest_cta.php'; ?>
</div>
