<?php
// Protected pages must never be served from the browser cache (Back button after logout requires login again).
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}
/**
 * Opens the HTML shell: head, header, role-based sidebar, and the
 * app-content wrapper. Every protected page includes this after calling
 * requireRole()/requireLogin() and setting $pageTitle / $activeMenu.
 */

$pageTitle  = $pageTitle ?? 'Dashboard';
$activeMenu = $activeMenu ?? '';
$role       = currentRole();
$schoolName = getSetting($pdo, 'school_name', 'Somali National University Galmudug Branch');
$schoolLogo = getSetting($pdo, 'school_logo', '');
$schoolLogoUrl = $schoolLogo ? UPLOAD_URL_SCHOOL . '/' . $schoolLogo : null;

function navActive(string $key, string $active): string
{
    return $key === $active ? ' active' : '';
}

// Sidebar structure: sections of items; an item with 'children' is a collapsible group.
// NOTE: working variables are prefixed $__ to avoid clobbering variables of the including page.
$__base = BASE_URL;
if ($role === 'admin') {
    $__nav = [
        ['heading' => 'Main'],
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'href' => "$__base/admin/dashboard.php"],
        // Voting results: Social Affairs Officer only (not the Chairperson).
        ['label' => 'Voting Results', 'icon' => 'vote', 'children' => [
            ['key' => 'live_results', 'label' => 'Live Results', 'href' => "$__base/admin/results.php"],
            ['key' => 'result_paper', 'label' => 'Result Paper', 'href' => "$__base/admin/result_paper.php"],
            ['key' => 'result_poster', 'label' => 'Result Poster', 'href' => "$__base/admin/result_poster.php"],
        ]],
        ['heading' => 'Management'],
        ['key' => 'students', 'label' => 'Students', 'icon' => 'graduation-cap', 'href' => "$__base/admin/students.php"],
        ['key' => 'chairpersons', 'label' => 'Chairpersons', 'icon' => 'shield-check', 'href' => "$__base/admin/chairpersons.php"],
        ['key' => 'attendance_takers', 'label' => 'Attendance Takers', 'icon' => 'clipboard-check', 'href' => "$__base/admin/attendance_takers.php"],
        ['key' => 'candidates', 'label' => 'Candidates', 'icon' => 'user-check', 'href' => "$__base/admin/candidates.php"],
        ['label' => 'Organization', 'icon' => 'landmark', 'children' => [
            ['key' => 'org_faculties', 'label' => 'Faculties', 'href' => "$__base/admin/faculties.php"],
            ['key' => 'org_batches', 'label' => 'Batches', 'href' => "$__base/admin/batches.php"],
        ]],
        ['label' => 'Attendance', 'icon' => 'calendar-check', 'children' => [
            ['key' => 'attendance_take', 'label' => 'Take Attendance', 'href' => "$__base/admin/attendance_take.php"],
            ['key' => 'attendance_reports', 'label' => 'Attendance Reports', 'href' => "$__base/admin/attendance_reports.php"],
        ]],
        ['key' => 'sms', 'label' => 'Send SMS', 'icon' => 'message-square-text', 'href' => "$__base/admin/sms.php"],
        ['heading' => 'Election'],
        ['label' => 'Election', 'icon' => 'award', 'children' => [
            ['key' => 'elections', 'label' => 'Elections', 'href' => "$__base/admin/elections.php"],
            ['key' => 'positions', 'label' => 'Positions', 'href' => "$__base/admin/positions.php"],
        ]],
        ['heading' => 'System'],
        ['label' => 'Settings', 'icon' => 'settings', 'children' => [
            ['key' => 'settings', 'label' => 'General Settings', 'href' => "$__base/admin/settings.php"],
            ['key' => 'users', 'label' => 'Users', 'href' => "$__base/admin/users.php"],
        ]],
    ];
    // Dedicated menu item for resetting all voting results: shown to the owner admin (Najiib) only.
    if (canResetVotes()) {
        $__nav[] = ['key' => 'reset_votes', 'label' => 'Reset Votes', 'icon' => 'rotate-ccw', 'href' => "$__base/admin/reset_votes.php"];
    }
    $__profileUrl  = "$__base/admin/profile.php";
    $__settingsUrl = "$__base/admin/settings.php";
    // Director: view only — the dashboard and the three result pages (see enforceDirectorScope()).
    if (isDirector()) {
        $__nav = array_slice($__nav, 0, 3);
        $__settingsUrl = $__profileUrl;
    }
} elseif ($role === 'student') {
    $__nav = [
        ['heading' => 'Main'],
        // The Chairperson uses the same dashboard as the Social Affairs Officer.
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'href' => isChairperson($pdo) ? "$__base/admin/dashboard.php" : "$__base/student/dashboard.php"],
        ['key' => 'vote', 'label' => 'Vote Now', 'icon' => 'vote', 'href' => "$__base/student/vote.php"],
    ];
    // Chairperson (second level after the Social Affairs Officer) — same student login.
    if (isChairperson($pdo)) {
        $__nav[] = ['heading' => 'Chairperson'];
        $__nav[] = ['label' => 'Voting Results', 'icon' => 'vote', 'children' => [
            ['key' => 'live_results', 'label' => 'Live Results', 'href' => "$__base/admin/results.php"],
            ['key' => 'result_paper', 'label' => 'Result Paper', 'href' => "$__base/admin/result_paper.php"],
            ['key' => 'result_poster', 'label' => 'Result Poster', 'href' => "$__base/admin/result_poster.php"],
        ]];
        $__nav[] = ['label' => 'Election', 'icon' => 'award', 'children' => [
            ['key' => 'elections', 'label' => 'Elections', 'href' => "$__base/admin/elections.php"],
            ['key' => 'positions', 'label' => 'Positions', 'href' => "$__base/admin/positions.php"],
        ]];
        $__nav[] = ['key' => 'students', 'label' => 'Students', 'icon' => 'graduation-cap', 'href' => "$__base/admin/students.php"];
        $__nav[] = ['key' => 'candidates', 'label' => 'Candidates', 'icon' => 'user-check', 'href' => "$__base/admin/candidates.php"];
        $__nav[] = ['key' => 'attendance_takers', 'label' => 'Attendance Takers', 'icon' => 'clipboard-check', 'href' => "$__base/admin/attendance_takers.php"];
        $__nav[] = ['label' => 'Attendance', 'icon' => 'calendar-check', 'children' => [
            ['key' => 'attendance_take', 'label' => 'Take Attendance', 'href' => "$__base/admin/attendance_take.php"],
            ['key' => 'attendance_reports', 'label' => 'Attendance Reports', 'href' => "$__base/admin/attendance_reports.php"],
        ]];
        $__nav[] = ['key' => 'sms', 'label' => 'Send SMS', 'icon' => 'message-square-text', 'href' => "$__base/admin/sms.php"];
    } elseif (isAttendanceTaker($pdo)) {
        // A student who is an Attendance Taker (Election Committee) also takes attendance — same login.
        $__nav[] = ['heading' => 'Election Committee'];
        $__nav[] = ['key' => 'attendance_take', 'label' => 'Take Attendance', 'icon' => 'calendar-check', 'href' => "$__base/attendance/take.php"];
        $__nav[] = ['key' => 'check_attendance', 'label' => 'Check Attendance', 'icon' => 'user-x', 'href' => "$__base/attendance/check.php"];
    }
    // My Profile (own picture) and Change Password are in the top navbar menu (the name / picture button).
    $__profileUrl = $__settingsUrl = "$__base/student/profile.php";
} else {
    $__nav = [];
    $__profileUrl = $__settingsUrl = "$__base/auth/login.php";
}

