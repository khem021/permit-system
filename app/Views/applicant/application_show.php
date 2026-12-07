<?php /** @var array $app @var array $requirements @var array $documents @var array $actions */
$id = (int) $app['application_id'];
$editable = in_array($app['status'], ['DRAFT', 'RETURNED_FOR_COMPLIANCE'], true);
$canSubmit = isset($actions['SUBMIT']) || isset($actions['RESUBMIT']);
?>
<div class="page-head">
  <div>
    <h1 class="ref"><?= e($app['reference_no']) ?>
      <span class="chip <?= e(statusClass($app['status'])) ?>"><?= e(statusLabel($app['status'])) ?></span>
    </h1>
    <p><?= e($app['permit_name']) ?> · <?= e(ucfirst($app['application_kind'])) ?> · filed for <?= (int) $app['application_year'] ?>
      <?php if ($app['office_name']): ?> · now with <?= e($app['office_name']) ?><?php endif; ?></p>
  </div>
  <div class="spacer"></div>
  <a class="btn ghost" href="<?= e(url('/my/applications')) ?>">All applications</a>
</div>

<?php if ($app['status'] === 'RETURNED_FOR_COMPLIANCE'): ?>
  <div class="flash error">This application was returned for compliance. Fix what the remarks below ask for, re-upload the document, then resubmit.</div>
<?php endif; ?>

