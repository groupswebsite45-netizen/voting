<?php
require_once __DIR__ . '/../config/config.php';
requireAttendanceAccess();

$faculties = getAllowedFaculties($pdo);
$batches = getAttendanceBatches($pdo);
$today = date('Y-m-d');

$pageTitle = 'Check Attendance';
$activeMenu = 'check_attendance';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-sm-6 col-lg-4">
                <label class="form-label">Faculty</label>
                <select id="ck_class" class="form-select">
                    <option value="">-- Select Faculty --</option>
                    <?php foreach ($faculties as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-sm-6 col-lg-4">
                <label class="form-label">Batch</label>
                <select id="ck_batch" class="form-select"><option value="">All Batches</option></select>
            </div>
            <div class="col-6 col-sm-6 col-lg-4">
                <label class="form-label">Day</label>
                <input type="date" id="ck_day" class="form-control" value="<?= e($today) ?>" max="<?= e($today) ?>">
            </div>
        </div>
    </div>
</div>

<div id="ckEmpty" class="empty-state card rounded-4"><i class="bi bi-search"></i>Select a Faculty and Day to see the absent students.</div>

<div id="ckPanel" class="d-none">
    <div class="card rounded-4">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h6 class="fw-bold mb-0"><i class="bi bi-x-circle text-danger"></i> Absent Students</h6>
                    <div class="text-muted small" id="ckInfo"></div>
                </div>
                <button class="btn btn-outline-secondary btn-sm no-print" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle w-100" id="ckTable">
                    <thead><tr><th>No</th><th>Student ID</th><th>Student Name</th><th>Gender</th><th>Faculty</th><th>Batch</th><th>Day</th><th>Status</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script>
const LIMITED = ' . (getTakerBatchIds($pdo) ? 'true' : 'false') . ';   // taker limited to some batches
const BATCHES = ' . json_encode($batches) . ';
const classSel = document.getElementById("ck_class"), dayEl = document.getElementById("ck_day"), batchSel = document.getElementById("ck_batch");
const esc = v => { const d = document.createElement("div"); d.textContent = v == null ? "" : v; return d.innerHTML; };
const refreshBatches = () => {
    batchSel.innerHTML = `<option value="">All Batches</option>` + (!classSel.value ? "" : BATCHES.filter(b => String(b.class_id) === classSel.value)
        .map(b => `<option value="${b.id}">${esc(b.code)} - ${esc(b.name)}</option>`).join("") + (LIMITED ? "" : `<option value="-1">No batch</option>`));
    batchSel.disabled = !classSel.value;
};
let table = null;
const fmt = iso => iso.split("-").reverse().join("/");

async function load() {
    const ready = classSel.value && dayEl.value;
    document.getElementById("ckPanel").classList.toggle("d-none", !ready);
    document.getElementById("ckEmpty").classList.toggle("d-none", !!ready);
    if (!ready) return;
    const q = new URLSearchParams({ action: "report", from: dayEl.value, to: dayEl.value, class_id: classSel.value, batch_id: batchSel.value || 0, status: "Absent" });
    const res = await fetch(SJS.baseUrl + "/api/attendance.php?" + q).then(r => r.json()).catch(() => null);
    if (!res || !res.success) { SJS.toast(res ? res.message : "Could not load attendance.", "error"); return; }
    if (table) { table.destroy(); document.querySelector("#ckTable tbody").innerHTML = ""; }
    table = $("#ckTable").DataTable(SJS.dataTableDefaults({
        data: res.data, order: [], responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, m) => m.row + m.settings._iDisplayStart + 1 },
            { data: "student_id", render: d => `<code>${esc(d)}</code>` },
            { data: "student_name", render: d => `<strong>${esc(d)}</strong>` },
            { data: "gender", render: g => g === "Female" ? `<i class="bi bi-gender-female text-danger"></i> Female` : g === "Male" ? `<i class="bi bi-gender-male text-primary"></i> Male` : "-" },
            { data: "class_name", render: d => esc(d) },
            { data: "batch_label", render: d => esc(d) },
            { data: "attendance_date", render: d => fmt(d) },
            { data: "status", render: () => `<span class="badge bg-danger">Absent</span>` },
        ],
    }));
    document.getElementById("ckInfo").textContent = classSel.selectedOptions[0].text + (batchSel.value ? " | " + batchSel.selectedOptions[0].text : "") + " | " + fmt(dayEl.value) + " | " + res.data.length + " absent";
}
[batchSel, dayEl].forEach(el => el.addEventListener("change", load));
classSel.addEventListener("change", () => { refreshBatches(); load(); });
refreshBatches();
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
