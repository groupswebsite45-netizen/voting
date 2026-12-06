<?php
require_once __DIR__ . '/../config/config.php';
requireRole('admin');

$pageTitle = 'Users';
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
                `<button class="btn btn-sm btn-${row.status === "Active" ? "danger" : "success"}" onclick="toggleUser(${row.id}, ${JSON.stringify(row.username)})"><i class="bi bi-${row.status === "Active" ? "slash-circle" : "check-circle"}"></i> ${row.status === "Active" ? "Deactivate" : "Activate"}</button></div>`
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
