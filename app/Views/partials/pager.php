<?php /** @var App\Core\Paginator $pager */
$base = $base ?? '';
?>
<?php if ($pager->total > 0): ?>
<div class="pager">
  <span>Showing <?= $pager->from() ?>–<?= $pager->to() ?> of <?= number_format($pager->total) ?></span>
  <span class="spacer"></span>
  <?php if ($pager->page > 1): ?>
    <a class="btn ghost small" href="<?= e($base . ($base !== '' && strpos($base, '?') !== false ? '&' : '?') . 'page=' . ($pager->page - 1)) ?>">Previous</a>
  <?php endif; ?>
  <span>Page <?= $pager->page ?> of <?= $pager->pages ?></span>
  <?php if ($pager->page < $pager->pages): ?>
    <a class="btn ghost small" href="<?= e($base . ($base !== '' && strpos($base, '?') !== false ? '&' : '?') . 'page=' . ($pager->page + 1)) ?>">Next</a>
  <?php endif; ?>
</div>
<?php endif; ?>
