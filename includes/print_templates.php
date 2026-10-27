<?php
/**
 * Print-ready documents built from a resident's submitted request form.
 *
 *   - First Time Jobseeker  -> Personal Information Sheet + Oath of Undertaking (barangay's own template)
 *   - Blotter / Reklamo     -> Reklamo form (barangay's own template)
 *   - Barangay Clearance    -> certificate (portal format)
 *   - Certificate of Indigency -> certificate (portal format)
 *
 * Used by print_request.php (resident side only).
 * Signature lines, witness lines and "signed this ___ day of ___" lines are left blank on purpose:
 * they are signed by hand when the resident claims the document.
 */

// Printed under the Punong Barangay signature line. Edit here when the officer changes.
if (!defined('PRINT_CAPTAIN_NAME'))  define('PRINT_CAPTAIN_NAME', 'RICHARD B. BASSIG');
if (!defined('PRINT_CAPTAIN_TITLE')) define('PRINT_CAPTAIN_TITLE', 'Barangay Captain');

/** Logo used on printed documents (letterhead + faded background). Replace this file to change it. */
function pr_seal_url() {
    return BASE_URL . 'assets/images/barangay-seal.png';
}

function pr_e($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Inline filled-in value (underlined). Blank answers become an empty underlined gap. */
function pr_fill($v) {
    $v = trim((string) $v);
    if ($v === '' || $v === '—') return '<span class="fill fill-blank">&nbsp;</span>';
    return '<span class="fill">' . pr_e($v) . '</span>';
}

/** "Label: ______" line. */
function pr_line($label, $value, $extraClass = '') {
    $v = trim((string) $value);
    if ($v === '—') $v = '';
    return '<div class="ln ' . $extraClass . '"><span class="ln-lb">' . pr_e($label) . '</span>'
         . '<span class="ln-val">' . pr_e($v) . '</span></div>';
}

/** Splits a textarea answer into non-empty lines. */
function pr_lines($text) {
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $l) {
        $l = trim($l);
        if ($l !== '') $out[] = $l;
    }
    return $out;
}

/** Ruled writing area: each paragraph is underlined, padded to at least $minLines ruled lines. */
function pr_ruled($text, $minLines) {
    $paras = pr_lines($text);
    $html = '<div class="ruled">';
    foreach ($paras as $p) $html .= '<p>' . pr_e($p) . '</p>';
    for ($i = count($paras); $i < $minLines; $i++) $html .= '<p>&nbsp;</p>';
    return $html . '</div>';
}

function pr_checkbox($checked) {
    return '<span class="cbox">' . ($checked ? 'X' : '&nbsp;') . '</span>';
}

function pr_ordinal_day($ts) {
    return date('jS', $ts);
}

/**
 * Re-creates "key => value" answers from the saved form_data JSON.
 * New submissions store each field's key; older ones are matched by label/position.
 */
function request_answers(array $def, array $data) {
    $pairs = $data['fields'] ?? [];
    $byKey = []; $byLabel = [];
    foreach ($pairs as $p) {
        if (isset($p['key'])) $byKey[$p['key']] = $p['value'] ?? '';
        $byLabel[$p['label'] ?? ''] = $p['value'] ?? '';
    }
    $out = [];
    $i = 0;
    foreach ($def['fields'] as $f) {
        if ($f['type'] === 'section' || $f['type'] === 'html') continue;
        $k = $f['key'];
        if (array_key_exists($k, $byKey)) {
            $v = $byKey[$k];
        } elseif (array_key_exists($f['label'], $byLabel)) {
            $v = $byLabel[$f['label']];
        } else {
            $v = $pairs[$i]['value'] ?? '';
        }
        $out[$k] = ($v === '—') ? '' : $v;
        $i++;
    }
    return $out;
}

/** Letterhead. $phone is optional. */
function pr_letterhead($phone = '') {
    ?>
    <header class="lh">
      <img src="<?= pr_seal_url() ?>" class="lh-logo" alt="">
      <div class="lh-text">
        <div class="lh-rp">REPUBLIC OF THE PHILIPPINES</div>
        <div class="lh-city">CITY OF MANDALUYONG</div>
        <div class="lh-brgy">Barangay Daang Bakal</div>
        <?php if ($phone !== ''): ?><div class="lh-phone">Tel. <?= pr_e($phone) ?></div><?php endif; ?>
      </div>
      <div class="lh-logo-spacer"></div>
    </header>
    <hr class="lh-rule">
    <?php
}

