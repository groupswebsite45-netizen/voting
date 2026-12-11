<?php
require_once __DIR__ . '/../config/config.php';
requireStaff();

// A student is registered with: Student ID, Name, Gender, Faculty, Telephone, Batch.
// The Voter ID is sequential (VSNUGM260001 ...). The picture is always the default male / female image.
$classes = $pdo->query("SELECT id, name FROM classes WHERE status='Active' ORDER BY name")->fetchAll();
$batches = $pdo->query("SELECT id, class_id, code, name, status FROM batches ORDER BY batch_number")->fetchAll();

$pageTitle = 'Students';
$activeMenu = 'students';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div class="d-flex flex-wrap gap-2">
            <select id="filterClass" class="form-select form-select-sm" style="width:auto;">
                <option value="">All Faculties</option>
                <?php foreach ($classes as $c): ?><option value="<?= e($c['name']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
            <select id="filterBatch" class="form-select form-select-sm" style="width:auto;" disabled title="Choose a faculty first">
                <option value="">All Batches</option>
            </select>
            <select id="filterGender" class="form-select form-select-sm" style="width:auto;">
                <option value="">All Genders</option>
                <option value="Male">Male</option>
                <option value="Female">Female</option>
            </select>
            <select id="filterStatus" class="form-select form-select-sm" style="width:auto;">
                <option value="">All Status</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
            </select>
            <select id="filterAccount" class="form-select form-select-sm border-info" style="width:auto;" title="Activated = the student did Sign Up (or got a password); Not activated = Sign Up not done yet">
                <option value="">Account: All</option>
                <option value="yes">Activated</option>
                <option value="no">Not activated</option>
            </select>
            <select id="filterCheck" class="form-select form-select-sm border-warning" style="width:auto;" title="Students whose data still has to be checked or fixed">
                <option value="">Data Check: All</option>
                <option value="any">&#9888; Needs checking (any problem)</option>
                <option value="gender">Gender to check</option>
                <option value="phone_not_hormuud">Phone not valid (061/068/077)</option>
                <option value="phone_length">Phone wrong length</option>
                <option value="phone_missing">No phone</option>
                <option value="phone_shared">Same phone shared</option>
                <option value="ok">No problems</option>
            </select>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
            <button class="btn btn-outline-danger btn-sm" id="btnPdf" onclick="downloadPdf()"><i class="bi bi-file-earmark-pdf"></i> Download PDF</button>
            <button class="btn btn-outline-success btn-sm" id="btnExcel" onclick="exportExcel()"><i class="bi bi-file-earmark-excel"></i> Export Excel</button>
            <?php if (canManage()): ?>
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#studentModal" onclick="resetStudentForm()"><i class="bi bi-plus-lg"></i> Register Student</button>
            <?php endif; ?>
        </div>
    </div>
</div>


<div class="row g-2 mb-3 no-print" id="acctStats">
    <div class="col-12 col-md-4"><button type="button" class="acct-stat w-100" data-acct=""><span class="k">All students</span><span class="v" id="acctAll">–</span></button></div>
    <div class="col-6 col-md-4"><button type="button" class="acct-stat ok w-100" data-acct="yes"><span class="k"><i class="bi bi-person-check"></i> Activated</span><span class="v" id="acctYes">–</span><span class="s" id="acctYesPct"></span></button></div>
    <div class="col-6 col-md-4"><button type="button" class="acct-stat no w-100" data-acct="no"><span class="k"><i class="bi bi-person-x"></i> Not activated</span><span class="v" id="acctNo">–</span><span class="s" id="acctNoPct"></span></button></div>
