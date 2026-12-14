<?php
function render_header(string $title = 'MediCare'): void
{
    $name = $_SESSION['name'] ?? 'User';
    $role = ucfirst((string)($_SESSION['role'] ?? ''));
    $base = '/Semester%20Project';
    $themeKey = 'medicare.theme.' . ((int)($_SESSION['user_id'] ?? 0) > 0 ? (int)$_SESSION['user_id'] : 'guest');
    $cssVersion = (string)filemtime(__DIR__ . '/../assets/css/style.css');
    $glassyCssVersion = (string)filemtime(__DIR__ . '/../assets/css/glassy-v2.css');
    echo '<!doctype html><html lang="en" data-theme-key="' . e($themeKey) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' | MediCare</title>';
    echo '<script>(function(){try{if(localStorage.getItem(' . json_encode($themeKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ')==="glassy-v2")document.documentElement.dataset.theme="glassy-v2";}catch(error){}})();</script>';
    echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
    echo '<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">';
    echo '<link href="' . $base . '/assets/css/style.css?v=' . e($cssVersion) . '" rel="stylesheet">';
    echo '<link href="' . $base . '/assets/css/glassy-v2.css?v=' . e($glassyCssVersion) . '" rel="stylesheet"></head><body>';
    $unread = 0;
    try {
        $unread = (int)db()->query('SELECT COUNT(*) FROM notifications WHERE is_read=0')->fetchColumn();
    } catch (Throwable $e) {
        $unread = 0;
    }
    echo '<div class="app-shell"><aside class="sidebar" id="sidebar"><a class="brand" href="' . $base . '/index.php"><span class="brand-icon"><i class="fa-solid fa-heart-pulse"></i></span><span>MediCare</span></a>';
    echo '<nav class="sidebar-nav">';
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $items = [
        ['Dashboard','fa-grid-2','/index.php'],
        ['Medicines','fa-pills','/medicines/index.php'],
        ['Inventory','fa-boxes-stacked','/inventory/index.php'],
        ['Purchases','fa-truck-ramp-box','/purchases/index.php'],
        ['Suppliers','fa-building','/suppliers/index.php'],
        ['Patients','fa-user-injured','/patients/index.php'],
        ['Point of Sale','fa-cash-register','/sales/pos.php'],
        ['Sales','fa-file-invoice-dollar','/sales/index.php'],
        ['Reports','fa-chart-line','/reports/index.php'],
        ['Notifications','fa-bell','/notifications/index.php'],
        ['Settings','fa-gear','/admin/settings.php'],
        ['Users','fa-users-gear','/admin/users.php'],
        ['Audit Logs','fa-list-check','/admin/audit.php'],
    ];
    foreach ($items as [$label,$icon,$path]) {
        if (in_array($path, ['/admin/settings.php','/admin/users.php','/admin/audit.php'], true) && ($_SESSION['role'] ?? '') !== 'admin') {
            continue;
        }
        $href = $base . $path;
        $active = str_starts_with($requestPath, $href) ? ' active' : '';
        echo '<a class="' . $active . '" href="' . $href . '"><i class="fa-solid ' . $icon . '"></i><span>' . e($label) . '</span></a>';
    }
    echo '</nav></aside><div class="main-panel"><header class="topbar"><button class="btn sidebar-toggle" id="sidebarToggle" aria-label="Toggle sidebar"><i class="fa-solid fa-bars"></i></button>';
    echo '<div class="topbar-title"><strong>MediCare</strong><span>Pharmacy Operations</span></div>';
    echo '<div class="topbar-actions"><div class="role-chip">' . e($role) . '</div><a class="topbar-notification" href="' . $base . '/notifications/index.php" title="Notifications"><i class="fa-solid fa-bell"></i>' . ($unread ? '<span class="notification-dot"></span>' : '') . '</a><button class="btn theme-toggle" id="themeToggle" type="button" aria-pressed="false" title="Activate Glassy Dashboard V2"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><span>Glassy UI V2</span></button>';
    $picture = (string)($_SESSION['profile_picture'] ?? '');
    $avatar = $picture !== ''
        ? '<img class="avatar" src="' . e($base . '/uploads/profiles/' . rawurlencode($picture)) . '" alt="">'
        : '<span class="avatar">' . e(strtoupper(substr($name, 0, 1))) . '</span>';
    $identity = $avatar . '<span class="user-identity"><strong>' . e($name) . '</strong><small>' . e($role) . '</small></span>';
    if (($_SESSION['role'] ?? '') === 'admin') {
        echo '<div class="dropdown user-menu"><button class="user-menu-toggle dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">' . $identity . '</button><div class="dropdown-menu dropdown-menu-end"><a class="dropdown-item" href="' . $base . '/admin/account.php"><i class="fa-solid fa-user-gear me-2"></i>My Account</a></div></div>';
    } else {
        echo '<div class="user-menu">' . $identity . '</div>';
    }
    echo '<form method="post" action="' . $base . '/logout.php">' . csrf_field() . '<button class="btn logout-button" title="Logout"><i class="fa-solid fa-right-from-bracket"></i></button></form></div></header><main class="content">';
}
function render_footer(): void
{
    $jsVersion = (string)filemtime(__DIR__ . '/../assets/js/app.js');
    echo '</main></div></div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script src="https://cdn.jsdelivr.net/npm/chart.js"></script><script src="/Semester%20Project/assets/js/app.js?v=' . e($jsVersion) . '"></script></body></html>';
}
