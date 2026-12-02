<?php
/**
 * Graduate Tracer shared module (Phase C)
 * Expects: $conn (mysqli), requireRole() already enforced by caller.
 */

$gt_success = '';
$gt_error = '';
$gt_editing = null;

// Handle CRUD
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $gt_error = 'Invalid form submission.';
    } else {
        $action = trim($_POST['action'] ?? '');
        if ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $user_id = (int)($_POST['user_id'] ?? 0);
            $graduation_year = trim($_POST['graduation_year'] ?? '');
            $graduation_year = ($graduation_year === '') ? null : (int)$graduation_year;
            $employment_status = trim($_POST['employment_status'] ?? 'Unknown');
            $allowed_status = ['Employed','Self-employed','Unemployed','Further Studies','Not Currently Seeking Employment','Unknown'];
            $employer_name = trim($_POST['employer_name'] ?? '');
            $job_position = trim($_POST['job_position'] ?? '');
            $employment_sector = trim($_POST['employment_sector'] ?? '');
            $date_employed = trim($_POST['date_employed'] ?? '');
            $date_employed = ($date_employed === '') ? null : $date_employed;
            $further_studies_status = trim($_POST['further_studies_status'] ?? '');
            $further_studies_institution = trim($_POST['further_studies_institution'] ?? '');
            $contact_info = trim($_POST['contact_info'] ?? '');
            $remarks = trim($_POST['remarks'] ?? '');

            if ($user_id <= 0 || !in_array($employment_status, $allowed_status, true)) {
                $gt_error = 'Please select a valid student and employment status.';
            } elseif ($graduation_year !== null && ($graduation_year < 1900 || $graduation_year > 2100)) {
                $gt_error = 'Please enter a valid graduation year.';
            } else {
                $chk = $conn->prepare("SELECT id FROM users WHERE id = ? AND role = 'student'");
                $chk->bind_param("i", $user_id);
                $chk->execute();
                if ($chk->get_result()->num_rows === 0) {
                    $gt_error = 'Selected user is not a valid student.';
                } else {
                    $chk->close();
                    if ($id > 0) {
                        $stmt = $conn->prepare("UPDATE graduate_tracer SET user_id=?, graduation_year=?, employment_status=?, employer_name=?, job_position=?, employment_sector=?, date_employed=?, further_studies_status=?, further_studies_institution=?, contact_info=?, remarks=? WHERE id=?");
                        $stmt->bind_param("iisssssssssi", $user_id, $graduation_year, $employment_status, $employer_name, $job_position, $employment_sector, $date_employed, $further_studies_status, $further_studies_institution, $contact_info, $remarks, $id);
                    } else {
                        $stmt = $conn->prepare("INSERT INTO graduate_tracer (user_id, graduation_year, employment_status, employer_name, job_position, employment_sector, date_employed, further_studies_status, further_studies_institution, contact_info, remarks) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
                        $stmt->bind_param("iisssssssss", $user_id, $graduation_year, $employment_status, $employer_name, $job_position, $employment_sector, $date_employed, $further_studies_status, $further_studies_institution, $contact_info, $remarks);
                    }
                    if ($stmt->execute()) {
                        $gt_success = 'Graduate tracer record saved.';
                    } else {
                        $gt_error = 'Failed to save record. Duplicate or invalid data.';
                    }
                    $stmt->close();
                }
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $conn->prepare("DELETE FROM graduate_tracer WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                $gt_success = 'Graduate tracer record deleted.';
            } else {
                $gt_error = 'Failed to delete record.';
            }
            $stmt->close();
        }
    }
}

// Edit load
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM graduate_tracer WHERE id = ?");
    $stmt->bind_param("i", $eid);
    $stmt->execute();
    $gt_editing = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Filters
$q = trim($_GET['q'] ?? '');
$status_f = trim($_GET['status'] ?? '');

$sql = "SELECT gt.*, u.full_name, u.student_id, u.program, u.degree_level, u.year_level
        FROM graduate_tracer gt JOIN users u ON gt.user_id = u.id WHERE 1=1";
