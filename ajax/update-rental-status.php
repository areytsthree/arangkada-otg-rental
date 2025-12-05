<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

header('Content-Type: application/json');

// Check if user is logged in and is admin
if (!isLoggedIn() || !isAdmin()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

// Check request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get rental ID and new status
$rental_id = isset($_REQUEST['id']) ? intval($_REQUEST['id']) : 0;
$new_status = isset($_REQUEST['status']) ? sanitize($_REQUEST['status']) : '';

// Validate inputs
if ($rental_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid rental ID']);
    exit;
}

if (!in_array($new_status, ['pending', 'confirmed', 'in_progress', 'completed', 'cancelled'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid status']);
    exit;
}

// Start transaction
$db->query("START TRANSACTION");

try {
    // Get current rental details
    $rental_query = "SELECT r.*, c.id as car_id, c.status as car_status FROM rentals r 
                     LEFT JOIN cars c ON r.car_id = c.id 
                     WHERE r.id = $rental_id";
    $rental_result = $db->query($rental_query);
    
    if ($rental_result->num_rows === 0) {
        throw new Exception('Rental not found');
    }
    
    $rental = $rental_result->fetch_assoc();
    $old_status = $rental['status'];
    
    // Check if status change is valid
    if (!isValidStatusTransition($old_status, $new_status)) {
        throw new Exception('Invalid status transition from ' . $old_status . ' to ' . $new_status);
    }
    
    // Update rental status
    $update_stmt = $db->prepare("
        UPDATE rentals 
        SET status = ?, updated_by = ?, updated_at = NOW() 
        WHERE id = ?
    ");
    $update_stmt->bind_param("sii", $new_status, $_SESSION['user_id'], $rental_id);
    
    if (!$update_stmt->execute()) {
        throw new Exception('Failed to update rental status: ' . $update_stmt->error);
    }
    
    // Update car status based on rental status
    if ($new_status == 'confirmed' || $new_status == 'in_progress') {
        // Set car to rented
        $car_update = $db->query("UPDATE cars SET status = 'rented' WHERE id = {$rental['car_id']}");
        if (!$car_update) {
            throw new Exception('Failed to update car status');
        }
    } elseif (($new_status == 'completed' || $new_status == 'cancelled') && $rental['car_status'] == 'rented') {
        // Check if car has other active rentals
        $active_rentals_query = "
            SELECT COUNT(*) as count FROM rentals 
            WHERE car_id = {$rental['car_id']} 
            AND status IN ('confirmed', 'in_progress')
            AND id != $rental_id
        ";
        $active_result = $db->query($active_rentals_query);
        $active_count = $active_result->fetch_assoc()['count'];
        
        if ($active_count == 0) {
            // Set car back to available
            $car_update = $db->query("UPDATE cars SET status = 'available' WHERE id = {$rental['car_id']}");
            if (!$car_update) {
                throw new Exception('Failed to update car status');
            }
        }
    }
    
    // Log the status change
    logAction(
        "Changed rental #$rental_id status from $old_status to $new_status",
        'Rentals',
        $rental_id
    );
    
    // Record status change in rental history
    $history_stmt = $db->prepare("
        INSERT INTO rental_status_history 
        (rental_id, old_status, new_status, changed_by, changed_at) 
        VALUES (?, ?, ?, ?, NOW())
    ");
    $history_stmt->bind_param("issi", $rental_id, $old_status, $new_status, $_SESSION['user_id']);
    $history_stmt->execute();
    
    // Send notifications if needed
    sendStatusNotification($rental_id, $old_status, $new_status);
    
    // Commit transaction
    $db->query("COMMIT");
    
    // Return success response
    echo json_encode([
        'success' => true,
        'message' => 'Rental status updated successfully',
        'rental_id' => $rental_id,
        'old_status' => $old_status,
        'new_status' => $new_status,
        'car_updated' => true
    ]);
    
} catch (Exception $e) {
    // Rollback transaction on error
    $db->query("ROLLBACK");
    
    error_log("Status update error: " . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'rental_id' => $rental_id,
        'new_status' => $new_status
    ]);
}

/**
 * Validate status transitions
 */
function isValidStatusTransition($old_status, $new_status) {
    $valid_transitions = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['in_progress', 'cancelled'],
        'in_progress' => ['completed', 'cancelled'],
        'completed' => [], // No further transitions from completed
        'cancelled' => []  // No further transitions from cancelled
    ];
    
    return in_array($new_status, $valid_transitions[$old_status]);
}

/**
 * Send notification about status change
 */
function sendStatusNotification($rental_id, $old_status, $new_status) {
    global $db;
    
    // Get customer and rental details
    $query = "
        SELECT r.*, c.email as customer_email, 
               CONCAT(c.first_name, ' ', c.last_name) as customer_name,
               car.brand, car.model, car.plate_number
        FROM rentals r
        LEFT JOIN customers c ON r.customer_id = c.id
        LEFT JOIN cars car ON r.car_id = car.id
        WHERE r.id = $rental_id
    ";
    
    $result = $db->query($query);
    if ($result->num_rows === 0) return;
    
    $rental = $result->fetch_assoc();
    
    // Prepare notification message
    $subject = "Rental Status Update - " . SITE_NAME;
    $status_display = ucwords(str_replace('_', ' ', $new_status));
    
    $message = "
        <html>
        <head>
            <title>Rental Status Update</title>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #1e3a8a; color: white; padding: 20px; text-align: center; }
                .content { padding: 20px; background: #f8f9fa; }
                .status-badge { 
                    display: inline-block; 
                    padding: 5px 15px; 
                    border-radius: 20px; 
                    font-weight: bold; 
                    margin: 0 10px; 
                }
                .status-pending { background: #ffc107; color: #856404; }
                .status-confirmed { background: #198754; color: white; }
                .status-in_progress { background: #0dcaf0; color: #055160; }
                .status-completed { background: #6c757d; color: white; }
                .status-cancelled { background: #dc3545; color: white; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h2>" . SITE_NAME . "</h2>
                    <h3>Rental Status Update</h3>
                </div>
                <div class='content'>
                    <p>Hello {$rental['customer_name']},</p>
                    <p>Your rental status has been updated:</p>
                    
                    <div style='text-align: center; margin: 20px 0;'>
                        <span class='status-badge status-{$old_status}'>" . 
                        ucwords(str_replace('_', ' ', $old_status)) . 
                        "</span>
                        <i class='fas fa-arrow-right'></i>
                        <span class='status-badge status-{$new_status}'>$status_display</span>
                    </div>
                    
                    <h4>Rental Details:</h4>
                    <table style='width: 100%; border-collapse: collapse;'>
                        <tr>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'><strong>Rental ID:</strong></td>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'>#{$rental_id}</td>
                        </tr>
                        <tr>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'><strong>Car:</strong></td>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'>{$rental['brand']} {$rental['model']} ({$rental['plate_number']})</td>
                        </tr>
                        <tr>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'><strong>Dates:</strong></td>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'>
                                " . date('M d, Y', strtotime($rental['start_date'])) . " - " . 
                                date('M d, Y', strtotime($rental['end_date'])) . "
                            </td>
                        </tr>
                        <tr>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'><strong>Total Amount:</strong></td>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'>₱" . 
                            number_format($rental['total_amount'], 2) . "</td>
                        </tr>
                    </table>
                    
                    <p style='margin-top: 20px;'>
                        <a href='" . SITE_URL . "modules/view-rental.php?id={$rental_id}' 
                           style='background: #1e3a8a; color: white; padding: 10px 20px; 
                                  text-decoration: none; border-radius: 5px; display: inline-block;'>
                            View Rental Details
                        </a>
                    </p>
                    
                    <p>If you have any questions, please contact us.</p>
                    <p>Best regards,<br>" . SITE_NAME . " Team</p>
                </div>
            </div>
        </body>
        </html>
    ";
    
    // In production, send email
    // if (ENVIRONMENT === 'production' && !empty($rental['customer_email'])) {
    //     $headers = "MIME-Version: 1.0" . "\r\n";
    //     $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    //     $headers .= 'From: ' . ADMIN_EMAIL . "\r\n";
        
    //     // Uncomment to actually send email
    //     // mail($rental['customer_email'], $subject, $message, $headers);
    // }
    
    // Also send SMS notification if phone number exists
    if (!empty($rental['customer_mobile'])) {
        // This is where you'd integrate with an SMS gateway
        // For demo, we'll just log it
        error_log("SMS notification would be sent to: {$rental['customer_mobile']}");
    }
    
    // Store notification in database
    $notification_stmt = $db->prepare("
        INSERT INTO notifications 
        (user_id, type, title, message, related_id, created_at) 
        VALUES (?, 'rental_status', ?, ?, ?, NOW())
    ");
    
    $notification_title = "Rental Status Updated to $status_display";
    $notification_message = "Your rental #$rental_id status has been changed to $status_display";
    
    // Find user ID from customer
    $user_query = $db->query("SELECT id FROM users WHERE email = '{$rental['customer_email']}'");
    if ($user_query->num_rows > 0) {
        $user = $user_query->fetch_assoc();
        $notification_stmt->bind_param("issi", $user['id'], $notification_title, $notification_message, $rental_id);
        $notification_stmt->execute();
    }
}
?>