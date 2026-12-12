<?php
require_once __DIR__ . '/../config/config.php';
requireRole('admin');

$pageTitle = 'Users';
$deletions = $pdo->query('SELECT id, letter_no, admin_id, username, full_name, position_title, reason, deleted_by_name, deleted_at FROM user_deletions ORDER BY deleted_at DESC, id DESC')->fetchAll();
$activeMenu = 'users';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div class="text-muted small"><i class="bi bi-info-circle"></i> Register the Social Affairs Officers here. Every new officer gets a <strong>5-digit password</strong> (like students). It is shown once after Register; give it to the officer, who can change it in Change Password.</div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#userModal" onclick="resetUserForm()"><i class="bi bi-person-plus"></i> Add Social Affairs Officer</button>
    </div>
</div>

<div class="card rounded-4">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-bordered table-striped align-middle w-100 users-table" id="usersTable">
                <thead><tr><th>No</th><th>Photo</th><th>ID</th><th>Username</th><th>Full Name</th><th>Position</th><th>Phone</th><th>Status</th><th class="no-print">Actions</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="card rounded-4 mt-3">
    <div class="card-body">
        <h6 class="fw-bold mb-1"><i class="bi bi-person-x"></i> Deleted Social Affairs Officers</h6>
        <p class="text-muted small mb-2">Every deleted account keeps a numbered confirmation letter. Open it to print or save it again.</p>
        <?php if (!$deletions): ?>
            <div class="text-muted small">No account has been deleted.</div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0 small">
                <thead><tr><th>Letter No</th><th>Officer</th><th>Position</th><th>Reason</th><th>Deleted by</th><th>Date</th><th class="no-print"></th></tr></thead>
                <tbody>
                <?php foreach ($deletions as $d): ?>
                    <tr>
                        <td class="text-nowrap"><?= e($d['letter_no']) ?></td>
                        <td><?= e($d['full_name'] ?: $d['username']) ?><div class="small text-muted"><?= e($d['username']) ?><?= $d['admin_id'] ? ' &middot; ' . e($d['admin_id']) : '' ?></div></td>
                        <td><?= e($d['position_title'] ?: '-') ?></td>
                        <td class="small"><?= e($d['reason']) ?></td>
                        <td><?= e($d['deleted_by_name']) ?></td>
                        <td class="text-nowrap"><?= e(date('d M Y, H:i', strtotime($d['deleted_at']))) ?></td>
                        <td class="no-print"><a class="btn btn-sm btn-outline-primary text-nowrap" href="<?= e(BASE_URL) ?>/admin/user_deletion_letter.php?id=<?= (int) $d['id'] ?>"><i class="bi bi-file-earmark-text"></i> Letter</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="deleteForm" autocomplete="off">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-trash3"></i> Delete Social Affairs Officer</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="d_id">
                    <div class="d-flex align-items-center gap-3 p-2 mb-3 border rounded-3 bg-light">
                        <img id="d_photo" src="" alt="" style="width:52px;height:52px;border-radius:50%;object-fit:cover;">
                        <div>
                            <div class="fw-bold" id="d_name"></div>
                            <div class="small text-muted" id="d_meta"></div>
                        </div>
                    </div>
                    <div class="alert alert-warning small py-2">
                        <i class="bi bi-exclamation-triangle"></i> The account is removed <strong>permanently</strong> and this person can no longer sign in.
                        Attendance, elections and other records they created stay in the system.
                        A numbered <strong>confirmation letter</strong> is produced for printing.
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="d_reason">Reason for removal</label>
                        <textarea name="reason" id="d_reason" class="form-control" rows="3" maxlength="500" required placeholder="e.g. The officer has finished their term at the Social Affairs Office."></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="d_password">Your password</label>
                        <input type="password" name="password" id="d_password" class="form-control" required inputmode="numeric" autocomplete="current-password" placeholder="Confirm with your own password">
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="d_agree" required>
                        <label class="form-check-label small" for="d_agree">I understand that this cannot be undone.</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger" id="deleteSubmitBtn"><i class="bi bi-trash3"></i> Delete and produce letter</button>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form id="userForm" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title" id="userModalTitle">Add Social Affairs Officer</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="userFormAlert"></div>
                    <input type="hidden" name="id" id="u_id">

                    <div class="avatar-block">
                        <label class="avatar-picker" for="u_photo" title="Click to choose a photo">
                            <img id="uPhotoPreview" src="<?= e(BASE_URL) ?>/img/avar.png" alt="Social Affairs Officer photo preview">
                            <span class="avatar-cam"><i class="bi bi-camera-fill"></i></span>
                        </label>
                        <input type="file" name="photo" id="u_photo" accept=".jpg,.jpeg,.png,.webp" hidden>
                        <div class="avatar-hint">Click the picture to upload a photo<br><span>JPG, PNG or WebP &middot; max 2MB &middot; default picture is used if none</span></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">ID</label>
                        <input type="text" id="u_admin_id" class="form-control" readonly placeholder="Auto-generated (SNUGM-AD26####)">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" name="username" id="u_username" class="form-control" required maxlength="50" pattern="[A-Za-z0-9._\-]{3,50}" placeholder="e.g. najiib">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="full_name" id="u_full_name" class="form-control" required maxlength="100" placeholder="Ahmed Jama Ali">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Position</label>
                        <select name="position_title" id="u_position" class="form-select">
                            <?php foreach (adminPositions() as $p): ?><option value="<?= e($p) ?>"><?= e($p) ?></option><?php endforeach; ?>
                        </select>
                        <div class="form-text">Shown to this user in their sidebar and profile.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Telephone Number</label>
                        <input type="tel" name="phone" id="u_phone" class="form-control" required inputmode="tel" maxlength="16" placeholder="Telephone number">
                        <div class="form-text">Forgot Password codes are sent to it by SMS.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="u_status" class="form-select"><option value="Active">Active</option><option value="Inactive">Inactive</option></select>
                    </div>
                    <p class="text-muted small mb-0" id="u_pwNote"><i class="bi bi-key"></i> A <strong>5-digit password</strong> is created and shown to you after Register.</p>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary" id="userSubmitBtn">Register</button>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="pwShowModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content text-center">
            <div class="modal-body p-4">
                <i class="bi bi-key-fill text-success" style="font-size:2.4rem;"></i>
                <h6 class="fw-bold mt-2" id="pwShowTitle"></h6>
                <div class="small text-muted mt-3">Username</div>
                <div class="fw-semibold" id="pwShowUser"></div>
                <div class="small text-muted mt-3">Password (5 lambar)</div>
                <div class="fw-bold" id="pwShowPw" style="font-size:2rem;letter-spacing:.3em;"></div>
                <p class="small text-muted mt-3 mb-3">Hal mar ayaa la muujinayaa. U dhiib officer-ka; wuxuu ku beddeli karaa <b>Change Password</b>.</p>
                <div class="d-flex gap-2 justify-content-center">
                    <button type="button" class="btn btn-outline-primary btn-sm" id="pwCopy"></button>
                    <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script>
