<?php
/**
 * Send SMS (Social Affairs Officer and Chairperson): one notice to all students, to chosen
 * faculties and / or batches, or to chosen candidates of the current election.
 * Placeholders such as {first_name} are filled in per student ({position}: candidates only).
 * A broadcast stores its recipients with their final text and is sent in small chunks by the
 * page (action send_chunk), so a long list never hits a PHP timeout and can be resumed.
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireStaff();

const BC_MAX_CHARS = 459;   // 3 SMS parts
const BC_CHUNK = 10;        // SMS per request
const BC_PERSONAL = ['{student_name}', '{first_name}', '{student_id}', '{position}'];

/** GSM-7 text: 160 chars in one SMS, 153 per part; anything else (Unicode): 70 / 67. */
function smsParts(string $text): array
{
    $gsm = (bool) preg_match('/^[A-Za-z0-9 \r\n@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ!"#¤%&\'()*+,\-.\/:;<=>?¡ÄÖÑÜ§¿äöñüà^{}\\\\\[~\]|€]*$/u', $text);
    $len = mb_strlen($text);
    if ($gsm) $len += preg_match_all('/[\^{}\\\\\[~\]|€]/u', $text);   // these count double
    $one = $gsm ? 160 : 70; $multi = $gsm ? 153 : 67;
    return ['chars' => $len, 'parts' => $len <= $one ? 1 : (int) ceil($len / $multi), 'encoding' => $gsm ? 'GSM' : 'Unicode', 'per' => $one];
}

/** The chosen audience from the request: [where SQL, params, label, candidate ids] or an error string. */
function bcAudience(PDO $pdo): array|string
{
    // One student, by Student ID.
    if (isset($_POST['student_code'])) {
        $code = strtoupper(trim((string) $_POST['student_code']));
        if ($code === '') return 'Geli Student ID-ga ardayga.';
        $q = $pdo->prepare('SELECT student_id, student_name FROM students WHERE student_id = ? LIMIT 1');
        $q->execute([$code]);
        $st = $q->fetch();
        if (!$st) return 'Arday Student ID-gan leh lama helin.';
        return [' AND s.student_id = ?', [$st['student_id']], mb_substr('Arday: ' . $st['student_name'] . ' (' . $st['student_id'] . ')', 0, 255), []];
    }
    if (isset($_POST['candidates']) || !empty($_POST['candidates_mode'])) {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['candidates'] ?? [])))));
        if (!$ids) return 'Dooro ugu yaraan hal musharax.';
        $in = implode(',', array_fill(0, count($ids), '?'));
        $q = $pdo->prepare("SELECT COUNT(*), COUNT(DISTINCT position) FROM candidates WHERE id IN ($in) AND status = 'Active'");
        $q->execute($ids);
        [$n, $nPos] = $q->fetch(PDO::FETCH_NUM);
        if (!(int) $n) return 'Musharaxiinta aad dooratay lama helin.';
        $label = 'Musharaxiinta (' . (int) $n . ')';
        if ((int) $nPos === 1) {
            $p = $pdo->prepare("SELECT position FROM candidates WHERE id IN ($in) LIMIT 1"); $p->execute($ids);
            $label = 'Musharaxiinta ' . $p->fetchColumn() . ' (' . (int) $n . ')';
        }
        return [" AND s.id IN (SELECT student_id FROM candidates WHERE id IN ($in) AND status = 'Active')", $ids, mb_substr($label, 0, 255), $ids];
    }
    // Students who have not voted yet in the current election (all, or within faculties / batches).
    if (!empty($_POST['notvoted'])) {
        $el = getCurrentElection($pdo);
        if (!$el) return 'Doorasho hadda ma jirto.';
        if (in_array($el['status'], ['Closed', 'Cancelled'], true) || date('Y-m-d H:i:s') >= electionEndAt($el)) {
            return 'Doorashada "' . $el['election_name'] . '" waa xirantahay, codeyn looma diri karo.';
        }
        $ballot = electionBallotSize($pdo, (int) $el['id']);
        if (!$ballot) return 'Doorashada "' . $el['election_name'] . '" weli musharax firfircoon kuma jiro.';
        $scope = !empty($_POST['all']) ? ['', [], ['Dhammaan']] : bcScope($pdo);
        if (is_string($scope)) return $scope;
        [$where, $params, $labels] = $scope;
        if (!empty($_POST['include_partial'])) {   // also those who voted in some positions but not all
            $where .= ' AND (SELECT COUNT(*) FROM votes v WHERE v.student_id = s.id AND v.election_id = ?) < ?';
            array_push($params, (int) $el['id'], $ballot);
        } else {
            $where .= ' AND NOT EXISTS (SELECT 1 FROM votes v WHERE v.student_id = s.id AND v.election_id = ?)';
            $params[] = (int) $el['id'];
        }
        if (!empty($_POST['present_only'])) {      // only those who can vote today (latest attendance of today is Present)
            $where .= " AND (SELECT a.status FROM attendance a WHERE a.student_id = s.id AND a.attendance_date = CURDATE() ORDER BY a.id DESC LIMIT 1) = 'Present'";
        }
        $label = 'Aan codeyn: ' . implode(', ', $labels) . (!empty($_POST['present_only']) ? ' (Present maanta)' : '');
        return [$where, $params, mb_substr($label, 0, 255), []];
    }
    if (!empty($_POST['all'])) return ['', [], 'Dhammaan ardayda', []];
    $scope = bcScope($pdo);
    if (is_string($scope)) return $scope;
    return [$scope[0], $scope[1], mb_substr(implode(', ', $scope[2]), 0, 255), []];
}

