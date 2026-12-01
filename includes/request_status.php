<?php
/**
 * Request Status Update Function
 * Updates the document request status and automatically sends PHPMailer email notification.
 * Safe, idempotent (prevents duplicate emails), and creates in-app notifications.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/mailer.php';

/**
 * Explicit allowlist of standardized document request purposes (Phase B).
 *
 * @return string[]
 */
function getAllowedDocumentRequestPurposes() {
    return [
        'Employment / Job Application',
        'Scholarship Application / Renewal',
        'Board Examination / PRC Licensure',
        'Transfer of Credentials / School Transfer',
        'Further Studies / Graduate School Admission',
        'Government Agency Requirement',
        'Visa / Travel Abroad Application',
        'Student Evaluation / Personal Reference',
        'Other',
    ];
}

/**
 * Validate and format submitted predefined purpose + optional explanation/remarks.
 *
 * @param string $purpose_choice
 * @param string $other_purpose
 * @param string $additional_remarks
 * @return array ['valid' => bool, 'purpose' => string, 'error' => string]
 */
function buildValidatedDocumentPurpose($purpose_choice, $other_purpose = '', $additional_remarks = '') {
    $purpose_choice = trim($purpose_choice);
    $other_purpose = trim($other_purpose);
    $additional_remarks = trim($additional_remarks);

    $allowed = getAllowedDocumentRequestPurposes();
    if ($purpose_choice === '' || !in_array($purpose_choice, $allowed, true)) {
        return ['valid' => false, 'purpose' => '', 'error' => 'Please select a valid purpose from the list.'];
    }

    $str_len = function ($s) {
        return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
    };

    if ($purpose_choice === 'Other') {
        if ($other_purpose === '') {
            return ['valid' => false, 'purpose' => '', 'error' => 'Please specify your purpose when selecting "Other".'];
        }
        if ($str_len($other_purpose) > 255) {
            return ['valid' => false, 'purpose' => '', 'error' => 'The specified "Other" purpose must not exceed 255 characters.'];
        }
        $formatted = 'Other: ' . $other_purpose;
    } else {
        $formatted = $purpose_choice;
    }

    if ($additional_remarks !== '') {
        if ($str_len($additional_remarks) > 300) {
            return ['valid' => false, 'purpose' => '', 'error' => 'Additional remarks must not exceed 300 characters.'];
        }
        $formatted .= ' — Remarks: ' . $additional_remarks;
    }

    return ['valid' => true, 'purpose' => $formatted, 'error' => ''];
}

/**
 * Atomically cancel a student's own Pending document request (Phase B).
 * Prevents race conditions against simultaneous staff processing via conditional UPDATE.
 * Preserves the existing `status` value as 'Pending'.
 *
 * @param int $request_id
 * @param int $student_user_id
 * @param string $cancel_reason
 * @return array ['success' => bool, 'message' => string]
 */
