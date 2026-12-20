<?php
require_once __DIR__ . '/../config/config.php';
requireStaff();

$classes = $pdo->query("SELECT * FROM classes WHERE status='Active' ORDER BY name")->fetchAll();
$positions = $pdo->query("SELECT * FROM positions WHERE status='Active' ORDER BY priority, name")->fetchAll();

$pageTitle = 'Candidates';
$activeMenu = 'candidates';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div class="d-flex flex-wrap gap-2">
            <select id="filterClass" class="form-select form-select-sm" style="width:auto;">
                <option value="">All Faculties</option>
                <?php foreach ($classes as $c): ?><option value="<?= e($c['name']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
            <select id="filterPosition" class="form-select form-select-sm" style="width:auto;">
                <option value="">All Positions</option>
                <?php foreach ($positions as $p): ?><option value="<?= e($p['name']) ?>"><?= e($p['name']) ?></option><?php endforeach; ?>
            </select>
            <select id="filterStatus" class="form-select form-select-sm" style="width:auto;">
                <option value="">All Status</option>
                <option value="Active">Active</option>
                <option value="Inactive">Inactive</option>
            </select>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
            <button class="btn btn-outline-danger btn-sm" id="btnPdf" onclick="downloadPdf()"><i class="bi bi-file-earmark-pdf"></i> Download PDF</button>
            <button class="btn btn-outline-success btn-sm" id="btnExcel" onclick="exportExcel()"><i class="bi bi-file-earmark-excel"></i> Export Excel</button>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#candidateModal" onclick="openCandidateModal()"><i class="bi bi-person-badge"></i> Add Candidate</button>
        </div>
    </div>
</div>

