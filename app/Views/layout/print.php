<?php /** @var string $content */ ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Permit') . ' — ' . \App\Core\Config::get('app.name')) ?></title>
<link rel="stylesheet" href="<?= e(url('/assets/app.css')) ?>">
</head>
<body style="background:#eceeea">
<div style="max-width:60rem;margin:0 auto;padding:1.5rem 1.25rem">
  <div class="actions no-print" style="margin-bottom:1rem">
    <button class="btn" type="button" onclick="window.print()">Print or save as PDF</button>
    <a class="btn ghost" href="<?= e(url($backUrl ?? '/my/applications')) ?>">Back</a>
  </div>
  <?= $content ?>
</div>
<style>@media print { .no-print { display: none !important; } body { background: #fff; } }</style>
</body>
</html>
