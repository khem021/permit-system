<?php /** @var array $types */ ?>
<div class="public-main">
  <nav class="crumbs"><a href="<?= e(url('/')) ?>">Home</a><span class="sep">/</span>Permits</nav>

  <div class="doc-head">
    <h1>Permits and requirements</h1>
    <p class="basis">Every permit this city issues, with the documents it asks for, the offices
       that review it, and the fees it attracts. Nothing here requires an account.</p>
  </div>

  <div class="permit-grid">
    <?php foreach ($types as $t): $slug = strtolower((string) $t['code']); ?>
      <article class="permit-card">
        <span class="code"><?= e($t['code']) ?></span>
        <h3><a href="<?= e(url('/permits/' . $slug)) ?>"><?= e($t['name']) ?></a></h3>
        <?php if ($t['legal_basis']): ?><p class="basis"><?= e($t['legal_basis']) ?></p><?php endif; ?>
        <dl class="facts">
          <dt>Valid for</dt><dd><?= (int) $t['validity_months'] ?> months</dd>
          <dt>Charter period</dt><dd><?= (int) $t['prescribed_days'] ?> working days</dd>
          <dt>Requirements</dt><dd><?= (int) $t['doc_count'] ?> documents</dd>
          <dt>Review path</dt><dd><?= (int) $t['route_count'] ?> offices</dd>
          <dt>Fee items</dt><dd><?= (int) $t['fee_count'] ?></dd>
        </dl>
        <div class="row" style="margin-top:.6rem">
          <?php if ((int) $t['requires_inspection'] === 1): ?><span class="chip warn">Inspection required</span><?php endif; ?>
          <?php if ((int) $t['renewable'] === 1): ?><span class="chip ok">Renewable</span><?php endif; ?>
        </div>
        <div class="foot">
          <a class="btn ghost small" href="<?= e(url('/permits/' . $slug)) ?>">Requirements &amp; fees</a>
        </div>
      </article>
    <?php endforeach; ?>
  </div>

  <div style="margin-top:2rem"><?php require __DIR__ . '/../partials/guest_cta.php'; ?></div>
</div>
