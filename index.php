<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect(role_home());
}

// =========================================================
// HANDLE LOGIN
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    verify_csrf('index.php');

    // Residents can log in with either their email or their mobile number.
    $identifier = trim(clean($conn, $_POST['login_id'] ?? ''));
    $password = $_POST['password'];

    $MAX_ATTEMPTS = 5;
    $LOCKOUT_MINUTES = 15;

    $stmt = $conn->prepare("
        SELECT
            user_id,
            first_name,
            last_name,
            email,
            password,
            role,
            status,
            email_verified,
            id_status,
            id_review_notes,
            failed_attempts,
            locked_until
        FROM users
        WHERE email = ? OR phone = ?
        LIMIT 1
    ");

    $stmt->bind_param('ss', $identifier, $identifier);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($identifier !== '' && $result->num_rows === 1) {

        $user = $result->fetch_assoc();
        $isLocked = !empty($user['locked_until']) && strtotime($user['locked_until']) > time();

        // Check account status
        if ($user['status'] !== 'active') {

            set_flash(
                'danger',
                'Your account has been disabled. Please contact the barangay office.'
            );

        // Check login throttle lockout
        } elseif ($isLocked) {

            $minutesLeft = ceil((strtotime($user['locked_until']) - time()) / 60);
            set_flash(
                'danger',
                "Too many failed login attempts. This account is locked — please try again in about $minutesLeft minute(s)."
            );

        // Check password
        } elseif (password_verify($password, $user['password'])) {

            // Email verification is optional (not all residents have/use email
            // reliably), so it no longer blocks login — only ID approval does.

            // Check admin ID verification before allowing login.
            // Admin/staff accounts are created pre-approved by design.
            if ($user['id_status'] === 'pending') {

                set_flash(
                    'warning',
                    'Your account is awaiting ID verification by barangay staff. Please wait for approval, or visit the barangay office if this is taking longer than expected.'
                );
                redirect('index.php#login');

            } elseif ($user['id_status'] === 'rejected') {

                $reason = $user['id_review_notes'] ? ' Reason: ' . $user['id_review_notes'] : '';
                set_flash(
                    'danger',
                    'Your ID verification was not approved.' . $reason . ' Please visit the barangay office to resolve this.'
                );
                redirect('index.php#login');
            }

            // Successful login — reset throttle counters.
            $reset = $conn->prepare("UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE user_id = ?");
            $reset->bind_param('i', $user['user_id']);
            $reset->execute();

            // Regenerate session ID for security
            session_regenerate_id(true);

            $_SESSION['user_id']    = $user['user_id'];
            $_SESSION['first_name'] = $user['first_name'];
            $_SESSION['last_name']  = $user['last_name'];
            $_SESSION['role']       = $user['role'];

            log_activity(
                $conn,
                $user['user_id'],
                'Logged in'
            );

            // Redirect based on role
            if ($user['role'] === 'admin') {
                redirect('admin/index.php');
            } elseif ($user['role'] === 'staff') {
                redirect('staff/index.php');
            } else {
                redirect('request.php');
            }

        } else {

            // Wrong password — increment the throttle counter.
            $attempts = $user['failed_attempts'] + 1;

            if ($attempts >= $MAX_ATTEMPTS) {
                $lock = $conn->prepare("UPDATE users SET failed_attempts = ?, locked_until = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE user_id = ?");
                $lock->bind_param('iii', $attempts, $LOCKOUT_MINUTES, $user['user_id']);
                $lock->execute();

                set_flash(
                    'danger',
                    "Too many failed login attempts. This account is now locked for $LOCKOUT_MINUTES minutes."
                );
            } else {
                $upd = $conn->prepare("UPDATE users SET failed_attempts = ? WHERE user_id = ?");
                $upd->bind_param('ii', $attempts, $user['user_id']);
                $upd->execute();

                $remaining = $MAX_ATTEMPTS - $attempts;
                set_flash(
                    'danger',
                    "Incorrect email or password. $remaining attempt(s) remaining before this account is temporarily locked."
                );
            }
        }

    } else {

        set_flash(
            'danger',
            'Incorrect email or password.'
        );
    }

    redirect('index.php#login');
}


