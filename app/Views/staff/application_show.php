<?php
/**
 * Staff case file and action panel.
 *
 * The action panel is built from Workflow::allowedFor(), so the screen can
 * only ever offer transitions this role may legally make from this status —
 * and if the transition table changes, this page follows automatically.
 *
 * @var array  $app, $requirements, $routes, $documents, $timeline
 * @var array  $assessment, $inspections, $missing, $inspectors, $actions
 * @var ?array $payment, $permit
 */
$id      = (int) $app['application_id'];
$actUrl  = url('/queue/' . $id . '/act');
$pending = null;
foreach ($inspections as $i) {
    if ($i['result'] === 'pending') { $pending = $i; break; }
}
$needsRemarks = static fn(string $a): bool => in_array($a, ['RETURN', 'DENY', 'CANCEL', 'ABANDON'], true);
?>
<div class="page-head">
  <div>
    <h1 class="ref"><?= e($app['reference_no']) ?></h1>
    <p><?= e($app['permit_name']) ?> &middot; <?= e(ucfirst((string) $app['application_kind'])) ?>
       &middot; filed <?= e(shortDate($app['submitted_at'])) ?></p>
  </div>
  <div class="spacer"></div>
  <div class="actions">
    <span class="chip <?= e(statusClass($app['status'])) ?>"><?= e(statusLabel($app['status'])) ?></span>
    <a class="btn ghost small" href="<?= e(url('/queue')) ?>">Back to queue</a>
  </div>
</div>

<?php if ($missing !== []): ?>
  <div class="note warn" style="margin-bottom:1rem">
    <b>Missing mandatory documents:</b>
    <?= e(implode(', ', array_map(static fn($m) => $m['name'], $missing))) ?>.
  </div>
<?php endif; ?>

