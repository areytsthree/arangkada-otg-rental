<?php
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] == 'admin';
}

function redirect($url) {
    header("Location: " . $url);
    exit();
}

function sanitize($input) {
    global $db;
    return htmlspecialchars(strip_tags($db->escape($input)));
}

function formatDate($date, $format = 'F d, Y') {
    return date($format, strtotime($date));
}

function formatCurrency($amount) {
    return '₱' . number_format($amount, 2);
}

function logAction($action, $module = null, $record_id = null) {
    global $db;
    
    try {
        $user_id = $_SESSION['user_id'] ?? null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        
        // Set user_id to NULL if empty
        if (empty($user_id) || $user_id == 0) {
            $user_id = null;
        }
        
        $stmt = $db->prepare("INSERT INTO action_trail (user_id, action, module, record_id, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ississ", $user_id, $action, $module, $record_id, $ip, $agent);
        $stmt->execute();
        $stmt->close();
        
    } catch (Exception $e) {
        // Log error to file or error log instead of showing to user
        error_log("Action trail logging failed: " . $e->getMessage());
        // Don't throw the error - it shouldn't break the main functionality
    }
}

function uploadFile($file, $type = 'profile') {
    $target_dir = '';
    switch($type) {
        case 'profile':
            $target_dir = PROFILE_UPLOAD_PATH;
            break;
        case 'car':
            $target_dir = CAR_UPLOAD_PATH;
            break;
        case 'document':
            $target_dir = DOC_UPLOAD_PATH;
            break;
        default:
            return ['success' => false, 'message' => 'Invalid upload type'];
    }
    
    if (!isset($file['name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'File upload error'];
    }
    
    // Validate file size
    if ($file['size'] > MAX_FILE_SIZE) {
        return ['success' => false, 'message' => 'File too large. Maximum size is 5MB'];
    }
    
    // Get file extension
    $fileExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    // Validate file type
    $allowedTypes = ($type == 'document') ? ALLOWED_DOC_TYPES : ALLOWED_IMAGE_TYPES;
    if (!in_array($fileExt, $allowedTypes)) {
        return ['success' => false, 'message' => 'Invalid file type. Allowed: ' . implode(', ', $allowedTypes)];
    }
    
    // Generate unique filename
    $fileName = uniqid() . '_' . time() . '.' . $fileExt;
    $target_file = $target_dir . $fileName;
    
    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $target_file)) {
        return ['success' => true, 'filename' => $fileName];
    } else {
        return ['success' => false, 'message' => 'Failed to upload file'];
    }
}

function getDashboardStats() {
    global $db;
    
    $stats = [];
    
    // Total Cars
    $result = $db->query("SELECT COUNT(*) as total FROM cars");
    $stats['total_cars'] = $result->fetch_assoc()['total'];
    
    // Active Rentals
    $result = $db->query("SELECT COUNT(*) as total FROM rentals WHERE status IN ('confirmed', 'in_progress')");
    $stats['active_rentals'] = $result->fetch_assoc()['total'];
    
    // Revenue This Month
    $currentMonth = date('Y-m');
    $result = $db->query("
        SELECT COALESCE(SUM(total_amount), 0) as revenue 
        FROM rentals 
        WHERE DATE_FORMAT(created_at, '%Y-%m') = '$currentMonth' 
        AND status IN ('completed', 'in_progress')
    ");
    $stats['revenue_month'] = $result->fetch_assoc()['revenue'];
    
    // Pending Bookings
    $result = $db->query("SELECT COUNT(*) as total FROM rentals WHERE status = 'pending'");
    $stats['pending_bookings'] = $result->fetch_assoc()['total'];
    
    return $stats;
}

function getAvailableCars($start_date, $end_date) {
    global $db;
    
    $query = "
        SELECT c.* 
        FROM cars c
        WHERE c.status = 'available'
        AND c.id NOT IN (
            SELECT r.car_id 
            FROM rentals r 
            WHERE (
                r.start_date BETWEEN '$start_date' AND '$end_date'
                OR r.end_date BETWEEN '$start_date' AND '$end_date'
                OR '$start_date' BETWEEN r.start_date AND r.end_date
            )
            AND r.status IN ('confirmed', 'in_progress', 'pending')
        )
    ";
    
    $result = $db->query($query);
    $cars = [];
    while ($row = $result->fetch_assoc()) {
        $cars[] = $row;
    }
    
    return $cars;
}
?>