<?php
/** Chairpersons: students with the second level of authority after the Social Affairs Officer (max 2 active). */
require_once __DIR__ . '/../config/config.php';
requireRole('admin');

$pageTitle = 'Chairpersons';
$activeMenu = 'chairpersons';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div class="text-muted small" style="max-width:780px;">
            <i class="bi bi-info-circle"></i> A Chairperson is a <strong>student</strong> who leads the Election Committee, with the second level of authority after the Social Affairs Officer.
            They log in with their own Student ID and password. At most <strong>2</strong> can be active.
            <div class="mt-1">
                <span class="text-success"><i class="bi bi-check-circle"></i> Can:</span> view the overview, students, candidates and results &middot; open and close elections &middot; manage Attendance Takers &middot; take attendance and see reports.
                <br><span class="text-danger"><i class="bi bi-x-circle"></i> Cannot:</span> add, edit or delete students, candidates or elections &middot; change Organization, Positions, Users or Settings.
            </div>
        </div>
        <div class="text-end">
            <div class="small text-muted mb-1">Active: <strong id="activeCount">0</strong> / 2</div>
            <button class="btn btn-primary btn-sm" id="btnAdd" onclick="openChair()"><i class="bi bi-person-plus"></i> Add Chairperson</button>
        </div>
    </div>
</div>

<div class="card rounded-4">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle w-100" id="chairTable">
                <thead><tr><th>#</th><th>Photo</th><th>Code</th><th>Student ID</th><th>Name</th><th>Faculty / Department</th><th>Batch</th><th>Semester</th><th>Status</th><th class="no-print">Action</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="chairModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <form id="chairForm" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title">Add Chairperson</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div id="chairAlert"></div>
            <label class="form-label">Student ID</label>
            <div class="input-group mb-1">
                <input name="student_id" id="ch_student" class="form-control text-uppercase" maxlength="30" placeholder="e.g. SNU2026001" required>
                <button type="button" class="btn btn-outline-primary" onclick="lookup()"><i class="bi bi-search"></i> Find</button>
            </div>
            <div class="form-text mb-3">Type the Student ID (or Voter ID) and press Find or Enter.</div>
            <div id="ch_card" class="d-none border rounded-3 p-3 mb-3 bg-light">
                <div class="d-flex gap-3 align-items-center">
                    <img id="ch_photo" src="" alt="" class="rounded-circle border" style="width:64px;height:64px;object-fit:cover;">
                    <div>
                        <div class="fw-bold fs-5" id="ch_name"></div>
                        <div class="small"><span class="text-muted">Faculty:</span> <strong id="ch_faculty"></strong> &middot; <span class="text-muted">Department:</span> <strong id="ch_department"></strong></div>
                        <div class="small"><span class="text-muted">Batch:</span> <strong id="ch_batch"></strong> &middot; <span class="text-muted">Semester:</span> <strong id="ch_semester"></strong></div>
                        <div class="small text-muted">Student ID <span id="ch_sid" class="font-monospace"></span> &middot; Voter ID <span id="ch_vid" class="font-monospace"></span></div>
                        <div class="small text-muted"><i class="bi bi-phone"></i> <span id="ch_phone"></span></div>
                    </div>
                </div>
            </div>
            <div class="mb-1"><label class="form-label">Status</label><select name="status" id="ch_status" class="form-select"><option>Active</option><option>Inactive</option></select></div>
        </div>
        <div class="modal-footer"><button class="btn btn-primary">Save</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
    </form>
</div></div></div>

<?php
$extraScripts = '<script>
const API = SJS.baseUrl + "/api/chairpersons.php";
const esc = v => { const d = document.createElement("div"); d.textContent = v == null ? "" : v; return d.innerHTML; };
const modal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById("chairModal"));
const avatar = r => r.photo ? SJS.baseUrl + "/uploads/students/" + r.photo : (r.gender === "Female" ? SJS.baseUrl + "/img/Female_profile.png" : SJS.baseUrl + "/img/male_profile.jpg");
let table;

