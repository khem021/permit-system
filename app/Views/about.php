<?php
/**
 * @var array $types    active permit types
 * @var array $offices  every office
 */
?>
<div class="public-main">
  <nav class="crumbs"><a href="<?= e(url('/')) ?>">Home</a><span class="sep">/</span>About</nav>

  <div class="doc-head">
    <h1>About this service</h1>
    <p class="basis">What this system does, how long each permit is allowed to take, and which
       office is accountable at every step.</p>
  </div>

  <div class="grid two">
    <div>
      <div class="card">
        <h2>Citizen's Charter</h2>
        <p class="lede" style="font-size:.88rem">
          RA 11032, the Ease of Doing Business and Efficient Government Service Delivery Act,
          requires every government service to publish the period it will take. The clock runs in
          working days from the day a <em>complete</em> application is received. If an application
          is returned to you for a missing requirement, the time it waits with you does not count
          against the city.
        </p>
        <div class="table-scroll">
          <table>
            <thead><tr><th>Permit</th><th class="num">Prescribed period</th><th>Legal basis</th></tr></thead>
            <tbody>
            <?php foreach ($types as $t): ?>
              <tr>
                <td><a href="<?= e(url('/permits/' . strtolower((string) $t['code']))) ?>"><?= e($t['name']) ?></a></td>
                <td class="num"><?= (int) $t['prescribed_days'] ?> working days</td>
                <td class="muted-text" style="font-size:.82rem"><?= e($t['legal_basis'] ?? '—') ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <h2>How an application moves</h2>
        <p class="lede" style="font-size:.88rem">
          An application is never deleted — only moved from one state to the next, and every move
          is written to a permanent record showing which office acted, what they did, when, and any
          remarks they gave. That record is what you see on the tracker, and it is the same record
          the city uses to measure its own performance.
        </p>
        <ul class="checklist">
          <li><span class="mark in">1</span><div class="body"><div class="name">Draft</div>
            <div class="meta">You fill in the declaration and upload requirements. Nothing is filed yet.</div></div></li>
          <li><span class="mark in">2</span><div class="body"><div class="name">Submitted, then under review</div>
            <div class="meta">The receiving office checks completeness and endorses it onward.</div></div></li>
          <li><span class="mark in">3</span><div class="body"><div class="name">Inspection, where the permit requires one</div>
            <div class="meta">An inspector visits and records findings.</div></div></li>
          <li><span class="mark in">4</span><div class="body"><div class="name">Assessment and payment</div>
            <div class="meta">The Treasurer's Office computes the fees and issues an official receipt.</div></div></li>
          <li><span class="mark in">5</span><div class="body"><div class="name">Approval and release</div>
            <div class="meta">The approving officer signs; the permit is issued with a verification code.</div></div></li>
          <li><span class="mark out">&#9675;</span><div class="body"><div class="name">Returned for compliance</div>
            <div class="meta">At any review stage an office may return the application, stating what is missing. You fix it and resubmit.</div></div></li>
        </ul>
      </div>
    </div>

    <div>
      <div class="card">
        <h2>The offices involved</h2>
        <ul class="checklist">
          <?php foreach ($offices as $o): ?>
            <li>
              <span class="mark in"><?= e(substr((string) $o['code'], 0, 1)) ?></span>
              <div class="body">
                <div class="name"><?= e($o['code']) ?></div>
                <div class="meta"><?= e($o['name']) ?>
                  <?php if ((int) $o['is_external'] === 1): ?>
                    <span class="chip muted">national agency</span>
                  <?php endif; ?>
                </div>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>

      <div class="card">
        <h2>Your personal data</h2>
        <p class="lede" style="font-size:.86rem">
          The details you give are used to process and issue your permit, and are handled under
          RA 10173, the Data Privacy Act. The public tracker deliberately shows only the status and
          the office holding an application — never the applicant's name or contact details — so a
          reference number alone discloses nothing personal.
        </p>
      </div>

      <div class="card">
        <h2>Legal bases</h2>
        <dl class="kv" style="grid-template-columns:7rem 1fr">
          <dt>RA 7160</dt><dd>Local Government Code — local business tax and the Mayor's Permit fee</dd>
          <dt>RA 11032</dt><dd>Ease of Doing Business Act — prescribed processing periods</dd>
          <dt>PD 1096</dt><dd>National Building Code — building permits</dd>
          <dt>PD 856</dt><dd>Code on Sanitation — sanitary permits</dd>
          <dt>EO 72</dt><dd>Locational and zoning clearances</dd>
          <dt>RA 9514</dt><dd>Fire Code — fire safety inspection fee</dd>
          <dt>RA 10173</dt><dd>Data Privacy Act</dd>
        </dl>
      </div>
    </div>
  </div>
</div>
