<div class="public-main">
  <div class="narrow">
    <div class="auth-card">
      <h1>Sign in</h1>
      <p class="lede">For applicants and for staff of the permitting offices.</p>

      <form method="post" action="<?= e(url('/login')) ?>" autocomplete="on">
        <?= csrf() ?>
        <div class="field<?= errorFor('email') ? ' bad' : '' ?>">
          <label for="email">Email address</label>
          <input id="email" name="email" type="email" value="<?= e(old('email')) ?>"
                 required autofocus autocomplete="username">
          <?php if ($m = errorFor('email')): ?><div class="err"><?= e($m) ?></div><?php endif; ?>
        </div>
        <div class="field">
          <label for="password">Password</label>
          <input id="password" name="password" type="password" required autocomplete="current-password">
        </div>
        <div class="actions"><button class="btn" type="submit">Sign in</button></div>
      </form>
    </div>

    <p class="auth-alt">
      No account yet? <a href="<?= e(url('/register')) ?>">Register as an applicant</a><br>
      <a href="<?= e(url('/permits')) ?>">Continue as a guest</a> — requirements, fees,
      the tracker and permit verification are all open.
    </p>
  </div>
</div>
