<?php
/** Organization → Faculties */
require_once __DIR__ . '/../config/config.php';
requireRole('admin');

$pageTitle = 'Faculty Management';
$activeMenu = 'org_faculties';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4">
    <div class="card-header bg-transparent border-0 pt-3">
        <button class="btn btn-primary btn-sm" onclick="openForm()"><i class="bi bi-plus-lg"></i> Add Faculty</button>
    </div>
    <div class="card-body pt-2">
        <div class="table-responsive">
            <table class="table table-bordered table-striped align-middle w-100" id="orgTable">
                <thead><tr><th>#</th><th>Name</th><th>Code</th><th>Departments</th><th>Batches</th><th>Students</th><th>Candidates</th><th>Status</th><th class="no-print">Actions</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="formModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
    <form id="orgForm">
        <div class="modal-header"><h5 class="modal-title" id="formTitle">Add Faculty</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div id="formAlert"></div>
            <input type="hidden" name="id" id="f_id">
            <div class="mb-3"><label class="form-label">Faculty Name</label><input name="name" id="f_name" class="form-control" placeholder="e.g. Faculty of Computing & IT" maxlength="100" required></div>
            <div class="mb-3"><label class="form-label">Faculty Code</label><input name="code" id="f_code" class="form-control text-uppercase" placeholder="e.g. FCIT" maxlength="10" pattern="[A-Za-z]{1,10}" required></div>
            <div class="mb-1" id="f_statusWrap"><label class="form-label">Status</label><select name="status" id="f_status" class="form-select"><option>Active</option><option>Inactive</option></select></div>
        </div>
        <div class="modal-footer"><button class="btn btn-primary" id="f_save">Add</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button></div>
    </form>
</div></div></div>

<?php
$extraScripts = '<script>
const API = SJS.baseUrl + "/api/organization.php";
const esc = v => { const d = document.createElement("div"); d.textContent = v == null ? "" : v; return d.innerHTML; };
const modal = () => bootstrap.Modal.getOrCreateInstance(document.getElementById("formModal"));
let table, rows = [];
function openForm(id) {
    const r = rows.find(x => String(x.id) === String(id));
    document.getElementById("orgForm").reset();
    document.getElementById("formAlert").innerHTML = "";
    document.getElementById("formTitle").textContent = r ? "Edit Faculty" : "Add Faculty";
    document.getElementById("f_save").textContent = r ? "Save" : "Add";
    document.getElementById("f_statusWrap").hidden = !r;
    document.getElementById("f_id").value = r ? r.id : "";
    document.getElementById("f_name").value = r ? r.name : "";
    document.getElementById("f_code").value = r ? r.code : "";
    document.getElementById("f_status").value = r ? r.status : "Active";
    modal().show();
}
function del(id) {
    SJS.confirmAction("Delete this faculty? This only works if no departments, batches or students are linked to it.", async () => {
        const fd = new FormData(); fd.append("entity", "faculty"); fd.append("action", "delete"); fd.append("id", id);
        const r = await SJS.api(API, { method: "POST", body: fd });
        SJS.toast(r.message, r.success ? "success" : "error"); if (r.success) table.ajax.reload(null, false);
    });
}
$(function () {
    table = $("#orgTable").DataTable(SJS.dataTableDefaults({
        ajax: { url: API + "?entity=faculties", dataSrc: j => (rows = j.data || []) },
        order: [], responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, m) => m.row + m.settings._iDisplayStart + 1 },
            { data: "name", render: d => esc(d) },
            { data: "code", render: d => `<span class="badge text-bg-secondary">${esc(d)}</span>` },
            { data: "departments" }, { data: "batches" }, { data: "students" }, { data: "candidates" },
            { data: "status", render: s => `<span class="badge bg-${s === "Active" ? "success" : "secondary"}">${s}</span>` },
            { data: null, orderable: false, className: "no-print text-nowrap", render: (d, t, r) =>
                `<button class="btn btn-info btn-sm text-white" onclick="openForm(${r.id})"><i class="bi bi-pencil-square"></i> Edit</button> ` +
                `<button class="btn btn-danger btn-sm" onclick="del(${r.id})"><i class="bi bi-trash"></i> Delete</button>` },
        ],
    }));
    document.getElementById("orgForm").addEventListener("submit", async function (ev) {
        ev.preventDefault();
        const fd = new FormData(this); fd.append("entity", "faculty"); fd.append("action", "save");
        const r = await SJS.api(API, { method: "POST", body: fd });
        if (r.success) { modal().hide(); SJS.toast(r.message, "success"); table.ajax.reload(null, false); }
        else document.getElementById("formAlert").innerHTML = `<div class="alert alert-danger py-2">${esc(r.message)}</div>`;
    });
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
