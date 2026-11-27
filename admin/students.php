<?php
require_once __DIR__ . '/../config/config.php';
requireStaff();

$classes = $pdo->query("SELECT * FROM classes WHERE status='Active' ORDER BY name")->fetchAll();
$sections = $pdo->query("SELECT * FROM sections WHERE status='Active' ORDER BY name")->fetchAll();
$classStream = getClassStreamData($pdo);
// Batches with their semester (a student's semester comes from their batch).
$batches = $pdo->query(
    "SELECT b.id, b.class_id, b.section_id, b.code, b.name, b.status, sm.name AS semester
     FROM batches b JOIN semesters sm ON sm.id = b.semester_id ORDER BY b.batch_number"
)->fetchAll();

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
            <select id="filterSection" class="form-select form-select-sm" style="width:auto;">
                <option value="">All Departments</option>
                <?php foreach ($sections as $s): ?><option value="<?= e($s['name']) ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
            </select>
            <select id="filterBatch" class="form-select form-select-sm" style="width:auto;">
                <option value="">All Batches</option>
                <?php foreach ($batches as $b): ?><option value="<?= e($b['code'] . ' - ' . $b['name']) ?>"><?= e($b['code'] . ' - ' . $b['name']) ?></option><?php endforeach; ?>
                <option value="No batch">No batch</option>
            </select>
            <select id="filterGender" class="form-select form-select-sm" style="width:auto;">
                <option value="">All Genders</option>
                <option value="Male">Male</option>
                <option value="Female">Female</option>
            </select>
            <select id="filterAttendance" class="form-select form-select-sm" style="width:auto;">
                <option value="">All Attendance</option>
                <option value="Present">Present</option>
                <option value="Absent">Absent</option>
                <option value="Not Marked">Not Marked</option>
            </select>
            <select id="filterVoting" class="form-select form-select-sm" style="width:auto;">
                <option value="">All Voting Status</option>
                <option value="Voted">Voted</option>
                <option value="Pending">Pending</option>
                <option value="Not Voted">Not Voted</option>
                <option value="Not Eligible">Not Eligible</option>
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
            <?php if (canManage()): ?><button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#studentModal" onclick="resetStudentForm()"><i class="bi bi-plus-lg"></i> Register Student</button><?php endif; ?>
        </div>
    </div>
</div>

