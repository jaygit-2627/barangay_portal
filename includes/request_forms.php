<?php
/**
 * Built-in request forms (replace the paper application forms).
 *
 * Each form is defined once here and is used for:
 *   - rendering the resident's form        (request.php)
 *   - validating what was submitted        (validate_request_form)
 *   - showing the answers to staff/admin   (render_request_details)
 *
 * The answers are saved as JSON in document_requests.form_data.
 */

/** Makes sure document_requests has the form_data column (safe to call repeatedly). */
function ensure_form_data_column($conn) {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    $res = $conn->query("SHOW COLUMNS FROM document_requests LIKE 'form_data'");
    if ($res && $res->num_rows === 0) {
        $conn->query("ALTER TABLE document_requests ADD COLUMN form_data LONGTEXT NULL");
    }
}

/** Finds (or creates) the document_services row that a form files its requests under. */
function ensure_form_service($conn, array $def) {
    $name = $def['service_name'];
    $like = $def['service_like'];
    $stmt = $conn->prepare("SELECT * FROM document_services
        WHERE service_name = ? OR service_name LIKE ?
        ORDER BY (service_name = ?) DESC, service_id ASC LIMIT 1");
    $stmt->bind_param('sss', $name, $like, $name);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) return $row;

    $desc = $def['description'];
    $req  = implode(', ', $def['requirements']);
    $days = (int) $def['processing_days'];
    $fee  = (float) $def['fee'];
    $ins = $conn->prepare("INSERT INTO document_services (service_name, description, requirements, processing_days, fee, is_active)
        VALUES (?, ?, ?, ?, ?, 1)");
    $ins->bind_param('sssid', $name, $desc, $req, $days, $fee);
    $ins->execute();

    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

function request_forms() {
    static $forms = null;
    if ($forms !== null) return $forms;

    $civil = ['Single', 'Married', 'Widowed', 'Separated'];
    $sex   = ['Male', 'Female'];

    $forms = [

        // ---------------------------------------------------------------
        'clearance' => [
            'title'          => 'Application Form for Barangay Clearance / Certification',
            'title_fil'      => 'Aplikasyon para sa pagkuha ng sertipiko ng barangay',
            'short'          => 'Barangay Certification / Clearance',
            'icon'           => 'bi-shield-check',
            'summary'        => 'Residence, good standing, no pending case, employment, enrollment, indigency, solo parent and senior citizen certifications. All free.',
            'service_name'   => 'Barangay Clearance',
            'service_like'   => 'Barangay Clearance%',
            'description'    => 'Barangay Clearance / Certification, including proof of residency.',
            'processing_days'=> 1,
            'fee'            => 0,
            'prefix'         => 'DOC',
            'requirements'   => [
                'Must be listed in Barangay Inhabitants or in the COMELEC Voters list (Kailangang nakatala sa Barangay Inhabitants o sa tala ng COMELEC)',
                'Valid ID (Wastong ID)',
                'For new residents: letter with valid ID of the landlord (liham at wastong ID ng nagpapaupa) and Police Clearance',
            ],
            'declaration'    => 'Ako ay sumusumpa na ang aking idineklarang datos ay totoo at tama. (I swear that the information I have declared is true and correct.)',
            'purpose'        => function ($v) { return trim(($v['cert_type'] ?? '') . ': ' . $v['purpose'], ': '); },
            'fields'         => [
                ['key' => 'cert_type', 'label' => 'What do you need? (Uri ng sertipikasyon)', 'type' => 'select', 'required' => true, 'col' => 12,
                 'options' => [
                    'Barangay Clearance / Certificate of Residency',
                    'Certificate of Good Standing / Good Moral Character',
                    'Certificate of No Pending Case',
                    'Certificate of Employment (Local / Abroad)',
                    'Certificate of Enrollment',
                    'Certificate of Indigency',
                    'Certificate of Solo Parent',
                    'Certificate of Senior Citizen',
                 ],
                 'option_labels' => [
                    'Barangay Clearance / Certificate of Residency'          => 'A. Personal Identification & Residence Services (Clearance / Residency)',
                    'Certificate of Good Standing / Good Moral Character'    => 'B. Good Standing in the Community (Good Moral Character)',
                    'Certificate of No Pending Case'                         => 'C. No Pending Cases in the Barangay',
                    'Certificate of Employment (Local / Abroad)'             => 'D. Employment (Local / Abroad)',
                    'Certificate of Enrollment'                              => 'E. Enrollment',
                    'Certificate of Indigency'                               => 'F. Indigency',
                    'Certificate of Solo Parent'                             => 'G. Solo Parent',
                    'Certificate of Senior Citizen'                          => 'H. Senior Citizen',
                 ],
                 'hints' => [
                    'Barangay Clearance / Certificate of Residency'          => 'Free. Bring on-site: valid ID with address in the barangay.',
                    'Certificate of Good Standing / Good Moral Character'    => 'Free. Bring on-site: valid ID with address in the barangay.',
                    'Certificate of No Pending Case'                         => 'Free. Bring on-site: valid ID.',
                    'Certificate of Employment (Local / Abroad)'             => 'Free. Bring on-site: valid ID with address in the barangay.',
                    'Certificate of Enrollment'                              => 'Free. Bring on-site: valid ID with address in the barangay.',
                    'Certificate of Indigency'                               => 'Free. Bring on-site: valid ID and a supporting document for the assistance you need (medical abstract, school ID, death certificate, etc.).',
                    'Certificate of Solo Parent'                             => 'Free. Bring on-site: valid ID with address in the barangay.',
                    'Certificate of Senior Citizen'                          => 'Free. Bring on-site: valid ID with address in the barangay.',
                 ]],
                ['key' => 'proof_of_residency', 'label' => 'Proof of Residency (Katunayan ng paninirahan)', 'type' => 'checkbox', 'col' => 6, 'yes_text' => 'Yes'],
                ['key' => 'length_of_residency', 'label' => 'Length of Residency (Tagal ng paninirahan)', 'type' => 'text', 'col' => 6, 'placeholder' => 'e.g. 5 years'],
                ['key' => 'name', 'label' => 'Name (Pangalan)', 'type' => 'text', 'required' => true, 'prefill' => 'full_name', 'col' => 12],
                ['key' => 'address', 'label' => 'Address (Tirahan)', 'type' => 'text', 'required' => true, 'prefill' => 'address', 'col' => 12, 'placeholder' => 'House No., Street, Purok/Zone'],
                ['key' => 'age', 'label' => 'Age (Edad)', 'type' => 'number', 'required' => true, 'prefill' => 'age', 'col' => 4, 'min' => 1, 'max' => 120],
                ['key' => 'civil_status', 'label' => 'Civil Status (Katayuang Sibil)', 'type' => 'select', 'required' => true, 'prefill' => 'civil_status', 'col' => 4, 'options' => $civil],
                ['key' => 'gender', 'label' => 'Gender (Kasarian)', 'type' => 'select', 'required' => true, 'prefill' => 'sex', 'col' => 4, 'options' => $sex],
                ['key' => 'date_of_birth', 'label' => 'Date of Birth (Kapanganakan)', 'type' => 'date', 'required' => true, 'prefill' => 'birthdate', 'col' => 6, 'past' => true],
                ['key' => 'place_of_birth', 'label' => 'Place of Birth (Lugar ng Kapanganakan)', 'type' => 'text', 'required' => true, 'col' => 6],
                ['key' => 'valid_id_no', 'label' => 'Valid ID # (Numero ng Wastong ID)', 'type' => 'text', 'required' => true, 'col' => 6],
                ['key' => 'registered_voter', 'label' => 'Registered Voter? (Nakarehistro sa Brgy. Daang Bakal?)', 'type' => 'select', 'required' => true, 'col' => 6, 'options' => ['Yes', 'No']],
                ['key' => 'purpose', 'label' => 'Purpose (Layunin)', 'type' => 'text', 'required' => true, 'col' => 12, 'placeholder' => 'e.g. Employment, school requirement'],
            ],
        ],

        // ---------------------------------------------------------------
        'indigency' => [
            'hidden'         => true, // now requested through the combined Certification / Clearance form
            'title'          => 'Application Form for Certificate of Indigency',
            'title_fil'      => 'Sertipiko ng pagiging maralita',
            'short'          => 'Certificate of Indigency',
            'icon'           => 'bi-heart-pulse',
            'summary'        => 'For medical, educational, burial, legal or financial assistance.',
            'service_name'   => 'Certificate of Indigency',
            'service_like'   => 'Certificate of Indigency%',
            'description'    => 'Certificate of being Indigent (Sertipiko ng pagiging maralita).',
            'processing_days'=> 1,
            'fee'            => 0,
            'prefix'         => 'DOC',
            'requirements'   => [
                'Supporting document for the assistance you need (see the list below)',
                'Must be listed in Barangay Inhabitants or in the COMELEC Voters list (Kailangang nakatala sa Barangay Inhabitants o sa tala ng COMELEC)',
                'Valid ID (Wastong ID)',
            ],
            'declaration'    => 'Ako ay sumusumpa na ang aking idineklarang datos ay totoo at tama. (I swear that the information I have declared is true and correct.)',
            'purpose'        => function ($v) {
                $a = $v['assistance'] === 'Other' ? 'Other: ' . $v['other_purpose'] : $v['assistance'] . ' assistance';
                return $a;
            },
            'fields'         => [
                ['key' => 'assistance', 'label' => 'Assistance (Pangangailangan)', 'type' => 'select', 'required' => true, 'col' => 6,
                 'options' => ['Medical', 'Educational', 'Burial', 'Legal', 'Financial', 'Other'],
                 'option_labels' => [
                    'Medical' => 'Medical (Pangkaramdaman)', 'Educational' => 'Educational (Pag-aaral)', 'Burial' => 'Burial (Kamatayan)',
                    'Legal' => 'Legal (Kasong Legal)', 'Financial' => 'Financial (Pangangailangan ng salapi)', 'Other' => 'Other Purpose',
                 ],
                 'hints' => [
                    'Medical'     => 'Bring on-site: Medical Abstract',
                    'Educational' => 'Bring on-site: School ID / Registration Form',
                    'Burial'      => 'Bring on-site: Death Certificate',
                    'Legal'       => 'Bring on-site: proof of the Case Filed',
                    'Financial'   => 'Bring on-site: Personal Letter',
                    'Other'       => 'Please describe your purpose in the next field.',
                 ]],
                ['key' => 'other_purpose', 'label' => 'Other Purpose (if you chose "Other")', 'type' => 'text', 'col' => 6, 'required_if' => ['assistance', 'Other']],
                ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'prefill' => 'full_name', 'col' => 12],
                ['key' => 'address', 'label' => 'Address', 'type' => 'text', 'required' => true, 'prefill' => 'address', 'col' => 12, 'placeholder' => 'House No., Street, Purok/Zone'],
                ['key' => 'purpose', 'label' => 'Purpose (Layunin)', 'type' => 'textarea', 'required' => true, 'col' => 12, 'rows' => 3, 'placeholder' => 'Explain what the certificate is for'],
            ],
        ],

        // ---------------------------------------------------------------
        'jobseeker' => [
            'title'          => 'First Time Jobseekers — Personal Information Sheet',
            'title_fil'      => 'Application for Barangay Certification (RA 11261, JMC No. 001, series of 2019 & DILG MC No. 2020-)',
            'short'          => 'First Time Jobseeker',
            'icon'           => 'bi-person-workspace',
            'summary'        => 'Barangay certification under RA 11261, with Oath of Undertaking.',
            'service_name'   => 'First Time Jobseeker Certificate',
            'service_like'   => '%Jobseeker%',
            'description'    => 'Barangay Certification for first-time jobseekers (RA 11261), with Oath of Undertaking.',
            'processing_days'=> 1,
            'fee'            => 0,
            'prefix'         => 'DOC',
            'requirements'   => [
                'Valid ID (Wastong ID)',
                'Must be a resident of Barangay Daang Bakal',
                'This is your first time actively looking for a job (you can avail of this only once)',
            ],
            'declaration'    => null,
            'purpose'        => function ($v) { return 'First-time jobseeker certification (RA 11261)'; },
            'fields'         => [
                ['type' => 'section', 'label' => 'Personal Information Sheet'],
                ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'prefill' => 'full_name', 'col' => 12],
                ['key' => 'birthdate', 'label' => 'Birthdate', 'type' => 'date', 'required' => true, 'prefill' => 'birthdate', 'col' => 6, 'past' => true],
                ['key' => 'age', 'label' => 'Age', 'type' => 'number', 'required' => true, 'prefill' => 'age', 'col' => 6, 'min' => 15, 'max' => 120],
                ['key' => 'address', 'label' => 'Complete Address', 'type' => 'text', 'required' => true, 'prefill' => 'address', 'col' => 12, 'placeholder' => 'House No., Street, Purok/Zone'],
                ['key' => 'residency', 'label' => 'Years/Months of residency in the given address', 'type' => 'text', 'required' => true, 'col' => 6, 'placeholder' => 'e.g. 3 years / 6 months'],
                ['key' => 'contact', 'label' => 'Contact Number (if any)', 'type' => 'tel', 'prefill' => 'phone', 'col' => 6],
                ['key' => 'sex', 'label' => 'Sex / Gender', 'type' => 'select', 'required' => true, 'prefill' => 'sex', 'col' => 6, 'options' => $sex],
                ['key' => 'civil_status', 'label' => 'Civil Status', 'type' => 'select', 'required' => true, 'prefill' => 'civil_status', 'col' => 6, 'options' => $civil],
                ['key' => 'education', 'label' => 'Educational Attainment', 'type' => 'text', 'required' => true, 'col' => 6, 'placeholder' => 'e.g. College Graduate'],
                ['key' => 'course', 'label' => 'Course (if applicable, put "NA" if not applicable)', 'type' => 'text', 'required' => true, 'col' => 6],
                ['key' => 'jobstart', 'label' => 'Are you a beneficiary of a JobStart Program under RA No. 10869 ("An Act Institutionalizing the Nationwide Implementation of the JobStart Philippines Program and Providing Funds Therefor")?',
                 'type' => 'radio', 'required' => true, 'col' => 12, 'options' => ['Yes', 'No']],

                ['type' => 'section', 'label' => 'Oath of Undertaking'],
                ['type' => 'html', 'html' => <<<'HTML'
<div class="oath-box">
  <p class="mb-2">I, <strong data-bind="name">__________</strong>, <strong data-bind="age">____</strong> years of age, resident of Barangay Daang Bakal, for <strong data-bind="residency">__________</strong> (Years/Months), availing the benefits of Republic Act 11261, otherwise known as the First Time Jobseekers Act of 2019, do hereby declare, agree and undertake to abide and be bound by the following:</p>
  <ol class="mb-0">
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
</div>
HTML],
                ['key' => 'oath', 'label' => 'Oath of Undertaking', 'type' => 'checkbox', 'required' => true, 'col' => 12,
                 'text' => 'I have read the Oath of Undertaking above and I agree to be bound by it. This serves as my signature.',
                 'yes_text' => 'Agreed to the Oath of Undertaking'],
            ],
            // Extra rule from the Oath, item 6.
            'extra_validate' => function ($v, &$errors) {
                if (($v['jobstart'] ?? '') === 'Yes') {
                    $errors[] = 'JobStart Program beneficiaries cannot avail of this certification (Oath of Undertaking, item 6). Please visit the barangay office for assistance.';
                }
            },
        ],

        // ---------------------------------------------------------------
        'blotter' => [
            'title'          => 'Reklamo (Blotter / Complaint)',
            'title_fil'      => 'Tanggapan ng Punong Barangay',
            'short'          => 'Blotter / Reklamo',
            'icon'           => 'bi-journal-text',
            'summary'        => 'File a complaint with the Office of the Punong Barangay.',
            'service_name'   => 'Blotter (Reklamo)',
            'service_like'   => '%Blotter%',
            'description'    => 'Complaint (Reklamo) filed with the Tanggapan ng Punong Barangay.',
            'processing_days'=> 1,
            'fee'            => 0,
            'prefix'         => 'BLT',
            'requirements'   => [
                'Valid ID (Wastong ID) when you visit the barangay office',
                'Any supporting evidence, if you have it (photos, messages, documents)',
            ],
            'declaration'    => 'Pinatutunayan ko/namin na ang nilalaman ng reklamong ito ay totoo at tama. (I/We confirm that the contents of this complaint are true and correct.)',
            'purpose'        => function ($v) { return 'Blotter: ' . $v['about']; },
            'fields'         => [
                ['key' => 'about', 'label' => 'Ukol sa (Complaint is about)', 'type' => 'text', 'required' => true, 'col' => 12, 'placeholder' => 'e.g. Noise disturbance, unpaid debt, threats'],
                ['key' => 'complainants', 'label' => '(Mga) Mayreklamo — Complainant/s', 'type' => 'textarea', 'required' => true, 'prefill' => 'full_name', 'col' => 12, 'rows' => 3, 'help' => 'One name per line.'],
                ['type' => 'html', 'html' => '<div class="text-center fw-semibold text-muted my-1">— laban kay/kina (against) —</div>'],
                ['key' => 'respondents', 'label' => '(Mga) Inirereklamo — Respondent/s', 'type' => 'textarea', 'required' => true, 'col' => 12, 'rows' => 3, 'help' => 'One name per line. Add their address or description if you know it.'],
                ['type' => 'section', 'label' => 'Reklamo'],
                ['type' => 'html', 'html' => '<p class="small text-muted mb-0"><strong>AKO/KAMI,</strong> sa pamamagitan nito, ay naghahain ng reklamo laban sa (Mga) inirereklamo na nabanggit sa itaas dahil sa paglabag sa aking/aming mga karapatan at kapakanan sa sumusunod na paraan.</p>'],
                ['key' => 'narrative', 'label' => 'Complaint (Reklamo) — what happened?', 'type' => 'textarea', 'required' => true, 'col' => 12, 'rows' => 6, 'min' => 20, 'max' => 3000, 'help' => 'Include what happened, when and where.'],
                ['type' => 'html', 'html' => '<p class="small text-muted mb-0"><strong>DAHIL DITO, AKO/KAMI,</strong> ay namamanhik na ipagkaloob sa akin/amin ang mga sumusunod na (mga) kalunasan nang naaalinsunod sa batas at/o pagkamatuwiran:</p>'],
                ['key' => 'relief', 'label' => 'Relief sought (Kalunasan)', 'type' => 'textarea', 'required' => true, 'col' => 12, 'rows' => 4, 'max' => 2000],
            ],
        ],
    ];

    // Every form ends with its declaration checkbox (replaces the paper signature).
    foreach ($forms as $k => &$f) {
        if (!empty($f['declaration'])) {
            $f['fields'][] = ['key' => 'declaration', 'label' => 'Declaration', 'type' => 'checkbox', 'required' => true, 'col' => 12,
                'text' => $f['declaration'] . ' This serves as my signature.', 'yes_text' => 'Agreed'];
        }
    }
    unset($f);

    return $forms;
}