function pr_footer($meta) {
    echo '<img src="' . pr_e(pr_seal_url()) . '" class="wm" alt="">';
    echo '<footer class="sheet-foot"><div class="dryseal">NOT VALID WITHOUT DRY SEAL</div>Ref. No. ' . pr_e($meta['ref']) . ' &middot; Filed online on '
       . pr_e(date('M j, Y g:i A', strtotime($meta['submitted']))) . '</footer>';
}

function pr_captain_block() {
    echo '<div class="sig-captain"><div class="sig-name">' . pr_e(PRINT_CAPTAIN_NAME) . '</div>'
       . '<div class="sig-title">' . pr_e(PRINT_CAPTAIN_TITLE) . '</div></div>';
}

/* =====================================================================
   FIRST TIME JOBSEEKER  (2 pages: PIS + Oath of Undertaking)
   ===================================================================== */
function print_jobseeker(array $a, array $meta) {
    ?>
    <section class="sheet">
      <?php pr_letterhead('02-8721-77-32'); ?>
      <div class="office-title">OFFICE OF THE PUNONG BARANGAY</div>
      <div class="form-title">
        First Time Jobseekers<br>Personal Information Sheet Form<br>Application for Barangay Certification<br>
        (RA 11261, JMC No. 001, series of 2019 &amp; DILG MC No. 2020-&nbsp;&nbsp;)
      </div>

      <div class="fields">
        <?= pr_line('Name:', $a['name'] ?? '') ?>
        <div class="ln-pair">
          <?= pr_line('Birthdate:', !empty($a['birthdate']) ? date('F j, Y', strtotime($a['birthdate'])) : '') ?>
          <?= pr_line('Age:', $a['age'] ?? '') ?>
        </div>
        <?= pr_line('Complete Address:', $a['address'] ?? '') ?>
        <div class="ln"><span class="ln-val">&nbsp;</span></div>
        <?= pr_line('Years/Months of residency in the given address:', $a['residency'] ?? '') ?>
        <?= pr_line('Contact Number (if any):', $a['contact'] ?? '') ?>
        <div class="ln-pair">
          <?= pr_line('Sex / Gender:', $a['sex'] ?? '') ?>
          <?= pr_line('Civil Status:', $a['civil_status'] ?? '') ?>
        </div>
        <?= pr_line('Educational Attainment:', $a['education'] ?? '') ?>
        <?= pr_line('Course (if Applicable, put “NA” if not applicable):', $a['course'] ?? '') ?>

        <p class="jq">
          Question: Are you a beneficiary of a JobStart Program under RA No. 10869, otherwise known as
          &ldquo;An Act Institutionalizing the Nationwide Implementation of the JobStart Philippines Program
          and Providing Funds Therefor&rdquo;?
        </p>
        <div class="jq-boxes">
          (Please check appropriate box)
          <span class="jq-opt"><?= pr_checkbox(($a['jobstart'] ?? '') === 'Yes') ?> YES</span>
          <span class="jq-opt"><?= pr_checkbox(($a['jobstart'] ?? '') === 'No') ?> NO</span>
        </div>
      </div>

      <div class="sig-block sig-right">
        <div class="sig-line"></div>
        <div class="sig-cap">(Signature of Applicant)</div>
      </div>
      <?php pr_footer($meta); ?>
    </section>

    <section class="sheet">
      <div class="oath-title">OATH OF UNDERTAKING</div>
      <p class="oath-intro">
        I, <?= pr_fill($a['name'] ?? '') ?>, <?= pr_fill($a['age'] ?? '') ?> years of age, resident of Barangay
        Daang Bakal, for <?= pr_fill($a['residency'] ?? '') ?> (Years/Months), availing the benefits of
        Republic Act 11261, otherwise known as the First Time Jobseekers Act of 2019, do hereby declare,
        agree and undertake to abide and be bound by the following:
      </p>
      <ol class="oath-list">
        <li>That this is the first time that I will actively look for a job, and therefore requesting that a Barangay Certification be issued in my favor to avail the benefits of the law;</li>
        <li>That I am aware that the benefits and privilege/s under the said law shall be valid only for one (1) year from the date that the Barangay Certification is issued;</li>
        <li>That I can avail the benefits of the law only once;</li>
        <li>That I understand that my personal information shall be included in the Roster/List of First Time Jobseekers and will not be used for any unlawful purpose;</li>
        <li>That I will inform and/or report to the Barangay personally, through text or other means, or through my family/relatives once I get employed; and</li>
        <li>That I am not a beneficiary of the JobStart Program under R.A. No. 10869 and other laws that give similar exemptions for the documents or transactions exempted under R.A. No. 11261</li>
        <li>That if issued the requested Certification, I will not use the same in any fraud, neither falsify nor help and/or assist in the fabrication of the said certification.</li>
        <li>That this undertaking is made solely for the purpose of obtaining a Barangay Certification consistent with the objective of R.A. No. 11261 and not for any other purpose.</li>
        <li>That I consent to the use of my personal information pursuant to the Data Privacy Act and other applicable laws, rules, and regulations.</li>
      </ol>

      <p class="signed-this">
        Signed this <span class="fill fill-blank w-sm">&nbsp;</span> day of
        <span class="fill fill-blank w-md">&nbsp;</span> 20<span class="fill fill-blank w-xs">&nbsp;</span>.
        In the City of Mandaluyong.
      </p>

      <div class="sig-block sig-right">
        <div class="sig-line"></div>
        <div class="sig-cap">First Time Jobseeker</div>
      </div>
      <div class="witness">Witnessed by:</div>
      <div class="sig-block sig-right">
        <div class="sig-line"></div>
        <div class="sig-cap">Barangay Officials/Designation/Position</div>
      </div>
      <div class="sig-block sig-right">
        <div class="sig-line"></div>
        <div class="sig-cap">Date</div>
      </div>
      <?php pr_footer($meta); ?>
    </section>
    <?php
}

