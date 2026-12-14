<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    $user = current_user();
    if ($user && (int)$user['is_active'] === 1) {
        redirect('/Semester%20Project/index.php');
    }
    $_SESSION = [];
    session_regenerate_id(true);
}

$styleVersion = (string)filemtime(__DIR__ . '/assets/css/style.css');
$glassyStyleVersion = (string)filemtime(__DIR__ . '/assets/css/glassy-v2.css');
$publicStyleVersion = (string)filemtime(__DIR__ . '/assets/css/public.css');
$publicScriptVersion = (string)filemtime(__DIR__ . '/assets/js/public.js');
?>
<!doctype html>
<html lang="en" data-theme-key="medicare.theme.guest">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="MediCare brings pharmacy inventory, sales, patient records, and reporting together in one management workspace.">
    <title>MediCare | Pharmacy Management</title>
    <script>(function(){try{if(localStorage.getItem('medicare.theme.guest')==='glassy-v2')document.documentElement.dataset.theme='glassy-v2';}catch(error){}})();</script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="/Semester%20Project/assets/css/style.css?v=<?=e($styleVersion)?>" rel="stylesheet">
    <link href="/Semester%20Project/assets/css/glassy-v2.css?v=<?=e($glassyStyleVersion)?>" rel="stylesheet">
    <link href="/Semester%20Project/assets/css/public.css?v=<?=e($publicStyleVersion)?>" rel="stylesheet">
</head>
<body class="public-site">
<header class="public-header">
    <div class="public-nav-wrap">
        <a class="public-brand" href="#home" aria-label="MediCare home">
            <span class="brand-icon"><i class="fa-solid fa-heart-pulse"></i></span>
            <span>MediCare<small>Smart Pharmacy Management</small></span>
        </a>
        <button class="public-nav-toggle" type="button" aria-expanded="false" aria-controls="publicNav" aria-label="Open navigation">
            <i class="fa-solid fa-bars"></i>
        </button>
        <nav class="public-nav" id="publicNav" aria-label="Main navigation">
            <a href="#home">Home</a>
            <a href="#about">About Us</a>
            <a href="#features">Features</a>
            <a href="#services">Services</a>
            <a href="#contact">Contact Us</a>
        </nav>
        <div class="public-nav-actions">
            <a class="public-login-link" href="/Semester%20Project/login.php">Login</a>
            <a class="btn btn-primary public-nav-signup" href="/Semester%20Project/signup.php">Sign Up</a>
        </div>
    </div>
</header>

