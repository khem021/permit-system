<?php
/**
 * The apply call-to-action, adapted to who is looking.
 *
 * This is presentation only. The real gate is the route's role list in
 * config/routes.php: a guest who posts to an applicant route is stopped by
 * Auth::require() in the router, not by the absence of a button here.
 *
 * @var ?array $type  permit type row, when the CTA is on a permit page
 */
$ctaUser = user();
$ctaType = $type ?? null;
$newUrl  = '/my/applications/new' . ($ctaType ? '?type=' . (int) $ctaType['permit_type_id'] : '');
?>
<div class="guest-cta">
  <div class="body">
    <?php if ($ctaUser === null): ?>
      <h3>Ready to apply?</h3>
      <p>You can read everything on this page without an account. To file
         <?= $ctaType ? 'a ' . e($ctaType['name']) : 'an application' ?> you need to sign in,
         so that we can attach the application to you and you can track it.</p>
    <?php elseif ($ctaUser['role_code'] === 'APPLICANT'): ?>
      <h3>File this application</h3>
      <p>Have your requirements ready as PDF or photo files. You can save a draft and finish later.</p>
    <?php else: ?>
      <h3>Staff account</h3>
      <p>You are signed in as <?= e($ctaUser['role_name']) ?>. Applications are filed from an applicant account.</p>
    <?php endif; ?>
  </div>

  <div class="actions">
    <?php if ($ctaUser === null): ?>
      <a class="btn" href="<?= e(url('/register')) ?>">Create an account</a>
      <a class="btn ghost" href="<?= e(url('/login')) ?>">Sign in</a>
    <?php elseif ($ctaUser['role_code'] === 'APPLICANT'): ?>
      <a class="btn" href="<?= e(url($newUrl)) ?>">Start an application</a>
    <?php else: ?>
      <a class="btn ghost" href="<?= e(url(\App\Core\Auth::home())) ?>">Go to workspace</a>
    <?php endif; ?>
  </div>
</div>