<div class="grid two">
  <div>
    <!-- checklist ------------------------------------------------------- -->
    <div class="card">
      <h2>Requirements</h2>
      <?php if (!$editable): ?>
        <p class="lede" style="font-size:.84rem;margin-top:-.3rem">Uploads are locked while an office is reviewing.</p>
      <?php endif; ?>
      <ul class="checklist">
        <?php foreach ($requirements as $r):
          $doc = $documents[(int) $r['requirement_id']] ?? null; ?>
          <li>
            <span class="mark <?= $doc ? 'in' : 'out' ?>"><?= $doc ? '&#10003;' : '&#9675;' ?></span>
            <div class="body">
              <div class="name"><?= e($r['name']) ?>
                <?php if ((int) $r['is_mandatory'] !== 1): ?><span class="chip muted">optional</span><?php endif; ?>
                <?php if ($r['applies_to'] !== 'both'): ?><span class="chip muted"><?= e($r['applies_to']) ?> only</span><?php endif; ?>
              </div>
              <?php if ($doc): ?>
                <div class="meta">
                  <a href="<?= e(url('/documents/' . $doc['document_id'])) ?>"><?= e($doc['original_name']) ?></a>
                  · <?= e(number_format((int) $doc['size_bytes'] / 1024, 0)) ?> KB
                  · uploaded <?= e(shortDate($doc['uploaded_at'])) ?>
                  <span class="chip <?= $doc['review_status'] === 'accepted' ? 'ok' : ($doc['review_status'] === 'rejected' ? 'bad' : 'busy') ?>"><?= e(ucfirst($doc['review_status'])) ?></span>
                </div>
                <?php if (!empty($doc['remarks'])): ?>
                  <div class="meta" style="color:var(--red)">Reviewer: <?= e($doc['remarks']) ?></div>
                <?php endif; ?>
              <?php else: ?>
                <div class="meta">Not uploaded yet</div>
              <?php endif; ?>

              <?php if ($editable): ?>
                <form method="post" action="<?= e(url('/my/applications/' . $id . '/documents')) ?>"
                      enctype="multipart/form-data" class="inline" style="margin-top:.4rem">
                  <?= csrf() ?>
                  <input type="hidden" name="requirement_id" value="<?= (int) $r['requirement_id'] ?>">
                  <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" style="max-width:17rem">
                  <button class="btn ghost small" type="submit"><?= $doc ? 'Replace' : 'Upload' ?></button>
                  <?php if ($doc): ?>
                    <button class="btn danger small" type="submit" form="del<?= (int) $doc['document_id'] ?>">Remove</button>
                  <?php endif; ?>
                </form>
                <?php if ($doc): ?>
                  <form id="del<?= (int) $doc['document_id'] ?>" method="post"
                        action="<?= e(url('/my/applications/' . $id . '/documents/' . $doc['document_id'] . '/delete')) ?>">
                    <?= csrf() ?>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>

      <?php if ($editable): ?>
        <div style="margin-top:1rem;border-top:1px solid var(--line);padding-top:.9rem">
          <?php if ($missing !== []): ?>
            <div class="note warn">Still required: <?= e(implode(', ', array_column($missing, 'name'))) ?></div>
          <?php else: ?>
            <div class="note">Every mandatory document is in. You can submit.</div>
          <?php endif; ?>
          <?php if ($canSubmit): ?>
            <form method="post" action="<?= e(url('/my/applications/' . $id . '/submit')) ?>" style="margin-top:.7rem">
              <?= csrf() ?>
              <?php if ($app['status'] === 'RETURNED_FOR_COMPLIANCE'): ?>
                <div class="field">
                  <label for="remarks">What you corrected (optional)</label>
                  <input id="remarks" name="remarks" placeholder="Attached the notarized sworn statement">
                </div>
              <?php endif; ?>
              <button class="btn" type="submit"<?= $missing !== [] ? ' disabled' : '' ?>>
                <?= $app['status'] === 'RETURNED_FOR_COMPLIANCE' ? 'Resubmit for review' : 'Submit application' ?>
              </button>
            </form>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- assessment ------------------------------------------------------ -->
    <div class="card">
      <h2><?= $assessment !== [] ? 'Assessment' : 'Estimated fees' ?></h2>
      <?php $lines = $assessment !== [] ? $assessment : ($estimate['items'] ?? []); ?>
      <?php if ($lines === []): ?>
        <div class="empty">No fees computed yet.</div>
      <?php else: ?>
        <?php if ($assessment === []): ?>
          <p class="lede" style="font-size:.84rem;margin-top:-.3rem">Computed from the current fee schedule for your information. The treasurer's office issues the official assessment after review.</p>
        <?php endif; ?>
        <table>
          <tbody>
          <?php $total = 0; foreach ($lines as $line): $total += (float) $line['amount']; ?>
            <tr><td><?= e($line['description']) ?></td><td class="num"><?= e(peso($line['amount'])) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr><th>Total</th><th class="num"><?= e(peso($total)) ?></th></tr>
          </tfoot>
        </table>
      <?php endif; ?>

      <?php if ($payment): ?>
        <div class="note" style="margin-top:.8rem">
          Paid <?= e(peso($payment['amount_paid'])) ?> on <?= e(shortDate($payment['paid_at'])) ?>
          · OR <span class="ref"><?= e($payment['or_number']) ?></span> · <?= e(str_replace('_', ' ', $payment['method'])) ?>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($inspections !== []): ?>
    <div class="card">
      <h2>Inspections</h2>
      <table>
        <thead><tr><th>Office</th><th>Scheduled</th><th>Conducted</th><th>Result</th><th>Findings</th></tr></thead>
        <tbody>
        <?php foreach ($inspections as $i): ?>
          <tr>
            <td><?= e($i['office_code']) ?></td>
            <td><?= e(shortDate($i['scheduled_on'])) ?></td>
            <td><?= e($i['conducted_at'] ? shortDate($i['conducted_at']) : '—') ?></td>
            <td><span class="chip <?= $i['result'] === 'passed' ? 'ok' : ($i['result'] === 'failed' ? 'bad' : 'busy') ?>"><?= e(ucfirst($i['result'])) ?></span></td>
            <td style="font-size:.84rem"><?= e($i['findings'] ?? '—') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div>
    <!-- summary --------------------------------------------------------- -->
    <div class="card">
      <h2>Details</h2>
      <dl class="kv" style="grid-template-columns:9rem 1fr">
        <dt>Applicant</dt><dd><?= e(trim($app['first_name'] . ' ' . ($app['middle_name'] ? substr($app['middle_name'], 0, 1) . '. ' : '') . $app['last_name'] . ' ' . ($app['suffix'] ?? ''))) ?></dd>
        <?php if ($app['trade_name']): ?>
          <dt>Business</dt><dd><?= e($app['trade_name']) ?></dd>
          <dt>Line of business</dt><dd><?= e($app['psic_description'] ?? $app['psic_code']) ?></dd>
          <dt>Workers</dt><dd><?= (int) $app['no_of_workers'] ?></dd>
        <?php endif; ?>
        <dt>Location</dt><dd><?= e(trim(($app['barangay'] ?? '') . ', ' . ($app['city_municipality'] ?? '') . ', ' . ($app['province'] ?? ''), ', ')) ?></dd>
        <?php if ($app['declared_gross_receipts'] !== null): ?>
          <dt>Gross receipts</dt><dd><?= e(peso($app['declared_gross_receipts'])) ?></dd>
        <?php endif; ?>
        <dt>Legal basis</dt><dd style="font-size:.86rem"><?= e($app['legal_basis'] ?? '—') ?></dd>
        <dt>Charter period</dt><dd><?= (int) $app['prescribed_days'] ?> working days</dd>
        <?php if ($app['submitted_at']): ?><dt>Submitted</dt><dd><?= e(longDate($app['submitted_at'])) ?></dd><?php endif; ?>
        <?php if ($app['completed_at']): ?>
          <dt>Completed</dt><dd><?= e(shortDate($app['completed_at'])) ?> · <?= (int) $app['processing_days'] ?> working days</dd>
        <?php endif; ?>
        <?php if ((int) $app['return_count'] > 0): ?>
          <dt>Times returned</dt><dd><?= (int) $app['return_count'] ?></dd>
        <?php endif; ?>
      </dl>
    </div>

    <?php if ($permit): ?>
    <div class="card">
      <h2>Permit issued</h2>
      <dl class="kv" style="grid-template-columns:8rem 1fr">
        <dt>Permit number</dt><dd class="ref"><?= e($permit['permit_no']) ?></dd>
        <dt>Valid</dt><dd><?= e(shortDate($permit['valid_from'])) ?> to <?= e(shortDate($permit['valid_until'])) ?></dd>
        <dt>Verification</dt><dd><a class="ref" href="<?= e(url('/verify?code=' . urlencode($permit['verification_code']))) ?>"><?= e($permit['verification_code']) ?></a></dd>
      </dl>
      <div class="actions" style="margin-top:.8rem">
        <a class="btn" href="<?= e(url('/my/applications/' . (int) $app['application_id'] . '/permit')) ?>">View and print your permit</a>
      </div>
    </div>
    <?php endif; ?>

    <div class="card">
      <h2>Progress</h2>
      <?php require __DIR__ . '/../partials/timeline.php'; ?>
    </div>

    <?php if (isset($actions['CANCEL'])): ?>
    <div class="card">
      <h3>Withdraw this application</h3>
      <form method="post" action="<?= e(url('/my/applications/' . $id . '/cancel')) ?>"
            onsubmit="return confirm('Withdraw this application? This cannot be undone.')">
        <?= csrf() ?>
        <div class="field">
          <label for="creason">Reason</label>
          <input id="creason" name="remarks" placeholder="Business will not open this year" required>
        </div>
        <button class="btn danger" type="submit">Withdraw</button>
      </form>
    </div>
    <?php endif; ?>
  </div>
</div>
