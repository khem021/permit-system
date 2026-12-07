<?php /** @var array $timeline */ ?>
<?php if ($timeline === []): ?>
  <div class="empty">Nothing recorded yet.</div>
<?php else: ?>
  <ul class="timeline">
    <?php foreach ($timeline as $step): ?>
      <li class="<?= e($step['actor_kind']) ?>">
        <div class="when"><?= e(longDate($step['acted_at'])) ?></div>
        <div class="what"><?= e(statusLabel($step['action'])) ?>
          <span class="chip <?= e(statusClass($step['to_status'])) ?>"><?= e(statusLabel($step['to_status'])) ?></span>
        </div>
        <div class="who">
          <?php if ($step['office_name']): ?><?= e($step['office_name']) ?><?php endif; ?>
          <?php if (!empty($step['acted_by_name'])): ?> · <?= e($step['acted_by_name']) ?><?php endif; ?>
          <?php if ($step['actor_kind'] === 'applicant'): ?>Applicant<?php endif; ?>
          <?php if ($step['actor_kind'] === 'system'): ?>System<?php endif; ?>
        </div>
        <?php if (!empty($step['remarks'])): ?>
          <div class="remarks"><?= e($step['remarks']) ?></div>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
