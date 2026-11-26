<?php
/** Organization → Batches (faculty + department + semester; Batch Number drives the code: 1 -> B1). */
require_once __DIR__ . '/../config/config.php';
requireRole('admin');

$pageTitle = 'Batch Management';
$activeMenu = 'org_batches';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4">
    <div class="card-header bg-transparent border-0 pt-3">
        <button class="btn btn-primary btn-sm" onclick="openForm()"><i class="bi bi-plus-lg"></i> Add Batch</button>
    </div>
    <div class="card-body pt-2">
        <div class="table-responsive">
            <table class="table table-bordered table-striped align-middle w-100" id="orgTable">
                <thead><tr><th>#</th><th>Batch Number</th><th>Batch Name</th><th>Code</th><th>Faculty</th><th>Department</th><th>Semester</th><th>Students</th><th>Status</th><th class="no-print">Actions</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="formModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <form id="orgForm">
        <div class="modal-header"><h5 class="modal-title" id="formTitle">Add Batch</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div id="formAlert"></div>
            <input type="hidden" name="id" id="f_id">
            <div class="mb-3"><label class="form-label">Faculty</label><select name="faculty_id" id="f_faculty" class="form-select" required></select></div>
            <div class="mb-3"><label class="form-label">Department</label><select name="department_id" id="f_department" class="form-select" required><option value="">-- Select Faculty first --</option></select></div>
            <div class="mb-3"><label class="form-label">Semester</label><select name="semester_id" id="f_semester" class="form-select" required></select></div>
            <div class="row g-2">
                <div class="col-5 mb-3"><label class="form-label">Batch Number</label><input type="number" name="batch_number" id="f_number" class="form-control" min="1" max="9999" required>
                    <div class="form-text">Code: <strong id="f_codePreview">B?</strong></div></div>
                <div class="col-7 mb-3"><label class="form-label">Batch Name</label><input name="name" id="f_name" class="form-control" placeholder="e.g. Batch 2024" maxlength="30" required></div>
            </div>
            <div class="mb-1" id="f_statusWrap"><label class="form-label">Status</label><select name="status" id="f_status" class="form-select"><option>Active</option><option>Inactive</option><option>Closed</option></select></div>
        </div>
        <div class="modal-footer"><button class="btn btn-primary" id="f_save">Add</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
    </form>
</div></div></div>

<?php
$extraScripts = '<script>
const API = SJS.baseUrl + "/api/organization.php";
const esc = v => { const d = document.createElement("div"); d.textContent = v == null ? "" : v; return d.innerHTML; };
const modal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById("formModal"));
const statusColor = { Active: "success", Inactive: "secondary", Closed: "dark" };
let table, rows = [], lookups = { faculties: [], departments: [], semesters: [] };
async function loadLookups() { lookups = await SJS.api(API + "?entity=lookups"); }
function fillDepartments(facultyId, keepId) {
    document.getElementById("f_department").innerHTML = `<option value="">${facultyId ? "-- Select Department --" : "-- Select Faculty first --"}</option>` +
        lookups.departments.filter(d => String(d.faculty_id) === String(facultyId) && (d.status === "Active" || String(d.id) === String(keepId)))
            .map(d => `<option value="${d.id}">${esc(d.name)} (${esc(d.code)})</option>`).join("");
}
document.getElementById("f_faculty").addEventListener("change", e => fillDepartments(e.target.value));
document.getElementById("f_number").addEventListener("input", e => document.getElementById("f_codePreview").textContent = "B" + (parseInt(e.target.value, 10) || "?"));
async function openForm(id) {
    await loadLookups();
    const r = rows.find(x => String(x.id) === String(id));
    document.getElementById("orgForm").reset();
    document.getElementById("formAlert").innerHTML = "";
    document.getElementById("formTitle").textContent = r ? "Edit Batch" : "Add Batch";
    document.getElementById("f_save").textContent = r ? "Save" : "Add";
    document.getElementById("f_statusWrap").hidden = !r;
    document.getElementById("f_faculty").innerHTML = `<option value="">-- Select Faculty --</option>` +
        lookups.faculties.filter(f => f.status === "Active" || (r && String(f.id) === String(r.faculty_id))).map(f => `<option value="${f.id}">${esc(f.name)}</option>`).join("");
    document.getElementById("f_semester").innerHTML = `<option value="">-- Select Semester --</option>` + lookups.semesters.map(s => `<option value="${s.id}">${esc(s.name)}</option>`).join("");
    document.getElementById("f_id").value = r ? r.id : "";
    document.getElementById("f_faculty").value = r ? r.faculty_id : "";
    fillDepartments(r ? r.faculty_id : "", r ? r.department_id : null);
    document.getElementById("f_department").value = r ? r.department_id : "";
    document.getElementById("f_semester").value = r ? r.semester_id : "";
    document.getElementById("f_number").value = r ? r.batch_number : lookups.next_batch_number;
    document.getElementById("f_codePreview").textContent = "B" + (r ? r.batch_number : lookups.next_batch_number);
    document.getElementById("f_name").value = r ? r.name : "";
    document.getElementById("f_status").value = r ? r.status : "Active";
    modal().show();
}
function del(id) {
    SJS.confirmAction("Delete this batch? Only possible when no students are in it.", async () => {
        const fd = new FormData(); fd.append("entity", "batch"); fd.append("action", "delete"); fd.append("id", id);
        const r = await SJS.api(API, { method: "POST", body: fd });
        SJS.toast(r.message, r.success ? "success" : "error"); if (r.success) table.ajax.reload(null, false);
    });
}
$(async function () {
    await loadLookups();
    table = $("#orgTable").DataTable(SJS.dataTableDefaults({
        ajax: { url: API + "?entity=batches", dataSrc: j => (rows = j.data || []) },
        order: [], responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, m) => m.row + m.settings._iDisplayStart + 1 },
            { data: "batch_number" },
            { data: "name", render: d => esc(d) },
            { data: "code", render: d => `<span class="badge text-bg-secondary">${esc(d)}</span>` },
            { data: "faculty", render: d => esc(d) },
            { data: "department", render: d => esc(d) },
            { data: "semester", render: d => esc(d) },
            { data: "students" },
            { data: "status", render: s => `<span class="badge bg-${statusColor[s] || "secondary"}">${s}</span>` },
            { data: null, orderable: false, className: "no-print text-nowrap", render: (d, t, r) =>
                `<button class="btn btn-info btn-sm text-white" onclick="openForm(${r.id})"><i class="bi bi-pencil-square"></i> Edit</button> ` +
                `<button class="btn btn-danger btn-sm" onclick="del(${r.id})"><i class="bi bi-trash"></i> Delete</button>` },
        ],
    }));
    document.getElementById("orgForm").addEventListener("submit", async function (ev) {
        ev.preventDefault();
        const fd = new FormData(this); fd.append("entity", "batch"); fd.append("action", "save");
        const r = await SJS.api(API, { method: "POST", body: fd });
        if (r.success) { modal().hide(); SJS.toast(r.message, "success"); table.ajax.reload(null, false); }
        else document.getElementById("formAlert").innerHTML = `<div class="alert alert-danger py-2">${esc(r.message)}</div>`;
    });
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
