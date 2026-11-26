<?php
require_once __DIR__ . '/../config/config.php';
requireRole('admin');

$stmt = $pdo->query('SELECT setting_key, setting_value FROM system_settings');
$settings = [];
foreach ($stmt as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$pageTitle = 'Settings';
$activeMenu = 'settings';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4">
    <div class="card-body">
        <div id="settingsAlert"></div>
        <form id="settingsForm" enctype="multipart/form-data">
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label">School Name</label>
                    <input type="text" name="school_name" class="form-control" value="<?= e($settings['school_name'] ?? '') ?>">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">School Address</label>
                    <input type="text" name="school_address" class="form-control" value="<?= e($settings['school_address'] ?? '') ?>">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">School Phone</label>
                    <input type="text" name="school_phone" class="form-control" value="<?= e($settings['school_phone'] ?? '') ?>">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">School Email</label>
                    <input type="email" name="school_email" class="form-control" value="<?= e($settings['school_email'] ?? '') ?>">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">School Principal</label>
                    <input type="text" name="school_principal" class="form-control" maxlength="100" value="<?= e($settings['school_principal'] ?? '') ?>">
                    <div class="form-text">Printed on the Result Paper certification.</div>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label">Default Academic Year</label>
                    <input type="text" name="default_academic_year" class="form-control" value="<?= e($settings['default_academic_year'] ?? '') ?>">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label">Voter ID Prefix</label>
                    <input type="text" name="voter_id_prefix" class="form-control" value="<?= e($settings['voter_id_prefix'] ?? 'SNU26') ?>">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label">Candidate ID Prefix</label>
                    <input type="text" name="candidate_id_prefix" class="form-control" value="<?= e($settings['candidate_id_prefix'] ?? 'SNUC26') ?>">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label">School Logo</label>
                    <input type="file" name="school_logo" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                    <?php if (!empty($settings['school_logo'])): ?>
                        <img src="<?= e(UPLOAD_URL_SCHOOL . '/' . $settings['school_logo']) ?>" class="mt-2" style="height:60px;">
                    <?php endif; ?>
                </div>
            </div>
            <button type="submit" class="btn btn-primary mt-4"><i class="bi bi-save"></i> Save Settings</button>
        </form>
    </div>
</div>

<div class="card rounded-4 mt-3">
    <div class="card-body">
        <h6 class="fw-bold mb-1"><i class="bi bi-envelope-at"></i> Email Service (Gmail SMTP)</h6>
        <p class="text-muted small mb-2">Sends the "Forgot Password" codes to students' emails. Set it up in <code>config/mail.php</code> (Gmail address + App Password). Free Gmail sends about 500 emails per day.</p>
        <div class="mb-3">
            <?php if (mailConfigured()): ?>
                <span class="badge bg-success"><i class="bi bi-check-circle"></i> Configured</span>
                <span class="small text-muted ms-1">Sender: <strong><?= e(MAIL_USERNAME) ?></strong></span>
            <?php else: ?>
                <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i> Not set up</span>
                <span class="small text-muted ms-1">Forgot Password will not work until the Gmail address and App Password are added.</span>
            <?php endif; ?>
        </div>
        <div id="mailAlert"></div>
        <form id="mailTestForm" class="row g-2 align-items-end" style="max-width:560px;">
            <div class="col-8">
                <label class="form-label small">Send a test email to</label>
                <input type="email" name="to" class="form-control" placeholder="your@email.com" required>
            </div>
            <div class="col-4"><button class="btn btn-outline-primary w-100" id="btnTestMail"><i class="bi bi-send"></i> Send Test Email</button></div>
        </form>
    </div>
</div>

<?php
$extraScripts = '<script>
document.getElementById("mailTestForm").addEventListener("submit", async function (ev) {
    ev.preventDefault();
    const btn = document.getElementById("btnTestMail"); btn.disabled = true; btn.innerHTML = "Sending...";
    const fd = new FormData(this); fd.append("action", "test_mail");
    const res = await SJS.api(SJS.baseUrl + "/api/settings.php", { method: "POST", body: fd });
    btn.disabled = false; btn.innerHTML = `<i class="bi bi-send"></i> Send Test Email`;
    const box = document.createElement("div");
    box.className = "alert py-2 alert-" + (res.success ? "success" : "danger");
    box.textContent = res.message;
    document.getElementById("mailAlert").replaceChildren(box);
});
document.getElementById("settingsForm").addEventListener("submit", async function (ev) {
    ev.preventDefault();
    const fd = new FormData(this);
    const res = await SJS.api(SJS.baseUrl + "/api/settings.php", { method: "POST", body: fd });
    document.getElementById("settingsAlert").innerHTML = res.success
        ? `<div class="alert alert-success py-2">${res.message}</div>`
        : `<div class="alert alert-danger py-2">${res.message}</div>`;
    if (res.success) setTimeout(() => location.reload(), 1200);
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
