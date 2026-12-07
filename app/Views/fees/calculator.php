<?php
/**
 * Public fee estimator. A GET round-trip, so results stay bookmarkable and a
 * guest never meets an expired CSRF token. The arithmetic is
 * App\Services\Assessment::compute() — the same function the cashier's real
 * assessment uses, so the estimate cannot drift from the official figure.
 *
 * @var array  $types
 * @var ?array $type    chosen permit type, or null
 * @var array  $inputs  raw submitted values, for redisplay
 * @var array  $errors  field => message
 * @var ?array $result  ['items' => [...], 'total' => float]
 */
$sel      = $type !== null ? (int) $type['permit_type_id'] : 0;
$code     = $type !== null ? (string) $type['code'] : '';
$wantsArea    = in_array($code, ['BLDG'], true);
$wantsWorkers = in_array($code, ['BP', 'SAN'], true);
$wantsBase    = in_array($code, ['BP'], true);
?>
<div class="public-main">
  <nav class="crumbs">
    <a href="<?= e(url('/')) ?>">Home</a><span class="sep">/</span>
    <a href="<?= e(url('/fees')) ?>">Fees</a><span class="sep">/</span>Calculator
  </nav>

  <div class="doc-head">
    <h1>Fee calculator</h1>
    <p class="basis">An estimate of what a permit will cost, computed from the published schedule.
       No account needed, and nothing you type here is saved.</p>
  </div>

  <div class="calc">
    <form method="get" action="<?= e(url('/fees/calculator')) ?>" class="card">
      <h2>Your details</h2>

      <div class="field">
        <label for="permit_type_id">Permit type</label>
        <select id="permit_type_id" name="permit_type_id" onchange="this.form.submit()">
          <option value="">Choose a permit…</option>
          <?php foreach ($types as $t): ?>
            <option value="<?= (int) $t['permit_type_id'] ?>"<?= $sel === (int) $t['permit_type_id'] ? ' selected' : '' ?>>
              <?= e($t['code']) ?> — <?= e($t['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div class="hint">Changing this reloads the form with the fields that permit needs.</div>
      </div>

      <?php if ($type !== null): ?>
        <?php if ($wantsBase): ?>
          <div class="field">
            <label for="basis">Charge the business tax on</label>
            <select id="basis" name="basis">
              <option value="gross"<?= $inputs['basis'] === 'gross' ? ' selected' : '' ?>>Gross receipts last year (renewal)</option>
              <option value="capital"<?= $inputs['basis'] === 'capital' ? ' selected' : '' ?>>Capital investment (new business)</option>
            </select>
          </div>
          <div class="field<?= isset($errors['amount']) ? ' bad' : '' ?>">
            <label for="amount">Amount in pesos</label>
            <input id="amount" name="amount" type="text" inputmode="decimal"
                   value="<?= e($inputs['amount']) ?>" placeholder="500000">
            <?php if (isset($errors['amount'])): ?><div class="err"><?= e($errors['amount']) ?></div><?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($wantsWorkers): ?>
          <div class="field<?= isset($errors['workers']) ? ' bad' : '' ?>">
            <label for="workers">Number of workers</label>
            <input id="workers" name="workers" type="text" inputmode="numeric"
                   value="<?= e($inputs['workers']) ?>" placeholder="5">
            <?php if (isset($errors['workers'])): ?><div class="err"><?= e($errors['workers']) ?></div><?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($wantsArea): ?>
          <div class="field<?= isset($errors['floor_area']) ? ' bad' : '' ?>">
            <label for="floor_area">Total floor area in square metres</label>
            <input id="floor_area" name="floor_area" type="text" inputmode="decimal"
                   value="<?= e($inputs['floor_area']) ?>" placeholder="120">
            <?php if (isset($errors['floor_area'])): ?><div class="err"><?= e($errors['floor_area']) ?></div><?php endif; ?>
          </div>
        <?php endif; ?>

        <div class="actions"><button class="btn" type="submit">Compute</button>
          <a class="btn ghost" href="<?= e(url('/fees/calculator')) ?>">Reset</a></div>
      <?php endif; ?>
    </form>

    <div>
      <?php if ($type === null): ?>
        <div class="card"><div class="empty">Choose a permit type to see what it would cost.</div></div>
      <?php elseif ($result === null): ?>
        <div class="card"><div class="empty">Fill in the fields and choose Compute.</div></div>
      <?php else: ?>
        <div class="card">
          <h2>Estimated fees — <?= e($type['name']) ?></h2>
          <div class="table-scroll">
            <table>
              <thead><tr><th>Fee</th><th class="num">Amount</th></tr></thead>
              <tbody>
              <?php foreach ($result['items'] as $item): ?>
                <tr>
                  <td><?= e($item['description']) ?></td>
                  <td class="num"><?= e(peso($item['amount'])) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="total-row">
            <span class="l">Estimated total</span>
            <span class="v"><?= e(peso($result['total'])) ?></span>
          </div>
          <p class="note warn" style="margin-top:1rem">
            This is an estimate only. Your official assessment is computed by the City Treasurer's
            Office from the declaration you file and the documents you submit, and may differ.
          </p>
        </div>
        <?php require __DIR__ . '/../partials/guest_cta.php'; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
