<?php
require_once __DIR__ . '/../config/config.php';
requireRole('admin'); // voting results: Social Affairs Officer only

$elections = $pdo->query('SELECT id, election_id, election_name, status FROM elections ORDER BY created_at DESC, id DESC')->fetchAll();
$electionPk = (int) ($_GET['election_id'] ?? 0);
if (!$electionPk) {
    $current = getCurrentElection($pdo);
    $electionPk = (int) ($current['id'] ?? ($elections[0]['id'] ?? 0));
}

$election = null;
if ($electionPk) {
    $stmt = $pdo->prepare('SELECT * FROM elections WHERE id = ?');
    $stmt->execute([$electionPk]);
    $election = $stmt->fetch() ?: null;
}

$report = null;
if ($election) {
    // Attendance is measured over the election window (start date up to today, capped at the end date).
    $winFrom = $election['start_date'];
    $winTo = min($election['end_date'], date('Y-m-d'));

    $stmt = $pdo->prepare(
        "SELECT c.id, c.code AS code, c.name,
                (SELECT COUNT(*) FROM class_sections cs WHERE cs.class_id = c.id) AS streams,
                (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id AND s.status = 'Active') AS students,
                (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id AND s.status = 'Active'
                    AND EXISTS (SELECT 1 FROM attendance a WHERE a.student_id = s.id AND a.status = 'Present' AND a.attendance_date BETWEEN ? AND ?)) AS present,
                (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id AND s.status = 'Active'
                    AND EXISTS (SELECT 1 FROM votes v WHERE v.student_id = s.id AND v.election_id = ?)) AS voted,
                (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id AND s.status = 'Active'
                    AND EXISTS (SELECT 1 FROM attendance a WHERE a.student_id = s.id AND a.status = 'Present' AND a.attendance_date BETWEEN ? AND ?)
                    AND NOT EXISTS (SELECT 1 FROM votes v WHERE v.student_id = s.id AND v.election_id = ?)) AS present_not_voted
         FROM classes c ORDER BY c.id, c.name"
    );
    $stmt->execute([$winFrom, $winTo, $election['id'], $winFrom, $winTo, $election['id']]);
    $classes = $stmt->fetchAll();
    foreach ($classes as &$c) {
        foreach (['streams', 'students', 'present', 'voted', 'present_not_voted'] as $k) $c[$k] = (int) $c[$k];
        $c['absent'] = $c['students'] - $c['present'];
        $c['not_voted'] = $c['students'] - $c['voted'];
        $c['att_rate'] = $c['students'] ? round($c['present'] / $c['students'] * 100, 2) : 0;
        $c['vote_rate'] = $c['students'] ? round($c['voted'] / $c['students'] * 100, 2) : 0;
    }
    unset($c);

    $sum = fn($k) => array_sum(array_column($classes, $k));
    $totals = [
        'streams' => $sum('streams'), 'students' => $sum('students'), 'present' => $sum('present'), 'absent' => $sum('absent'),
        'voted' => $sum('voted'), 'not_voted' => $sum('not_voted'), 'present_not_voted' => $sum('present_not_voted'),
    ];
    $totals['att_rate'] = $totals['students'] ? round($totals['present'] / $totals['students'] * 100, 2) : 0;
    $totals['vote_rate'] = $totals['students'] ? round($totals['voted'] / $totals['students'] * 100, 2) : 0;
    $totals['present_not_voted_pct'] = $totals['present'] ? round($totals['present_not_voted'] / $totals['present'] * 100, 2) : 0;

    // Department level: every class + stream that exists in class_sections.
    $stmt = $pdo->prepare(
        "SELECT c.name AS class_name, c.code AS class_code, sec.name AS stream,
                COUNT(s.id) AS students,
                COALESCE(SUM(EXISTS (SELECT 1 FROM attendance a WHERE a.student_id = s.id AND a.status = 'Present' AND a.attendance_date BETWEEN ? AND ?)), 0) AS present,
                COALESCE(SUM(EXISTS (SELECT 1 FROM votes v WHERE v.student_id = s.id AND v.election_id = ?)), 0) AS voted
         FROM class_sections cs
         JOIN classes c ON c.id = cs.class_id
         JOIN sections sec ON sec.id = cs.section_id
         LEFT JOIN students s ON s.class_id = cs.class_id AND s.section_id = cs.section_id AND s.status = 'Active'
         GROUP BY cs.class_id, cs.section_id, c.name, sec.name
         ORDER BY c.id, sec.name"
    );
    $stmt->execute([$winFrom, $winTo, $election['id']]);
    $streams = $stmt->fetchAll();
    foreach ($streams as &$st) {
        foreach (['students', 'present', 'voted'] as $k) $st[$k] = (int) $st[$k];
        $st['absent'] = $st['students'] - $st['present'];
        $st['not_voted'] = $st['students'] - $st['voted'];
        $st['att_rate'] = $st['students'] ? round($st['present'] / $st['students'] * 100, 2) : 0;
        $st['vote_rate'] = $st['students'] ? round($st['voted'] / $st['students'] * 100, 2) : 0;
    }
    unset($st);

    // Gender level: the real students.gender value (Male / Female).
    $stmt = $pdo->prepare(
        "SELECT s.gender,
                COUNT(*) AS students,
                SUM(EXISTS (SELECT 1 FROM attendance a WHERE a.student_id = s.id AND a.status = 'Present' AND a.attendance_date BETWEEN ? AND ?)) AS present,
                SUM(EXISTS (SELECT 1 FROM votes v WHERE v.student_id = s.id AND v.election_id = ?)) AS voted
         FROM students s WHERE s.status = 'Active'
         GROUP BY s.gender ORDER BY FIELD(s.gender, 'Male', 'Female'), s.gender"
    );
    $stmt->execute([$winFrom, $winTo, $election['id']]);
    $genders = $stmt->fetchAll();
    foreach ($genders as &$g) {
        foreach (['students', 'present', 'voted'] as $k) $g[$k] = (int) $g[$k];
        $g['gender'] = $g['gender'] ?: 'Not Specified';
        $g['absent'] = $g['students'] - $g['present'];
        $g['not_voted'] = $g['students'] - $g['voted'];
        $g['att_rate'] = $g['students'] ? round($g['present'] / $g['students'] * 100, 2) : 0;
        $g['vote_rate'] = $g['students'] ? round($g['voted'] / $g['students'] * 100, 2) : 0;
    }
    unset($g);

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM election_positions WHERE election_id = ?');
    $stmt->execute([$election['id']]);
    $positionCount = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM candidates WHERE election_id = ?');
    $stmt->execute([$election['id']]);
    $candidateCount = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM votes WHERE election_id = ?');
    $stmt->execute([$election['id']]);
    $ballotCount = (int) $stmt->fetchColumn();

    // Candidate results per position. "Total voters" = students who voted for that position.
    $stmt = $pdo->prepare(
        "SELECT p.id AS pid, p.position_id AS position_code, p.name AS position_name,
                cd.id, cd.candidate_id, cd.candidate_name, cl.name AS class_name,
                (SELECT COUNT(*) FROM votes v WHERE v.candidate_id = cd.id) AS votes,
                (SELECT COUNT(*) FROM votes v WHERE v.election_id = cd.election_id AND v.position_id = cd.position_id) AS total_voters
         FROM candidates cd
         JOIN positions p ON p.id = cd.position_id
         JOIN classes cl ON cl.id = cd.class_id
         WHERE cd.election_id = ? AND cd.status = 'Active'
         ORDER BY p.priority, p.name, votes DESC, cd.candidate_name"
    );
    $stmt->execute([$election['id']]);
    $positions = [];
    foreach ($stmt->fetchAll() as $r) {
        $r['votes'] = (int) $r['votes'];
        $r['total_voters'] = (int) $r['total_voters'];
        $r['not_for'] = $r['total_voters'] - $r['votes'];
        $r['pct'] = $r['total_voters'] ? round($r['votes'] / $r['total_voters'] * 100, 2) : 0;
        $positions[$r['pid']]['name'] = $r['position_name'];
        $positions[$r['pid']]['code'] = $r['position_code'];
        $positions[$r['pid']]['total_voters'] = $r['total_voters'];
        $positions[$r['pid']]['candidates'][] = $r;
    }
    foreach ($positions as &$pos) {
        $top = max(array_column($pos['candidates'], 'votes'));
        foreach ($pos['candidates'] as &$cand) {
            $cand['result'] = ($top > 0 && $cand['votes'] === $top) ? 'Highest Vote Count' : 'Recorded Result';
        }
        unset($cand);
    }
    unset($pos);
    $positions = array_values($positions);

    // People who sign the certification: the University Elections Commission (from Users) and the Branch Director.
    $signers = [];
    $posOrder = array_flip(adminPositions());
    foreach ($pdo->query("SELECT full_name, position_title FROM users WHERE role = 'admin' AND status = 'Active' AND position_title IS NOT NULL AND position_title <> ''")->fetchAll() as $u) {
        if (isset($posOrder[$u['position_title']])) $signers[$posOrder[$u['position_title']]] = ['name' => $u['full_name'], 'position' => $u['position_title']];
    }
    ksort($signers);
    $principal = getSetting($pdo, 'school_principal', '');

    $report = [
        'signers' => array_values($signers),
        'principal' => $principal,
        'election' => $election,
        'classes' => $classes,
        'streams' => $streams,
        'genders' => $genders,
        'totals' => $totals,
        'positionCount' => $positionCount,
        'candidateCount' => $candidateCount,
        'ballots' => $ballotCount,
        'positions' => $positions,
        'window' => [$winFrom, $winTo],
    ];
}

