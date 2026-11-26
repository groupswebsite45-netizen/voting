<?php
require_once __DIR__ . '/../config/config.php';
requireStaff(); // Social Affairs Officer + Chairperson share this dashboard

$totalStudents   = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$totalVoters     = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE status='Active'")->fetchColumn();
$totalClasses    = (int) $pdo->query("SELECT COUNT(*) FROM classes WHERE status='Active'")->fetchColumn();
$totalStreams    = (int) $pdo->query('SELECT COUNT(*) FROM class_sections cs JOIN classes c ON c.id = cs.class_id JOIN sections s ON s.id = cs.section_id WHERE c.status = "Active" AND s.status = "Active"')->fetchColumn();
$presentToday    = (int) $pdo->query("SELECT COUNT(*) FROM attendance WHERE attendance_date=CURDATE() AND status='Present'")->fetchColumn();
$absentToday     = (int) $pdo->query("SELECT COUNT(*) FROM attendance WHERE attendance_date=CURDATE() AND status='Absent'")->fetchColumn();
$totalMarkedToday = (int) $pdo->query("SELECT COUNT(*) FROM attendance WHERE attendance_date=CURDATE()")->fetchColumn();
$attendanceRate  = $totalVoters > 0 ? round($presentToday / $totalVoters * 100, 1) : 0;

$election = getCurrentElection($pdo);
$totalVotes = 0; $votedStudents = 0; $notVotedStudents = 0; $votingPercentage = 0;
if ($election) {
    $voteStmt = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE election_id = ?');
    $voteStmt->execute([$election['id']]);
    $totalVotes = (int) $voteStmt->fetchColumn();

    $votedStuStmt = $pdo->prepare('SELECT COUNT(DISTINCT student_id) FROM votes WHERE election_id = ?');
    $votedStuStmt->execute([$election['id']]);
    $votedStudents = (int) $votedStuStmt->fetchColumn();
    $notVotedStudents = max(0, $totalVoters - $votedStudents);
    $votingPercentage = $totalVoters > 0 ? round($votedStudents / $totalVoters * 100, 1) : 0;
}

// Voters by Faculty — one bar per Faculty, never split by Department.
// Bars are labelled with the short faculty code (e.g. FCIT); the full name shows in the tooltip.
$byForm = $pdo->query("SELECT c.code, c.name, COUNT(*) c_count FROM students s JOIN classes c ON c.id=s.class_id WHERE s.status='Active' GROUP BY c.id, c.code, c.name ORDER BY c.code")->fetchAll();

$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-people"></i></div><div><div class="stat-label">Total Students</div><div class="stat-value"><?= $totalStudents ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-person-check"></i></div><div><div class="stat-label">Total Voters</div><div class="stat-value"><?= $totalVoters ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-building"></i></div><div><div class="stat-label">Total Faculties</div><div class="stat-value"><?= $totalClasses ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-diagram-3"></i></div><div><div class="stat-label">Total Departments</div><div class="stat-value"><?= $totalStreams ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-check-circle"></i></div><div><div class="stat-label">Present Students</div><div class="stat-value"><?= $presentToday ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-x-circle"></i></div><div><div class="stat-label">Absent Students</div><div class="stat-value"><?= $absentToday ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-percent"></i></div><div><div class="stat-label">Voting Percentage</div><div class="stat-value"><?= $votingPercentage ?>%</div></div></div></div>
    <div class="col-6 col-md-3"><div class="stat-card"><div class="stat-icon"><i class="bi bi-graph-up"></i></div><div><div class="stat-label">Attendance Rate</div><div class="stat-value"><?= $attendanceRate ?>%</div></div></div></div>
</div>

<?php if ($election): ?>
<div class="card rounded-4 mb-3">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
        <div>
            <span class="fw-semibold"><?= e($election['election_name']) ?></span>
            <?= statusBadge($election['status']) ?>
            <span class="text-muted small ms-2"><?= e(formatDate($election['start_date'])) ?> &rarr; <?= e(formatDate($election['end_date'])) ?></span>
        </div>
        <?php if (canManage()): ?><a href="<?= e(BASE_URL) ?>/admin/results.php" class="btn btn-sm btn-outline-primary no-print">View Vote Stats</a><?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-12 col-lg-4">
        <div class="card rounded-4"><div class="card-body"><h6 class="fw-bold small">Voters by Faculty</h6><div style="height:140px;"><canvas id="chartForm"></canvas></div></div></div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="card rounded-4"><div class="card-body"><h6 class="fw-bold small">Present vs Absent</h6><div style="height:140px;"><canvas id="chartAttendance"></canvas></div></div></div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="card rounded-4"><div class="card-body"><h6 class="fw-bold small">Voted vs Not Voted</h6><div style="height:140px;"><canvas id="chartVoted"></canvas></div></div></div>
    </div>
</div>

<?php
$extraScripts = '<script>
const formLabels = ' . json_encode(array_map(fn($r) => $r['code'] ?: $r['name'], $byForm)) . ';
const formNames = ' . json_encode(array_column($byForm, 'name')) . ';
const formData = ' . json_encode(array_map('intval', array_column($byForm, 'c_count'))) . ';
const palette = ["#1e7e34","#4caf50","#81c784","#a5d6a7","#c8e6c9","#66bb6a","#388e3c","#2e7d32"];

new Chart(document.getElementById("chartForm"), { type: "bar", data: { labels: formLabels, datasets: [{ label: "Voters", data: formData, backgroundColor: "#1e7e34", borderRadius: 6 }] }, options: { plugins: { legend: { display: false }, tooltip: { callbacks: { title: items => formLabels[items[0].dataIndex] + " - " + formNames[items[0].dataIndex] } } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }, responsive: true, maintainAspectRatio: false } });
new Chart(document.getElementById("chartAttendance"), { type: "doughnut", data: { labels: ["Present", "Absent"], datasets: [{ data: [' . (int) $presentToday . ', ' . (int) $absentToday . '], backgroundColor: ["#1e7e34", "#dc3545"] }] }, options: { responsive: true, maintainAspectRatio: false } });
new Chart(document.getElementById("chartVoted"), { type: "doughnut", data: { labels: ["Voted", "Not Voted"], datasets: [{ data: [' . (int) $votedStudents . ', ' . (int) $notVotedStudents . '], backgroundColor: ["#14B86A", "#adb5bd"] }] }, options: { responsive: true, maintainAspectRatio: false } });
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