<div class="grid two">
  <div>
    <!-- ---------------------------------------------------------- actions -->
    <div class="card">
      <h2>Act on this application</h2>
      <?php if ($actions === []): ?>
        <div class="empty">
          There is nothing for your role to do here. It is
          <?= e(statusLabel($app['status'])) ?><?= $app['office_code'] ? ' with ' . e($app['office_code']) : '' ?>.
        </div>
      <?php else: ?>
        <div class="stack">
        <?php foreach ($actions as $action => $rule): ?>
          <?php
            // These have their own forms further down the page.
            if (in_array($action, ['SCHEDULE_INSPECTION', 'ASSESS', 'POST_PAYMENT', 'APPROVE', 'RELEASE'], true)) {
                continue;
            }
          ?>
          <form method="post" action="<?= e($actUrl) ?>" class="card-tight" style="border:1px solid var(--line);border-radius:var(--radius)">
            <?= csrf() ?>
            <input type="hidden" name="action" value="<?= e($action) ?>">
            <div class="row">
              <b><?= e(statusLabel($action)) ?></b>
              <span class="muted-text" style="font-size:.82rem">&rarr; <?= e(statusLabel($rule['to'])) ?></span>
              <span class="spacer"></span>
              <button class="btn <?= in_array($action, ['DENY', 'RETURN', 'ABANDON'], true) ? 'danger' : '' ?> small" type="submit">
                <?= e(statusLabel($action)) ?>
              </button>
            </div>
            <?php if ($rule['remarks']): ?>
              <div class="field" style="margin:.5rem 0 0">
                <label for="r-<?= e($action) ?>">Remarks <span class="muted-text">(required)</span></label>
                <textarea id="r-<?= e($action) ?>" name="remarks" rows="2" required
                          placeholder="Say exactly what must be corrected."></textarea>
              </div>
            <?php else: ?>
              <input type="hidden" name="remarks" value="">
            <?php endif; ?>
          </form>
        <?php endforeach; ?>

        <?php if (isset($actions['SCHEDULE_INSPECTION'])): ?>
          <form method="post" action="<?= e(url('/queue/' . $id . '/inspection/schedule')) ?>"
                class="card-tight" style="border:1px solid var(--line);border-radius:var(--radius)">
            <?= csrf() ?>
            <b>Schedule an inspection</b>
            <div class="field-row" style="margin-top:.5rem">
              <div class="field">
                <label for="scheduled_on">Date</label>
                <input id="scheduled_on" name="scheduled_on" type="date" required
                       min="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d', strtotime('+60 days'))) ?>">
              </div>
              <div class="field">
                <label for="inspector_id">Inspector</label>
                <select id="inspector_id" name="inspector_id">
                  <option value="">Unassigned</option>
                  <?php foreach ($inspectors as $i): ?>
                    <option value="<?= (int) $i['user_id'] ?>"><?= e($i['full_name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <button class="btn small" type="submit">Schedule</button>
          </form>
        <?php endif; ?>

        <?php if (isset($actions['ASSESS'])): ?>
          <form method="post" action="<?= e(url('/queue/' . $id . '/assess')) ?>"
                class="card-tight" style="border:1px solid var(--line);border-radius:var(--radius)">
            <?= csrf() ?>
            <b>Assess fees</b>
            <p class="muted-text" style="font-size:.82rem;margin:.2rem 0 .5rem">
              Computed from the published schedule using the declaration on file
              <?php if ($app['no_of_workers']): ?>(<?= (int) $app['no_of_workers'] ?> workers<?php endif; ?>
              <?php if ($app['floor_area_sqm']): ?>, <?= e((string) $app['floor_area_sqm']) ?> sqm<?php endif; ?>
              <?php if ($app['no_of_workers']): ?>)<?php endif; ?>.
            </p>
            <div class="field">
              <label for="declared_gross_receipts">Declared gross receipts <span class="muted-text">(optional override)</span></label>
              <input id="declared_gross_receipts" name="declared_gross_receipts" type="text" inputmode="decimal"
                     value="<?= e($app['declared_gross_receipts'] !== null ? (string) $app['declared_gross_receipts'] : '') ?>">
            </div>
            <button class="btn small" type="submit">Assess</button>
          </form>
        <?php endif; ?>

        <?php if (isset($actions['POST_PAYMENT'])): ?>
          <form method="post" action="<?= e(url('/queue/' . $id . '/payment')) ?>"
                class="card-tight" style="border:1px solid var(--line);border-radius:var(--radius)">
            <?= csrf() ?>
            <b>Post a payment</b>
            <p class="muted-text" style="font-size:.82rem;margin:.2rem 0 .5rem">
              Assessed: <b><?= e(peso($app['assessed_amount'])) ?></b>
            </p>
            <div class="field-row">
              <div class="field">
                <label for="amount_paid">Amount paid</label>
                <input id="amount_paid" name="amount_paid" type="text" inputmode="decimal" required
                       value="<?= e(number_format((float) $app['assessed_amount'], 2, '.', '')) ?>">
              </div>
              <div class="field">
                <label for="method">Method</label>
                <select id="method" name="method" required>
                  <?php foreach (['cash' => 'Cash', 'check' => 'Check', 'online' => 'Online',
                                  'land_bank' => 'Land Bank', 'gcash' => 'GCash'] as $k => $label): ?>
                    <option value="<?= e($k) ?>"><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="field">
              <label for="pay-remarks">Remarks <span class="muted-text">(required if the amount differs)</span></label>
              <input id="pay-remarks" name="remarks" type="text">
            </div>
            <button class="btn small" type="submit">Post payment</button>
          </form>
        <?php endif; ?>

        <?php if (isset($actions['APPROVE'])): ?>
          <form method="post" action="<?= e(url('/queue/' . $id . '/approve')) ?>"
                class="card-tight" style="border:1px solid var(--line);border-radius:var(--radius)">
            <?= csrf() ?>
            <div class="row"><b>Approve and sign</b><span class="spacer"></span>
              <button class="btn small" type="submit">Approve</button></div>
          </form>
        <?php endif; ?>

        <?php if (isset($actions['RELEASE'])): ?>
          <form method="post" action="<?= e(url('/queue/' . $id . '/release')) ?>"
                class="card-tight" style="border:1px solid var(--line);border-radius:var(--radius)">
            <?= csrf() ?>
            <div class="row"><b>Release the permit</b><span class="spacer"></span>
              <button class="btn small" type="submit">Release</button></div>
            <p class="muted-text" style="font-size:.82rem;margin:.4rem 0 0">
              This issues the permit number and verification code. It cannot be undone.
            </p>
          </form>
        <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- ------------------------------------------------------- inspection -->
    <?php if ($pending !== null): ?>
      <div class="card">
        <h2>Record the inspection</h2>
        <p class="lede" style="font-size:.86rem">
          Scheduled <?= e(shortDate($pending['scheduled_on'])) ?>
          <?= $pending['inspector_name'] ? ' · ' . e($pending['inspector_name']) : '' ?>
        </p>
        <form method="post" action="<?= e(url('/queue/' . $id . '/inspection/' . (int) $pending['inspection_id'] . '/record')) ?>">
          <?= csrf() ?>
          <div class="field">
            <label for="result">Result</label>
            <select id="result" name="result" required>
              <option value="passed">Passed</option>
              <option value="failed">Failed — return to applicant</option>
              <option value="reschedule">Reschedule</option>
            </select>
          </div>
          <div class="field">
            <label for="findings">Findings</label>
            <textarea id="findings" name="findings" rows="3" maxlength="600"
                      placeholder="Required unless the inspection passed."></textarea>
          </div>
          <button class="btn" type="submit">Record inspection</button>
        </form>
      </div>
    <?php endif; ?>

    <!-- -------------------------------------------------------- documents -->
    <div class="card">
      <h2>Requirements</h2>
      <ul class="checklist">
        <?php foreach ($requirements as $r):
          $doc = $documents[(int) $r['requirement_id']] ?? null; ?>
          <li>
            <span class="mark <?= $doc ? 'in' : 'out' ?>"><?= $doc ? '&#10003;' : '&#9675;' ?></span>
            <div class="body">
              <div class="name"><?= e($r['name']) ?>
                <?php if ((int) $r['is_mandatory'] !== 1): ?><span class="chip muted">optional</span><?php endif; ?>
                <?php if ($doc): ?>
                  <span class="chip <?= $doc['review_status'] === 'accepted' ? 'ok' : ($doc['review_status'] === 'rejected' ? 'bad' : 'busy') ?>">
                    <?= e(ucfirst((string) $doc['review_status'])) ?>
                  </span>
                <?php endif; ?>
              </div>
              <?php if ($doc): ?>
                <div class="meta">
                  <a href="<?= e(url('/documents/' . (int) $doc['document_id'])) ?>" target="_blank" rel="noopener"><?= e($doc['original_name']) ?></a>
                  &middot; uploaded <?= e(shortDate($doc['uploaded_at'])) ?>
                  <?php if ($doc['remarks']): ?><br><em><?= e($doc['remarks']) ?></em><?php endif; ?>
                </div>
                <?php if ($doc['review_status'] === 'pending'): ?>
                  <form method="post" action="<?= e(url('/queue/' . $id . '/documents/' . (int) $doc['document_id'] . '/review')) ?>"
                        class="inline" style="margin-top:.4rem">
                    <?= csrf() ?>
                    <input type="hidden" name="review_status" value="accepted">
                    <button class="btn ghost small" type="submit">Accept</button>
                  </form>
                  <form method="post" action="<?= e(url('/queue/' . $id . '/documents/' . (int) $doc['document_id'] . '/review')) ?>"
                        class="inline" style="margin-top:.4rem">
                    <?= csrf() ?>
                    <input type="hidden" name="review_status" value="rejected">
                    <input name="remarks" type="text" placeholder="Reason" style="width:14rem">
                    <button class="btn danger small" type="submit">Reject</button>
                  </form>
                <?php endif; ?>
              <?php else: ?>
                <div class="meta">Not uploaded.</div>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>

  <!-- ------------------------------------------------------------ sidebar -->
  <div>
    <div class="card">
      <h2>Applicant</h2>
      <dl class="kv" style="grid-template-columns:7rem 1fr">
        <dt>Name</dt><dd><?= e(trim($app['first_name'] . ' ' . ($app['middle_name'] ?? '') . ' ' . $app['last_name'] . ' ' . ($app['suffix'] ?? ''))) ?></dd>
        <dt>Mobile</dt><dd><?= e($app['mobile_no'] ?? '—') ?></dd>
        <dt>Email</dt><dd><?= e($app['email'] ?? '—') ?></dd>
        <?php if ($app['trade_name']): ?>
          <dt>Business</dt><dd><?= e($app['trade_name']) ?></dd>
          <dt>Line</dt><dd><?= e($app['psic_description'] ?? '—') ?></dd>
          <dt>Workers</dt><dd><?= (int) $app['no_of_workers'] ?></dd>
          <?php if ($app['floor_area_sqm']): ?><dt>Floor area</dt><dd><?= e((string) $app['floor_area_sqm']) ?> sqm</dd><?php endif; ?>
          <dt>Capital</dt><dd><?= e(peso($app['capitalization'])) ?></dd>
        <?php endif; ?>
        <dt>Address</dt><dd><?= e($app['street_address']) ?>, <?= e($app['barangay'] ?? '') ?>, <?= e($app['city_municipality'] ?? '') ?></dd>
      </dl>
    </div>

    <div class="card">
      <h2>Routing</h2>
      <ul class="timeline">
        <?php foreach ($routes as $r): $here = (int) $r['step_no'] === (int) $app['current_step_no']; ?>
          <li>
            <div class="when">Step <?= (int) $r['step_no'] ?> &middot; <?= (int) $r['sla_days'] ?>d</div>
            <div class="what"><?= e($r['office_code']) ?>
              <?php if ($here): ?><span class="chip busy">here now</span><?php endif; ?></div>
            <div class="who"><?= e($r['action_label']) ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <?php if ($assessment !== []): ?>
      <div class="card">
        <h2>Assessment</h2>
        <table>
          <tbody>
          <?php foreach ($assessment as $item): ?>
            <tr><td><?= e($item['description']) ?></td><td class="num"><?= e(peso($item['amount'])) ?></td></tr>
          <?php endforeach; ?>
          <tr><th>Total</th><th class="num"><?= e(peso($app['assessed_amount'])) ?></th></tr>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <?php if ($payment !== null): ?>
      <div class="card">
        <h2>Payment</h2>
        <dl class="kv" style="grid-template-columns:7rem 1fr">
          <dt>OR number</dt><dd class="ref"><?= e($payment['or_number']) ?></dd>
          <dt>Amount</dt><dd><?= e(peso($payment['amount_paid'])) ?></dd>
          <dt>Method</dt><dd><?= e(ucfirst(str_replace('_', ' ', (string) $payment['method']))) ?></dd>
          <dt>Paid</dt><dd><?= e(longDate($payment['paid_at'])) ?></dd>
        </dl>
      </div>
    <?php endif; ?>

    <?php if ($permit !== null): ?>
      <div class="card">
        <h2>Permit issued</h2>
        <dl class="kv" style="grid-template-columns:7rem 1fr">
          <dt>Permit no.</dt><dd class="ref"><?= e($permit['permit_no']) ?></dd>
          <dt>Code</dt><dd class="ref"><?= e($permit['verification_code']) ?></dd>
          <dt>Valid</dt><dd><?= e(shortDate($permit['valid_from'])) ?> &ndash; <?= e(shortDate($permit['valid_until'])) ?></dd>
        </dl>
        <div class="actions" style="margin-top:.7rem">
          <a class="btn ghost small" target="_blank" rel="noopener"
             href="<?= e(url('/verify?code=' . urlencode((string) $permit['verification_code']))) ?>">Verify</a>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($inspections !== []): ?>
      <div class="card">
        <h2>Inspections</h2>
        <table>
          <thead><tr><th>Scheduled</th><th>Result</th></tr></thead>
          <tbody>
          <?php foreach ($inspections as $i): ?>
            <tr>
              <td><?= e(shortDate($i['scheduled_on'])) ?><br>
                  <span class="muted-text" style="font-size:.76rem"><?= e($i['inspector_name'] ?? 'Unassigned') ?></span></td>
              <td><span class="chip <?= $i['result'] === 'passed' ? 'ok' : ($i['result'] === 'failed' ? 'bad' : 'busy') ?>"><?= e(ucfirst((string) $i['result'])) ?></span>
                  <?php if ($i['findings']): ?><br><span class="muted-text" style="font-size:.78rem"><?= e($i['findings']) ?></span><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <div class="card">
      <h2>Audit trail</h2>
      <?php require __DIR__ . '/../partials/timeline.php'; ?>
    </div>
  </div>
</div>
