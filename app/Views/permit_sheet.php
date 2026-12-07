<?php
/**
 * The permit as issued, laid out for printing.
 *
 * The QR square is a convenience; the verification code beneath it is the
 * authoritative token and is printed in full, so the document still works if
 * the QR cannot be generated or scanned.
 *
 * @var array   $permit  PermitRepo::sheetFor()
 * @var string  $verifyUrl
 * @var ?string $qr      inline SVG, or null when it could not be produced
 */
$lgu     = (string) \App\Core\Config::get('app.lgu_name');
$revoked = (int) $permit['is_revoked'] === 1;
$expired = $permit['valid_until'] < date('Y-m-d');
?>
<div class="permit-sheet">
  <div class="head">
    <div class="rep">Republic of the Philippines</div>
    <div class="lgu"><?= e($lgu) ?></div>
    <div class="rep">Business Permits and Licensing Office</div>
    <h1><?= e(strtoupper((string) $permit['permit_name'])) ?></h1>
  </div>

  <?php if ($revoked): ?>
    <div class="note warn" style="margin-bottom:1rem"><b>This permit has been revoked.</b></div>
  <?php elseif ($expired): ?>
    <div class="note warn" style="margin-bottom:1rem"><b>This permit has expired.</b> It lapsed on <?= e(shortDate($permit['valid_until'])) ?>.</div>
  <?php endif; ?>

  <dl class="kv" style="grid-template-columns:12rem 1fr;row-gap:.55rem">
    <dt>Permit number</dt><dd class="ref"><b><?= e($permit['permit_no']) ?></b></dd>
    <dt>Reference</dt><dd class="ref"><?= e($permit['reference_no']) ?></dd>
    <dt>Issued to</dt><dd><?= e($permit['holder_name']) ?></dd>
    <?php if ($permit['trade_name']): ?>
      <dt>Business name</dt><dd><b><?= e($permit['trade_name']) ?></b></dd>
      <dt>Place of business</dt>
      <dd><?= e(trim(($permit['business_street'] ?? '') . ', ' . ($permit['business_barangay'] ?? '') . ', ' . ($permit['business_city'] ?? ''), ', ')) ?></dd>
    <?php else: ?>
      <dt>Address</dt>
      <dd><?= e(trim(($permit['holder_barangay'] ?? '') . ', ' . ($permit['holder_city'] ?? ''), ', ')) ?></dd>
    <?php endif; ?>
    <dt>Kind</dt><dd><?= e(ucfirst((string) $permit['application_kind'])) ?></dd>
    <dt>Issued on</dt><dd><?= e(shortDate($permit['issued_on'])) ?></dd>
    <dt>Valid from</dt><dd><?= e(shortDate($permit['valid_from'])) ?></dd>
    <dt>Valid until</dt><dd><b><?= e(shortDate($permit['valid_until'])) ?></b></dd>
    <?php if ($permit['legal_basis']): ?>
      <dt>Issued under</dt><dd><?= e($permit['legal_basis']) ?></dd>
    <?php endif; ?>
  </dl>

  <div class="verify">
    <?php if ($qr !== null): ?>
      <div class="qr"><?= $qr ?></div>
    <?php endif; ?>
    <div>
      <div class="muted-text" style="font-size:.78rem;text-transform:uppercase;letter-spacing:.09em">Verification code</div>
      <div class="code"><?= e(chunk_split((string) $permit['verification_code'], 4, ' ')) ?></div>
      <div style="font-size:.82rem;margin-top:.3rem">
        Confirm this permit at <b><?= e($verifyUrl) ?></b>
      </div>
      <div class="muted-text" style="font-size:.78rem;margin-top:.3rem">
        This permit must be displayed at the place of business. Processing followed the
        Citizen's Charter under RA 11032.
      </div>
    </div>
  </div>
</div>
