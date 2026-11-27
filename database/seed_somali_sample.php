<?php
/**
 * Clean the system and load fresh SAMPLE data with Somali names.
 *
 * KEEPS: Social Affairs Officer account(s), settings, faculties, departments, semesters,
 *        positions and elections (an extra "General Secretary" position is added).
 * DELETES: students + their login accounts, batches, candidates, votes, attendance,
 *          attendance takers, chairpersons, OTP codes, remember-me tokens.
 *
 * Run from the command line only (it is blocked in the browser):
 *     C:\xampp\php\php.exe database\seed_somali_sample.php
 * All sample students log in with their Student ID and the password in SAMPLE_PASSWORD.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this script from the command line only.');
}
$_SERVER['SERVER_NAME'] = 'localhost';
require __DIR__ . '/../config/config.php';

const SAMPLE_PASSWORD = 'Student@123';

$adminId = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
$election = $pdo->query("SELECT * FROM elections ORDER BY (status = 'Active') DESC, id DESC LIMIT 1")->fetch();
if (!$adminId || !$election) exit("Need at least one Social Affairs Officer account and one election.\n");

// ---------------------------------------------------------------- 1. clean
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['votes', 'attendance', 'candidates', 'attendance_taker_scopes', 'attendance_takers', 'chairpersons', 'password_resets', 'remember_tokens', 'students', 'batches'] as $t) {
    $pdo->exec("DELETE FROM `{$t}`");
    $pdo->exec("ALTER TABLE `{$t}` AUTO_INCREMENT = 1");
}
$pdo->exec("DELETE FROM users WHERE role = 'student'");
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
echo "Cleaned old students, accounts, batches, candidates, votes, attendance, takers and chairpersons.\n";

// ---------------------------------------------------------------- 2. batches
$sem = fn(string $name) => (int) $pdo->query('SELECT id FROM semesters WHERE name = ' . $pdo->quote($name))->fetchColumn();
$dept = fn(string $code) => $pdo->query('SELECT cs.class_id, s.id AS section_id FROM sections s JOIN class_sections cs ON cs.section_id = s.id WHERE s.code = ' . $pdo->quote($code))->fetch();

$batchDefs = [
    // number, name,        department code, semester
    [1, 'Batch 2023', 'FCIT01', 'Semester 7'],   // Computer Science
    [2, 'Batch 2024', 'FEM01',  'Semester 5'],   // Business Administration
    [3, 'Batch 2025', 'FHS01',  'Semester 3'],   // Nursing & Midwifery
    [4, 'Batch 2024', 'FLAW01', 'Semester 5'],   // Law
];
$batches = [];
$insBatch = $pdo->prepare("INSERT INTO batches (class_id, section_id, semester_id, batch_number, name, code, status) VALUES (?, ?, ?, ?, ?, ?, 'Active')");
foreach ($batchDefs as [$no, $name, $code, $semName]) {
    $d = $dept($code);
    $insBatch->execute([$d['class_id'], $d['section_id'], $sem($semName), $no, $name, 'B' . $no]);
    $batches[$code] = ['id' => (int) $pdo->lastInsertId(), 'class_id' => (int) $d['class_id'], 'section_id' => (int) $d['section_id'], 'semester_id' => $sem($semName)];
}
echo "Added 4 batches.\n";

// ---------------------------------------------------------------- 3. students (+ activated login accounts)
$people = [
    'FCIT01' => [['Ahmed Abdullahi Farah', 'Male'], ['Hodan Mohamed Ali', 'Female'], ['Abdirahman Hassan Nur', 'Male'], ['Fartun Abdi Warsame', 'Female'], ['Mohamed Osman Jama', 'Male'], ['Sahra Ahmed Yusuf', 'Female']],
    'FEM01'  => [['Abdiqani Ali Hirsi', 'Male'], ['Ifrah Mohamud Aden', 'Female'], ['Yasin Abdikarim Guled', 'Male'], ['Nimco Hassan Ismail', 'Female'], ['Liban Ahmed Dirie', 'Male'], ['Khadra Omar Elmi', 'Female']],
    'FHS01'  => [['Hamdi Abdirashid Muse', 'Female'], ['Mukhtar Yusuf Abdi', 'Male'], ['Ayaan Mohamed Sheikh', 'Female'], ['Sharmarke Ali Samatar', 'Male'], ['Deeqa Abdullahi Ibrahim', 'Female'], ['Bashir Hassan Gedi', 'Male']],
    'FLAW01' => [['Zakariye Mohamed Abdi', 'Male'], ['Hibaaq Ahmed Jimale', 'Female'], ['Abdiwali Farah Ismail', 'Male'], ['Najma Osman Hussein', 'Female'], ['Guled Abdirizak Omar', 'Male'], ['Ubah Abdi Mohamed', 'Female']],
];
$hash = password_hash(SAMPLE_PASSWORD, PASSWORD_DEFAULT);
$voterPrefix = getSetting($pdo, 'voter_id_prefix', 'SNU26');
$insUser = $pdo->prepare("INSERT INTO users (username, phone, password, role, status, must_change_password, activated_at) VALUES (?, ?, ?, 'student', 'Active', 0, NOW())");
$insStu = $pdo->prepare("INSERT INTO students (voter_id, student_id, student_name, gender, class_id, section_id, batch_id, status, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, 'Active', ?)");
$students = [];   // name => row
$n = 0;
foreach ($people as $code => $list) {
    $b = $batches[$code];
    foreach ($list as [$name, $gender]) {
        $n++;
        $sid = sprintf('SNU2026%03d', $n);
        // Sample Hormuud numbers (test mode only): odd students 61 50000xx, even students 77 50000xx.
        $phone = ($n % 2 ? '61' : '77') . '50000' . sprintf('%02d', $n);
        $insUser->execute([$sid, $phone, $hash]);
        $uid = (int) $pdo->lastInsertId();
        $voterId = generateUniqueCode($pdo, 'students', 'voter_id', $voterPrefix, 50, 6);
        $insStu->execute([$voterId, $sid, $name, $gender, $b['class_id'], $b['section_id'], $b['id'], $uid]);
        $students[$name] = ['id' => (int) $pdo->lastInsertId(), 'student_id' => $sid, 'name' => $name, 'gender' => $gender, 'class_id' => $b['class_id'], 'section_id' => $b['section_id'], 'batch_id' => $b['id'], 'semester_id' => $b['semester_id'], 'user_id' => $uid];
    }
}
echo "Added {$n} students (all activated, password " . SAMPLE_PASSWORD . ").\n";

// ---------------------------------------------------------------- 4. positions on the election
$posId = fn(string $name) => (int) $pdo->query('SELECT id FROM positions WHERE name = ' . $pdo->quote($name) . ' ORDER BY id DESC LIMIT 1')->fetchColumn();
if (!$posId('General Secretary')) {
    $year = $election['academic_year'] ?: academicYearFor();
    $pid = generateUniqueCode($pdo, 'positions', 'position_id', 'SNUGM-POS-' . academicYearShort($year));
    $prio = (int) $pdo->query('SELECT COALESCE(MAX(priority), 0) + 1 FROM positions')->fetchColumn();
    $pdo->prepare("INSERT INTO positions (position_id, name, academic_year, priority, status) VALUES (?, 'General Secretary', ?, ?, 'Active')")->execute([$pid, $year, $prio]);
}
$link = $pdo->prepare('INSERT IGNORE INTO election_positions (election_id, position_id) VALUES (?, ?)');
foreach (['Student Union President', 'Vice President', 'General Secretary'] as $p) {
    $pdo->prepare("UPDATE positions SET status = 'Active' WHERE id = ?")->execute([$posId($p)]);
    $link->execute([$election['id'], $posId($p)]);
}

// ---------------------------------------------------------------- 5. candidates
$cands = [
    ['Abdirahman Hassan Nur',  'Student Union President', 'A transparent student union, better study rooms and a stronger voice for every faculty.'],
    ['Ifrah Mohamud Aden',     'Student Union President', 'Scholarship guidance, career fairs and support for female students.'],
    ['Zakariye Mohamed Abdi',  'Student Union President', 'Fair rules, open budgets and regular meetings between students and the administration.'],
    ['Hodan Mohamed Ali',      'Vice President',          'Digital services for students: online notices, e-library access and Wi-Fi on campus.'],
    ['Mukhtar Yusuf Abdi',     'Vice President',          'Health awareness days, first-aid training and clean campus facilities.'],
    ['Liban Ahmed Dirie',      'General Secretary',       'Clear communication: monthly reports and quick answers to student requests.'],
    ['Najma Osman Hussein',    'General Secretary',       'Organised records, student clubs support and a yearly student conference.'],
];
$candPrefix = getSetting($pdo, 'candidate_id_prefix', 'SNUC26');
$insCand = $pdo->prepare("INSERT INTO candidates (candidate_id, student_id, election_id, position_id, position, candidate_name, gender, class_id, section_id, photo, candidate_profile, platform, status)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, 'Active')");
foreach ($cands as [$name, $pos, $platform]) {
    $s = $students[$name];
    $insCand->execute([generateUniqueCode($pdo, 'candidates', 'candidate_id', $candPrefix), $s['id'], $election['id'], $posId($pos), $pos, $name, $s['gender'],
        $s['class_id'], $s['section_id'], defaultCandidateProfile($s['gender']), $platform]);
}
echo "Added " . count($cands) . " candidates (3 positions).\n";

// ---------------------------------------------------------------- 6. chairpersons (2) and attendance takers (3)
foreach (['Mohamed Osman Jama', 'Deeqa Abdullahi Ibrahim'] as $name) {
    $pdo->prepare("INSERT INTO chairpersons (chair_code, student_id, status, created_by) VALUES (?, ?, 'Active', ?)")
        ->execute([generateChairCode($pdo), $students[$name]['id'], $adminId]);
}
$takers = [
    'Sahra Ahmed Yusuf'     => ['FCIT01', 'FCIT02'],
    'Yasin Abdikarim Guled' => ['FEM01', 'FEM02', 'FEM03'],
    'Hamdi Abdirashid Muse' => ['FHS01', 'FHS02', 'FLAW01', 'FLAW02'],
];
$scope = $pdo->prepare('INSERT INTO attendance_taker_scopes (taker_id, class_id, section_id) VALUES (?, ?, ?)');
foreach ($takers as $name => $codes) {
    $pdo->prepare("INSERT INTO attendance_takers (taker_code, student_id, status, created_by) VALUES (?, ?, 'Active', ?)")
        ->execute([generateTakerCode($pdo), $students[$name]['id'], $adminId]);
    $tid = (int) $pdo->lastInsertId();
    foreach ($codes as $c) { $d = $dept($c); $scope->execute([$tid, $d['class_id'], $d['section_id']]); }
}
echo "Added 2 chairpersons and 3 attendance takers.\n";

// ---------------------------------------------------------------- 7. today's attendance (so the samples can vote)
$absent = ['Khadra Omar Elmi', 'Bashir Hassan Gedi', 'Ubah Abdi Mohamed'];
$att = $pdo->prepare('INSERT INTO attendance (student_id, marked_by, class_id, section_id, batch_id, semester_id, attendance_date, status) VALUES (?, ?, ?, ?, ?, ?, CURDATE(), ?)');
foreach ($students as $name => $s) {
    $att->execute([$s['id'], $adminId, $s['class_id'], $s['section_id'], $s['batch_id'], $s['semester_id'], in_array($name, $absent, true) ? 'Absent' : 'Present']);
}
echo "Marked today's attendance: " . (count($students) - count($absent)) . " present, " . count($absent) . " absent.\n";
echo "Election: {$election['election_name']} ({$election['status']}).\nDone.\n";
