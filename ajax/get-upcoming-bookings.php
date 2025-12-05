<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    echo json_encode([]);
    exit;
}

header('Content-Type: application/json');

$seven_days_later = date('Y-m-d', strtotime('+7 days'));

$query = "
    SELECT r.*, 
           CONCAT(cust.first_name, ' ', cust.last_name) as customer_name,
           CONCAT(c.brand, ' ', c.model) as car,
           DATEDIFF(r.end_date, r.start_date) as duration
    FROM rentals r
    LEFT JOIN customers cust ON r.customer_id = cust.id
    LEFT JOIN cars c ON r.car_id = c.id
    WHERE r.start_date BETWEEN CURDATE() AND '$seven_days_later'
    AND r.status IN ('pending', 'confirmed')
    ORDER BY r.start_date ASC
    LIMIT 10
";

$result = $db->query($query);
$bookings = [];

while ($row = $result->fetch_assoc()) {
    $bookings[] = $row;
}

echo json_encode($bookings);
?>