<main>
    <section class="public-hero public-section" id="home">
        <div class="public-container public-hero-grid">
            <div class="public-hero-copy">
                <span class="public-pill"><i class="fa-solid fa-circle-check"></i> Pharmacy operations, made clearer</span>
                <h1>Smarter pharmacy management, <span>better healthcare operations.</span></h1>
                <p>Manage medicines, inventory, sales, patient records, and pharmacy operations through one clear, connected workspace.</p>
                <div class="public-hero-actions">
                    <a class="btn btn-primary public-cta-button" href="/Semester%20Project/signup.php">Get Started <i class="fa-solid fa-arrow-right ms-2"></i></a>
                    <a class="btn public-secondary-button" href="/Semester%20Project/login.php"><i class="fa-solid fa-right-to-bracket me-2"></i>Login to MediCare</a>
                </div>
                <div class="public-trust-note"><i class="fa-solid fa-shield-halved"></i><span>Secure, role-based access for pharmacy teams</span></div>
            </div>
            <div class="public-hero-art" aria-label="Illustration of the MediCare pharmacy dashboard" role="img">
                <div class="art-glow art-glow-one"></div><div class="art-glow art-glow-two"></div>
                <div class="hero-dashboard">
                    <div class="hero-window-bar"><span class="hero-window-brand"><span class="hero-window-logo"><i class="fa-solid fa-heart-pulse"></i></span>MediCare</span><span class="hero-window-dots"><i></i><i></i><i></i></span></div>
                    <div class="hero-window-body">
                        <div class="hero-window-sidebar"><b></b><i class="active"></i><i></i><i></i><i></i><i></i></div>
                        <div class="hero-window-content">
                            <span class="hero-mini-label">PHARMACY OVERVIEW</span><strong class="hero-mini-heading">Good morning</strong>
                            <div class="hero-mini-stats"><div><i class="fa-solid fa-pills"></i><span>Medicines</span><b>Managed</b></div><div><i class="fa-solid fa-chart-line"></i><span>Sales</span><b>Tracked</b></div></div>
                            <div class="hero-mini-chart"><div class="hero-chart-heading"><span>Revenue overview</span><i class="fa-solid fa-ellipsis"></i></div><div class="hero-chart-bars"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></div><div class="hero-chart-line"><i></i><i></i><i></i><i></i></div></div>
                            <div class="hero-mini-alert"><span class="hero-alert-icon"><i class="fa-solid fa-box-open"></i></span><span><b>Inventory insights</b><small>Stay informed about stock levels</small></span><i class="fa-solid fa-arrow-right"></i></div>
                        </div>
                    </div>
                </div>
                <div class="hero-float-card hero-float-stock"><span><i class="fa-solid fa-boxes-stacked"></i></span><div><small>Inventory</small><b>In control</b></div><i class="fa-solid fa-check"></i></div>
                <div class="hero-float-card hero-float-expiry"><span><i class="fa-solid fa-calendar-check"></i></span><div><small>Expiry tracking</small><b>Stay ahead</b></div></div>
                <div class="hero-art-caption"><span class="hero-caption-mark"><i class="fa-solid fa-heart-pulse"></i></span><span><b>One connected workspace</b><small>Designed for everyday pharmacy work</small></span></div>
            </div>
        </div>
        <div class="public-container public-hero-foot"><span>Everything your pharmacy team needs to stay organized</span><div><i class="fa-solid fa-capsules"></i><i class="fa-solid fa-receipt"></i><i class="fa-solid fa-users"></i><i class="fa-solid fa-chart-pie"></i></div></div>
    </section>

    <section class="public-section public-about" id="about">
        <div class="public-container public-about-grid">
            <div class="public-about-visual">
                <div class="about-orbit about-orbit-one"></div><div class="about-orbit about-orbit-two"></div>
                <div class="about-emblem"><i class="fa-solid fa-heart-pulse"></i><span class="about-emblem-plus">+</span></div>
                <div class="about-note about-note-left"><i class="fa-solid fa-clipboard-check"></i><span>Organized operations</span></div>
                <div class="about-note about-note-right"><i class="fa-solid fa-shield-heart"></i><span>Team-focused access</span></div>
            </div>
            <div class="public-section-copy">
                <span class="public-eyebrow">About MediCare</span>
                <h2>Bring your everyday pharmacy work into focus.</h2>
                <p>MediCare is a smart pharmacy management platform designed to simplify everyday pharmacy operations. It helps pharmacy administrators and pharmacists manage medicine inventory, monitor expiry dates, process sales, maintain patient records, and generate business reports through a centralized system.</p>
                <div class="about-points"><span><i class="fa-solid fa-check"></i>Clear inventory visibility</span><span><i class="fa-solid fa-check"></i>Connected sales and purchasing</span><span><i class="fa-solid fa-check"></i>Useful operational reports</span></div>
                <a class="public-text-link" href="#features">Explore the features <i class="fa-solid fa-arrow-right"></i></a>
            </div>
        </div>
    </section>

    <section class="public-section public-features" id="features">
        <div class="public-container">
            <div class="public-section-heading"><span class="public-eyebrow">One organized workspace</span><h2>Tools for the work pharmacies do every day.</h2><p>Purposeful features that help teams manage daily operations with more confidence.</p></div>
            <div class="public-feature-grid">
                <article class="public-feature-card"><span class="feature-icon feature-blue"><i class="fa-solid fa-pills"></i></span><h3>Medicine Management</h3><p>Manage medicine records, categories, manufacturers, and active product details.</p></article>
                <article class="public-feature-card"><span class="feature-icon feature-teal"><i class="fa-solid fa-boxes-stacked"></i></span><h3>Smart Inventory</h3><p>Review medicine quantities, batch-level stock, and reorder levels in one place.</p></article>
                <article class="public-feature-card"><span class="feature-icon feature-violet"><i class="fa-solid fa-calendar-xmark"></i></span><h3>Expiry Tracking</h3><p>Identify expired and upcoming-expiry batches to support timely stock review.</p></article>
                <article class="public-feature-card"><span class="feature-icon feature-orange"><i class="fa-solid fa-cash-register"></i></span><h3>Point of Sale</h3><p>Process pharmacy sales, record payments, and produce printable invoices.</p></article>
                <article class="public-feature-card"><span class="feature-icon feature-rose"><i class="fa-solid fa-user-injured"></i></span><h3>Patient Records</h3><p>Maintain patient details and review relevant purchase history with authorized access.</p></article>
                <article class="public-feature-card"><span class="feature-icon feature-cyan"><i class="fa-solid fa-truck-ramp-box"></i></span><h3>Suppliers &amp; Purchases</h3><p>Keep supplier details and received purchase records connected to inventory.</p></article>
                <article class="public-feature-card"><span class="feature-icon feature-indigo"><i class="fa-solid fa-chart-column"></i></span><h3>Reports &amp; Analytics</h3><p>Review sales, revenue, inventory, and business activity through reports.</p></article>
                <article class="public-feature-card"><span class="feature-icon feature-green"><i class="fa-solid fa-bell"></i></span><h3>Notifications &amp; Alerts</h3><p>Keep low-stock and medicine-expiry alerts visible to the pharmacy team.</p></article>
            </div>
        </div>
    </section>

    <section class="public-section public-services" id="services">
        <div class="public-container">
            <div class="public-section-heading"><span class="public-eyebrow">How it works</span><h2>Simple steps. A clearer daily workflow.</h2><p>Get to the right operational information without unnecessary complexity.</p></div>
            <div class="public-steps">
                <article class="public-step"><span class="step-number">01</span><span class="step-icon"><i class="fa-solid fa-key"></i></span><h3>Access your account</h3><p>Sign in securely with an account provided by your pharmacy administrator.</p></article>
                <div class="step-connector"><i class="fa-solid fa-arrow-right"></i></div>
                <article class="public-step"><span class="step-number">02</span><span class="step-icon"><i class="fa-solid fa-layer-group"></i></span><h3>Manage pharmacy operations</h3><p>Use your authorized modules for medicines, inventory, sales, and more.</p></article>
                <div class="step-connector"><i class="fa-solid fa-arrow-right"></i></div>
                <article class="public-step"><span class="step-number">03</span><span class="step-icon"><i class="fa-solid fa-chart-line"></i></span><h3>Monitor your business</h3><p>Review activity, stock alerts, transactions, and operational reports.</p></article>
            </div>
        </div>
    </section>

    <section class="public-section public-contact" id="contact">
        <div class="public-container public-contact-card">
            <div><span class="public-eyebrow">Get started with MediCare</span><h2>Ready to simplify your pharmacy management?</h2><p>Bring your pharmacy operations together with MediCare. Ask your pharmacy administrator to create an authorized account.</p></div>
            <div class="public-contact-actions"><a class="btn btn-light public-contact-signup" href="/Semester%20Project/signup.php">Get Started <i class="fa-solid fa-arrow-right ms-2"></i></a><a href="/Semester%20Project/login.php">Already have access? Sign in</a></div>
            <span class="contact-decoration contact-decoration-one"></span><span class="contact-decoration contact-decoration-two"></span>
        </div>
    </section>
</main>

<footer class="public-footer">
    <div class="public-container public-footer-main">
        <div class="public-footer-brand"><a class="public-brand" href="#home"><span class="brand-icon"><i class="fa-solid fa-heart-pulse"></i></span><span>MediCare<small>Smart Pharmacy Management</small></span></a><p>A connected workspace for pharmacy inventory, sales, patient records, and day-to-day operations.</p></div>
        <div class="public-footer-links"><h3>Explore</h3><a href="#about">About Us</a><a href="#features">Features</a><a href="#services">How it works</a><a href="#contact">Contact Us</a></div>
        <div class="public-footer-links"><h3>Account</h3><a href="/Semester%20Project/login.php">Login</a><a href="/Semester%20Project/signup.php">Request an account</a><span>Accounts are provided by your pharmacy administrator.</span></div>
    </div>
    <div class="public-container public-footer-bottom"><span>&copy; <?=date('Y')?> MediCare. Pharmacy operations workspace.</span><a href="#home">Back to top <i class="fa-solid fa-arrow-up ms-1"></i></a></div>
</footer>
<script src="/Semester%20Project/assets/js/public.js?v=<?=e($publicScriptVersion)?>"></script>
</body>
</html>
