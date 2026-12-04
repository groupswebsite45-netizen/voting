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
        <h6 class="fw-bold mb-1"><i class="bi bi-shield-lock"></i> Password-ka dirista SMS</h6>
        <p class="text-muted small mb-2">Fariin kasta oo laga dirayo bogga <strong>Send SMS</strong> (dhammaan ardayda, kulliyad, batch, musharaxiinta ama hal arday) password-kan ayaa la weydiinayaa ka hor dirista, si aan fariin si khalad ah ama cid aan loo ogolayn loogu dirin ardayda.</p>
        <div class="small mb-3">
            <?php if (empty($settings['sms_all_pin_hash'])): ?>
                <span class="badge bg-warning text-dark">Default</span> Hadda password-ku waa <strong><?= e(SMS_ALL_PIN_DEFAULT) ?></strong>. Beddel oo dooro mid adiga kuu gaar ah.
            <?php else: ?>
                <span class="badge bg-success">La beddelay</span> Password-ka waxaa la beddelay <?= e($settings['sms_all_pin_changed'] ?? '') ?>. Lama muujiyo, waayo si qarsoodi ah ayaa loo kaydiyay.
            <?php endif; ?>
        </div>
        <div id="pinAlert"></div>
        <form id="smsPinForm" class="row g-2 align-items-end" style="max-width:560px;" autocomplete="off">
            <div class="col-6 col-md-4">
                <label class="form-label small">Password cusub (4-8 god)</label>
                <input type="password" name="new_pin" class="form-control" inputmode="numeric" pattern="\d{4,8}" maxlength="8" autocomplete="new-password" required>
            </div>
            <div class="col-6 col-md-4">
                <label class="form-label small">Ku celi password-ka</label>
                <input type="password" name="confirm_pin" class="form-control" inputmode="numeric" pattern="\d{4,8}" maxlength="8" autocomplete="new-password" required>
            </div>
            <div class="col-12 col-md-4"><button class="btn btn-outline-primary w-100" id="btnPin"><i class="bi bi-save"></i> Kaydi password-ka</button></div>
        </form>
    </div>
</div>

<?php
$smsRows = [];
try { $smsRows = $pdo->query('SELECT phone, message, mode, status, error, created_at FROM sms_outbox ORDER BY id DESC LIMIT 25')->fetchAll(); } catch (Throwable $e) {}
?>
<div class="card rounded-4 mt-3">
    <div class="card-body">
        <h6 class="fw-bold mb-1"><i class="bi bi-phone"></i> SMS Service (Hormuud)</h6>
        <p class="text-muted small mb-2">Sign Up and Forgot Password codes are sent by SMS to the student's telephone number. Settings are in <code>config/sms.php</code>.</p>
        <div class="mb-3">
            <?php if (smsMode() === 'test'): ?>
                <span class="badge bg-warning text-dark"><i class="bi bi-flask"></i> Test mode</span>
                <span class="small text-muted ms-1">No real SMS is sent. Every code appears in the <strong>SMS Test Outbox</strong> below. Put your Hormuud API username, API PASSWORD and approved Sender ID in <code>config/sms.php</code> and set <code>SMS_MODE</code> to <code>'hormuud'</code>.</span>
            <?php elseif (smsMode() === 'hormuud'): ?>
                <span class="badge bg-success"><i class="bi bi-check-circle"></i> Hormuud SMS API</span>
                <span class="small text-muted ms-1">Real SMS are sent through <strong>smsapi.hormuud.com</strong> &middot; Sender ID <strong><?= e(SMS_SENDER_ID) ?></strong> &middot; API user <strong><?= e(HORMUUD_API_USERNAME !== '' ? HORMUUD_API_USERNAME : 'not set') ?></strong>.</span>
            <?php else: ?>
                <span class="badge bg-success"><i class="bi bi-check-circle"></i> Gateway mode</span>
                <span class="small text-muted ms-1">Real SMS are sent through <strong><?= e(parse_url(SMS_GATEWAY_URL, PHP_URL_HOST) ?: 'the gateway') ?></strong>.</span>
            <?php endif; ?>
        </div>
        <div id="smsAlert"></div>
        <form id="smsTestForm" class="row g-2 align-items-end" style="max-width:560px;">
            <div class="col-8">
                <label class="form-label small">Send a test SMS to</label>
                <input type="tel" name="to" class="form-control" placeholder="Telephone number" maxlength="16" inputmode="tel" required>
            </div>
            <div class="col-4"><button class="btn btn-outline-primary w-100" id="btnTestSms"><i class="bi bi-send"></i> Send Test SMS</button></div>
        </form>

        <h6 class="fw-bold mt-4 mb-2"><i class="bi bi-inbox"></i> SMS <?= smsMode() === 'test' ? 'Test Outbox' : 'Log' ?> <span class="text-muted small fw-normal">(last 25)</span></h6>
        <div class="table-responsive">
            <table class="table table-sm table-striped align-middle small mb-0">
                <thead><tr><th>Time</th><th>Phone</th><th>Message</th><th>Status</th></tr></thead>
                <tbody>
                <?php if (!$smsRows): ?>
                    <tr><td colspan="4" class="text-muted text-center py-3">No SMS yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($smsRows as $r): ?>
                    <tr>
                        <td class="text-nowrap"><?= e(date('d M H:i:s', strtotime($r['created_at']))) ?></td>
                        <td class="text-nowrap"><?= e(formatPhone($r['phone'])) ?></td>
                        <td><?= e($r['message']) ?></td>
                        <td><span class="badge <?= $r['status'] === 'Sent' ? 'bg-success' : ($r['status'] === 'Failed' ? 'bg-danger' : 'bg-warning text-dark') ?>"><?= e($r['status']) ?></span><?php if ($r['error']): ?><div class="text-danger" style="font-size:11px;max-width:260px"><?= e($r['error']) ?></div><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script>
document.getElementById("smsTestForm").addEventListener("submit", async function (ev) {
    ev.preventDefault();
    const btn = document.getElementById("btnTestSms"); btn.disabled = true; btn.innerHTML = "Sending...";
    const fd = new FormData(this); fd.append("action", "test_sms");
    const res = await SJS.api(SJS.baseUrl + "/api/settings.php", { method: "POST", body: fd });
    btn.disabled = false; btn.innerHTML = `<i class="bi bi-send"></i> Send Test SMS`;
    const box = document.createElement("div");
    box.className = "alert py-2 alert-" + (res.success ? "success" : "danger");
    box.textContent = res.message;
    document.getElementById("smsAlert").replaceChildren(box); if (res.success) setTimeout(() => location.reload(), 1200);
});
document.getElementById("smsPinForm").addEventListener("submit", async function (ev) {
    ev.preventDefault();
    const btn = document.getElementById("btnPin"); btn.disabled = true;
    const fd = new FormData(this); fd.append("action", "set_sms_pin");
    const res = await SJS.api(SJS.baseUrl + "/api/settings.php", { method: "POST", body: fd });
    btn.disabled = false;
    const box = document.createElement("div");
    box.className = "alert py-2 alert-" + (res.success ? "success" : "danger");
    box.textContent = res.message;
    document.getElementById("pinAlert").replaceChildren(box);
    if (res.success) { this.reset(); setTimeout(() => location.reload(), 1200); }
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
