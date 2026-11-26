<?php
/**
 * Positions API (Student Union President, Vice President, ...). Admin only.
 * GET  ?action=list  -> {data:[...]}
 * POST action=create|update|toggle|delete
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireStaff();

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

if ($action === 'list' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query(
        "SELECT p.*, (SELECT COUNT(*) FROM candidates cd WHERE cd.position_id = p.id) AS candidate_count
         FROM positions p ORDER BY p.priority, p.name"
    )->fetchAll();
    jsonResponse(['data' => $rows]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}
requireCsrf();

if ($action === 'create' || $action === 'update') {
    $id = (int) ($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

    if ($name === '' || mb_strlen($name) > 100) {
        jsonResponse(['success' => false, 'message' => 'Position name is required (max 100 characters).'], 422);
    }
    $yq = $pdo->prepare('SELECT academic_year FROM positions WHERE id = ?');
    $yq->execute([$id]);
    $year = $id > 0 ? ($yq->fetchColumn() ?: academicYearFor()) : academicYearFor();
    $pq = $pdo->prepare('SELECT COUNT(*) FROM positions WHERE name = ? AND academic_year = ? AND id != ?');
    $pq->execute([$name, $year, $id]);
    if ((int) $pq->fetchColumn() > 0) fieldErrors(['name' => 'This Position name is already in use for this academic year.']);

    try {
        if ($id > 0) {
            // Position ID and Academic Year are system-managed and never edited.
            $pdo->prepare('UPDATE positions SET name=?, status=? WHERE id=?')->execute([$name, $status, $id]);
            logActivity($pdo, currentUserId(), 'Position Updated', $name);
            jsonResponse(['success' => true, 'message' => 'Position updated successfully.']);
        } else {
            $academicYear = academicYearFor();
            $positionId = generateUniqueCode($pdo, 'positions', 'position_id', 'SNUGM-POS-' . academicYearShort($academicYear));
            $priority = (int) $pdo->query('SELECT COALESCE(MAX(priority), 0) + 1 FROM positions')->fetchColumn();
            $pdo->prepare('INSERT INTO positions (position_id, name, academic_year, priority, status) VALUES (?,?,?,?,?)')
                ->execute([$positionId, $name, $academicYear, $priority, $status]);
            logActivity($pdo, currentUserId(), 'Position Created', "{$name} ({$positionId})");
            jsonResponse(['success' => true, 'message' => "Position added successfully. Position ID: {$positionId}"]);
        }
    } catch (PDOException $e) {
        $msg = (int) $e->getCode() === 23000 ? 'This position already exists for the academic year.' : 'Could not save position.';
        jsonResponse(['success' => false, 'message' => $msg], 422);
    }
}


if ($action === 'toggle') {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT status, name FROM positions WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) jsonResponse(['success' => false, 'message' => 'Position not found.'], 404);
    $newStatus = $row['status'] === 'Active' ? 'Inactive' : 'Active';
    $pdo->prepare('UPDATE positions SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
    logActivity($pdo, currentUserId(), 'Position Status Changed', "{$row['name']} -> {$newStatus}");
    jsonResponse(['success' => true, 'message' => "Position marked as {$newStatus}."]);
}

if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare(
        'SELECT p.name, (SELECT COUNT(*) FROM candidates c WHERE c.position_id = p.id) AS candidates,
                (SELECT COUNT(*) FROM votes v WHERE v.position_id = p.id) AS votes
         FROM positions p WHERE p.id = ?'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) jsonResponse(['success' => false, 'message' => 'Position not found.'], 404);
    if ((int) $row['candidates'] > 0 || (int) $row['votes'] > 0) {
        jsonResponse(['success' => false, 'message' => 'This position has candidates or votes and cannot be deleted. Mark it Inactive instead.'], 422);
    }
    $pdo->prepare('DELETE FROM positions WHERE id = ?')->execute([$id]);
    logActivity($pdo, currentUserId(), 'Position Deleted', $row['name']);
    jsonResponse(['success' => true, 'message' => 'Position deleted.']);
}

jsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