$pageTitle = 'Result Paper';
$activeMenu = 'result_paper';
require_once __DIR__ . '/../includes/layout_start.php';

$fmt = fn($d) => date('d F Y', strtotime($d));
$pct = fn($n) => number_format((float) $n, 2) . '%';
?>

<?php
$navElectionId = $electionPk;
$navActive = 'paper';
$navActions = '<button class="btn btn-outline-secondary btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>'
    . '<button class="btn btn-danger btn-sm" id="btnPdf" onclick="downloadPdf()" ' . ($report ? '' : 'disabled') . '><i class="bi bi-file-earmark-pdf"></i> Download PDF</button>';
require __DIR__ . '/../includes/results_nav.php';
?>

<?php if (!$report): ?>
    <div class="empty-state card rounded-4"><i class="bi bi-file-earmark-text"></i>No elections have been created yet.</div>
<?php else:
    $e = $election; $t = $report['totals']; ?>

<div class="result-paper">

    <!-- Cover / election information -->
    <section class="rp-section">
        <div class="rp-head">
            <?php if ($schoolLogoUrl): ?><img src="<?= e($schoolLogoUrl) ?>" alt="" class="rp-logo"><?php endif; ?>
            <div>
                <div class="rp-school"><?= e($schoolName) ?></div>
                <div class="rp-sub">Students Voting Management System</div>
            </div>
        </div>
        <h2 class="rp-title">Official Election Result</h2>
        <div class="rp-election-name"><?= e($e['election_name']) ?></div>

        <div class="rp-info">
            <div><span>Election ID</span><strong><?= e($e['election_id']) ?></strong></div>
            <div><span>Election Name</span><strong><?= e($e['election_name']) ?></strong></div>
            <div><span>Status</span><strong><?= e(strtoupper($e['status'])) ?></strong></div>
            <div><span>Academic Year</span><strong><?= e($e['academic_year']) ?></strong></div>
            <div><span>Start Date</span><strong><?= e($fmt($e['start_date'])) ?></strong></div>
            <div><span>End Date</span><strong><?= e($fmt($e['end_date'])) ?></strong></div>
        </div>

        <div class="rp-stats">
            <?php foreach ([
                ['Students', $t['students']], ['Faculties', count($report['classes'])], ['Departments', $t['streams']],
                ['Positions', $report['positionCount']], ['Candidates', $report['candidateCount']], ['Registered Voters', $t['students']],
                ['Present', $t['present']], ['Absent', $t['absent']], ['Voted', $t['voted']], ['Did Not Vote', $t['not_voted']],
            ] as [$label, $value]): ?>
                <div class="rp-stat"><strong><?= (int) $value ?></strong><span><?= e($label) ?></span></div>
            <?php endforeach; ?>
        </div>
        <p class="rp-note">All figures on this paper are generated directly from the voting database. Individual ballot choices are never shown.</p>
    </section>

    <!-- 1. School, class & stream statistics -->
    <section class="rp-section">
        <h3>1. School, Faculty &amp; Department Statistics</h3>
        <div class="table-responsive"><table class="table table-bordered rp-table" id="tblClasses">
            <thead><tr><th>Faculty Code</th><th>Faculty Name</th><th>Departments</th><th>Students</th><th>Present</th><th>Absent</th><th>Voted</th><th>Did Not Vote</th></tr></thead>
            <tbody>
            <?php foreach ($report['classes'] as $c): ?>
                <tr><td><?= e($c['code']) ?></td><td><?= e($c['name']) ?></td><td><?= $c['streams'] ?></td><td><?= $c['students'] ?></td><td><?= $c['present'] ?></td><td><?= $c['absent'] ?></td><td><?= $c['voted'] ?></td><td><?= $c['not_voted'] ?></td></tr>
            <?php endforeach; ?>
            <tr class="rp-total"><td>TOTAL</td><td>All Faculties</td><td><?= $t['streams'] ?></td><td><?= $t['students'] ?></td><td><?= $t['present'] ?></td><td><?= $t['absent'] ?></td><td><?= $t['voted'] ?></td><td><?= $t['not_voted'] ?></td></tr>
            </tbody>
        </table></div>
        <div class="rp-chart"><canvas id="chClass"></canvas></div>
    </section>

    <!-- 2. Attendance -->
    <section class="rp-section">
        <h3>2. Election-Period Attendance</h3>
        <p class="rp-note">A student counts as present when marked Present on at least one day of the election period (<?= e($fmt($report['window'][0])) ?> to <?= e($fmt($report['window'][1])) ?>). Overall attendance rate: <strong><?= $pct($t['att_rate']) ?></strong>.</p>
        <div class="table-responsive"><table class="table table-bordered rp-table" id="tblAttendance">
            <thead><tr><th>Faculty</th><th>Students</th><th>Present</th><th>Absent</th><th>Attendance Rate</th></tr></thead>
            <tbody>
            <?php foreach ($report['classes'] as $c): ?>
                <tr><td><?= e($c['name']) ?></td><td><?= $c['students'] ?></td><td><?= $c['present'] ?></td><td><?= $c['absent'] ?></td><td><?= $pct($c['att_rate']) ?></td></tr>
            <?php endforeach; ?>
            <tr class="rp-total"><td>TOTAL</td><td><?= $t['students'] ?></td><td><?= $t['present'] ?></td><td><?= $t['absent'] ?></td><td><?= $pct($t['att_rate']) ?></td></tr>
            </tbody>
        </table></div>
        <div class="rp-chart"><canvas id="chAttendance"></canvas></div>
    </section>

    <!-- 3. Participation -->
    <section class="rp-section">
        <h3>3. Voter Participation</h3>
        <p class="rp-note"><?= $t['voted'] ?> of <?= $t['students'] ?> registered voters voted (<?= $pct($t['vote_rate']) ?>). <?= $t['present_not_voted'] ?> present students did not vote (<?= $pct($t['present_not_voted_pct']) ?> of present students).</p>
        <div class="table-responsive"><table class="table table-bordered rp-table" id="tblParticipation">
            <thead><tr><th>Faculty</th><th>Registered</th><th>Present</th><th>Voted</th><th>Did Not Vote</th><th>Voting Rate</th></tr></thead>
            <tbody>
            <?php foreach ($report['classes'] as $c): ?>
                <tr><td><?= e($c['name']) ?></td><td><?= $c['students'] ?></td><td><?= $c['present'] ?></td><td><?= $c['voted'] ?></td><td><?= $c['not_voted'] ?></td><td><?= $pct($c['vote_rate']) ?></td></tr>
            <?php endforeach; ?>
            <tr class="rp-total"><td>TOTAL</td><td><?= $t['students'] ?></td><td><?= $t['present'] ?></td><td><?= $t['voted'] ?></td><td><?= $t['not_voted'] ?></td><td><?= $pct($t['vote_rate']) ?></td></tr>
            </tbody>
        </table></div>
        <div class="rp-chart"><canvas id="chVoted"></canvas></div>
    </section>

    <!-- 4. Candidate results -->
    <section class="rp-section">
        <h3>4. Candidate Information &amp; Results</h3>
        <p class="rp-note">Percentage = votes received &divide; voters who voted for that position &times; 100. "Did Not Vote For Candidate" is a statistical figure only and never identifies a student.</p>
        <?php if (empty($report['positions'])): ?>
            <div class="text-muted">No candidates are registered for this election.</div>
        <?php endif; ?>
        <?php foreach ($report['positions'] as $i => $pos): ?>
            <h4 class="rp-pos"><?= e(strtoupper($pos['name'])) ?> <small><?= e($pos['code']) ?> &middot; <?= $pos['total_voters'] ?> voters</small></h4>
            <div class="table-responsive"><table class="table table-bordered rp-table" data-position="<?= e($pos['name']) ?>">
                <thead><tr><th>Candidate ID</th><th>Candidate Name</th><th>Faculty</th><th>Position ID</th><th>Position</th><th>Votes</th><th>Did Not Vote For</th><th>Total Voters</th><th>Percentage</th><th>Result</th></tr></thead>
                <tbody>
                <?php foreach ($pos['candidates'] as $c): ?>
                    <tr class="<?= $c['result'] === 'Highest Vote Count' ? 'rp-winner' : '' ?>">
                        <td><?= e($c['candidate_id']) ?></td><td><?= e($c['candidate_name']) ?></td><td><?= e($c['class_name']) ?></td><td><?= e($pos['code']) ?></td><td><?= e($pos['name']) ?></td>
                        <td><strong><?= $c['votes'] ?></strong></td><td><?= $c['not_for'] ?></td><td><?= $c['total_voters'] ?></td><td><?= $pct($c['pct']) ?></td><td><?= e($c['result']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <div class="rp-chart rp-chart-sm"><canvas id="chPos<?= $i ?>"></canvas></div>
        <?php endforeach; ?>
    </section>

    <!-- 5. Statistics + certification -->
    <section class="rp-section">
        <h3>5. Election Statistics &amp; Certification</h3>
        <div class="table-responsive"><table class="table table-bordered rp-table">
            <thead><tr><th>Statistic</th><th>Value</th></tr></thead>
            <tbody>
            <?php foreach ([
                ['Total Students', $t['students']], ['Total Faculties', count($report['classes'])], ['Total Departments', $t['streams']],
                ['Total Registered Voters', $t['students']], ['Total Present (election period)', $t['present']], ['Total Absent (election period)', $t['absent']],
                ['Total Students Who Voted', $t['voted']], ['Total Students Who Did Not Vote', $t['not_voted']],
                ['Overall Attendance Rate', $pct($t['att_rate'])], ['Overall Voting Participation Rate', $pct($t['vote_rate'])],
                ['Positions Contested', $report['positionCount']], ['Candidates', $report['candidateCount']], ['Ballots Recorded (all positions)', $report['ballots']],
            ] as [$k, $v]): ?>
                <tr><td><?= e($k) ?></td><td><strong><?= e((string) $v) ?></strong></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>

        <p class="rp-note mt-3">The undersigned confirm that the results shown have been reviewed against the authorized election records before this document is signed, stamped, archived, or displayed.</p>
        <div class="table-responsive"><table class="table table-bordered rp-table rp-sign">
            <thead><tr><th style="width:44px">#</th><th>Full Name</th><th>Position</th><th>Signature</th><th>Date</th></tr></thead>
            <tbody>
                <?php foreach ($report['signers'] as $i => $sg): ?>
                <tr style="height:46px"><td><?= $i + 1 ?></td><td><?= e($sg['name']) ?></td><td><?= e($sg['position']) ?></td><td></td><td class="rp-date"></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
        <div class="text-end my-3"><?php if (is_file(BASE_PATH . '/img/stamp.jpeg')): ?><img src="<?= e(BASE_URL) ?>/img/stamp.jpeg" alt="Official stamp" style="width:340px;max-width:100%;mix-blend-mode:multiply;"><?php else: ?><div style="display:inline-block;width:340px;max-width:100%;height:110px;border:2px dashed #9aa5b1;border-radius:10px;color:#9aa5b1;line-height:106px;text-align:center;">Official stamp</div><?php endif; ?></div>
        <p class="rp-note mb-0">Document: Official Election Result Paper &middot; Election ID: <?= e($e['election_id']) ?> &middot; Generated: <span id="rpGenerated"></span></p>
    </section>
</div>

<?php
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.2/dist/jspdf.plugin.autotable.min.js"></script>
<script>
const REPORT = ' . json_encode($report) . ';
const SCHOOL_NAME = ' . json_encode($schoolName) . ';
const SCHOOL_LOGO = ' . json_encode($schoolLogoUrl) . ';
const STAMP_URL = ' . json_encode(BASE_URL . '/img/stamp.jpeg') . ';
document.getElementById("rpGenerated").textContent = new Date().toLocaleString();
// The certification Date column is filled automatically with the day the paper is printed or downloaded.
const todayLong = () => new Date().toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric" });
const fillSignDates = () => { document.querySelectorAll(".rp-date").forEach(el => { el.textContent = todayLong(); }); document.getElementById("rpGenerated").textContent = new Date().toLocaleString(); };
fillSignDates();
window.addEventListener("beforeprint", fillSignDates);

const GREEN = "#1e7e34", MINT = "#14B86A", RED = "#dc3545", GRAY = "#adb5bd";
const charts = {};
const common = { animation: false, responsive: true, maintainAspectRatio: false, plugins: { legend: { position: "bottom" } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } };
const names = REPORT.classes.map(c => c.name);

charts.class = new Chart(document.getElementById("chClass"), { type: "bar", data: { labels: names, datasets: [{ label: "Students", data: REPORT.classes.map(c => c.students), backgroundColor: GREEN, borderRadius: 4 }] }, options: common });
charts.attendance = new Chart(document.getElementById("chAttendance"), { type: "bar", data: { labels: names, datasets: [
    { label: "Present", data: REPORT.classes.map(c => c.present), backgroundColor: GREEN, borderRadius: 4 },
    { label: "Absent", data: REPORT.classes.map(c => c.absent), backgroundColor: RED, borderRadius: 4 }] }, options: common });
charts.voted = new Chart(document.getElementById("chVoted"), { type: "bar", data: { labels: names, datasets: [
    { label: "Voted", data: REPORT.classes.map(c => c.voted), backgroundColor: MINT, borderRadius: 4 },
    { label: "Did Not Vote", data: REPORT.classes.map(c => c.not_voted), backgroundColor: GRAY, borderRadius: 4 }] }, options: common });
REPORT.positions.forEach((p, i) => {
    charts["pos" + i] = new Chart(document.getElementById("chPos" + i), { type: "bar", data: { labels: p.candidates.map(c => c.candidate_name), datasets: [{ label: p.name + " — Votes Received", data: p.candidates.map(c => c.votes), backgroundColor: p.candidates.map(c => c.result === "Highest Vote Count" ? GREEN : "#8fc4a0"), borderRadius: 4 }] }, options: { ...common, indexAxis: "y", scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }, plugins: { legend: { display: true, position: "bottom" } } } });
});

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
function chartImage(key) {
    const src = charts[key].canvas, c = document.createElement("canvas");
    c.width = src.width; c.height = src.height;
    const ctx = c.getContext("2d"); ctx.fillStyle = "#fff"; ctx.fillRect(0, 0, c.width, c.height); ctx.drawImage(src, 0, 0);
    return c.toDataURL("image/jpeg", 0.88);
}
const fmtLong = iso => new Date(iso + "T00:00:00").toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric" });
const pct = n => Number(n).toFixed(2) + "%";

