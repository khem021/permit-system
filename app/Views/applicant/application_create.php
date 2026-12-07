<?php /** @var array $types @var array $businesses @var array $cities @var array $psic */ ?>
<div class="page-head">
  <div>
    <h1>File an application</h1>
    <p>Pick the permit, say whether it is new or a renewal, and name the establishment. You will upload the documents on the next screen, then submit.</p>
  </div>
</div>

<form method="post" action="<?= e(url('/my/applications')) ?>">
  <?= csrf() ?>
  <div class="grid two">
    <div>
      <div class="card">
        <h2>Permit</h2>
        <div class="field<?= errorFor('permit_type_id') ? ' bad' : '' ?>">
          <label for="permit_type_id">Permit type</label>
          <select id="permit_type_id" name="permit_type_id" required>
            <option value="">Choose…</option>
            <?php foreach ($types as $t): ?>
              <option value="<?= (int) $t['permit_type_id'] ?>"
                      data-code="<?= e($t['code']) ?>"
                      data-renewable="<?= (int) $t['renewable'] ?>"
                      <?= old('permit_type_id') === (string) $t['permit_type_id'] ? ' selected' : '' ?>>
                <?= e($t['name']) ?> — <?= (int) $t['prescribed_days'] ?> working days
              </option>
            <?php endforeach; ?>
          </select>
          <?php if ($m = errorFor('permit_type_id')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
        </div>
        <div class="field<?= errorFor('application_kind') ? ' bad' : '' ?>">
          <label for="application_kind">New or renewal</label>
          <select id="application_kind" name="application_kind">
            <option value="new"<?= old('application_kind') === 'new' ? ' selected' : '' ?>>New application</option>
            <option value="renewal"<?= old('application_kind') === 'renewal' ? ' selected' : '' ?>>Renewal of an existing permit</option>
          </select>
          <div class="hint">A renewal copies forward the business you already registered and links to last year's permit.</div>
          <?php if ($m = errorFor('application_kind')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
        </div>
      </div>

      <div class="card" id="establishment">
        <h2>Establishment</h2>
        <p class="lede" style="font-size:.84rem;margin-top:-.3rem">Required for business and sanitary permits. Occupational, building, zoning and special permits are filed in your own name.</p>

        <?php if ($businesses !== []): ?>
          <label class="check"><input type="radio" name="business_mode" value="existing" checked> Use a business I already registered</label>
          <div class="field<?= errorFor('business_id') ? ' bad' : '' ?>" style="margin:.4rem 0 1rem 1.4rem">
            <select name="business_id">
              <option value="">Choose…</option>
              <?php foreach ($businesses as $b): ?>
                <option value="<?= (int) $b['business_id'] ?>"<?= old('business_id') === (string) $b['business_id'] ? ' selected' : '' ?>>
                  <?= e($b['trade_name']) ?> — <?= e($b['barangay'] ?? '') ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if ($m = errorFor('business_id')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
          </div>
          <label class="check"><input type="radio" name="business_mode" value="new"> Register a new business</label>
        <?php else: ?>
          <input type="hidden" name="business_mode" value="new">
          <p class="note">You have no registered business yet, so enter it below.</p>
        <?php endif; ?>

        <fieldset style="margin-top:.8rem">
          <legend>Business details</legend>
          <div class="field<?= errorFor('trade_name') ? ' bad' : '' ?>">
            <label for="trade_name">Business or trade name</label>
            <input id="trade_name" name="trade_name" value="<?= e(old('trade_name')) ?>">
            <?php if ($m = errorFor('trade_name')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="inline">
            <div class="field<?= errorFor('registration_type') ? ' bad' : '' ?>" style="flex:1">
              <label for="registration_type">Registration</label>
              <select id="registration_type" name="registration_type">
                <option value="sole_proprietorship">Sole proprietorship (DTI)</option>
                <option value="partnership">Partnership (SEC)</option>
                <option value="corporation">Corporation (SEC)</option>
                <option value="cooperative">Cooperative (CDA)</option>
              </select>
            </div>
            <div class="field" style="flex:1">
              <label for="registration_no">Registration number</label>
              <input id="registration_no" name="registration_no" value="<?= e(old('registration_no')) ?>" placeholder="DTI-1234567">
            </div>
          </div>
          <div class="field<?= errorFor('psic_code') ? ' bad' : '' ?>">
            <label for="psic_code">Line of business (PSIC 2019)</label>
            <select id="psic_code" name="psic_code">
              <option value="">Choose…</option>
              <?php $section = null; foreach ($psic as $p):
                if ($p['section'] !== $section) { if ($section !== null) echo '</optgroup>'; $section = $p['section']; echo '<optgroup label="' . e($section) . '">'; } ?>
                <option value="<?= e($p['psic_code']) ?>"<?= old('psic_code') === $p['psic_code'] ? ' selected' : '' ?>><?= e($p['psic_code']) ?> — <?= e($p['description']) ?></option>
              <?php endforeach; if ($section !== null) echo '</optgroup>'; ?>
            </select>
            <?php if ($m = errorFor('psic_code')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="inline">
            <div class="field<?= errorFor('psgc_brgy_code') ? ' bad' : '' ?>" style="flex:1.4">
              <label for="city">City or municipality</label>
              <select id="city">
                <option value="">Choose…</option>
                <?php foreach ($cities as $c): ?>
                  <option value="<?= e($c['psgc_muncity_code']) ?>"><?= e($c['city_municipality']) ?>, <?= e($c['province']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field<?= errorFor('psgc_brgy_code') ? ' bad' : '' ?>" style="flex:1">
              <label for="psgc_brgy_code">Barangay</label>
              <select id="psgc_brgy_code" name="psgc_brgy_code"><option value="">Choose a city first…</option></select>
              <?php if ($m = errorFor('psgc_brgy_code')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
          </div>
          <div class="field<?= errorFor('street_address') ? ' bad' : '' ?>">
            <label for="street_address">Street address</label>
            <input id="street_address" name="street_address" value="<?= e(old('street_address')) ?>" placeholder="123 Rizal Street">
            <?php if ($m = errorFor('street_address')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="inline">
            <div class="field<?= errorFor('capitalization') ? ' bad' : '' ?>" style="flex:1">
              <label for="capitalization">Capital investment</label>
              <input id="capitalization" name="capitalization" type="number" step="0.01" min="0" value="<?= e(old('capitalization')) ?>">
              <?php if ($m = errorFor('capitalization')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field<?= errorFor('no_of_workers') ? ' bad' : '' ?>" style="width:9rem">
              <label for="no_of_workers">Workers</label>
              <input id="no_of_workers" name="no_of_workers" type="number" min="1" value="<?= e(old('no_of_workers', '1')) ?>">
              <?php if ($m = errorFor('no_of_workers')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field" style="width:10rem">
              <label for="floor_area_sqm">Floor area (sqm)</label>
              <input id="floor_area_sqm" name="floor_area_sqm" type="number" step="0.01" min="0" value="<?= e(old('floor_area_sqm')) ?>">
            </div>
          </div>
        </fieldset>

        <div class="field<?= errorFor('declared_gross_receipts') ? ' bad' : '' ?>">
          <label for="declared_gross_receipts">Gross receipts for the preceding year (renewals)</label>
          <input id="declared_gross_receipts" name="declared_gross_receipts" type="number" step="0.01" min="0" value="<?= e(old('declared_gross_receipts')) ?>">
          <div class="hint">The local business tax is graduated on this figure (RA 7160 s.143). New filings are taxed on capital investment instead.</div>
          <?php if ($m = errorFor('declared_gross_receipts')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
        </div>
      </div>
    </div>

    <div>
      <div class="card">
        <h2>What happens next</h2>
        <ol style="padding-left:1.1rem;font-size:.88rem;color:var(--ink-soft)">
          <li>A draft is created with its reference number.</li>
          <li>You upload the checklist documents.</li>
          <li>You submit; the receiving office checks completeness.</li>
          <li>Each office acts in turn — you can watch every step.</li>
          <li>You pay the assessment, then the permit is released.</li>
        </ol>
        <p class="note" style="margin-top:.6rem">Nothing is filed with an office until you press submit, so a draft can be corrected freely.</p>
        <div class="actions" style="margin-top:1rem">
          <button class="btn" type="submit">Create draft</button>
          <a class="btn ghost" href="<?= e(url('/my/applications')) ?>">Cancel</a>
        </div>
      </div>
    </div>
  </div>
</form>

<script>
// Barangay list follows the chosen city. Data is inlined because the list is
// small (1,311 rows for the whole region) and this keeps the form working
// without an API call.
const BARANGAYS = <?= json_encode($barangaysByCity, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const city = document.getElementById('city');
const brgy = document.getElementById('psgc_brgy_code');
city.addEventListener('change', () => {
  const list = BARANGAYS[city.value] || [];
  brgy.innerHTML = '<option value="">Choose…</option>' +
    list.map(([code, name]) => `<option value="${code}">${name}</option>`).join('');
});
</script>
