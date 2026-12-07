<?php /** @var array $type @var array $requirements @var array $routes @var array $fees */
$id = (int) $type['permit_type_id'];
$basis = ['fixed' => 'Fixed amount', 'per_worker' => 'Per worker', 'per_sqm' => 'Per square metre',
          'gross_receipts_bracket' => 'Graduated on gross receipts', 'percent_of_subtotal' => 'Percent of fees charged'];
?>
<div class="page-head">
  <div>
    <h1><?= e($type['name']) ?> <span class="chip <?= (int) $type['is_active'] === 1 ? 'ok' : 'muted' ?>"><?= (int) $type['is_active'] === 1 ? 'Open' : 'Closed' ?></span></h1>
    <p><code><?= e($type['code']) ?></code> · <?= e($type['legal_basis'] ?? 'no legal basis recorded') ?></p>
  </div>
  <div class="spacer"></div>
  <form method="post" action="<?= e(url('/admin/permit-types/' . $id . '/toggle')) ?>">
    <?= csrf() ?>
    <button class="btn <?= (int) $type['is_active'] === 1 ? 'danger' : 'ghost' ?>" type="submit">
      <?= (int) $type['is_active'] === 1 ? 'Close to new applications' : 'Open for applications' ?>
    </button>
  </form>
  <a class="btn ghost" href="<?= e(url('/admin/permit-types')) ?>">All permit types</a>
</div>