/* =====================================================================
   BLOTTER / REKLAMO
   ===================================================================== */
function print_blotter(array $a, array $meta) {
    $complainants = pr_lines($a['complainants'] ?? '');
    $respondents  = pr_lines($a['respondents'] ?? '');
    ?>
    <section class="sheet blotter">
      <?php pr_letterhead('535-39-92'); ?>
      <div class="office-title office-title-fil">TANGGAPAN NG PUNONG BARANGAY</div>

      <div class="rk-top">
        <div class="rk-parties">
          <div class="rk-names">
            <?php foreach ($complainants as $n): ?><div class="rk-name"><?= pr_e($n) ?></div><?php endforeach; ?>
            <?php for ($i = count($complainants); $i < 3; $i++): ?><div class="rk-name">&nbsp;</div><?php endfor; ?>
          </div>
          <div class="rk-cap">(Mga) Mayreklamo</div>
          <div class="rk-vs">-laban kay/kina-</div>
          <div class="rk-names">
            <?php foreach ($respondents as $n): ?><div class="rk-name"><?= pr_e($n) ?></div><?php endforeach; ?>
            <?php for ($i = count($respondents); $i < 3; $i++): ?><div class="rk-name">&nbsp;</div><?php endfor; ?>
          </div>
          <div class="rk-cap">(Mga) Inirereklamo</div>
        </div>
        <div class="rk-case">
          <div class="rk-case-row"><b>Usaping Brgy. Blg.:</b> <span class="fill"><?= pr_e($meta['ref']) ?></span></div>
          <div class="rk-case-row"><b>Ukol sa:</b> <span class="fill"><?= pr_e($a['about'] ?? '') ?></span></div>
        </div>
      </div>

      <div class="rk-title">REKLAMO</div>
      <p class="rk-p"><b>AKO/KAMI,</b> sa pamamagitan nito, ay naghahain ng reklamo laban sa (Mga) inirereklamo na nabanggit sa itaas dahil sa paglabag sa aking/aming mga karapatan at kapakanan sa sumusunod na paraan.</p>
      <?= pr_ruled($a['narrative'] ?? '', 4) ?>

      <p class="rk-p rk-gap">DAHIL DITO, AKO/KAMI, ay namamanhik na ipagkaloob sa akin/amin ang mga sumusunod na (mga) kalunasan nang naaalinsunod sa batas at/o pagkamatuwiran:</p>
      <?= pr_ruled($a['relief'] ?? '', 2) ?>

      <div class="rk-end">
      <p class="rk-p rk-gap">Ginawa ngayong ika-<span class="fill fill-blank w-sm">&nbsp;</span> ng
        <span class="fill fill-blank w-md">&nbsp;</span>, 20<span class="fill fill-blank w-xs">&nbsp;</span>,
        Barangay Daang Bakal, Lungsod ng Mandaluyong.</p>

      <div class="sig-block sig-right sig-double">
        <div class="sig-line"></div>
        <div class="sig-line"></div>
        <div class="sig-cap">(Mga) <b>Mayreklamo</b></div>
      </div>

      <p class="rk-p">Tinanggap at tinala ngayong ika-<span class="fill fill-blank w-sm">&nbsp;</span> ng
        <span class="fill fill-blank w-md">&nbsp;</span>, 20<span class="fill fill-blank w-xs">&nbsp;</span>.</p>

      <?php pr_captain_block(); ?>
      </div>
      <?php pr_footer($meta); ?>
    </section>
    <?php
}

