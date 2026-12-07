<?php
/** @var ?array $permit @var string $code @var bool $notFound @var bool $malformed */
$valid = false;
if ($permit) {
    $valid = (int) $permit['is_revoked'] === 0 && $permit['valid_until'] >= date('Y-m-d');
}
?>
<section class="hero">
  <div class="wrap">
    <div class="inner">
      <p class="eyebrow">Open to everyone</p>
      <h1>Verify a permit</h1>
      <p class="sub">Check that a permit is genuine and still in force. The verification code is
         printed on the permit, next to the QR square.</p>
      <div class="hero-find" style="border-top:0;padding-top:0;margin-top:1.2rem">
        <form method="get" action="<?= e(url('/verify')) ?>">
          <div class="fill">
            <label for="code" class="sr-only">Verification code</label>
            <input id="code" name="code" type="text" value="<?= e($code) ?>"
                   placeholder="A1B2C3D4E5F6" maxlength="12" autocomplete="off" autofocus>
          </div>
          <div style="align-self:flex-end"><button class="btn ghost" type="submit">Verify</button></div>
        </form>
      </div>
    </div>
  </div>
</section>

<div class="public-main">
  <?php if ($malformed): ?>
    <div class="card"><div class="empty">
      A verification code is exactly 12 characters, digits and the letters A to F — for example
      <code>A1B2C3D4E5F6</code>.
    </div></div>
  <?php elseif ($notFound): ?>
    <div class="card"><div class="empty">
      No permit carries the code <code><?= e($code) ?></code>. If it was copied from a document,
      check it character by character.
    </div></div>
  <?php elseif ($permit): ?>
    <div class="narrow wide">
      <div class="card">
        <div class="row" style="margin-bottom:1rem">
          <h2 style="margin:0">Permit found</h2>
          <span class="spacer"></span>
          <?php if ((int) $permit['is_revoked'] === 1): ?>
            <span class="chip bad">Revoked</span>
          <?php elseif ($valid): ?>
            <span class="chip ok">Active</span>
          <?php else: ?>
            <span class="chip muted">Expired</span>
          <?php endif; ?>
        </div>
        <dl class="kv" style="grid-template-columns:10rem 1fr">
          <dt>Permit number</dt><dd class="ref"><?= e($permit['permit_no']) ?></dd>
          <dt>Permit</dt><dd><?= e($permit['permit_name']) ?></dd>
          <dt>Issued to</dt><dd><?= e($permit['trade_name'] ?? 'Individual permit holder') ?></dd>
          <dt>Place of business</dt><dd><?= e(trim(($permit['city_municipality'] ?? '') . ', ' . ($permit['province'] ?? ''), ', ')) ?: '—' ?></dd>
          <dt>Issued on</dt><dd><?= e(shortDate($permit['issued_on'])) ?></dd>
          <dt>Valid</dt><dd><?= e(shortDate($permit['valid_from'])) ?> to <?= e(shortDate($permit['valid_until'])) ?></dd>
        </dl>
        <?php if ((int) $permit['is_revoked'] === 1): ?>
          <p class="note warn" style="margin-top:1rem">This permit has been revoked and may not be relied on.</p>
        <?php elseif (!$valid): ?>
          <p class="note warn" style="margin-top:1rem">This permit was genuine but its validity has lapsed.</p>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <div class="card"><div class="empty">Enter a verification code above.</div></div>
  <?php endif; ?>
</div>
