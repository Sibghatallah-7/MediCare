<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

$error = '';
$styleVersion = (string)filemtime(__DIR__ . '/assets/css/style.css');
$glassyStyleVersion = (string)filemtime(__DIR__ . '/assets/css/glassy-v2.css');
$publicStyleVersion = (string)filemtime(__DIR__ . '/assets/css/public.css');
$publicScriptVersion = (string)filemtime(__DIR__ . '/assets/js/public.js');
if (!empty($_SESSION['user_id'])) {
    $activeUser = db()->prepare('SELECT is_active FROM users WHERE id=?');
    $activeUser->execute([(int)$_SESSION['user_id']]);
    if ((int)$activeUser->fetchColumn() === 1) {
        redirect('/Semester%20Project/index.php');
    }
    $_SESSION = [];
    session_regenerate_id(true);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Invalid session. Please try again.';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $stmt = db()->prepare('SELECT * FROM users WHERE email = ? AND is_active = 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['profile_picture'] = $user['profile_picture'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['initiated'] = true;
            $_SESSION['last_activity'] = time();
            audit(db(), 'login', 'User logged in', (int)$user['id']);
            redirect('/Semester%20Project/index.php');
        }
        $error = 'Invalid email or password.';
    }
}
?>
<!doctype html>
<html lang="en" data-theme-key="medicare.theme.guest"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sign in | MediCare</title><script>(function(){try{if(localStorage.getItem('medicare.theme.guest')==='glassy-v2')document.documentElement.dataset.theme='glassy-v2';}catch(error){}})();</script><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet"><link href="/Semester%20Project/assets/css/style.css?v=<?=e($styleVersion)?>" rel="stylesheet"><link href="/Semester%20Project/assets/css/glassy-v2.css?v=<?=e($glassyStyleVersion)?>" rel="stylesheet"><link href="/Semester%20Project/assets/css/public.css?v=<?=e($publicStyleVersion)?>" rel="stylesheet"></head>
<body class="login-page public-auth-page"><a class="public-auth-home" href="/Semester%20Project/home.php"><i class="fa-solid fa-arrow-left me-2"></i>Back to MediCare</a>
<main class="auth-layout"><section class="auth-card">
<a class="auth-brand" href="/Semester%20Project/home.php"><span class="brand-icon"><i class="fa-solid fa-heart-pulse"></i></span><span>MediCare<small>Pharmacy management</small></span></a>
<div class="auth-intro"><p class="public-eyebrow">Secure workspace access</p><h1>Welcome back to MediCare</h1><p>Sign in to access your pharmacy management dashboard.</p></div>
<?php if ($error): ?><div class="alert alert-danger py-2" role="alert"><?=e($error)?></div><?php endif; ?>
<form method="post" class="auth-form"><?=csrf_field()?><label class="form-label" for="email">Email address</label><div class="input-group"><span class="input-group-text"><i class="fa-solid fa-envelope"></i></span><input class="form-control" id="email" type="email" name="email" required autocomplete="username" placeholder="name@pharmacy.com" value="<?=e($_POST['email'] ?? '')?>"></div>
<label class="form-label mt-3" for="password">Password</label><div class="input-group"><span class="input-group-text"><i class="fa-solid fa-lock"></i></span><input class="form-control" id="password" type="password" name="password" required autocomplete="current-password" placeholder="Enter your password"><button class="btn password-toggle" type="button" data-password-toggle="password" aria-label="Show password"><i class="fa-regular fa-eye"></i></button></div>
<button class="btn btn-primary auth-submit" type="submit">Sign in <i class="fa-solid fa-arrow-right ms-2"></i></button></form>
<p class="auth-switch">Need an account? <a href="/Semester%20Project/signup.php">Request access</a></p>
</section><aside class="auth-aside"><div class="auth-aside-icon"><i class="fa-solid fa-shield-heart"></i></div><p class="public-eyebrow">Trusted pharmacy operations</p><h2>Your daily workflow, organized in one place.</h2><p>Manage stock, sales, patient records, and reports through your authorized MediCare account.</p><div class="auth-assurance"><i class="fa-solid fa-lock"></i><span>Protected access for authorized pharmacy staff</span></div></aside></main>
<script src="/Semester%20Project/assets/js/public.js?v=<?=e($publicScriptVersion)?>"></script></body></html>