/* =====================================================================
   BARANGAY CLEARANCE  (portal format)
   ===================================================================== */
function print_clearance(array $a, array $meta) {
    $now = time();
    $dob = !empty($a['date_of_birth']) ? date('F j, Y', strtotime($a['date_of_birth'])) : '';
    $voter = $a['registered_voter'] ?? '';
    $proof = (($a['proof_of_residency'] ?? '') === 'Yes');
    ?>
    <section class="sheet cert">
      <?php pr_letterhead(); ?>
      <div class="office-title">OFFICE OF THE PUNONG BARANGAY</div>
      <?php
        $ct = trim($a['cert_type'] ?? '');
        $certTitle = ($ct === '' || strpos($ct, 'Barangay Clearance') === 0) ? 'BARANGAY CLEARANCE' : strtoupper($ct);
      ?>
      <div class="cert-title"><?= pr_e($certTitle) ?></div>
      <div class="cert-sub">Sertipiko ng Barangay<?= $proof ? ' &middot; with Proof of Residency' : '' ?></div>

      <div class="cert-meta">
        <div>Ref. No.: <b><?= pr_e($meta['ref']) ?></b></div>
        <div>Date: <b><?= pr_e(date('F j, Y', $now)) ?></b></div>
      </div>

      <p class="cert-to"><b>TO WHOM IT MAY CONCERN:</b></p>

      <p class="cert-body">
        This is to certify that <b class="caps"><?= pr_e($a['name'] ?? '') ?></b>,
        <?= pr_e($a['age'] ?? '') ?> years old, <?= pr_e(strtolower($a['gender'] ?? '')) ?>,
        <?= pr_e(strtolower($a['civil_status'] ?? '')) ?>,
        born on <?= pr_e($dob) ?> at <?= pr_e($a['place_of_birth'] ?? '') ?>,
        is a resident of <b><?= pr_e($a['address'] ?? '') ?></b>, Barangay Daang Bakal, City of Mandaluyong<?php
        if (!empty($a['length_of_residency'])): ?>, having resided in the barangay for <?= pr_e($a['length_of_residency']) ?><?php endif; ?>.
        <?php if ($voter === 'Yes'): ?>The applicant has declared that he/she is a registered voter of Barangay Daang Bakal.<?php
        elseif ($voter === 'No'): ?>The applicant has declared that he/she is not a registered voter of Barangay Daang Bakal.<?php endif; ?>
      </p>

      <p class="cert-body">
        This certification is issued upon the request of the above-named person for
        <b><?= pr_e($a['purpose'] ?? '') ?></b><?= $proof ? ', and also serves as proof of residency' : '' ?>.
      </p>

      <p class="cert-body">
        Issued this <?= pr_e(pr_ordinal_day($now)) ?> day of <?= pr_e(date('F Y', $now)) ?> at Barangay Daang Bakal,
        City of Mandaluyong.
      </p>

      <div class="cert-bottom">
        <div class="cert-left">
          <div class="thumb-box">Right thumbmark</div>
          <div class="sig-line sig-line-sm"></div>
          <div class="sig-cap">Applicant&rsquo;s signature</div>
          <div class="small-note">Valid ID No.: <b><?= pr_e($a['valid_id_no'] ?? '') ?></b></div>
        </div>
        <div class="cert-right">
          <div class="sig-line"></div>
          <?php pr_captain_block(); ?>
        </div>
      </div>

      <div class="remarks-box">
        <div class="remarks-head">For barangay use &mdash; remarks / records check</div>
        <div class="remarks-line"></div>
        <div class="remarks-line"></div>
      </div>
      <?php pr_footer($meta); ?>
    </section>
    <?php
}

