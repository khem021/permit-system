<?php
/**
 * Landing page. Readable by anyone; the apply call-to-action adapts to who is
 * looking, but the real gate is the route's role list, not this markup.
 *
 * @var array $types  active permit types (PermitTypeRepo::catalog())
 * @var array $stats  App\Services\Stats::landing()
 */
$u         = user();
$isGuest   = $u === null;
$applicant = $u !== null && $u['role_code'] === 'APPLICANT';
$applyUrl  = $applicant ? url('/my/applications/new') : ($isGuest ? url('/register') : url('/permits'));
$applyText = $applicant ? 'File an application' : ($isGuest ? 'Create an account' : 'Browse permits');
?>

<section class="hero">
  <div class="wrap">
    <div class="inner">
      <p class="eyebrow">Official online service</p>
      <h1>Permits and licences, filed online and tracked to release.</h1>
      <p class="sub">
        Apply for a business, building, sanitary, occupational or zoning permit without
        queueing at the counter. Every office that touches your application records what
        it did and when — and you can see all of it.
      </p>
      <div class="cta">
        <a class="btn on-dark" href="<?= e($applyUrl) ?>"><?= e($applyText) ?></a>
        <a class="btn outline-dark" href="<?= e(url('/permits')) ?>">See requirements and fees</a>
      </div>

      <div class="hero-find">
        <form method="get" action="<?= e(url('/track')) ?>">
          <div class="fill">
            <label for="hero-ref">Already filed? Track it</label>
            <input id="hero-ref" name="reference" type="text" placeholder="BP-2026-000471" autocomplete="off">
          </div>
          <div style="align-self:flex-end"><button class="btn ghost" type="submit">Track</button></div>
        </form>
        <p class="hint">Enter the reference number on your receiving copy. No sign-in needed.</p>
      </div>
    </div>
  </div>
</section>

<section class="statband">
  <div class="wrap">
    <div class="item">
      <span class="n"><?= number_format($stats['released']) ?></span>
      <span class="l">Permits released</span>
    </div>
    <div class="item">
      <span class="n"><?= number_format($stats['processed']) ?></span>
      <span class="l">Applications processed</span>
    </div>
    <div class="item">
      <span class="n"><?= $stats['avg_days'] > 0 ? e((string) $stats['avg_days']) : '—' ?></span>
      <span class="l">Average days to release</span>
    </div>
    <div class="item">
      <span class="n"><?= number_format($stats['permit_types']) ?></span>
      <span class="l">Permit types offered</span>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head">
      <span class="kicker">What you can apply for</span>
      <h2>Choose the permit you need</h2>
      <p>Each permit lists its own requirements, the offices that will review it, the fees
         it attracts and the period the Citizen's Charter allows for processing.</p>
    </div>

    <div class="permit-grid">
      <?php foreach ($types as $t): ?>
        <?php
          $slug = strtolower((string) $t['code']);
          $validity = (int) $t['validity_months'];
        ?>
        <article class="permit-card">
          <span class="code"><?= e($t['code']) ?></span>
          <h3><a href="<?= e(url('/permits/' . $slug)) ?>"><?= e($t['name']) ?></a></h3>
          <?php if ($t['legal_basis']): ?>
            <p class="basis"><?= e($t['legal_basis']) ?></p>
          <?php endif; ?>

          <dl class="facts">
            <dt>Valid for</dt>
            <dd><?= $validity >= 12 && $validity % 12 === 0
                    ? e((string) intdiv($validity, 12)) . ' year' . (intdiv($validity, 12) > 1 ? 's' : '')
                    : e((string) $validity) . ' months' ?></dd>
            <dt>Charter period</dt>
            <dd><?= (int) $t['prescribed_days'] ?> working days</dd>
            <dt>Requirements</dt>
            <dd><?= (int) $t['doc_count'] ?> documents</dd>
            <dt>Review path</dt>
            <dd><?= (int) $t['route_count'] ?> offices</dd>
          </dl>

          <div class="row tight" style="margin-top:.6rem">
            <?php if ((int) $t['requires_inspection'] === 1): ?>
              <span class="chip warn">Inspection required</span>
            <?php endif; ?>
            <?php if ((int) $t['renewable'] === 1): ?>
              <span class="chip ok">Renewable</span>
            <?php endif; ?>
          </div>

          <div class="foot">
            <a class="btn ghost small" href="<?= e(url('/permits/' . $slug)) ?>">View requirements</a>
            <?php if ($applicant): ?>
              <a class="btn small" href="<?= e(url('/my/applications/new')) ?>">Apply</a>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section dark">
  <div class="wrap">
    <div class="section-head">
      <span class="kicker">The process</span>
      <h2>How it works</h2>
      <p>Five stages, the same for every permit. What differs is which offices review it.</p>
    </div>
    <ol class="steps cols">
      <li>
        <h3>Register</h3>
        <p>Create an account and complete your applicant profile once. It is reused for every permit you file afterwards.</p>
      </li>
      <li>
        <h3>File and upload</h3>
        <p>Pick the permit, answer the declaration, and upload each required document. You can save a draft and finish later.</p>
      </li>
      <li>
        <h3>Review and inspection</h3>
        <p>Each office acts on its own step in turn. If something is missing it is returned to you with the reason stated.</p>
        <p class="offices">Planning · Building Official · Health · Environment · Fire Protection</p>
      </li>
      <li>
        <h3>Pay the assessment</h3>
        <p>Fees are computed from the published schedule. The Treasurer's Office issues an official receipt on payment.</p>
      </li>
      <li>
        <h3>Claim your permit</h3>
        <p>Once signed, the permit is issued with a verification code anyone can check against this site.</p>
      </li>
    </ol>
  </div>
