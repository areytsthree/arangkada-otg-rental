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
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get POST data
$rental_id = isset($_POST['rental_id']) ? intval($_POST['rental_id']) : 0;
$amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;
$payment_method = isset($_POST['payment_method']) ? sanitize($_POST['payment_method']) : '';
$reference_number = isset($_POST['reference_number']) ? sanitize($_POST['reference_number']) : '';
$status = isset($_POST['status']) ? sanitize($_POST['status']) : 'paid';
$notes = isset($_POST['notes']) ? sanitize($_POST['notes']) : '';
$payment_date = isset($_POST['payment_date']) ? sanitize($_POST['payment_date']) : date('Y-m-d H:i:s');

// Validate inputs
if ($rental_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid rental ID']);
    exit;
}

if ($amount <= 0) {
    echo json_encode(['success' => false, 'message' => 'Amount must be greater than 0']);
    exit;
}

if (empty($payment_method)) {
    echo json_encode(['success' => false, 'message' => 'Payment method is required']);
    exit;
}

// Validate payment method
$valid_methods = ['Cash', 'Bank Transfer', 'GCash', 'PayMaya', 'Credit Card', 'Debit Card', 'Check', 'Other'];
if (!in_array($payment_method, $valid_methods)) {
    echo json_encode(['success' => false, 'message' => 'Invalid payment method']);
    exit;
}

// Validate status
$valid_statuses = ['pending', 'paid', 'partial', 'refunded', 'cancelled'];
if (!in_array($status, $valid_statuses)) {
    echo json_encode(['success' => false, 'message' => 'Invalid payment status']);
    exit;
}

// Start transaction
$db->query("START TRANSACTION");

try {
    // Check if rental exists
    $rental_query = "SELECT total_amount, status FROM rentals WHERE id = $rental_id";
    $rental_result = $db->query($rental_query);
    
    if ($rental_result->num_rows === 0) {
        throw new Exception('Rental not found');
    }
    
    $rental = $rental_result->fetch_assoc();
    
    // Insert payment
    $stmt = $db->prepare("
        INSERT INTO payments 
        (rental_id, amount, payment_method, reference_number, status, notes, payment_date, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    
    $stmt->bind_param(
        "idsssss", 
        $rental_id, 
        $amount, 
        $payment_method, 
        $reference_number, 
        $status, 
        $notes, 
        $payment_date
    );
    
    if (!$stmt->execute()) {
        throw new Exception('Failed to record payment: ' . $stmt->error);
    }
    
    $payment_id = $db->getInsertId();
    
    // Calculate payment totals
    $totals = calculatePaymentTotals($rental_id);
    
    // Check if rental should be marked as paid
    if ($totals['total_paid'] >= $rental['total_amount'] && $rental['status'] == 'pending') {
        // Update rental status to confirmed if fully paid
        $update_stmt = $db->prepare("UPDATE rentals SET status = 'confirmed' WHERE id = ?");
        $update_stmt->bind_param("i", $rental_id);
        $update_stmt->execute();
    }
    
    // Log the payment
    logAction(
        "Added payment of ₱" . number_format($amount, 2) . " for rental #$rental_id",
        'Payments',
        $payment_id
    );
    
    // Send payment notification
    sendPaymentNotification($rental_id, $payment_id, $amount, $payment_method);
    
    // Record payment receipt if needed
    if (isset($_FILES['receipt']) && $_FILES['receipt']['error'] === UPLOAD_ERR_OK) {
        $receipt_upload = uploadFile($_FILES['receipt'], 'documents');
        if ($receipt_upload['success']) {
            $db->query("UPDATE payments SET receipt_path = '{$receipt_upload['filename']}' WHERE id = $payment_id");
        }
    }
    
    // Commit transaction
    $db->query("COMMIT");
    
    // Return success response with updated totals
    echo json_encode([
        'success' => true,
        'message' => 'Payment recorded successfully',
        'payment_id' => $payment_id,
        'payment' => [
            'id' => $payment_id,
            'amount' => $amount,
            'payment_method' => $payment_method,
            'reference_number' => $reference_number,
            'status' => $status,
            'payment_date' => $payment_date,
            'notes' => $notes
        ],
        'totals' => $totals,
        'rental_updated' => ($totals['total_paid'] >= $rental['total_amount'] && $rental['status'] == 'pending')
    ]);
    
} catch (Exception $e) {
    // Rollback transaction on error
    $db->query("ROLLBACK");
    
    error_log("Payment recording error: " . $e->getMessage());
    
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'rental_id' => $rental_id
    ]);
}

/**
 * Calculate payment totals for a rental
 */
function calculatePaymentTotals($rental_id) {
    global $db;
    
    $query = "
        SELECT 
            COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) as total_paid,
            COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) as total_pending,
            COALESCE(SUM(CASE WHEN status = 'partial' THEN amount ELSE 0 END), 0) as total_partial,
            COALESCE(SUM(CASE WHEN status = 'refunded' THEN amount ELSE 0 END), 0) as total_refunded,
            COUNT(*) as payment_count
        FROM payments 
        WHERE rental_id = $rental_id
    ";
    
    $result = $db->query($query);
    $totals = $result->fetch_assoc();
    
    // Get rental total
    $rental_query = "SELECT total_amount FROM rentals WHERE id = $rental_id";
    $rental_result = $db->query($rental_query);
    $rental = $rental_result->fetch_assoc();
    
    $totals['rental_total'] = $rental['total_amount'];
    $totals['balance'] = $rental['total_amount'] - $totals['total_paid'];
    $totals['percentage_paid'] = $rental['total_amount'] > 0 ? 
        ($totals['total_paid'] / $rental['total_amount'] * 100) : 0;
    
    return $totals;
}

