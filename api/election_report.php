<?php
/**
 * Data for the official PowerPoint election report (Social Affairs Officer only).
 * GET ?election_id=  -> JSON used by assets/js/election_report.js to build the .pptx in the browser.
 *
 * Rules (same as the agreed report):
 *  - Registered  = active students of a faculty.
 *  - Present     = marked Present on at least one day of the election window (start .. min(end, today)).
 *  - Voted       = students with at least one vote in this election.
 *  - Candidate % = candidate votes / valid votes for that position;  Votes Not Received = valid votes - candidate votes.
 *  - Positions are ordered from the lowest office to the highest (e.g. Vice President before President).
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireStaff(); // Social Affairs Officer and Chairperson (PowerPoint report)

$id = (int) ($_GET['election_id'] ?? 0);
$q = $pdo->prepare('SELECT * FROM elections WHERE id = ?');
$q->execute([$id]);
$e = $q->fetch();
if (!$e) jsonResponse(['success' => false, 'message' => 'Election not found.'], 404);

$from = $e['start_date'];
$to = min($e['end_date'], date('Y-m-d'));

// ---- faculties: registered / present / voted
$fq = $pdo->prepare(
    "SELECT c.id, c.code, c.name,
            COUNT(s.id) AS registered,
            SUM(EXISTS (SELECT 1 FROM attendance a WHERE a.student_id = s.id AND a.status = 'Present' AND a.attendance_date BETWEEN ? AND ?)) AS present,
            SUM(EXISTS (SELECT 1 FROM votes v WHERE v.student_id = s.id AND v.election_id = ?)) AS voted
     FROM classes c JOIN students s ON s.class_id = c.id AND s.status = 'Active'
     GROUP BY c.id, c.code, c.name
     ORDER BY c.id"
);
$fq->execute([$from, $to, $id]);
$faculties = array_map(fn($r) => [
    'code' => $r['code'] ?: $r['name'], 'name' => preg_replace('/^Faculty of\s+/i', '', $r['name']),
    'registered' => (int) $r['registered'], 'present' => (int) $r['present'], 'voted' => (int) $r['voted'],
], $fq->fetchAll());

// ---- positions + candidates (lowest office first, highest office last)
$pq = $pdo->prepare(
    "SELECT p.id, p.name, p.priority FROM election_positions ep JOIN positions p ON p.id = ep.position_id
     WHERE ep.election_id = ? ORDER BY p.priority DESC, p.name"
);
$pq->execute([$id]);
$cq = $pdo->prepare(
    "SELECT cd.candidate_name, cd.gender, cd.photo, cd.candidate_profile, cd.status, st.student_id, c.name AS faculty,
            (SELECT COUNT(*) FROM votes v WHERE v.candidate_id = cd.id) AS votes
     FROM candidates cd JOIN students st ON st.id = cd.student_id JOIN classes c ON c.id = cd.class_id
     WHERE cd.election_id = ? AND cd.position_id = ?
     ORDER BY votes DESC, cd.candidate_name"
);
$positions = [];
$candidateCount = 0;
foreach ($pq->fetchAll() as $p) {
    $cq->execute([$id, $p['id']]);
    $cands = array_map(fn($r) => [
        'student_id' => $r['student_id'], 'name' => $r['candidate_name'], 'faculty' => preg_replace('/^Faculty of\s+/i', '', $r['faculty']),
        'gender' => $r['gender'], 'votes' => (int) $r['votes'], 'photo' => candidateImageUrl($r),
    ], $cq->fetchAll());
    if (!$cands) continue;
    $candidateCount += count($cands);
    $positions[] = ['name' => $p['name'], 'candidates' => $cands];
}

// ---- stages (stored per election; generic fallback from the election dates)
$stages = json_decode((string) $e['report_stages'], true);
if (!is_array($stages) || !$stages) {
    $fmt = fn($d) => date('j M Y', strtotime($d));
    $stages = [
        ['name' => 'Election Announced', 'date' => $fmt($e['created_at']), 'desc' => 'Election created and positions assigned'],
        ['name' => 'Voting Period', 'date' => $fmt($e['start_date']) . ' – ' . $fmt($e['end_date']), 'desc' => 'Eligible students cast their votes'],
        ['name' => 'Results', 'date' => $fmt($e['end_date']), 'desc' => 'Votes counted and results recorded'],
    ];
}

$logo = getSetting($pdo, 'school_logo', '');
jsonResponse(['success' => true, 'report' => [
    'school' => getSetting($pdo, 'school_name', 'Somali National University – Galmudug Branch'),
    'logo' => $logo ? UPLOAD_URL_SCHOOL . '/' . $logo : BASE_URL . '/img/logo/snugm-seal.png',
    'campus' => BASE_URL . '/assets/images/campus.jpg',
    'election' => [
        'id' => $e['election_id'], 'name' => $e['election_name'], 'year' => (int) $e['election_year'], 'academic_year' => $e['academic_year'],
        'status' => $e['status'], 'start' => $e['start_date'], 'end' => $e['end_date'],
        'election_day' => date('j F Y', strtotime($e['end_date'])),
    ],
    'stages' => array_values($stages),
    'faculties' => $faculties,
    'positions' => $positions,
    'candidate_count' => $candidateCount,
    'generated_at' => date('j F Y, H:i'),
]]);