</section>

<section class="section alt">
  <div class="wrap">
    <div class="section-head">
      <span class="kicker">No account needed</span>
      <h2>Open to everyone</h2>
      <p>These three services are public. You only need to sign in when you actually file.</p>
    </div>
    <div class="feature-grid">
      <a class="feature" href="<?= e(url('/fees/calculator')) ?>">
        <h3>Estimate your fees</h3>
        <p>Enter your gross receipts, workers or floor area and see the itemised fees before you file anything.</p>
        <span class="go">Open the calculator &rarr;</span>
      </a>
      <a class="feature" href="<?= e(url('/track')) ?>">
        <h3>Track an application</h3>
        <p>Your reference number shows the current status, the office holding it, and every step so far.</p>
        <span class="go">Track an application &rarr;</span>
      </a>
      <a class="feature" href="<?= e(url('/verify')) ?>">
        <h3>Verify a permit</h3>
        <p>Check whether a permit is genuine and still in force using the verification code printed on it.</p>
        <span class="go">Verify a permit &rarr;</span>
      </a>
    </div>
  </div>
</section>

<section class="section dark">
  <div class="wrap">
    <div class="section-head">
      <span class="kicker">Transparency</span>
      <h2>Issued under law, recorded in full</h2>
    </div>
    <dl class="legal-grid">
      <div class="legal-item">
        <dt>RA 11032</dt>
        <dd>Ease of Doing Business Act. Each permit carries a prescribed processing period, published on its own page and measured in working days.</dd>
      </div>
      <div class="legal-item">
        <dt>RA 7160</dt>
        <dd>Local Government Code. The legal basis for the local business tax and the Mayor's Permit fee.</dd>
      </div>
      <div class="legal-item">
        <dt>PD 1096 &amp; PD 856</dt>
        <dd>National Building Code and the Code on Sanitation, governing building permits and sanitary permits respectively.</dd>
      </div>
      <div class="legal-item">
        <dt>An audit trail you can read</dt>
        <dd>Every status change is appended to a permanent record — which office, which action, when, and the remarks given. Nothing is deleted.</dd>
      </div>
    </dl>

    <?php if ($isGuest): ?>
      <div class="row" style="margin-top:2rem">
        <a class="btn on-dark" href="<?= e(url('/register')) ?>">Create an account</a>
        <a class="btn outline-dark" href="<?= e(url('/login')) ?>">Sign in</a>
      </div>
    <?php endif; ?>
  </div>
</section>