$__displayName = $_SESSION['username'] ?? 'User';
$__positionTitle = null;
$__photoUrl = null;
$__defaultAvatar = null;
if ($role === 'admin') {
    $__stmt = $pdo->prepare('SELECT full_name, photo, position_title FROM users WHERE id = ?');
    $__stmt->execute([currentUserId()]);
    if ($__row = $__stmt->fetch()) {
        if ($__row['full_name']) $__displayName = $__row['full_name'];
        $__defaultAvatar = adminImageUrl($__row['photo']);
        $__positionTitle = $__row['position_title'] ?: null;
    }
} elseif ($role === 'student') {
    $__stmt = $pdo->prepare('SELECT student_name AS name, gender, photo FROM students WHERE user_id = ?');
    $__stmt->execute([currentUserId()]);
    if ($__row = $__stmt->fetch()) {
        $__displayName = $__row['name'];
        $__defaultAvatar = studentPhotoUrl($__row['photo'], $__row['gender']);
    }
}
$__avatar = $__photoUrl ?: $__defaultAvatar ?: 'https://ui-avatars.com/api/?background=16A34A&color=ffffff&bold=true&name=' . urlencode($__displayName);
$__roleLabel = $__positionTitle ?? ($role === 'admin' ? 'Social Affairs Officer' : ucfirst(str_replace('_', ' ', $role)));
// A student who is standing in the election shows the title "Candidate" instead of "Student".
if ($role === 'student' && getMyCandidateId($pdo)) {
    $__roleLabel = 'Candidate';
}
if ($role === 'student' && isAttendanceTaker($pdo)) {
    $__roleLabel = 'Attendance Taker';
}
if ($role === 'student' && isChairperson($pdo)) {
    $__roleLabel = 'Chairperson';
}
$__firstName = explode(' ', trim($__displayName))[0];