<div class="card rounded-4">
    <div class="card-body">
        <div class="print-only print-meta">Candidate List &mdash; Generated: <span id="pmDate"></span> &nbsp;|&nbsp; Total candidates: <span id="pmTotal"></span><br><strong id="pmElection"></strong><br><strong id="pmFilter"></strong></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle w-100 candidates-table" id="candidatesTable">
                <thead><tr><th>No</th><th>Profile</th><th>Candidate ID</th><th>Student ID</th><th>Voter ID</th><th>Candidate Name</th><th>Election</th><th>Faculty</th><th>Batch</th><th>Gender</th><th>Position</th><th>Platform</th><th>Status</th><th class="no-print">Action</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<style media="print">
    @page { size: A4 landscape; margin: 9mm 9mm 15mm; }
    .print-only { display: block !important; }
    .card { border: 0 !important; box-shadow: none !important; background: none !important; }
    .card-body { padding: 0 !important; }
    .table-responsive { overflow: visible !important; }
    .candidates-table { width: 100% !important; border-collapse: collapse !important; font-size: 7pt; }
    .candidates-table th, .candidates-table td { border: 1px solid #888 !important; padding: 2px 3px !important; vertical-align: middle; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .candidates-table thead { display: table-header-group; }
    .candidates-table tr { page-break-inside: avoid; }
    .candidates-table thead th { background: #e8f5e9 !important; background-image: none !important; color: #000 !important; font-size: 7pt; }
    .candidates-table thead th::before, .candidates-table thead th::after { display: none !important; content: none !important; }
    .candidates-table tbody tr:nth-child(even) td { background: #f6faf7 !important; }
    .candidates-table th, .candidates-table td { width: auto !important; white-space: normal !important; }
    .candidates-table th:nth-child(1), .candidates-table td:nth-child(1), .candidates-table th:nth-child(n+3):nth-child(-n+5), .candidates-table td:nth-child(n+3):nth-child(-n+5),
    .candidates-table td:nth-child(8), .candidates-table td:nth-child(9), .candidates-table td:nth-child(10), .candidates-table td:nth-child(11), .candidates-table td:nth-child(13) { white-space: nowrap !important; }
    .candidates-table td:nth-child(6) { min-width: 110px; }
    .candidates-table td:nth-child(11) { min-width: 92px; }
    .candidates-table thead th:nth-child(12), .candidates-table tbody td:nth-child(12) { width: 26% !important; }
    .candidates-table img { width: 24px !important; height: 24px !important; }
    .candidates-table code { color: #000 !important; font-size: inherit !important; }
    .candidates-table td .badge { background: none !important; border: 0 !important; padding: 0 !important; color: #000 !important; font-size: inherit !important; font-weight: 400; }
    .candidates-table td .badge strong { font-weight: 800; }
    .candidates-table td .badge.bg-success { color: #146c2e !important; font-weight: 700; }
    .candidates-table .plat-cell { max-width: none; min-width: 120px; white-space: normal !important; overflow: visible; line-height: 1.2; }
    /* Election is the same for every row, so it is printed once above the table instead of in a column. */
    .candidates-table thead th:nth-child(7), .candidates-table tbody td:nth-child(7) { display: none !important; }
</style>

<div class="modal fade" id="candidateModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form id="candidateForm" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title" id="candidateModalTitle">Add Candidate</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="candidateFormAlert"></div>
                    <input type="hidden" name="id" id="c_id">

                    <div class="avatar-block">
                        <label class="avatar-picker" for="c_photo" title="Click to upload a custom photo">
                            <img id="cPhotoPreview" src="" alt="Candidate profile preview">
                            <span class="avatar-cam"><i class="bi bi-camera-fill"></i></span>
                        </label>
                        <input type="file" name="photo" id="c_photo" accept=".jpg,.jpeg,.png,.webp" hidden>
                        <div class="avatar-hint">Default picture follows the gender &mdash; click to upload a custom photo<br><span>JPG, PNG or WebP &middot; max 2MB</span></div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label">Candidate ID</label>
                        <input type="text" id="c_candidate_id_display" class="form-control" readonly placeholder="Auto-generated (SNUC26####)">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Election</label>
                        <select name="election_id" id="c_election_id" class="form-select" required onchange="loadPositionsForElection()"></select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Position</label>
                        <select name="position_id" id="c_position_id" class="form-select" required></select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Student ID</label>
                        <input type="text" name="student_code" id="c_student_code" class="form-control" placeholder="Enter Student ID e.g. 2626411154" required autocomplete="off" oninput="onStudentCodeInput()">
                        <div id="studentHint" class="form-text text-muted">Type the Student ID &mdash; the candidate name is filled in automatically.</div>
                    </div>
                    <div id="studentPreview" class="d-none border rounded-3 p-2 mb-2 d-flex align-items-center gap-2 bg-light">
                        <img id="previewPhoto" src="" style="width:44px;height:44px;border-radius:50%;object-fit:cover;">
                        <div class="small">
                            <div class="fw-semibold" id="previewName"></div>
                            <div class="text-muted" id="previewClass"></div>
                            <div class="text-muted" id="previewBatch"></div>
                            <div class="text-muted" id="previewPhone"></div>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Candidate Name</label>
                        <input type="text" name="candidate_name" id="c_name" class="form-control" placeholder="Ahmed Jama Ali" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Gender</label>
                        <select name="gender" id="c_gender" class="form-select" required onchange="candidateGenderChanged()">
                            <option value="">-- Select Gender --</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Faculty</label>
                        <select name="class_id" id="c_class_id" class="form-select" required>
                            <option value="">Select</option>
                            <?php foreach ($classes as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Platform / Manifesto (optional)</label>
                        <textarea name="platform" id="c_platform" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Status</label>
                        <select name="status" id="c_status" class="form-select">
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>
                    <div class="form-check mb-2" id="notifySmsWrap">
                        <input class="form-check-input" type="checkbox" name="notify_sms" value="1" id="c_notify_sms" checked>
                        <label class="form-check-label" for="c_notify_sms"><i class="bi bi-chat-dots"></i> U dir SMS ogeysiis ah in la diiwaangeliyay (1 SMS)</label>
                    </div>
                    <p class="text-muted small mb-0">Candidate ID is generated automatically.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="candidateSubmitBtn">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="candDeleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="candDeleteForm" autocomplete="off">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="bi bi-trash3"></i> Delete Candidate</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="cd_id">
                    <div class="d-flex align-items-center gap-3 p-2 mb-3 border rounded-3 bg-light">
                        <img id="cd_photo" src="" alt="" style="width:52px;height:52px;border-radius:50%;object-fit:cover;">
                        <div>
                            <div class="fw-bold" id="cd_name"></div>
                            <div class="small text-muted" id="cd_meta"></div>
                        </div>
                    </div>
                    <div class="alert alert-warning small py-2">
                        <i class="bi bi-exclamation-triangle"></i> The candidacy is removed <strong>permanently</strong> and cannot receive votes in this election.
                        A candidate who already has votes cannot be deleted &mdash; mark it Inactive instead.
                        A numbered <strong>confirmation letter</strong> is produced for printing.
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="cd_reason">Reason for removal</label>
                        <textarea name="reason" id="cd_reason" class="form-control" rows="3" maxlength="500" required placeholder="e.g. The candidate withdrew in writing before voting day."></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="cd_password">Your password</label>
                        <input type="password" name="password" id="cd_password" class="form-control" required inputmode="numeric" autocomplete="current-password" placeholder="Confirm with your own password">
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="cd_agree" required>
                        <label class="form-check-label small" for="cd_agree">I understand that this cannot be undone.</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-danger" id="candDeleteSubmitBtn"><i class="bi bi-trash3"></i> Delete and produce letter</button>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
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
const SCHOOL_NAME = ' . json_encode($schoolName) . ';
const SCHOOL_LOGO = ' . json_encode($schoolLogoUrl) . ';
let candidatesTable;
const classStreamPair = { set: c => { document.getElementById("c_class_id").value = c || ""; } };
let dropdownsLoaded = false;
let lookupTimer = null, lookupSeq = 0, autoFilled = false;

async function loadCandidateDropdowns() {
    const elRes = await fetch(SJS.baseUrl + "/api/candidates.php?action=elections").then(r => r.json());
    document.getElementById("c_election_id").innerHTML = elRes.data.map(e => `<option value="${e.id}">${e.election_name} (${e.status})</option>`).join("");
    await loadPositionsForElection();
    dropdownsLoaded = true;
}

async function loadPositionsForElection(selectedId) {
    const eid = document.getElementById("c_election_id").value;
    const res = await fetch(SJS.baseUrl + "/api/candidates.php?action=positions&election_id=" + encodeURIComponent(eid)).then(r => r.json());
    const sel = document.getElementById("c_position_id");
    sel.innerHTML = res.data.length ? res.data.map(p => `<option value="${p.id}">${p.name}</option>`).join("") : "<option value=\\"\\">No positions assigned to this election</option>";
    if (selectedId) sel.value = selectedId;
}

const CAND_DEFAULTS = { Male: SJS.baseUrl + "/img/candidate_male_profile.png", Female: SJS.baseUrl + "/img/candidate_female_profile.png" };
const candDefault = g => CAND_DEFAULTS[g] || CAND_DEFAULTS.Male;
let candCustomPreview = false;
// Voter ID: the last 5 digits (the student login password) are shown bold and italic.
const voterHtml = d => d ? `<span class="badge text-bg-light border" style="color:#000;">${escHtml(d.slice(0, -5))}<strong><em>${escHtml(d.slice(-5))}</em></strong></span>` : "";
const escHtml = v => { const d = document.createElement("div"); d.textContent = v == null ? "" : v; return d.innerHTML.replace(/"/g, "&quot;"); };

function setCandPreview(url) {
    candCustomPreview = !!url;
    document.getElementById("cPhotoPreview").src = url || candDefault(document.getElementById("c_gender").value);
}
function candidateGenderChanged() {
    if (!candCustomPreview) document.getElementById("cPhotoPreview").src = candDefault(document.getElementById("c_gender").value);
}
document.getElementById("c_photo").addEventListener("change", function () {
    const f = this.files[0];
    if (!f) return;
    if (f.size > 2 * 1024 * 1024) { SJS.toast("Photo must be 2MB or smaller.", "error"); this.value = ""; return; }
    setCandPreview(URL.createObjectURL(f));
});
setCandPreview(null);

function setStudentHint(text, cls) {
    const el = document.getElementById("studentHint");
    el.className = "form-text " + cls;
    el.textContent = text;
}

function clearAutoFilled() {
    if (!autoFilled) return;
    autoFilled = false;
    ["c_name", "c_gender"].forEach(id => { document.getElementById(id).value = ""; });
    classStreamPair.set("", "");
    candidateGenderChanged();
}

function showStudentPreview(s) {
    const box = document.getElementById("studentPreview");
    if (!s) { box.classList.add("d-none"); return; }
    box.classList.remove("d-none");
    document.getElementById("previewPhoto").src = SJS.baseUrl + "/img/male_profile.jpg";
    document.getElementById("previewPhoto").style.display = "none";
    document.getElementById("previewName").textContent = s.student_name + " (" + s.student_id + ")";
    document.getElementById("previewClass").textContent = "Faculty: " + s.class_name;
    document.getElementById("previewPhone").textContent = "Telephone: " + (s.phone ? SJS.fmtPhone(s.phone) : "not set");
    document.getElementById("previewBatch").textContent = "Batch: " + (s.batch_label || "No batch");
}

async function lookupStudent() {
    const code = document.getElementById("c_student_code").value.trim();
    const seq = ++lookupSeq;
    if (!code) {
        clearAutoFilled(); showStudentPreview(null);
        setStudentHint("Type the Student ID \u2014 the candidate name is filled in automatically.", "text-muted");
        return;
    }
    setStudentHint("Looking up student...", "text-muted");
    const res = await fetch(SJS.baseUrl + "/api/candidates.php?action=lookup&student_code=" + encodeURIComponent(code)).then(r => r.json()).catch(() => null);
    if (seq !== lookupSeq) return;
    if (res && res.success) {
        const s = res.student;
        document.getElementById("c_name").value = s.student_name;
        document.getElementById("c_gender").value = s.gender || "";
        classStreamPair.set(s.class_id);
        autoFilled = true;
        candidateGenderChanged();
        showStudentPreview(s);
        setStudentHint("Student found: " + s.student_name, "text-success");
    } else {
        clearAutoFilled(); showStudentPreview(null);
        setStudentHint(res ? res.message : "Could not look up the student. Try again.", "text-danger");
    }
}
function onStudentCodeInput() {
    clearTimeout(lookupTimer);
    lookupTimer = setTimeout(lookupStudent, 350);
}

async function openCandidateModal() {
    document.getElementById("candidateForm").reset();
    document.getElementById("c_id").value = "";
    document.getElementById("candidateModalTitle").textContent = "Add Candidate";
    document.getElementById("notifySmsWrap").classList.remove("d-none");
    document.getElementById("c_notify_sms").checked = true;
    document.getElementById("candidateFormAlert").innerHTML = "";
    document.getElementById("studentPreview").classList.add("d-none");
    document.getElementById("c_candidate_id_display").value = "";
    document.getElementById("c_student_code").readOnly = false;
    autoFilled = false;
    setStudentHint("Type the Student ID \u2014 the candidate name is filled in automatically.", "text-muted");
    setCandPreview(null);
    if (!dropdownsLoaded) await loadCandidateDropdowns(); else await loadPositionsForElection();
}

function editCandidateById(id) {
    const row = candidatesTable.rows().data().toArray().find(r => String(r.id) === String(id));
    if (row) editCandidate(row);
}

async function editCandidate(row) {
    if (!dropdownsLoaded) await loadCandidateDropdowns();
    document.getElementById("candidateModalTitle").textContent = "Edit Candidate";
    document.getElementById("notifySmsWrap").classList.add("d-none");
    document.getElementById("c_notify_sms").checked = false;
    document.getElementById("candidateFormAlert").innerHTML = "";
    document.getElementById("c_id").value = row.id;
    document.getElementById("c_election_id").value = row.election_id;
    await loadPositionsForElection(row.position_id);
    document.getElementById("c_student_code").value = row.student_code;
    document.getElementById("c_student_code").readOnly = true;
    autoFilled = false;
    setStudentHint("The Student ID cannot be changed for an existing candidate.", "text-muted");
    document.getElementById("c_status").value = row.status;
    document.getElementById("c_candidate_id_display").value = row.candidate_id;
    document.getElementById("c_name").value = row.candidate_name;
    document.getElementById("c_gender").value = row.gender;
    classStreamPair.set(row.class_id);
    document.getElementById("c_platform").value = row.platform || "";
    document.getElementById("c_photo").value = "";
    const custom = row.candidate_profile && !row.candidate_profile.startsWith("img/candidate_");
    setCandPreview(custom ? SJS.baseUrl + "/" + row.candidate_profile : null);
    showStudentPreview(null);
    new bootstrap.Modal(document.getElementById("candidateModal")).show();
}

function toggleCandidate(id, name) {
    SJS.confirmAction(`Change active/inactive status for ${name}?`, async () => {
        const fd = new FormData(); fd.append("action", "toggle"); fd.append("id", id);
        const res = await SJS.api(SJS.baseUrl + "/api/candidates.php", { method: "POST", body: fd });
        SJS.toast(res.message, res.success ? "success" : "error");
        if (res.success) candidatesTable.ajax.reload(null, false);
    });
}

function deleteCandidateById(id) {
    const row = candidatesTable.rows().data().toArray().find(r => String(r.id) === String(id));
    if (!row) return;
    document.getElementById("candDeleteForm").reset();
    document.getElementById("cd_id").value = row.id;
    document.getElementById("cd_photo").src = row.candidate_profile ? SJS.baseUrl + "/" + row.candidate_profile : candDefault(row.gender);
    document.getElementById("cd_name").textContent = row.candidate_name;
    document.getElementById("cd_meta").textContent = [row.candidate_id, row.student_code, row.position_name || row.position, row.election_name].filter(Boolean).join(" \u00b7 ");
    new bootstrap.Modal(document.getElementById("candDeleteModal")).show();
}
document.getElementById("candDeleteForm").addEventListener("submit", async function (ev) {
    ev.preventDefault();
    const fd = new FormData(this); fd.append("action", "delete");
    const btn = document.getElementById("candDeleteSubmitBtn"); btn.disabled = true;
    const res = await SJS.api(SJS.baseUrl + "/api/candidates.php", { method: "POST", body: fd });
    btn.disabled = false;
    if (res.success) {
        bootstrap.Modal.getInstance(document.getElementById("candDeleteModal")).hide();
        SJS.toast(res.message, "success");
        window.location.href = res.letter_url;
    } else if (!res.errors) {
        SJS.toast(res.message, "error");
    }
});

function filterLabel() {
    const parts = [];
    const c = document.getElementById("filterClass").value,
          pos = document.getElementById("filterPosition").value, stat = document.getElementById("filterStatus").value,
          q = candidatesTable.search();
    if (c) parts.push("Faculty: " + c);
    if (pos) parts.push("Position: " + pos);
    if (stat) parts.push("Status: " + stat);
    if (q) parts.push("Search: \\"" + q + "\\"");
    return parts.length ? parts.join("   |   ") : "All Candidates";
}
const VOTER_COL = 3;
const EXPORT_HEAD = ["#", "Candidate ID", "Student ID", "Voter ID", "Candidate Name", "Election", "Faculty", "Batch", "Gender", "Position", "Platform", "Status"];
function exportRows() {
    return candidatesTable.rows({ search: "applied", order: "applied" }).data().toArray()
        .map((r, i) => [i + 1, r.candidate_id, r.student_code, r.voter_id, r.candidate_name, r.election_name, r.class_name, r.batch_label, r.gender, r.position || r.position_name, r.platform || "", r.status]);
}
function stamp() { return new Date().toISOString().slice(0, 10); }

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
        const rows = exportRows();
        const logo = await loadLogo(SCHOOL_LOGO);
        const doc = new window.jspdf.jsPDF({ orientation: "landscape", unit: "mm", format: "a4" });
        const W = doc.internal.pageSize.getWidth(), H = doc.internal.pageSize.getHeight();
        const generated = new Date().toLocaleString();
        const header = () => {
            let x = 14;
            if (logo) { doc.addImage(logo.data, "JPEG", 14, 8, 17, 17 * logo.ratio); x = 35; }
            doc.setTextColor(20, 83, 45); doc.setFont("helvetica", "bold"); doc.setFontSize(15);
            doc.text(SCHOOL_NAME, x, 15);
            doc.setTextColor(60); doc.setFont("helvetica", "normal"); doc.setFontSize(11);
            doc.text("Candidate List Report", x, 21.5);
            doc.setFont("helvetica", "bold"); doc.setFontSize(10); doc.setTextColor(30, 126, 52);
            doc.text(filterLabel(), x, 27);
            doc.setFont("helvetica", "normal"); doc.setTextColor(60); doc.setFontSize(9);
            doc.text("Generated: " + generated, W - 14, 14, { align: "right" });
            doc.text("Total candidates: " + rows.length, W - 14, 20, { align: "right" });
            doc.setDrawColor(30, 126, 52); doc.setLineWidth(0.6); doc.line(14, 30.5, W - 14, 30.5);
        };
        doc.autoTable({
            head: [EXPORT_HEAD], body: rows, startY: 34,
            margin: { top: 34, left: 14, right: 14, bottom: 16 },
            styles: { fontSize: 8, cellPadding: 1.8, overflow: "linebreak", valign: "middle", lineColor: [200, 205, 202], lineWidth: 0.1, textColor: 30 },
            headStyles: { fillColor: [30, 126, 52], textColor: 255, fontStyle: "bold" },
            alternateRowStyles: { fillColor: [246, 250, 247] },
            columnStyles: { 0: { cellWidth: 8 }, 1: { cellWidth: 20 }, 2: { cellWidth: 22 }, 3: { cellWidth: 24 }, 4: { cellWidth: 34 }, 5: { cellWidth: 30 }, 6: { cellWidth: 24 }, 7: { cellWidth: 22 }, 8: { cellWidth: 16 }, 9: { cellWidth: 22 }, 10: { cellWidth: 34 }, 11: { cellWidth: 13 } },
            didDrawPage: header,
            // Last 5 digits of the Voter ID (the student login password) in bold black italic.
            didParseCell: d => { if (d.section === "body" && d.column.index === VOTER_COL) { d.cell.custom = String(d.cell.raw); d.cell.text = [""]; } },
            didDrawCell: d => {
                if (d.section !== "body" || d.column.index !== VOTER_COL) return;
                const full = d.cell.custom || "", head = full.slice(0, -5), tail = full.slice(-5);
                const x = d.cell.x + d.cell.padding("left"), y = d.cell.y + d.cell.height / 2;
                doc.setFontSize(8); doc.setTextColor(0);
                doc.setFont("helvetica", "normal"); doc.text(head, x, y, { baseline: "middle" });
                doc.setFont("helvetica", "bolditalic"); doc.text(tail, x + doc.getTextWidth(head), y, { baseline: "middle" });
                doc.setFont("helvetica", "normal");
            },
        });
        const pages = doc.internal.getNumberOfPages();
        for (let i = 1; i <= pages; i++) {
            doc.setPage(i); doc.setFontSize(8); doc.setTextColor(110);
            doc.text(SCHOOL_NAME + " \\u2014 Students Voting Management System", 14, H - 8);
            doc.text("Page " + i + " of " + pages, W - 14, H - 8, { align: "right" });
            SJS.pdfCredit(doc, W, H);
        }
        doc.save("candidates_" + stamp() + ".pdf");
    } catch (e) {
        console.error(e); SJS.toast("Could not create the PDF.", "error");
    } finally { btn.disabled = false; }
}

async function exportExcel() {
    if (!window.ExcelJS) { SJS.toast("Excel library could not be loaded. Check your internet connection.", "error"); return; }
    const btn = document.getElementById("btnExcel"); btn.disabled = true;
    try {
        const rows = exportRows(), n = EXPORT_HEAD.length, HEAD_ROW = 5;
        const wb = new ExcelJS.Workbook();
        wb.creator = SCHOOL_NAME; wb.created = new Date();
        const ws = wb.addWorksheet("Candidates", {
            views: [{ state: "frozen", ySplit: HEAD_ROW }],
            pageSetup: { orientation: "landscape", paperSize: 9, fitToPage: true, fitToWidth: 1, fitToHeight: 0, printTitlesRow: HEAD_ROW + ":" + HEAD_ROW },
        });
        ws.mergeCells(1, 1, 1, n); ws.mergeCells(2, 1, 2, n); ws.mergeCells(3, 1, 3, n); ws.mergeCells(4, 1, 4, n);
        ws.getCell(1, 1).value = SCHOOL_NAME;
        ws.getCell(1, 1).font = { bold: true, size: 16, color: { argb: "FF14532D" } };
        ws.getCell(2, 1).value = "Candidate List Report";
        ws.getCell(2, 1).font = { bold: true, size: 12 };
        ws.getCell(3, 1).value = "Generated: " + new Date().toLocaleString() + "    |    Total candidates: " + rows.length;
        ws.getCell(3, 1).font = { size: 10, color: { argb: "FF555555" } };
        ws.getCell(4, 1).value = "Filter: " + filterLabel();
        ws.getCell(4, 1).font = { bold: true, size: 11, color: { argb: "FF1E7E34" } };

        const head = ws.getRow(HEAD_ROW);
        head.values = EXPORT_HEAD;
        head.height = 22;
        head.eachCell(c => {
            c.font = { bold: true, color: { argb: "FFFFFFFF" } };
            c.fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF1E7E34" } };
            c.alignment = { vertical: "middle", horizontal: "left", wrapText: false };
            c.border = { top: { style: "thin" }, left: { style: "thin" }, bottom: { style: "thin" }, right: { style: "thin" } };
        });
        rows.forEach(r => {
            const row = ws.addRow(r);
            const v = String(r[VOTER_COL]);
            row.getCell(VOTER_COL + 1).value = { richText: [
                { text: v.slice(0, -5), font: { color: { argb: "FF000000" } } },
                { text: v.slice(-5), font: { bold: true, italic: true, color: { argb: "FF000000" } } },
            ] };
            row.eachCell(c => {
                c.alignment = { vertical: "middle", horizontal: "left", wrapText: true };
                c.border = { top: { style: "thin", color: { argb: "FFBBBBBB" } }, left: { style: "thin", color: { argb: "FFBBBBBB" } }, bottom: { style: "thin", color: { argb: "FFBBBBBB" } }, right: { style: "thin", color: { argb: "FFBBBBBB" } } };
            });
        });
        EXPORT_HEAD.forEach((h, i) => {
            const longest = Math.max(h.length, ...rows.map(r => String(r[i]).length));
            ws.getColumn(i + 1).width = Math.min(60, Math.max(8, longest + 4));
        });
        ws.autoFilter = { from: { row: HEAD_ROW, column: 1 }, to: { row: HEAD_ROW, column: n } };
        SJS.excelCredit(ws, n);
        const buf = await wb.xlsx.writeBuffer();
        const a = document.createElement("a");
        a.href = URL.createObjectURL(new Blob([buf], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" }));
        a.download = "candidates_" + stamp() + ".xlsx";
        document.body.appendChild(a); a.click(); a.remove();
    } catch (e) {
        console.error(e); SJS.toast("Could not create the Excel file.", "error");
    } finally { btn.disabled = false; }
}

$(function () {
    candidatesTable = $("#candidatesTable").DataTable(SJS.dataTableDefaults({
        ajax: { url: SJS.baseUrl + "/api/candidates.php?action=list", dataSrc: "data" },
        order: [],
        responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, meta) => meta.row + meta.settings._iDisplayStart + 1 },
            { data: "candidate_profile", orderable: false, render: (d, t, row) => `<img src="${d ? SJS.baseUrl + "/" + d : candDefault(row.gender)}" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">` },
            { data: "candidate_id" },
            { data: "student_code", render: (d, t) => t === "display" ? `<code>${escHtml(d)}</code>` : d },
            { data: "voter_id", render: (d, t) => t === "display" ? voterHtml(d) : d },
            { data: "candidate_name" },
            { data: "election_name", render: (d, t) => t === "display" ? `<span class="plat-cell elec-cell" title="${escHtml(d)}">${escHtml(d)}</span>` : d },
            { data: "class_name" },
            { data: "batch_label" },
            { data: "gender" },
            { data: "position", render: (d, t, row) => d || row.position_name },
            { data: "platform", defaultContent: "", render: (d, t) => t === "display" ? `<span class="plat-cell" title="${escHtml(d)}">${escHtml(d) || "-"}</span>` : (d || "") },
            { data: "status", render: (s, t) => t === "display" ? `<span class="badge bg-${s === "Active" ? "success" : "secondary"}">${s}</span>` : s },
            { data: null, orderable: false, className: "no-print text-nowrap", render: (d, t, row) =>
                (
                `<a class="btn btn-sm btn-success" href="${SJS.baseUrl}/admin/candidate_id_card.php?id=${row.id}" target="_blank" title="Generate ID Card"><i class="bi bi-person-vcard"></i> ID Card</a> ` +
                `<button class="btn btn-sm btn-outline-primary" onclick="editCandidateById(${row.id})"><i class="bi bi-pencil"></i></button> ` +
                (`<button class="btn btn-sm btn-outline-${row.status === "Active" ? "danger" : "success"}" onclick="toggleCandidate(${row.id}, ${JSON.stringify(row.candidate_name)})"><i class="bi bi-power"></i></button> `) +
                `<button class="btn btn-sm btn-outline-danger" onclick="deleteCandidateById(${row.id})" title="Delete candidate"><i class="bi bi-trash3"></i></button>`)
            },
        ],
    }));

    ["filterClass", "filterPosition", "filterStatus"].forEach((id, idx) => {
        const colIndex = [7, 10, 12][idx];
        document.getElementById(id).addEventListener("change", function () {
            candidatesTable.column(colIndex).search(this.value ? "^" + this.value + "$" : "", true, false).draw();
        });
    });

    window.addEventListener("beforeprint", () => {
        document.getElementById("pmDate").textContent = new Date().toLocaleString();
        document.getElementById("pmTotal").textContent = candidatesTable.rows({ search: "applied" }).count();
        document.getElementById("pmFilter").textContent = "Filter: " + filterLabel();
        const els = [...new Set(candidatesTable.rows({ search: "applied" }).data().toArray().map(r => r.election_name))];
        document.getElementById("pmElection").textContent = els.length ? "Election: " + els.join(", ") : "";
    });

    document.getElementById("candidateForm").addEventListener("submit", async function (ev) {
        ev.preventDefault();
        const id = document.getElementById("c_id").value;
        const fd = new FormData(this);
        fd.append("action", id ? "update" : "create");
        const btn = document.getElementById("candidateSubmitBtn");
        btn.disabled = true;
        const res = await SJS.api(SJS.baseUrl + "/api/candidates.php", { method: "POST", body: fd });
        btn.disabled = false;
        if (res.success) {
            bootstrap.Modal.getInstance(document.getElementById("candidateModal")).hide();
            SJS.toast(res.message, res.sms === "failed" || res.sms === "no_phone" ? "warning" : "success");
            candidatesTable.ajax.reload(null, false);
        } else {
            document.getElementById("candidateFormAlert").innerHTML = `<div class="alert alert-danger py-2">${res.message}</div>`;
        }
    });
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