</div>
<style>
.acct-stat { display: flex; flex-direction: column; align-items: flex-start; text-align: left; border: 1px solid var(--sjs-border); border-radius: 14px; background: var(--sjs-surface); padding: .7rem 1rem; color: inherit; }
.acct-stat .k { font-size: .75rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--sjs-text-muted); }
.acct-stat .v { font-size: 1.5rem; font-weight: 800; line-height: 1.2; }
.acct-stat .s { font-size: .78rem; color: var(--sjs-text-muted); }
.acct-stat.ok .v { color: var(--sjs-green); }
.acct-stat.no .v { color: #b8860b; }
.acct-stat.active { border-color: var(--sjs-green); box-shadow: 0 0 0 2px rgba(30,126,52,.18); }
</style>

<div class="card rounded-4">
    <div class="card-body">
        <div class="print-only print-meta">Student List &mdash; Generated: <span id="pmDate"></span> &nbsp;|&nbsp; Total students: <span id="pmTotal"></span><br><strong id="pmFilter"></strong></div>
        <div class="table-responsive">
            <table class="table table-bordered table-striped align-middle w-100 students-table" id="studentsTable">
                <thead>
                <tr><th>#</th><th>Photo</th><th>Student ID</th><th>Voter ID</th><th>Student Name</th><th>Gender</th><th>Faculty</th><th>Telephone</th><th>Batch</th><th>Notes</th><th>Status</th><th class="no-print">Actions</th></tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<style media="print">
    @page { size: A4 landscape; margin: 10mm 10mm 16mm 10mm; @bottom-center { content: "Developed by Najiib and Farah"; font-size: 9pt; font-style: italic; color: #444; } }
    .print-credit { display: none !important; }
    .print-only { display: block !important; }
    .card { border: 0 !important; box-shadow: none !important; background: none !important; }
    .card-body { padding: 0 !important; }
    .table-responsive { overflow: visible !important; }
    .students-table { width: 100% !important; border-collapse: collapse !important; font-size: 10pt; }
    .students-table th, .students-table td { border: 1px solid #888 !important; padding: 3px 6px !important; white-space: nowrap !important; color: #000 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .students-table thead { display: table-header-group; }
    .students-table tr { page-break-inside: avoid; }
    .students-table thead th { background: #e8f5e9 !important; background-image: none !important; }
    .students-table tbody tr:nth-child(even) td { background: #f6faf7 !important; }
    .students-table .badge { border: 0 !important; background: none !important; padding: 0 !important; font-size: inherit !important; font-weight: 400 !important; color: #000 !important; }
    .students-table td code, .students-table td .acct { color: #000 !important; font-family: inherit !important; font-size: inherit !important; }
    .students-table td .acct { display: none !important; }
    /* Printed list: # | Student ID | Voter ID | Name | Gender | Faculty | Telephone | Batch */
    .students-table th:nth-child(2), .students-table td:nth-child(2),
    .students-table th:nth-child(11), .students-table td:nth-child(11),
    .students-table th:nth-child(12), .students-table td:nth-child(12),
    .students-table th:nth-child(10), .students-table td:nth-child(10) { display: none !important; }
    .students-table td .chk-badge { display: none !important; }   /* no "to check" notes on paper */
    .students-table td .g-ico { display: none !important; }
</style>

<!-- View Modal -->
<div class="modal fade" id="viewModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Student Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="viewBody"></div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
        </div>
    </div>
</div>

<!-- Set Password Modal (Social Affairs Officer) -->
<div class="modal fade" id="pwModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form class="modal-content" id="pwForm" novalidate>
            <div class="modal-header"><h5 class="modal-title"><i class="bi bi-key"></i> Set Password</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" name="action" value="set_password">
                <input type="hidden" name="id" id="pw_id">
                <p class="small mb-2"><strong id="pw_name"></strong><br><span class="text-muted" id="pw_sid"></span></p>
                <label class="form-label small" for="pw_password">New Password (5 digits)</label>
                <div class="input-group">
                    <input type="text" name="password" id="pw_password" class="form-control text-center fw-bold" style="letter-spacing:6px;font-size:1.2rem;" inputmode="numeric" pattern="\d{5}" maxlength="5" autocomplete="off" required>
                    <button type="button" class="btn btn-outline-secondary" onclick="genPassword()" title="Make a new random password"><i class="bi bi-shuffle"></i></button>
                    <div class="invalid-feedback"></div>
                </div>
                <div class="form-text">Numbers only. Not 12345, 67890, 54321 or 11111. Give this password to the student; the account can log in at once.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" id="pwSave"><i class="bi bi-save"></i> Save Password</button></div>
        </form>
    </div>
</div>

<!-- Add/Edit Modal -->
<div class="modal fade" id="studentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form id="studentForm" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="studentModalTitle">Register Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="studentFormAlert"></div>
                    <input type="hidden" name="id" id="f_id">

                    <div class="mb-3">
                        <label class="form-label">Voter ID</label>
                        <input type="text" id="f_voter_id_display" class="form-control" readonly placeholder="Given automatically (next number) when saved">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="f_student_id">Student ID <span class="text-muted small">(Aqoonsiga ardayga)</span></label>
                        <input type="text" name="student_id" id="f_student_id" class="form-control" style="text-transform:uppercase" placeholder="e.g. 2626411158" maxlength="30" required>
                        <style>#f_student_id::placeholder{text-transform:none}</style>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="f_student_name">Student Name</label>
                        <input type="text" name="student_name" id="f_student_name" class="form-control" placeholder="Ahmed Jama Abdi" maxlength="100" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label d-block">Gender</label>
                        <div class="gender-pick d-flex gap-2" role="radiogroup">
                            <input type="radio" class="btn-check" name="gender" id="f_gender_m" value="Male" autocomplete="off">
                            <label class="btn btn-outline-primary flex-fill" for="f_gender_m"><i class="bi bi-gender-male"></i> Male</label>
                            <input type="radio" class="btn-check" name="gender" id="f_gender_f" value="Female" autocomplete="off">
                            <label class="btn btn-outline-danger flex-fill" for="f_gender_f"><i class="bi bi-gender-female"></i> Female</label>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="f_class_id">Faculty Name</label>
                        <select name="class_id" id="f_class_id" class="form-select" required>
                            <option value="">-- Select Faculty --</option>
                            <?php foreach ($classes as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="f_phone">Telephone Number</label>
                        <input type="tel" name="phone" id="f_phone" class="form-control" placeholder="Telephone number" maxlength="16" inputmode="tel" required>
                        <div class="form-text">Sign Up and Forgot Password codes are sent to it by SMS. One number per student.</div>
                    </div>
                    <div class="mb-1">
                        <label class="form-label" for="f_batch_id">Batch Name</label>
                        <select name="batch_id" id="f_batch_id" class="form-select" required>
                            <option value="">Select the faculty first</option>
                        </select>
                    </div>
                    <div class="form-text mb-2">No batch yet? Create one under Organization &rsaquo; Batches.</div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary" id="studentSubmitBtn">Register</button>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.2/dist/jspdf.plugin.autotable.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js"></script>
<script>
const CAN_MANAGE = ' . (canManage() ? 'true' : 'false') . ';
// The Chairperson may correct only the phone number and the gender of a student.
const CAN_EDIT_CONTACT = ' . (canManage() || isChairperson($pdo) ? 'true' : 'false') . ';
const LOCKED_FOR_CHAIR = ["f_student_id", "f_student_name", "f_class_id", "f_batch_id"];
const BATCHES = ' . json_encode($batches) . ';
const FACULTY_ID = ' . json_encode(array_column($classes, 'id', 'name')) . ';   // faculty name -> id
// Batch filter: only the batches of the faculty chosen in the Faculty filter.
function fillBatchFilter() {
    const sel = document.getElementById("filterBatch"), fid = FACULTY_ID[document.getElementById("filterClass").value];
    const list = fid ? BATCHES.filter(b => String(b.class_id) === String(fid)) : [];
    sel.innerHTML = `<option value="">All Batches</option>` + list.map(b => { const v = b.code + " - " + b.name; return `<option value="${esc(v)}">${esc(v)}</option>`; }).join("");
    sel.disabled = !fid;
    sel.title = fid ? "" : "Choose a faculty first";
}
const SCHOOL_NAME = ' . json_encode($schoolName) . ';
const SCHOOL_LOGO = ' . json_encode($schoolLogoUrl) . ';
let studentsTable;
// Every student picture is the default image for their gender (img/male_profile.jpg, img/Female_profile.png).
const AVATAR = { Male: SJS.baseUrl + "/img/male_profile.jpg", Female: SJS.baseUrl + "/img/Female_profile.png" };
const avatar = g => AVATAR[g] || AVATAR.Male;
// Data problems found by the server (api/students.php -> issues).
const ISSUE_LABEL = { gender: "Check gender", phone_missing: "No phone", phone_length: "Phone wrong length", phone_not_hormuud: "Not 061/068/077", phone_shared: "Phone shared" };
const issueBadges = r => (r.issues || []).map(i => `<span class="badge chk-badge text-bg-warning me-1 mb-1" title="${esc(r.issue_text)}">${ISSUE_LABEL[i] || i}</span>`).join("");
function updateCheckBanner() {
    const rows = studentsTable.rows().data().toArray(), bad = rows.filter(r => (r.issues || []).length);
    // Data Check filter: show the count of every problem and hide the problems nobody has any more.
    const sel = document.getElementById("filterCheck");
    [...sel.options].forEach(o => {
        if (!o.dataset.label) o.dataset.label = o.textContent;
        if (!o.value || o.value === "ok") return;
        const n = o.value === "any" ? bad.length : rows.filter(r => (r.issues || []).includes(o.value)).length;
        o.textContent = o.dataset.label + " (" + n + ")";
        o.hidden = n === 0 && sel.value !== o.value;
    });
    // Account: activated (Sign Up done) or not.
    const yes = rows.filter(r => r.activated_at).length, no = rows.length - yes, pct = n => rows.length ? Math.round(100 * n / rows.length) + "%" : "";
    document.getElementById("acctAll").textContent = rows.length;
    document.getElementById("acctYes").textContent = yes; document.getElementById("acctYesPct").textContent = pct(yes);
    document.getElementById("acctNo").textContent = no; document.getElementById("acctNoPct").textContent = pct(no);
    const acc = document.getElementById("filterAccount");
    acc.options[1].textContent = "Activated (" + yes + ")"; acc.options[2].textContent = "Not activated (" + no + ")";
}
function setAccount(v) {
    const s = document.getElementById("filterAccount"); s.value = v;
    document.querySelectorAll(".acct-stat").forEach(b => b.classList.toggle("active", b.dataset.acct === v && v !== ""));
    studentsTable.draw();
}
function setCheck(v) { const s = document.getElementById("filterCheck"); s.value = v; s.dispatchEvent(new Event("change")); }
function markChecked(id, name) {
    SJS.confirmAction(`Confirm the gender of ${name} is correct?`, async () => {
        const fd = new FormData(); fd.append("action", "mark_checked"); fd.append("id", id);
        const res = await SJS.api(SJS.baseUrl + "/api/students.php", { method: "POST", body: fd });
        SJS.toast(res.message, res.success ? "success" : "error");
        if (res.success) studentsTable.ajax.reload(null, false);
    });
}
const genderBadge = g => g === "Female" ? `<span class="badge rounded-pill" style="background:#fde2e7;color:#be123c;"><i class="bi bi-gender-female g-ico"></i> Female</span>`
    : g === "Male" ? `<span class="badge rounded-pill" style="background:#dbeafe;color:#1d4ed8;"><i class="bi bi-gender-male g-ico"></i> Male</span>` : `<span class="text-muted small">-</span>`;
const esc = v => { const d = document.createElement("div"); d.textContent = v == null ? "" : v; return d.innerHTML; };

// Batches of the chosen faculty (Active ones, plus the student\'s current batch when editing).
function fillBatches(keepId) {
    const c = document.getElementById("f_class_id").value;
    const sel = document.getElementById("f_batch_id");
    const list = BATCHES.filter(b => String(b.class_id) === c && (b.status === "Active" || String(b.id) === String(keepId)));
    sel.innerHTML = !c ? `<option value="">Select the faculty first</option>`
        : (list.length ? `<option value="">-- Select Batch --</option>` : `<option value="">No batch for this faculty yet</option>`) +
          list.map(b => `<option value="${b.id}">${esc(b.code)} - ${esc(b.name)}${b.status !== "Active" ? " - " + b.status : ""}</option>`).join("");
    sel.value = keepId ? String(keepId) : "";
}
document.getElementById("f_class_id").addEventListener("change", () => fillBatches());
document.getElementById("f_phone").addEventListener("input", function () { this.value = this.value.replace(/[^\d+ ]/g, "").slice(0, 16); });

// Live check while typing: "already exists" / wrong number appears under the box at once.
function liveMsg(input, msg) {
    let box = input.parentElement.querySelector(".live-check");
    if (!box) { box = document.createElement("div"); box.className = "live-check invalid-feedback d-block fw-semibold"; input.insertAdjacentElement("afterend", box); }
    input.parentElement.querySelectorAll(".sjs-field-error").forEach(e => e.remove());
    box.textContent = msg || "";
    box.style.display = msg ? "" : "none";
    input.classList.toggle("is-invalid", !!msg);
}
function liveCheck(inputId, field) {
    const input = document.getElementById(inputId);
    let timer = null, seq = 0;
    input.addEventListener("input", () => {
        clearTimeout(timer);
        const v = input.value.trim(), my = ++seq;
        if (!v) { liveMsg(input, ""); return; }
        timer = setTimeout(async () => {
            const q = new URLSearchParams({ action: "check", field, value: v, id: document.getElementById("f_id").value || 0 });
            const r = await fetch(SJS.baseUrl + "/api/students.php?" + q).then(x => x.json()).catch(() => null);
            if (my === seq && r) liveMsg(input, r.ok ? "" : r.message);
        }, 350);
    });
}
liveCheck("f_student_id", "student_id");
liveCheck("f_phone", "phone");

function resetStudentForm() {
    document.getElementById("studentForm").reset();
    SJS.clearFieldErrors && SJS.clearFieldErrors(document.getElementById("studentForm"));
    document.getElementById("f_id").value = "";
    document.getElementById("studentModalTitle").textContent = "Register Student";
    document.getElementById("studentSubmitBtn").textContent = "Register";
    document.getElementById("studentFormAlert").innerHTML = "";
    document.getElementById("f_voter_id_display").value = "";
    document.querySelectorAll("#studentForm .live-check").forEach(e => e.remove());
    LOCKED_FOR_CHAIR.forEach(id => { document.getElementById(id).disabled = false; });
    document.getElementById("chairEditNote")?.remove();
    fillBatches();
}

function editStudent(row) {
    resetStudentForm();
    document.getElementById("studentModalTitle").textContent = "Edit Student";
    document.getElementById("studentSubmitBtn").textContent = "Save";
    document.getElementById("f_id").value = row.id;
    document.getElementById("f_voter_id_display").value = row.voter_id;
    document.getElementById("f_student_id").value = row.student_id;
    document.getElementById("f_student_name").value = row.student_name;
    if (row.gender) document.getElementById(row.gender === "Female" ? "f_gender_f" : "f_gender_m").checked = true;
    document.getElementById("f_class_id").value = row.class_id;
    document.getElementById("f_phone").value = row.phone ? (/^\d{9}$/.test(row.phone) ? "0" + row.phone : row.phone) : "";
    fillBatches(row.batch_id);
    if (!CAN_MANAGE) {
        // Chairperson: everything except Gender and Telephone is read-only.
        document.getElementById("studentModalTitle").textContent = "Edit Phone & Gender";
        LOCKED_FOR_CHAIR.forEach(id => { document.getElementById(id).disabled = true; });
        document.getElementById("studentFormAlert").innerHTML = `<div class="alert alert-info py-2 small" id="chairEditNote"><i class="bi bi-info-circle"></i> As Chairperson you can change only the <strong>Gender</strong> and the <strong>Telephone Number</strong>.</div>`;
    }
    bootstrap.Modal.getOrCreateInstance(document.getElementById("studentModal")).show();
}

function viewStudent(row) {
    const item = (k, v) => `<div class="col-6"><div class="text-muted small">${k}</div><div class="fw-semibold">${v}</div></div>`;
    document.getElementById("viewBody").innerHTML = `<div class="text-center mb-3"><img src="${esc(row.photo_url || avatar(row.gender))}" alt="" style="width:96px;height:96px;border-radius:50%;object-fit:cover;"></div><div class="row g-3">` +
        item("Student ID", `<code>${esc(row.student_id)}</code>`) + item("Voter ID", esc(row.voter_id)) +
        item("Student Name", esc(row.student_name)) + item("Gender", genderBadge(row.gender)) + item("Faculty Name", esc(row.class_name)) +
        item("Telephone Number", row.phone ? SJS.fmtPhone(row.phone) : "-") + item("Batch Name", esc(row.batch_label)) +
        item("Account", row.activated_at ? "Activated" : "Not activated (Sign Up pending)") +
        item("Status", `<span class="badge bg-${row.status === "Active" ? "success" : "secondary"}">${row.status}</span>`) +
        ((row.issues || []).length ? `<div class="col-12"><div class="alert alert-warning py-2 mb-0"><i class="bi bi-exclamation-triangle"></i> <strong>Needs checking:</strong> ${esc(row.issue_text)}</div></div>` : "") + `</div>`;
    bootstrap.Modal.getOrCreateInstance(document.getElementById("viewModal")).show();
}

function deleteStudent(id, name) {
    SJS.confirmAction(`Delete ${name}? This removes the student and their login. Students with votes cannot be deleted.`, async () => {
        const fd = new FormData(); fd.append("action", "delete"); fd.append("id", id);
        const res = await SJS.api(SJS.baseUrl + "/api/students.php", { method: "POST", body: fd });
        SJS.toast(res.message, res.success ? "success" : "error");
        if (res.success) studentsTable.ajax.reload(null, false);
    });
}

function toggleStudent(id, name, status) {
    SJS.confirmAction(`${status === "Active" ? "Deactivate" : "Activate"} ${name}?`, async () => {
        const fd = new FormData(); fd.append("action", "toggle"); fd.append("id", id);
        const res = await SJS.api(SJS.baseUrl + "/api/students.php", { method: "POST", body: fd });
        SJS.toast(res.message, res.success ? "success" : "error");
        if (res.success) studentsTable.ajax.reload(null, false);
    });
}

// ---- Set Password (Social Affairs Officer) ----
function pwProblem(v) {
    if (!/^\d{5}$/.test(v)) return "Password must be exactly 5 digits.";
    if ("01234567890123".includes(v) || "32109876543210".includes(v)) return "Digits must not run in order (12345, 67890, 54321).";
    if (/^(\d)\1{4}$/.test(v)) return "Do not repeat one digit (11111).";
    return "";
}
function genPassword() {
    let p; do { p = String(Math.floor(Math.random() * 100000)).padStart(5, "0"); } while (pwProblem(p));
    const i = document.getElementById("pw_password"); i.value = p; i.classList.remove("is-invalid");
}
function setPassword(id, name, sid) {
    document.getElementById("pw_id").value = id;
    document.getElementById("pw_name").textContent = name;
    document.getElementById("pw_sid").textContent = sid;
    genPassword();
    bootstrap.Modal.getOrCreateInstance(document.getElementById("pwModal")).show();
}
document.addEventListener("DOMContentLoaded", () => {
    const f = document.getElementById("pwForm"), i = document.getElementById("pw_password");
    const show = msg => { i.classList.toggle("is-invalid", !!msg); i.parentElement.querySelector(".invalid-feedback").textContent = msg; };
    i.addEventListener("input", () => { i.value = i.value.replace(/\D/g, "").slice(0, 5); show(i.value.length === 5 ? pwProblem(i.value) : ""); });
    f.addEventListener("submit", async e => {
        e.preventDefault();
        const msg = pwProblem(i.value); show(msg); if (msg) return;
        const btn = document.getElementById("pwSave"); btn.disabled = true;
        const res = await SJS.api(SJS.baseUrl + "/api/students.php", { method: "POST", body: new FormData(f) });
        btn.disabled = false;
        if (!res.success) { show(res.message); return; }
        bootstrap.Modal.getInstance(document.getElementById("pwModal")).hide();
        SJS.toast(res.message, "success");
        studentsTable.ajax.reload(null, false);
    });
});

// Export / print: Student ID, Voter ID, Student Name, Faculty, Telephone, Batch.
// Downloads and print carry the student details only (no "to check" notes).
const EXPORT_HEAD = ["#", "Student ID", "Voter ID", "Student Name", "Gender", "Faculty Name", "Telephone Number", "Batch Name"];
const phoneText = p => !p ? "" : (/^\d{9}$/.test(p) ? SJS.fmtPhone(p) : String(p));
function exportRows(sortByName) {
    let data = studentsTable.rows({ search: "applied", order: "applied" }).data().toArray();
    if (sortByName) data = data.sort((a, b) => String(a.student_name).localeCompare(String(b.student_name), "en", { sensitivity: "base" }));
    return data.map((r, i) => [i + 1, r.student_id, r.voter_id, r.student_name, r.gender || "", r.class_name, phoneText(r.phone), r.batch_label]);
}
function stamp() { return new Date().toISOString().slice(0, 10); }
function activeFilters() {
    const parts = [], q = studentsTable.search();
    [["filterClass", "Faculty"], ["filterBatch", "Batch"], ["filterGender", "Gender"], ["filterStatus", "Status"]].forEach(([id, label]) => { const v = document.getElementById(id).value; if (v) parts.push(label + ": " + v); });
    const ac = document.getElementById("filterAccount");
    if (ac.value) parts.push("Account: " + (ac.value === "yes" ? "Activated" : "Not activated"));
    const ck = document.getElementById("filterCheck");
    if (ck.value) parts.push("Data Check: " + ck.selectedOptions[0].text.replace(/^\W+/, ""));
    if (q) parts.push("Search: \"" + q + "\"");
    return parts;
}
function filterLabel() { const p = activeFilters(); return p.length ? p.join("   |   ") : "All Faculties & Batches"; }
function fileSlug() { const c = document.getElementById("filterClass").value, b = document.getElementById("filterBatch").value, k = document.getElementById("filterCheck").value; return [k ? "to-check" : "", c, b].filter(Boolean).join("_").replace(/[^A-Za-z0-9]+/g, "-"); }
const reportTitle = () => document.getElementById("filterCheck").value && document.getElementById("filterCheck").value !== "ok" ? "Students To Check (data problems)"
    : ({ yes: "Students With Activated Accounts", no: "Students Not Activated (Sign Up not done)" }[document.getElementById("filterAccount").value] || "Student List Report");

async function loadLogo(url) {
    if (!url) return null;
    try {
        const img = new Image(); img.crossOrigin = "anonymous";
        await new Promise((ok, fail) => { img.onload = ok; img.onerror = fail; img.src = url; });
        const c = document.createElement("canvas"); c.width = img.naturalWidth; c.height = img.naturalHeight;
        const ctx = c.getContext("2d"); ctx.fillStyle = "#fff"; ctx.fillRect(0, 0, c.width, c.height); ctx.drawImage(img, 0, 0);
        return { data: c.toDataURL("image/jpeg", 0.92), ratio: c.height / c.width };
    } catch (e) { return null; }
}

async function downloadPdf() {
    if (!window.jspdf) { SJS.toast("PDF library could not be loaded. Check your internet connection.", "error"); return; }
    const btn = document.getElementById("btnPdf"); btn.disabled = true;
    try {
        const rows = exportRows(true), logo = await loadLogo(SCHOOL_LOGO);
        const doc = new window.jspdf.jsPDF({ orientation: "landscape", unit: "mm", format: "a4" });
        const W = doc.internal.pageSize.getWidth(), H = doc.internal.pageSize.getHeight(), generated = new Date().toLocaleString();
        const header = () => {
            let x = 14;
            if (logo) { doc.addImage(logo.data, "JPEG", 14, 8, 17, 17 * logo.ratio); x = 35; }
            doc.setTextColor(20, 83, 45); doc.setFont("helvetica", "bold"); doc.setFontSize(15); doc.text(SCHOOL_NAME, x, 15);
            doc.setTextColor(60); doc.setFont("helvetica", "normal"); doc.setFontSize(11); doc.text(reportTitle(), x, 21.5);
            doc.setFont("helvetica", "bold"); doc.setFontSize(10); doc.setTextColor(30, 126, 52); doc.text(filterLabel(), x, 27);
            doc.setFont("helvetica", "normal"); doc.setTextColor(60); doc.setFontSize(9);
            doc.text("Generated: " + generated, W - 14, 14, { align: "right" }); doc.text("Total students: " + rows.length, W - 14, 20, { align: "right" });
            doc.setDrawColor(30, 126, 52); doc.setLineWidth(0.6); doc.line(14, 30.5, W - 14, 30.5);
        };
        doc.autoTable({
            head: [EXPORT_HEAD], body: rows, startY: 34, margin: { top: 34, left: 14, right: 14, bottom: 16 },
            styles: { fontSize: 9.5, cellPadding: 2.2, overflow: "linebreak", valign: "middle", lineColor: [200, 205, 202], lineWidth: 0.1, textColor: 30 },
            headStyles: { fillColor: [30, 126, 52], textColor: 255, fontStyle: "bold" }, alternateRowStyles: { fillColor: [246, 250, 247] },
            columnStyles: { 0: { cellWidth: 11 }, 1: { cellWidth: 30 }, 2: { cellWidth: 32 }, 3: { cellWidth: 60 }, 4: { cellWidth: 20 }, 5: { cellWidth: 46 }, 6: { cellWidth: 32 }, 7: { cellWidth: 38 } },
            didDrawPage: header,
        });
        const pages = doc.internal.getNumberOfPages();
        for (let i = 1; i <= pages; i++) {
            doc.setPage(i); doc.setFontSize(8); doc.setTextColor(110);
            doc.text(SCHOOL_NAME + " — Students Voting Management System", 14, H - 8);
            doc.text("Page " + i + " of " + pages, W - 14, H - 8, { align: "right" });
            SJS.pdfCredit(doc, W, H);
        }
        doc.save("students_" + (fileSlug() ? fileSlug() + "_" : "") + stamp() + ".pdf");
    } catch (e) { console.error(e); SJS.toast("Could not create the PDF.", "error"); }
    finally { btn.disabled = false; }
}

async function exportExcel() {
    if (!window.ExcelJS) { SJS.toast("Excel library could not be loaded. Check your internet connection.", "error"); return; }
    const btn = document.getElementById("btnExcel"); btn.disabled = true;
    try {
        const rows = exportRows(false), n = EXPORT_HEAD.length, HEAD_ROW = 5;
        const wb = new ExcelJS.Workbook(); wb.creator = SCHOOL_NAME; wb.created = new Date();
        const ws = wb.addWorksheet("Students", { views: [{ state: "frozen", ySplit: HEAD_ROW }],
            pageSetup: { orientation: "landscape", paperSize: 9, fitToPage: true, fitToWidth: 1, fitToHeight: 0, printTitlesRow: HEAD_ROW + ":" + HEAD_ROW } });
        [1, 2, 3, 4].forEach(r => ws.mergeCells(r, 1, r, n));
        ws.getCell(1, 1).value = SCHOOL_NAME; ws.getCell(1, 1).font = { bold: true, size: 16, color: { argb: "FF14532D" } };
        ws.getCell(2, 1).value = reportTitle(); ws.getCell(2, 1).font = { bold: true, size: 12 };
        ws.getCell(3, 1).value = "Generated: " + new Date().toLocaleString() + "    |    Total students: " + rows.length; ws.getCell(3, 1).font = { size: 10, color: { argb: "FF555555" } };
        ws.getCell(4, 1).value = "Filter: " + filterLabel(); ws.getCell(4, 1).font = { bold: true, size: 11, color: { argb: "FF1E7E34" } };
        const head = ws.getRow(HEAD_ROW); head.values = EXPORT_HEAD; head.height = 22;
        head.eachCell(c => { c.font = { bold: true, color: { argb: "FFFFFFFF" } }; c.fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF1E7E34" } };
            c.alignment = { vertical: "middle", horizontal: "left" }; c.border = { top: { style: "thin" }, left: { style: "thin" }, bottom: { style: "thin" }, right: { style: "thin" } }; });
        const thin = { style: "thin", color: { argb: "FFBBBBBB" } };
        rows.forEach(r => {
            const row = ws.addRow(r);
            row.eachCell(c => { c.alignment = { vertical: "middle", horizontal: "left" }; c.border = { top: thin, left: thin, bottom: thin, right: thin }; });
            row.getCell(7).numFmt = "@";
        });
        EXPORT_HEAD.forEach((h, i) => { ws.getColumn(i + 1).width = Math.min(60, Math.max(8, Math.max(h.length, ...rows.map(r => String(r[i]).length)) + 4)); });
        ws.autoFilter = { from: { row: HEAD_ROW, column: 1 }, to: { row: HEAD_ROW, column: n } };
        SJS.excelCredit(ws, n);
        const buf = await wb.xlsx.writeBuffer();
        const a = document.createElement("a");
        a.href = URL.createObjectURL(new Blob([buf], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" }));
        a.download = "students_" + (fileSlug() ? fileSlug() + "_" : "") + stamp() + ".xlsx";
        document.body.appendChild(a); a.click(); a.remove();
    } catch (e) { console.error(e); SJS.toast("Could not create the Excel file.", "error"); }
    finally { btn.disabled = false; }
}

$(function () {
    studentsTable = $("#studentsTable").DataTable(SJS.dataTableDefaults({
        ajax: { url: SJS.baseUrl + "/api/students.php?action=list", dataSrc: "data" },
        order: [],
        responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, meta) => meta.row + meta.settings._iDisplayStart + 1 },
            { data: "photo_url", orderable: false, searchable: false, render: (d, t, r) => `<img src="${esc(d || avatar(r.gender))}" alt="" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">` },
            { data: "student_id", render: (d, t) => t === "display" ? `<code>${esc(d)}</code>` : d },
            { data: "voter_id", render: (d, t) => t === "display" ? `<span class="badge text-bg-light border" style="color:#000;">${esc(d)}</span>` : d },
            { data: "student_name", className: "col-name", render: (d, t, r) => t === "display" ? `<span class="name-cell">${esc(d)}</span>` + (r.activated_at ? "" : `<div class="acct"><span class="badge text-bg-warning" title="The student has not done Sign Up yet">Not activated</span></div>`) : d },
            { data: "gender", render: (g, t, r) => t === "display" ? genderBadge(g) + ((r.issues || []).includes("gender") ? ` <span class="badge chk-badge text-bg-warning" title="Gender was guessed from the name">?</span>` : "") : (g || "") },
            { data: "class_name", render: (d, t) => t === "display" ? esc(d) : d },
            { data: "phone", render: (d, t, r) => t === "display" ? (!d ? `<span class="text-warning small">No phone</span>` : (r.issues || []).some(i => i === "phone_length" || i === "phone_not_hormuud") ? `<span class="text-danger fw-semibold">${esc(phoneText(d))}</span>` : esc(phoneText(d))) : (d ? d + " 0" + d + " " + phoneText(d) : "") },
            { data: "batch_label", render: (d, t, r) => t === "display" ? (r.batch_id ? `<span class="badge text-bg-light border">${esc(r.batch_code)}</span> ${esc(r.batch_name)}` : `<span class="text-muted small">No batch</span>`) : d },
            { data: "issue_text", orderable: false, render: (d, t, r) => t === "display" ? issueBadges(r) : (d || "") },
            { data: "status", render: (s, t) => t === "display" ? `<span class="badge bg-${s === "Active" ? "success" : "secondary"}">${s}</span>` : s },
            { data: null, orderable: false, searchable: false, className: "no-print", render: (d, t, row) => {
                const attr = v => esc(v).replace(/"/g, "&quot;"), j = attr(JSON.stringify(row)), nm = attr(JSON.stringify(row.student_name));
                const genderOk = (row.issues || []).includes("gender") ? ` <button class="btn btn-sm btn-outline-success" title="Gender is correct" onclick="markChecked(${row.id}, ${nm})"><i class="bi bi-check2"></i> Gender OK</button>` : "";
                if (!CAN_MANAGE) return `<div class="d-flex gap-1 text-nowrap"><button class="btn btn-sm btn-outline-primary" title="View" onclick="viewStudent(${j})"><i class="bi bi-eye"></i></button>` +
                    (CAN_EDIT_CONTACT ? ` <button class="btn btn-sm btn-info text-white" title="Edit phone and gender" onclick="editStudent(${j})"><i class="bi bi-pencil-square"></i> Edit</button>` + genderOk : "") + "</div>";
                return `<div class="d-flex gap-1 text-nowrap"><button class="btn btn-sm btn-outline-primary" title="View" onclick="viewStudent(${j})"><i class="bi bi-eye"></i></button>` + (!CAN_MANAGE ? "</div>" :
                    ` <button class="btn btn-sm btn-info text-white" onclick="editStudent(${j})"><i class="bi bi-pencil-square"></i> Edit</button>` +
                    ((row.issues || []).includes("gender") ? ` <button class="btn btn-sm btn-outline-success" title="Gender is correct" onclick="markChecked(${row.id}, ${nm})"><i class="bi bi-check2"></i> Gender OK</button>` : "") +
                    ` <button class="btn btn-sm btn-outline-dark" title="Set password" onclick="setPassword(${row.id}, ${nm}, ${attr(JSON.stringify(row.student_id))})"><i class="bi bi-key"></i></button>` +
                    ` <button class="btn btn-sm btn-${row.status === "Active" ? "warning" : "success"}" title="${row.status === "Active" ? "Deactivate" : "Activate"}" onclick="toggleStudent(${row.id}, ${nm}, &quot;${row.status}&quot;)"><i class="bi bi-${row.status === "Active" ? "slash-circle" : "check-circle"}"></i></button>` +
                    ` <button class="btn btn-sm btn-outline-danger" title="Delete" onclick="deleteStudent(${row.id}, ${nm})"><i class="bi bi-trash"></i></button></div>`);
            } },
        ],
    }));

    // Data Check filter: works on the "issues" list of each row.
    $.fn.dataTable.ext.search.push((settings, data, idx) => {
        if (settings.nTable.id !== "studentsTable") return true;
        const v = document.getElementById("filterCheck").value, issues = studentsTable.row(idx).data().issues || [];
        return !v || (v === "any" ? issues.length > 0 : v === "ok" ? issues.length === 0 : issues.includes(v));
    });
    document.getElementById("filterCheck").addEventListener("change", () => studentsTable.draw());

    // Account filter: activated (Sign Up done) / not activated.
    $.fn.dataTable.ext.search.push((settings, data, idx) => {
        if (settings.nTable.id !== "studentsTable") return true;
        const v = document.getElementById("filterAccount").value, act = !!studentsTable.row(idx).data().activated_at;
        return !v || (v === "yes" ? act : !act);
    });
    document.getElementById("filterAccount").addEventListener("change", function () { setAccount(this.value); });
    document.querySelectorAll(".acct-stat").forEach(b => b.addEventListener("click", () => {
        const s = document.getElementById("filterAccount");
        setAccount(s.value === b.dataset.acct ? "" : b.dataset.acct);
    }));
    const qAcct = new URLSearchParams(location.search).get("account");
    if (qAcct === "yes" || qAcct === "no") setTimeout(() => setAccount(qAcct), 0);
    studentsTable.on("xhr.dt", () => setTimeout(updateCheckBanner, 0));
    const qCheck = new URLSearchParams(location.search).get("check");
    if (qCheck) document.getElementById("filterCheck").value = qCheck;

    // A new faculty empties the Batch filter (its batches belong to another faculty).
    document.getElementById("filterClass").addEventListener("change", () => {
        fillBatchFilter();
        studentsTable.column(8).search("", true, false);
    });
    fillBatchFilter();

    [["filterClass", 6], ["filterBatch", 8], ["filterGender", 5], ["filterStatus", 10]].forEach(([id, col]) => {
        document.getElementById(id).addEventListener("change", function () {
            studentsTable.column(col).search(this.value ? "^" + this.value.replace(/[.*+?^${}()|[\]\\\\]/g, "\\\\$&") + "$" : "", true, false).draw();
        });
    });

    window.addEventListener("beforeprint", () => {
        document.getElementById("pmDate").textContent = new Date().toLocaleString();
        document.getElementById("pmTotal").textContent = studentsTable.rows({ search: "applied" }).count();
        document.getElementById("pmFilter").textContent = "Filter: " + filterLabel();
    });

    // Deep link from Faculties: ?class=<Faculty>
    const qp = new URLSearchParams(location.search), el = document.getElementById("filterClass");
    if (qp.get("class") && [...el.options].some(o => o.value === qp.get("class"))) { el.value = qp.get("class"); el.dispatchEvent(new Event("change")); }

    document.getElementById("studentForm").addEventListener("submit", async function (ev) {
        ev.preventDefault();
        const id = document.getElementById("f_id").value;
        const fd = new FormData(this);
        fd.append("action", id ? "update" : "create");
        const btn = document.getElementById("studentSubmitBtn");
        btn.disabled = true;
        const res = await SJS.api(SJS.baseUrl + "/api/students.php", { method: "POST", body: fd });
        btn.disabled = false;
        if (res.success) {
            bootstrap.Modal.getInstance(document.getElementById("studentModal")).hide();
            SJS.toast(res.message, "success");
            studentsTable.ajax.reload(null, false);
        } else if (!res.errors) {
            document.getElementById("studentFormAlert").innerHTML = `<div class="alert alert-danger py-2">${esc(res.message)}</div>`;
        }
    });
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