async function downloadPdf() {
    if (!window.jspdf) { SJS.toast("PDF library could not be loaded. Check your internet connection.", "error"); return; }
    const btn = document.getElementById("btnPdf"); btn.disabled = true;
    try {
        const E = REPORT.election, T = REPORT.totals, logo = await loadLogo(SCHOOL_LOGO);
        const doc = new window.jspdf.jsPDF({ orientation: "portrait", unit: "mm", format: "a4" });
        const W = doc.internal.pageSize.getWidth(), H = doc.internal.pageSize.getHeight(), M = 14;
        let y = 0;
        const head = () => {
            let x = M;
            if (logo) { doc.addImage(logo.data, "JPEG", M, 8, 14, 14 * logo.ratio); x = M + 18; }
            doc.setTextColor(20, 83, 45); doc.setFont("helvetica", "bold"); doc.setFontSize(12); doc.text(SCHOOL_NAME, x, 14);
            doc.setTextColor(90); doc.setFont("helvetica", "normal"); doc.setFontSize(8.5); doc.text("Official Election Result — " + E.election_name, x, 19);
            doc.setDrawColor(30, 126, 52); doc.setLineWidth(0.5); doc.line(M, 25, W - M, 25);
        };
        const newPage = () => { doc.addPage(); head(); y = 32; };
        const ensure = h => { if (y + h > H - 18) newPage(); };
        const heading = (t, size = 12) => { ensure(14); doc.setTextColor(20, 83, 45); doc.setFont("helvetica", "bold"); doc.setFontSize(size); doc.text(t, M, y); y += 6; };
        const para = t => { doc.setTextColor(70); doc.setFont("helvetica", "normal"); doc.setFontSize(8.5); const lines = doc.splitTextToSize(t, W - 2 * M); ensure(lines.length * 4 + 2); doc.text(lines, M, y); y += lines.length * 4 + 2; };
        const table = (headRow, body, opts = {}) => {
            doc.autoTable({ head: [headRow], body, startY: y, margin: { left: M, right: M, top: 32, bottom: 18 },
                styles: { fontSize: 8.5, cellPadding: 1.8, lineColor: [200, 205, 202], lineWidth: 0.1, textColor: 30, overflow: "linebreak" },
                headStyles: { fillColor: [30, 126, 52], textColor: 255, fontStyle: "bold" }, alternateRowStyles: { fillColor: [246, 250, 247] },
                didParseCell: d => { if (opts.totalRow && d.section === "body" && d.row.index === body.length - 1) { d.cell.styles.fontStyle = "bold"; d.cell.styles.fillColor = [232, 245, 233]; } },
                didDrawPage: () => head() });
            y = doc.lastAutoTable.finalY + 5;
        };
        const chart = (key, h = 62) => { ensure(h + 4); doc.addImage(chartImage(key), "JPEG", M, y, W - 2 * M, h); y += h + 5; };

        // Cover
        head(); y = 34;
        doc.setTextColor(20, 83, 45); doc.setFont("helvetica", "bold"); doc.setFontSize(20); doc.text("OFFICIAL ELECTION RESULT", W / 2, y, { align: "center" }); y += 8;
        doc.setFontSize(13); doc.setTextColor(60); doc.text(E.election_name, W / 2, y, { align: "center" }); y += 8;
        table(["Field", "Value"], [["Election ID", E.election_id], ["Election Name", E.election_name], ["Status", E.status.toUpperCase()], ["Academic Year", E.academic_year], ["Start Date", fmtLong(E.start_date)], ["End Date", fmtLong(E.end_date)]]);
        heading("Key Election Statistics", 11);
        table(["Students", "Faculties", "Departments", "Positions", "Candidates", "Present", "Absent", "Voted", "Did Not Vote"],
            [[T.students, REPORT.classes.length, T.streams, REPORT.positionCount, REPORT.candidateCount, T.present, T.absent, T.voted, T.not_voted]]);
        para("All figures on this paper are generated directly from the voting database. Individual ballot choices are never shown.");

        // ============ Page 2 onward: compact, continuous flow ============
        const GC = [30, 126, 52], RD = [220, 53, 69], GY = [173, 181, 189], MN = [20, 184, 106], BL = [52, 120, 190], PK = [214, 92, 140];
        const cw = W - 2 * M, half = (cw - 5) / 2;
        const vals = { id: "vals", afterDatasetsDraw(ch) {
            if (ch.config.type === "doughnut") return;
            const c = ch.ctx; c.save(); c.fillStyle = "#222"; c.font = "bold 15px Helvetica, Arial";
            ch.data.datasets.forEach((ds, di) => {
                const meta = ch.getDatasetMeta(di); if (meta.hidden) return;
                meta.data.forEach((el, i) => {
                    const v = ds.data[i]; if (v == null) return;
                    const t = ds.suffix ? v + ds.suffix : String(v);
                    if (ch.options.indexAxis === "y") { c.textAlign = "left"; c.fillText(t, el.x + 4, el.y + 5); }
                    else { c.textAlign = "center"; c.fillText(t, el.x, el.y - 4); }
                });
            });
            c.restore();
        } };
        const rgb = a => "rgb(" + a.join(",") + ")";
        const chartImg = (config, wMm, hMm) => {
            const cv = document.createElement("canvas"); cv.width = Math.round(wMm * 8); cv.height = Math.round(hMm * 8);
            const base = { animation: false, responsive: false, devicePixelRatio: 1, font: { size: 15 },
                plugins: { legend: { position: "bottom", labels: { boxWidth: 14, font: { size: 15 } } }, title: { display: true, text: config.title, font: { size: 18, weight: "bold" }, color: "#14532d", padding: { top: 2, bottom: 6 } } } };
            const horiz = (config.options || {}).indexAxis === "y";
            const axes = config.type === "doughnut" ? {} : { scales: horiz ? { x: { beginAtZero: true, grace: "16%" } } : { y: { beginAtZero: true, grace: "14%" } } };
            const given = config.options || {};
            const opts = Object.assign({}, base, axes, given, { layout: { padding: { top: 4, right: 10 } }, plugins: Object.assign({}, base.plugins, given.plugins || {}) });
            if (given.scales) opts.scales = { y: Object.assign({}, (axes.scales || {}).y, (given.scales || {}).y), x: Object.assign({}, (axes.scales || {}).x, (given.scales || {}).x) };
            const ch = new Chart(cv.getContext("2d"), { type: config.type, data: config.data, options: opts, plugins: [vals] });
            const out = document.createElement("canvas"); out.width = cv.width; out.height = cv.height;
            const x = out.getContext("2d"); x.fillStyle = "#fff"; x.fillRect(0, 0, out.width, out.height); x.drawImage(cv, 0, 0);
            ch.destroy(); return out.toDataURL("image/jpeg", 0.92);
        };
        const hasData = arr => arr.some(v => Number(v) > 0);
        // Draws one or two charts side by side; an empty chart becomes a short message instead of a blank box.
        const chartRow = (items, h) => {
            ensure(h + 4);
            const w = items.length === 1 ? cw : half;
            items.forEach((it, i) => {
                const x = M + i * (half + 5);
                if (!hasData(it.check)) {
                    doc.setFontSize(8.5); doc.setTextColor(120); doc.setFont("helvetica", "italic");
                    doc.text("No participation data available for this category.", x, y + 8); return;
                }
                doc.addImage(chartImg(it.cfg, w, h), "JPEG", x, y, w, h);
            });
            y += h + 3;
        };
        const analysis = t => {
            doc.setFont("helvetica", "normal"); doc.setFontSize(8.8);
            const lines = doc.splitTextToSize(t, cw - 6);
            ensure(lines.length * 4.2 + 6);
            doc.setFillColor(243, 250, 245); doc.rect(M, y - 1, cw, lines.length * 4.2 + 3, "F");
            doc.setFillColor(30, 126, 52); doc.rect(M, y - 1, 1.2, lines.length * 4.2 + 3, "F");
            doc.setTextColor(40); doc.text(lines, M + 4, y + 2.5);
            y += lines.length * 4.2 + 6;
        };
        const sub = t => { y += 2; ensure(14); doc.setTextColor(20, 83, 45); doc.setFont("helvetica", "bold"); doc.setFontSize(9.5); doc.text(t, M, y); y += 3.5; };
        const compactTable = (headRow, body, opts = {}) => {
            doc.autoTable({ head: [headRow], body, startY: y, margin: { left: M, right: M, top: 32, bottom: 18 },
                styles: { fontSize: opts.font || 8.3, cellPadding: opts.pad || 1.35, lineColor: [200, 205, 202], lineWidth: 0.1, textColor: 30, overflow: "linebreak" },
                headStyles: { fillColor: [30, 126, 52], textColor: 255, fontStyle: "bold" }, alternateRowStyles: { fillColor: [246, 250, 247] },
                columnStyles: opts.cols || {},
                didParseCell: d => { if (opts.totalRow && d.section === "body" && d.row.index === body.length - 1) { d.cell.styles.fontStyle = "bold"; d.cell.styles.fillColor = [232, 245, 233]; } },
                didDrawPage: () => head() });
            y = doc.lastAutoTable.finalY + 4;
        };
        const rate = (a, b) => b ? (a / b * 100) : 0;
        const CL = REPORT.classes, ST = REPORT.streams, GN = REPORT.genders;
        const cn = CL.map(c => c.name);
        const best = (arr, key) => arr.reduce((m, x) => (x[key] > m[key] ? x : m), arr[0]);
        const worst = (arr, key) => arr.reduce((m, x) => (x[key] < m[key] ? x : m), arr[0]);
        const sLabel = s => s.stream;

        // consistency check between the datasets (logged, never shown)
        const sumOf = (arr, k) => arr.reduce((t, x) => t + x[k], 0);
        [["classes", CL], ["streams", ST], ["genders", GN]].forEach(([nm, arr]) => ["students", "present", "voted"].forEach(k => { if (sumOf(arr, k) !== T[k]) console.warn("Result paper: " + nm + " " + k + " does not reconcile with the school total", sumOf(arr, k), T[k]); }));

        newPage();
        // 1 ----- School, Faculty & Department Statistics
        heading("1. School, Faculty & Department Statistics");
        compactTable(["Code", "Faculty", "Departments", "Students", "Present", "Absent", "Voted", "Did Not Vote"],
            [...CL.map(c => [c.code, c.name, c.streams, c.students, c.present, c.absent, c.voted, c.not_voted]), ["TOTAL", "All Faculties", T.streams, T.students, T.present, T.absent, T.voted, T.not_voted]], { totalRow: true });

        // 2 ----- Election-Period Attendance
        y += 3; heading("2. Election-Period Attendance");
        para("Present = marked Present on at least one day of the election period (" + fmtLong(REPORT.window[0]) + " to " + fmtLong(REPORT.window[1]) + "). Attendance Rate = Present / Registered x 100.");
        compactTable(["Faculty", "Registered", "Present", "Absent", "Attendance Rate"],
            [...CL.map(c => [c.name, c.students, c.present, c.absent, pct(c.att_rate)]), ["TOTAL", T.students, T.present, T.absent, pct(T.att_rate)]], { totalRow: true });
        chartRow([
            { check: [...CL.map(c => c.present), ...CL.map(c => c.absent)], cfg: { type: "bar", title: "Attendance by Faculty", data: { labels: cn, datasets: [
                { label: "Present", data: CL.map(c => c.present), backgroundColor: rgb(GC) }, { label: "Absent", data: CL.map(c => c.absent), backgroundColor: rgb(RD) }] } } },
            { check: CL.map(c => c.att_rate), cfg: { type: "bar", title: "Attendance Rate by Faculty (%)", data: { labels: cn, datasets: [
                { label: "Attendance Rate", data: CL.map(c => Number(c.att_rate.toFixed ? c.att_rate.toFixed(1) : c.att_rate)), suffix: "%", backgroundColor: rgb(BL) }] }, options: { scales: { y: { beginAtZero: true, suggestedMax: 100 } } } } },
        ], 52);
        const bAtt = best(CL, "att_rate"), wAtt = worst(CL, "att_rate");
        analysis("Attendance Summary: during the election period " + T.present + " of " + T.students + " registered students were present (" + pct(T.att_rate) + ") and " + T.absent + " were absent. " +
            (bAtt.att_rate === wAtt.att_rate ? "All faculties recorded the same attendance rate (" + pct(bAtt.att_rate) + ")."
                : bAtt.name + " recorded the highest attendance rate (" + pct(bAtt.att_rate) + "), while " + wAtt.name + " recorded the lowest (" + pct(wAtt.att_rate) + ")."));

        // 3 ----- Voter Participation
        y += 3; heading("3. Voter Participation");
        para(T.voted + " of " + T.students + " registered voters voted (" + pct(T.vote_rate) + "). " + T.present_not_voted + " present students did not vote (" + pct(T.present_not_voted_pct) + " of present students). Voting Rate = Voted / Registered x 100.");
        sub("Voter Participation by Faculty");
        compactTable(["Faculty", "Registered", "Present", "Absent", "Voted", "Did Not Vote", "Voting Rate", "Attendance Rate"],
            [...CL.map(c => [c.name, c.students, c.present, c.absent, c.voted, c.not_voted, pct(c.vote_rate), pct(c.att_rate)]), ["TOTAL", T.students, T.present, T.absent, T.voted, T.not_voted, pct(T.vote_rate), pct(T.att_rate)]], { totalRow: true });
        chartRow([
            { check: [...CL.map(c => c.voted), ...CL.map(c => c.not_voted)], cfg: { type: "bar", title: "Voting Participation by Faculty", data: { labels: cn, datasets: [
                { label: "Voted", data: CL.map(c => c.voted), backgroundColor: rgb(MN) }, { label: "Did Not Vote", data: CL.map(c => c.not_voted), backgroundColor: rgb(GY) }] } } },
            { check: CL.map(c => c.vote_rate), cfg: { type: "bar", title: "Voting Rate by Faculty (%)", data: { labels: cn, datasets: [
                { label: "Voting Rate", data: CL.map(c => Number(c.vote_rate.toFixed(1))), suffix: "%", backgroundColor: rgb(GC) }] }, options: { scales: { y: { beginAtZero: true, suggestedMax: 100 } } } } },
        ], 52);
        chartRow([
            { check: [T.voted, T.not_voted], cfg: { type: "doughnut", title: "Voter Participation", data: { labels: ["Voted (" + T.voted + ")", "Did Not Vote (" + T.not_voted + ")"], datasets: [{ data: [T.voted, T.not_voted], backgroundColor: [rgb(MN), rgb(GY)] }] } } },
            { check: [T.present, T.absent], cfg: { type: "doughnut", title: "Election Attendance", data: { labels: ["Present (" + T.present + ")", "Absent (" + T.absent + ")"], datasets: [{ data: [T.present, T.absent], backgroundColor: [rgb(GC), rgb(RD)] }] } } },
        ], 46);
        const bVote = best(CL, "vote_rate"), wVote = worst(CL, "vote_rate");
        analysis("Participation Summary: during the election period " + T.voted + " of " + T.students + " registered students voted, representing " + pct(T.vote_rate) + " participation. " +
            (T.voted === 0 ? "No votes have been recorded yet. "
                : bVote.vote_rate === wVote.vote_rate ? "All faculties recorded the same voting participation (" + pct(bVote.vote_rate) + "). "
                : bVote.name + " recorded the highest voting participation (" + pct(bVote.vote_rate) + "), while " + wVote.name + " recorded the lowest (" + pct(wVote.vote_rate) + "). ") +
            T.present_not_voted + " students who were present did not vote.");

        sub("Voter Participation by Department");
        compactTable(["Faculty", "Department", "Registered", "Present", "Absent", "Voted", "Did Not Vote", "Voting Rate", "Attendance Rate"],
            ST.map(x => [x.class_name, x.stream, x.students, x.present, x.absent, x.voted, x.not_voted, pct(x.vote_rate), pct(x.att_rate)]), { font: 7.8, pad: 1.05 });
        chartRow([{ check: [...ST.map(x => x.voted), ...ST.map(x => x.not_voted)], cfg: { type: "bar", title: "Voting Participation by Department", data: { labels: ST.map(sLabel), datasets: [
            { label: "Voted", data: ST.map(x => x.voted), backgroundColor: rgb(MN) }, { label: "Did Not Vote", data: ST.map(x => x.not_voted), backgroundColor: rgb(GY) }] }, options: { font: { size: 13 } } } }], 66);
        const bSt = best(ST, "vote_rate"), wSt = worst(ST, "vote_rate");
        analysis("Department Summary: " + ST.length + " departments are registered. " + (T.voted === 0 ? "No votes have been recorded yet, so no department ranking is shown."
            : bSt.vote_rate === wSt.vote_rate ? "All departments recorded the same voting rate (" + pct(bSt.vote_rate) + ")."
            : bSt.class_name + " " + bSt.stream + " had the highest voting rate (" + pct(bSt.vote_rate) + ", " + bSt.voted + " of " + bSt.students + "), and " +
              wSt.class_name + " " + wSt.stream + " the lowest (" + pct(wSt.vote_rate) + ", " + wSt.voted + " of " + wSt.students + ")."));

        // 4 ----- Gender Participation
        y += 3; heading("4. Gender Participation");
        const gRows = GN.map(g => [g.gender, g.students, g.present, g.absent, g.voted, g.not_voted, pct(g.vote_rate), pct(g.att_rate)]);
        compactTable(["Gender", "Registered", "Present", "Absent", "Voted", "Did Not Vote", "Voting Rate", "Attendance Rate"],
            [...gRows, ["TOTAL", T.students, T.present, T.absent, T.voted, T.not_voted, pct(T.vote_rate), pct(T.att_rate)]], { totalRow: true });
        const gCol = i => [rgb(BL), rgb(PK), rgb(GY)][i] || rgb(GY);
        chartRow([
            { check: GN.flatMap(g => [g.present, g.absent, g.voted, g.not_voted]), cfg: { type: "bar", title: "Male vs Female", data: { labels: ["Present", "Absent", "Voted", "Did Not Vote"],
                datasets: GN.map((g, i) => ({ label: g.gender, data: [g.present, g.absent, g.voted, g.not_voted], backgroundColor: gCol(i) })) } } },
            { check: GN.flatMap(g => [g.att_rate, g.vote_rate]), cfg: { type: "bar", title: "Gender Attendance & Voting Rate (%)", data: { labels: ["Attendance Rate", "Voting Rate"],
                datasets: GN.map((g, i) => ({ label: g.gender, data: [Number(g.att_rate.toFixed(1)), Number(g.vote_rate.toFixed(1))], suffix: "%", backgroundColor: gCol(i) })) }, options: { scales: { y: { beginAtZero: true, suggestedMax: 100 } } } } },
        ], 58);
        analysis("Gender Summary: " + GN.map(g => g.gender + " students - " + g.voted + " of " + g.students + " voted (" + pct(g.vote_rate) + "), " + g.present + " present (" + pct(g.att_rate) + ")").join("; ") + ". Together they account for all " + T.students + " registered voters.");

        // 5 ----- Candidate Information & Results
        ensure(70); y += 3; heading("5. Candidate Information & Results");
        para("Percentage = votes received / voters who voted for that position x 100. \"Did Not Vote For\" is a statistical figure and never identifies a student. Individual ballot choices are never shown.");
        const posChart = p => ({ type: "bar", title: p.name + " - Votes Received", data: { labels: p.candidates.map(c => c.candidate_name.split(" ").slice(0, 2).join(" ")), datasets: [
            { label: "Votes", data: p.candidates.map(c => c.votes), backgroundColor: p.candidates.map(c => c.result === "Highest Vote Count" ? rgb(GC) : "rgb(143,196,160)") }] }, options: { indexAxis: "y", plugins: { legend: { display: false } } } });
        for (let i = 0; i < REPORT.positions.length; i += 2) {
            const grp = REPORT.positions.slice(i, i + 2);
            grp.forEach(p => {
                ensure(34); sub(p.name.toUpperCase() + "  (" + p.code + " \u2022 " + p.total_voters + " voters)");
                compactTable(["Candidate ID", "Name", "Faculty", "Votes", "Did Not Vote For", "Total Voters", "Percentage", "Result"],
                    p.candidates.map(c => [c.candidate_id, c.candidate_name, c.class_name, c.votes, c.not_for, c.total_voters, pct(c.pct), c.result]));
            });
            chartRow(grp.map(p => ({ check: p.candidates.map(c => c.votes), cfg: posChart(p) })), 40);
        }

        // 6 ----- Election Statistics & Certification
        newPage(); heading("6. Election Statistics & Certification");
        const stats = [["Total Students", T.students], ["Total Faculties", CL.length], ["Total Departments", T.streams], ["Total Registered Voters", T.students],
            ["Total Present (election period)", T.present], ["Total Absent (election period)", T.absent], ["Students Who Voted", T.voted], ["Students Who Did Not Vote", T.not_voted],
            ["Overall Attendance Rate", pct(T.att_rate)], ["Overall Voting Participation Rate", pct(T.vote_rate)], ["Positions Contested", REPORT.positionCount], ["Candidates", REPORT.candidateCount], ["Ballots Recorded", REPORT.ballots]];
        const rows2 = []; const halfN = Math.ceil(stats.length / 2);
        for (let i = 0; i < halfN; i++) rows2.push([stats[i][0], stats[i][1], stats[i + halfN] ? stats[i + halfN][0] : "", stats[i + halfN] ? stats[i + halfN][1] : ""]);
        compactTable(["Statistic", "Value", "Statistic", "Value"], rows2, { cols: { 1: { halign: "right", fontStyle: "bold" }, 3: { halign: "right", fontStyle: "bold" } } });
        para("The undersigned confirm that the results shown have been reviewed against the authorized election records before this document is signed, stamped, archived, or displayed.");
        sub("University Elections Commission");
        compactTable(["#", "Full Name", "Position", "Signature", "Date"],
            (REPORT.signers || []).map((s, i) => [i + 1, s.name, s.position, "", todayLong()]),
            { pad: 3.6, totalRow: false, cols: { 0: { cellWidth: 12 }, 3: { cellWidth: 42 }, 4: { cellWidth: 28 } } });
        // Official stamp (put the image at img/stamp.jpeg); falls back to an empty dashed box if the image cannot be loaded.
        const stamp = await loadLogo(STAMP_URL);
        const stampW = 85, stampH = stamp ? stampW * stamp.ratio : 26;
        ensure(stampH + 6);
        if (stamp) doc.addImage(stamp.data, "JPEG", W - M - stampW, y, stampW, stampH);
        else { doc.setDrawColor(140); doc.setLineDashPattern([2, 2], 0); doc.rect(W - M - 60, y, 60, 26); doc.setLineDashPattern([], 0); doc.setFont("helvetica", "normal"); doc.setFontSize(8); doc.setTextColor(120); doc.text("OFFICIAL SCHOOL STAMP", W - M - 30, y + 14, { align: "center" }); }
        doc.setFont("helvetica", "normal"); doc.setTextColor(70); doc.setFontSize(8.5); doc.text(doc.splitTextToSize("Document: Official Election Result Paper | Election ID: " + E.election_id + " | Generated: " + new Date().toLocaleString(), W - 2 * M - stampW - 6), M, y + 8); y += stampH + 4;

        const pages = doc.internal.getNumberOfPages();
        for (let i = 1; i <= pages; i++) { doc.setPage(i); doc.setFontSize(8); doc.setTextColor(110); doc.text(E.election_id + " — Official Election Result", M, H - 8); doc.text("Page " + i + " of " + pages, W - M, H - 8, { align: "right" }); SJS.pdfCredit(doc, W, H); }
        doc.save("result_paper_" + E.election_id + ".pdf");
    } catch (e) { console.error(e); SJS.toast("Could not create the PDF.", "error"); }
    finally { btn.disabled = false; }
}
</script>';
endif;
require_once __DIR__ . '/../includes/layout_end.php';
?>
