<?php
require_once __DIR__ . '/../config/config.php';
requireAttendanceAccess();

$classStream = getAllowedClassStream($pdo);
$batches = getAttendanceBatches($pdo);
$semesters = getSemesters($pdo);
$today = date('Y-m-d');

$pageTitle = 'Attendance Reports';
$activeMenu = 'attendance_reports';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-lg-2">
                <label class="form-label">From</label>
                <input type="date" id="rp_from" class="form-control" value="<?= e(date('Y-m-01')) ?>" max="<?= e($today) ?>">
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label">To</label>
                <input type="date" id="rp_to" class="form-control" value="<?= e($today) ?>" max="<?= e($today) ?>">
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label">Faculty</label>
                <select id="rp_class" class="form-select">
                    <option value="">All Faculties</option>
                    <?php foreach ($classStream['classes'] as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label">Department</label>
                <select id="rp_stream" class="form-select"><option value="">All Departments</option></select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label">Batch</label>
                <select id="rp_batch" class="form-select"><option value="">All Batches</option></select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label">Semester</label>
                <select id="rp_semester" class="form-select">
                    <option value="">All Semesters</option>
                    <?php foreach ($semesters as $sm): ?><option value="<?= $sm['id'] ?>"><?= e($sm['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-lg-2">
                <label class="form-label">Status</label>
                <select id="rp_status" class="form-select">
                    <option value="">All</option>
                    <option value="Present">Present</option>
                    <option value="Absent">Absent</option>
                </select>
            </div>
            <div class="col-6 col-lg-2 d-flex align-items-end">
                <button class="btn btn-primary w-100" id="btnGenerate"><i class="bi bi-search"></i> Generate Report</button>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-people"></i></div><div><div class="stat-label">Total Students</div><div class="stat-value" id="sumStudents">0</div></div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-check-circle"></i></div><div><div class="stat-label">Present</div><div class="stat-value" id="sumPresent">0</div></div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-x-circle"></i></div><div><div class="stat-label">Absent</div><div class="stat-value" id="sumAbsent">0</div></div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-graph-up"></i></div><div><div class="stat-label">Attendance %</div><div class="stat-value" id="sumPct">0%</div></div></div></div>
</div>

<div class="card rounded-4 mb-3 no-print">
    <div class="card-body d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div class="text-muted small" id="rp_info">&nbsp;</div>
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-outline-danger btn-sm" id="btnPdf" onclick="downloadPdf()"><i class="bi bi-file-earmark-pdf"></i> Download PDF</button>
            <button class="btn btn-outline-success btn-sm" id="btnExcel" onclick="exportExcel()"><i class="bi bi-file-earmark-excel"></i> Download Excel</button>
            <button class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
        </div>
    </div>
</div>

<div class="card rounded-4">
    <div class="card-body">
        <div class="print-only print-meta"><strong>Attendance Report</strong> &mdash; <span id="pmInfo"></span></div>
        <div class="table-responsive">
            <table class="table table-bordered table-striped align-middle w-100 students-table" id="reportTable">
                <thead><tr><th>No</th><th>Student</th><th>Faculty</th><th>Department</th><th>Batch</th><th>Semester</th><th>Date</th><th>Status</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<style media="print">
    @page { size: A4 landscape; margin: 10mm; }
    .print-only { display: block !important; }
    .card { border: 0 !important; box-shadow: none !important; }
    .card-body { padding: 0 !important; }
    .table-responsive { overflow: visible !important; }
    .students-table { width: 100% !important; border-collapse: collapse !important; font-size: 9.5pt; }
    .students-table th, .students-table td { border: 1px solid #888 !important; padding: 3px 6px !important; white-space: nowrap !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .students-table thead { display: table-header-group; }
    .students-table tr { page-break-inside: avoid; }
    .students-table thead th { background: #e8f5e9 !important; background-image: none !important; color: #000 !important; }
</style>

<?php
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.2/dist/jspdf.plugin.autotable.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js"></script>
<script>
const SCHOOL_NAME = ' . json_encode($schoolName) . ';
const SCHOOL_LOGO = ' . json_encode($schoolLogoUrl) . ';
const CLASS_STREAMS = ' . json_encode($classStream['map']) . ';
const BATCHES = ' . json_encode($batches) . ';

const fromEl = document.getElementById("rp_from"), toEl = document.getElementById("rp_to");
const classSel = document.getElementById("rp_class"), streamSel = document.getElementById("rp_stream"), statusSel = document.getElementById("rp_status");
SJS.bindClassStream(classSel, streamSel, CLASS_STREAMS, { pick: "All Departments", first: "All Departments" });
const batchSel = document.getElementById("rp_batch"), semSel = document.getElementById("rp_semester");
const refreshBatches = () => SJS.fillBatchSelect(batchSel, BATCHES, classSel.value, streamSel.value, { all: "All Batches", none: true });
refreshBatches();

let reportTable = null;
let rows = [];

const fmtShort = iso => iso.split("-").reverse().join("/");
const badgeFor = s => ({ Present: "success", Absent: "danger", Late: "warning", Excused: "info" }[s] || "secondary");
const optText = sel => sel.value ? sel.selectedOptions[0].text : null;

function filterParts() {
    return {
        range: fmtShort(fromEl.value) + (fromEl.value === toEl.value ? "" : " - " + fmtShort(toEl.value)),
        cls: optText(classSel) || "All Faculties",
        stream: optText(streamSel) || "All Departments",
        batch: optText(batchSel) || "All Batches",
        semester: optText(semSel) || "All Semesters",
        status: statusSel.value || "All",
    };
}

function summarize() {
    const present = rows.filter(r => r.status === "Present").length;
    const absent = rows.filter(r => r.status === "Absent").length;
    const students = new Set(rows.map(r => r.student_id)).size;
    const pct = rows.length ? Math.round(present / rows.length * 1000) / 10 : 0;
    document.getElementById("sumStudents").textContent = students;
    document.getElementById("sumPresent").textContent = present;
    document.getElementById("sumAbsent").textContent = absent;
    document.getElementById("sumPct").textContent = pct + "%";
    const f = filterParts();
    document.getElementById("rp_info").textContent = "Date: " + f.range + "  |  Faculty: " + f.cls + "  |  Department: " + f.stream + "  |  Batch: " + f.batch + "  |  Semester: " + f.semester + "  |  Status: " + f.status + "  |  " + rows.length + " records";
    return { present, absent, students, pct };
}

function buildTable() {
    if (reportTable) { reportTable.destroy(); document.querySelector("#reportTable tbody").innerHTML = ""; }
    reportTable = $("#reportTable").DataTable(SJS.dataTableDefaults({
        data: rows,
        responsive: false,
        order: [],
        columns: [
            { data: null, orderable: false, searchable: false, render: (d, t, r, meta) => meta.row + meta.settings._iDisplayStart + 1 },
            { data: "student_name" },
            { data: "class_name" },
            { data: "section_name" },
            { data: "batch_label" },
            { data: "semester" },
            { data: "attendance_date", render: (d, t) => t === "display" ? fmtShort(d) : d },
            { data: "status", render: (d, t) => t === "display" ? `<span class="badge bg-${badgeFor(d)}">${d}</span>` : d },
        ],
    }));
}

async function generate() {
    if (!fromEl.value || !toEl.value) { SJS.toast("Choose a From and To date.", "warning"); return; }
    if (fromEl.value > toEl.value) { SJS.toast("The From date must be before the To date.", "warning"); return; }
    const q = new URLSearchParams({ action: "report", from: fromEl.value, to: toEl.value, class_id: classSel.value || 0, section_id: streamSel.value || 0, batch_id: batchSel.value || 0, semester_id: semSel.value || 0, status: statusSel.value });
    const res = await fetch(SJS.baseUrl + "/api/attendance.php?" + q).then(r => r.json()).catch(() => null);
    if (!res || !res.success) { SJS.toast(res ? res.message : "Could not load the report.", "error"); return; }
    rows = res.data;
    buildTable();
    summarize();
}

// ---------- exports (use the rows currently shown: filters + table search) ----------
const shown = () => reportTable.rows({ search: "applied", order: "applied" }).data().toArray();
const fileTag = () => "attendance_report_" + fromEl.value + "_to_" + toEl.value;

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

function summaryLine(list) {
    const p = list.filter(r => r.status === "Present").length, a = list.filter(r => r.status === "Absent").length;
    const pct = list.length ? Math.round(p / list.length * 1000) / 10 : 0;
    return "Present: " + p + "   Absent: " + a + "   Attendance: " + pct + "%";
}

async function downloadPdf() {
    if (!window.jspdf) { SJS.toast("PDF library could not be loaded. Check your internet connection.", "error"); return; }
    if (!reportTable) { SJS.toast("Generate a report first.", "warning"); return; }
    const btn = document.getElementById("btnPdf"); btn.disabled = true;
    try {
        const list = shown(), f = filterParts(), logo = await loadLogo(SCHOOL_LOGO);
        const doc = new window.jspdf.jsPDF({ orientation: "landscape", unit: "mm", format: "a4" });
        const W = doc.internal.pageSize.getWidth(), H = doc.internal.pageSize.getHeight();
        const header = () => {
            let x = 14;
            if (logo) { doc.addImage(logo.data, "JPEG", 14, 8, 17, 17 * logo.ratio); x = 35; }
            doc.setTextColor(20, 83, 45); doc.setFont("helvetica", "bold"); doc.setFontSize(15); doc.text(SCHOOL_NAME, x, 15);
            doc.setTextColor(60); doc.setFont("helvetica", "normal"); doc.setFontSize(11); doc.text("School Attendance Report", x, 21.5);
            doc.setFontSize(10); doc.setFont("helvetica", "bold");
            doc.text("Faculty: " + f.cls + "   |   Department: " + f.stream, 14, 33); doc.text("Batch: " + f.batch + "   |   Semester: " + f.semester, 14, 39); doc.text("Date: " + f.range, 14, 45);
            doc.setFont("helvetica", "normal"); doc.setFontSize(9);
            doc.text("Status filter: " + f.status, W - 14, 33, { align: "right" });
            doc.text("Students: " + new Set(list.map(r => r.student_id)).size + "   Records: " + list.length, W - 14, 39, { align: "right" });
            doc.text(summaryLine(list), W - 14, 45, { align: "right" });
            doc.setDrawColor(30, 126, 52); doc.setLineWidth(0.6); doc.line(14, 28, W - 14, 28);
        };
        doc.autoTable({
            head: [["No", "Student Name", "Student ID", "Faculty", "Department", "Batch", "Semester", "Date", "Status"]],
            body: list.map((r, i) => [i + 1, r.student_name, r.student_id, r.class_name, r.section_name, r.batch_label, r.semester, fmtShort(r.attendance_date), r.status]),
            startY: 49, margin: { top: 49, left: 14, right: 14, bottom: 16 },
            styles: { fontSize: 9, cellPadding: 2, overflow: "ellipsize", valign: "middle", lineColor: [200, 205, 202], lineWidth: 0.1, textColor: 30 },
            headStyles: { fillColor: [30, 126, 52], textColor: 255, fontStyle: "bold" },
            alternateRowStyles: { fillColor: [246, 250, 247] },
            columnStyles: { 0: { cellWidth: 11 }, 1: { cellWidth: 46 }, 8: { cellWidth: 22, fontStyle: "bold" } },
            didParseCell: d => { if (d.section === "body" && d.column.index === 8) { d.cell.styles.textColor = d.cell.raw === "Present" ? [22, 128, 60] : d.cell.raw === "Absent" ? [200, 40, 50] : [110, 110, 110]; } },
            didDrawPage: header,
        });
        const pages = doc.internal.getNumberOfPages();
        for (let i = 1; i <= pages; i++) {
            doc.setPage(i); doc.setFontSize(8); doc.setTextColor(110);
            doc.text(SCHOOL_NAME + " — Attendance Report", 14, H - 8);
            doc.text("Page " + i + " of " + pages, W - 14, H - 8, { align: "right" });
            SJS.pdfCredit(doc, W, H);
        }
        doc.save(fileTag() + ".pdf");
    } catch (e) { console.error(e); SJS.toast("Could not create the PDF.", "error"); }
    finally { btn.disabled = false; }
}

async function exportExcel() {
    if (!window.ExcelJS) { SJS.toast("Excel library could not be loaded. Check your internet connection.", "error"); return; }
    if (!reportTable) { SJS.toast("Generate a report first.", "warning"); return; }
    const btn = document.getElementById("btnExcel"); btn.disabled = true;
    try {
        const list = shown(), f = filterParts();
        const head = ["Student ID", "Name", "Faculty", "Department", "Batch", "Semester", "Date", "Status"], n = head.length, HEAD_ROW = 5;
        const data = list.map(r => [r.student_id, r.student_name, r.class_name, r.section_name, r.batch_label, r.semester, fmtShort(r.attendance_date), r.status]);
        const wb = new ExcelJS.Workbook(); wb.creator = SCHOOL_NAME;
        const ws = wb.addWorksheet("Attendance Report", { views: [{ state: "frozen", ySplit: HEAD_ROW }], pageSetup: { orientation: "landscape", paperSize: 9, fitToPage: true, fitToWidth: 1, fitToHeight: 0 } });
        [1, 2, 3, 4].forEach(i => ws.mergeCells(i, 1, i, n));
        ws.getCell(1, 1).value = SCHOOL_NAME; ws.getCell(1, 1).font = { bold: true, size: 16, color: { argb: "FF14532D" } };
        ws.getCell(2, 1).value = "Attendance Report"; ws.getCell(2, 1).font = { bold: true, size: 12 };
        ws.getCell(3, 1).value = "Date: " + f.range + "    |    Faculty: " + f.cls + "    |    Department: " + f.stream + "    |    Batch: " + f.batch + "    |    Semester: " + f.semester + "    |    Status: " + f.status; ws.getCell(3, 1).font = { bold: true, size: 11, color: { argb: "FF1E7E34" } };
        ws.getCell(4, 1).value = summaryLine(list); ws.getCell(4, 1).font = { size: 10, color: { argb: "FF555555" } };
        const hr = ws.getRow(HEAD_ROW); hr.values = head; hr.height = 22;
        const thin = c => ({ style: "thin", color: { argb: c } });
        hr.eachCell(c => { c.font = { bold: true, color: { argb: "FFFFFFFF" } }; c.fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF1E7E34" } }; c.alignment = { vertical: "middle", horizontal: "left" }; c.border = { top: thin("FF000000"), left: thin("FF000000"), bottom: thin("FF000000"), right: thin("FF000000") }; });
        data.forEach(r => {
            const row = ws.addRow(r);
            row.eachCell(c => { c.alignment = { vertical: "middle", horizontal: "left", wrapText: false }; c.border = { top: thin("FFBBBBBB"), left: thin("FFBBBBBB"), bottom: thin("FFBBBBBB"), right: thin("FFBBBBBB") }; });
            row.getCell(8).font = { bold: true, color: { argb: r[7] === "Present" ? "FF16803C" : r[7] === "Absent" ? "FFC82832" : "FF6E6E6E" } };
        });
        head.forEach((h, i) => { ws.getColumn(i + 1).width = Math.min(60, Math.max(10, Math.max(h.length, ...data.map(r => String(r[i]).length)) + 4)); });
        ws.autoFilter = { from: { row: HEAD_ROW, column: 1 }, to: { row: HEAD_ROW, column: n } };
        SJS.excelCredit(ws, n);
        const buf = await wb.xlsx.writeBuffer();
        const a = document.createElement("a");
        a.href = URL.createObjectURL(new Blob([buf], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" }));
        a.download = fileTag() + ".xlsx"; document.body.appendChild(a); a.click(); a.remove();
    } catch (e) { console.error(e); SJS.toast("Could not create the Excel file.", "error"); }
    finally { btn.disabled = false; }
}

document.getElementById("btnGenerate").addEventListener("click", generate);
[fromEl, toEl, batchSel, semSel, statusSel].forEach(el => el.addEventListener("change", generate));
[classSel, streamSel].forEach(el => el.addEventListener("change", () => { refreshBatches(); generate(); }));
window.addEventListener("beforeprint", () => { const f = filterParts(); document.getElementById("pmInfo").textContent = "Date: " + f.range + " | Faculty: " + f.cls + " | Department: " + f.stream + " | Batch: " + f.batch + " | Semester: " + f.semester + " | Status: " + f.status; });
generate();
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