let usersTable;
const AVATAR = SJS.baseUrl + "/img/avar.png";
const ME_ID = ' . (int) currentUserId() . ';
const OWNER = ' . json_encode(VOTE_RESET_OWNER_USERNAME) . ';
const esc = v => { const d = document.createElement("div"); d.textContent = v == null ? "" : v; return d.innerHTML; };
const rowById = id => usersTable.rows().data().toArray().find(r => String(r.id) === String(id));

document.getElementById("u_photo").addEventListener("change", function () {
    const f = this.files[0];
    if (!f) return;
    if (f.size > 2 * 1024 * 1024) { SJS.toast("Photo must be 2MB or smaller.", "error"); this.value = ""; return; }
    document.getElementById("uPhotoPreview").src = URL.createObjectURL(f);
});
document.getElementById("u_phone").addEventListener("input", function () { this.value = this.value.replace(/[^\d+ ]/g, "").slice(0, 16); });

function resetUserForm() {
    document.getElementById("userForm").reset();
    document.getElementById("u_id").value = "";
    document.getElementById("u_admin_id").value = "";
    document.getElementById("u_username").readOnly = false;
    document.getElementById("u_pwNote").classList.remove("d-none");
    document.getElementById("uPhotoPreview").src = AVATAR;
    document.getElementById("userModalTitle").textContent = "Add Social Affairs Officer";
    document.getElementById("userSubmitBtn").textContent = "Register";
    document.getElementById("userFormAlert").innerHTML = "";
}

