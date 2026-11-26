<?php
require_once __DIR__ . '/../config/config.php';
requireRole('student');
// The Chairperson's home is the Social Affairs Officer dashboard.
if (isChairperson($pdo)) redirect(BASE_URL . '/admin/dashboard.php');

$studentId = getMyStudentId($pdo);
if (!$studentId) {
    die('Your account is not linked to a student record. Please contact the Social Affairs Office.');
}

$eligibility = checkBaseEligibility($pdo, $studentId);
$student = $eligibility['student'];
$election = $eligibility['election'];

$stmt = $pdo->prepare(
    "SELECT s.*, c.name AS class_name, sec.name AS section_name, b.code AS batch_code, b.name AS batch_name, sm.name AS semester_name
     FROM students s JOIN classes c ON c.id = s.class_id JOIN sections sec ON sec.id = s.section_id
     LEFT JOIN batches b ON b.id = s.batch_id LEFT JOIN semesters sm ON sm.id = b.semester_id
     WHERE s.id = ?"
);
$stmt->execute([$studentId]);
$student = $stmt->fetch();

$attStmt = $pdo->prepare("SELECT status FROM attendance WHERE student_id = ? AND attendance_date = CURDATE() ORDER BY id DESC LIMIT 1");
$attStmt->execute([$studentId]);
$todayStatus = $attStmt->fetchColumn() ?: 'Not Recorded';

$positions = [];
$votedCount = 0;
if ($election) {
    $positions = getElectionPositionsForStudent($pdo, $election['id'], $studentId);
    $votedCount = count(array_filter($positions, fn($p) => $p['has_voted']));
}
$totalPositions = count($positions);
$hasVotedAll = $totalPositions > 0 && $votedCount === $totalPositions;
$hasVotedAny = $votedCount > 0;

$photoUrl = $student['photo'] ? UPLOAD_URL_STUDENTS . '/' . $student['photo'] : defaultAvatarUrl($student['gender']);

