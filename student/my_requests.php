<?php
/**
 * My Document Requests (student/my_requests.php)
 * 
 * Shows all document applications submitted by the logged-in student.
 * Clearly highlights requests that are "Ready for Pickup" with instructions:
 * 1. Pay document fee at the campus physical cashier.
 * 2. Bring original official receipt.
 * 3. Bring required physical documents.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/request_status.php';

requireRole('student');

$user_id = $_SESSION['user_id'];

// Handle student request cancellation (POST -> Redirect -> GET)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_request') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        setFlashMessage('danger', 'Invalid submission token. Please reload the page and try again.');
    } else {
        $request_id    = (int)($_POST['request_id'] ?? 0);
        $cancel_reason = trim($_POST['cancel_reason'] ?? '');

        $cancel_result = cancelStudentDocumentRequest($request_id, $user_id, $cancel_reason);
        setFlashMessage($cancel_result['success'] ? 'success' : 'danger', $cancel_result['message']);
    }

    header("Location: " . url('student/my_requests.php'));
    exit();
}

// Fetch all requests for this student ordered by latest first, joining document fee, requirements & instructions
$stmt = $conn->prepare("
    SELECT dr.id, dr.tracking_number, dr.purpose, dr.status, dr.is_cancelled, dr.cancelled_at, dr.cancel_reason,
           dr.remarks, dr.requested_at, dr.updated_at,
           dt.document_name, dt.fee, dt.processing_time, dt.requirements, dt.instructions
    FROM document_requests dr
    JOIN document_types dt ON dr.document_type_id = dt.id
    WHERE dr.user_id = ?
    ORDER BY dr.requested_at DESC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$requests_result = $stmt->get_result();
$stmt->close();

$csrf_token = generateCSRFToken();
$page_title = 'My Document Requests';
include __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <div class="portal-section-header mb-0">
            <h3 class="portal-section-title">My Document Requests</h3>
            <p class="text-muted small mb-0">Track processing statuses, physical claiming requirements, and cashier payment instructions</p>
            <div class="portal-title-bar"></div>
        </div>
    </div>
    <div>
        <a href="<?php echo url('student/request_document.php'); ?>" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>New Application
        </a>
    </div>
</div>

<div class="card shadow-sm border">
    <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
        <span class="fw-semibold text-dark"><i class="bi bi-folder2-open text-primary me-2"></i>Submitted Requests</span>
        <span class="badge bg-light text-dark border px-2 py-1"><?php echo $requests_result->num_rows; ?> Total</span>
    </div>

    <div class="card-body p-0">
        <?php if ($requests_result->num_rows > 0): ?>
            <div class="table-responsive border-0">
                <table class="table align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-3 py-2 text-muted small fw-semibold">Tracking #</th>
                            <th class="py-2 text-muted small fw-semibold">Document</th>
                            <th class="py-2 text-muted small fw-semibold">Cashier Fee</th>
                            <th class="py-2 text-muted small fw-semibold">Purpose</th>
                            <th class="py-2 text-muted small fw-semibold">Status</th>
                            <th class="py-2 text-muted small fw-semibold">Date Submitted</th>
                            <th class="pe-3 py-2 text-muted small fw-semibold text-end">Action & Claiming Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $requests_result->fetch_assoc()): 
                            $is_cancelled = ((int)($row['is_cancelled'] ?? 0) === 1);
                            $can_cancel = ($row['status'] === 'Pending' && !$is_cancelled);
                            $status_class = match($row['status']) {
                                'Pending' => 'badge-pending',
                                'Processing' => 'badge-processing',
                                'Approved' => 'bg-primary text-white',
                                'Ready for Pickup' => 'badge-ready',
                                'Completed' => 'badge-completed',
                                'Rejected' => 'badge-rejected',
                                default => 'bg-secondary text-white'
                            };
                            $fee_val = floatval($row['fee'] ?? 0);
                        ?>
                            <tr class="<?php echo $is_cancelled ? 'table-light text-muted' : ''; ?>">
                                <td class="ps-3">
                                    <code class="fw-bold text-primary font-monospace"><?php echo sanitize($row['tracking_number']); ?></code>
                                </td>
                                <td>
                                    <div class="fw-medium <?php echo $is_cancelled ? 'text-muted' : 'text-dark'; ?>"><?php echo sanitize($row['document_name']); ?></div>
                                    <small class="text-muted"><i class="bi bi-clock me-1"></i>Est: <?php echo sanitize($row['processing_time'] ?? '2-3 Business Days'); ?></small>
                                </td>
                                <td>
                                    <?php if ($fee_val > 0): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle fw-semibold">
                                            ₱<?php echo number_format($fee_val, 2); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border">Free</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted" style="max-width: 200px;" title="<?php echo sanitize($row['purpose']); ?>">
                                    <?php 
                                        $purpose_text = sanitize($row['purpose']);
                                        echo strlen($purpose_text) > 55 ? substr($purpose_text, 0, 55) . '...' : $purpose_text; 
                                    ?>
                                </td>
                                <td>
                                    <?php if ($is_cancelled): ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                            <i class="bi bi-x-circle me-1"></i>Cancelled by Student
                                        </span>
                                        <?php if (!empty($row['cancelled_at'])): ?>
                                            <div class="text-muted mt-1" style="font-size: 11px;">
                                                <?php echo date('M d, Y h:i A', strtotime($row['cancelled_at'])); ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge <?php echo $status_class; ?>">
                                            <?php echo sanitize($row['status']); ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted small">
                                    <?php echo date('M d, Y', strtotime($row['requested_at'])); ?>
                                </td>
                                <td class="pe-3 text-end">
                                    <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                        <button type="button" class="btn btn-sm <?php echo (!$is_cancelled && $row['status'] === 'Ready for Pickup') ? 'btn-success fw-bold' : 'btn-outline-primary'; ?>" 
                                                data-bs-toggle="modal" data-bs-target="#claimModal<?php echo $row['id']; ?>">
                                            <?php if (!$is_cancelled && $row['status'] === 'Ready for Pickup'): ?>
                                                <i class="bi bi-box-seam me-1"></i>How to Claim &rarr;
                                            <?php else: ?>
                                                <i class="bi bi-info-circle me-1"></i>Details
                                            <?php endif; ?>
                                        </button>

                                        <?php if ($can_cancel): ?>
                                            <button type="button" class="btn btn-sm btn-outline-danger"
                                                    data-bs-toggle="modal" data-bs-target="#cancelModal<?php echo $row['id']; ?>">
                                                <i class="bi bi-x-circle me-1"></i>Cancel Request
                                            </button>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Claiming Info Modal -->
                                    <div class="modal fade" id="claimModal<?php echo $row['id']; ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered text-start">
                                            <div class="modal-content">
                                                <div class="modal-header <?php echo (!$is_cancelled && $row['status'] === 'Ready for Pickup') ? 'bg-success text-white' : ''; ?>">
                                                    <h5 class="modal-title fs-6 fw-bold">
                                                        <i class="bi bi-file-earmark-check me-1"></i>Request #<?php echo sanitize($row['tracking_number']); ?>
                                                    </h5>
                                                    <button type="button" class="btn-close <?php echo (!$is_cancelled && $row['status'] === 'Ready for Pickup') ? 'btn-close-white' : ''; ?>" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div class="mb-3 d-flex justify-content-between align-items-center pb-2 border-bottom">
                                                        <div>
                                                            <div class="text-muted small">Document Requested</div>
                                                            <strong class="text-dark"><?php echo sanitize($row['document_name']); ?></strong>
                                                        </div>
                                                        <?php if ($is_cancelled): ?>
                                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2">
                                                                Cancelled by Student
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge <?php echo $status_class; ?> fs-6 px-3 py-2">
                                                                <?php echo sanitize($row['status']); ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>

                                                    <div class="mb-3">
                                                        <span class="text-muted small d-block">Purpose of Request:</span>
                                                        <div class="p-2 bg-light border rounded small text-dark mt-1">
                                                            <?php echo sanitize($row['purpose']); ?>
                                                        </div>
                                                    </div>

                                                    <?php if ($is_cancelled): ?>
                                                        <div class="p-3 bg-danger-subtle border border-danger-subtle rounded-3 mb-3">
                                                            <h6 class="fw-bold text-danger mb-1">
                                                                <i class="bi bi-x-circle-fill me-1"></i>Cancelled by Student
                                                            </h6>
                                                            <?php if (!empty($row['cancelled_at'])): ?>
                                                                <div class="small text-dark mb-1">
                                                                    <strong>Cancelled On:</strong> <?php echo date('F d, Y \a\t h:i A', strtotime($row['cancelled_at'])); ?>
                                                                </div>
                                                            <?php endif; ?>
                                                            <div class="small text-dark mb-0">
                                                                <strong>Reason:</strong> <?php echo !empty($row['cancel_reason']) ? sanitize($row['cancel_reason']) : 'No reason provided.'; ?>
                                                            </div>
                                                        </div>
                                                    <?php elseif ($row['status'] === 'Ready for Pickup'): ?>
                                                        <!-- Highlighted Ready for Pickup instructions -->
                                                        <div class="p-3 bg-success-subtle border border-success-subtle rounded-3 mb-3">
                                                            <h6 class="fw-bold text-success mb-2">
                                                                <i class="bi bi-bell-fill me-1"></i>Your document is prepared and ready for pickup!
                                                            </h6>
                                                            <p class="small text-dark mb-0">
                                                                Please proceed to the <strong>school cashier</strong> to pay the applicable document fee, then present your original official receipt and required physical documents at the Registrar Counter.
                                                            </p>
                                                        </div>

                                                        <div class="card mb-3 border-0 bg-light">
                                                            <div class="card-body p-3">
                                                                <div class="fw-bold small text-uppercase text-dark mb-2">
                                                                    <i class="bi bi-cash-stack text-success me-1"></i>Cashier Payment Summary:
                                                                </div>
                                                                <div class="d-flex justify-content-between align-items-center mb-1 small">
                                                                    <span class="text-muted">Total Amount to Pay at Cashier:</span>
                                                                    <strong class="text-dark fs-6">₱<?php echo number_format($fee_val, 2); ?></strong>
                                                                </div>
                                                                <div class="text-muted" style="font-size: 11px;">
                                                                    *Payment is made in person at the campus Cashier's Office. Keep the physical paper receipt!
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div class="mb-3">
                                                            <div class="fw-bold small text-uppercase text-dark mb-1">
                                                                <i class="bi bi-card-checklist text-primary me-1"></i>Physical Documents to Submit on Claim:
                                                            </div>
                                                            <div class="p-3 bg-white border rounded small text-secondary" style="white-space: pre-line; line-height: 1.5;">
                                                                <?php echo sanitize($row['requirements'] ?: '• Valid Student ID or Government-Issued ID'); ?>
                                                            </div>
                                                        </div>
                                                    <?php else: ?>
                                                        <!-- Non-ready info -->
                                                        <div class="mb-3">
                                                            <span class="text-muted small d-block">Cashier Fee (Pay upon pickup):</span>
                                                            <strong class="text-dark">₱<?php echo number_format($fee_val, 2); ?></strong>
                                                        </div>

                                                        <div class="mb-3">
                                                            <span class="text-muted small d-block">Physical Requirements to Prepare:</span>
                                                            <div class="p-2 bg-light border rounded small mt-1" style="white-space: pre-line;">
                                                                <?php echo sanitize($row['requirements'] ?: '• Valid Student ID or Government ID'); ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>

                                                    <?php if (!empty($row['remarks'])): ?>
                                                        <div class="mb-3">
                                                            <span class="text-muted small d-block">Registrar Staff Remarks:</span>
                                                            <div class="p-2 bg-light border-start border-3 border-primary rounded small text-dark mt-1">
                                                                <?php echo sanitize($row['remarks']); ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>

                                                    <div class="text-muted" style="font-size: 11px;">
                                                        <i class="bi bi-info-circle me-1"></i>Submitted on <?php echo date('F d, Y \a\t h:i A', strtotime($row['requested_at'])); ?>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <?php if (!$is_cancelled && $row['status'] === 'Ready for Pickup'): ?>
                                                        <a href="<?php echo url('student/get_queue.php'); ?>" class="btn btn-sm btn-primary">
                                                            <i class="bi bi-ticket-perforated me-1"></i>Get Queue Ticket for Pickup
                                                        </a>
                                                    <?php endif; ?>
                                                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <?php if ($can_cancel): ?>
                                        <!-- Cancel Request Confirmation Modal -->
                                        <div class="modal fade" id="cancelModal<?php echo $row['id']; ?>" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-dialog-centered text-start">
                                                <div class="modal-content">
                                                    <form method="POST" action="">
                                                        <input type="hidden" name="csrf_token" value="<?php echo sanitize($csrf_token); ?>">
                                                        <input type="hidden" name="action" value="cancel_request">
                                                        <input type="hidden" name="request_id" value="<?php echo (int)$row['id']; ?>">

                                                        <div class="modal-header bg-danger text-white">
                                                            <h5 class="modal-title fs-6 fw-bold">
                                                                <i class="bi bi-exclamation-triangle-fill me-1"></i>Cancel Document Request
                                                            </h5>
                                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <div class="alert alert-warning py-2 small mb-3">
                                                                <i class="bi bi-info-circle-fill me-1"></i>
                                                                <strong>Warning:</strong> Cancelling this request <strong>cannot be undone</strong> through the student portal. If you still need this document later, you will have to submit a new application.
                                                            </div>

                                                            <div class="p-2 bg-light border rounded small mb-3">
                                                                <div><strong>Tracking #:</strong> <span class="font-monospace text-primary"><?php echo sanitize($row['tracking_number']); ?></span></div>
                                                                <div><strong>Document:</strong> <?php echo sanitize($row['document_name']); ?></div>
                                                            </div>

                                                            <div class="mb-2">
                                                                <label for="cancel_reason_<?php echo (int)$row['id']; ?>" class="form-label small fw-semibold">
                                                                    Reason for Cancellation <span class="text-muted fw-normal">(Optional)</span>
                                                                </label>
                                                                <textarea class="form-control form-control-sm" id="cancel_reason_<?php echo (int)$row['id']; ?>"
                                                                          name="cancel_reason" rows="3" maxlength="255"
                                                                          placeholder="Optional: let the Registrar know why you are cancelling (max 255 characters)..."></textarea>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Keep Request</button>
                                                            <button type="submit" class="btn btn-sm btn-danger fw-semibold">
                                                                <i class="bi bi-x-circle me-1"></i>Confirm Cancellation
                                                            </button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state py-5 text-center">
                <div class="d-inline-flex p-3 bg-light text-primary rounded-circle mb-3">
                    <i class="bi bi-inbox fs-1"></i>
                </div>
                <h6 class="fw-bold text-dark mb-1">No Document Requests Found</h6>
                <p class="text-muted small mb-3">You have not submitted any academic document applications yet.</p>
                <a href="<?php echo url('student/request_document.php'); ?>" class="btn btn-primary btn-sm px-3">
                    <i class="bi bi-plus-lg me-1"></i>Submit Document Request
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
