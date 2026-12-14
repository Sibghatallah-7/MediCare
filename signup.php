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
    <meta name="description" content="Request access to the MediCare pharmacy management workspace.">
    <title>Request an Account | MediCare</title>
    <script>(function(){try{if(localStorage.getItem('medicare.theme.guest')==='glassy-v2')document.documentElement.dataset.theme='glassy-v2';}catch(error){}})();</script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="/Semester%20Project/assets/css/style.css?v=<?=e($styleVersion)?>" rel="stylesheet">
    <link href="/Semester%20Project/assets/css/glassy-v2.css?v=<?=e($glassyStyleVersion)?>" rel="stylesheet">
    <link href="/Semester%20Project/assets/css/public.css?v=<?=e($publicStyleVersion)?>" rel="stylesheet">
</head>
<body class="login-page public-auth-page">
    <a class="public-auth-home" href="/Semester%20Project/home.php"><i class="fa-solid fa-arrow-left me-2"></i>Back to MediCare</a>
    <main class="auth-layout">
        <section class="auth-card signup-card">
            <a class="auth-brand" href="/Semester%20Project/home.php"><span class="brand-icon"><i class="fa-solid fa-heart-pulse"></i></span><span>MediCare<small>Smart Pharmacy Management</small></span></a>
            <div class="auth-intro">
                <p class="public-eyebrow">MediCare team access</p>
                <h1>Create your MediCare account</h1>
                <p>Access is managed by your pharmacy administrator to protect staff accounts and pharmacy data.</p>
            </div>
            <div class="account-request-notice" role="status">
                <span class="request-notice-icon"><i class="fa-solid fa-user-shield"></i></span>
                <div><h2>Public registration is not available</h2><p>Please ask your pharmacy administrator to create an account for you. Administrators can add authorized team members from the Users area.</p></div>
            </div>
            <a class="btn btn-primary auth-submit" href="/Semester%20Project/login.php">Continue to sign in <i class="fa-solid fa-arrow-right ms-2"></i></a>
            <p class="auth-switch">Looking for MediCare? <a href="/Semester%20Project/home.php">Explore the platform</a></p>
        </section>
        <aside class="auth-aside signup-aside"><div class="auth-aside-icon"><i class="fa-solid fa-shield-halved"></i></div><p class="public-eyebrow">Access by invitation</p><h2>Every account is created through your pharmacy team.</h2><p>This keeps access aligned with existing pharmacy roles. Public visitors cannot create administrator or pharmacist accounts.</p><div class="auth-assurance"><i class="fa-solid fa-user-lock"></i><span>Role-based permissions remain protected</span></div></aside>
    </main>
    <script src="/Semester%20Project/assets/js/public.js?v=<?=e($publicScriptVersion)?>"></script>
</body>
</html>
