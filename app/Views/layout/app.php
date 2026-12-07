<?php
/** @var string $content */
$u = user();
$path = $_SERVER['REQUEST_URI'] ?? '';
$is = static function (string $needle) use ($path): string {
    return strpos($path, $needle) !== false ? ' class="active"' : '';
};
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Home') . ' — ' . \App\Core\Config::get('app.name')) ?></title>
<link rel="stylesheet" href="<?= e(url('/assets/app.css')) ?>">
</head>
<body>
<header class="masthead">
  <div class="wrap">
    <a class="brand" href="<?= e(url($u ? \App\Core\Auth::home() : '/')) ?>">
      <strong><?= e(\App\Core\Config::get('app.lgu_name')) ?></strong>
      <span>Permits &amp; Licensing</span>
    </a>
    <nav>
      <a href="<?= e(url('/track')) ?>"<?= $is('/track') ?>>Track</a>
      <a href="<?= e(url('/verify')) ?>"<?= $is('/verify') ?>>Verify a permit</a>
      <?php if ($u && $u['role_code'] === 'APPLICANT'): ?>
        <a href="<?= e(url('/my/applications')) ?>"<?= $is('/my/applications') ?>>My applications</a>
        <a href="<?= e(url('/my/applications/new')) ?>">File new</a>
      <?php elseif ($u): ?>
        <a href="<?= e(url('/dashboard')) ?>"<?= $is('/dashboard') ?>>Dashboard</a>
        <?php if ($u['role_code'] === 'ADMIN'): ?>
          <a href="<?= e(url('/admin/permit-types')) ?>"<?= $is('/admin/permit-types') ?>>Permit types</a>
          <a href="<?= e(url('/admin/users')) ?>"<?= $is('/admin/users') ?>>Staff</a>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($u): ?>
        <span class="whoami"><b><?= e($u['full_name']) ?></b><?= e($u['role_name']) ?><?= $u['office_code'] ? ' · ' . e($u['office_code']) : '' ?></span>
        <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf() ?><button class="btn ghost small" type="submit">Sign out</button></form>
      <?php else: ?>
        <a class="btn ghost small" href="<?= e(url('/login')) ?>">Sign in</a>
      <?php endif; ?>
    </nav>
  </div>
</header>

<main>
  <?php foreach ($GLOBALS['__flash'] ?? [] as $flash): ?>
    <div class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
  <?php endforeach; ?>
  <?= $content ?>
</main>

<footer class="site">
  <div class="wrap">
    <span>&copy; <?= date('Y') ?> <?= e(\App\Core\Config::get('app.lgu_name')) ?>. Processing periods follow RA 11032.</span>
    <span style="margin-left:auto"><a href="<?= e(url('/track')) ?>">Track an application</a> · <a href="<?= e(url('/verify')) ?>">Verify a permit</a></span>
  </div>
</footer>
</body>
</html>
