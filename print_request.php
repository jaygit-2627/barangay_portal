<?php
/**
 * Print-ready document for one submitted request (resident side only).
 * Open with: print_request.php?id=<request_id>
 * Use the Print button (or Ctrl+P) and choose "Save as PDF" if a file is needed.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/request_forms.php';
require_once __DIR__ . '/includes/print_templates.php';
require_login();
// Residents only: a resident prints their OWN approved request. Staff/admin use their own portals.
if (is_internal()) {
    set_flash('danger', 'You do not have access to that page.');
    redirect(role_home());
}

$id = (int) ($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT dr.request_id, dr.user_id, dr.reference_no, dr.status, dr.form_data, dr.requested_at, ds.service_name
    FROM document_requests dr
    JOIN document_services ds ON ds.service_id = dr.service_id
    WHERE dr.request_id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$req = $stmt->get_result()->fetch_assoc();
if ($req && (int) $req['user_id'] !== (int) $_SESSION['user_id']) {
    $req = null; // a resident can never open someone else's request
}

$back = BASE_URL . 'my_requests.php';
$data = ($req && $req['form_data']) ? json_decode($req['form_data'], true) : null;
$forms = request_forms();

// Work out which form this is (new submissions store the key; older ones are matched by title).
$formKey = $data['form'] ?? '';
if ($data && !isset($forms[$formKey])) {
    $formKey = '';
    foreach ($forms as $k => $f) {
        if (($data['title'] ?? '') === $f['title']) { $formKey = $k; break; }
    }
}

$page_title = 'Print ' . ($req['reference_no'] ?? 'request');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= pr_e($page_title) ?></title>
<style id="pageSize">@page { size: 8.5in 11in; margin: 0.7in 0.8in; }</style>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; background: #e9ecef; color: #000; font-family: "Times New Roman", Times, serif; font-size: 12pt; line-height: 1.38;
         -webkit-print-color-adjust: exact; print-color-adjust: exact; }

  /* ---- on-screen toolbar (hidden when printing) ---- */
  .toolbar { position: sticky; top: 0; z-index: 10; background: #1f3a5f; color: #fff; padding: 10px 16px;
             display: flex; gap: 12px; align-items: center; flex-wrap: wrap; font-family: Arial, sans-serif; font-size: 14px; }
  .toolbar a, .toolbar button, .toolbar select { font: inherit; padding: 6px 12px; border-radius: 6px; border: 0; cursor: pointer; }
  .toolbar button { background: #fff; color: #1f3a5f; font-weight: 700; }
  .toolbar button:disabled { opacity: .6; cursor: wait; }
  .toolbar a { color: #fff; text-decoration: underline; padding: 6px 4px; }
  .toolbar .hint { opacity: .85; font-size: 12px; }

  /* ---- sheets ---- */
  .sheet { background: #fff; width: var(--pw, 8.5in); min-height: calc(var(--ph, 11in) - 0.02in); margin: 18px auto; padding: 0.7in 0.8in; position: relative; z-index: 0;
           box-shadow: 0 2px 10px rgba(0,0,0,.2); page-break-after: always; }
  #docs .sheet:last-child { page-break-after: auto; }
  /* faded logo behind the text (an <img>, so it still prints when 'background graphics' is off) */
  .wm { position: absolute; z-index: -1; width: 5.2in; height: 5.2in; left: calc(50% - 2.6in); top: calc(50% - 2.6in); opacity: .10; pointer-events: none; }
  .dryseal { font-family: Arial, sans-serif; font-weight: 700; font-size: 10pt; letter-spacing: 2px; color: #000; margin-bottom: 4px; }
  .capturing .sheet { margin: 0; box-shadow: none; }
  .capturing { background: #fff; }
  .sheet-foot { position: absolute; left: 0.8in; right: 0.8in; bottom: 0.3in; font-size: 8.5pt; color: #666; text-align: center; font-family: Arial, sans-serif; }

  /* ---- letterhead ---- */
  .lh { display: flex; align-items: center; justify-content: space-between; }
  .lh-logo, .lh-logo-spacer { width: 72px; height: 72px; object-fit: contain; }
  .lh-text { text-align: center; flex: 1; line-height: 1.3; }
  .lh-rp { font-weight: 700; letter-spacing: 2px; font-size: 12pt; }
  .lh-city { font-weight: 700; letter-spacing: 1px; font-size: 10.5pt; }
  .lh-brgy { font-weight: 700; font-size: 12pt; }
  .lh-phone { font-size: 10.5pt; }
  .lh-rule { border: 0; border-top: 2px solid #000; margin: 6px 0 10px; }
  .office-title { text-align: center; font-weight: 700; letter-spacing: 2px; margin: 8px 0; }
  .office-title-fil { letter-spacing: 1px; }
  .form-title { text-align: center; margin: 18px 0 26px; }

  /* ---- fill-in lines ---- */
  .fill { border-bottom: 1px solid #000; padding: 0 4px; font-weight: 700; }
  .fill-blank { display: inline-block; min-width: 3em; }
  .w-xs { min-width: 2em; } .w-sm { min-width: 4em; } .w-md { min-width: 9em; }
  .ln { display: flex; align-items: flex-end; gap: 6px; margin: 11px 0; flex: 1; }
  .ln-lb { white-space: nowrap; }
  .ln-val { flex: 1; border-bottom: 1px solid #000; min-height: 1.35em; padding: 0 4px; font-weight: 700; }
  .ln-pair { display: flex; gap: 28px; }

  .jq { margin: 14px 0 6px; text-align: justify; }
  .jq-boxes { display: flex; align-items: center; gap: 36px; }
  .jq-opt { display: inline-flex; align-items: center; gap: 6px; }
  .cbox { display: inline-block; width: 1.05em; height: 1.05em; border: 1.5px solid #000; text-align: center; line-height: 1em; font-weight: 700; font-size: 11pt; }

  /* ---- signatures ---- */
  .sig-block { margin-top: 22px; }
  .sig-right { width: 3.4in; margin-left: auto; text-align: center; }
  .sig-double .sig-line { margin-top: 18px; }
  .sig-line { border-top: 1px solid #000; margin-top: 28px; }
  .sig-line-sm { margin-top: 10px; width: 2.6in; }
  .sig-cap { text-align: center; }
  .witness { text-align: right; margin: 26px 0 -6px; width: 3.4in; margin-left: auto; }
  .sig-captain { text-align: center; margin-top: 4px; }
  .sig-name { font-weight: 700; font-size: 13pt; letter-spacing: .5px; }
  .sig-title { font-weight: 700; }

  /* ---- oath ---- */
  .oath-title { text-align: center; font-weight: 700; text-decoration: underline; margin: 40px 0 36px; }
  .oath-intro { text-align: justify; text-indent: 0; }
  .oath-list { margin: 14px 0 22px 18px; padding-left: 22px; text-align: left; }
  .oath-list li { margin-bottom: 3px; }
  .signed-this { margin-top: 24px; }

  /* ---- blotter ---- */
  .rk-top { display: flex; justify-content: space-between; gap: 24px; margin: 4px 0 12px; }
  .rk-parties { width: 3.1in; }
  .rk-name { border-bottom: 1px solid #000; min-height: 1.3em; font-weight: 700; padding: 0 4px; }
  .rk-cap { text-align: center; font-weight: 700; font-size: 10.5pt; margin: 2px 0 4px; }
  .rk-vs { font-weight: 700; margin: 4px 0 8px; }
  .rk-case { flex: 1; padding-top: 2px; }
  .rk-case-row { margin-bottom: 4px; font-size: 11pt; }
  .rk-title { text-align: center; font-weight: 700; font-size: 15pt; margin: 8px 0 6px; }
  .rk-p { text-align: justify; margin: 6px 0; }
  .rk-gap { margin-top: 10px; }
  .ruled p { margin: 0; border-bottom: 1px solid #000; min-height: 1.55em; line-height: 1.55em; padding: 0 4px; white-space: pre-wrap; text-align: justify; }

  .blotter { font-size: 11pt; line-height: 1.3; }
  .blotter .sig-double .sig-line { margin-top: 14px; }
  .blotter .sig-captain { margin-top: 0; }
  .rk-end { break-inside: avoid; page-break-inside: avoid; }

  /* ---- certificates ---- */
  .cert { border: 3px double #000; }
  .cert-title { text-align: center; font-weight: 700; font-size: 20pt; letter-spacing: 3px; margin-top: 10px; }
  .cert-sub { text-align: center; font-style: italic; margin-bottom: 12px; }
  .cert-meta { display: flex; justify-content: space-between; font-size: 11pt; margin-bottom: 12px; }
  .cert-to { margin-bottom: 10px; }
  .cert-body { text-align: justify; text-indent: 0.5in; margin: 0 0 10px; line-height: 1.65; }
  .caps { text-transform: uppercase; }
  .cert-bottom { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 22px; gap: 20px; }
  .cert-left { width: 3in; }
  .cert-right { width: 3in; text-align: center; }
  .cert-right .sig-line { margin-top: 40px; }
  .thumb-box { width: 0.9in; height: 0.9in; border: 1px solid #000; font-size: 8pt; color: #555; text-align: center; padding-top: 0.34in; font-family: Arial, sans-serif; }
  .small-note { font-size: 10pt; margin-top: 6px; }
  .small-note.center { text-align: center; margin-top: 10px; }
  .remarks-box { margin-top: 18px; border: 1px solid #000; padding: 8px 12px 4px; }
  .remarks-head { font-size: 10pt; font-weight: 700; font-family: Arial, sans-serif; }
  .remarks-line { border-bottom: 1px solid #777; height: 1.6em; }

  .empty { max-width: 640px; margin: 40px auto; background: #fff; padding: 24px; font-family: Arial, sans-serif; border-radius: 8px; }

  @media print {
    body { background: #fff; }
    .toolbar, .empty-hide { display: none !important; }
    .sheet { margin: 0; width: auto; min-height: calc(var(--ph, 11in) - 1.75in); padding: 0; box-shadow: none; }
    .sheet-foot { position: fixed; left: 0; right: 0; bottom: 0; }
    .cert { padding: 0.3in; min-height: calc(var(--ph, 11in) - 1.8in); }
  }
</style>
</head>
<body>

<div class="toolbar">
  <button type="button" onclick="window.print()">&#128424; Print</button>
  <button type="button" id="dl">&#11015; Download PDF</button>
  <label>Paper:
    <select id="paper">
      <option value="8.5in 11in">Letter (8.5 &times; 11 in)</option>
      <option value="210mm 297mm">A4</option>
      <option value="8.5in 13in">Long / Legal (8.5 &times; 13 in)</option>
    </select>
  </label>
  <a href="<?= pr_e($back) ?>">&larr; Back</a>
  <span class="hint">Bring the printed copy to the barangay hall; signature and date lines are left blank to be signed there.</span>
</div>

<?php if (!$req): ?>
  <div class="empty"><strong>Request not found.</strong></div>
<?php elseif (!request_is_printable($req['status'])): ?>
  <div class="empty">
    <strong><?= pr_e($req['reference_no']) ?></strong> can&rsquo;t be printed yet. Its status is
    <strong><?= pr_e(ucwords(str_replace('_', ' ', $req['status']))) ?></strong>.
    Printing is only available once your request is approved (<strong>Ready for Pickup</strong> or <strong>Released</strong>). Please check My Transactions for updates.
  </div>
<?php elseif (!$data || empty($data['fields']) || $formKey === ''): ?>
  <div class="empty">
    <strong><?= pr_e($req['reference_no']) ?></strong> was filed before the online forms existed, so there is no form data to print.
    Please use a paper form for this one.
  </div>
<?php else:
    $def  = $forms[$formKey];
    $meta = ['ref' => $req['reference_no'], 'submitted' => $data['submitted'] ?? $req['requested_at']];
    $answers = request_answers($def, $data);
    log_activity($conn, $_SESSION['user_id'], 'Printed ' . $def['short'] . ' (ref: ' . $req['reference_no'] . ')');
    echo '<div id="docs">';
    render_print_form($formKey, $def, $answers, $meta);
    echo '</div>';
endif; ?>

<?php if (isset($def)): ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<?php endif; ?>
<script>
var SIZES = { '8.5in 11in': [8.5, 11], '210mm 297mm': [8.27, 11.69], '8.5in 13in': [8.5, 13] };
var paper = document.getElementById('paper');
function applySize() {
  var v = paper.value, d = SIZES[v];
  document.getElementById('pageSize').textContent = '@page { size: ' + v + '; margin: 0.7in 0.8in; }';
  document.documentElement.style.setProperty('--pw', d[0] + 'in');
  document.documentElement.style.setProperty('--ph', d[1] + 'in');
}
paper.addEventListener('change', applySize);
applySize();

var dl = document.getElementById('dl');
<?php if (isset($def)): ?>
var FILENAME = <?= json_encode(preg_replace('/[^A-Za-z0-9_-]/', '', $req['reference_no']) . '.pdf') ?>;
dl.addEventListener('click', function () {
  if (typeof html2pdf === 'undefined') {
    alert('The PDF tool could not load (check your internet connection). You can still click Print and choose "Save as PDF".');
    return;
  }
  var d = SIZES[paper.value], label = dl.innerHTML;
  dl.disabled = true; dl.textContent = 'Preparing PDF...';
  document.body.classList.add('capturing');
  window.scrollTo(0, 0);
  function done() { document.body.classList.remove('capturing'); dl.disabled = false; dl.innerHTML = label; }
  html2pdf().set({
    margin: 0,
    filename: FILENAME,
    image: { type: 'jpeg', quality: 0.98 },
    html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff', scrollY: 0 },
    jsPDF: { unit: 'in', format: d, orientation: 'portrait' },
    pagebreak: { mode: ['css'] }
  }).from(document.getElementById('docs')).save().then(done, done);
});
<?php else: ?>
dl.style.display = 'none';
<?php endif; ?>
</script>
</body>
</html>
