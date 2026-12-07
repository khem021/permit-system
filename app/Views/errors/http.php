<?php /** @var int $status */ ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="<?= e(url('/assets/app.css')) ?>">
</head>
<body>
<main>
  <div class="card" style="max-width:40rem;margin:3rem auto">
    <h1><?= (int) $status ?></h1>
    <p class="lede"><?= e($message) ?></p>
    <p class="actions"><a class="btn ghost" href="<?= e(url('/')) ?>">Back to the tracker</a></p>
  </div>
</main>
</body>
</html>
