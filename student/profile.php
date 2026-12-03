<?php
/**
 * Student "My Profile": the student's details (read-only), their own profile picture
 * (upload / change / remove) and a link to Change Password.
 * Details such as Student ID, name, faculty, batch, gender and phone are kept by the
 * Social Affairs Office; the student asks the office to correct them.
 */
require_once __DIR__ . '/../config/config.php';
requireRole('student');

$studentId = getMyStudentId($pdo);
if (!$studentId) {
    die('Your account is not linked to a student record. Please contact the Social Affairs Office.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $cur = $pdo->prepare('SELECT photo FROM students WHERE id = ?');
    $cur->execute([$studentId]);
    $oldPhoto = $cur->fetchColumn() ?: null;
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'upload_photo') {
            if (($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new RuntimeException('Choose a picture first (JPG, PNG or WebP, max 2MB).');
            }
            $new = handlePhotoUpload($_FILES['photo'], UPLOAD_PATH_STUDENTS, $oldPhoto);
            $pdo->prepare('UPDATE students SET photo = ? WHERE id = ?')->execute([$new, $studentId]);
            logActivity($pdo, currentUserId(), 'Profile Picture Changed', 'Student #' . $studentId);
            flash('success', 'Your profile picture has been updated.');
        } elseif ($action === 'remove_photo' && $oldPhoto) {
            $pdo->prepare('UPDATE students SET photo = NULL WHERE id = ?')->execute([$studentId]);
            if (preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $oldPhoto) && is_file(UPLOAD_PATH_STUDENTS . '/' . $oldPhoto)) {
                @unlink(UPLOAD_PATH_STUDENTS . '/' . $oldPhoto);
            }
            flash('success', 'Your profile picture has been removed.');
        }
    } catch (RuntimeException $e) {
        flash('danger', $e->getMessage());
    }
    redirect(BASE_URL . '/student/profile.php');
}

$stmt = $pdo->prepare(
    "SELECT s.*, c.name AS class_name, b.code AS batch_code, b.name AS batch_name, u.phone, u.last_login_at
     FROM students s JOIN classes c ON c.id = s.class_id
     LEFT JOIN batches b ON b.id = s.batch_id
     LEFT JOIN users u ON u.id = s.user_id
     WHERE s.id = ?"
);
$stmt->execute([$studentId]);
$st = $stmt->fetch();
$photoUrl = studentPhotoUrl($st['photo'], $st['gender']);
$hasPhoto = $photoUrl !== studentAvatarUrl($st['gender']);
$phoneText = preg_match('/^\d{9}$/', (string) $st['phone']) ? formatPhone($st['phone']) : ($st['phone'] ?: '-');

$pageTitle = 'My Profile';
$activeMenu = 'my_profile';
require_once __DIR__ . '/../includes/layout_start.php';
?>
<style>
.mp-photo { position: relative; width: 150px; height: 150px; margin: 0 auto 1rem; }
.mp-photo img { width: 150px; height: 150px; border-radius: 50%; object-fit: cover; border: 4px solid #fff; box-shadow: 0 6px 18px rgba(20, 83, 45, .18); background: #fff; }
.mp-photo label { position: absolute; right: 6px; bottom: 6px; width: 40px; height: 40px; border-radius: 50%; display: grid; place-items: center; background: var(--sjs-green); color: #fff; cursor: pointer; border: 3px solid #fff; }
.mp-photo label:hover { filter: brightness(1.1); }
.mp-table th { width: 42%; color: var(--sjs-text-muted); font-weight: 600; }
</style>

<div class="row g-3 justify-content-center">
    <div class="col-12 col-lg-4">
        <div class="card rounded-4 h-100">
            <div class="card-body text-center">
                <form method="post" enctype="multipart/form-data" id="photoForm">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="upload_photo">
                    <div class="mp-photo">
                        <img id="mpPreview" src="<?= e($photoUrl) ?>" alt="Profile picture">
                        <label for="mpFile" title="Choose a new picture"><i class="bi bi-camera-fill"></i></label>
                        <input type="file" name="photo" id="mpFile" accept=".jpg,.jpeg,.png,.webp" hidden>
                    </div>
                    <h5 class="mb-0"><?= e($st['student_name']) ?></h5>
                    <div class="text-muted small mb-3"><?= e($st['student_id']) ?> &middot; <?= e($st['voter_id']) ?></div>
                    <div class="small text-muted mb-3">JPG, PNG or WebP &middot; max 2MB</div>
                    <button class="btn btn-primary btn-sm" id="mpSave" disabled><i class="bi bi-upload"></i> Save Picture</button>
                </form>
                <?php if ($hasPhoto): ?>
                <form method="post" class="mt-2" onsubmit="return confirm('Remove your profile picture?');">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="remove_photo">
                    <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> Remove Picture</button>
                </form>
                <?php endif; ?>
                <hr>
                <a href="<?= e(BASE_URL) ?>/auth/change_password.php" class="btn btn-outline-success w-100"><i class="bi bi-key"></i> Change Password</a>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-6">
        <div class="card rounded-4 h-100">
            <div class="card-body">
                <h6 class="fw-bold mb-3"><i class="bi bi-person-vcard"></i> My Details</h6>
                <div class="table-responsive">
                <table class="table mp-table mb-3">
                    <tr><th>Student ID</th><td><code><?= e($st['student_id']) ?></code></td></tr>
                    <tr><th>Voter ID</th><td><?= e($st['voter_id']) ?></td></tr>
                    <tr><th>Student Name</th><td><?= e($st['student_name']) ?></td></tr>
                    <tr><th>Gender</th><td><?= e($st['gender'] ?: '-') ?></td></tr>
                    <tr><th>Faculty</th><td><?= e($st['class_name']) ?></td></tr>
                    <tr><th>Batch</th><td><?= e($st['batch_code'] ? $st['batch_code'] . ' - ' . $st['batch_name'] : 'Not assigned') ?></td></tr>
                    <tr><th>Telephone</th><td><?= e($phoneText) ?></td></tr>
                    <tr><th>Last Login</th><td><?= e(formatDateTime($st['last_login_at'])) ?></td></tr>
                </table>
                </div>
                <div class="alert alert-light border small mb-0"><i class="bi bi-info-circle"></i> Is any of these details wrong? Contact the Social Affairs Office to correct it.</div>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script>
document.getElementById("mpFile").addEventListener("change", function () {
    const f = this.files[0], btn = document.getElementById("mpSave");
    if (!f) { btn.disabled = true; return; }
    if (f.size > 2 * 1024 * 1024) { SJS.toast("The picture must be 2MB or smaller.", "error"); this.value = ""; btn.disabled = true; return; }
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { SJS.toast("Only JPG, PNG or WebP pictures.", "error"); this.value = ""; btn.disabled = true; return; }
    document.getElementById("mpPreview").src = URL.createObjectURL(f);
    btn.disabled = false;
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