function editAdmin(id) {
    const r = rowById(id);
    resetUserForm();
    document.getElementById("userModalTitle").textContent = "Edit Social Affairs Officer";
    document.getElementById("userSubmitBtn").textContent = "Save";
    document.getElementById("u_id").value = r.id;
    document.getElementById("u_admin_id").value = r.admin_id || "";
    document.getElementById("u_username").value = r.username;
    document.getElementById("u_username").readOnly = true;
    document.getElementById("u_full_name").value = r.full_name || "";
    document.getElementById("u_position").value = r.position_title || "Social Affairs Office";
    if (!document.getElementById("u_position").value) document.getElementById("u_position").selectedIndex = 0;
    document.getElementById("u_phone").value = r.phone ? "0" + r.phone : "";
    document.getElementById("u_status").value = r.status;
    document.getElementById("u_pwNote").classList.add("d-none");
    document.getElementById("uPhotoPreview").src = r.photo ? SJS.baseUrl + "/uploads/admins/" + r.photo : AVATAR;
    new bootstrap.Modal(document.getElementById("userModal")).show();
}

function toggleUser(id, name) {
    SJS.confirmAction(`Change active/inactive status for ${name}?`, async () => {
        const fd = new FormData(); fd.append("action","toggle"); fd.append("id", id);
        const res = await SJS.api(SJS.baseUrl + "/api/users.php", { method: "POST", body: fd });
        SJS.toast(res.message, res.success ? "success" : "error");
        if (res.success) usersTable.ajax.reload(null, false);
    });
}
function resetPassword(id, name) {
    SJS.confirmAction(`Reset the password for ${name}?`, async () => {
        const fd = new FormData(); fd.append("action","reset_password"); fd.append("id", id);
        const res = await SJS.api(SJS.baseUrl + "/api/users.php", { method: "POST", body: fd });
        if (res.success && res.password) showPassword(res.username, res.password, "Password-ka waa la beddelay");
        else SJS.toast(res.message, res.success ? "success" : "error");
    });
}
function deleteAdmin(id) {
    const r = rowById(id);
    const f = document.getElementById("deleteForm");
    f.reset();
    f.querySelectorAll(".is-invalid").forEach(el => el.classList.remove("is-invalid"));
    f.querySelectorAll(".invalid-feedback").forEach(el => el.remove());
    document.getElementById("d_id").value = r.id;
    document.getElementById("d_photo").src = r.photo ? SJS.baseUrl + "/uploads/admins/" + r.photo : AVATAR;
    document.getElementById("d_name").textContent = r.full_name || r.username;
    document.getElementById("d_meta").textContent = [r.admin_id, r.username, r.position_title].filter(Boolean).join(" \u00b7 ");
    new bootstrap.Modal(document.getElementById("deleteModal")).show();
}
document.getElementById("deleteForm").addEventListener("submit", async function (ev) {
    ev.preventDefault();
    const fd = new FormData(this); fd.append("action", "delete");
    const btn = document.getElementById("deleteSubmitBtn"); btn.disabled = true;
    const res = await SJS.api(SJS.baseUrl + "/api/users.php", { method: "POST", body: fd });
    btn.disabled = false;
    if (res.success) {
        bootstrap.Modal.getInstance(document.getElementById("deleteModal")).hide();
        SJS.toast(res.message, "success");
        window.location.href = res.letter_url;
    } else if (!res.errors) {
        SJS.toast(res.message, "error");
    }
});
function showPassword(user, pw, title) {
    document.getElementById("pwShowTitle").textContent = title;
    document.getElementById("pwShowUser").textContent = user;
    document.getElementById("pwShowPw").textContent = pw;
    document.getElementById("pwCopy").innerHTML = `<i class="bi bi-clipboard"></i> Copy`;
    new bootstrap.Modal(document.getElementById("pwShowModal")).show();
}
document.getElementById("pwCopy").addEventListener("click", async function () {
    try { await navigator.clipboard.writeText(document.getElementById("pwShowPw").textContent); this.innerHTML = `<i class="bi bi-check2"></i> Copied`; }
    catch (e) { SJS.toast("Copy failed. Write the password down.", "error"); }
});

