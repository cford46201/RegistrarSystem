<?php

/**
 * Registration Page (register.php)
 * Clean, modern student registration form
 */

require_once 'includes/auth.php';
require_once 'config/database.php';
require_once 'includes/academic_programs.php';
startSession();

// If already logged in, redirect to dashboard
if (isLoggedIn()) {
    header("Location: " . url('student/dashboard.php'));
    exit();
}

$error = '';
$success = '';

$student_id = '';
$first_name = '';
$middle_name = '';
$last_name = '';
$contact_number = '';
$email = '';
$personal_gmail = '';
$degree_level = '';
$program = '';
$year_level = '';

// Generate CSRF token for the form
$csrf_token = generateCSRFToken();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid form submission. Please try again.';
    } else {
        $student_id     = trim($_POST['student_id'] ?? '');
        $first_name     = trim($_POST['first_name'] ?? '');
        $middle_name    = trim($_POST['middle_name'] ?? '');
        $last_name      = trim($_POST['last_name'] ?? '');
        $contact_number = trim($_POST['contact_number'] ?? '');
        $email          = trim($_POST['email'] ?? '');
        $personal_gmail = trim($_POST['personal_gmail'] ?? '');
        $degree_level   = trim($_POST['degree_level'] ?? '');
        $program        = trim($_POST['program'] ?? '');
        $year_level     = trim($_POST['year_level'] ?? '');
        $password       = $_POST['password'] ?? '';
        $confirm        = $_POST['confirm_password'] ?? '';

        // Synchronize full_name for backward compatibility
        $full_name = trim($first_name . ' ' . ($middle_name !== '' ? $middle_name . ' ' : '') . $last_name);

        $required_labels = [
            'Student ID'           => $student_id,
            'First Name'           => $first_name,
            'Last Name'            => $last_name,
            'Contact Number'       => $contact_number,
            'Personal Email'       => $personal_gmail,
            'Degree Level'         => $degree_level,
            'Academic Program'     => $program,
            'Year Level'           => $year_level,
            'CTU Student Email'    => $email,
            'Password'             => $password,
            'Confirm Password'     => $confirm,
        ];

        $missing = [];
        foreach ($required_labels as $label => $val) {
            if ($val === '') {
                $missing[] = $label;
            }
        }

        if (!empty($missing)) {
            $error = 'Please fill in all required fields: ' . implode(', ', $missing) . '.';
        } elseif (!filter_var($personal_gmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid personal notification email address (e.g., Gmail, Yahoo, Outlook) for status updates.';
        } elseif (!isValidAcademicCombination($degree_level, $program, $year_level)) {
            $error = 'Please select a valid Degree Level, Academic Program, and Year Level / Standing combination.';
        } elseif (!isValidCtuEmail($email)) {
            $error = 'Official CTU email address (@ctu.edu.ph) is required for student registration. Unofficial email domains (such as @gmail.com, @yahoo.com, or @outlook.com) are not allowed.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            // Apply strict student-only strong password policy on backend
            $pwdCheck = validateStudentStrongPassword($password, $email, $full_name);
            if (!$pwdCheck['valid']) {
                $error = '<strong>Password does not meet student security requirements:</strong><ul class="mb-0 text-start ps-3 mt-1">' .
                    implode('', array_map(function ($e) {
                        return '<li>' . htmlspecialchars($e, ENT_QUOTES, 'UTF-8') . '</li>';
                    }, $pwdCheck['errors'])) .
                    '</ul>';
            } else {
                // Check if login email exists
                $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                if ($stmt->get_result()->num_rows > 0) {
                    $error = 'This CTU email is already registered.';
                    $stmt->close();
                } else {
                    $stmt->close();

                    // Check if student ID exists
                    $stmt = $conn->prepare("SELECT id FROM users WHERE student_id = ?");
                    $stmt->bind_param("s", $student_id);
                    $stmt->execute();
                    if ($stmt->get_result()->num_rows > 0) {
                        $error = 'This Student ID is already registered.';
                        $stmt->close();
                    } else {
                        $stmt->close();

                        $hashed_password = password_hash($password, PASSWORD_BCRYPT);
                        // Role is strictly assigned on the server - users cannot select staff/admin
                        $role = 'student';
                        $department = getDepartmentForProgram($program);

                        $stmt = $conn->prepare("INSERT INTO users (student_id, first_name, middle_name, last_name, full_name, email, personal_gmail, contact_number, password, role, department, program, degree_level, year_level) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->bind_param("ssssssssssssss", $student_id, $first_name, $middle_name, $last_name, $full_name, $email, $personal_gmail, $contact_number, $hashed_password, $role, $department, $program, $degree_level, $year_level);

                        if ($stmt->execute()) {
                            $success = 'Registration successful! You can now log in using your CTU student email.';
                            $student_id = $first_name = $middle_name = $last_name = $contact_number = $full_name = $email = $personal_gmail = $degree_level = $program = $year_level = '';
                            unset($_SESSION['csrf_token']);
                            $csrf_token = generateCSRFToken();
                        } else {
                            $error = 'Registration failed. Please try again.';
                        }
                        $stmt->close();
                    }
                }
            }
        }
    }
}

$page_title = 'Student Registration';
$hide_nav = true;
$hide_footer = true;
include 'includes/header.php';
?>

<div class="auth-split-wrapper">
    <!-- Floating Geometric Accents matching reference aesthetic -->
    <div class="auth-bg-decor">
        <div class="auth-polygon auth-polygon-1"></div>
        <div class="auth-polygon auth-polygon-2"></div>
        <div class="auth-polygon auth-polygon-3"></div>
        <div class="auth-polygon auth-polygon-4"></div>
        <div class="auth-polygon auth-polygon-5"></div>
    </div>

    <div class="container auth-split-container">
        <div class="row align-items-center justify-content-center g-4">

            <!-- Left Branding Column -->
            <div class="col-lg-5 auth-brand-col">
                <img src="<?php echo url('assets/images/ctu-logo.png?v=3'); ?>" alt="CTU Official Seal" class="auth-brand-logo">
                <h1 class="auth-brand-title">Cebu Technological University</h1>
                <p class="auth-brand-subtitle">
                    Daanbantayan Campus &bull; Registrar's Office<br>
                    Agujo, Daanbantayan, Cebu, Philippines
                </p>
            </div>

            <!-- Right Column: Registration Card -->
            <div class="col-lg-7">
                <div class="auth-form-card auth-form-card-register">

                    <!-- Top Form Header -->
                    <div class="auth-card-top-brand">
                        <img src="<?php echo url('assets/images/ctu-logo.png?v=3'); ?>" alt="CTU Logo" class="auth-card-top-logo">
                        <div class="auth-card-top-text">
                            <h5 class="mb-0">CTU REGISTRAR</h5>
                            <small>OFFICE OF THE CAMPUS REGISTRAR</small>
                        </div>
                    </div>

                    <!-- Underlined Section Title -->
                    <div class="auth-form-title-wrap">
                        <div class="auth-form-title">Create Account</div>
                        <div class="auth-form-title-bar"></div>
                    </div>

                    <?php if (!empty($success)): ?>
                        <div class="alert alert-success py-2 small d-flex align-items-center mb-3">
                            <i class="bi bi-check-circle-fill me-2 flex-shrink-0"></i>
                            <div>
                                <?php echo sanitize($success); ?>
                                <a href="<?php echo url('login.php'); ?>" class="fw-semibold alert-link ms-1">Go to Sign In</a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger py-2 px-3 small d-flex align-items-start mb-3">
                            <i class="bi bi-exclamation-circle-fill me-2 mt-1 flex-shrink-0"></i>
                            <div><?php echo $error; ?></div>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="" id="studentRegisterForm">
                        <input type="hidden" name="csrf_token" value="<?php echo sanitize($csrf_token); ?>">

                        <!-- A. Personal Information -->
                        <div class="auth-section-header">
                            <i class="bi bi-person-vcard"></i>
                            <span>Personal Information</span>
                        </div>

                        <div class="row gx-3 gy-0">
                            <!-- Student ID -->
                            <div class="col-sm-6">
                                <div class="auth-input-group">
                                    <label for="student_id" class="auth-input-label">
                                        <span class="req">*</span> Student ID
                                    </label>
                                    <input type="text" class="auth-input-control" id="student_id" name="student_id"
                                        placeholder="e.g. 2024-0001"
                                        value="<?php echo sanitize($student_id); ?>" required>
                                    <i class="bi bi-card-text auth-input-icon"></i>
                                </div>
                            </div>

                            <!-- Contact Number -->
                            <div class="col-sm-6">
                                <div class="auth-input-group">
                                    <label for="contact_number" class="auth-input-label">
                                        <span class="req">*</span> Contact Number
                                    </label>
                                    <input type="text" class="auth-input-control" id="contact_number" name="contact_number"
                                        placeholder="e.g. 09123456789"
                                        value="<?php echo sanitize($contact_number); ?>" required>
                                    <i class="bi bi-telephone auth-input-icon"></i>
                                </div>
                            </div>
                        </div>

                        <div class="row gx-3 gy-0">
                            <!-- First Name -->
                            <div class="col-md-4">
                                <div class="auth-input-group">
                                    <label for="first_name" class="auth-input-label">
                                        <span class="req">*</span> First Name
                                    </label>
                                    <input type="text" class="auth-input-control" id="first_name" name="first_name"
                                        placeholder="First name"
                                        value="<?php echo sanitize($first_name); ?>" required>
                                    <i class="bi bi-person auth-input-icon"></i>
                                </div>
                            </div>

                            <!-- Middle Name (Optional) -->
                            <div class="col-md-4">
                                <div class="auth-input-group">
                                    <label for="middle_name" class="auth-input-label">
                                        Middle Name <small class="text-muted fw-normal">(Opt.)</small>
                                    </label>
                                    <input type="text" class="auth-input-control" id="middle_name" name="middle_name"
                                        placeholder="Middle name"
                                        value="<?php echo sanitize($middle_name); ?>">
                                    <i class="bi bi-person auth-input-icon"></i>
                                </div>
                            </div>

                            <!-- Last Name -->
                            <div class="col-md-4">
                                <div class="auth-input-group">
                                    <label for="last_name" class="auth-input-label">
                                        <span class="req">*</span> Last Name
                                    </label>
                                    <input type="text" class="auth-input-control" id="last_name" name="last_name"
                                        placeholder="Last name"
                                        value="<?php echo sanitize($last_name); ?>" required>
                                    <i class="bi bi-person auth-input-icon"></i>
                                </div>
                            </div>
                        </div>

                        <!-- Personal Email / Gmail -->
                        <div class="auth-input-group">
                            <label for="personal_gmail" class="auth-input-label">
                                <span class="req">*</span> Personal Email / Gmail <small class="text-muted fw-normal">(for status notifications)</small>
                            </label>
                            <input type="email" class="auth-input-control" id="personal_gmail" name="personal_gmail"
                                placeholder="yourname@gmail.com"
                                value="<?php echo sanitize($personal_gmail); ?>" required>
                            <i class="bi bi-bell auth-input-icon"></i>
                        </div>

                        <!-- B. Academic Information -->
                        <div class="auth-section-header">
                            <i class="bi bi-mortarboard"></i>
                            <span>Academic Information</span>
                        </div>

                        <div class="row gx-3 gy-0">
                            <!-- Degree Level -->
                            <div class="col-md-5">
                                <div class="auth-input-group">
                                    <label for="degree_level" class="auth-input-label">
                                        <span class="req">*</span> Degree Level
                                    </label>
                                    <select class="auth-input-control" id="degree_level" name="degree_level" required>
                                        <option value="">-- Select Degree Level --</option>
                                        <option value="Undergraduate" <?php echo $degree_level === 'Undergraduate' ? 'selected' : ''; ?>>Undergraduate</option>
                                        <option value="Master's" <?php echo $degree_level === "Master's" ? 'selected' : ''; ?>>Master's</option>
                                        <option value="Doctoral" <?php echo $degree_level === 'Doctoral' ? 'selected' : ''; ?>>Doctoral</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Academic Program -->
                            <div class="col-md-7">
                                <div class="auth-input-group">
                                    <label for="program" class="auth-input-label">
                                        <span class="req">*</span> Academic Program
                                    </label>
                                    <select class="auth-input-control" id="program" name="program" required>
                                        <option value="">-- Select Degree Program --</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Year Level / Standing -->
                        <div class="auth-input-group">
                            <label for="year_level" class="auth-input-label">
                                <span class="req">*</span> Year Level / Standing
                            </label>
                            <select class="auth-input-control" id="year_level" name="year_level" required>
                                <option value="">-- Select Standing --</option>
                            </select>
                        </div>

                        <!-- C. Account Credentials -->
                        <div class="auth-section-header">
                            <i class="bi bi-shield-lock"></i>
                            <span>Account Credentials</span>
                        </div>

                        <!-- Login Student Email Address -->
                        <div class="auth-input-group">
                            <label for="email" class="auth-input-label">
                                <span class="req">*</span> CTU Student Email <small class="text-primary fw-normal">(@ctu.edu.ph for Sign In)</small>
                            </label>
                            <input type="email" class="auth-input-control" id="email" name="email"
                                placeholder="username@ctu.edu.ph or username@student.ctu.edu.ph"
                                value="<?php echo sanitize($email); ?>" required>
                            <i class="bi bi-envelope auth-input-icon"></i>
                        </div>

                        <div class="row gx-3 gy-0">
                            <!-- Password with Show/Hide toggle -->
                            <div class="col-sm-6">
                                <div class="auth-input-group">
                                    <label for="password" class="auth-input-label">
                                        <span class="req">*</span> Password
                                    </label>
                                    <input type="password" class="auth-input-control" id="password" name="password"
                                        placeholder="Min. 12 chars" required minlength="12" autocomplete="new-password">
                                    <button type="button" class="auth-pwd-toggle" id="togglePasswordBtn" aria-label="Toggle password view">
                                        <i class="bi bi-eye-slash" id="togglePasswordIcon"></i>
                                    </button>
                                </div>
                            </div>

                            <!-- Confirm Password with Show/Hide toggle -->
                            <div class="col-sm-6">
                                <div class="auth-input-group">
                                    <label for="confirm_password" class="auth-input-label">
                                        <span class="req">*</span> Confirm Password
                                    </label>
                                    <input type="password" class="auth-input-control" id="confirm_password" name="confirm_password"
                                        placeholder="Re-type password" required minlength="12" autocomplete="new-password">
                                    <button type="button" class="auth-pwd-toggle" id="toggleConfirmBtn" aria-label="Toggle confirm password view">
                                        <i class="bi bi-eye-slash" id="toggleConfirmIcon"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Confirm Password Live Match Status -->
                        <div id="confirmMatchMsg" class="small mb-2 fw-medium" style="display: none;"></div>

                        <!-- Password Strength Meter -->
                        <div class="password-meter-wrap mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <small class="text-muted fw-semibold" style="font-size: 0.76rem;">Password Strength:</small>
                                <small id="strengthText" class="fw-bold text-muted" style="font-size: 0.76rem;">Not entered</small>
                            </div>
                            <div class="progress" style="height: 6px; background-color: #e2e8f0; border-radius: 4px;">
                                <div id="strengthBar" class="progress-bar" role="progressbar" style="width: 0%; border-radius: 4px; transition: width 0.25s ease, background-color 0.25s ease;"></div>
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <div class="mb-3">
                            <button type="submit" class="btn btn-auth-primary">
                                <span>Create Student Account</span>
                                <i class="bi bi-arrow-right-circle"></i>
                            </button>
                        </div>

                        <!-- Secondary Links -->
                        <div class="auth-sub-links">
                            <div class="text-muted small pt-2 border-top">
                                Already registered?
                                <a href="<?php echo url('login.php'); ?>" class="fw-semibold ms-1">Sign in here</a>
                            </div>
                        </div>

                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // ============================================================
        // 1. Academic Cascading Dropdowns
        // ============================================================
        const academicData = <?php echo json_encode(getCtuAcademicPrograms()); ?>;
        const initialProgram = <?php echo json_encode($program); ?>;
        const initialYearLevel = <?php echo json_encode($year_level); ?>;

        const levelSelect = document.getElementById('degree_level');
        const programSelect = document.getElementById('program');
        const yearSelect = document.getElementById('year_level');

        function syncSelectPlaceholderState(selectEl) {
            if (!selectEl) return;
            if (!selectEl.value) {
                selectEl.classList.add('is-placeholder');
            } else {
                selectEl.classList.remove('is-placeholder');
            }
        }

        function updateYearLevels(selectedYearOverride) {
            const level = levelSelect.value;
            const prog = programSelect.value;

            yearSelect.innerHTML = '<option value="">-- Select Standing --</option>';

            let years = [];
            if (academicData[level] && academicData[level][prog]) {
                years = academicData[level][prog].year_levels || [];
            } else if (level === "Master's") {
                years = ["1st Year Master's", "2nd Year Master's", "Comprehensive Exam / Thesis", "Graduated / Alumni"];
            } else if (level === 'Doctoral') {
                years = ["1st Year Doctoral", "2nd Year Doctoral", "Dissertation Candidate", "Graduated / Alumni"];
            } else if (level === 'Undergraduate') {
                years = ['1st Year', '2nd Year', '3rd Year', '4th Year', 'Graduated / Alumni'];
            }

            years.forEach(function(yr) {
                const opt = document.createElement('option');
                opt.value = yr;
                opt.textContent = yr;
                if (selectedYearOverride && yr === selectedYearOverride) {
                    opt.selected = true;
                }
                yearSelect.appendChild(opt);
            });

            syncSelectPlaceholderState(yearSelect);
        }

        function updateProgramDropdown(selectedProgramOverride, selectedYearOverride) {
            const level = levelSelect.value;
            programSelect.innerHTML = '<option value="">-- Select Degree Program --</option>';

            if (academicData[level]) {
                for (const progName in academicData[level]) {
                    const opt = document.createElement('option');
                    opt.value = progName;
                    opt.textContent = progName;
                    if (selectedProgramOverride && progName === selectedProgramOverride) {
                        opt.selected = true;
                    }
                    programSelect.appendChild(opt);
                }
            }

            syncSelectPlaceholderState(levelSelect);
            syncSelectPlaceholderState(programSelect);
            updateYearLevels(selectedYearOverride);
        }

        if (levelSelect && programSelect && yearSelect) {
            levelSelect.addEventListener('change', function() {
                updateProgramDropdown('', '');
            });
            programSelect.addEventListener('change', function() {
                syncSelectPlaceholderState(programSelect);
                updateYearLevels('');
            });
            yearSelect.addEventListener('change', function() {
                syncSelectPlaceholderState(yearSelect);
            });

            // Initialize dropdowns (preserving POST selections on validation error)
            updateProgramDropdown(initialProgram, initialYearLevel);
        }

        // ============================================================
        // 2. Password Visibility Toggles & Live Policy Validation
        // ============================================================
        const pwdInput = document.getElementById('password');
        const confirmInput = document.getElementById('confirm_password');
        const emailInput = document.getElementById('email');
        const firstNameInput = document.getElementById('first_name');
        const middleNameInput = document.getElementById('middle_name');
        const lastNameInput = document.getElementById('last_name');

        const togglePwdBtn = document.getElementById('togglePasswordBtn');
        const togglePwdIcon = document.getElementById('togglePasswordIcon');
        const toggleConfirmBtn = document.getElementById('toggleConfirmBtn');
        const toggleConfirmIcon = document.getElementById('toggleConfirmIcon');

        const strengthBar = document.getElementById('strengthBar');
        const strengthText = document.getElementById('strengthText');
        const confirmMsg = document.getElementById('confirmMatchMsg');

        if (togglePwdBtn && pwdInput && togglePwdIcon) {
            togglePwdBtn.addEventListener('click', function() {
                const isPwd = pwdInput.getAttribute('type') === 'password';
                pwdInput.setAttribute('type', isPwd ? 'text' : 'password');
                togglePwdIcon.className = isPwd ? 'bi bi-eye' : 'bi bi-eye-slash';
            });
        }

        if (toggleConfirmBtn && confirmInput && toggleConfirmIcon) {
            toggleConfirmBtn.addEventListener('click', function() {
                const isPwd = confirmInput.getAttribute('type') === 'password';
                confirmInput.setAttribute('type', isPwd ? 'text' : 'password');
                toggleConfirmIcon.className = isPwd ? 'bi bi-eye' : 'bi bi-eye-slash';
            });
        }

        function hasSequentialPattern(val) {
            const lower = val.toLowerCase();
            const keyPatterns = ['qwerty', 'asdfgh', 'zxcvbn', 'ytrewq', 'hgfdsa', 'nbvcxz'];
            for (let i = 0; i < keyPatterns.length; i++) {
                if (lower.indexOf(keyPatterns[i]) !== -1) return true;
            }
            if (lower.length >= 4) {
                for (let i = 0; i <= lower.length - 4; i++) {
                    const c1 = lower.charCodeAt(i);
                    const c2 = lower.charCodeAt(i + 1);
                    const c3 = lower.charCodeAt(i + 2);
                    const c4 = lower.charCodeAt(i + 3);
                    const isDigitRun = (c1 >= 48 && c1 <= 57) && (c4 >= 48 && c4 <= 57);
                    const isAlphaRun = (c1 >= 97 && c1 <= 122) && (c4 >= 97 && c4 <= 122);
                    if (!isDigitRun && !isAlphaRun) continue;
                    if (c2 === c1 + 1 && c3 === c2 + 1 && c4 === c3 + 1) return true;
                    if (c2 === c1 - 1 && c3 === c2 - 1 && c4 === c3 - 1) return true;
                }
            }
            return false;
        }

        function getFullNameValue() {
            const f = firstNameInput ? firstNameInput.value.trim() : '';
            const m = middleNameInput ? middleNameInput.value.trim() : '';
            const l = lastNameInput ? lastNameInput.value.trim() : '';
            return [f, m, l].filter(Boolean).join(' ').toLowerCase();
        }

        function validateConfirm() {
            if (!confirmInput || !pwdInput || !confirmMsg) return;
            const pwd = pwdInput.value;
            const confirm = confirmInput.value;

            if (!confirm) {
                confirmMsg.style.display = 'none';
                confirmMsg.textContent = '';
                confirmInput.classList.remove('is-valid', 'is-invalid');
                return;
            }

            confirmMsg.style.display = 'block';
            if (pwd === confirm) {
                confirmInput.classList.remove('is-invalid');
                confirmInput.classList.add('is-valid');
                confirmMsg.className = 'small mb-2 fw-medium text-success';
                confirmMsg.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> Passwords match.';
            } else {
                confirmInput.classList.remove('is-valid');
                confirmInput.classList.add('is-invalid');
                confirmMsg.className = 'small mb-2 fw-medium text-danger';
                confirmMsg.innerHTML = '<i class="bi bi-x-circle-fill me-1"></i> Passwords do not match.';
            }
        }

        function validatePassword() {
            const pwd = pwdInput ? pwdInput.value : '';
            const email = emailInput ? emailInput.value.toLowerCase().trim() : '';
            const name = getFullNameValue();
            const pwdLower = pwd.toLowerCase();

            if (!pwd) {
                strengthBar.style.width = '0%';
                strengthBar.className = 'progress-bar';
                strengthText.textContent = 'Not entered';
                strengthText.className = 'fw-bold text-muted';
                pwdInput.classList.remove('is-valid', 'is-invalid');
                validateConfirm();
                return;
            }

            const passLength = pwd.length >= 12;
            const passUpper = /[A-Z]/.test(pwd);
            const passLower = /[a-z]/.test(pwd);
            const passNumber = /[0-9]/.test(pwd);
            const passSpecial = /[^A-Za-z0-9]/.test(pwd);

            const hasRepeat = /(.)\1{2,}/.test(pwd);
            const hasSeq = hasSequentialPattern(pwd);
            const passPattern = !hasRepeat && !hasSeq;

            let passUsername = true;
            if (email.indexOf('@') !== -1) {
                const username = email.split('@')[0];
                const tokens = username.split(/[\._\-\d]+/);
                tokens.push(username.replace(/[^a-z0-9]/g, ''));
                for (let t of tokens) {
                    if (t && t.length >= 3 && pwdLower.indexOf(t) !== -1) {
                        passUsername = false;
                        break;
                    }
                }
            }
            if (passUsername && name) {
                const nameTokens = name.split(/[\s,\.\-_]+/);
                for (let nt of nameTokens) {
                    if (nt && nt.length >= 3 && pwdLower.indexOf(nt) !== -1) {
                        passUsername = false;
                        break;
                    }
                }
            }

            const checks = [passLength, passUpper, passLower, passNumber, passSpecial, passPattern, passUsername];
            const passedCount = checks.filter(Boolean).length;

            if (passedCount <= 2) {
                strengthBar.style.width = '25%';
                strengthBar.className = 'progress-bar bg-danger';
                strengthText.textContent = 'Weak';
                strengthText.className = 'fw-bold text-danger';
            } else if (passedCount <= 4) {
                strengthBar.style.width = '50%';
                strengthBar.className = 'progress-bar bg-warning';
                strengthText.textContent = 'Fair';
                strengthText.className = 'fw-bold text-warning';
            } else if (passedCount < 7) {
                strengthBar.style.width = '75%';
                strengthBar.className = 'progress-bar bg-info';
                strengthText.textContent = 'Good';
                strengthText.className = 'fw-bold text-info';
            } else {
                strengthBar.style.width = '100%';
                strengthBar.className = 'progress-bar bg-success';
                strengthText.textContent = 'Strong';
                strengthText.className = 'fw-bold text-success';
            }

            if (passedCount === 7) {
                pwdInput.classList.remove('is-invalid');
                pwdInput.classList.add('is-valid');
            } else {
                pwdInput.classList.remove('is-valid');
                pwdInput.classList.add('is-invalid');
            }

            validateConfirm();
        }

        if (pwdInput) pwdInput.addEventListener('input', validatePassword);
        if (confirmInput) confirmInput.addEventListener('input', validateConfirm);
        if (emailInput) emailInput.addEventListener('input', validatePassword);
        if (firstNameInput) firstNameInput.addEventListener('input', validatePassword);
        if (middleNameInput) middleNameInput.addEventListener('input', validatePassword);
        if (lastNameInput) lastNameInput.addEventListener('input', validatePassword);
    });
</script>

<?php include 'includes/footer.php'; ?>
