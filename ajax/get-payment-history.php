<?php
require_once '../config/constants.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

$rental_id = isset($_GET['rental_id']) ? intval($_GET['rental_id']) : 0;

if ($rental_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid rental ID']);
    exit;
}

// Get payment history
$query = "
    SELECT p.*, pc.name as category_name,
           CONCAT(u.first_name, ' ', u.last_name) as created_by_name
    FROM payments p
    LEFT JOIN payment_categories pc ON p.category_id = pc.id
    LEFT JOIN users u ON p.created_by = u.id
    WHERE p.rental_id = $rental_id
    ORDER BY p.payment_date DESC
";

$result = $db->query($query);
$payments = [];

while ($row = $result->fetch_assoc()) {
    $payments[] = $row;
}

// Calculate totals
$totals = calculatePaymentTotals($rental_id);

echo json_encode([
    'success' => true,
    'payments' => $payments,
    'totals' => $totals
]);
?>