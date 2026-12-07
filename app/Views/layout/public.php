<?php
/**
 * Public shell. Serves guests and signed-in users alike; only the call to
 * action changes, so the site does not change identity after sign-in.
 *
 * @var string $content
 * @var string $title
 */
$u    = user();
$path = '/' . trim((string) ($navPath ?? ''), '/');
$is = static function (string $prefix) use ($path): string {
    if ($prefix === '/') {
        return $path === '/' ? ' class="active"' : '';
    }
    return strpos($path, $prefix) === 0 ? ' class="active"' : '';
};
$lgu = (string) \App\Core\Config::get('app.lgu_name');
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Home') . ' — ' . \App\Core\Config::get('app.name')) ?></title>
<meta name="description" content="<?= e('Apply for and track business, building, sanitary, occupational and zoning permits online with ' . $lgu . '.') ?>">
<link rel="stylesheet" href="<?= e(url('/assets/app.css')) ?>">
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">
  <div class="wrap">
    <a class="site-brand" href="<?= e(url('/')) ?>">
      <span class="seal" aria-hidden="true">LGU</span>
      <span>
        <span class="lgu"><?= e($lgu) ?></span>
        <span class="unit">Permits &amp; Licensing</span>
      </span>
    </a>

    <nav class="site-nav" aria-label="Main">
      <a href="<?= e(url('/permits')) ?>"<?= $is('/permits') ?>>Permits</a>
      <a href="<?= e(url('/fees')) ?>"<?= $is('/fees') ?>>Fees</a>
      <a href="<?= e(url('/track')) ?>"<?= $is('/track') ?>>Track</a>
      <a href="<?= e(url('/verify')) ?>"<?= $is('/verify') ?>>Verify</a>
      <a href="<?= e(url('/about')) ?>"<?= $is('/about') ?>>About</a>

      <?php if ($u === null): ?>
        <a class="btn ghost small" href="<?= e(url('/login')) ?>">Sign in</a>
        <a class="btn on-dark small" href="<?= e(url('/register')) ?>">Register</a>
      <?php elseif ($u['role_code'] === 'APPLICANT'): ?>
        <a href="<?= e(url('/my/applications')) ?>"<?= $is('/my/applications') ?>>My applications</a>
      <?php else: ?>
        <a href="<?= e(url(\App\Core\Auth::home())) ?>">Staff workspace</a>
      <?php endif; ?>
    </nav>

    <?php if ($u !== null): ?>
      <div class="site-user">
        <b><?= e($u['full_name']) ?></b>
        <?= e($u['role_name']) ?><?= $u['office_code'] ? ' · ' . e($u['office_code']) : '' ?>
      </div>
      <form method="post" action="<?= e(url('/logout')) ?>"><?= csrf() ?><button class="btn outline-dark small" type="submit">Sign out</button></form>
    <?php endif; ?>
  </div>
</header>

<?php if (($hero ?? '') !== ''): ?><?= $hero ?><?php endif; ?>

<main id="main" class="public-shell">
  <?php $flashes = $GLOBALS['__flash'] ?? []; ?>
  <?php if ($flashes !== []): ?>
    <div class="public-main" style="padding-bottom:0">
      <?php foreach ($flashes as $flash): ?>
        <div class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?= $content ?>
</main>

<footer class="site-footer">
  <div class="wrap">
    <div class="cols">
      <div class="about">
        <h4><?= e($lgu) ?></h4>
        <p>The online permit and licensing service of <?= e($lgu) ?>. File an application, upload your requirements, pay the assessed fees and claim your permit.</p>
        <p>Processing periods follow the Citizen's Charter under RA 11032, the Ease of Doing Business and Efficient Government Service Delivery Act.</p>
      </div>
      <div>
        <h4>Permits</h4>
        <ul>
          <?php foreach (($footerTypes ?? []) as $t): ?>
            <li><a href="<?= e(url('/permits/' . strtolower($t['code']))) ?>"><?= e($t['name']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div>
        <h4>Services</h4>
        <ul>
          <li><a href="<?= e(url('/permits')) ?>">Requirements</a></li>
          <li><a href="<?= e(url('/fees')) ?>">Schedule of fees</a></li>
          <li><a href="<?= e(url('/fees/calculator')) ?>">Fee calculator</a></li>
          <li><a href="<?= e(url('/track')) ?>">Track an application</a></li>
          <li><a href="<?= e(url('/verify')) ?>">Verify a permit</a></li>
        </ul>
      </div>
      <div>
        <h4>Offices</h4>
        <ul>
          <?php foreach (($footerOffices ?? []) as $o): ?>
            <li><?= e($o['code']) ?> — <?= e($o['name']) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
    <div class="legal">
      <span>&copy; <?= date('Y') ?> <?= e($lgu) ?>. All rights reserved.</span>
      <span class="spacer"><a href="<?= e(url('/about')) ?>">Citizen's Charter</a></span>
    </div>
  </div>
</footer>
</body>
</html>