/**
 * Send payment notification
 */
function sendPaymentNotification($rental_id, $payment_id, $amount, $method) {
    global $db;
    
    // Get rental and customer details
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
    $subject = "Payment Received - " . SITE_NAME;
    $amount_formatted = "₱" . number_format($amount, 2);
    
    $message = "
        <html>
        <head>
            <title>Payment Notification</title>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #198754; color: white; padding: 20px; text-align: center; }
                .content { padding: 20px; background: #f8f9fa; }
                .payment-details { 
                    background: white; 
                    padding: 20px; 
                    border-radius: 5px; 
                    border: 1px solid #dee2e6;
                    margin: 20px 0;
                }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h2>" . SITE_NAME . "</h2>
                    <h3>Payment Received</h3>
                </div>
                <div class='content'>
                    <p>Hello {$rental['customer_name']},</p>
                    <p>We have received your payment. Thank you!</p>
                    
                    <div class='payment-details'>
                        <h4>Payment Details:</h4>
                        <table style='width: 100%; border-collapse: collapse;'>
                            <tr>
                                <td style='padding: 8px; border-bottom: 1px solid #ddd;'><strong>Payment ID:</strong></td>
                                <td style='padding: 8px; border-bottom: 1px solid #ddd;'>#{$payment_id}</td>
                            </tr>
                            <tr>
                                <td style='padding: 8px; border-bottom: 1px solid #ddd;'><strong>Amount:</strong></td>
                                <td style='padding: 8px; border-bottom: 1px solid #ddd;'>{$amount_formatted}</td>
                            </tr>
                            <tr>
                                <td style='padding: 8px; border-bottom: 1px solid #ddd;'><strong>Method:</strong></td>
                                <td style='padding: 8px; border-bottom: 1px solid #ddd;'>{$method}</td>
                            </tr>
                            <tr>
                                <td style='padding: 8px; border-bottom: 1px solid #ddd;'><strong>Date:</strong></td>
                                <td style='padding: 8px; border-bottom: 1px solid #ddd;'>" . 
                                date('F d, Y H:i:s') . "</td>
                            </tr>
                            <tr>
                                <td style='padding: 8px;'><strong>Rental ID:</strong></td>
                                <td style='padding: 8px;'>#{$rental_id}</td>
                            </tr>
                        </table>
                    </div>
                    
                    <h4>Rental Summary:</h4>
                    <table style='width: 100%; border-collapse: collapse;'>
                        <tr>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'><strong>Car:</strong></td>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'>
                                {$rental['brand']} {$rental['model']} ({$rental['plate_number']})
                            </td>
                        </tr>
                        <tr>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'><strong>Total Amount:</strong></td>
                            <td style='padding: 8px; border-bottom: 1px solid #ddd;'>
                                ₱" . number_format($rental['total_amount'], 2) . "
                            </td>
                        </tr>
                    </table>
                    
                    <p style='margin-top: 20px;'>
                        <a href='" . SITE_URL . "modules/view-rental.php?id={$rental_id}' 
                           style='background: #198754; color: white; padding: 10px 20px; 
                                  text-decoration: none; border-radius: 5px; display: inline-block;'>
                            View Rental Details
                        </a>
                    </p>
                    
                    <p>If you have any questions about this payment, please contact us.</p>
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
    
    // Store notification in database
    $notification_stmt = $db->prepare("
        INSERT INTO notifications 
        (user_id, type, title, message, related_id, created_at) 
        VALUES (?, 'payment_received', ?, ?, ?, NOW())
    ");
    
    $notification_title = "Payment Received - {$amount_formatted}";
    $notification_message = "Payment of {$amount_formatted} received for rental #{$rental_id}";
    
    // Find user ID from customer
    $user_query = $db->query("SELECT id FROM users WHERE email = '{$rental['customer_email']}'");
    if ($user_query->num_rows > 0) {
        $user = $user_query->fetch_assoc();
        $notification_stmt->bind_param("issi", $user['id'], $notification_title, $notification_message, $payment_id);
        $notification_stmt->execute();
    }
    
    // Also send SMS notification if phone number exists
    if (!empty($rental['customer_mobile'])) {
        $sms_message = "Payment of {$amount_formatted} received for your rental #{$rental_id}. Thank you! - " . SITE_NAME;
        sendSMSNotification($rental['customer_mobile'], $sms_message);
    }
}

/**
 * Send SMS notification
 */
function sendSMSNotification($phone_number, $message) {
    // This is where you'd integrate with an SMS gateway
    // For demo, we'll just log it
    error_log("SMS to {$phone_number}: {$message}");
    
    // Example using a hypothetical SMS API:
    /*
    $api_key = 'YOUR_SMS_API_KEY';
    $url = 'https://api.sms-gateway.com/send';
    
    $data = [
        'api_key' => $api_key,
        'to' => $phone_number,
        'message' => $message,
        'sender' => SITE_NAME
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    // Log SMS response
    error_log("SMS Response: " . $response);
    */
    
    // Store SMS log in database
    global $db;
    $stmt = $db->prepare("
        INSERT INTO sms_logs 
        (phone_number, message, status, sent_at) 
        VALUES (?, ?, 'sent', NOW())
    ");
    $stmt->bind_param("ss", $phone_number, $message);
    $stmt->execute();
}
?>