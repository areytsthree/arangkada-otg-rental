<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('../login.php');
}

$page = 'rent-list';
$message = '';
$error = '';

// Handle new rental
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'];
    
    if ($action == 'new_rental') {
        // Customer information
        $customer_first_name = sanitize($_POST['customer_first_name']);
        $customer_last_name = sanitize($_POST['customer_last_name']);
        $customer_email = sanitize($_POST['customer_email']);
        $customer_mobile = sanitize($_POST['customer_mobile']);
        $customer_address = sanitize($_POST['customer_address']);
        
        // Check if customer exists
        $customer_check = $db->query("SELECT id FROM customers WHERE mobile_number = '$customer_mobile'");
        if ($customer_check->num_rows > 0) {
            $customer = $customer_check->fetch_assoc();
            $customer_id = $customer['id'];
        } else {
            // Create new customer
            $stmt = $db->prepare("INSERT INTO customers (first_name, last_name, email, mobile_number, address) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $customer_first_name, $customer_last_name, $customer_email, $customer_mobile, $customer_address);
            if ($stmt->execute()) {
                $customer_id = $db->getInsertId();
                
                // Upload documents
                if (!empty($_FILES['valid_id']['name'])) {
                    $valid_id = uploadFile($_FILES['valid_id'], 'document');
                    if ($valid_id['success']) {
                        $db->query("UPDATE customers SET valid_id_path = '{$valid_id['filename']}' WHERE id = $customer_id");
                    }
                }
                
                if (!empty($_FILES['billing_proof']['name'])) {
                    $billing_proof = uploadFile($_FILES['billing_proof'], 'document');
                    if ($billing_proof['success']) {
                        $db->query("UPDATE customers SET billing_proof_path = '{$billing_proof['filename']}' WHERE id = $customer_id");
                    }
                }
            } else {
                $error = 'Failed to create customer: ' . $stmt->error;
            }
        }
        
        if (!isset($error) || empty($error)) {
            // Rental information
            $car_id = intval($_POST['car_id']);
            $start_date = sanitize($_POST['start_date']);
            $end_date = sanitize($_POST['end_date']);
            $hours = intval($_POST['hours']);
            $destination = sanitize($_POST['destination']);
            $rate = floatval($_POST['rate']);
            $per_rate_total = floatval($_POST['per_rate_total']);
            $reservation_fee = floatval($_POST['reservation_fee']);
            $additional_fees = floatval($_POST['additional_fees']);
            $discount = floatval($_POST['discount']);
            $commission = floatval($_POST['commission']);
            $renter = sanitize($_POST['renter']);
            $total_amount = floatval($_POST['total_amount']);
            $status = 'pending';
            $notes = sanitize($_POST['notes']);
            
            // Check car availability
            $car_check = $db->query("
                SELECT * FROM cars 
                WHERE id = $car_id 
                AND status = 'available'
                AND id NOT IN (
                    SELECT car_id FROM rentals 
                    WHERE (
                        start_date BETWEEN '$start_date' AND '$end_date'
                        OR end_date BETWEEN '$start_date' AND '$end_date'
                        OR '$start_date' BETWEEN start_date AND end_date
                    )
                    AND status IN ('confirmed', 'in_progress')
                )
            ");
            
            if ($car_check->num_rows > 0) {
                // Create rental
                $stmt = $db->prepare("
                    INSERT INTO rentals (
                        customer_id, car_id, start_date, end_date, hours, destination,
                        rate, per_rate_total, reservation_fee, additional_fees, discount,
                        commission, renter, total_amount, status, notes, created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                
                $stmt->bind_param(
                    "iissisddddddssssi",
                    $customer_id, $car_id, $start_date, $end_date, $hours, $destination,
                    $rate, $per_rate_total, $reservation_fee, $additional_fees, $discount,
                    $commission, $renter, $total_amount, $status, $notes, $_SESSION['user_id']
                );
                
                if ($stmt->execute()) {
                    $rental_id = $db->getInsertId();
                    
                    // Update car status if confirmed
                    if ($status == 'confirmed') {
                        $db->query("UPDATE cars SET status = 'rented' WHERE id = $car_id");
                    }
                    
                    // Create initial payment record
                    $payment_stmt = $db->prepare("
                        INSERT INTO payments (rental_id, amount, payment_method, status, notes)
                        VALUES (?, ?, ?, 'pending', 'Initial reservation')
                    ");
                    $payment_amount = $reservation_fee > 0 ? $reservation_fee : ($total_amount * 0.3);
                    $payment_stmt->bind_param("ids", $rental_id, $payment_amount, $renter);
                    $payment_stmt->execute();
                    
                    logAction("Created new rental #$rental_id", 'Rentals', $rental_id);
                    $message = 'Rental created successfully!';
                    
                    // Redirect to view page
                    echo "<script>window.location.href = 'rent-list.php?action=view&id=$rental_id';</script>";
                    exit();
                } else {
                    $error = 'Failed to create rental: ' . $stmt->error;
                }
            } else {
                $error = 'Selected car is not available for the chosen dates';
            }
        }
    }
}

// Handle status update
if (isset($_GET['update_status'])) {
    $rental_id = intval($_GET['update_status']);
    $new_status = sanitize($_GET['status']);
    
    // Get rental info
    $rental = $db->query("SELECT car_id, status FROM rentals WHERE id = $rental_id")->fetch_assoc();
    
    $stmt = $db->prepare("UPDATE rentals SET status = ?, updated_by = ?, updated_at = NOW() WHERE id = ?");
    $stmt->bind_param("sii", $new_status, $_SESSION['user_id'], $rental_id);
    
    if ($stmt->execute()) {
        // Update car status
        $car_id = $rental['car_id'];
        if ($new_status == 'confirmed' || $new_status == 'in_progress') {
            $db->query("UPDATE cars SET status = 'rented' WHERE id = $car_id");
        } elseif ($new_status == 'completed' || $new_status == 'cancelled') {
            // Check if car has other active rentals
            $active_rentals = $db->query("
                SELECT COUNT(*) as count FROM rentals 
                WHERE car_id = $car_id 
                AND status IN ('confirmed', 'in_progress')
                AND id != $rental_id
            ")->fetch_assoc()['count'];
            
            if ($active_rentals == 0) {
                $db->query("UPDATE cars SET status = 'available' WHERE id = $car_id");
            }
        }
        
        logAction("Updated rental #$rental_id status to $new_status", 'Rentals', $rental_id);
        $message = "Rental status updated to $new_status";
    } else {
        $error = 'Failed to update status: ' . $stmt->error;
    }
}

// Get rentals list
$filter = isset($_GET['filter']) ? sanitize($_GET['filter']) : 'all';
$where = "1=1";

if ($filter == 'pending') {
    $where .= " AND r.status = 'pending'";
} elseif ($filter == 'confirmed') {
    $where .= " AND r.status = 'confirmed'";
} elseif ($filter == 'in_progress') {
    $where .= " AND r.status = 'in_progress'";
} elseif ($filter == 'completed') {
    $where .= " AND r.status = 'completed'";
} elseif ($filter == 'cancelled') {
    $where .= " AND r.status = 'cancelled'";
}

$query = "
    SELECT r.*, 
           CONCAT(cust.first_name, ' ', cust.last_name) as customer_name,
           c.brand, c.model, c.plate_number,
           CONCAT(u.first_name, ' ', u.last_name) as created_by_name
    FROM rentals r
    LEFT JOIN customers cust ON r.customer_id = cust.id
    LEFT JOIN cars c ON r.car_id = c.id
    LEFT JOIN users u ON r.created_by = u.id
    WHERE $where
    ORDER BY r.created_at DESC
";

$rentals_result = $db->query($query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rent List | <?php echo SITE_NAME; ?></title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <!-- Select2 -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .rental-status {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .status-pending { background-color: #fff3cd; color: #856404; }
        .status-confirmed { background-color: #d1e7dd; color: #0f5132; }
        .status-in_progress { background-color: #cff4fc; color: #055160; }
        .status-completed { background-color: #d1e7dd; color: #0f5132; }
        .status-cancelled { background-color: #f8d7da; color: #721c24; }
        
        .rental-card {
            border-left: 4px solid;
            margin-bottom: 15px;
            transition: all 0.3s;
        }
        
        .rental-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .rental-card.pending { border-left-color: #ffc107; }
        .rental-card.confirmed { border-left-color: #198754; }
        .rental-card.in_progress { border-left-color: #0dcaf0; }
        .rental-card.completed { border-left-color: #198754; }
        .rental-card.cancelled { border-left-color: #dc3545; }
        
        .customer-info {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .customer-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #3b82f6, #1e3a8a);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }
        
        .filter-buttons .btn {
            margin-right: 5px;
            margin-bottom: 5px;
        }
        
        .total-amount {
            font-size: 18px;
            font-weight: bold;
            color: #198754;
        }
        
        .days-badge {
            background: #e9ecef;
            color: #495057;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 12px;
        }
        
        .form-section {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .form-section h6 {
            color: #1e3a8a;
            border-bottom: 2px solid #3b82f6;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../includes/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2"><i class="fas fa-list"></i> Rent List</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newRentalModal">
                            <i class="fas fa-plus"></i> New Rental
                        </button>
                        &nbsp;&nbsp;&nbsp;
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#bulkNotesModal">
                            <i class="fas fa-plus"></i> Bulk Notes
                        </button>
                    </div>
                </div>
                
                <?php if ($message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle"></i> <?php echo $message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>
                
                <!-- Filter Buttons -->
                <div class="filter-buttons mb-4">
                    <a href="?filter=all" class="btn btn-sm <?php echo $filter == 'all' ? 'btn-primary' : 'btn-outline-primary'; ?>">
                        All Rentals
                    </a>
                    <a href="?filter=pending" class="btn btn-sm <?php echo $filter == 'pending' ? 'btn-warning' : 'btn-outline-warning'; ?>">
                        <i class="fas fa-clock"></i> Pending
                    </a>
                    <a href="?filter=confirmed" class="btn btn-sm <?php echo $filter == 'confirmed' ? 'btn-success' : 'btn-outline-success'; ?>">
                        <i class="fas fa-check"></i> Confirmed
                    </a>
                    <a href="?filter=in_progress" class="btn btn-sm <?php echo $filter == 'in_progress' ? 'btn-info' : 'btn-outline-info'; ?>">
                        <i class="fas fa-car"></i> In Progress
                    </a>
                    <a href="?filter=completed" class="btn btn-sm <?php echo $filter == 'completed' ? 'btn-secondary' : 'btn-outline-secondary'; ?>">
                        <i class="fas fa-flag-checkered"></i> Completed
                    </a>
                    <a href="?filter=cancelled" class="btn btn-sm <?php echo $filter == 'cancelled' ? 'btn-danger' : 'btn-outline-danger'; ?>">
                        <i class="fas fa-times"></i> Cancelled
                    </a>
                </div>
                
                <!-- Rentals List -->
                <div class="card shadow">
                    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-list-alt"></i> Rentals</h5>
                        <span class="badge bg-light text-dark">
                            <?php echo $rentals_result->num_rows; ?> rental(s)
                        </span>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="rentalsTable" class="table table-hover">
                                <thead>
                                    <tr>
                                        <th width="50">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="selectAll">
                                            </div>
                                        </th>
                                        <th>ID</th>
                                        <th>Customer</th>
                                        <th>Car</th>
                                        <th>Dates</th>
                                        <th>Duration</th>
                                        <th>Total Amount</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($rental = $rentals_result->fetch_assoc()): ?>
                                    <?php
                                    $start_date = new DateTime($rental['start_date']);
                                    $end_date = new DateTime($rental['end_date']);
                                    $duration = $start_date->diff($end_date)->days;
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="form-check">
                                                <input class="form-check-input rental-checkbox" 
                                                    type="checkbox" 
                                                    value="<?php echo $rental['id']; ?>"
                                                    data-status="<?php echo $rental['status']; ?>">
                                            </div>
                                        </td>
                                        <td>#<?php echo str_pad($rental['id'], 5, '0', STR_PAD_LEFT); ?></td>
                                        <td>
                                            <div class="customer-info">
                                                <div class="customer-avatar">
                                                    <?php echo strtoupper(substr($rental['customer_name'], 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <strong><?php echo $rental['customer_name']; ?></strong><br>
                                                    <small class="text-muted"><?php echo $rental['customer_email'] ?? 'No email'; ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <strong><?php echo $rental['brand'] . ' ' . $rental['model']; ?></strong><br>
                                            <small class="text-muted"><?php echo $rental['plate_number']; ?></small>
                                        </td>
                                        <td>
                                            <?php echo date('M d, Y', strtotime($rental['start_date'])); ?><br>
                                            <small>to <?php echo date('M d, Y', strtotime($rental['end_date'])); ?></small>
                                        </td>
                                        <td>
                                            <span class="days-badge">
                                                <i class="far fa-calendar"></i> <?php echo $duration; ?> day(s)
                                            </span><br>
                                            <small><?php echo $rental['hours']; ?> hrs/day</small>
                                        </td>
                                        <td class="total-amount">
                                            <?php echo formatCurrency($rental['total_amount']); ?>
                                        </td>
                                        <td>
                                            <span class="rental-status status-<?php echo $rental['status']; ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $rental['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php echo date('M d, Y', strtotime($rental['created_at'])); ?><br>
                                            <small>by <?php echo $rental['created_by_name']; ?></small>
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <a href="../modules/view-rental.php?id=<?php echo $rental['id']; ?>" 
                                                class="btn btn-sm btn-info" 
                                                data-bs-toggle="tooltip" 
                                                title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="?action=edit&id=<?php echo $rental['id']; ?>" 
                                                class="btn btn-sm btn-warning"
                                                data-bs-toggle="tooltip"
                                                title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="../print-contract.php?id=<?php echo $rental['id']; ?>" 
                                                target="_blank"
                                                class="btn btn-sm btn-success"
                                                data-bs-toggle="tooltip"
                                                title="Print Contract">
                                                    <i class="fas fa-print"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Add this modal before the closing body tag -->
    <!-- Bulk Notes Modal -->
    <div class="modal fade" id="bulkNotesModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-sticky-note"></i> Add Notes for Bulk Action</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="bulkNotes" class="form-label">Notes (Optional)</label>
                        <textarea class="form-control" id="bulkNotes" rows="4" 
                                placeholder="Add notes for this bulk action..."></textarea>
                        <div class="form-text">These notes will be recorded in the action history.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Save Notes</button>
                </div>
            </div>
        </div>
    </div>

    <!-- New Rental Modal -->
    <div class="modal fade" id="newRentalModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form method="POST" action="" enctype="multipart/form-data" id="rentalForm">
                    <div class="modal-header bg-primary text-white">
                        <!-- <h5 class="modal-title"><i class="fas fa-plus"></i> New Rental</h5> -->
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="new_rental">
                        
                        <!-- Customer Information -->
                        <div class="form-section">
                            <h6><i class="fas fa-user"></i> Customer Information</h6>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="customer_first_name" class="form-label">First Name *</label>
                                    <input type="text" class="form-control" id="customer_first_name" name="customer_first_name" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="customer_last_name" class="form-label">Last Name *</label>
                                    <input type="text" class="form-control" id="customer_last_name" name="customer_last_name" required>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="customer_email" class="form-label">Email Address</label>
                                    <input type="email" class="form-control" id="customer_email" name="customer_email">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="customer_mobile" class="form-label">Mobile Number *</label>
                                    <input type="tel" class="form-control" id="customer_mobile" name="customer_mobile" pattern="[0-9]{11}" required>
                                    <small class="text-muted">11 digits (e.g., 09123456789)</small>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="customer_address" class="form-label">Home Address</label>
                                <textarea class="form-control" id="customer_address" name="customer_address" rows="2"></textarea>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="valid_id" class="form-label">Valid ID</label>
                                    <input type="file" class="form-control" id="valid_id" name="valid_id" accept=".pdf,.jpg,.jpeg,.png">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="billing_proof" class="form-label">Proof of Billing</label>
                                    <input type="file" class="form-control" id="billing_proof" name="billing_proof" accept=".pdf,.jpg,.jpeg,.png">
                                </div>
                            </div>
                        </div>
                        
                        <!-- Rental Details -->
                        <div class="form-section">
                            <h6><i class="fas fa-calendar-alt"></i> Rental Details</h6>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="start_date" class="form-label">Start Date *</label>
                                    <input type="date" class="form-control" id="start_date" name="start_date" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="end_date" class="form-label">End Date *</label>
                                    <input type="date" class="form-control" id="end_date" name="end_date" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="hours" class="form-label">Hours per Day *</label>
                                    <select class="form-select" id="hours" name="hours" required>
                                        <option value="6">6 hours</option>
                                        <option value="12">12 hours</option>
                                        <option value="24" selected>24 hours</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="destination" class="form-label">Destination</label>
                                <input type="text" class="form-control" id="destination" name="destination" placeholder="Where will the car be used?">
                            </div>
                            <div class="mb-3">
                                <label for="car_id" class="form-label">Select Car *</label>
                                <select class="form-select" id="car_id" name="car_id" required>
                                    <option value="">Select a car</option>
                                    <?php
                                    $cars = $db->query("SELECT id, brand, model, plate_number, daily_rate FROM cars WHERE status = 'available' ORDER BY brand");
                                    while ($car = $cars->fetch_assoc()) {
                                        echo '<option value="' . $car['id'] . '" data-rate="' . $car['daily_rate'] . '">';
                                        echo $car['brand'] . ' ' . $car['model'] . ' (' . $car['plate_number'] . ') - ₱' . $car['daily_rate'] . '/day';
                                        echo '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        
                        <!-- Pricing -->
                        <div class="form-section">
                            <h6><i class="fas fa-money-bill-wave"></i> Pricing</h6>
                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <label for="rate" class="form-label">Daily Rate (₱) *</label>
                                    <input type="number" class="form-control" id="rate" name="rate" step="0.01" required readonly>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="per_rate_total" class="form-label">Rate Total (₱)</label>
                                    <input type="number" class="form-control" id="per_rate_total" name="per_rate_total" step="0.01" readonly>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="reservation_fee" class="form-label">Reservation Fee (₱)</label>
                                    <input type="number" class="form-control" id="reservation_fee" name="reservation_fee" step="0.01" value="0.00">
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="additional_fees" class="form-label">Additional Fees (₱)</label>
                                    <input type="number" class="form-control" id="additional_fees" name="additional_fees" step="0.01" value="0.00">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <label for="discount" class="form-label">Discount (₱)</label>
                                    <input type="number" class="form-control" id="discount" name="discount" step="0.01" value="0.00">
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="commission" class="form-label">Commission (₱)</label>
                                    <input type="number" class="form-control" id="commission" name="commission" step="0.01" value="0.00">
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="renter" class="form-label">Renter *</label>
                                    <select class="form-select" id="renter" name="renter" required>
                                        <option value="AOTGPH" selected>AOTGPH</option>
                                        <option value="1816">1816</option>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="total_amount" class="form-label">Total Amount (₱) *</label>
                                    <input type="number" class="form-control" id="total_amount" name="total_amount" step="0.01" required readonly>
                                    <div class="form-text text-end" id="total_display">₱0.00</div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Notes -->
                        <div class="form-section">
                            <h6><i class="fas fa-sticky-note"></i> Additional Information</h6>
                            <div class="mb-3">
                                <label for="notes" class="form-label">Notes</label>
                                <textarea class="form-control" id="notes" name="notes" rows="3" placeholder="Any additional information or special requests..."></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Create Rental</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <!-- DataTables -->
    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
    <!-- Select2 -->
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <!-- Custom JS -->
    <script src="../assets/js/main.js"></script>
    
    <script>
        
        $(document).ready(function() {
            // Initialize DataTable
            $('#rentalsTable').DataTable({
                pageLength: 10,
                order: [[0, 'desc']]
            });
            
            // Initialize Select2
            $('#car_id').select2({
                dropdownParent: $('#newRentalModal'),
                placeholder: 'Select a car',
                width: '100%'
            });
            
            // Car selection change
            $('#car_id').change(function() {
                const selectedOption = $(this).find(':selected');
                const rate = selectedOption.data('rate');
                $('#rate').val(rate);
                calculateTotal();
            });
            
            // Date change handlers
            $('#start_date, #end_date, #hours').change(function() {
                calculateTotal();
            });
            
            // Price input handlers
            $('#reservation_fee, #additional_fees, #discount, #commission').on('input', function() {
                calculateTotal();
            });
            
            // Calculate total function
            function calculateTotal() {
                const rate = parseFloat($('#rate').val()) || 0;
                const startDate = new Date($('#start_date').val());
                const endDate = new Date($('#end_date').val());
                const hours = parseInt($('#hours').val()) || 24;
                
                let days = 1;
                if ($('#start_date').val() && $('#end_date').val()) {
                    const timeDiff = endDate - startDate;
                    days = Math.ceil(timeDiff / (1000 * 3600 * 24)) || 1;
                }
                
                let rateTotal = 0;
                if (hours === 24) {
                    rateTotal = rate * days;
                } else {
                    rateTotal = rate * (hours / 24) * days;
                }
                
                $('#per_rate_total').val(rateTotal.toFixed(2));
                
                const reservationFee = parseFloat($('#reservation_fee').val()) || 0;
                const additionalFees = parseFloat($('#additional_fees').val()) || 0;
                const discount = parseFloat($('#discount').val()) || 0;
                const commission = parseFloat($('#commission').val()) || 0;
                
                let total = rateTotal + reservationFee + additionalFees - discount + commission;
                if (total < 0) total = 0;
                
                $('#total_amount').val(total.toFixed(2));
                $('#total_display').text('₱' + total.toLocaleString('en-PH', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }));
            }
            
            // Set minimum date to today
            const today = new Date().toISOString().split('T')[0];
            $('#start_date').attr('min', today);
            $('#end_date').attr('min', today);
            
            // Update end date min when start date changes
            $('#start_date').change(function() {
                $('#end_date').attr('min', $(this).val());
                if ($('#end_date').val() && $('#end_date').val() < $(this).val()) {
                    $('#end_date').val($(this).val());
                }
            });
            
            // Mobile number validation
            $('#customer_mobile').on('input', function() {
                this.value = this.value.replace(/\D/g, '').slice(0, 11);
            });
            
            // Form submission
            $('#rentalForm').submit(function(e) {
                // Validate dates
                const startDate = new Date($('#start_date').val());
                const endDate = new Date($('#end_date').val());
                
                if (endDate < startDate) {
                    alert('End date cannot be before start date');
                    e.preventDefault();
                    return false;
                }
                
                // Validate mobile number
                const mobile = $('#customer_mobile').val();
                if (mobile.length !== 11) {
                    alert('Mobile number must be 11 digits');
                    e.preventDefault();
                    return false;
                }
                
                return true;
            });

            // Bulk selection functionality
            let selectedRentals = new Set();
            let bulkNotes = '';

            document.addEventListener('DOMContentLoaded', function() {
                // Select all checkbox
                document.getElementById('selectAll').addEventListener('change', function() {
                    const checkboxes = document.querySelectorAll('.rental-checkbox');
                    const isChecked = this.checked;
                    
                    checkboxes.forEach(checkbox => {
                        checkbox.checked = isChecked;
                        if (isChecked) {
                            selectedRentals.add(checkbox.value);
                        } else {
                            selectedRentals.delete(checkbox.value);
                        }
                    });
                    
                    updateBulkActionsUI();
                });
                
                // Individual checkbox handling
                document.addEventListener('change', function(e) {
                    if (e.target.classList.contains('rental-checkbox')) {
                        const checkbox = e.target;
                        const rentalId = checkbox.value;
                        
                        if (checkbox.checked) {
                            selectedRentals.add(rentalId);
                        } else {
                            selectedRentals.delete(rentalId);
                            document.getElementById('selectAll').checked = false;
                        }
                        
                        updateBulkActionsUI();
                    }
                });
                
                // Bulk action select change
                document.getElementById('bulkAction').addEventListener('change', function() {
                    const action = this.value;
                    const applyBtn = document.getElementById('applyBulkBtn');
                    
                    if (action && selectedRentals.size > 0) {
                        applyBtn.disabled = false;
                    } else {
                        applyBtn.disabled = true;
                    }
                });
                
                // Bulk notes modal
                document.getElementById('bulkNotesModal').addEventListener('hidden.bs.modal', function() {
                    bulkNotes = document.getElementById('bulkNotes').value;
                });
            });

            function updateBulkActionsUI() {
                const count = selectedRentals.size;
                const bulkActions = document.getElementById('bulkActions');
                const selectedCount = document.getElementById('selectedCount');
                const selectedText = document.getElementById('selectedText');
                const applyBtn = document.getElementById('applyBulkBtn');
                const selectAll = document.getElementById('selectAll');
                
                selectedCount.textContent = count;
                selectedText.textContent = count === 1 ? 'rental selected' : 'rentals selected';
                
                if (count > 0) {
                    bulkActions.classList.remove('d-none');
                    applyBtn.disabled = true; // Disable until action is selected
                    
                    // Check if all are selected
                    const totalCheckboxes = document.querySelectorAll('.rental-checkbox').length;
                    selectAll.checked = count === totalCheckboxes;
                    selectAll.indeterminate = count > 0 && count < totalCheckboxes;
                } else {
                    bulkActions.classList.add('d-none');
                    selectAll.checked = false;
                    selectAll.indeterminate = false;
                    document.getElementById('bulkAction').value = '';
                    document.getElementById('bulkNotes').value = '';
                    bulkNotes = '';
                }
            }

            function clearSelection() {
                selectedRentals.clear();
                document.querySelectorAll('.rental-checkbox').forEach(checkbox => {
                    checkbox.checked = false;
                });
                document.getElementById('selectAll').checked = false;
                document.getElementById('selectAll').indeterminate = false;
                updateBulkActionsUI();
            }

            function applyBulkAction() {
                const action = document.getElementById('bulkAction').value;
                const rentalIds = Array.from(selectedRentals);
                
                if (!action || rentalIds.length === 0) {
                    showToast('Please select an action and at least one rental.', 'warning');
                    return;
                }
                
                // Confirm based on action
                let confirmMessage = '';
                switch(action) {
                    case 'delete':
                        confirmMessage = `Are you sure you want to delete ${rentalIds.length} rental(s)? This action cannot be undone.`;
                        break;
                    case 'cancelled':
                        confirmMessage = `Cancel ${rentalIds.length} rental(s)?`;
                        break;
                    default:
                        confirmMessage = `Update ${rentalIds.length} rental(s) to "${action.replace('_', ' ')}"?`;
                }
                
                if (!confirm(confirmMessage)) {
                    return;
                }
                
                // Show progress
                const progressBar = document.getElementById('bulkProgress');
                progressBar.classList.remove('d-none');
                
                // Prepare data
                const data = {
                    action: action,
                    rental_ids: rentalIds,
                    notes: bulkNotes || null
                };
                
                // Send request
                fetch('ajax/bulk-update-rentals.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(data)
                })
                .then(response => response.json())
                .then(data => {
                    progressBar.classList.add('d-none');
                    
                    if (data.success) {
                        showToast(`Successfully processed ${data.processed}/${rentalIds.length} rentals`, 'success');
                        
                        // Clear selection and reload after delay
                        setTimeout(() => {
                            clearSelection();
                            location.reload();
                        }, 1500);
                    } else {
                        showToast('Error: ' + data.message, 'danger');
                    }
                })
                .catch(error => {
                    progressBar.classList.add('d-none');
                    showToast('Network error. Please try again.', 'danger');
                    console.error('Error:', error);
                });
            }

            // Helper function to show toast messages
            function showToast(message, type = 'info') {
                // Create toast element
                const toastId = 'toast-' + Date.now();
                const toastHtml = `
                    <div id="${toastId}" class="toast align-items-center text-bg-${type} border-0" role="alert">
                        <div class="d-flex">
                            <div class="toast-body">
                                <i class="fas fa-${type === 'success' ? 'check-circle' : 
                                                type === 'danger' ? 'exclamation-circle' : 
                                                type === 'warning' ? 'exclamation-triangle' : 'info-circle'} me-2"></i>
                                ${message}
                            </div>
                            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                        </div>
                    </div>
                `;
                
                // Add to container
                let container = document.querySelector('.toast-container');
                if (!container) {
                    container = document.createElement('div');
                    container.className = 'toast-container position-fixed top-0 end-0 p-3';
                    document.body.appendChild(container);
                }
                
                container.insertAdjacentHTML('beforeend', toastHtml);
                
                // Initialize and show toast
                const toastEl = document.getElementById(toastId);
                const toast = new bootstrap.Toast(toastEl, { delay: 3000 });
                toast.show();
                
                // Remove after hide
                toastEl.addEventListener('hidden.bs.toast', function() {
                    this.remove();
                });
            }

            // Bulk status update
            function applyBulkStatus() {
                const selectedIds = getSelectedRentalIds();
                const newStatus = document.getElementById('bulkStatus').value;
                
                if (selectedIds.length === 0) {
                    alert('Please select at least one rental');
                    return;
                }
                
                if (!newStatus) {
                    alert('Please select a status');
                    return;
                }
                
                if (!confirm(`Change ${selectedIds.length} rentals to "${newStatus}"?`)) {
                    return;
                }
                
                // Send bulk update request
                fetch('ajax/bulk-update-status.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        rental_ids: selectedIds,
                        status: newStatus
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showToast(`Updated ${data.updated} rentals successfully`, 'success');
                        location.reload();
                    } else {
                        showToast('Error: ' + data.message, 'danger');
                    }
                });
            }
        });
    </script>
</body>
</html>