// =========================================================
// HOMEPAGE DATA
// =========================================================

$announcements = $conn->query("
    SELECT *
    FROM announcements
    WHERE is_active = 1
    ORDER BY created_at DESC
    LIMIT 4
");

$services = $conn->query("
    SELECT *
    FROM document_services
    WHERE is_active = 1
    ORDER BY service_name
    LIMIT 6
");

$facilities = $conn->query("
    SELECT *
    FROM facilities
    WHERE is_active = 1
    ORDER BY facility_name
    LIMIT 3
");


// =========================================================
// PAGE SETTINGS
// =========================================================

$page_title = "Home";
$full_width_page = true;

include __DIR__ . '/includes/header.php';
?>


<!-- =====================================================
     HERO
     ===================================================== -->

<section class="home-hero">

    <div class="home-hero-overlay"></div>

    <div class="container hero-inner">

        <div class="hero-text-content">

            <span class="hero-kicker">
                BARANGAY DAANG BAKAL
            </span>

            <h1>
                Welcome to Barangay Daang Bakal
            </h1>

            <p class="hero-lead">
                Fast, efficient, and reliable e-services for all residents.
            </p>

            <div class="hero-actions">

                <a href="#services-preview" class="btn-home-primary">
                    Explore E-Services
                    <i class="bi bi-arrow-right"></i>
                </a>

                <a href="#login" class="btn-home-outline">
                    Resident Login
                </a>

            </div>

        </div>

    </div>

</section>


<!-- =====================================================
     QUICK ACCESS
     ===================================================== -->

<section class="quick-section">

    <div class="container">

        <div class="row g-4 quick-row">


            <!-- RESIDENTS -->

            <div class="col-lg-4">

                <div class="quick-card-home">

                    <div class="quick-icon-home">
                        <i class="bi bi-people-fill"></i>
                    </div>

                    <div>

                        <h3>RESIDENTS</h3>

                        <ul>

                            <li>
                                <a href="register.php">
                                    Create an account
                                </a>
                            </li>

                            <li>
                                <a href="#services-preview">
                                    Request documents
                                </a>
                            </li>

                            <li>
                                <a href="request.php?form=facility">
                                    Reserve a facility
                                </a>
                            </li>

                            <li>
                                <a href="#login">
                                    Track your transactions
                                </a>
                            </li>

                        </ul>

                    </div>

                </div>

            </div>


            <!-- E-SERVICES -->

            <div class="col-lg-4">

                <div class="quick-card-home">

                    <div class="quick-icon-home">
                        <i class="bi bi-file-earmark-text-fill"></i>
                    </div>

                    <div>

                        <h3>E-SERVICES</h3>

                        <ul>

                            <li>
                                <a href="#services-preview">
                                    Barangay certificates
                                </a>
                            </li>

                            <li>
                                <a href="#services-preview">
                                    Clearances & permits
                                </a>
                            </li>

                            <li>
                                <a href="#services-preview">
                                    Online service requests
                                </a>
                            </li>

                            <li>
                                <a href="#login">
                                    Check request status
                                </a>
                            </li>

                        </ul>

                    </div>

                </div>

            </div>


            <!-- COMMUNITY -->

            <div class="col-lg-4">

                <div class="quick-card-home">

                    <div class="quick-icon-home">
                        <i class="bi bi-megaphone-fill"></i>
                    </div>

                    <div>

                        <h3>COMMUNITY</h3>

                        <ul>

                            <li>
                                <a href="#announcements">
                                    Latest announcements
                                </a>
                            </li>

                            <li>
                                <a href="request.php?form=facility">
                                    Community facilities
                                </a>
                            </li>

                            <li>
                                <a href="#about-portal">
                                    About the portal
                                </a>
                            </li>

                            <li>
                                <a href="#login">
                                    Resident login
                                </a>
                            </li>

                        </ul>

                    </div>

                </div>

            </div>

        </div>

    </div>

</section>


<!-- =====================================================
     ANNOUNCEMENTS
     ===================================================== -->

<section class="home-news" id="announcements">

    <div class="container">

        <div class="section-heading-home">

            <div>

                <span>
                    LATEST FROM THE BARANGAY
                </span>

                <h2>
                    News & Announcements
                </h2>

            </div>

            <a
                href="announcements.php"
                class="home-text-link"
            >
                View all announcements
                <i class="bi bi-arrow-right"></i>
            </a>

        </div>


        <?php if ($announcements && $announcements->num_rows > 0): ?>

            <div class="news-grid-home">

                <?php
                $news_index = 0;

                while ($a = $announcements->fetch_assoc()):

                    $news_index++;
                ?>

                    <article
                        class="news-tile <?= $news_index === 1 ? 'news-featured' : '' ?> <?= $a['image_path'] ? 'news-tile-photo' : '' ?>"
                        <?php if ($a['image_path']): ?>
                            style="background-image: linear-gradient(180deg, rgba(10,20,40,0.15), rgba(8,20,40,0.88)), url('<?= htmlspecialchars(upload_url($a['image_path'])) ?>');"
                        <?php endif; ?>
                    >

                        <?php if (!$a['image_path']): ?>
                        <div class="news-tile-icon">

                            <i class="bi <?= $news_index === 1
                                ? 'bi-megaphone-fill'
                                : 'bi-newspaper'
                            ?>"></i>

                        </div>
                        <?php endif; ?>


                        <div class="news-tile-content">

                            <small>
                                <?= date(
                                    'F d, Y',
                                    strtotime($a['created_at'])
                                ) ?>
                            </small>


                            <h3>
                                <?= htmlspecialchars($a['title']) ?>
                            </h3>


                            <p>
                                <?= htmlspecialchars(
                                    mb_strimwidth(
                                        strip_tags($a['content']),
                                        0,
                                        $news_index === 1 ? 150 : 95,
                                        '...'
                                    )
                                ) ?>
                            </p>

                        </div>

                    </article>

                <?php endwhile; ?>

            </div>

        <?php else: ?>

            <div class="empty-news-home">

                <i class="bi bi-newspaper"></i>

                <p>
                    No announcements have been posted yet.
                </p>

            </div>

        <?php endif; ?>

    </div>

</section>


<!-- =====================================================
     SERVICES
     ===================================================== -->

<section class="services-home" id="services-preview">

    <div class="container">

        <div class="section-heading-home light-heading">

            <div>

                <span>
                    ONLINE PUBLIC SERVICES
                </span>

                <h2>
                    What can we help you with?
                </h2>

            </div>


            <a
                href="our_services.php"
                class="home-text-link"
            >
                View all services
                <i class="bi bi-arrow-right"></i>
            </a>

        </div>


        <div class="row g-3">

            <?php while ($s = $services->fetch_assoc()): ?>

                <div class="col-md-6 col-lg-4">

                    <a
                        href="our_services.php#svc-<?= (int) $s['service_id'] ?>"
                        class="service-tile-home"
                    >

                        <span class="service-tile-icon">
                            <i class="bi bi-file-earmark-check-fill"></i>
                        </span>


                        <span>

                            <strong>
                                <?= htmlspecialchars(
                                    $s['service_name']
                                ) ?>
                            </strong>

                            <small>
                                <?= htmlspecialchars(
                                    $s['description']
                                ) ?>
                            </small>

                        </span>


                        <i
                            class="bi bi-arrow-up-right service-arrow"
                        ></i>

                    </a>

                </div>

            <?php endwhile; ?>

        </div>

    </div>

</section>


<!-- =====================================================
     LOGIN
     ===================================================== -->

<section class="login-home" id="login">

    <div class="container">

        <div class="row align-items-center g-5">


            <!-- LOGIN DESCRIPTION -->

            <div class="col-lg-6">

                <span class="login-kicker">
                    RESIDENT PORTAL
                </span>


                <h2>
                    Ready to use barangay services online?
                </h2>


                <p>

                    Log in to submit requests, view your
                    transaction status, manage your profile,
                    and reserve available community facilities.

                </p>


                <p class="small-note">

                    <i class="bi bi-info-circle"></i>

                    Approved documents are released as hard
                    copies at the barangay office.

                </p>

            </div>


            <!-- LOGIN FORM -->

            <div class="col-lg-5 ms-auto">

                <div class="home-login-card">


                    <div class="login-card-top">

                        <span class="login-card-icon">

                            <i class="bi bi-person-circle"></i>

                        </span>


                        <div>

                            <h3>
                                Resident / Staff Login
                            </h3>

                            <p>
                                Sign in to continue
                            </p>

                        </div>

                    </div>


                    <form
                        method="POST"
                        action="index.php#login"
                    >

                        <?= csrf_field() ?>

                        <div class="mb-3">

                            <label class="home-label">
                                Email or Mobile Number
                            </label>

                            <input
                                type="text"
                                name="login_id"
                                class="form-control home-input"
                                autocomplete="username"
                                required
                            >

                        </div>


                        <div class="mb-3">

                            <label class="home-label">
                                Password
                            </label>

                            <input
                                type="password"
                                name="password"
                                class="form-control home-input"
                                required
                            >

                            <div class="text-end mt-1">
                                <a href="forgot_password.php" class="home-forgot-link">
                                    Forgot password?
                                </a>
                            </div>

                        </div>


                        <button
                            type="submit"
                            name="login"
                            class="btn btn-home-login w-100"
                        >

                            Login
                            <i class="bi bi-arrow-right"></i>

                        </button>


                    </form>


                    <div class="home-register">

                        Don't have an account?

                        <a href="register.php">
                            Register here
                        </a>

                    </div>


                </div>

            </div>

        </div>

    </div>

</section>


<!-- =====================================================
     ABOUT + FACILITIES
     ===================================================== -->

<section
    class="about-home"
    id="about-portal"
>

    <div class="container">

        <div class="row g-4 align-items-stretch">


            <!-- ABOUT -->

            <div class="col-lg-5">

                <div class="about-panel">

                    <span>
                        ABOUT THE PORTAL
                    </span>


                    <h2>
                        Better service for the community.
                    </h2>


                    <p>

                        The Barangay E-Services Portal helps
                        residents start common barangay
                        transactions online while keeping
                        official document release and applicable
                        fees at the barangay office.

                    </p>


                    <div class="about-stat-row">

                        <div>

                            <strong>
                                24/7
                            </strong>

                            <small>
                                Request access
                            </small>

                        </div>


                        <div>

                            <strong>
                                FREE
                            </strong>

                            <small>
                                Online submission
                            </small>

                        </div>


                        <div>

                            <strong>
                                SECURE
                            </strong>

                            <small>
                                Account access
                            </small>

                        </div>

                    </div>

                    <a href="about.php" class="home-text-link mt-3">
                        Learn more about us
                        <i class="bi bi-arrow-right"></i>
                    </a>

                </div>

            </div>


            <!-- FACILITIES -->

            <div class="col-lg-7">

                <div class="facility-panel">


                    <div class="facility-panel-head">

                        <div>

                            <span>
                                COMMUNITY FACILITIES
                            </span>

                            <h3>
                                Available for reservation
                            </h3>

                        </div>


                        <a href="request.php?form=facility">

                            View facilities

                            <i class="bi bi-arrow-right"></i>

                        </a>

                    </div>


                    <div class="facility-list-home">

                        <?php while ($f = $facilities->fetch_assoc()): ?>

                            <div class="facility-row-home">


                                <div class="facility-row-icon">

                                    <i class="bi bi-building"></i>

                                </div>


                                <div class="facility-row-info">

                                    <strong>
                                        <?= htmlspecialchars(
                                            $f['facility_name']
                                        ) ?>
                                    </strong>

                                    <small>

                                        Capacity:
                                        <?= (int)$f['capacity'] ?>
                                        persons

                                    </small>

                                </div>


                                <i class="bi bi-chevron-right"></i>

                            </div>

                        <?php endwhile; ?>

                    </div>


                </div>

            </div>


        </div>

    </div>

</section>


<?php
include __DIR__ . '/includes/footer.php';
?>