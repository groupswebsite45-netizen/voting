<?php
/** Organization → Batches (each batch belongs to one faculty; Batch Number drives the code: 1 -> B1). */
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
                <thead><tr><th>#</th><th>Batch Number</th><th>Batch Name</th><th>Code</th><th>Faculty</th><th>Students</th><th>Status</th><th class="no-print">Actions</th></tr></thead>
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
            <div class="row g-2">
                <div class="col-5 mb-3"><label class="form-label">Batch Number</label><input type="number" name="batch_number" id="f_number" class="form-control" min="1" max="9999" required>
                    <div class="form-text">Code: <strong id="f_codePreview">B?</strong> (faculty code + batch)</div></div>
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
let table, rows = [], lookups = { faculties: [] };
async function loadLookups() { lookups = await SJS.api(API + "?entity=lookups"); }
const codePreview = () => { const f = lookups.faculties.find(x => String(x.id) === document.getElementById("f_faculty").value);
    document.getElementById("f_codePreview").textContent = (f ? f.code + "-" : "") + "B" + (parseInt(document.getElementById("f_number").value, 10) || "?"); };
document.getElementById("f_number").addEventListener("input", codePreview);
document.getElementById("f_faculty").addEventListener("change", codePreview);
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
    document.getElementById("f_id").value = r ? r.id : "";
    document.getElementById("f_faculty").value = r ? r.faculty_id : "";
    document.getElementById("f_number").value = r ? r.batch_number : "";
    codePreview();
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
        else if (!r.errors) document.getElementById("formAlert").innerHTML = `<div class="alert alert-danger py-2">${esc(r.message)}</div>`;
    });
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