$(function () {
    usersTable = $("#usersTable").DataTable(SJS.dataTableDefaults({
        ajax: { url: SJS.baseUrl + "/api/users.php?action=list", dataSrc: "data" },
        order: [],
        responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, meta) => meta.row + meta.settings._iDisplayStart + 1 },
            { data: "photo", orderable: false, searchable: false, render: d => `<img src="${d ? SJS.baseUrl + "/uploads/admins/" + d : AVATAR}" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">` },
            { data: "admin_id", render: d => d ? `<span class="badge text-bg-light border">${esc(d)}</span>` : "-" },
            { data: "username" },
            { data: "full_name", render: d => d ? esc(d) : "-" },
            { data: "position_title", render: d => d ? `<span class="badge text-bg-light border">${esc(d)}</span>` : "-" },
            { data: "phone", render: d => d ? SJS.fmtPhone(d) : "-" },
            { data: "status", render: s => `<span class="badge bg-${s === "Active" ? "success" : "secondary"}">${s}</span>` },
            { data: null, orderable: false, className: "no-print text-nowrap", render: (d, t, row) =>
                `<div class="d-flex gap-1 text-nowrap">` +
                `<button class="btn btn-sm btn-info text-white" onclick="editAdmin(${row.id})"><i class="bi bi-pencil-square"></i> Edit</button>` +
                `<button class="btn btn-sm btn-outline-secondary" onclick="resetPassword(${row.id}, ${JSON.stringify(row.username)})" title="Reset password"><i class="bi bi-key"></i></button>` +
                `<button class="btn btn-sm btn-${row.status === "Active" ? "danger" : "success"}" onclick="toggleUser(${row.id}, ${JSON.stringify(row.username)})"><i class="bi bi-${row.status === "Active" ? "slash-circle" : "check-circle"}"></i> ${row.status === "Active" ? "Deactivate" : "Activate"}</button>` +
                (String(row.id) !== String(ME_ID) && String(row.username).toLowerCase() !== OWNER
                    ? `<button class="btn btn-sm btn-outline-danger" onclick="deleteAdmin(${row.id})" title="Delete account"><i class="bi bi-trash3"></i> Delete</button>` : "") +
                `</div>`
            },
        ],
    }));

    document.getElementById("userForm").addEventListener("submit", async function (ev) {
        ev.preventDefault();
        const fd = new FormData(this);
        fd.append("action", document.getElementById("u_id").value ? "update" : "create");
        const btn = document.getElementById("userSubmitBtn"); btn.disabled = true;
        const res = await SJS.api(SJS.baseUrl + "/api/users.php", { method: "POST", body: fd });
        btn.disabled = false;
        if (res.success) {
            bootstrap.Modal.getInstance(document.getElementById("userModal")).hide();
            SJS.toast(res.message, "success");
            if (res.password) showPassword(res.username, res.password, "Officer-ka cusub waa la diiwaangeliyay");
            usersTable.ajax.reload(null, false);
        } else {
            document.getElementById("userFormAlert").innerHTML = `<div class="alert alert-danger py-2">${res.message}</div>`;
        }
    });
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