<div class="card rounded-4">
    <div class="card-body">
        <div class="print-only print-meta">Student List &mdash; Generated: <span id="pmDate"></span> &nbsp;|&nbsp; Total students: <span id="pmTotal"></span><br><strong id="pmFilter"></strong></div>
        <div class="table-responsive">
            <table class="table table-bordered table-striped align-middle w-100 students-table" id="studentsTable">
                <thead>
                <tr><th>#</th><th>Photo</th><th>Student ID</th><th>Voter ID</th><th>Student Name</th><th>Gender</th><th>Faculty</th><th>Department</th><th>Batch</th><th>Semester</th><th>Attendance</th><th>Voting Status</th><th>Status</th><th class="no-print">Actions</th></tr>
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
    .students-table { width: 100% !important; border-collapse: collapse !important; font-size: 9pt; }
    .students-table th, .students-table td { border: 1px solid #888 !important; padding: 3px 6px !important; white-space: nowrap !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .students-table thead { display: table-header-group; }
    .students-table tr { page-break-inside: avoid; }
    .students-table thead th { background: #e8f5e9 !important; background-image: none !important; color: #000 !important; }
    .students-table tbody tr:nth-child(even) td { background: #f6faf7 !important; }
    .students-table .stu-photo { width: 22px !important; height: 22px !important; }
    /* Printed list: # | Student ID | Voter ID | Student Name | Faculty | Department | Batch | Voting Status */
    .students-table th:nth-child(2), .students-table td:nth-child(2),
    .students-table th:nth-child(6), .students-table td:nth-child(6),
    .students-table th:nth-child(10), .students-table td:nth-child(10),
    .students-table th:nth-child(11), .students-table td:nth-child(11),
    .students-table th:nth-child(13), .students-table td:nth-child(13),
    .students-table th:nth-child(14), .students-table td:nth-child(14) { display: none !important; }
    .students-table td:nth-child(4) { padding-right: 10px !important; }
    .students-table td:nth-child(4) .badge { border: 0 !important; background: none !important; padding: 0 3px 0 0 !important; font-size: inherit !important; font-weight: 400 !important; overflow: visible !important; }
    .students-table { font-size: 10pt; }
    .students-table tbody td { height: auto !important; }
    .students-table tbody td, .students-table tbody tr:nth-child(odd) td { color: #000 !important; }
    .students-table td:nth-child(3), .students-table td:nth-child(3) * { color: #000 !important; font-family: inherit !important; font-size: inherit !important; }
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

<!-- Add/Edit Modal -->
<div class="modal fade" id="studentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form id="studentForm" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title" id="studentModalTitle">Register Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="studentFormAlert"></div>
                    <input type="hidden" name="id" id="f_id">

                    <div class="avatar-block">
                        <label class="avatar-picker" for="f_photo" title="Click to choose a photo">
                            <img id="photoPreview" src="" alt="Student photo preview">
                            <span class="avatar-cam"><i class="bi bi-camera-fill"></i></span>
                        </label>
                        <input type="file" name="photo" id="f_photo" accept=".jpg,.jpeg,.png,.webp" hidden>
                        <div class="avatar-hint">Click the picture to upload a photo<br><span>JPG, PNG or WebP &middot; max 2MB</span></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Voter ID</label>
                        <input type="text" id="f_voter_id_display" class="form-control" readonly placeholder="Auto-generated when saved">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Student ID</label>
                        <input type="text" name="student_id" id="f_student_id" class="form-control" placeholder="e.g. 2626411158" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="student_name" id="f_student_name" class="form-control" placeholder="Ahmed Jama Abdi" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Telephone (Hormuud)</label>
                        <input type="tel" name="phone" id="f_phone" class="form-control" placeholder="e.g. 0615837586 or 0775837586" maxlength="16" inputmode="tel" required>
                        <div class="form-text">61 or 77 number. Sign Up and Forgot Password codes are sent to it by SMS. One number per student.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Gender</label>
                        <select name="gender" id="f_gender" class="form-select" required onchange="genderChanged()">
                            <option value="">-- Select Gender --</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Faculty</label>
                        <select name="class_id" id="f_class_id" class="form-select" required>
                            <option value="">-- Select Faculty --</option>
                            <?php foreach ($classStream['classes'] as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Department</label>
                        <select name="section_id" id="f_section_id" class="form-select" required>
                            <option value="">Select Faculty first</option>
                        </select>
                    </div>
                    <div class="row g-2">
                        <div class="col-7 mb-3">
                            <label class="form-label">Batch</label>
                            <select name="batch_id" id="f_batch_id" class="form-select" required>
                                <option value="">Select Department first</option>
                            </select>
                        </div>
                        <div class="col-5 mb-3">
                            <label class="form-label">Semester</label>
                            <input type="text" id="f_semester" class="form-control" readonly placeholder="From the batch">
                        </div>
                    </div>
                    <div class="form-text mb-3" id="f_batchHint">The semester comes from the batch. No batch yet? Create one under Organization &rsaquo; Batches.</div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="f_status" class="form-select">
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>
                    <p class="text-muted small mb-0">The Voter ID is generated automatically when a new student is saved.</p>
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
let studentsTable;
const CLASS_STREAMS = ' . json_encode($classStream['map']) . ';
const BATCHES = ' . json_encode($batches) . ';
// Batches of the chosen faculty + department (Active ones, plus the student\'s current batch when editing).
function fillBatches(keepId) {
    const c = document.getElementById("f_class_id").value, s = document.getElementById("f_section_id").value;
    const sel = document.getElementById("f_batch_id");
    const list = BATCHES.filter(b => String(b.class_id) === c && String(b.section_id) === s && (b.status === "Active" || String(b.id) === String(keepId)));
    sel.innerHTML = !s ? `<option value="">Select Department first</option>`
        : (list.length ? `<option value="">-- Select Batch --</option>` : `<option value="">No batch for this department yet</option>`) +
          list.map(b => `<option value="${b.id}">${b.code} - ${b.name}${b.status !== "Active" ? " (" + b.status + ")" : ""}</option>`).join("");
    sel.value = keepId ? String(keepId) : "";
    showSemester();
}
function showSemester() {
    const b = BATCHES.find(x => String(x.id) === document.getElementById("f_batch_id").value);
    document.getElementById("f_semester").value = b ? b.semester : "";
}
document.getElementById("f_class_id").addEventListener("change", () => setTimeout(() => fillBatches(), 0));
document.getElementById("f_section_id").addEventListener("change", () => fillBatches());
document.getElementById("f_batch_id").addEventListener("change", showSemester);
const classStreamPair = SJS.bindClassStream(document.getElementById("f_class_id"), document.getElementById("f_section_id"), CLASS_STREAMS);
SJS.bindStreamFilter(document.getElementById("filterClass"), document.getElementById("filterSection"), ' . json_encode(getStreamNamesByClassName($pdo)) . ');

const SCHOOL_NAME = ' . json_encode($schoolName) . ';
const SCHOOL_LOGO = ' . json_encode($schoolLogoUrl) . ';
const DEFAULT_AVATARS = { Male: SJS.baseUrl + "/img/male_profile.jpg", Female: SJS.baseUrl + "/img/Female_profile.png" };
const defaultAvatar = g => DEFAULT_AVATARS[g] || DEFAULT_AVATARS.Male;
// The four voting statuses: Voted (green), Pending (yellow/orange), Not Voted (red), Not Eligible (dark/neutral).
const VOTING_BADGE = { Voted: "bg-success", Pending: "bg-warning text-dark", "Not Voted": "bg-danger", "Not Eligible": "bg-dark" };
const votingBadgeClass = v => VOTING_BADGE[v] || "bg-dark";
let uploadedPreview = false;

function setPhotoPreview(url) {
    uploadedPreview = !!url;
    document.getElementById("photoPreview").src = url || defaultAvatar(document.getElementById("f_gender").value);
}
function genderChanged() {
    if (!uploadedPreview) document.getElementById("photoPreview").src = defaultAvatar(document.getElementById("f_gender").value);
}
function setVoterIdDisplay(value) {
    document.getElementById("f_voter_id_display").value = value || "";
}

document.getElementById("f_photo").addEventListener("change", function () {
    const file = this.files[0];
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
        SJS.toast("Photo must be 2MB or smaller.", "error");
        this.value = "";
        return;
    }
    setPhotoPreview(URL.createObjectURL(file));
});

setPhotoPreview(null);

function resetStudentForm() {
    document.getElementById("studentForm").reset();
    document.getElementById("f_id").value = "";
    document.getElementById("studentModalTitle").textContent = "Register Student";
    document.getElementById("studentSubmitBtn").textContent = "Register";
    document.getElementById("studentFormAlert").innerHTML = "";
    setPhotoPreview(null);
    setVoterIdDisplay("");
    fillBatches();
}

function editStudent(row) {
    document.getElementById("studentForm").reset();
    document.getElementById("studentModalTitle").textContent = "Edit Student";
    document.getElementById("studentSubmitBtn").textContent = "Save";
    document.getElementById("studentFormAlert").innerHTML = "";
    document.getElementById("f_gender").value = row.gender;
    setPhotoPreview(row.photo ? SJS.baseUrl + "/uploads/students/" + row.photo : null);
    setVoterIdDisplay(row.voter_id);
    document.getElementById("f_id").value = row.id;
    document.getElementById("f_student_id").value = row.student_id;
    document.getElementById("f_student_name").value = row.student_name;
    document.getElementById("f_phone").value = row.phone ? "0" + row.phone : "";
    classStreamPair.set(row.class_id, row.section_id);
    fillBatches(row.batch_id);
    document.getElementById("f_status").value = row.status;
    new bootstrap.Modal(document.getElementById("studentModal")).show();
}

function viewStudent(row) {
    const badge = (v, ok) => `<span class="badge bg-${v === ok ? "success" : "secondary"}">${v}</span>`;
    const vbadge = v => `<span class="badge ${votingBadgeClass(v)}">${v}</span>`;
    const item = (k, v) => `<div class="col-6"><div class="text-muted small">${k}</div><div class="fw-semibold">${v}</div></div>`;
    document.getElementById("viewBody").innerHTML =
        `<div class="text-center mb-3"><img src="${row.photo ? SJS.baseUrl + "/uploads/students/" + row.photo : defaultAvatar(row.gender)}" style="width:96px;height:96px;border-radius:50%;object-fit:cover;"></div>` +
        `<div class="row g-3">` + item("Student Name", row.student_name) + item("Telephone", row.phone ? SJS.fmtPhone(row.phone) : "-") + item("Account", row.activated_at ? "Activated" : "Not activated (Sign Up pending)") + item("Gender", row.gender) + item("Student ID", row.student_id) +
        item("Voter ID", `${row.voter_id.slice(0, -5)}<strong><em>${row.voter_id.slice(-5)}</em></strong>`) + item("Faculty", row.class_name) + item("Department", row.section_name) + item("Batch", row.batch_label) + item("Semester", row.semester) +
        item("Attendance (today)", badge(row.attendance, "Present")) + item("Voting Status", vbadge(row.voting_status)) +
        item("Positions Voted", row.vote_count) + item("Voted At", row.voted_at || "&mdash;") + item("Status", badge(row.status, "Active")) + `</div>`;
    new bootstrap.Modal(document.getElementById("viewModal")).show();
}

function deleteStudent(id, name) {
    SJS.confirmAction(`Delete ${name}? This removes the student and their login. Students with votes cannot be deleted.`, async () => {
        const fd = new FormData(); fd.append("action", "delete"); fd.append("id", id);
        const res = await SJS.api(SJS.baseUrl + "/api/students.php", { method: "POST", body: fd });
        SJS.toast(res.message, res.success ? "success" : "error");
        if (res.success) studentsTable.ajax.reload(null, false);
    });
}

function toggleStudent(id, name) {
    SJS.confirmAction(`Change active/inactive status for ${name}?`, async () => {
        const fd = new FormData();
        fd.append("action", "toggle");
        fd.append("id", id);
        const res = await SJS.api(SJS.baseUrl + "/api/students.php", { method: "POST", body: fd });
        SJS.toast(res.message, res.success ? "success" : "error");
        if (res.success) studentsTable.ajax.reload(null, false);
    });
}


const EXPORT_HEAD = ["#", "Student ID", "Voter ID", "Student Name", "Telephone", "Gender", "Faculty", "Department", "Batch", "Semester", "Attendance", "Voting Status", "Status"];
const VOTER_COL = 2;
// The PDF and the printed list carry only these columns (Excel keeps the full list above).
const PDF_HEAD = ["#", "Student ID", "Voter ID", "Student Name", "Faculty", "Department", "Batch", "Voting Status"];

function exportRows() {
    return studentsTable.rows({ search: "applied", order: "applied" }).data().toArray()
        .map((r, i) => [i + 1, r.student_id, r.voter_id, r.student_name, r.phone ? SJS.fmtPhone(r.phone) : "", r.gender, r.class_name, r.section_name, r.batch_label, r.semester, r.attendance, r.voting_status, r.status]);
}
function pdfRows() {
    // The PDF list is in alphabetical order of the student name (A to Z), numbered from 1.
    return studentsTable.rows({ search: "applied" }).data().toArray()
        .sort((a, b) => String(a.student_name).trim().localeCompare(String(b.student_name).trim(), "en", { sensitivity: "base" }) || String(a.student_id).localeCompare(String(b.student_id)))
        .map((r, i) => [i + 1, r.student_id, r.voter_id, r.student_name, r.class_name, r.section_name, r.batch_label, r.voting_status]);
}
function stamp() { return new Date().toISOString().slice(0, 10); }

function activeFilters() {
    const parts = [];
    const c = document.getElementById("filterClass").value;
    const st = document.getElementById("filterSection").value;
    const stat = document.getElementById("filterStatus").value;
    const q = studentsTable.search();
    if (c) parts.push("Faculty: " + c);
    if (st) parts.push("Department: " + st);
    const bt = document.getElementById("filterBatch").value;
    if (bt) parts.push("Batch: " + bt);
    const g = document.getElementById("filterGender").value, at = document.getElementById("filterAttendance").value;
    if (g) parts.push("Gender: " + g);
    if (at) parts.push("Attendance: " + at);
    const vs = document.getElementById("filterVoting").value;
    if (vs) parts.push("Voting: " + vs);
    if (stat) parts.push("Status: " + stat);
    if (q) parts.push("Search: \"" + q + "\"");
    return parts;
}
function filterLabel() { const p = activeFilters(); return p.length ? p.join("   |   ") : "All Faculties & Departments"; }
function fileSlug() {
    const c = document.getElementById("filterClass").value, st = document.getElementById("filterSection").value;
    return [c && c.replace(/\s+/g, "-"), st && "Department-" + st].filter(Boolean).join("_");
}

async function loadLogo(url) {
    if (!url) return null;
    try {
        const img = new Image();
        img.crossOrigin = "anonymous";
        await new Promise((ok, fail) => { img.onload = ok; img.onerror = fail; img.src = url; });
        const c = document.createElement("canvas");
        c.width = img.naturalWidth; c.height = img.naturalHeight;
        const ctx = c.getContext("2d");
        ctx.fillStyle = "#fff"; ctx.fillRect(0, 0, c.width, c.height);
        ctx.drawImage(img, 0, 0);
        return { data: c.toDataURL("image/jpeg", 0.92), ratio: c.height / c.width };
    } catch (e) { return null; }
}

async function downloadPdf() {
    if (!window.jspdf) { SJS.toast("PDF library could not be loaded. Check your internet connection.", "error"); return; }
    const btn = document.getElementById("btnPdf"); btn.disabled = true;
    try {
        const rows = pdfRows();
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
            doc.text("Student List Report", x, 21.5);
            doc.setFont("helvetica", "bold"); doc.setFontSize(10); doc.setTextColor(30, 126, 52);
            doc.text(filterLabel(), x, 27);
            doc.setFont("helvetica", "normal"); doc.setTextColor(60); doc.setFontSize(9);
            doc.text("Generated: " + generated, W - 14, 14, { align: "right" });
            doc.text("Total students: " + rows.length, W - 14, 20, { align: "right" });
            doc.setDrawColor(30, 126, 52); doc.setLineWidth(0.6); doc.line(14, 30.5, W - 14, 30.5);
        };
        doc.autoTable({
            head: [PDF_HEAD], body: rows, startY: 34,
            margin: { top: 34, left: 14, right: 14, bottom: 16 },
            styles: { fontSize: 10, cellPadding: 2.4, overflow: "ellipsize", valign: "middle", lineColor: [200, 205, 202], lineWidth: 0.1, textColor: 30 },
            headStyles: { fillColor: [30, 126, 52], textColor: 255, fontStyle: "bold" },
            alternateRowStyles: { fillColor: [246, 250, 247] },
            // Explicit widths (page width 269mm): the Voter ID column is drawn by hand, so it must not be auto-sized.
            columnStyles: { 0: { cellWidth: 12 }, 1: { cellWidth: 30 }, 2: { cellWidth: 40 }, 3: { cellWidth: 70 }, 4: { cellWidth: 36 }, 5: { cellWidth: 30 }, 6: { cellWidth: 28 }, 7: { cellWidth: 23 } },
            didDrawPage: header,
            // Last 5 digits of the Voter ID (the login password) in bold black italic.
            didParseCell: d => { if (d.section === "body" && d.column.index === VOTER_COL) { d.cell.custom = String(d.cell.raw); d.cell.text = [""]; } },
            didDrawCell: d => {
                if (d.section !== "body" || d.column.index !== VOTER_COL) return;
                const full = d.cell.custom || "", head = full.slice(0, -5), tail = full.slice(-5);
                const x = d.cell.x + d.cell.padding("left"), y = d.cell.y + d.cell.height / 2;
                doc.setFontSize(10); doc.setTextColor(0);
                doc.setFont("helvetica", "normal"); doc.text(head, x, y, { baseline: "middle" });
                const w = doc.getTextWidth(head);
                doc.setFont("helvetica", "bolditalic"); doc.text(tail, x + w, y, { baseline: "middle" });
                doc.setFont("helvetica", "normal");
            },
        });
        const pages = doc.internal.getNumberOfPages();
        for (let i = 1; i <= pages; i++) {
            doc.setPage(i); doc.setFontSize(8); doc.setTextColor(110);
            doc.text(SCHOOL_NAME + " \u2014 Students Voting Management System", 14, H - 8);
            doc.text("Page " + i + " of " + pages, W - 14, H - 8, { align: "right" });
            SJS.pdfCredit(doc, W, H);
        }
        doc.save("students_" + (fileSlug() ? fileSlug() + "_" : "") + stamp() + ".pdf");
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
        const ws = wb.addWorksheet("Students", {
            views: [{ state: "frozen", ySplit: HEAD_ROW }],
            pageSetup: { orientation: "landscape", paperSize: 9, fitToPage: true, fitToWidth: 1, fitToHeight: 0, printTitlesRow: HEAD_ROW + ":" + HEAD_ROW },
        });
        ws.mergeCells(1, 1, 1, n); ws.mergeCells(2, 1, 2, n); ws.mergeCells(3, 1, 3, n); ws.mergeCells(4, 1, 4, n);
        ws.getCell(1, 1).value = SCHOOL_NAME;
        ws.getCell(1, 1).font = { bold: true, size: 16, color: { argb: "FF14532D" } };
        ws.getCell(2, 1).value = "Student List Report";
        ws.getCell(2, 1).font = { bold: true, size: 12 };
        ws.getCell(3, 1).value = "Generated: " + new Date().toLocaleString() + "    |    Total students: " + rows.length;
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
                c.alignment = { vertical: "middle", horizontal: "left", wrapText: false };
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
        a.download = "students_" + (fileSlug() ? fileSlug() + "_" : "") + stamp() + ".xlsx";
        document.body.appendChild(a); a.click(); a.remove();
    } catch (e) {
        console.error(e); SJS.toast("Could not create the Excel file.", "error");
    } finally { btn.disabled = false; }
}

$(function () {
    studentsTable = $("#studentsTable").DataTable(SJS.dataTableDefaults({
        ajax: { url: SJS.baseUrl + "/api/students.php?action=list", dataSrc: "data" },
        order: [],
        responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, meta) => meta.row + meta.settings._iDisplayStart + 1 },
            { data: "photo", render: (d, t, row) => `<img class="stu-photo" src="${d ? SJS.baseUrl + "/uploads/students/" + d : defaultAvatar(row.gender)}" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">`, orderable: false, searchable: false },
            { data: "student_id", render: (d, t) => t === "display" ? `<code>${d}</code>` : d },
            { data: "voter_id", render: (d, t) => t === "display" ? `<span class="badge text-bg-light border" style="color:#000;">${d.slice(0, -5)}<strong><em>${d.slice(-5)}</em></strong></span>` : d },
            { data: "student_name", className: "col-name", render: (d, t, r) => t === "display" ? `<span class="name-cell" title="${d}">${d}</span>` + (r.phone ? `<div class="small text-muted"><i class="bi bi-phone"></i> ${SJS.fmtPhone(r.phone)}</div>` : `<div class="small text-warning">No phone</div>`) + (r.activated_at ? "" : `<span class="badge text-bg-warning" title="The student has not done Sign Up yet">Not activated</span>`) : d + " " + (r.phone || "") + " 0" + (r.phone || "") },
            { data: "gender", render: (g, t) => t === "display" ? `<i class="bi bi-gender-${g === "Female" ? "female text-danger" : "male text-primary"}"></i> ${g}` : g },
            { data: "class_name" },
            { data: "section_name" },
            { data: "batch_label", render: (d, t, r) => t === "display" ? (r.batch_id ? `<span class="badge text-bg-light border">${r.batch_code}</span> ${r.batch_name}` : `<span class="text-muted small">No batch</span>`) : d },
            { data: "semester" },
            { data: "attendance", render: (a, t) => t === "display" ? `<span class="badge bg-${a === "Present" ? "success" : a === "Absent" ? "danger" : "secondary"}">${a}</span>` : a },
            { data: "voting_status", render: (v, t) => t === "display" ? `<span class="badge ${votingBadgeClass(v)}">${v}</span>` : v },
            { data: "status", render: (s, t) => t === "display" ? `<span class="badge bg-${s === "Active" ? "success" : "secondary"}">${s}</span>` : s },
            { data: null, orderable: false, searchable: false, className: "no-print", render: (d, t, row) =>
                `<div class="d-flex gap-1 text-nowrap"><button class="btn btn-sm btn-outline-primary" title="View" onclick=\'viewStudent(${JSON.stringify(row)})\'><i class="bi bi-eye"></i></button> ` + (!CAN_MANAGE ? "</div>" :
                `<button class="btn btn-sm btn-info text-white" onclick=\'editStudent(${JSON.stringify(row)})\'><i class="bi bi-pencil-square"></i> Edit</button> ` +
                `<button class="btn btn-sm btn-${row.status === "Active" ? "danger" : "success"}" onclick="toggleStudent(${row.id}, ${JSON.stringify(row.student_name)})"><i class="bi bi-${row.status === "Active" ? "slash-circle" : "check-circle"}"></i> ${row.status === "Active" ? "Deactivate" : "Activate"}</button> ` +
                `<button class="btn btn-sm btn-outline-danger" title="Delete" onclick="deleteStudent(${row.id}, ${JSON.stringify(row.student_name)})"><i class="bi bi-trash"></i></button></div>`)
            },
        ],
    }));

    ["filterClass", "filterSection", "filterBatch", "filterGender", "filterAttendance", "filterVoting", "filterStatus"].forEach((id, idx) => {
        const colIndex = [6, 7, 8, 5, 10, 11, 12][idx];
        document.getElementById(id).addEventListener("change", function () {
            studentsTable.column(colIndex).search(this.value ? "^" + this.value + "$" : "", true, false).draw();
        });
    });

    window.addEventListener("beforeprint", () => {
        document.getElementById("pmDate").textContent = new Date().toLocaleString();
        document.getElementById("pmTotal").textContent = studentsTable.rows({ search: "applied" }).count();
        document.getElementById("pmFilter").textContent = "Filter: " + filterLabel();
    });

    // Deep link from Faculties & Departments: ?class=<Faculty>&stream=<Department>
    const qp = new URLSearchParams(location.search);
    [["class", "filterClass"], ["stream", "filterSection"]].forEach(([param, id]) => {
        const v = qp.get(param), el = document.getElementById(id);
        if (v && el && [...el.options].some(o => o.value === v)) { el.value = v; el.dispatchEvent(new Event("change")); }
    });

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
        } else {
            document.getElementById("studentFormAlert").innerHTML = `<div class="alert alert-danger py-2">${res.message}</div>`;
        }
    });
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