/** Chosen faculties and / or batches: [where SQL, params, labels[]] or an error string. */
function bcScope(PDO $pdo): array|string
{
    $fac = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['faculties'] ?? [])))));
    $bat = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['batches'] ?? [])))));
    if (!$fac && !$bat) return 'Dooro cidda loo dirayo (dhammaan ardayda, kulliyad ama batch).';
    $or = []; $params = []; $labels = [];
    if ($fac) {
        $in = implode(',', array_fill(0, count($fac), '?'));
        $or[] = "s.class_id IN ($in)"; array_push($params, ...$fac);
        $q = $pdo->prepare("SELECT code FROM classes WHERE id IN ($in) ORDER BY code"); $q->execute($fac);
        $labels = array_merge($labels, $q->fetchAll(PDO::FETCH_COLUMN));
    }
    if ($bat) {
        $in = implode(',', array_fill(0, count($bat), '?'));
        $or[] = "s.batch_id IN ($in)"; array_push($params, ...$bat);
        $q = $pdo->prepare("SELECT CONCAT(c.code, ' ', b.name) FROM batches b JOIN classes c ON c.id = b.class_id WHERE b.id IN ($in) ORDER BY c.code, b.batch_number");
        $q->execute($bat);
        $labels = array_merge($labels, $q->fetchAll(PDO::FETCH_COLUMN));
    }
    return [' AND (' . implode(' OR ', $or) . ')', $params, $labels];
}

/**
 * The messages to send: one per telephone number, or one per student when the text names
 * the student. Returns [rows[phone, names, text], students, noPhone].
 */
