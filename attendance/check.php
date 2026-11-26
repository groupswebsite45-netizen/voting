<?php
require_once __DIR__ . '/../config/config.php';
requireAttendanceAccess();

$classStream = getAllowedClassStream($pdo);
$batches = getAttendanceBatches($pdo);
$today = date('Y-m-d');

$pageTitle = 'Check Attendance';
$activeMenu = 'check_attendance';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label">Faculty</label>
                <select id="ck_class" class="form-select">
                    <option value="">-- Select Faculty --</option>
                    <?php foreach ($classStream['classes'] as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-sm-6 col-lg-3">
                <label class="form-label">Department</label>
                <select id="ck_stream" class="form-select"><option value="">Select Faculty first</option></select>
            </div>
            <div class="col-6 col-sm-6 col-lg-3">
                <label class="form-label">Batch</label>
                <select id="ck_batch" class="form-select"><option value="">All Batches</option></select>
            </div>
            <div class="col-6 col-sm-6 col-lg-3">
                <label class="form-label">Day</label>
                <input type="date" id="ck_day" class="form-control" value="<?= e($today) ?>" max="<?= e($today) ?>">
            </div>
        </div>
    </div>
</div>

<div id="ckEmpty" class="empty-state card rounded-4"><i class="bi bi-search"></i>Select a Faculty, Department and Day to see the absent students.</div>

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
                    <thead><tr><th>No</th><th>Student ID</th><th>Student Name</th><th>Faculty</th><th>Department</th><th>Batch</th><th>Semester</th><th>Day</th><th>Status</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script>
const CLASS_STREAMS = ' . json_encode($classStream['map']) . ';
const BATCHES = ' . json_encode($batches) . ';
const classSel = document.getElementById("ck_class"), streamSel = document.getElementById("ck_stream"), dayEl = document.getElementById("ck_day"), batchSel = document.getElementById("ck_batch");
SJS.bindClassStream(classSel, streamSel, CLASS_STREAMS);
const refreshBatches = () => SJS.fillBatchSelect(batchSel, BATCHES, classSel.value || -1, streamSel.value || -1, { all: "All Batches", none: true });
let table = null;
const fmt = iso => iso.split("-").reverse().join("/");

async function load() {
    const ready = classSel.value && streamSel.value && dayEl.value;
    document.getElementById("ckPanel").classList.toggle("d-none", !ready);
    document.getElementById("ckEmpty").classList.toggle("d-none", !!ready);
    if (!ready) return;
    const q = new URLSearchParams({ action: "report", from: dayEl.value, to: dayEl.value, class_id: classSel.value, section_id: streamSel.value, batch_id: batchSel.value || 0, status: "Absent" });
    const res = await fetch(SJS.baseUrl + "/api/attendance.php?" + q).then(r => r.json()).catch(() => null);
    if (!res || !res.success) { SJS.toast(res ? res.message : "Could not load attendance.", "error"); return; }
    if (table) { table.destroy(); document.querySelector("#ckTable tbody").innerHTML = ""; }
    table = $("#ckTable").DataTable(SJS.dataTableDefaults({
        data: res.data, order: [], responsive: false,
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, m) => m.row + m.settings._iDisplayStart + 1 },
            { data: "student_id", render: d => `<code>${d}</code>` },
            { data: "student_name", render: d => `<strong>${d}</strong>` },
            { data: "class_name" },
            { data: "section_name" },
            { data: "batch_label" },
            { data: "semester" },
            { data: "attendance_date", render: d => fmt(d) },
            { data: "status", render: () => `<span class="badge bg-danger">Absent</span>` },
        ],
    }));
    document.getElementById("ckInfo").textContent = classSel.selectedOptions[0].text + " - Department " + streamSel.selectedOptions[0].text + (batchSel.value ? " | " + batchSel.selectedOptions[0].text : "") + " | " + fmt(dayEl.value) + " | " + res.data.length + " absent";
}
[batchSel, dayEl].forEach(el => el.addEventListener("change", load));
[classSel, streamSel].forEach(el => el.addEventListener("change", () => { refreshBatches(); load(); }));
refreshBatches();
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
