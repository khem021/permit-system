<div class="page-head">
  <div>
    <h1>Permit types</h1>
    <p>Each permit type owns its document checklist, its routing through the offices, and its fee schedule. Changing them here changes how applications behave — no code deployment.</p>
  </div>
</div>

<div class="card">
  <div class="table-scroll">
  <table>
    <thead><tr>
      <th>Code</th><th>Name</th><th>Legal basis</th>
      <th class="num">Charter days</th><th class="num">Validity</th>
      <th class="num">Checklist</th><th class="num">Route</th><th class="num">Fees</th>
      <th class="num">Filings</th><th>Status</th>
    </tr></thead>
    <tbody>
    <?php foreach ($types as $t): ?>
      <tr>
        <td><a class="ref" href="<?= e(url('/admin/permit-types/' . $t['permit_type_id'])) ?>"><?= e($t['code']) ?></a></td>
        <td><a href="<?= e(url('/admin/permit-types/' . $t['permit_type_id'])) ?>"><?= e($t['name']) ?></a></td>
        <td style="color:var(--ink-soft);font-size:.84rem"><?= e($t['legal_basis'] ?? '—') ?></td>
        <td class="num"><?= (int) $t['prescribed_days'] ?></td>
        <td class="num"><?= (int) $t['validity_months'] ?> mo</td>
        <td class="num"><?= (int) $t['doc_count'] ?></td>
        <td class="num"><?= (int) $t['route_count'] ?></td>
        <td class="num"><?= (int) $t['fee_count'] ?></td>
        <td class="num"><?= number_format((int) $t['application_count']) ?></td>
        <td><span class="chip <?= (int) $t['is_active'] === 1 ? 'ok' : 'muted' ?>"><?= (int) $t['is_active'] === 1 ? 'Open' : 'Closed' ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<p class="note">A brand-new permit type is rows in four tables — <code>permit_types</code>, <code>permit_type_documents</code>, <code>permit_type_routes</code>, <code>fee_schedule</code>. The seeder's <code>config.py</code> is the source of truth for the ones shipped; re-run <code>build_seed.py</code> after editing it.</p>
