<?php
// Run on a FRESH import:  mysql -u root < database/schema_v2.sql  then  php database/tests/test_schema_v2.php
// Rule tests for database/schema_v2.sql against the snugm_v2 test database.
$pdo = new PDO('mysql:host=localhost;dbname=snugm_v2;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
$pass = 0; $fail = 0;
function ok($pdo, $label, $sql, $params = []) { global $pass, $fail;
    try { $pdo->prepare($sql)->execute($params); echo "PASS  allowed: $label\n"; $pass++; }
    catch (PDOException $e) { echo "FAIL  should be allowed: $label -> {$e->getMessage()}\n"; $fail++; } }
function no($pdo, $label, $sql, $params = []) { global $pass, $fail;
    try { $pdo->prepare($sql)->execute($params); echo "FAIL  should be blocked: $label\n"; $fail++; }
    catch (PDOException $e) { $m = $e->errorInfo[2] ?? $e->getMessage(); echo "PASS  blocked: $label  ($m)\n"; $pass++; } }
$id = fn($sql) => (int) $pdo->query($sql)->fetchColumn();
$r = fn() => bin2hex(random_bytes(16));

// --- structure
ok($pdo, 'faculty FCIT', "INSERT INTO faculties (code,name) VALUES ('FCIT','Faculty of Computing & IT')");
ok($pdo, 'faculty FEM',  "INSERT INTO faculties (code,name) VALUES ('FEM','Faculty of Economics & Management')");
$fcit = $id("SELECT id FROM faculties WHERE code='FCIT'"); $fem = $id("SELECT id FROM faculties WHERE code='FEM'");
ok($pdo, 'department CS in FCIT', "INSERT INTO departments (faculty_id,name) VALUES (?, 'Computer Science')", [$fcit]);
ok($pdo, 'department BA in FEM',  "INSERT INTO departments (faculty_id,name) VALUES (?, 'Business Administration')", [$fem]);
$cs = $id("SELECT id FROM departments WHERE name='Computer Science'");
ok($pdo, 'batch', "INSERT INTO batches (name,intake_year) VALUES ('Batch 2026',2026)");
no($pdo, 'semester 9', "INSERT INTO semesters (number,name) VALUES (9,'Semester 9')");

// --- students & voter id
$stu = "INSERT INTO students (student_id,voter_id,student_name,telephone,faculty_id,department_id,batch_id,semester_id) VALUES (?,?,?,?,?,?,1,1)";
ok($pdo, 'student A (SNU2604821)', $stu, ['S001','SNU2604821','Ahmed Jama','0615000001',$fcit,$cs]);
ok($pdo, 'student B (SNU2671935)', $stu, ['S002','SNU2671935','Hassan Ali','0615000002',$fcit,$cs]);
no($pdo, 'duplicate voter id', $stu, ['S003','SNU2604821','X','0615000003',$fcit,$cs]);
no($pdo, 'bad voter id format (4 digits)', $stu, ['S004','SNU260482','X','0615000004',$fcit,$cs]);
no($pdo, 'department from another faculty', $stu, ['S005','SNU2611111','X','0615000005',$fem,$cs]);
no($pdo, 'change voter id', "UPDATE students SET voter_id='SNU2699999' WHERE student_id='S001'");
ok($pdo, 'change semester (voter id unchanged)', "UPDATE students SET semester_id=2 WHERE student_id='S001'");
no($pdo, 'delete student', "DELETE FROM students WHERE student_id='S002'");
$a = $id("SELECT id FROM students WHERE student_id='S001'"); $b = $id("SELECT id FROM students WHERE student_id='S002'");

// --- committee
ok($pdo, 'user chair',  "INSERT INTO users (role_id,username,password_hash,full_name) VALUES (2,'chair','x','Chair One')");
ok($pdo, 'user chair2', "INSERT INTO users (role_id,username,password_hash,full_name) VALUES (2,'chair2','x','Chair Two')");
ok($pdo, 'user fm',     "INSERT INTO users (role_id,username,password_hash,full_name) VALUES (4,'fm','x','Faculty Manager')");
$chair = $id("SELECT id FROM users WHERE username='chair'"); $chair2 = $id("SELECT id FROM users WHERE username='chair2'"); $fm = $id("SELECT id FROM users WHERE username='fm'");
ok($pdo, 'first active chairperson', "INSERT INTO committee_members (user_id,member_type) VALUES (?, 'chairperson')", [$chair]);
no($pdo, 'second active chairperson', "INSERT INTO committee_members (user_id,member_type) VALUES (?, 'chairperson')", [$chair2]);

// --- election, positions, candidate approval
ok($pdo, 'election', "INSERT INTO elections (election_code,name,academic_year,application_opens_at,application_closes_at,voting_starts_at,voting_ends_at)
    VALUES ('SNUGM-EL2601','Student Union Election 2026','2026-2027','2026-11-01','2026-11-15','2026-11-20 08:00','2026-11-20 17:00')");
no($pdo, 'election with voting before applications close', "INSERT INTO elections (election_code,name,academic_year,application_opens_at,application_closes_at,voting_starts_at,voting_ends_at)
    VALUES ('SNUGM-EL2602','Bad','2026-2027','2026-11-01','2026-11-15','2026-11-10','2026-11-20')");
$el = $id("SELECT id FROM elections WHERE election_code='SNUGM-EL2601'");
ok($pdo, 'position President', "INSERT INTO positions (election_id,name,priority) VALUES (?, 'President', 1)", [$el]);
ok($pdo, 'position Vice President', "INSERT INTO positions (election_id,name,priority) VALUES (?, 'Vice President', 2)", [$el]);
$pres = $id("SELECT id FROM positions WHERE name='President'"); $vp = $id("SELECT id FROM positions WHERE name='Vice President'");
no($pdo, 'candidate created as Approved', "INSERT INTO candidates (candidate_code,election_id,position_id,student_id,status) VALUES ('C0',?,?,?,'Approved')", [$el,$pres,$a]);
ok($pdo, 'candidate Ahmed submitted', "INSERT INTO candidates (candidate_code,election_id,position_id,student_id,status,submitted_at) VALUES ('SNUC2601',?,?,?,'Submitted',NOW())", [$el,$pres,$a]);
no($pdo, 'same student for a 2nd position', "INSERT INTO candidates (candidate_code,election_id,position_id,student_id) VALUES ('SNUC2602',?,?,?)", [$el,$vp,$a]);
$cand = $id("SELECT id FROM candidates WHERE candidate_code='SNUC2601'");
no($pdo, 'reject without reason', "UPDATE candidates SET status='Rejected' WHERE id=?", [$cand]);
no($pdo, 'approve without clearance', "UPDATE candidates SET status='Approved', final_decision_by=? WHERE id=?", [$chair,$cand]);
no($pdo, 'clear without verified transcript', "INSERT INTO faculty_clearances (candidate_id,faculty_id,decision,decided_by) VALUES (?,?, 'Cleared', ?)", [$cand,$fcit,$fm]);
ok($pdo, 'faculty clearance (transcript ok)', "INSERT INTO faculty_clearances (candidate_id,faculty_id,transcript_verified,academically_eligible,gpa,decision,decided_by,decided_at) VALUES (?,?,1,1,3.40,'Cleared',?,NOW())", [$cand,$fcit,$fm]);
no($pdo, 'approve with documents missing', "UPDATE candidates SET status='Approved', final_decision_by=? WHERE id=?", [$chair,$cand]);
foreach (['application_form','transcript','recommendation_letter','permission_letter'] as $t) {
    ok($pdo, "document $t verified", "INSERT INTO candidate_documents (candidate_id,document_type,file_path,original_name,mime_type,file_size,sha256,review_status,reviewed_by) VALUES (?,?,?,?, 'application/pdf', 1000, REPEAT('a',64), 'Verified', ?)", [$cand,$t,"store/$t.pdf","$t.pdf",$chair]);
}
no($pdo, 'approve without recording decider', "UPDATE candidates SET status='Approved' WHERE id=?", [$cand]);
ok($pdo, 'final approval by chairperson', "UPDATE candidates SET status='Approved', final_decision_by=?, final_decision_at=NOW() WHERE id=?", [$chair,$cand]);
ok($pdo, 'candidate Hassan for VP (left unapproved)', "INSERT INTO candidates (candidate_code,election_id,position_id,student_id,status) VALUES ('SNUC2603',?,?,?,'Submitted')", [$el,$vp,$b]);
$candVp = $id("SELECT id FROM candidates WHERE candidate_code='SNUC2603'");

// --- election day & voting
no($pdo, 'vote record without attendance', "INSERT INTO voting_status (election_id,student_id,positions_voted) VALUES (?,?,1)", [$el,$b]);
ok($pdo, 'attendance Present (Ahmed)', "INSERT INTO election_attendance (election_id,student_id,status) VALUES (?,?,'Present')", [$el,$a]);
no($pdo, 'vote record without verification', "INSERT INTO voting_status (election_id,student_id,positions_voted) VALUES (?,?,1)", [$el,$a]);
ok($pdo, 'identity verified (Ahmed)', "INSERT INTO voter_verifications (election_id,student_id,method,status) VALUES (?,?,'Student Card','Verified')", [$el,$a]);
ok($pdo, 'Ahmed casts ballot (participation)', "INSERT INTO voting_status (election_id,student_id,positions_voted) VALUES (?,?,1)", [$el,$a]);
$ballot = $r();
ok($pdo, 'anonymous vote for approved President candidate', "INSERT INTO votes (vote_ref,ballot_ref,election_id,position_id,candidate_id) VALUES (?,?,?,?,?)", [$r(),$ballot,$el,$pres,$cand]);
no($pdo, 'second vote for same position on same ballot', "INSERT INTO votes (vote_ref,ballot_ref,election_id,position_id,candidate_id) VALUES (?,?,?,?,?)", [$r(),$ballot,$el,$pres,$cand]);
no($pdo, 'vote for unapproved candidate', "INSERT INTO votes (vote_ref,ballot_ref,election_id,position_id,candidate_id) VALUES (?,?,?,?,?)", [$r(),$ballot,$el,$vp,$candVp]);
no($pdo, 'vote with candidate under wrong position', "INSERT INTO votes (vote_ref,ballot_ref,election_id,position_id,candidate_id) VALUES (?,?,?,?,?)", [$r(),$r(),$el,$vp,$cand]);
no($pdo, 'Ahmed votes a second time', "INSERT INTO voting_status (election_id,student_id,positions_voted) VALUES (?,?,1)", [$el,$a]);
no($pdo, 'edit a cast vote', "UPDATE votes SET candidate_id=candidate_id");
no($pdo, 'delete a cast vote', "DELETE FROM votes");
no($pdo, 'delete a participation record', "DELETE FROM voting_status");

// --- results & audit
ok($pdo, 'provisional result', "INSERT INTO election_results (election_id,position_id,candidate_id,total_votes,rank_no,is_winner) VALUES (?,?,?,1,1,1)", [$el,$pres,$cand]);
no($pdo, 'certify without certifier', "UPDATE election_results SET status='Certified'");
ok($pdo, 'certify result', "UPDATE election_results SET status='Certified', certified_by=1, certified_at=NOW()");
no($pdo, 'change certified result', "UPDATE election_results SET total_votes=99");
ok($pdo, 'write audit log', "INSERT INTO audit_logs (user_id,role_code,action,entity_type,entity_id,details) VALUES (1,'social_affairs','candidate.approve','candidate',?, ?)", [$cand, json_encode(['by' => 'chair'])]);
no($pdo, 'audit log with invalid JSON', "INSERT INTO audit_logs (action,details) VALUES ('x','not json')");
no($pdo, 'edit audit log', "UPDATE audit_logs SET action='x'");
no($pdo, 'delete audit log', "DELETE FROM audit_logs");

// --- secrecy check: votes table has no student / time column
$cols = $pdo->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='snugm_v2' AND TABLE_NAME='votes'")->fetchColumn();
if (preg_match('/student|voter|_at$|time/i', str_replace(',', "\n", $cols)) === 0) { echo "PASS  votes columns carry no voter or time data: $cols\n"; $pass++; }
else { echo "FAIL  votes columns: $cols\n"; $fail++; }

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
