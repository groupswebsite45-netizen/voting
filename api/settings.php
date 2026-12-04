<?php
/** System Settings API (admin only). */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireRole('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}
requireCsrf();

// "Send Test SMS" button: test mode stores it in the outbox, gateway mode really sends it.
if (($_POST['action'] ?? '') === 'test_sms') {
    $to = normalizePhone($_POST['to'] ?? '');
    if (!$to) jsonResponse(['success' => false, 'message' => PHONE_RULE], 422);
    $text = 'SNU-GM: Fariintan waa tijaabo. Nidaamka Codeynta Ardayda wuu diri karaa SMS. ' . date('d/m/Y H:i');
    if (sendSms($pdo, $to, $text)) {
        logActivity($pdo, currentUserId(), 'Test SMS', $to);
        jsonResponse(['success' => true, 'message' => smsMode() === 'test'
            ? 'Test mode: the SMS to ' . formatPhone($to) . ' was saved in the SMS Test Outbox (no real SMS was sent).'
            : 'Test SMS sent to ' . formatPhone($to) . '.']);
    }
    jsonResponse(['success' => false, 'message' => 'Sending failed: ' . smsLastError()], 422);
}

// Password asked before a notice is sent to ALL students (Send SMS). Stored hashed, never shown.
if (($_POST['action'] ?? '') === 'set_sms_pin') {
    $new = trim((string) ($_POST['new_pin'] ?? ''));
    if (!preg_match('/^\d{4,8}$/', $new)) jsonResponse(['success' => false, 'message' => 'Password-ku waa inuu noqdaa 4 ilaa 8 god oo lambar ah.'], 422);
    if ($new !== trim((string) ($_POST['confirm_pin'] ?? ''))) jsonResponse(['success' => false, 'message' => 'Labada password isma mid aha.'], 422);
    $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES ('sms_all_pin_hash', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
        ->execute([password_hash($new, PASSWORD_DEFAULT)]);
    $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES ('sms_all_pin_changed', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
        ->execute([date('Y-m-d H:i')]);
    logActivity($pdo, currentUserId(), 'SMS send-to-all password changed', '');
    jsonResponse(['success' => true, 'message' => 'Password-ka dirista dhammaan ardayda waa la beddelay.']);
}

// "Send Test Email" (kept for the optional Gmail setup in config/mail.php).
if (($_POST['action'] ?? '') === 'test_mail') {
    $to = strtolower(trim($_POST['to'] ?? ''));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) jsonResponse(['success' => false, 'message' => 'Enter a valid email address to send the test to.'], 422);
    if (!mailConfigured()) jsonResponse(['success' => false, 'message' => 'Email is not set up yet: put the Gmail address and App Password in config/mail.php.'], 422);
    require_once __DIR__ . '/../includes/otp.php';
    $html = emailFrame('Mudane/Marwo',
        '<p>Fariintani waxay xaqiijinaysaa in Nidaamka Codeynta Ardayda uu diri karo email. Code-yada dib-u-dejinta password-ka iyo hawlgelinta account-ka waxaa loo diri doonaa cinwaankan.</p>'
        . '<p style="color:#777;font-size:12px">La diray ' . date('d M Y H:i') . '</p>');
    if (sendMail($to, 'Nidaamka Codeynta Ardayda - xaqiijinta email-ka', $html)) {
        logActivity($pdo, currentUserId(), 'Test Email Sent', $to);
        jsonResponse(['success' => true, 'message' => "Test email sent to {$to}. Check the inbox (and the Spam folder)."]);
    }
    $err = mailLastError();
    $hint = match (true) {
        str_contains($err, '535') || stripos($err, 'Username and Password not accepted') !== false
            => 'Gmail rejected the login. Use the 16-letter App Password (not the normal Gmail password) and check the Gmail address.',
        stripos($err, 'Cannot connect') !== false
            => 'Could not reach smtp.gmail.com. Check the internet connection, firewall/antivirus, and that the PHP openssl extension is on.',
        default => 'Sending failed.',
    };
    jsonResponse(['success' => false, 'message' => $hint . ' (' . $err . ')'], 422);
}

$allowedKeys = ['school_name','school_address','school_phone','school_email','school_principal','default_academic_year','voter_id_prefix','candidate_id_prefix'];

try {
    $stmt = $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    foreach ($allowedKeys as $key) {
        if (isset($_POST[$key])) {
            $stmt->execute([$key, trim($_POST[$key])]);
        }
    }

    if (!empty($_FILES['school_logo']['name'])) {
        $logo = handlePhotoUpload($_FILES['school_logo'], UPLOAD_PATH_SCHOOL);
        if ($logo) {
            $stmt->execute(['school_logo', $logo]);
        }
    }

    logActivity($pdo, currentUserId(), 'Settings Updated', 'System settings changed');
    jsonResponse(['success' => true, 'message' => 'Settings updated successfully.']);
} catch (RuntimeException $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
} catch (PDOException $e) {
    error_log('Settings save failed: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Could not save settings.'], 422);
}