function cancelStudentDocumentRequest($request_id, $student_user_id, $cancel_reason = '') {
    global $conn;

    $request_id = (int)$request_id;
    $student_user_id = (int)$student_user_id;
    $cancel_reason = trim($cancel_reason);

    if ($request_id <= 0 || $student_user_id <= 0) {
        return ['success' => false, 'message' => 'Invalid cancellation request.'];
    }

    $reason_len = function_exists('mb_strlen') ? mb_strlen($cancel_reason, 'UTF-8') : strlen($cancel_reason);
    if ($reason_len > 255) {
        return ['success' => false, 'message' => 'Cancellation reason must not exceed 255 characters.'];
    }

    $reason_val = ($cancel_reason !== '') ? $cancel_reason : null;

    // Atomic conditional update: succeeds ONLY if owned by student, still Pending, and not yet cancelled
    $stmt = $conn->prepare("
        UPDATE document_requests
        SET is_cancelled = 1,
            cancelled_at = NOW(),
            cancel_reason = ?
        WHERE id = ?
          AND user_id = ?
          AND status = 'Pending'
          AND is_cancelled = 0
    ");
    $stmt->bind_param("sii", $reason_val, $request_id, $student_user_id);
    $executed = $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    if (!$executed) {
        return ['success' => false, 'message' => 'Unable to cancel the request at this time. Please try again.'];
    }

    if ($affected === 1) {
        // Fetch tracking info to log an in-app confirmation notification
        $info_stmt = $conn->prepare("
            SELECT dr.tracking_number, dt.document_name
            FROM document_requests dr
            JOIN document_types dt ON dr.document_type_id = dt.id
            WHERE dr.id = ? AND dr.user_id = ?
        ");
        if ($info_stmt) {
            $info_stmt->bind_param("ii", $request_id, $student_user_id);
            $info_stmt->execute();
            $info = $info_stmt->get_result()->fetch_assoc();
            $info_stmt->close();

            if ($info) {
                $notif_msg = "Your document request ({$info['document_name']} - {$info['tracking_number']}) was cancelled.";
                $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                if ($notif_stmt) {
                    $notif_stmt->bind_param("is", $student_user_id, $notif_msg);
                    $notif_stmt->execute();
                    $notif_stmt->close();
                }
            }
        }

        return ['success' => true, 'message' => 'Your document request has been cancelled.'];
    }

    // 0 rows updated: inspect safely to return an accurate message
    $chk = $conn->prepare("SELECT status, is_cancelled FROM document_requests WHERE id = ? AND user_id = ?");
    $chk->bind_param("ii", $request_id, $student_user_id);
    $chk->execute();
    $existing = $chk->get_result()->fetch_assoc();
    $chk->close();

    if (!$existing) {
        return ['success' => false, 'message' => 'Document request not found or you are not authorized to cancel it.'];
    }

    if ((int)$existing['is_cancelled'] === 1) {
        return ['success' => false, 'message' => 'This document request has already been cancelled.'];
    }

    return ['success' => false, 'message' => 'This request can no longer be cancelled because it is already "' . $existing['status'] . '".'];
}

/**
 * Update request status, send student email if status changed to trigger statuses.
 *
 * @param int $request_id
 * @param string $new_status ('Pending', 'Processing', 'Approved', 'Ready for Pickup', 'Completed', 'Rejected')
 * @param string $remarks Optional registrar remarks
 * @return array ['success' => bool, 'message' => string, 'email_sent' => bool, 'email_error' => string]
 */
function updateDocumentRequestStatus($request_id, $new_status, $remarks = '') {
    global $conn;

    // Fetch existing request and student details including fee and requirements
    $sql = "SELECT dr.id, dr.user_id, dr.tracking_number, dr.status, dr.is_cancelled, dr.remarks, dr.last_notified_status,
                   u.full_name, u.email, u.personal_gmail, 
                   dt.document_name, dt.fee, dt.requirements
            FROM document_requests dr
            JOIN users u ON dr.user_id = u.id
            JOIN document_types dt ON dr.document_type_id = dt.id
            WHERE dr.id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $request = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$request) {
        return ['success' => false, 'message' => 'Document request not found.', 'email_sent' => false, 'email_error' => ''];
    }

    if ((int)($request['is_cancelled'] ?? 0) === 1) {
        return ['success' => false, 'message' => 'Cannot update status: this request was cancelled by the student.', 'email_sent' => false, 'email_error' => ''];
    }

    $old_status = $request['status'];
    $last_notified = $request['last_notified_status'];

    // Conditional update prevents racing with a simultaneous student cancellation
    $update_stmt = $conn->prepare("UPDATE document_requests SET status = ?, remarks = ?, updated_at = NOW() WHERE id = ? AND is_cancelled = 0");
    $update_stmt->bind_param("ssi", $new_status, $remarks, $request_id);
    $saved = $update_stmt->execute();
    $affected = $update_stmt->affected_rows;
    $update_stmt->close();

    if (!$saved) {
        return ['success' => false, 'message' => 'Failed to update document status in database.', 'email_sent' => false, 'email_error' => ''];
    }

    if ($affected === 0) {
        $chk = $conn->prepare("SELECT is_cancelled FROM document_requests WHERE id = ?");
        $chk->bind_param("i", $request_id);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();
        $chk->close();
        if (!$row || (int)($row['is_cancelled'] ?? 0) === 1) {
            return ['success' => false, 'message' => 'Cannot update status: this request was cancelled by the student.', 'email_sent' => false, 'email_error' => ''];
        }
    }

    // Build specific in-app notification message
    if ($new_status === 'Ready for Pickup') {
        $notif_msg = "Your requested document ({$request['document_name']} - {$request['tracking_number']}) is ready for pickup. Please proceed to the school cashier to pay the applicable document fee (₱" . number_format($request['fee'] ?? 0, 2) . "). Bring your original official receipt and all required physical documents when claiming your document at the Registrar Office.";
    } elseif ($new_status === 'Completed') {
        $notif_msg = "Your document ({$request['document_name']} - {$request['tracking_number']}) has been successfully released and claimed. Thank you!";
    } else {
        $notif_msg = "Your document request (" . $request['document_name'] . " - " . $request['tracking_number'] . ") status changed to: " . $new_status . ".";
    }

    if (!empty($remarks) && $new_status !== 'Ready for Pickup') {
        $notif_msg .= " Remarks: " . $remarks;
    }

    $notif_stmt = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
    $notif_stmt->bind_param("is", $request['user_id'], $notif_msg);
    $notif_stmt->execute();
    $notif_stmt->close();

    // Trigger statuses for email notifications: Approved, Rejected, Ready for Pickup, Completed
    $email_trigger_statuses = ['Approved', 'Ready for Pickup', 'Rejected', 'Completed'];

    $email_sent = false;
    $email_error = '';

    // Only send email if:
    // 1. Status is in trigger list
    // 2. Status has changed from previous AND hasn't already been notified
    $should_notify = in_array($new_status, $email_trigger_statuses) && ($new_status !== $last_notified);

    if ($should_notify) {
        $recipient = !empty($request['personal_gmail']) ? $request['personal_gmail'] : $request['email'];
        
        $mail_result = sendDocumentStatusEmail(
            $recipient,
            $request['full_name'],
            $request['tracking_number'],
            $request['document_name'],
            $new_status,
            $remarks,
            $request['fee'] ?? 0.00,
            $request['requirements'] ?? ''
        );

        if ($mail_result['success']) {
            $email_sent = true;
            // Record last notified status to prevent duplicate emails
            $track_stmt = $conn->prepare("UPDATE document_requests SET last_notified_status = ? WHERE id = ?");
            $track_stmt->bind_param("si", $new_status, $request_id);
            $track_stmt->execute();
            $track_stmt->close();
        } else {
            $email_error = $mail_result['message'];
        }
    }

    return [
        'success' => true,
        'message' => 'Status updated successfully.',
        'email_sent' => $email_sent,
        'email_error' => $email_error
    ];
}
