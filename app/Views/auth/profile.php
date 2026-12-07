<?php
/**
 * Applicant profile. Creates the `applicants` row that filing requires —
 * registration alone cannot, because this table has NOT NULL columns a signup
 * form has no business asking for.
 *
 * @var ?array $profile         existing row, or null on first completion
 * @var array  $user            the signed-in user
 * @var array  $cities          ReferenceRepo::cities()
 * @var array  $barangaysByCity ReferenceRepo::barangaysByCity()
 */
$isNew = $profile === null;
$v = static function (string $key, $fallback = '') use ($profile) {
    $old = old($key);
    if ($old !== '') {
        return $old;
    }
    return $profile[$key] ?? $fallback;
};
$currentBrgy = (string) $v('psgc_brgy_code');
$currentCity = '';
if ($currentBrgy !== '') {
    foreach ($barangaysByCity as $muncity => $list) {
        foreach ($list as [$code, $name]) {
            if ($code === $currentBrgy) { $currentCity = (string) $muncity; break 2; }
        }
    }
}
?>
<div class="public-main">
  <div class="narrow wide">
    <div class="auth-card">
      <h1><?= $isNew ? 'Complete your applicant profile' : 'Your applicant profile' ?></h1>
      <p class="lede">
        <?php if ($isNew): ?>
          One more step before you can file. These details appear on the permits issued to you,
          so they must match your valid identification. You only enter them once.
        <?php else: ?>
          Keep this current — it is what appears on permits issued to you.
        <?php endif; ?>
      </p>

      <form method="post" action="<?= e(url('/my/profile')) ?>" autocomplete="on">
        <?= csrf() ?>

        <fieldset>
          <legend>Name</legend>
          <div class="field-row">
            <div class="field<?= errorFor('last_name') ? ' bad' : '' ?>">
              <label for="last_name">Last name</label>
              <input id="last_name" name="last_name" type="text" maxlength="80" required
                     value="<?= e($v('last_name')) ?>" autocomplete="family-name">
              <?php if ($m = errorFor('last_name')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field<?= errorFor('first_name') ? ' bad' : '' ?>">
              <label for="first_name">First name</label>
              <input id="first_name" name="first_name" type="text" maxlength="80" required
                     value="<?= e($v('first_name')) ?>" autocomplete="given-name">
              <?php if ($m = errorFor('first_name')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
          </div>
          <div class="field-row">
            <div class="field">
              <label for="middle_name">Middle name <span class="muted-text">(optional)</span></label>
              <input id="middle_name" name="middle_name" type="text" maxlength="80"
                     value="<?= e($v('middle_name')) ?>" autocomplete="additional-name">
            </div>
            <div class="field">
              <label for="suffix">Suffix <span class="muted-text">(optional)</span></label>
              <select id="suffix" name="suffix">
                <option value="">None</option>
                <?php foreach (['Jr.', 'Sr.', 'II', 'III', 'IV'] as $s): ?>
                  <option value="<?= e($s) ?>"<?= $v('suffix') === $s ? ' selected' : '' ?>><?= e($s) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </fieldset>

        <fieldset>
          <legend>Personal details</legend>
          <div class="field-row three">
            <div class="field<?= errorFor('sex') ? ' bad' : '' ?>">
              <label for="sex">Sex</label>
              <select id="sex" name="sex" required>
                <option value="">Choose…</option>
                <option value="M"<?= $v('sex') === 'M' ? ' selected' : '' ?>>Male</option>
                <option value="F"<?= $v('sex') === 'F' ? ' selected' : '' ?>>Female</option>
              </select>
              <?php if ($m = errorFor('sex')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field<?= errorFor('birth_date') ? ' bad' : '' ?>">
              <label for="birth_date">Date of birth</label>
              <input id="birth_date" name="birth_date" type="date" required
                     value="<?= e($v('birth_date')) ?>" max="<?= e(date('Y-m-d')) ?>">
              <?php if ($m = errorFor('birth_date')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field<?= errorFor('civil_status') ? ' bad' : '' ?>">
              <label for="civil_status">Civil status</label>
              <select id="civil_status" name="civil_status" required>
                <option value="">Choose…</option>
                <?php foreach (['single' => 'Single', 'married' => 'Married',
                                'widowed' => 'Widowed', 'separated' => 'Separated'] as $k => $label): ?>
                  <option value="<?= e($k) ?>"<?= $v('civil_status') === $k ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if ($m = errorFor('civil_status')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
          </div>

          <div class="field-row three">
            <div class="field<?= errorFor('mobile_no') ? ' bad' : '' ?>">
              <label for="mobile_no">Mobile number</label>
              <input id="mobile_no" name="mobile_no" type="tel" required
                     value="<?= e($v('mobile_no', $user['mobile_no'] ?? '')) ?>" placeholder="09171234567">
              <?php if ($m = errorFor('mobile_no')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field<?= errorFor('email') ? ' bad' : '' ?>">
              <label for="email">Contact email</label>
              <input id="email" name="email" type="email" maxlength="190"
                     value="<?= e($v('email', $user['email'] ?? '')) ?>">
              <?php if ($m = errorFor('email')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
            <div class="field<?= errorFor('tin') ? ' bad' : '' ?>">
              <label for="tin">TIN <span class="muted-text">(optional)</span></label>
              <input id="tin" name="tin" type="text" value="<?= e($v('tin')) ?>" placeholder="123456789">
              <div class="hint">9 or 12 digits.</div>
              <?php if ($m = errorFor('tin')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
          </div>
        </fieldset>

        <fieldset>
          <legend>Address</legend>
          <div class="field-row">
            <div class="field">
              <label for="psgc_muncity_code">City or municipality</label>
              <select id="psgc_muncity_code" name="psgc_muncity_code" required>
                <option value="">Choose…</option>
                <?php foreach ($cities as $c): ?>
                  <option value="<?= e($c['psgc_muncity_code']) ?>"<?= $currentCity === $c['psgc_muncity_code'] ? ' selected' : '' ?>>
                    <?= e($c['city_municipality']) ?>, <?= e($c['province']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field<?= errorFor('psgc_brgy_code') ? ' bad' : '' ?>">
              <label for="psgc_brgy_code">Barangay</label>
              <select id="psgc_brgy_code" name="psgc_brgy_code" required>
                <option value="">Choose a city first…</option>
              </select>
              <?php if ($m = errorFor('psgc_brgy_code')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
            </div>
          </div>
          <div class="field<?= errorFor('street_address') ? ' bad' : '' ?>">
            <label for="street_address">House number and street</label>
            <input id="street_address" name="street_address" type="text" maxlength="200" required
                   value="<?= e($v('street_address')) ?>" autocomplete="street-address">
            <?php if ($m = errorFor('street_address')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
          </div>
        </fieldset>

        <div class="actions">
          <button class="btn" type="submit"><?= $isNew ? 'Save and continue' : 'Save changes' ?></button>
          <?php if (!$isNew): ?>
            <a class="btn ghost" href="<?= e(url('/my/applications')) ?>">Back to my applications</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// The barangay list follows the chosen city. Inlined because the whole region
// is only 1,311 rows, which keeps the form working without an API call.
const BARANGAYS = <?= json_encode($barangaysByCity, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const SELECTED_BRGY = <?= json_encode($currentBrgy, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const cityEl = document.getElementById('psgc_muncity_code');
const brgyEl = document.getElementById('psgc_brgy_code');

function fillBarangays(selected) {
  const list = BARANGAYS[cityEl.value] || [];
  brgyEl.innerHTML = '<option value="">Choose…</option>' +
    list.map(([code, name]) =>
      `<option value="${code}"${code === selected ? ' selected' : ''}>${name}</option>`).join('');
}
cityEl.addEventListener('change', () => fillBarangays(''));
if (cityEl.value) { fillBarangays(SELECTED_BRGY); }
</script>
