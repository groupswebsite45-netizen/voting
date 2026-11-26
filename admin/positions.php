<?php
require_once __DIR__ . '/../config/config.php';
requireStaff();

$currentYear = academicYearFor();
$pageTitle = 'Position';
$activeMenu = 'positions';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div class="text-muted small"><i class="bi bi-calendar3"></i> Current academic year: <strong><?= e($currentYear) ?></strong></div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#positionModal" onclick="resetPositionForm()"><i class="bi bi-plus-circle"></i> Add Position</button>
    </div>
</div>

<div class="card rounded-4">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle w-100" id="positionsTable">
                <thead><tr><th>No</th><th>Position ID</th><th>Position Name</th><th>Academic Year</th><th>Status</th><th>Total Candidates</th><th class="no-print">Action</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add / Edit -->
<div class="modal fade" id="positionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="positionForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="positionModalTitle">Add Position</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="positionFormAlert"></div>
                    <input type="hidden" name="id" id="p_id">
                    <div class="mb-3">
                        <label class="form-label">Position ID</label>
                        <input type="text" id="p_position_id" class="form-control" readonly placeholder="Auto-generated (SNUGM-POS-26####)">
                    </div>
                    <div class="mb-3"><label class="form-label">Position Name</label><input type="text" name="name" id="p_name" class="form-control" required maxlength="100" placeholder="e.g. Student Union President"></div>
                    <div class="mb-3">
                        <label class="form-label">Academic Year</label>
                        <input type="text" id="p_year" class="form-control" readonly value="<?= e($currentYear) ?>">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Status</label>
                        <select name="status" id="p_status" class="form-select"><option value="Active">Active</option><option value="Inactive">Inactive</option></select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary" id="positionSubmitBtn">Save</button>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script>
const CAN_MANAGE = ' . (canManage() ? 'true' : 'false') . ';
let positionsTable;
const CURRENT_YEAR = ' . json_encode($currentYear) . ';
const esc = v => { const d = document.createElement("div"); d.textContent = v == null ? "" : v; return d.innerHTML; };

function resetPositionForm() {
    document.getElementById("positionForm").reset();
    document.getElementById("p_id").value = "";
    document.getElementById("p_position_id").value = "";
    document.getElementById("p_year").value = CURRENT_YEAR;
    document.getElementById("positionModalTitle").textContent = "Add Position";
    document.getElementById("positionFormAlert").innerHTML = "";
}

function rowById(id) { return positionsTable.rows().data().toArray().find(r => String(r.id) === String(id)); }

function editPosition(id) {
    const row = rowById(id);
    document.getElementById("positionForm").reset();
    document.getElementById("positionModalTitle").textContent = "Edit Position";
    document.getElementById("positionFormAlert").innerHTML = "";
    document.getElementById("p_id").value = row.id;
    document.getElementById("p_position_id").value = row.position_id;
    document.getElementById("p_year").value = row.academic_year;
    document.getElementById("p_name").value = row.name;
    document.getElementById("p_status").value = row.status;
    new bootstrap.Modal(document.getElementById("positionModal")).show();
}

function deletePosition(id) {
    const r = rowById(id);
    SJS.confirmAction(`Delete the position "${r.name}"? This cannot be undone.`, async () => {
        const fd = new FormData(); fd.append("action", "delete"); fd.append("id", id);
        const res = await SJS.api(SJS.baseUrl + "/api/positions.php", { method: "POST", body: fd });
        SJS.toast(res.message, res.success ? "success" : "error");
        if (res.success) positionsTable.ajax.reload(null, false);
    });
}

$(function () {
    positionsTable = $("#positionsTable").DataTable(SJS.dataTableDefaults({
        ajax: { url: SJS.baseUrl + "/api/positions.php?action=list", dataSrc: "data" },
        order: [],
        responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, meta) => meta.row + meta.settings._iDisplayStart + 1 },
            { data: "position_id", render: d => `<span class="badge text-bg-light border">${esc(d)}</span>` },
            { data: "name" },
            { data: "academic_year" },
            { data: "status", render: s => `<span class="badge bg-${s === "Active" ? "success" : "secondary"}">${s}</span>` },
            { data: "candidate_count" },
            { data: null, orderable: false, className: "no-print text-nowrap", render: (d, t, row) =>
                `<button class="btn btn-sm btn-outline-primary" onclick="editPosition(${row.id})"><i class="bi bi-pencil-square"></i> Edit</button> ` +
                `<button class="btn btn-sm btn-outline-danger" onclick="deletePosition(${row.id})"><i class="bi bi-trash"></i> Delete</button>`
            },
        ],
    }));

    document.getElementById("positionForm").addEventListener("submit", async function (ev) {
        ev.preventDefault();
        const id = document.getElementById("p_id").value;
        const fd = new FormData(this);
        fd.append("action", id ? "update" : "create");
        const res = await SJS.api(SJS.baseUrl + "/api/positions.php", { method: "POST", body: fd });
        if (res.success) {
            bootstrap.Modal.getInstance(document.getElementById("positionModal")).hide();
            SJS.toast(res.message, "success");
            positionsTable.ajax.reload(null, false);
        } else {
            document.getElementById("positionFormAlert").innerHTML = `<div class="alert alert-danger py-2">${res.message}</div>`;
        }
    });
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