// Header notifications (admin only): real, computed from current data.
$__notifs = [];
if ($role === 'admin') {
    $__election = getCurrentElection($pdo);
    if ($__election) {
        $__notifs[] = ['icon' => 'vote', 'text' => 'Election in progress: ' . $__election['election_name'], 'href' => "$__base/admin/result_paper.php"];
    }
    $__activeStudents = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE status='Active'")->fetchColumn();
    $__markedToday = (int) $pdo->query("SELECT COUNT(DISTINCT student_id) FROM attendance WHERE attendance_date = CURDATE()")->fetchColumn();
    if ($__activeStudents > $__markedToday && !isDirector()) {
        $__notifs[] = ['icon' => 'calendar-x', 'text' => ($__activeStudents - $__markedToday) . " students have no attendance recorded today", 'href' => "$__base/admin/attendance_take.php"];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>/img/logo/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= BASE_URL ?>/img/logo/favicon-192.png">
    <link rel="apple-touch-icon" href="<?= BASE_URL ?>/img/logo/apple-touch-icon.png">
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="<?= e(csrfToken()) ?>">
<meta name="base-url" content="<?= e(BASE_URL) ?>">
<title><?= e($pageTitle) ?> | <?= e($schoolName) ?></title>
<script>
try {
    var __r = document.documentElement;
    if (localStorage.getItem('sjsSidebarCollapsed') === '1') __r.classList.add('sidebar-collapsed');
    if (localStorage.getItem('sjsTheme') === 'dark') __r.setAttribute('data-bs-theme', 'dark');
} catch (e) {}
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/app.css?v=<?= filemtime(__DIR__ . '/../assets/css/app.css') ?>">
</head>
<body>
<div class="print-header">
    <?php if ($schoolLogoUrl): ?><img src="<?= e($schoolLogoUrl) ?>" alt="" class="print-logo"><?php endif; ?>
    <h4><?= e($schoolName) ?></h4>
    <small>Students Voting Management System &mdash; <?= e($pageTitle) ?></small>
    <hr>
</div>

<div class="app-shell">
    <aside class="offcanvas-lg offcanvas-start app-sidebar" tabindex="-1" id="appSidebar">
        <div class="offcanvas-header d-lg-none">
            <span class="fw-bold">Menu</span>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column p-0">
            <div class="sidebar-brand">
                <?php if ($schoolLogoUrl): ?>
                    <img src="<?= e($schoolLogoUrl) ?>" alt="<?= e($schoolName) ?> logo" class="logo-badge">
                <?php else: ?>
                    <div class="logo-badge"><i data-lucide="graduation-cap"></i></div>
                <?php endif; ?>
                <div class="brand-text">
                    <strong title="<?= e($schoolName) ?>"><?= e(getSetting($pdo, 'school_short_name', 'SNU-GM')) ?></strong>
                    <small>Voting Management System</small>
                </div>
            </div>

            <div class="sidebar-user">
                <div class="avatar-wrap">
                    <img src="<?= e($__avatar) ?>" alt="User photo">
                    <span class="online-dot" title="Online"></span>
                </div>
                <div class="user-text">
                    <div class="name" title="<?= e($__displayName) ?>"><?= e($__firstName) ?></div>
                    <div class="role"><?= e($__roleLabel) ?> &middot; Online</div>
                </div>
            </div>

            <nav class="sidebar-nav flex-grow-1 overflow-auto">
            <?php foreach ($__nav as $__item): ?>
                <?php if (isset($__item['heading'])): ?>
                    <div class="nav-heading"><span><?= e($__item['heading']) ?></span></div>
                <?php elseif (isset($__item['children'])):
                    $__open = false;
                    foreach ($__item['children'] as $__c) { if ($__c['key'] === $activeMenu) $__open = true; }
                ?>
                    <div class="nav-group<?= $__open ? ' open' : '' ?>">
                        <button type="button" class="nav-link nav-group-toggle<?= $__open ? ' active-parent' : '' ?>" title="<?= e($__item['label']) ?>">
                            <i data-lucide="<?= e($__item['icon']) ?>"></i>
                            <span class="nav-text"><?= e($__item['label']) ?></span>
                            <i data-lucide="chevron-down" class="nav-chevron"></i>
                        </button>
                        <div class="nav-sub"><div class="nav-sub-inner">
                            <?php foreach ($__item['children'] as $__c): ?>
                                <a href="<?= e($__c['href']) ?>" class="nav-link nav-sublink<?= navActive($__c['key'], $activeMenu) ?>"><span class="nav-text"><?= e($__c['label']) ?></span></a>
                            <?php endforeach; ?>
                        </div></div>
                    </div>
                <?php else: ?>
                    <a href="<?= e($__item['href']) ?>" class="nav-link<?= navActive($__item['key'], $activeMenu) ?>" title="<?= e($__item['label']) ?>">
                        <i data-lucide="<?= e($__item['icon']) ?>"></i>
                        <span class="nav-text"><?= e($__item['label']) ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>

                <a href="<?= e(BASE_URL) ?>/auth/logout.php" class="nav-link nav-logout" title="Logout">
                    <i data-lucide="log-out"></i>
                    <span class="nav-text">Logout</span>
                </a>
            </nav>
        </div>
    </aside>

    <div class="app-main">
        <header class="app-topbar no-print">
            <div class="topbar-left">
                <button class="icon-btn" type="button" id="sidebarToggle" title="Toggle sidebar" aria-label="Toggle sidebar">
                    <i data-lucide="panel-left"></i>
                </button>
                <div class="page-heading">
                    <h1 class="page-title"><?= e($pageTitle) ?></h1>
                    <nav class="breadcrumb-mini" aria-label="breadcrumb">
                        <a href="<?= e(roleHomePath($role)) ?>">Home</a>
                        <span>/</span>
                        <span><?= e($pageTitle) ?></span>
                    </nav>
                </div>
            </div>

            <div class="topbar-center d-none d-md-block">
                <?php if ($role === 'admin' && !isDirector()): ?>
                <form class="global-search" id="globalSearchForm" role="search" autocomplete="off">
                    <i data-lucide="search"></i>
                    <input type="search" id="globalSearch" placeholder="Search students, candidates, faculties..." aria-label="Search">
                </form>
                <?php endif; ?>
            </div>

            <div class="topbar-right">
                <div class="dropdown">
                    <button class="icon-btn" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="Notifications" title="Notifications">
                        <i data-lucide="bell"></i>
                        <?php if (count($__notifs) > 0): ?><span class="icon-badge"><?= count($__notifs) ?></span><?php endif; ?>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shell-menu notif-menu">
                        <div class="menu-title">Notifications</div>
                        <?php if (empty($__notifs)): ?>
                            <div class="menu-empty">You're all caught up.</div>
                        <?php else: foreach ($__notifs as $__n): ?>
                            <a class="dropdown-item notif-item" href="<?= e($__n['href']) ?>"><i data-lucide="<?= e($__n['icon']) ?>"></i><span><?= e($__n['text']) ?></span></a>
                        <?php endforeach; endif; ?>
                    </div>
                </div>

                <div class="dropdown d-none d-sm-block">
                    <button class="icon-btn" type="button" data-bs-toggle="dropdown" aria-label="Messages" title="Messages">
                        <i data-lucide="mail"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shell-menu notif-menu">
                        <div class="menu-title">Messages</div>
                        <div class="menu-empty">No new messages.</div>
                    </div>
                </div>

                <button class="icon-btn" type="button" id="themeToggle" title="Toggle light / dark" aria-label="Toggle theme">
                    <i data-lucide="moon" class="theme-icon-light"></i>
                    <i data-lucide="sun" class="theme-icon-dark"></i>
                </button>
                <button class="icon-btn d-none d-md-inline-flex" type="button" id="fullscreenToggle" title="Fullscreen" aria-label="Fullscreen">
                    <i data-lucide="maximize"></i>
                </button>
                <?php if ($role === 'admin'): ?>
                <a class="icon-btn d-none d-md-inline-flex" href="<?= e($__settingsUrl) ?>" title="Settings" aria-label="Settings">
                    <i data-lucide="settings"></i>
                </a>
                <?php endif; ?>

                <span class="topbar-date d-none d-xl-inline"><?= e(date('D, M j, Y')) ?></span>

                <div class="dropdown">
                    <button class="user-btn" type="button" data-bs-toggle="dropdown" aria-label="User menu">
                        <img src="<?= e($__avatar) ?>" alt="">
                        <span class="user-meta d-none d-md-flex">
                            <span class="uname"><?= e($__displayName) ?></span>
                            <span class="role-badge"><?= e($__roleLabel) ?></span>
                        </span>
                        <i data-lucide="chevron-down" class="d-none d-md-inline"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shell-menu user-menu">
                        <div class="menu-user">
                            <strong><?= e($__displayName) ?></strong>
                            <span class="role-badge"><?= e($__roleLabel) ?></span>
                        </div>
                        <a class="dropdown-item" href="<?= e($__profileUrl) ?>"><i data-lucide="user"></i> My Profile</a>
                        <a class="dropdown-item" href="<?= e(BASE_URL) ?>/auth/change_password.php"><i data-lucide="key-round"></i> Change Password</a>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item text-danger" href="<?= e(BASE_URL) ?>/auth/logout.php"><i data-lucide="log-out"></i> Logout</a>
                    </div>
                </div>
            </div>
        </header>

        <main class="app-content">
            <?php foreach (getFlashes() as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
                    <?= e($f['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endforeach; ?>