function showStudent(s) {
    document.getElementById("ch_card").classList.toggle("d-none", !s);
    if (!s) return;
    document.getElementById("ch_photo").src = s.photo;
    [["ch_name", s.name], ["ch_faculty", s.faculty], ["ch_department", s.department], ["ch_batch", s.batch], ["ch_semester", s.semester], ["ch_sid", s.student_id], ["ch_vid", s.voter_id], ["ch_phone", s.phone]]
        .forEach(([id, v]) => document.getElementById(id).textContent = v);
}
async function lookup() {
    const code = document.getElementById("ch_student").value.trim();
    const box = document.getElementById("chairAlert");
    box.innerHTML = ""; showStudent(null);
    if (!code) return;
    const r = await SJS.api(API + "?action=lookup&student_id=" + encodeURIComponent(code));
    if (!r.success) { box.innerHTML = `<div class="alert alert-danger py-2">${esc(r.message)}</div>`; return; }
    const s = r.student;
    if (s.already) box.innerHTML = `<div class="alert alert-warning py-2">${esc(s.name)} is already a Chairperson.</div>`;
    else if (s.candidate) box.innerHTML = `<div class="alert alert-danger py-2">${esc(s.name)} is a candidate in an election and cannot be a Chairperson (conflict of interest).</div>`;
    else if (s.status !== "Active") box.innerHTML = `<div class="alert alert-warning py-2">${esc(s.name)} is inactive and cannot be a Chairperson.</div>`;
    showStudent(s);
}
document.getElementById("ch_student").addEventListener("keydown", e => { if (e.key === "Enter") { e.preventDefault(); lookup(); } });
document.getElementById("ch_student").addEventListener("blur", lookup);

function openChair() {
    document.getElementById("chairForm").reset();
    document.getElementById("chairAlert").innerHTML = "";
    showStudent(null);
    modal().show();
}
function act(action, id, msg) {
    const go = async () => {
        const fd = new FormData(); fd.append("action", action); fd.append("id", id);
        const r = await SJS.api(API, { method: "POST", body: fd });
        SJS.toast(r.message, r.success ? "success" : "error");
        if (r.success) table.ajax.reload(null, false);
    };
    msg ? SJS.confirmAction(msg, go) : go();
}
$(function () {
    table = $("#chairTable").DataTable(SJS.dataTableDefaults({
        ajax: { url: API + "?action=list", dataSrc: j => { document.getElementById("activeCount").textContent = j.active; return j.data || []; } },
        order: [], responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, m) => m.row + m.settings._iDisplayStart + 1 },
            { data: "photo", orderable: false, searchable: false, render: (d, t, r) => `<img src="${avatar(r)}" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">` },
            { data: "chair_code", render: d => `<span class="badge text-bg-light border font-monospace">${esc(d)}</span>` },
            { data: "student_id", render: d => `<code>${esc(d)}</code>` },
            { data: "student_name", render: (d, t, r) => `<strong>${esc(d)}</strong><div class="small text-muted">${r.phone ? `<i class="bi bi-phone"></i> ${SJS.fmtPhone(r.phone)}` : "No phone"}</div>` },
            { data: "faculty", render: (d, t, r) => `${esc(d)}<div class="small text-muted">${esc(r.department)}</div>` },
            { data: "batch_label", render: d => esc(d) },
            { data: "semester", render: d => esc(d) },
            { data: "status", render: (s, t, r) => `<span class="badge bg-${s === "Active" ? "success" : "secondary"}">${s}</span>` + (r.student_status !== "Active" ? ` <span class="badge bg-danger">Student inactive</span>` : "") },
            { data: null, orderable: false, className: "no-print text-nowrap", render: (d, t, r) =>
                `<button class="btn btn-sm btn-outline-secondary" onclick="act(\'toggle\', ${r.id})" title="${r.status === "Active" ? "Deactivate" : "Activate"}"><i class="bi bi-toggle-${r.status === "Active" ? "on" : "off"}"></i></button> ` +
                `<button class="btn btn-sm btn-outline-danger" onclick="act(\'delete\', ${r.id}, \'Remove this Chairperson? They stay a normal student.\')" title="Remove"><i class="bi bi-trash"></i></button>` },
        ],
    }));
    document.getElementById("chairForm").addEventListener("submit", async function (ev) {
        ev.preventDefault();
        const fd = new FormData(this); fd.append("action", "create");
        const r = await SJS.api(API, { method: "POST", body: fd });
        if (r.success) { modal().hide(); SJS.toast(r.message, "success"); table.ajax.reload(null, false); }
        else document.getElementById("chairAlert").innerHTML = `<div class="alert alert-danger py-2">${esc(r.message)}</div>`;
    });
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
