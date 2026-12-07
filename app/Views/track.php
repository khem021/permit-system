<?php
/** @var ?array $found @var array $timeline @var bool $notFound @var bool $malformed */
?>
<section class="hero">
  <div class="wrap">
    <div class="inner">
      <p class="eyebrow">Open to everyone</p>
      <h1>Track an application</h1>
      <p class="sub">Enter the reference number printed on your receiving copy. Only the status and
         the office currently holding the application are shown — never personal details.</p>
      <div class="hero-find" style="border-top:0;padding-top:0;margin-top:1.2rem">
        <form method="get" action="<?= e(url('/track')) ?>">
          <div class="fill">
            <label for="reference" class="sr-only">Reference number</label>
            <input id="reference" name="reference" type="text" value="<?= e($reference) ?>"
                   placeholder="BP-2026-000471" autocomplete="off" autofocus>
          </div>
          <div style="align-self:flex-end"><button class="btn ghost" type="submit">Track</button></div>
        </form>
      </div>
    </div>
  </div>
</section>

<div class="public-main">
  <?php if ($malformed): ?>
    <div class="card"><div class="empty">
      <code><?= e($reference) ?></code> is not a reference number. They look like
      <code>BP-2026-000471</code> — the permit code, the year, then the sequence.
    </div></div>
  <?php elseif ($notFound): ?>
    <div class="card"><div class="empty">
      No application matches <code><?= e($reference) ?></code>. Check the reference number on your
      receiving copy.
    </div></div>
  <?php elseif ($found): ?>
    <div class="grid two">
      <div class="card">
        <h2>Progress</h2>
        <?php require __DIR__ . '/partials/timeline.php'; ?>
      </div>
      <div>
        <div class="card">
          <h2>Status</h2>
          <dl class="kv" style="grid-template-columns:8rem 1fr">
            <dt>Reference</dt><dd class="ref"><?= e($found['reference_no']) ?></dd>
            <dt>Permit</dt><dd><?= e($found['permit_name']) ?></dd>
            <dt>Type</dt><dd><?= e(ucfirst((string) $found['application_kind'])) ?></dd>
            <dt>Status</dt><dd><span class="chip <?= e(statusClass($found['status'])) ?>"><?= e(statusLabel($found['status'])) ?></span></dd>
            <dt>With office</dt><dd><?= $found['office_name'] ? e($found['office_name']) : '—' ?></dd>
            <dt>Filed</dt><dd><?= e(shortDate($found['submitted_at'])) ?></dd>
            <?php if ($found['completed_at']): ?>
              <dt>Completed</dt><dd><?= e(shortDate($found['completed_at'])) ?> &middot; <?= (int) $found['processing_days'] ?> working days</dd>
            <?php endif; ?>
            <dt>Charter period</dt><dd><?= (int) $found['prescribed_days'] ?> working days</dd>
          </dl>
        </div>
        <?php if ($found['status'] === 'RELEASED'): ?>
          <div class="note">This permit has been released. You can confirm it is genuine on the
            <a href="<?= e(url('/verify')) ?>">verification page</a> using the code printed on it.</div>
        <?php elseif ($found['status'] === 'RETURNED_FOR_COMPLIANCE'): ?>
          <div class="note warn">This application was returned for compliance. Sign in to see what
            is required and to resubmit it.</div>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <div class="card"><div class="empty">
      Enter a reference number above to see where an application stands.
    </div></div>
  <?php endif; ?>
</div>