<div class="grid two">
  <div>
    <!-- checklist ------------------------------------------------------- -->
    <div class="card">
      <h2>Document checklist</h2>
      <p class="lede" style="font-size:.84rem;margin-top:-.3rem">What the applicant must upload. <em>Applies to</em> lets a renewal ask for different papers than a new filing.</p>
      <div class="table-scroll">
      <table>
        <thead><tr><th>Code</th><th>Document</th><th>Applies to</th><th>Required</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($requirements as $r): ?>
          <tr>
            <td class="ref"><?= e($r['code']) ?></td>
            <td><?= e($r['name']) ?></td>
            <td><?= e($r['applies_to'] === 'both' ? 'New and renewal' : ucfirst($r['applies_to'])) ?></td>
            <td><?= (int) $r['is_mandatory'] === 1 ? 'Mandatory' : '<span style="color:var(--ink-faint)">Optional</span>' ?></td>
            <td style="text-align:right">
              <form method="post" action="<?= e(url('/admin/permit-types/' . $id . '/requirements/' . $r['requirement_id'] . '/delete')) ?>"
                    onsubmit="return confirm('Remove <?= e(addslashes($r['name'])) ?> from the checklist?')">
                <?= csrf() ?><button class="btn danger small" type="submit">Remove</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>

      <form method="post" action="<?= e(url('/admin/permit-types/' . $id . '/requirements')) ?>" style="margin-top:1rem">
        <?= csrf() ?>
        <fieldset>
          <legend>Add a requirement</legend>
          <div class="grid three" style="gap:.7rem">
            <div class="field<?= errorFor('code') ? ' bad' : '' ?>">
              <label for="code">Code</label>
              <input id="code" name="code" value="<?= e(old('code')) ?>" placeholder="BRGY_CLEARANCE">
              <?php if ($m = errorFor('code')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field<?= errorFor('name') ? ' bad' : '' ?>" style="grid-column:span 2">
              <label for="rname">Document the applicant submits</label>
              <input id="rname" name="name" value="<?= e(old('name')) ?>" placeholder="Barangay Business Clearance">
              <?php if ($m = errorFor('name')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
          </div>
          <div class="inline">
            <div class="field">
              <label for="applies_to">Applies to</label>
              <select id="applies_to" name="applies_to">
                <option value="both">New and renewal</option>
                <option value="new">New filings only</option>
                <option value="renewal">Renewals only</option>
              </select>
            </div>
            <label class="check" style="margin-bottom:.1rem"><input type="checkbox" name="is_mandatory" value="1" checked> Mandatory</label>
            <button class="btn" type="submit">Add to checklist</button>
          </div>
        </fieldset>
      </form>
    </div>

    <!-- fees ------------------------------------------------------------ -->
    <div class="card">
      <h2>Fee schedule</h2>
      <p class="lede" style="font-size:.84rem;margin-top:-.3rem">Assessment walks these in order. A <em>percent of fees charged</em> item is computed on everything above it, which is how the Fire Code's 10% is collected.</p>
      <?php foreach ($fees as $f): ?>
        <form method="post" action="<?= e(url('/admin/permit-types/' . $id . '/fees/' . $f['fee_id'])) ?>"
              style="border-bottom:1px solid var(--line);padding:.6rem 0">
          <?= csrf() ?>
          <div class="inline">
            <div class="field" style="flex:2;min-width:12rem">
              <label>Fee <span class="ref" style="color:var(--ink-faint)"><?= e($f['code']) ?></span></label>
              <input name="name" value="<?= e($f['name']) ?>">
            </div>
            <div class="field" style="flex:1.2;min-width:11rem">
              <label>Basis</label>
              <select name="basis">
                <?php foreach ($basis as $value => $label): ?>
                  <option value="<?= e($value) ?>"<?= $f['basis'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field" style="width:8rem">
              <label>Amount</label>
              <input name="amount" type="number" step="0.01" min="0" value="<?= e(number_format((float) $f['amount'], 2, '.', '')) ?>">
            </div>
            <div class="field" style="width:6.5rem">
              <label>Rate %</label>
              <input name="rate_percent" type="number" step="0.001" min="0" max="100" value="<?= e(number_format((float) $f['rate_percent'], 3, '.', '')) ?>">
            </div>
            <button class="btn ghost small" type="submit">Save</button>
          </div>
          <div class="hint" style="font-size:.76rem;color:var(--ink-faint)">
            Collected by <?= e($f['office_code'] ?? 'the LGU') ?><?= $f['legal_basis'] ? ' · ' . e($f['legal_basis']) : '' ?>
          </div>
        </form>
      <?php endforeach; ?>
      <p class="note warn" style="margin-top:.9rem">Amounts shipped with the dataset follow the structure of RA 7160 s.143 but the figures are placeholders. Replace them with this LGU's Revenue Code ordinance before going live.</p>
    </div>
  </div>

  <div>
    <!-- settings -------------------------------------------------------- -->
    <div class="card">
      <h2>Settings</h2>
      <form method="post" action="<?= e(url('/admin/permit-types/' . $id)) ?>">
        <?= csrf() ?>
        <div class="field<?= errorFor('name') ? ' bad' : '' ?>">
          <label for="pname">Name</label>
          <input id="pname" name="name" value="<?= e($type['name']) ?>">
        </div>
        <div class="field">
          <label for="legal_basis">Legal basis</label>
          <input id="legal_basis" name="legal_basis" value="<?= e($type['legal_basis'] ?? '') ?>">
        </div>
        <div class="inline">
          <div class="field<?= errorFor('prescribed_days') ? ' bad' : '' ?>" style="flex:1">
            <label for="prescribed_days">Charter days</label>
            <input id="prescribed_days" name="prescribed_days" type="number" min="1" max="60" value="<?= (int) $type['prescribed_days'] ?>">
            <div class="hint">RA 11032: 3 simple, 7 complex, 20 highly technical</div>
            <?php if ($m = errorFor('prescribed_days')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="field<?= errorFor('validity_months') ? ' bad' : '' ?>" style="flex:1">
            <label for="validity_months">Validity (months)</label>
            <input id="validity_months" name="validity_months" type="number" min="1" max="600" value="<?= (int) $type['validity_months'] ?>">
            <?php if ($m = errorFor('validity_months')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
          </div>
        </div>
        <label class="check"><input type="checkbox" name="renewable" value="1"<?= (int) $type['renewable'] === 1 ? ' checked' : '' ?>> Renewable each period</label>
        <label class="check" style="margin:.35rem 0 .8rem"><input type="checkbox" name="requires_inspection" value="1"<?= (int) $type['requires_inspection'] === 1 ? ' checked' : '' ?>> Requires inspection</label>
        <button class="btn" type="submit">Save settings</button>
      </form>
    </div>

    <!-- routing --------------------------------------------------------- -->
    <div class="card">
      <h2>Routing</h2>
      <p class="lede" style="font-size:.84rem;margin-top:-.3rem">The order offices act in. An endorsement moves the application to the next step; nothing can skip ahead.</p>
      <ol style="padding-left:1.1rem;margin:0">
        <?php foreach ($routes as $r): ?>
          <li style="margin-bottom:.5rem">
            <strong><?= e($r['office_code']) ?></strong>
            <?php if ((int) $r['is_external'] === 1): ?><span class="chip muted">national agency</span><?php endif; ?>
            <div style="font-size:.86rem;color:var(--ink-soft)"><?= e($r['action_label']) ?></div>
            <div style="font-size:.78rem;color:var(--ink-faint)">target <?= (int) $r['sla_days'] ?> working day<?= (int) $r['sla_days'] === 1 ? '' : 's' ?></div>
          </li>
        <?php endforeach; ?>
      </ol>
      <p class="note" style="margin-top:.6rem">Editing the route is intentionally not exposed yet: changing the order while applications are mid-route needs a migration plan for the rows already sitting at a step.</p>
    </div>
  </div>
</div>