function bcBuild(PDO $pdo, string $where, array $params, string $message, array $candidateIds = []): array
{
    // {position}: the chosen candidates' position (empty for an audience of students).
    $pos = "''"; $posParams = [];
    if ($candidateIds) {
        $pos = "(SELECT GROUP_CONCAT(cd.position SEPARATOR ', ') FROM candidates cd WHERE cd.student_id = s.id AND cd.id IN ("
             . implode(',', array_fill(0, count($candidateIds), '?')) . '))';
        $posParams = $candidateIds;
    }
    $st = $pdo->prepare("SELECT s.student_id, s.student_name, c.code AS faculty, u.phone, $pos AS position
                         FROM students s JOIN users u ON u.id = s.user_id JOIN classes c ON c.id = s.class_id
                         WHERE s.status = 'Active' AND u.status = 'Active' $where ORDER BY c.code, s.student_name");
    $st->execute(array_merge($posParams, $params));
    $personal = false;
    foreach (BC_PERSONAL as $p) if (str_contains($message, $p)) $personal = true;
    $date = date('d/m/Y');
    $rows = []; $students = 0; $noPhone = 0;
    foreach ($st as $r) {
        $students++;
        $phone = normalizePhone($r['phone']);
        if (!$phone) { $noPhone++; continue; }
        $text = strtr($message, [
            '{student_name}' => $r['student_name'],
            '{first_name}' => strtok($r['student_name'], ' '),
            '{student_id}' => $r['student_id'],
            '{faculty}' => $r['faculty'],
            '{position}' => (string) $r['position'],
            '{date}' => $date,
        ]);
        $key = $personal ? $phone . '|' . $r['student_id'] : $phone;
        if (isset($rows[$key])) { $rows[$key]['names'][] = $r['student_name']; continue; }
        $rows[$key] = ['phone' => $phone, 'names' => [$r['student_name']], 'text' => mb_substr($text, 0, 480)];
    }
    return [array_values($rows), $students, $noPhone];
}

function bcRow(PDO $pdo, int $id): ?array
{
    $s = $pdo->prepare('SELECT b.*, u.full_name AS sender, u.username AS sender_user FROM sms_broadcasts b LEFT JOIN users u ON u.id = b.created_by WHERE b.id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function bcProgress(array $b): array
{
    return ['id' => (int) $b['id'], 'status' => $b['status'], 'total' => (int) $b['total'], 'sent' => (int) $b['sent'],
            'failed' => (int) $b['failed'], 'done' => (int) $b['sent'] + (int) $b['failed'], 'label' => $b['target_label']];
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// ---------- GET ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'list') {
        $rows = $pdo->query("SELECT b.id, b.target_label, b.message, b.total, b.sent, b.failed, b.skipped, b.status, b.created_at, b.finished_at,
                                    COALESCE(s.student_name, u.full_name, u.username) AS sender
                             FROM sms_broadcasts b LEFT JOIN users u ON u.id = b.created_by LEFT JOIN students s ON s.user_id = u.id
                             ORDER BY b.id DESC LIMIT 200")->fetchAll();
        jsonResponse(['success' => true, 'data' => $rows]);
    }
    if ($action === 'detail') {
        $b = bcRow($pdo, (int) ($_GET['id'] ?? 0));
        if (!$b) jsonResponse(['success' => false, 'message' => 'Lama helin.'], 404);
        $r = $pdo->prepare("SELECT phone, student_names, text, status, error, sent_at FROM sms_broadcast_recipients WHERE broadcast_id = ?
                            ORDER BY FIELD(status, 'Failed', 'Pending', 'Sent', 'Test'), id");
        $r->execute([$b['id']]);
        $rows = array_map(fn($x) => $x + ['phone_fmt' => formatPhone($x['phone'])], $r->fetchAll());
        jsonResponse(['success' => true, 'broadcast' => $b, 'recipients' => $rows]);
    }
    if ($action === 'balance') {   // SMS left in the Hormuud package (free to check)
        session_write_close();
        if (smsMode() !== 'hormuud') jsonResponse(['success' => true, 'mode' => smsMode(), 'balance' => null]);
        $bal = hormuudBalance($pdo);
        if ($bal === null) jsonResponse(['success' => false, 'mode' => 'hormuud', 'message' => 'Lama heli karo tirada SMS-ka: ' . smsLastError()]);
        jsonResponse(['success' => true, 'mode' => 'hormuud', 'balance' => $bal, 'checked_at' => date('H:i')]);
    }
    if ($action === 'find_student') {   // "Hal arday": look a student up by Student ID (exact first, else up to 6 that start with it)
        $q = strtoupper(trim((string) ($_GET['q'] ?? '')));
        if (mb_strlen($q) < 2) jsonResponse(['success' => true, 'data' => []]);
        $sql = "SELECT s.student_id, s.student_name, s.status, c.code AS faculty, b.name AS batch, u.phone
                FROM students s JOIN classes c ON c.id = s.class_id LEFT JOIN batches b ON b.id = s.batch_id LEFT JOIN users u ON u.id = s.user_id ";
        $st = $pdo->prepare($sql . 'WHERE s.student_id = ? LIMIT 1');
        $st->execute([$q]);
        $rows = $st->fetchAll();
        if (!$rows) {
            $st = $pdo->prepare($sql . "WHERE s.student_id LIKE ? ORDER BY s.student_id LIMIT 6");
            $st->execute([str_replace(['%', '_'], ['\%', '\_'], $q) . '%']);
            $rows = $st->fetchAll();
        }
        $rows = array_map(function ($r) {
            $ph = normalizePhone((string) $r['phone']);
            return ['student_id' => $r['student_id'], 'name' => $r['student_name'], 'faculty' => $r['faculty'], 'batch' => $r['batch'] ?: '',
                    'active' => $r['status'] === 'Active', 'phone' => $ph ? formatPhone($ph) : ''];
        }, $rows);
        jsonResponse(['success' => true, 'data' => $rows]);
    }
    if ($action === 'active') {   // a broadcast still sending (e.g. after a page reload)
        $b = $pdo->query("SELECT * FROM sms_broadcasts WHERE status = 'Sending' ORDER BY id DESC LIMIT 1")->fetch();
        jsonResponse(['success' => true, 'progress' => $b ? bcProgress($b) : null]);
    }
    jsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
requireCsrf();

// ---------- How many students the chosen audience holds (no message needed, sends nothing) ----------
if ($action === 'count') {
    $a = bcAudience($pdo);
    if (is_string($a)) jsonResponse(['success' => false, 'message' => $a], 422);
    $st = $pdo->prepare("SELECT u.phone FROM students s JOIN users u ON u.id = s.user_id
                         WHERE s.status = 'Active' AND u.status = 'Active' {$a[0]}");
    $st->execute($a[1]);
    $n = 0; $withPhone = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $p) { $n++; if (normalizePhone((string) $p)) $withPhone++; }
    jsonResponse(['success' => true, 'label' => $a[2], 'students' => $n, 'with_phone' => $withPhone]);
}

// ---------- Check it (costs nothing) / send it ----------
if ($action === 'preview' || $action === 'create' || $action === 'test_send') {
    $message = trim(preg_replace("/\r\n?/", "\n", (string) ($_POST['message'] ?? '')));
    if ($message === '') jsonResponse(['success' => false, 'message' => 'Qor fariinta.'], 422);
    if (mb_strlen($message) > BC_MAX_CHARS) jsonResponse(['success' => false, 'message' => 'Fariintu waa inaanay ka badnaan ' . BC_MAX_CHARS . ' xaraf.'], 422);
    $a = bcAudience($pdo);
    if (is_string($a)) jsonResponse(['success' => false, 'message' => $a], 422);
    [$rows, $students, $noPhone] = bcBuild($pdo, $a[0], $a[1], $message, $a[3]);
    if (!$rows) jsonResponse(['success' => false, 'message' => $a[3] ? 'Musharax lambar telephone leh lagama helin kuwa aad dooratay.' : 'Arday lambar telephone leh lagama helin cidda aad dooratay.'], 422);

    // One test SMS to a number of the sender's own. It carries SAMPLE details (Axmed Maxamed Cali), never a
    // real student's name or Student ID, so no one's data reaches the tester's phone.
    if ($action === 'test_send') {
        $to = normalizePhone($_POST['phone'] ?? '');
        if (!$to) jsonResponse(['success' => false, 'message' => 'Geli lambar telephone sax ah.'], 422);
        $sample = mb_substr(strtr($message, [
            '{student_name}' => 'Axmed Maxamed Cali',
            '{first_name}' => 'Axmed',
            '{student_id}' => 'B00000000',
            '{faculty}' => 'SC',
            '{position}' => 'Guddoomiye',
            '{date}' => date('d/m/Y'),
        ]), 0, 480);
        if (!sendSms($pdo, $to, $sample)) jsonResponse(['success' => false, 'message' => 'Lama diri karo: ' . smsLastError()], 422);
        logActivity($pdo, currentUserId(), 'Send SMS test', $to);
        jsonResponse(['success' => true, 'message' => smsMode() === 'test'
            ? 'Test mode: fariinta waxaa lagu kaydiyay SMS Outbox (SMS dhab ah lama dirin).'
            : 'Fariin tijaabo ah ayaa loo diray ' . formatPhone($to) . '.']);
    }

    $sms = 0; $phones = [];
    foreach ($rows as $r) { $sms += smsParts($r['text'])['parts']; $phones[$r['phone']] = true; }

    if ($action === 'preview') {
        $samples = array_map(fn($r) => ['phone' => formatPhone($r['phone']), 'names' => implode(', ', $r['names']), 'text' => $r['text']] + smsParts($r['text']),
                             array_slice($rows, 0, 3));
        jsonResponse(['success' => true, 'label' => $a[2], 'students' => $students, 'recipients' => count($rows), 'phones' => count($phones),
                      'no_phone' => $noPhone, 'sms' => $sms, 'samples' => $samples, 'mode' => smsMode()]);
    }

    // Every send needs the SMS password (General Settings); 5 wrong tries lock it for 15 minutes.
    {
        $lock = $_SESSION['sms_pin_lock'] ?? ['n' => 0, 'until' => 0];
        if ($lock['until'] > time()) {
            jsonResponse(['success' => false, 'message' => 'Password khaldan ayaa marar badan la galiyay. Isku day ' . (int) ceil(($lock['until'] - time()) / 60) . ' daqiiqo kadib.'], 429);
        }
        if (!smsAllPinOk($pdo, trim((string) ($_POST['send_pin'] ?? '')))) {
            $lock['n']++;
            if ($lock['n'] >= 5) $lock = ['n' => 0, 'until' => time() + 15 * 60];
            $_SESSION['sms_pin_lock'] = $lock;
            logActivity($pdo, currentUserId(), 'Send SMS wrong password', $a[2]);
            jsonResponse(['success' => false, 'pin' => true, 'message' => 'Password-ka dirista SMS-ka waa khalad.'], 422);
        }
        unset($_SESSION['sms_pin_lock']);
    }

    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO sms_broadcasts (target_label, message, total, skipped, created_by) VALUES (?, ?, ?, ?, ?)')
        ->execute([$a[2], $message, count($rows), $noPhone, currentUserId()]);
    $id = (int) $pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO sms_broadcast_recipients (broadcast_id, phone, student_names, text) VALUES (?, ?, ?, ?)');
    foreach ($rows as $r) $ins->execute([$id, $r['phone'], mb_substr(implode(', ', $r['names']), 0, 255), $r['text']]);
    $pdo->commit();
    logActivity($pdo, currentUserId(), 'Send SMS', $a[2] . ': ' . count($rows) . ' messages');
    jsonResponse(['success' => true, 'progress' => bcProgress(bcRow($pdo, $id))]);
}

$id = (int) ($_POST['id'] ?? 0);
$b = $id ? bcRow($pdo, $id) : null;
if (!$b) jsonResponse(['success' => false, 'message' => 'Fariintan lama helin.'], 404);

// ---------- Send the next few ----------
if ($action === 'send_chunk') {
    session_write_close();              // do not block the user's other pages while sending
    @set_time_limit(120);
    if ($b['status'] !== 'Sending') jsonResponse(['success' => true, 'progress' => bcProgress($b)]);
    // One sender at a time per broadcast (e.g. the page open in two tabs).
    $lock = 'snugm_bc_' . $id;
    if (!(int) $pdo->query('SELECT GET_LOCK(' . $pdo->quote($lock) . ', 0)')->fetchColumn()) {
        jsonResponse(['success' => true, 'busy' => true, 'progress' => bcProgress($b)]);
    }
    try {
        $rows = $pdo->prepare("SELECT id, phone, text FROM sms_broadcast_recipients WHERE broadcast_id = ? AND status = 'Pending' ORDER BY id LIMIT " . BC_CHUNK);
        $rows->execute([$id]);
        $upd = $pdo->prepare('UPDATE sms_broadcast_recipients SET status = ?, error = ?, sent_at = NOW() WHERE id = ?');
        $now = $pdo->prepare('SELECT status FROM sms_broadcasts WHERE id = ?');
        foreach ($rows->fetchAll() as $r) {
            $now->execute([$id]);
            if ($now->fetchColumn() !== 'Sending') break;          // stopped meanwhile
            $ok = sendSms($pdo, $r['phone'], $r['text']);
            $upd->execute([$ok ? (smsMode() === 'test' ? 'Test' : 'Sent') : 'Failed', $ok ? null : mb_substr(smsLastError(), 0, 255), $r['id']]);
            $pdo->prepare('UPDATE sms_broadcasts SET ' . ($ok ? 'sent = sent + 1' : 'failed = failed + 1') . ' WHERE id = ?')->execute([$id]);
        }
        $left = $pdo->prepare("SELECT COUNT(*) FROM sms_broadcast_recipients WHERE broadcast_id = ? AND status = 'Pending'");
        $left->execute([$id]);
        if ((int) $left->fetchColumn() === 0) {
            $pdo->prepare("UPDATE sms_broadcasts SET status = 'Done', finished_at = NOW() WHERE id = ? AND status = 'Sending'")->execute([$id]);
        }
    } finally {
        $pdo->query('SELECT RELEASE_LOCK(' . $pdo->quote($lock) . ')');
    }
    jsonResponse(['success' => true, 'progress' => bcProgress(bcRow($pdo, $id))]);
}

if ($action === 'stop') {
    $pdo->prepare("UPDATE sms_broadcasts SET status = 'Stopped', finished_at = NOW() WHERE id = ? AND status = 'Sending'")->execute([$id]);
    jsonResponse(['success' => true, 'message' => 'Dirista waa la joojiyay.', 'progress' => bcProgress(bcRow($pdo, $id))]);
}

// Continue a stopped one, or send the failed ones again.
if ($action === 'resume' || $action === 'retry_failed') {
    if ($action === 'retry_failed') {
        $n = $pdo->prepare("UPDATE sms_broadcast_recipients SET status = 'Pending', error = NULL WHERE broadcast_id = ? AND status = 'Failed'");
        $n->execute([$id]);
        $pdo->prepare('UPDATE sms_broadcasts SET failed = GREATEST(CAST(failed AS SIGNED) - ?, 0) WHERE id = ?')->execute([$n->rowCount(), $id]);
    }
    $left = $pdo->prepare("SELECT COUNT(*) FROM sms_broadcast_recipients WHERE broadcast_id = ? AND status = 'Pending'");
    $left->execute([$id]);
    if ((int) $left->fetchColumn() === 0) jsonResponse(['success' => false, 'message' => 'Wax la diro oo haray ma jiro.'], 422);
    $pdo->prepare("UPDATE sms_broadcasts SET status = 'Sending', finished_at = NULL WHERE id = ?")->execute([$id]);
    jsonResponse(['success' => true, 'progress' => bcProgress(bcRow($pdo, $id))]);
}

jsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
