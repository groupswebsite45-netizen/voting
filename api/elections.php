<?php
/**
 * Elections API. Admin only.
 * GET  ?action=list
 * GET  ?action=positions&id=   -> positions (assigned flag) for one election
 * POST action=create|update|set_status|delete|assign_positions|extend
 *
 * Status rules: Draft and Cancelled are manual. Once an election is activated
 * its status follows the date + time automatically (Scheduled -> Active -> Closed).
 * extend: id + minutes (15/30/60/120) or end_date + end_time -> a later closing time (re-opens a closed election).
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireStaff();

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

if ($action === 'list' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query(
        "SELECT e.*,
                (SELECT COUNT(*) FROM candidates c WHERE c.election_id = e.id) AS candidate_count,
                (SELECT COUNT(*) FROM votes v WHERE v.election_id = e.id) AS vote_count,
                (SELECT COUNT(*) FROM election_positions ep WHERE ep.election_id = e.id) AS position_count
         FROM elections e ORDER BY e.created_at DESC, e.id DESC"
    )->fetchAll();
    jsonResponse(['data' => $rows]);
}

if ($action === 'positions' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = $pdo->prepare(
        "SELECT p.id, p.position_id, p.name, p.status,
                EXISTS (SELECT 1 FROM election_positions ep WHERE ep.election_id = ? AND ep.position_id = p.id) AS assigned,
                (SELECT COUNT(*) FROM candidates c WHERE c.election_id = ? AND c.position_id = p.id) AS candidate_count
         FROM positions p WHERE p.status = 'Active' ORDER BY p.priority, p.name"
    );
    $stmt->execute([$id, $id]);
    jsonResponse(['data' => $stmt->fetchAll()]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}
requireCsrf();

if ($action === 'create' || $action === 'update') {
    $id = (int) ($_POST['id'] ?? 0);
    $name = trim($_POST['election_name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $start = $_POST['start_date'] ?? '';
    $end = $_POST['end_date'] ?? '';
    $startTime = (string) ($_POST['start_time'] ?? '');
    $endTime = (string) ($_POST['end_time'] ?? '');

    if ($name === '' || mb_strlen($name) > 150) {
        jsonResponse(['success' => false, 'message' => 'Election name is required (max 150 characters).'], 422);
    }
    $nq = $pdo->prepare('SELECT COUNT(*) FROM elections WHERE election_name = ? AND id != ?');
    $nq->execute([$name, $id]);
    if ((int) $nq->fetchColumn() > 0) fieldErrors(['election_name' => 'This Election name is already in use.']);

    $currentStart = $currentEnd = null;
    if ($id > 0) {
        $cur = $pdo->prepare('SELECT start_date, start_time, end_date, end_time FROM elections WHERE id = ?');
        $cur->execute([$id]);
        if ($row = $cur->fetch()) {
            $currentStart = electionStartAt($row);
            $currentEnd = electionEndAt($row);
        }
    }
    if ($dateError = validateElectionWindow($start, $startTime, $end, $endTime, $currentStart, $currentEnd)) {
        jsonResponse(['success' => false, 'message' => $dateError], 422);
    }
    $startTime = normalizeTime($startTime);
    $endTime = normalizeTime($endTime);

    // Academic year is always derived from the start date, never typed in.
    $academicYear = academicYearFor($start);
    $year = (int) substr($start, 0, 4);

    try {
        if ($id > 0) {
            $pdo->prepare('UPDATE elections SET election_name=?, election_year=?, academic_year=?, description=?, start_date=?, start_time=?, end_date=?, end_time=? WHERE id=?')
                ->execute([$name, $year, $academicYear, $desc, $start, $startTime, $end, $endTime, $id]);
            syncElectionStatuses($pdo);
            logActivity($pdo, currentUserId(), 'Election Updated', $name);
            jsonResponse(['success' => true, 'message' => 'Election updated successfully.']);
        }

        $electionId = generateUniqueCode($pdo, 'elections', 'election_id', 'SNUGM-EL' . academicYearShort($academicYear));
        $pdo->beginTransaction();
        $pdo->prepare(
            'INSERT INTO elections (election_id, election_name, election_year, academic_year, description, start_date, start_time, end_date, end_time, status, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,"Draft",?)'
        )->execute([$electionId, $name, $year, $academicYear, $desc, $start, $startTime, $end, $endTime, currentUserId()]);
        $newId = (int) $pdo->lastInsertId();
        // Start with every active position assigned; they can be changed on the Manage page.
        $pdo->prepare("INSERT INTO election_positions (election_id, position_id) SELECT ?, id FROM positions WHERE status = 'Active'")->execute([$newId]);
        $pdo->commit();
        logActivity($pdo, currentUserId(), 'Election Created', "{$name} ({$electionId})");
        jsonResponse(['success' => true, 'message' => "Election created as Draft. Election ID: {$electionId}", 'id' => $newId]);
    } catch (RuntimeException | PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Election save failed: ' . $e->getMessage());
        jsonResponse(['success' => false, 'message' => 'Could not save election. Please try again.'], 422);
    }
}

if ($action === 'set_status') {
    $id = (int) ($_POST['id'] ?? 0);
    $newStatus = $_POST['status'] ?? '';
    // The Chairperson may open (Active) and close (Closed) an election, nothing else.
    if (!in_array($newStatus, ['Draft', 'Active', 'Closed', 'Cancelled'], true)) {
        jsonResponse(['success' => false, 'message' => 'Invalid status.'], 422);
    }
    $stmt = $pdo->prepare('SELECT election_name, start_date, start_time, end_date, end_time FROM elections WHERE id = ?');
    $stmt->execute([$id]);
    $e = $stmt->fetch();
    if (!$e) jsonResponse(['success' => false, 'message' => 'Election not found.'], 404);

    // "Active" means "activate": from now on the date + time decide Scheduled / Active / Closed.
    $final = $newStatus === 'Active' ? electionStatusAt(electionStartAt($e), electionEndAt($e)) : $newStatus;
    $pdo->prepare('UPDATE elections SET status = ? WHERE id = ?')->execute([$final, $id]);
    logActivity($pdo, currentUserId(), 'Election Status Changed', "{$e['election_name']} -> {$final}");
    jsonResponse(['success' => true, 'message' => "Election status is now {$final}."]);
}


// Extend Time: a later closing time. Works while voting runs and right after it closed (it opens again until the new time).
if ($action === 'extend') {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT election_name, status, start_date, start_time, end_date, end_time FROM elections WHERE id = ?');
    $stmt->execute([$id]);
    $e = $stmt->fetch();
    if (!$e) jsonResponse(['success' => false, 'message' => 'Election not found.'], 404);
    if (in_array($e['status'], ['Draft', 'Cancelled'], true)) {
        jsonResponse(['success' => false, 'message' => 'A ' . $e['status'] . ' election cannot be extended. Edit or activate it instead.'], 422);
    }
    $oldEnd = electionEndAt($e);
    $minutes = (int) ($_POST['minutes'] ?? 0);
    if ($minutes > 0) {
        if (!in_array($minutes, [15, 30, 60, 120], true)) jsonResponse(['success' => false, 'message' => 'Choose 15, 30, 60 or 120 minutes.'], 422);
        // From the old closing time, or from now when it has already closed.
        $base = max(strtotime($oldEnd), time());
        $newEnd = date('Y-m-d H:i:00', $base + $minutes * 60);
    } else {
        $d = (string) ($_POST['end_date'] ?? '');
        $t = normalizeTime((string) ($_POST['end_time'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !$t) jsonResponse(['success' => false, 'message' => 'Choose the new end date and end time.'], 422);
        $newEnd = "$d $t";
    }
    if ($newEnd <= date('Y-m-d H:i:s')) jsonResponse(['success' => false, 'message' => 'The new end time must be later than now.'], 422);
    if ($newEnd <= $oldEnd) jsonResponse(['success' => false, 'message' => 'The new end time must be later than the current end (' . substr($oldEnd, 0, 16) . ').'], 422);
    if (substr($newEnd, 0, 10) > electionMaxDate()) jsonResponse(['success' => false, 'message' => 'Election dates cannot be scheduled too far in the future.'], 422);
    $status = electionStatusAt(electionStartAt($e), $newEnd);
    $pdo->prepare('UPDATE elections SET end_date = ?, end_time = ?, status = ? WHERE id = ?')
        ->execute([substr($newEnd, 0, 10), substr($newEnd, 11), $status, $id]);
    logActivity($pdo, currentUserId(), 'Election Time Extended', "{$e['election_name']}: end " . substr($oldEnd, 0, 16) . ' -> ' . substr($newEnd, 0, 16));
    jsonResponse(['success' => true, 'message' => 'Voting now closes on ' . date('d M Y', strtotime($newEnd)) . ' at ' . substr($newEnd, 11, 5) . '. Status: ' . $status . '.']);
}

if ($action === 'assign_positions') {
    $id = (int) ($_POST['id'] ?? 0);
    $ids = array_values(array_unique(array_map('intval', (array) ($_POST['position_ids'] ?? []))));
    $exists = $pdo->prepare('SELECT COUNT(*) FROM elections WHERE id = ?');
    $exists->execute([$id]);
    if (!(int) $exists->fetchColumn()) jsonResponse(['success' => false, 'message' => 'Election not found.'], 404);

    // A position that already has candidates in this election cannot be unassigned.
    $used = $pdo->prepare('SELECT DISTINCT c.position_id, p.name FROM candidates c JOIN positions p ON p.id = c.position_id WHERE c.election_id = ?');
    $used->execute([$id]);
    foreach ($used->fetchAll() as $u) {
        if (!in_array((int) $u['position_id'], $ids, true)) {
            jsonResponse(['success' => false, 'message' => "\"{$u['name']}\" already has candidates in this election and cannot be removed."], 422);
        }
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM election_positions WHERE election_id = ?')->execute([$id]);
        $ins = $pdo->prepare("INSERT INTO election_positions (election_id, position_id) SELECT ?, id FROM positions WHERE id = ? AND status = 'Active'");
        foreach ($ids as $pid) $ins->execute([$id, $pid]);
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'Could not save positions.'], 500);
    }
    logActivity($pdo, currentUserId(), 'Election Positions Assigned', "Election #{$id}: " . count($ids) . ' positions');
    jsonResponse(['success' => true, 'message' => 'Positions assigned to the election.']);
}

if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT election_name FROM elections WHERE id = ?');
    $stmt->execute([$id]);
    $e = $stmt->fetch();
    if (!$e) jsonResponse(['success' => false, 'message' => 'Election not found.'], 404);
    $running = $pdo->prepare("SELECT status FROM elections WHERE id = ?");
    $running->execute([$id]);
    if ($running->fetchColumn() === 'Active') {
        jsonResponse(['success' => false, 'message' => 'This election is currently active. Close it first, then delete it.'], 422);
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM elections WHERE id = ?')->execute([$id]);
        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack();
        error_log('Election delete failed: ' . $ex->getMessage());
        jsonResponse(['success' => false, 'message' => 'Could not delete election.'], 500);
    }
    logActivity($pdo, currentUserId(), 'Election Deleted', $e['election_name']);
    jsonResponse(['success' => true, 'message' => 'Election deleted.']);
}

jsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