$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<?php
$__h = (int) date('G');
$greeting = $__h < 12 ? 'Good Morning' : ($__h < 17 ? 'Good Afternoon' : 'Good Evening');
$portalName = $schoolName;
$attClass = ['Present' => 'ok', 'Absent' => 'bad', 'Late' => 'warn', 'Excused' => 'warn'][$todayStatus] ?? 'none';
$isActive = $student['status'] === 'Active';
?>
<style>
.sd-hero { position: relative; display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding: .5rem .25rem 1.25rem; }
.sd-greet { font-size: 1.15rem; color: var(--sjs-text-muted); }
.sd-name { font-size: clamp(1.7rem, 4vw, 2.6rem); font-weight: 800; line-height: 1.1; margin: .1rem 0 .35rem; color: var(--sjs-text); }
.sd-welcome { color: var(--sjs-text-muted); font-size: 1.05rem; margin: 0; }
.sd-tag { text-align: right; font-family: 'Playfair Display', Georgia, serif; font-style: italic; font-size: 1.25rem; line-height: 1.35; color: var(--sjs-green-dark); }
.sd-tag::after { content: ''; display: block; margin: .6rem 0 0 auto; width: 46px; height: 4px; border-radius: 4px; background: var(--sjs-green); }
.sd-profile { display: flex; align-items: center; gap: 2rem; flex-wrap: wrap; padding: 1.5rem 1.75rem; border: 1.5px solid #bfe3c9; border-radius: 22px; background: linear-gradient(135deg, #f0faf3 0%, #e4f5ea 100%); margin-bottom: 1rem; }
.sd-photo { width: 150px; height: 150px; border-radius: 50%; object-fit: cover; border: 5px solid #fff; box-shadow: 0 0 0 3px #bfe3c9, 0 8px 20px rgba(20,83,45,.15); flex-shrink: 0; }
.sd-info { flex: 1; min-width: 260px; }
.sd-info h3 { font-size: 1.5rem; font-weight: 800; margin: 0 0 .75rem; color: #0f3d22; }
.sd-row { display: flex; align-items: center; gap: .9rem; padding: .28rem 0; font-size: 1.02rem; }
.sd-row i { width: 26px; text-align: center; font-size: 1.15rem; color: var(--sjs-green); }
.sd-row .k { width: 185px; color: #4b7a5b; white-space: nowrap; }
.sd-row .k::after { content: ''; }
.sd-row .v { font-weight: 600; color: #0f3d22; }
.sd-pill { display: inline-flex; align-items: center; gap: .45rem; padding: .2rem .9rem; border-radius: 999px; font-weight: 800; letter-spacing: .03em; font-size: .92rem; background: #d3f0dc; color: #14883c; }
.sd-pill::before { content: ''; width: 10px; height: 10px; border-radius: 50%; background: currentColor; }
.sd-pill.bad { background: #fde2e2; color: #c0392b; } .sd-pill.warn { background: #fdf0d2; color: #a8730f; } .sd-pill.none { background: #e5e7eb; color: #6b7280; }
.sd-status { min-width: 220px; text-align: center; padding: 1.3rem 1.5rem; border-radius: 16px; background: rgba(160, 220, 180, .35); color: #14883c; }
.sd-status .big { font-size: 1.6rem; font-weight: 800; letter-spacing: .03em; display: flex; align-items: center; justify-content: center; gap: .6rem; }
.sd-status .big::before { content: ''; width: 18px; height: 18px; border-radius: 50%; background: currentColor; }
.sd-status .lbl { margin-top: .35rem; font-size: 1.05rem; color: #3f7c55; }
.sd-status.off { background: #fde2e2; color: #c0392b; } .sd-status.off .lbl { color: #a44; }
@media (max-width: 767.98px) {
    .sd-tag { display: none; }
    .sd-profile { padding: 1.1rem; gap: 1.1rem; justify-content: center; text-align: left; }
    .sd-photo { width: 110px; height: 110px; }
    .sd-row .k { width: 120px; } .sd-status { width: 100%; }
}
</style>

<div class="sd-hero">
    <div>
        <div class="sd-greet"><?= e($greeting) ?>,</div>
        <h2 class="sd-name"><?= e($student['student_name']) ?> <span>&#128075;</span></h2>
        <p class="sd-welcome">Welcome to <?= e($portalName) ?> Student Voting Portal</p>
    </div>
    <div class="sd-tag">Better Leaders<br>Brighter Future</div>
</div>

<div class="sd-profile">
    <img src="<?= e($photoUrl) ?>" class="sd-photo" alt="Student photo">
    <div class="sd-info">
        <h3><?= e($student['student_name']) ?></h3>
        <div class="sd-row"><i class="bi bi-person-fill"></i><span class="k">Student ID</span><span class="v">: <?= e($student['student_id']) ?></span></div>
        <div class="sd-row"><i class="bi bi-person-vcard-fill"></i><span class="k">Voter ID</span><span class="v">: <?= e($student['voter_id']) ?></span></div>
        <div class="sd-row"><i class="bi bi-mortarboard-fill"></i><span class="k">Faculty</span><span class="v">: <?= e($student['class_name']) ?></span></div>
        <div class="sd-row"><i class="bi bi-people-fill"></i><span class="k">Department</span><span class="v">: <?= e($student['section_name']) ?></span></div>
        <div class="sd-row"><i class="bi bi-collection-fill"></i><span class="k">Batch</span><span class="v">: <?= e($student['batch_code'] ? $student['batch_code'] . ' - ' . $student['batch_name'] : 'Not assigned') ?></span></div>
        <div class="sd-row"><i class="bi bi-calendar3"></i><span class="k">Semester</span><span class="v">: <?= e($student['semester_name'] ?: '-') ?></span></div>
        <div class="sd-row"><i class="bi bi-calendar-check-fill"></i><span class="k">Today's Attendance</span><span class="v">: <span class="sd-pill <?= $attClass ?>"><?= e(strtoupper($todayStatus)) ?></span></span></div>
    </div>
    <div class="sd-status <?= $isActive ? '' : 'off' ?>">
        <div class="big"><?= $isActive ? 'ACTIVE' : 'INACTIVE' ?></div>
        <div class="lbl">Voter Status</div>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-lg-4">
        <div class="stat-card h-100">
            <div class="stat-icon"><i class="bi bi-check2-square"></i></div>
            <div>
                <div class="stat-label">Current Election</div>
                <div class="stat-value"><?= $election ? statusBadge($election['status']) : '<span class="text-muted fs-6">None</span>' ?></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-8">
        <div class="card rounded-4">
            <div class="card-body">
                <?php if ($election): ?>
                    <h6 class="fw-bold mb-1"><?= e($election['election_name']) ?></h6>
                    <div class="text-muted small mb-3">
                        <?= e(formatDate($election['start_date'])) ?> &rarr; <?= e(formatDate($election['end_date'])) ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-3">No election has been scheduled yet.</p>
                <?php endif; ?>

                <div class="mb-3">
                    <span class="fw-semibold">Voting Status:</span>
                    <?php
                        // Same four statuses as the rest of the system: Not Eligible (dark), Voted (green), Pending (yellow), Not Voted (red).
                        if (!$eligibility['eligible']) {
                            echo '<span class="badge bg-dark">NOT ELIGIBLE</span>';
                        } elseif ($totalPositions === 0) {
                            echo '<span class="badge bg-danger">NOT VOTED</span>';
                        } elseif ($hasVotedAll) {
                            echo '<span class="badge bg-success">VOTED (' . $votedCount . '/' . $totalPositions . ')</span>';
                        } elseif ($hasVotedAny) {
                            echo '<span class="badge bg-warning text-dark">PENDING (' . $votedCount . '/' . $totalPositions . ')</span>';
                        } else {
                            echo '<span class="badge bg-danger">NOT VOTED</span>';
                        }
                    ?>
                </div>

                <?php if ($totalPositions > 0 && $hasVotedAll): ?>
                    <div class="alert alert-info mb-0"><i class="bi bi-info-circle"></i> You have voted in every position of this election. Thank you for participating.</div>
                <?php elseif ($eligibility['eligible'] && $totalPositions > 0): ?>
                    <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap gap-2 mb-0">
                        <span><i class="bi bi-check-circle-fill"></i> <strong>YOU ARE ELIGIBLE TO VOTE</strong><?= $hasVotedAny ? ' (some positions remaining)' : '' ?></span>
                        <a href="<?= e(BASE_URL) ?>/student/vote.php" class="btn btn-primary">VOTE NOW</a>
                    </div>
                <?php elseif (!$eligibility['eligible']): ?>
                    <div class="alert alert-warning mb-0"><i class="bi bi-exclamation-triangle"></i> <?= e($eligibility['reason']) ?></div>
                <?php else: ?>
                    <div class="alert alert-secondary mb-0"><i class="bi bi-person-x"></i> No candidates have been registered yet.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if (isAttendanceTaker($pdo)):
    $__sc = $pdo->prepare('SELECT c.name AS faculty, sec.name AS department FROM attendance_taker_scopes ats JOIN classes c ON c.id = ats.class_id JOIN sections sec ON sec.id = ats.section_id WHERE ats.taker_id = ? ORDER BY c.id, sec.name');
    $__sc->execute([getMyTakerId($pdo)]); ?>
<div class="card rounded-4 mt-3 border-success">
    <div class="card-body">
        <h6 class="fw-bold mb-1"><i class="bi bi-clipboard-check"></i> Election Committee &mdash; Attendance Taker</h6>
        <div class="small text-muted mb-2">You take attendance for:</div>
        <div class="mb-3"><?php foreach ($__sc->fetchAll() as $__p): ?><span class="badge text-bg-light border me-1 mb-1"><?= e($__p['faculty']) ?> &middot; <?= e($__p['department']) ?></span><?php endforeach; ?></div>
        <a href="<?= e(BASE_URL) ?>/attendance/take.php" class="btn btn-success btn-sm"><i class="bi bi-calendar-check"></i> Take Attendance</a>
        <a href="<?= e(BASE_URL) ?>/attendance/check.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-person-x"></i> Check Attendance</a>
        <div class="small text-muted mt-2">You cannot mark your own attendance &mdash; another Attendance Taker or the Social Affairs Officer does that.</div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/layout_end.php'; ?>