/** Values used to pre-fill the forms from the resident's profile. */
function request_prefill(array $u) {
    $age = '';
    if (!empty($u['birthdate']) && strtotime($u['birthdate'])) {
        $age = (string) (new DateTime($u['birthdate']))->diff(new DateTime('today'))->y;
    }
    $parts = array_filter([$u['first_name'] ?? '', $u['middle_name'] ?? '', $u['last_name'] ?? ''], 'strlen');
    return [
        'full_name'    => implode(' ', $parts),
        'address'      => $u['address'] ?? '',
        'birthdate'    => !empty($u['birthdate']) ? $u['birthdate'] : '',
        'age'          => $age,
        'sex'          => $u['sex'] ?? '',
        'civil_status' => $u['civil_status'] ?? '',
        'phone'        => $u['phone'] ?? '',
    ];
}

function rf_e($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/** Renders every field of a form. $values = posted values (or empty), $prefill = profile values. */
function render_request_fields(array $def, array $values, array $prefill, $hasPost) {
    echo '<div class="row g-3">';
    foreach ($def['fields'] as $f) {
        $type = $f['type'];

        if ($type === 'section') {
            echo '<div class="col-12"><h6 class="fw-bold border-bottom pb-1 mt-2 mb-0">' . rf_e($f['label']) . '</h6></div>';
            continue;
        }
        if ($type === 'html') {
            echo '<div class="col-12">' . $f['html'] . '</div>';
            continue;
        }

        $k   = $f['key'];
        $col = (int) ($f['col'] ?? 12);
        $req = !empty($f['required']);
        $val = $hasPost ? ($values[$k] ?? '') : ($values[$k] ?? ($prefill[$f['prefill'] ?? ''] ?? ''));
        $lbl = rf_e($f['label']) . ($req ? ' <span class="text-danger">*</span>' : '');

        echo '<div class="col-12 col-md-' . $col . '">';

        if ($type === 'checkbox') {
            $checked = $hasPost && isset($values[$k]) ? ' checked' : '';
            $text = isset($f['text']) ? rf_e($f['text']) : $lbl;
            if (isset($f['text']) && $req) $text .= ' <span class="text-danger">*</span>';
            echo '<div class="form-check"><input class="form-check-input" type="checkbox" name="' . rf_e($k) . '" id="f_' . rf_e($k) . '" value="1"' . $checked . '>'
               . '<label class="form-check-label" for="f_' . rf_e($k) . '">' . $text . '</label></div>';
        } elseif ($type === 'radio') {
            echo '<label class="form-label d-block">' . $lbl . '</label>';
            foreach ($f['options'] as $i => $opt) {
                $checked = ((string) $val === (string) $opt) ? ' checked' : '';
                echo '<div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="' . rf_e($k) . '" id="f_' . rf_e($k) . $i . '" value="' . rf_e($opt) . '"' . $checked . '>'
                   . '<label class="form-check-label" for="f_' . rf_e($k) . $i . '">' . rf_e($opt) . '</label></div>';
            }
        } elseif ($type === 'select') {
            $hints = !empty($f['hints']) ? ' data-hints="' . rf_e(json_encode($f['hints'])) . '" data-hint-target="hint_' . rf_e($k) . '"' : '';
            echo '<label class="form-label" for="f_' . rf_e($k) . '">' . $lbl . '</label>';
            echo '<select class="form-select" name="' . rf_e($k) . '" id="f_' . rf_e($k) . '"' . ($req ? ' required' : '') . $hints . '>';
            echo '<option value="">-- Select --</option>';
            foreach ($f['options'] as $opt) {
                $sel = ((string) $val === (string) $opt) ? ' selected' : '';
                $text = $f['option_labels'][$opt] ?? $opt;
                echo '<option value="' . rf_e($opt) . '"' . $sel . '>' . rf_e($text) . '</option>';
            }
            echo '</select>';
            if (!empty($f['hints'])) echo '<div class="form-text text-brand fw-semibold" id="hint_' . rf_e($k) . '"></div>';
        } elseif ($type === 'textarea') {
            echo '<label class="form-label" for="f_' . rf_e($k) . '">' . $lbl . '</label>';
            echo '<textarea class="form-control" name="' . rf_e($k) . '" id="f_' . rf_e($k) . '" rows="' . (int) ($f['rows'] ?? 3) . '"'
               . ($req ? ' required' : '') . ' maxlength="' . (int) ($f['max'] ?? 1500) . '">' . rf_e($val) . '</textarea>';
        } else { // text, number, date, tel
            $attrs = '';
            if ($type === 'number') {
                if (isset($f['min'])) $attrs .= ' min="' . (int) $f['min'] . '"';
                if (isset($f['max'])) $attrs .= ' max="' . (int) $f['max'] . '"';
            }
            if ($type === 'date' && !empty($f['past'])) $attrs .= ' max="' . date('Y-m-d') . '"';
            if (!empty($f['placeholder'])) $attrs .= ' placeholder="' . rf_e($f['placeholder']) . '"';
            echo '<label class="form-label" for="f_' . rf_e($k) . '">' . $lbl . '</label>';
            echo '<input class="form-control" type="' . $type . '" name="' . rf_e($k) . '" id="f_' . rf_e($k) . '" value="' . rf_e($val) . '"'
               . ($req ? ' required' : '') . ($type === 'text' || $type === 'tel' ? ' maxlength="' . (int) ($f['max'] ?? 150) . '"' : '') . $attrs . '>';
        }

        if (!empty($f['help'])) echo '<div class="form-text">' . rf_e($f['help']) . '</div>';
        echo '</div>';
    }
    echo '</div>';
}

/**
 * Validates posted values against a form definition.
 * Returns [ordered label/value pairs for storage, raw values by key]; fills $errors.
 */
function validate_request_form(array $def, array $post, array &$errors) {
    $pairs = [];
    $values = [];

    foreach ($def['fields'] as $f) {
        $type = $f['type'];
        if ($type === 'section' || $type === 'html') continue;

        $k = $f['key'];
        $label = $f['label'];
        $required = !empty($f['required']);
        if (isset($f['required_if'])) {
            $required = (($post[$f['required_if'][0]] ?? '') === $f['required_if'][1]);
        }

        if ($type === 'checkbox') {
            $checked = isset($post[$k]);
            if ($required && !$checked) {
                $errors[] = ($k === 'declaration' || $k === 'oath')
                    ? 'Please tick the declaration at the end of the form to submit.'
                    : "$label is required.";
            }
            $values[$k] = $checked ? ($f['yes_text'] ?? 'Yes') : 'No';
            $pairs[] = ['key' => $k, 'label' => $label, 'value' => $values[$k]];
            continue;
        }

        $raw = $post[$k] ?? '';
        $val = is_array($raw) ? '' : trim((string) $raw);

        if ($val === '') {
            if ($required) $errors[] = "$label is required.";
        } else {
            switch ($type) {
                case 'select':
                case 'radio':
                    if (!in_array($val, $f['options'], true)) $errors[] = "Please choose a valid option for: $label.";
                    break;
                case 'number':
                    if (!ctype_digit($val) || (int) $val < ($f['min'] ?? 0) || (int) $val > ($f['max'] ?? 999)) {
                        $errors[] = "Please enter a valid number for: $label.";
                    }
                    break;
                case 'date':
                    $d = DateTime::createFromFormat('Y-m-d', $val);
                    if (!$d || $d->format('Y-m-d') !== $val) {
                        $errors[] = "Please enter a valid date for: $label.";
                    } elseif (!empty($f['past']) && $d > new DateTime('today')) {
                        $errors[] = "$label cannot be in the future.";
                    }
                    break;
                case 'tel':
                    if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $val)) $errors[] = "Please enter a valid number for: $label.";
                    break;
                default: // text, textarea
                    $max = $f['max'] ?? ($type === 'textarea' ? 1500 : 150);
                    if (mb_strlen($val) > $max) $errors[] = "$label is too long (max $max characters).";
                    if (isset($f['min']) && mb_strlen($val) < $f['min']) $errors[] = "$label is too short (at least {$f['min']} characters).";
            }
        }

        $values[$k] = $val;
        $pairs[] = ['key' => $k, 'label' => $label, 'value' => $val === '' ? '—' : $val];
    }

    if (isset($def['extra_validate'])) {
        $def['extra_validate']($values, $errors);
    }

    return [$pairs, $values];
}

/** Table of a submitted form's answers, for staff/admin. */
function render_request_details($formDataJson, $fallbackPurpose = '', $fallbackNotes = '') {
    $data = $formDataJson ? json_decode($formDataJson, true) : null;

    if (!$data || empty($data['fields'])) {
        echo '<p class="text-muted small">This request was filed before the built-in forms were added, so only the basic details are available.</p>';
        echo '<table class="table table-sm"><tbody>';
        echo '<tr><th style="width:35%">Purpose</th><td>' . rf_e($fallbackPurpose) . '</td></tr>';
        if ($fallbackNotes !== '' && $fallbackNotes !== null) echo '<tr><th>Additional notes</th><td>' . nl2br(rf_e($fallbackNotes)) . '</td></tr>';
        echo '</tbody></table>';
        return;
    }

    if (!empty($data['title'])) echo '<p class="fw-semibold mb-2">' . rf_e($data['title']) . '</p>';
    echo '<table class="table table-sm table-bordered align-middle"><tbody>';
    foreach ($data['fields'] as $row) {
        echo '<tr><th class="bg-light" style="width:38%">' . rf_e($row['label']) . '</th><td>' . nl2br(rf_e($row['value'])) . '</td></tr>';
    }
    echo '</tbody></table>';
}
