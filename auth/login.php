<?php
require_once __DIR__ . '/../config/config.php';

if (isLoggedIn()) {
    redirect(roleHomePath(currentRole()));
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $remember = !empty($_POST['remember']);

    if ($username === '') {
        $error = 'Fadlan geli username-kaaga ama ID-gaaga.';
    } elseif ($password === '') {
        $error = 'Fadlan geli password-kaaga.';
    } else {
        // No portal selector: the account's own stored role decides where it lands.
        $result = attemptLogin($pdo, $username, $password);
        if ($result['success']) {
            $user = $result['user'];
            if ($remember) {
                issueRememberToken($pdo, (int) $user['id']);
            }
            redirect(roleHomePath($user['role']));
        }
        $error = $result['message'];
    }
}

$schoolName = getSetting($pdo, 'school_name', 'Somali National University Galmudug Branch');
$schoolLogo = getSetting($pdo, 'school_logo', '');
$schoolLogoUrl = $schoolLogo ? UPLOAD_URL_SCHOOL . '/' . $schoolLogo : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>/img/logo/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= BASE_URL ?>/img/logo/favicon-192.png">
    <link rel="apple-touch-icon" href="<?= BASE_URL ?>/img/logo/apple-touch-icon.png">
<meta charset="UTF-8">
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Login | <?= e($schoolName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/login.css">
</head>
<body>
<div class="lp-wrapper">

    <?php $__campus = BASE_URL . '/assets/images/campus.jpg?v=' . @filemtime(BASE_PATH . '/assets/images/campus.jpg'); ?>
    <div class="lp-brand" role="img" aria-label="<?= e($schoolName) ?> campus entrance"
         style="background-image: linear-gradient(rgba(6,46,23,.08), rgba(6,46,23,.08)), url('<?= e($__campus) ?>');"></div>

    <div class="lp-form-side">
        <i class="fa-solid fa-leaf lp-leaf-corner tr" aria-hidden="true"></i>
        <i class="fa-solid fa-leaf lp-leaf-corner bl" aria-hidden="true"></i>
        <div class="lp-card">
            <div class="lp-icon-badge"><i class="fa-solid fa-check-to-slot" aria-hidden="true"></i></div>
            <h2>Ku soo dhowow!</h2>
            <p class="lp-subtitle">Gal si aad u isticmaasho Nidaamka Codeynta Ardayda</p>
            <div class="lp-divider"></div>

            <?php if (!empty($_GET['activated'])): ?>
                <div class="alert alert-success py-2" role="alert"><i class="fa-solid fa-circle-check"></i> Account-kaaga waa la hawlgeliyay. Ku gal Student ID-gaaga iyo password-kaaga cusub.</div>
            <?php endif; ?>
            <?php if (!empty($_GET['reset'])): ?>
                <div class="alert alert-success py-2" role="alert">Password-ka si guul leh ayaa loo beddelay. Fadlan ku gal password-kaaga cusub.</div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" id="loginForm" novalidate>
                <?= csrfField() ?>

                <div class="lp-field">
                    <label for="username">Username or ID</label>
                    <div class="lp-input-group">
                        <i class="fa-solid fa-user lp-icon" aria-hidden="true"></i>
                        <input type="text" name="username" id="username" class="form-control" placeholder="Enter Username or ID" required autofocus value="<?= e($_POST['username'] ?? ($_GET['u'] ?? '')) ?>">
                    </div>
                </div>

                <div class="lp-field">
                    <label for="password">Password</label>
                    <div class="lp-input-group">
                        <i class="fa-solid fa-lock lp-icon" aria-hidden="true"></i>
                        <input type="password" name="password" id="password" class="form-control" placeholder="Enter Password" style="padding-right:42px;" required>
                        <button type="button" class="lp-toggle-password" id="togglePassword" aria-label="Show password"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                    </div>
                </div>

                <div class="lp-options">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1">
                        <label class="form-check-label" for="remember">Remember Me</label>
                    </div>
                    <a href="<?= e(BASE_URL) ?>/auth/forgot_password.php">Forgot Password?</a>
                </div>

                <button type="submit" class="lp-btn-submit" id="submitBtn"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i> Login</button>
            </form>

            <div class="text-center mt-3" style="font-size:14px;">
                Arday cusub? <a href="<?= e(BASE_URL) ?>/auth/signup.php" style="color:#0B8F4D;font-weight:700;text-decoration:none;"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Sign Up</a>
                <div class="text-muted" style="font-size:12px;">Hawlgeli account-ka uu Guddiga Doorashada NAJUSGM kuu diiwaangeliyay.</div>
            </div>

            <div class="lp-card-footer">
                <hr>
                <div class="lp-auth-note">Kaliya dadka loo oggol yahay</div>
                <div class="lp-quote">&ldquo;Wadajir ayaan u dhisaynaa mustaqbal ifaya&rdquo;</div>
                <div class="lp-leaf-divider"><hr><i class="fa-solid fa-leaf" aria-hidden="true"></i><hr></div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(BASE_URL) ?>/assets/js/login.js"></script>
</body>
</html>
