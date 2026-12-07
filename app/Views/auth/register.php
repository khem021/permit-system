<div class="public-main">
  <div class="narrow">
    <div class="auth-card">
      <h1>Create an account</h1>
      <p class="lede">You need an account only to file and track an application. Browsing
         requirements, fees and the tracker stays open to everyone.</p>

      <form method="post" action="<?= e(url('/register')) ?>" autocomplete="on">
        <?= csrf() ?>

        <div class="field<?= errorFor('full_name') ? ' bad' : '' ?>">
          <label for="full_name">Full name</label>
          <input id="full_name" name="full_name" type="text" value="<?= e(old('full_name')) ?>"
                 maxlength="160" required autofocus autocomplete="name">
          <?php if ($m = errorFor('full_name')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
        </div>

        <div class="field<?= errorFor('email') ? ' bad' : '' ?>">
          <label for="email">Email address</label>
          <input id="email" name="email" type="email" value="<?= e(old('email')) ?>"
                 maxlength="190" required autocomplete="email">
          <div class="hint">This is what you will sign in with.</div>
          <?php if ($m = errorFor('email')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
        </div>

        <div class="field<?= errorFor('mobile_no') ? ' bad' : '' ?>">
          <label for="mobile_no">Mobile number</label>
          <input id="mobile_no" name="mobile_no" type="tel" value="<?= e(old('mobile_no')) ?>"
                 placeholder="09171234567" required autocomplete="tel">
          <div class="hint">Used for status messages about your application.</div>
          <?php if ($m = errorFor('mobile_no')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
        </div>

        <div class="field-row">
          <div class="field<?= errorFor('password') ? ' bad' : '' ?>">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" required
                   minlength="10" maxlength="72" autocomplete="new-password">
            <div class="hint">At least 10 characters, with a letter and a number.</div>
            <?php if ($m = errorFor('password')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
          </div>
          <div class="field<?= errorFor('password_confirm') ? ' bad' : '' ?>">
            <label for="password_confirm">Confirm password</label>
            <input id="password_confirm" name="password_confirm" type="password" required
                   minlength="10" maxlength="72" autocomplete="new-password">
            <?php if ($m = errorFor('password_confirm')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
          </div>
        </div>

        <div class="field<?= errorFor('agree') ? ' bad' : '' ?>">
          <label class="check">
            <input type="checkbox" name="agree" value="1" required>
            <span>I have read how my personal data will be used (RA 10173).</span>
          </label>
          <?php if ($m = errorFor('agree')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
        </div>

        <div class="actions"><button class="btn" type="submit">Create account</button></div>
      </form>
    </div>

    <p class="auth-alt">Already registered? <a href="<?= e(url('/login')) ?>">Sign in</a>
       &middot; <a href="<?= e(url('/permits')) ?>">Keep browsing without an account</a></p>
  </div>
</div>
