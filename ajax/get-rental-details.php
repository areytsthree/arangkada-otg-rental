<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$rental_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($rental_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid rental ID']);
    exit;
}

// Get rental details
$query = "
    SELECT r.*, 
           CONCAT(cust.first_name, ' ', cust.last_name) as customer_name,
           cust.email as customer_email,
           cust.mobile_number as customer_mobile,
           c.brand, c.model, c.plate_number,
           CONCAT(u.first_name, ' ', u.last_name) as created_by_name
    FROM rentals r
    LEFT JOIN customers cust ON r.customer_id = cust.id
    LEFT JOIN cars c ON r.car_id = c.id
    LEFT JOIN users u ON r.created_by = u.id
    WHERE r.id = $rental_id
";

$result = $db->query($query);

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Rental not found']);
    exit;
}

$rental = $result->fetch_assoc();

echo json_encode([
    'success' => true,
    'rental' => $rental
]);
?>