$params = [];
$types = '';
if ($q !== '') {
    $sql .= " AND (u.full_name LIKE ? OR u.student_id LIKE ?)";
    $params[] = "%$q%"; $params[] = "%$q%"; $types .= 'ss';
}
if ($status_f !== '') {
    $sql .= " AND gt.employment_status = ?";
    $params[] = $status_f; $types .= 's';
}
$sql .= " ORDER BY gt.updated_at DESC, gt.id DESC";
$stmt = $conn->prepare($sql);
if (!empty($types)) { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$gt_records = $stmt->get_result();
$stmt->close();

$students = $conn->query("SELECT id, full_name, student_id FROM users WHERE role='student' ORDER BY full_name ASC");

$gt_csrf = generateCSRFToken();
$gt_base_path = (($_SESSION['role'] ?? '') === 'admin') ? 'admin/graduate_tracer.php' : 'staff/graduate_tracer.php';
$page_title = 'Graduate Tracer';
include __DIR__ . '/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h3 class="fw-bold mb-1" style="color:#0d47a1;">Graduate Tracer</h3>
            <p class="text-muted small mb-0">Track graduate employment and further studies records for institutional monitoring.</p>
        </div>
    </div>

    <?php if ($gt_success): ?>
        <div class="alert alert-success py-2 small"><?php echo sanitize($gt_success); ?></div>
    <?php endif; ?>
    <?php if ($gt_error): ?>
        <div class="alert alert-danger py-2 small"><?php echo sanitize($gt_error); ?></div>
    <?php endif; ?>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body p-3">
            <form method="POST" action="" class="row g-2">
                <input type="hidden" name="csrf_token" value="<?php echo sanitize($gt_csrf); ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?php echo (int)($gt_editing['id'] ?? 0); ?>">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Student *</label>
                    <select name="user_id" class="form-select form-select-sm" required>
                        <option value="">-- Select Student --</option>
                        <?php while ($s = $students->fetch_assoc()): ?>
                            <option value="<?php echo (int)$s['id']; ?>" <?php echo (($gt_editing['user_id'] ?? 0) == $s['id']) ? 'selected' : ''; ?>><?php echo sanitize($s['full_name'] . ' (' . ($s['student_id'] ?: 'N/A') . ')'); ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Graduation Year</label>
                    <input type="number" name="graduation_year" class="form-control form-control-sm" min="1900" max="2100" value="<?php echo sanitize($gt_editing['graduation_year'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Employment Status *</label>
                    <select name="employment_status" class="form-select form-select-sm" required>
                        <?php foreach (['Employed','Self-employed','Unemployed','Further Studies','Not Currently Seeking Employment','Unknown'] as $es): ?>
                            <option value="<?php echo sanitize($es); ?>" <?php echo (($gt_editing['employment_status'] ?? 'Unknown') === $es) ? 'selected' : ''; ?>><?php echo sanitize($es); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Employer / Company</label>
                    <input type="text" name="employer_name" class="form-control form-control-sm" value="<?php echo sanitize($gt_editing['employer_name'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Job Position</label>
                    <input type="text" name="job_position" class="form-control form-control-sm" value="<?php echo sanitize($gt_editing['job_position'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Employment Sector</label>
                    <input type="text" name="employment_sector" class="form-control form-control-sm" value="<?php echo sanitize($gt_editing['employment_sector'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Date Employed</label>
                    <input type="date" name="date_employed" class="form-control form-control-sm" value="<?php echo sanitize($gt_editing['date_employed'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Further Studies Status</label>
                    <input type="text" name="further_studies_status" class="form-control form-control-sm" value="<?php echo sanitize($gt_editing['further_studies_status'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Further Studies Institution</label>
                    <input type="text" name="further_studies_institution" class="form-control form-control-sm" value="<?php echo sanitize($gt_editing['further_studies_institution'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Contact Info</label>
                    <input type="text" name="contact_info" class="form-control form-control-sm" value="<?php echo sanitize($gt_editing['contact_info'] ?? ''); ?>">
                </div>
                <div class="col-md-9">
                    <label class="form-label small fw-semibold">Remarks</label>
                    <input type="text" name="remarks" class="form-control form-control-sm" value="<?php echo sanitize($gt_editing['remarks'] ?? ''); ?>">
                </div>
                <div class="col-md-3 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-sm btn-primary flex-fill">Save</button>
                    <?php if ($gt_editing): ?>
                        <a href="<?php echo url($gt_base_path); ?>" class="btn btn-sm btn-outline-secondary">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body p-3">
            <form method="GET" action="" class="row g-2 align-items-end">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold text-muted mb-1">Search</label>
                    <input type="text" name="q" class="form-control form-control-sm" value="<?php echo sanitize($q); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold text-muted mb-1">Employment Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach (['Employed','Self-employed','Unemployed','Further Studies','Not Currently Seeking Employment','Unknown'] as $es): ?>
                            <option value="<?php echo sanitize($es); ?>" <?php echo $status_f === $es ? 'selected' : ''; ?>><?php echo sanitize($es); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-muted">
                        <tr>
                            <th class="ps-3">Student</th>
                            <th>Program / Degree</th>
                            <th>Grad Year</th>
                            <th>Status</th>
                            <th>Employer / Position</th>
                            <th>Further Studies</th>
                            <th class="pe-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($gt_records->num_rows === 0): ?>
                            <tr><td colspan="7" class="text-center py-4 text-muted">No graduate tracer records found.</td></tr>
                        <?php else: while ($r = $gt_records->fetch_assoc()): ?>
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-semibold small"><?php echo sanitize($r['full_name']); ?></div>
                                    <small class="text-muted"><?php echo sanitize($r['student_id'] ?: 'N/A'); ?></small>
                                </td>
                                <td class="small"><?php echo sanitize($r['program'] ?: 'N/A'); ?><?php if (!empty($r['degree_level'])): ?><br><span class="text-muted"><?php echo sanitize($r['degree_level']); ?></span><?php endif; ?></td>
                                <td class="small"><?php echo sanitize($r['graduation_year'] ?: 'N/A'); ?></td>
                                <td><span class="badge bg-primary-subtle text-primary"><?php echo sanitize($r['employment_status']); ?></span></td>
                                <td class="small"><?php echo sanitize($r['employer_name'] ?: 'N/A'); ?><?php if (!empty($r['job_position'])): ?><br><span class="text-muted"><?php echo sanitize($r['job_position']); ?></span><?php endif; ?></td>
                                <td class="small"><?php echo sanitize($r['further_studies_institution'] ?: ($r['further_studies_status'] ?: 'N/A')); ?></td>
                                <td class="pe-3">
                                    <a href="<?php echo url($gt_base_path . '?edit=' . (int)$r['id']); ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                    <form method="POST" action="" class="d-inline" onsubmit="return confirm('Delete this tracer record?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo sanitize($gt_csrf); ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>