/* =====================================================================
   CERTIFICATE OF INDIGENCY  (portal format)
   ===================================================================== */
function print_indigency(array $a, array $meta, array $def) {
    $now = time();
    $assist = $a['assistance'] ?? '';
    $assistLabel = ($assist === 'Other')
        ? 'assistance (' . trim((string) ($a['other_purpose'] ?? '')) . ')'
        : strtolower($assist) . ' assistance';
    $hint = '';
    foreach ($def['fields'] as $f) {
        if (($f['key'] ?? '') === 'assistance' && isset($f['hints'][$assist])) {
            $hint = preg_replace('/^Bring on-site:\s*/i', '', $f['hints'][$assist]);
        }
    }
    ?>
    <section class="sheet cert">
      <?php pr_letterhead(); ?>
      <div class="office-title">OFFICE OF THE PUNONG BARANGAY</div>
      <div class="cert-title">CERTIFICATE OF INDIGENCY</div>
      <div class="cert-sub">Sertipiko ng pagiging maralita</div>

      <div class="cert-meta">
        <div>Ref. No.: <b><?= pr_e($meta['ref']) ?></b></div>
        <div>Date: <b><?= pr_e(date('F j, Y', $now)) ?></b></div>
      </div>

      <p class="cert-to"><b>TO WHOM IT MAY CONCERN:</b></p>

      <p class="cert-body">
        This is to certify that <b class="caps"><?= pr_e($a['name'] ?? '') ?></b>,
        residing at <b><?= pr_e($a['address'] ?? '') ?></b>, Barangay Daang Bakal, City of Mandaluyong,
        is a resident of this barangay and is known to belong to an indigent family.
      </p>

      <p class="cert-body">
        This certification is issued upon the request of the above-named person for
        <b><?= pr_e($assistLabel) ?></b>.
        Stated purpose: <?= pr_e($a['purpose'] ?? '') ?>
      </p>

      <p class="cert-body">
        Issued this <?= pr_e(pr_ordinal_day($now)) ?> day of <?= pr_e(date('F Y', $now)) ?> at Barangay Daang Bakal,
        City of Mandaluyong.
      </p>

      <div class="cert-bottom">
        <div class="cert-left">
          <div class="sig-line sig-line-sm"></div>
          <div class="sig-cap">Applicant&rsquo;s signature</div>
        </div>
        <div class="cert-right">
          <div class="sig-line"></div>
          <?php pr_captain_block(); ?>
        </div>
      </div>

      <div class="remarks-box">
        <div class="remarks-head">For barangay use<?= $hint !== '' ? ' &mdash; supporting document to verify: ' . pr_e($hint) : '' ?></div>
        <div class="remarks-line"></div>
        <div class="remarks-line"></div>
      </div>
      <?php pr_footer($meta); ?>
    </section>
    <?php
}

/** Picks the right template for a saved request. */
function render_print_form($formKey, array $def, array $a, array $meta) {
    switch ($formKey) {
        case 'jobseeker': print_jobseeker($a, $meta); break;
        case 'blotter':   print_blotter($a, $meta); break;
        case 'clearance': print_clearance($a, $meta); break;
        case 'indigency': print_indigency($a, $meta, $def); break;
        default:
            echo '<section class="sheet"><p>No print template is available for this form.</p></section>';
    }
}
