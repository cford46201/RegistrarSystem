<?php
/**
 * Student Profile (student/profile.php)
 *
 * Allows students to:
 * - View their personal and academic information
 * - Edit permitted personal details (first_name, middle_name, last_name, contact_number, personal_gmail)
 * - Select Degree Level, Academic Program (CTU Daanbantayan verified list), and Year Level
 * - Securely upload or change profile avatar (JPEG/PNG, max 2MB, randomized filename, script execution disabled)
 * - Automatically keeps `full_name` updated to ensure backward compatibility across existing dashboard/reports
 *
 * Strict Protections:
 * - Student can ONLY view and edit their own profile ($_SESSION['user_id'])
 * - Role is strictly read-only and unalterable by students
 * - Student ID is protected from unauthorized modification
 * - CSRF token verification on all POST submissions
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/academic_programs.php';

requireRole('student');

$user_id = $_SESSION['user_id'];
$success_msg = '';
$error_msg = '';

$academic_data = getCtuAcademicPrograms();

// Handle Profile Updates & Avatar Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error_msg = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $action = trim($_POST['action'] ?? '');

        // 1. UPDATE PERSONAL & ACADEMIC INFO
        if ($action === 'update_profile') {
            $first_name     = trim($_POST['first_name'] ?? '');
            $middle_name    = trim($_POST['middle_name'] ?? '');
            $last_name      = trim($_POST['last_name'] ?? '');
            $personal_gmail = trim($_POST['personal_gmail'] ?? '');
            $contact_number = trim($_POST['contact_number'] ?? '');
            $degree_level   = trim($_POST['degree_level'] ?? 'Undergraduate');
            $program        = trim($_POST['program'] ?? '');
            $year_level     = trim($_POST['year_level'] ?? '');

            // Basic validation
            if (empty($first_name) || empty($last_name)) {
                $error_msg = 'First Name and Last Name are required.';
            } elseif (!empty($personal_gmail) && !filter_var($personal_gmail, FILTER_VALIDATE_EMAIL)) {
                $error_msg = 'Please enter a valid personal notification email address.';
            } elseif (!isValidAcademicCombination($degree_level, $program, $year_level)) {
                $error_msg = 'Invalid academic program or year level selection.';
            } else {
                // Determine department based on selected program
                $department = !empty($program) ? getDepartmentForProgram($program) : null;

                // Reconstruct full_name cleanly to preserve 100% backward compatibility
                $full_name = trim($first_name . ' ' . ($middle_name ? $middle_name . ' ' : '') . $last_name);

                $update_stmt = $conn->prepare("
                    UPDATE users
                    SET first_name = ?, middle_name = ?, last_name = ?, full_name = ?,
                        personal_gmail = ?, contact_number = ?, department = ?,
                        program = ?, degree_level = ?, year_level = ?
                    WHERE id = ? AND role = 'student'
                ");
                $update_stmt->bind_param(
                    "ssssssssssi",
                    $first_name, $middle_name, $last_name, $full_name,
                    $personal_gmail, $contact_number, $department,
                    $program, $degree_level, $year_level,
                    $user_id
                );

                if ($update_stmt->execute()) {
                    $_SESSION['full_name'] = $full_name;
                    $success_msg = 'Your profile information has been successfully updated.';
                } else {
                    $error_msg = 'Failed to update profile information. Please try again.';
                }
                $update_stmt->close();
            }

        // 2. AVATAR UPLOAD
        } elseif ($action === 'upload_avatar') {
            if (!isset($_FILES['avatar_file']) || $_FILES['avatar_file']['error'] !== UPLOAD_ERR_OK) {
                $error_msg = 'Please choose a valid image file to upload.';
            } else {
                $file = $_FILES['avatar_file'];
                $max_size = 2 * 1024 * 1024; // 2MB max

                if ($file['size'] > $max_size) {
                    $error_msg = 'Avatar file size must not exceed 2MB.';
                } else {
                    // Check MIME type using finfo
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime_type = $finfo->file($file['tmp_name']);

                    $allowed_mimes = [
                        'image/jpeg' => '.jpg',
                        'image/png'  => '.png',
                        'image/webp' => '.webp'
                    ];

                    if (!array_key_exists($mime_type, $allowed_mimes)) {
                        $error_msg = 'Invalid image format. Only JPG, PNG, and WebP images are allowed.';
                    } else {
                        $upload_dir = __DIR__ . '/../uploads/avatars/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0755, true);
                        }

                        // Generate safe randomized filename
                        $extension = $allowed_mimes[$mime_type];
                        $new_filename = 'avatar_' . $user_id . '_' . bin2hex(random_bytes(8)) . $extension;
                        $target_path = $upload_dir . $new_filename;

                        // Fetch existing avatar to clean up old file if present
                        $old_avatar_stmt = $conn->prepare("SELECT avatar FROM users WHERE id = ?");
                        $old_avatar_stmt->bind_param("i", $user_id);
                        $old_avatar_stmt->execute();
                        $old_avatar = $old_avatar_stmt->get_result()->fetch_assoc()['avatar'] ?? null;
                        $old_avatar_stmt->close();

                        if (move_uploaded_file($file['tmp_name'], $target_path)) {
                            // Update database record
                            $stmt = $conn->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                            $stmt->bind_param("si", $new_filename, $user_id);
                            if ($stmt->execute()) {
                                $success_msg = 'Profile picture updated successfully.';
                    // Refresh session avatar so top‑bar updates immediately
                    $_SESSION['avatar'] = $new_filename;
                    $user_avatar = $new_filename;

                                // Safely remove previous avatar file if exists
                                if ($old_avatar && file_exists($upload_dir . $old_avatar)) {
                                    @unlink($upload_dir . $old_avatar);
                                }
                            } else {
                                $error_msg = 'Failed to save avatar record.';
                            }
                            $stmt->close();
                        } else {
                            $error_msg = 'Failed to upload image file. Please check folder permissions.';
                        }
                    }
                }
            }

        // 3. REMOVE AVATAR
        } elseif ($action === 'remove_avatar') {
            $old_avatar_stmt = $conn->prepare("SELECT avatar FROM users WHERE id = ?");
            $old_avatar_stmt->bind_param("i", $user_id);
            $old_avatar_stmt->execute();
            $old_avatar = $old_avatar_stmt->get_result()->fetch_assoc()['avatar'] ?? null;
            $old_avatar_stmt->close();

            if ($old_avatar) {
                $upload_dir = __DIR__ . '/../uploads/avatars/';
                if (file_exists($upload_dir . $old_avatar)) {
                    @unlink($upload_dir . $old_avatar);
                }
                $stmt = $conn->prepare("UPDATE users SET avatar = NULL WHERE id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $stmt->close();
                $success_msg = 'Profile picture removed.';
                    // Clear avatar from session so top‑bar updates
                    $_SESSION['avatar'] = null;
                    $user_avatar = null;
            }
        }
    }
}

// Fetch current student profile data
$stmt = $conn->prepare("
    SELECT id, student_id, first_name, middle_name, last_name, full_name,
           email, personal_gmail, contact_number, department, program,
           degree_level, year_level, avatar, role, created_at
    FROM users
    WHERE id = ? AND role = 'student'
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$student) {
    header("Location: " . url('login.php'));
    exit();
}

// If first_name / last_name are empty but full_name is present, seed them gracefully
if (empty($student['first_name']) && !empty($student['full_name'])) {
    $parts = explode(' ', trim($student['full_name']));
    $student['first_name'] = $parts[0] ?? '';
    if (count($parts) > 2) {
        $student['middle_name'] = $parts[1] ?? '';
        $student['last_name'] = implode(' ', array_slice($parts, 2));
    } elseif (count($parts) === 2) {
        $student['last_name'] = $parts[1] ?? '';
    }
}

$page_title = 'My Profile & Academic Information';
include __DIR__ . '/../includes/header.php';
$csrf_token = generateCSRFToken();
?>

<div class="container py-4">
    <!-- Header Banner -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <div class="portal-section-header mb-0">
                <h3 class="portal-section-title">Student Profile & Academic Records</h3>
                <p class="text-muted small mb-0">Manage your verified personal contact details and academic program standing</p>
                <div class="portal-title-bar"></div>
            </div>
        </div>
        <div>
            <a href="<?php echo url('student/dashboard.php'); ?>" class="btn btn-outline-secondary btn-sm px-3">
                <i class="bi bi-arrow-left me-1"></i>Back to Dashboard
            </a>
        </div>
    </div>

    <?php if (!empty($success_msg)): ?>
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center mb-4 shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2 fs-5"></i>
            <div><?php echo $success_msg; ?></div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error_msg)): ?>
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center mb-4 shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
            <div><?php echo $error_msg; ?></div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Profile Overview & Avatar Card -->
        <div class="col-lg-4">
            <div class="card shadow-sm border h-100">
                <div class="card-header bg-white py-3 border-bottom">
                    <span class="fw-bold text-dark"><i class="bi bi-person-badge text-primary me-2"></i>Profile Picture</span>
                </div>
                <div class="card-body text-center p-4">
                    <div class="position-relative d-inline-block mb-3">
                        <?php if (!empty($student['avatar']) && file_exists(__DIR__ . '/../uploads/avatars/' . $student['avatar'])): ?>
                            <img src="<?php echo url('uploads/avatars/' . htmlspecialchars($student['avatar'])); ?>"
                                 alt="Avatar" class="rounded-circle img-thumbnail shadow-sm"
                                 style="width: 140px; height: 140px; object-fit: cover;">
                        <?php else: ?>
                            <div class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center shadow-sm mx-auto"
                                 style="width: 140px; height: 140px; font-size: 3rem; font-weight: 700;">
                                <?php echo sanitize($initials); ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <h5 class="fw-bold text-dark mb-1"><?php echo sanitize($student['full_name']); ?></h5>
                    <div class="text-primary font-monospace fw-semibold small mb-2">
                        <i class="bi bi-card-text me-1"></i>ID: <?php echo sanitize($student['student_id'] ?: 'Not Assigned'); ?>
                    </div>
                    <span class="badge bg-primary-subtle text-primary px-3 py-1 text-uppercase mb-3">
                        <?php echo sanitize($student['role']); ?>
                    </span>

                    <div class="p-3 bg-light rounded text-start small mb-3 border">
                        <div class="mb-1 text-muted">Official CTU Email:</div>
                        <div class="fw-semibold text-dark text-truncate mb-2"><?php echo sanitize($student['email']); ?></div>
                        <div class="mb-1 text-muted">Department:</div>
                        <div class="fw-semibold text-dark mb-2"><?php echo sanitize($student['department'] ?: 'Not Set'); ?></div>
                        <div class="mb-1 text-muted">Program & Year:</div>
                        <div class="fw-semibold text-dark">
                            <?php echo sanitize($student['program'] ?: 'No Program Recorded'); ?>
                            <?php if (!empty($student['year_level'])): ?>
                                &bull; <span class="text-primary"><?php echo sanitize($student['year_level']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Avatar Upload Form -->
                    <form method="POST" action="" enctype="multipart/form-data" class="mt-3">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action" value="upload_avatar">

                        <div class="mb-2">
                              <label for="avatar_file" class="form-label small text-muted">Upload New Picture (JPG/PNG, max 2MB)</label>
                            <input class="form-control form-control-sm" type="file" id="avatar_file" name="avatar_file" accept="image/jpeg,image/png,image/webp" required>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary w-100 mb-2">
                            <i class="bi bi-upload me-1"></i>Upload Picture
                        </button>
                    </form>

                    <?php if (!empty($student['avatar'])): ?>
                        <form method="POST" action="" onsubmit="return confirm('Are you sure you want to remove your profile picture?');">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            <input type="hidden" name="action" value="remove_avatar">
                            <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                                <i class="bi bi-trash me-1"></i>Remove Picture
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Personal & Academic Information Edit Form -->
        <div class="col-lg-8">
            <div class="card shadow-sm border">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-dark"><i class="bi bi-pencil-square text-primary me-2"></i>Edit Profile Information</span>
                    <span class="text-muted small"><i class="bi bi-shield-lock me-1"></i>Role Protected</span>
                </div>
                <div class="card-body p-4">
                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action" value="update_profile">

                        <!-- Section: Personal Information -->
                        <h6 class="fw-bold text-primary mb-3 pb-2 border-bottom">
                            <i class="bi bi-person me-1"></i>Personal Information
                        </h6>

                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <label for="first_name" class="form-label small fw-semibold">First Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="first_name" name="first_name"
                                       value="<?php echo sanitize($student['first_name'] ?? ''); ?>" required>
                            </div>
                            <div class="col-md-4">
                                <label for="middle_name" class="form-label small fw-semibold">Middle Name <span class="text-muted">(Optional)</span></label>
                                <input type="text" class="form-control form-control-sm" id="middle_name" name="middle_name"
                                       value="<?php echo sanitize($student['middle_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="last_name" class="form-label small fw-semibold">Last Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="last_name" name="last_name"
                                       value="<?php echo sanitize($student['last_name'] ?? ''); ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label for="contact_number" class="form-label small fw-semibold">Contact Mobile Number</label>
                                <input type="text" class="form-control form-control-sm" id="contact_number" name="contact_number"
                                       placeholder="e.g. 09123456789" value="<?php echo sanitize($student['contact_number'] ?? ''); ?>">
                                <div class="form-text" style="font-size: 11px;">Used by Registrar Staff for urgent document collection alerts.</div>
                            </div>

                            <div class="col-md-6">
                                <label for="personal_gmail" class="form-label small fw-semibold">Personal Notification Email</label>
                                <input type="email" class="form-control form-control-sm" id="personal_gmail" name="personal_gmail"
                                       placeholder="e.g. yourname@gmail.com" value="<?php echo sanitize($student['personal_gmail'] ?? ''); ?>">
                                <div class="form-text" style="font-size: 11px;">Receives pickup notifications and claim instructions.</div>
                            </div>
                        </div>

                        <!-- Section: Academic Details -->
                        <h6 class="fw-bold text-primary mb-3 pb-2 border-bottom">
                            <i class="bi bi-mortarboard me-1"></i>Academic Information (CTU Daanbantayan Campus)
                        </h6>

                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <label for="degree_level" class="form-label small fw-semibold">Degree Level <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" id="degree_level" name="degree_level" onchange="updateProgramDropdown();" required>
                                    <option value="Undergraduate" <?php echo ($student['degree_level'] === 'Undergraduate' || empty($student['degree_level'])) ? 'selected' : ''; ?>>Undergraduate</option>
                                    <option value="Master's" <?php echo ($student['degree_level'] === "Master's") ? 'selected' : ''; ?>>Master's</option>
                                    <option value="Doctoral" <?php echo ($student['degree_level'] === 'Doctoral') ? 'selected' : ''; ?>>Doctoral</option>
                                    <?php if ($student['degree_level'] === 'Graduate'): ?>
                                    <option value="Graduate" selected>Graduate School (legacy)</option>
                                    <?php endif; ?>
                                </select>
                            </div>

                            <div class="col-md-8">
                                <label for="program" class="form-label small fw-semibold">Academic Program <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" id="program" name="program" onchange="updateYearLevels();" required>
                                    <option value="">-- Select Degree Program --</option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label for="year_level" class="form-label small fw-semibold">Year Level / Standing <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" id="year_level" name="year_level" required>
                                    <option value="">-- Select Standing --</option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-semibold text-muted">Student Identification Number</label>
                                <input type="text" class="form-control form-control-sm bg-light" value="<?php echo sanitize($student['student_id'] ?: 'Pending Assignment'); ?>" readonly disabled>
                                <div class="form-text text-muted" style="font-size: 11px;">Student ID is assigned by the Campus Registrar.</div>
                            </div>
                        </div>

                        <!-- Section: Account Safety & Privileges (Read Only) -->
                        <h6 class="fw-bold text-primary mb-3 pb-2 border-bottom">
                            <i class="bi bi-shield-check me-1"></i>Account & Security
                        </h6>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold text-muted">Official CTU Login Email</label>
                                <input type="text" class="form-control form-control-sm bg-light" value="<?php echo sanitize($student['email']); ?>" readonly disabled>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold text-muted">Assigned System Role</label>
                                <input type="text" class="form-control form-control-sm bg-light text-capitalize" value="<?php echo sanitize($student['role']); ?>" readonly disabled>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2">
                            <a href="<?php echo url('student/dashboard.php'); ?>" class="btn btn-sm btn-outline-secondary px-3">Cancel</a>
                            <button type="submit" class="btn btn-sm btn-primary px-4 fw-semibold">
                                <i class="bi bi-save me-1"></i>Save Profile Changes
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Dynamic Academic Programs & Year Levels based on verified CTU Daanbantayan list
const academicData = <?php echo json_encode($academic_data); ?>;
const currentProgram = <?php echo json_encode($student['program'] ?? ''); ?>;
const currentYearLevel = <?php echo json_encode($student['year_level'] ?? ''); ?>;

function updateProgramDropdown() {
    const levelSelect = document.getElementById('degree_level');
    const programSelect = document.getElementById('program');
    const selectedLevel = levelSelect.value;

    programSelect.innerHTML = '<option value="">-- Select Degree Program --</option>';

    if (academicData[selectedLevel]) {
        for (const progName in academicData[selectedLevel]) {
            const opt = document.createElement('option');
            opt.value = progName;
            opt.textContent = progName;
            if (progName === currentProgram) {
                opt.selected = true;
            }
            programSelect.appendChild(opt);
        }
    }
    updateYearLevels();
}

function updateYearLevels() {
    const levelSelect = document.getElementById('degree_level');
    const programSelect = document.getElementById('program');
    const yearSelect = document.getElementById('year_level');
    const selectedLevel = levelSelect.value;
    const selectedProg = programSelect.value;

    yearSelect.innerHTML = '<option value="">-- Select Standing --</option>';

    let years = [];
    if (academicData[selectedLevel] && academicData[selectedLevel][selectedProg]) {
        years = academicData[selectedLevel][selectedProg]['year_levels'] || [];
    } else if (selectedLevel === "Master's") {
        years = ["1st Year Master's", "2nd Year Master's", 'Comprehensive Exam / Thesis', 'Graduated / Alumni'];
    } else if (selectedLevel === 'Doctoral') {
        years = ['1st Year Doctoral', '2nd Year Doctoral', 'Dissertation Candidate', 'Graduated / Alumni'];
    } else if (selectedLevel === 'Graduate') {
        years = ["1st Year Master's", "2nd Year Master's", 'Doctoral Candidate', 'Graduated / Alumni'];
    } else {
        years = ['1st Year', '2nd Year', '3rd Year', '4th Year', 'Graduated / Alumni'];
    }

    years.forEach(yr => {
        const opt = document.createElement('option');
        opt.value = yr;
        opt.textContent = yr;
        if (yr === currentYearLevel) {
            opt.selected = true;
        }
        yearSelect.appendChild(opt);
    });
}

document.addEventListener('DOMContentLoaded', function() {
    updateProgramDropdown();
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
