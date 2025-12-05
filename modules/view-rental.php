<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('../login.php');
}

$page = 'rent-list';

if (!isset($_GET['id'])) {
    redirect('rent-list.php');
}

$rental_id = intval($_GET['id']);

// Get rental details
$query = "
    SELECT r.*, 
           cust.first_name as customer_first_name,
           cust.last_name as customer_last_name,
           cust.email as customer_email,
           cust.mobile_number as customer_mobile,
           cust.address as customer_address,
           cust.valid_id_path,
           cust.billing_proof_path,
           c.brand, c.model, c.plate_number, c.year, c.rfid_tags, c.rfid_account_numbers,
           CONCAT(u.first_name, ' ', u.last_name) as created_by_name,
           CONCAT(u2.first_name, ' ', u2.last_name) as updated_by_name
    FROM rentals r
    LEFT JOIN customers cust ON r.customer_id = cust.id
    LEFT JOIN cars c ON r.car_id = c.id
    LEFT JOIN users u ON r.created_by = u.id
    LEFT JOIN users u2 ON r.updated_by = u2.id
    WHERE r.id = $rental_id
";

$rental_result = $db->query($query);

if ($rental_result->num_rows === 0) {
    echo "<script>alert('Rental not found'); window.location.href = 'rent-list.php';</script>";
    exit();
}

$rental = $rental_result->fetch_assoc();

// Get payments
$payments_query = "SELECT * FROM payments WHERE rental_id = $rental_id ORDER BY payment_date DESC";
$payments_result = $db->query($payments_query);

// Calculate duration
$start_date = new DateTime($rental['start_date']);
$end_date = new DateTime($rental['end_date']);
$duration = $start_date->diff($end_date)->days;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Rental | <?php echo SITE_NAME; ?></title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .rental-header {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .status-badge {
            font-size: 14px;
            padding: 8px 16px;
            border-radius: 20px;
        }
        
        .info-card {
            border-left: 4px solid #3b82f6;
            margin-bottom: 15px;
        }
        
        .info-card .card-header {
            background-color: #f8f9fa;
            border-bottom: none;
        }
        
        .payment-item {
            border-left: 4px solid;
            margin-bottom: 10px;
        }
        
        .payment-item.paid { border-left-color: #198754; }
        .payment-item.pending { border-left-color: #ffc107; }
        .payment-item.partial { border-left-color: #0dcaf0; }
        
        .timeline {
            position: relative;
            padding-left: 30px;
        }
        
        .timeline::before {
            content: '';
            position: absolute;
            left: 15px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #dee2e6;
        }
        
        .timeline-item {
            position: relative;
            margin-bottom: 20px;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -25px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #3b82f6;
            border: 2px solid white;
        }
        
        .amount-breakdown td {
            padding: 8px 0;
            border-bottom: 1px solid #dee2e6;
        }
        
        .amount-breakdown tr:last-child td {
            border-bottom: none;
            font-weight: bold;
            font-size: 1.1em;
        }
        
        .document-preview {
            width: 100px;
            height: 80px;
            object-fit: cover;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            cursor: pointer;
        }
        
        .action-buttons .btn {
            margin-right: 5px;
            margin-bottom: 5px;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../includes/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3">
                    <h1 class="h2"><i class="fas fa-file-invoice"></i> Rental Details</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="action-buttons mb-4">
                            <a href="rent-list.php" class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i> Back to Rent List
                            </a>
                            <a href="?action=edit&id=<?php echo $rental_id; ?>" class="btn btn-warning">
                                <i class="fas fa-edit"></i> Edit Rental
                            </a>
                            <a href="print-contract.php?id=<?php echo $rental_id; ?>" 
                            target="_blank" 
                            class="btn btn-success">
                                <i class="fas fa-file-contract"></i> Print Contract
                            </a>
                            <button class="btn btn-primary" onclick="updateStatus(<?php echo $rental_id; ?>)">
                                <i class="fas fa-sync-alt"></i> Update Status
                            </button>
                            <a href="modules/sales.php?filter=<?php echo $rental['status']; ?>" 
                            class="btn btn-info">
                                <i class="fas fa-chart-bar"></i> View in Sales
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Rental Header -->
                <div class="rental-header">
                    <div class="row align-items-center">
                        <div class="col-md-6">
                            <h3 class="mb-1">Rental #<?php echo str_pad($rental_id, 5, '0', STR_PAD_LEFT); ?></h3>
                            <p class="mb-0">
                                <i class="far fa-calendar"></i> 
                                <?php echo date('F d, Y', strtotime($rental['start_date'])); ?> 
                                to 
                                <?php echo date('F d, Y', strtotime($rental['end_date'])); ?>
                            </p>
                        </div>
                        <div class="col-md-6 text-end">
                            <span class="status-badge 
                                <?php echo $rental['status'] == 'pending' ? 'bg-warning' : 
                                       ($rental['status'] == 'confirmed' ? 'bg-success' : 
                                       ($rental['status'] == 'in_progress' ? 'bg-info' : 
                                       ($rental['status'] == 'completed' ? 'bg-secondary' : 'bg-danger'))); ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $rental['status'])); ?>
                            </span>
                            <div class="mt-2">
                                <h4 class="mb-0"><?php echo formatCurrency($rental['total_amount']); ?></h4>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <!-- Left Column - Customer & Car Info -->
                    <div class="col-lg-8">
                        <!-- Customer Information -->
                        <div class="card info-card shadow">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-user"></i> Customer Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <table class="table table-sm">
                                            <tr>
                                                <th>Name:</th>
                                                <td><?php echo $rental['customer_first_name'] . ' ' . $rental['customer_last_name']; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Email:</th>
                                                <td><?php echo $rental['customer_email'] ?: 'N/A'; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Mobile:</th>
                                                <td><?php echo $rental['customer_mobile']; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Address:</th>
                                                <td><?php echo nl2br($rental['customer_address'] ?: 'N/A'); ?></td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Documents</h6>
                                        <div class="d-flex gap-3">
                                            <?php if ($rental['valid_id_path']): ?>
                                            <div>
                                                <img src="../assets/uploads/documents/<?php echo $rental['valid_id_path']; ?>" 
                                                     class="document-preview"
                                                     onclick="viewDocument('<?php echo $rental['valid_id_path']; ?>')"
                                                     onerror="this.src='https://via.placeholder.com/100x80?text=ID'">
                                                <div class="text-center mt-1">
                                                    <small>Valid ID</small>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <?php if ($rental['billing_proof_path']): ?>
                                            <div>
                                                <img src="../assets/uploads/documents/<?php echo $rental['billing_proof_path']; ?>" 
                                                     class="document-preview"
                                                     onclick="viewDocument('<?php echo $rental['billing_proof_path']; ?>')"
                                                     onerror="this.src='https://via.placeholder.com/100x80?text=Billing'">
                                                <div class="text-center mt-1">
                                                    <small>Billing Proof</small>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Car Information -->
                        <div class="card info-card shadow">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-car"></i> Car Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <table class="table table-sm">
                                            <tr>
                                                <th>Car:</th>
                                                <td><?php echo $rental['brand'] . ' ' . $rental['model'] . ' (' . $rental['year'] . ')'; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Plate Number:</th>
                                                <td><strong><?php echo $rental['plate_number']; ?></strong></td>
                                            </tr>
                                            <tr>
                                                <th>RFID Tags:</th>
                                                <td>
                                                    <?php 
                                                    $rfid_tags = explode(',', $rental['rfid_tags']);
                                                    foreach ($rfid_tags as $tag) {
                                                        echo '<span class="badge bg-info me-1">' . $tag . '</span>';
                                                    }
                                                    ?>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="col-md-6">
                                        <table class="table table-sm">
                                            <tr>
                                                <th>RFID Accounts:</th>
                                                <td><?php echo nl2br($rental['rfid_account_numbers'] ?: 'N/A'); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Destination:</th>
                                                <td><?php echo $rental['destination'] ?: 'Not specified'; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Renter:</th>
                                                <td><?php echo $rental['renter']; ?></td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Payment History -->
                         
                        <div class="card info-card shadow">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="fas fa-money-bill-wave"></i> Payment History</h5>
                                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addPaymentModal">
                                    <i class="fas fa-plus"></i> Add Payment
                                </button>
                            </div>
                            <div class="card-body">
                                <?php if ($payments_result->num_rows > 0): ?>
                                <div class="timeline">
                                    <?php while ($payment = $payments_result->fetch_assoc()): ?>
                                    <div class="timeline-item">
                                        <div class="payment-item <?php echo $payment['status']; ?>">
                                            <div class="card">
                                                <div class="card-body p-3">
                                                    <div class="d-flex justify-content-between align-items-center">
                                                        <div>
                                                            <h6 class="mb-1">₱<?php echo number_format($payment['amount'], 2); ?></h6>
                                                            <p class="mb-0">
                                                                <small>
                                                                    <?php echo $payment['payment_method'] ?: 'Not specified'; ?> | 
                                                                    <?php echo date('M d, Y H:i', strtotime($payment['payment_date'])); ?>
                                                                </small>
                                                            </p>
                                                            <?php if ($payment['reference_number']): ?>
                                                            <p class="mb-0"><small>Ref: <?php echo $payment['reference_number']; ?></small></p>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="text-end">
                                                            <span class="badge bg-<?php 
                                                                echo $payment['status'] == 'paid' ? 'success' : 
                                                                     ($payment['status'] == 'pending' ? 'warning' : 
                                                                     ($payment['status'] == 'partial' ? 'info' : 'secondary'));
                                                            ?>">
                                                                <?php echo ucfirst($payment['status']); ?>
                                                            </span>
                                                            <?php if ($payment['notes']): ?>
                                                            <div class="mt-1">
                                                                <small class="text-muted"><?php echo $payment['notes']; ?></small>
                                                            </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endwhile; ?>
                                </div>
                                <?php else: ?>
                                <p class="text-muted text-center">No payments recorded</p>
                                <?php endif; ?>
                                
                                <!-- Payment Summary -->
                                <?php
                                $total_paid = $db->query("
                                    SELECT COALESCE(SUM(amount), 0) as total 
                                    FROM payments 
                                    WHERE rental_id = $rental_id AND status = 'paid'
                                ")->fetch_assoc()['total'];
                                
                                $balance = $rental['total_amount'] - $total_paid;
                                ?>
                                <div class="mt-4 p-3 bg-light rounded">
                                    <div class="row text-center">
                                        <div class="col-md-4">
                                            <h5><?php echo formatCurrency($rental['total_amount']); ?></h5>
                                            <small class="text-muted">Total Amount</small>
                                        </div>
                                        <div class="col-md-4">
                                            <h5 class="text-success"><?php echo formatCurrency($total_paid); ?></h5>
                                            <small class="text-muted">Total Paid</small>
                                        </div>
                                        <div class="col-md-4">
                                            <h5 class="<?php echo $balance > 0 ? 'text-danger' : 'text-success'; ?>">
                                                <?php echo formatCurrency(abs($balance)); ?>
                                            </h5>
                                            <small class="text-muted">
                                                <?php echo $balance > 0 ? 'Balance Due' : ($balance < 0 ? 'Overpayment' : 'Paid in Full'); ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Status History -->
                        <div class="card info-card shadow">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-history"></i> Status History</h5>
                            </div>
                            <div class="card-body">
                                <?php
                                $history_query = "
                                    SELECT h.*, CONCAT(u.first_name, ' ', u.last_name) as changed_by_name
                                    FROM rental_status_history h
                                    LEFT JOIN users u ON h.changed_by = u.id
                                    WHERE h.rental_id = $rental_id
                                    ORDER BY h.changed_at DESC
                                ";
                                $history_result = $db->query($history_query);
                                
                                if ($history_result->num_rows > 0):
                                ?>
                                <div class="timeline">
                                    <?php while ($history = $history_result->fetch_assoc()): ?>
                                    <div class="timeline-item">
                                        <div class="timeline-marker"></div>
                                        <div class="timeline-content">
                                            <div class="d-flex justify-content-between">
                                                <div>
                                                    <strong><?php echo $history['changed_by_name']; ?></strong>
                                                    changed status from
                                                    <span class="badge bg-secondary"><?php echo $history['old_status']; ?></span>
                                                    to
                                                    <span class="badge bg-primary"><?php echo $history['new_status']; ?></span>
                                                </div>
                                                <div class="text-muted">
                                                    <?php echo date('M d, Y H:i', strtotime($history['changed_at'])); ?>
                                                </div>
                                            </div>
                                            <?php if ($history['notes']): ?>
                                            <p class="mb-0 mt-1"><small><?php echo $history['notes']; ?></small></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <?php endwhile; ?>
                                </div>
                                <?php else: ?>
                                <p class="text-muted text-center">No status history recorded</p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Add these quick payment buttons in view-rental.php -->
                        <div class="quick-payments mb-3">
                            <h6>Quick Payments:</h6>
                            <div class="btn-group" role="group">
                                <button type="button" class="btn btn-outline-success" 
                                        onclick="quickPayment(<?php echo $rental_id; ?>, 'reservation')">
                                    Reservation Fee
                                </button>
                                <button type="button" class="btn btn-outline-primary" 
                                        onclick="quickPayment(<?php echo $rental_id; ?>, 'balance')">
                                    Balance Payment
                                </button>
                                <button type="button" class="btn btn-outline-warning" 
                                        onclick="quickPayment(<?php echo $rental_id; ?>, 'penalty')">
                                    Penalty Fee
                                </button>
                                <button type="button" class="btn btn-outline-info" 
                                        onclick="quickPayment(<?php echo $rental_id; ?>, 'extension')">
                                    Extension Fee
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column - Summary & Actions -->
                    <div class="col-lg-4">
                        <!-- Amount Breakdown -->
                        <div class="card shadow mb-4">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="fas fa-calculator"></i> Amount Breakdown</h5>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm amount-breakdown">
                                    <tr>
                                        <td>Daily Rate:</td>
                                        <td class="text-end"><?php echo formatCurrency($rental['rate']); ?></td>
                                    </tr>
                                    <tr>
                                        <td>Duration:</td>
                                        <td class="text-end"><?php echo $duration; ?> day(s) × <?php echo $rental['hours']; ?> hrs</td>
                                    </tr>
                                    <tr>
                                        <td>Rate Total:</td>
                                        <td class="text-end"><?php echo formatCurrency($rental['per_rate_total']); ?></td>
                                    </tr>
                                    <tr>
                                        <td>Reservation Fee:</td>
                                        <td class="text-end"><?php echo formatCurrency($rental['reservation_fee']); ?></td>
                                    </tr>
                                    <tr>
                                        <td>Additional Fees:</td>
                                        <td class="text-end"><?php echo formatCurrency($rental['additional_fees']); ?></td>
                                    </tr>
                                    <tr>
                                        <td>Discount:</td>
                                        <td class="text-end text-danger">-<?php echo formatCurrency($rental['discount']); ?></td>
                                    </tr>
                                    <tr>
                                        <td>Commission:</td>
                                        <td class="text-end"><?php echo formatCurrency($rental['commission']); ?></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Total Amount:</strong></td>
                                        <td class="text-end"><strong><?php echo formatCurrency($rental['total_amount']); ?></strong></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                        
                        <!-- Rental Timeline -->
                        <div class="card shadow mb-4">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-history"></i> Rental Timeline</h5>
                            </div>
                            <div class="card-body">
                                <div class="timeline">
                                    <div class="timeline-item">
                                        <small class="text-muted">Created</small>
                                        <p class="mb-0"><?php echo date('M d, Y H:i', strtotime($rental['created_at'])); ?></p>
                                        <small>by <?php echo $rental['created_by_name']; ?></small>
                                    </div>
                                    
                                    <?php if ($rental['updated_at'] != $rental['created_at']): ?>
                                    <div class="timeline-item">
                                        <small class="text-muted">Last Updated</small>
                                        <p class="mb-0"><?php echo date('M d, Y H:i', strtotime($rental['updated_at'])); ?></p>
                                        <?php if ($rental['updated_by_name']): ?>
                                        <small>by <?php echo $rental['updated_by_name']; ?></small>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="timeline-item">
                                        <small class="text-muted">Start Date</small>
                                        <p class="mb-0"><?php echo date('M d, Y', strtotime($rental['start_date'])); ?></p>
                                    </div>
                                    
                                    <div class="timeline-item">
                                        <small class="text-muted">End Date</small>
                                        <p class="mb-0"><?php echo date('M d, Y', strtotime($rental['end_date'])); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Quick Actions -->
                        <div class="card shadow">
                            <div class="card-header bg-warning">
                                <h5 class="mb-0"><i class="fas fa-bolt"></i> Quick Actions</h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <!-- Pending -> Confirmed or Cancelled -->
                                    <?php if ($rental['status'] == 'pending'): ?>
                                    <button class="btn btn-success" onclick="updateRentalStatus(<?php echo $rental['id']; ?>, 'confirmed')">
                                        <i class="fas fa-check"></i> Confirm
                                    </button>
                                    <button class="btn btn-danger" onclick="updateRentalStatus(<?php echo $rental['id']; ?>, 'cancelled')">
                                        <i class="fas fa-times"></i> Cancel
                                    </button>
                                    <?php endif; ?>
                                    
                                    <!-- Confirmed -> In Progress -->
                                    <?php if ($rental['status'] == 'confirmed'): ?>
                                    <button class="btn btn-info" onclick="updateRentalStatus(<?php echo $rental['id']; ?>, 'in_progress')">
                                        <i class="fas fa-play"></i> Start Rental
                                    </button>
                                    <?php endif; ?>
                                    
                                    <!-- In Progress -> Completed -->
                                    <?php if ($rental['status'] == 'in_progress'): ?>
                                    <button class="btn btn-secondary" onclick="updateRentalStatus(<?php echo $rental['id']; ?>, 'completed')">
                                        <i class="fas fa-flag-checkered"></i> Complete
                                    </button>
                                    <?php endif; ?>
                                    
                                    <!-- Reopen cancelled rental -->
                                    <?php if ($rental['status'] == 'cancelled' && isAdmin()): ?>
                                    <button class="btn btn-warning" onclick="reopenRental(<?php echo $rental['id']; ?>)">
                                        <i class="fas fa-redo"></i> Reopen
                                    </button>
                                    <?php endif; ?>

                                    
                                    <a href="rent-list.php?action=edit&id=<?php echo $rental_id; ?>" class="btn btn-warning">
                                        <i class="fas fa-edit"></i> Edit Details
                                    </a>
                                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPaymentModal">
                                        <i class="fas fa-money-bill"></i> Record Payment
                                    </button>
                                    <a href="print-contract.php?id=<?php echo $rental_id; ?>" target="_blank" class="btn btn-success">
                                        <i class="fas fa-file-contract"></i> Generate Contract
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Notes Section -->
                <?php if ($rental['notes']): ?>
                <div class="card shadow mt-4">
                    <div class="card-header bg-light">
                        <h5 class="mb-0"><i class="fas fa-sticky-note"></i> Notes</h5>
                    </div>
                    <div class="card-body">
                        <?php echo nl2br($rental['notes']); ?>
                    </div>
                </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <!-- Add Payment Modal -->
    <div class="modal fade" id="addPaymentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-money-bill-wave"></i> Add Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="paymentForm" enctype="multipart/form-data">
                        <input type="hidden" id="paymentRentalId" name="rental_id">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="amount" class="form-label">Amount (₱) *</label>
                                    <input type="number" class="form-control" id="amount" name="amount" 
                                        step="0.01" min="0.01" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="payment_date" class="form-label">Payment Date</label>
                                    <input type="datetime-local" class="form-control" id="payment_date" 
                                        name="payment_date" value="<?php echo date('Y-m-d\TH:i'); ?>">
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="payment_method" class="form-label">Payment Method *</label>
                                    <select class="form-select" id="payment_method" name="payment_method" required>
                                        <option value="">Select Method</option>
                                        <option value="Cash">Cash</option>
                                        <option value="Bank Transfer">Bank Transfer</option>
                                        <option value="GCash">GCash</option>
                                        <option value="PayMaya">PayMaya</option>
                                        <option value="Credit Card">Credit Card</option>
                                        <option value="Debit Card">Debit Card</option>
                                        <option value="Check">Check</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="status" class="form-label">Status *</label>
                                    <select class="form-select" id="status" name="status" required>
                                        <option value="paid" selected>Paid</option>
                                        <option value="pending">Pending</option>
                                        <option value="partial">Partial</option>
                                        <option value="refunded">Refunded</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="reference_number" class="form-label">Reference Number</label>
                                    <input type="text" class="form-control" id="reference_number" 
                                        name="reference_number" placeholder="Transaction ID, Check No., etc.">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="category_id" class="form-label">Category</label>
                                    <select class="form-select" id="category_id" name="category_id">
                                        <option value="">Select Category</option>
                                        <?php
                                        $categories = $db->query("SELECT * FROM payment_categories WHERE is_active = 1");
                                        while ($cat = $categories->fetch_assoc()) {
                                            echo '<option value="' . $cat['id'] . '">' . $cat['name'] . '</option>';
                                        }
                                        ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="notes" class="form-label">Notes</label>
                            <textarea class="form-control" id="notes" name="notes" rows="3" 
                                    placeholder="Payment details, remarks..."></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label for="receipt" class="form-label">Receipt/Proof (Optional)</label>
                            <input type="file" class="form-control" id="receipt" name="receipt" 
                                accept=".jpg,.jpeg,.png,.pdf">
                            <div class="form-text">Upload receipt image or PDF (Max 5MB)</div>
                        </div>
                        
                        <!-- Payment History Section -->
                        <div class="mt-4">
                            <h6><i class="fas fa-history"></i> Payment History</h6>
                            <div id="paymentHistory" class="mt-2">
                                <div class="text-center">
                                    <div class="spinner-border spinner-border-sm" role="status">
                                        <span class="visually-hidden">Loading...</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="submitPaymentBtn" onclick="submitPayment()">
                        <i class="fas fa-save"></i> Save Payment
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Document View Modal -->
    <div class="modal fade" id="documentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Document Preview</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <img id="documentImage" src="" class="img-fluid" style="max-height: 600px;">
                    <iframe id="documentPdf" src="" class="d-none" style="width: 100%; height: 600px;"></iframe>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Custom JS -->
    <script src="../assets/js/main.js"></script>
    
    <script>
        function updateRentalStatus(rentalId, newStatus) {
            if (!confirm(`Are you sure you want to change status to "${newStatus}"?`)) {
                return;
            }
            
            // Send request
            fetch('../ajax/update-rental-status.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `id=${rentalId}&status=${newStatus}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Status updated successfully!', 'success');
                    
                    // Update UI
                    updateStatusUI(rentalId, newStatus);
                    
                    // Reload page after delay if needed
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showToast('Error: ' + data.message, 'danger');
                }
            })
            .catch(error => {
                showToast('Network error. Please try again.', 'danger');
                console.error('Error:', error);
            })
            .finally(() => {
                //hideLoading();
            });
        }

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
        
        function updateStatus(rentalId) {
            const currentStatus = '<?php echo $rental['status']; ?>';
            let options = '';
            
            switch(currentStatus) {
                case 'pending':
                    options = '<option value="confirmed">Confirmed</option>' +
                              '<option value="cancelled">Cancelled</option>';
                    break;
                case 'confirmed':
                    options = '<option value="in_progress">In Progress</option>' +
                              '<option value="cancelled">Cancelled</option>';
                    break;
                case 'in_progress':
                    options = '<option value="completed">Completed</option>';
                    break;
            }
            
            if (options) {
                const newStatus = prompt('Select new status:\n' + options.replace(/<option value="([^"]+)">([^<]+)<\/option>/g, '$1: $2\n'));
                if (newStatus && ['confirmed', 'cancelled', 'in_progress', 'completed'].includes(newStatus)) {
                    updateRentalStatus(rentalId, newStatus);
                }
            } else {
                alert('No status updates available for current status.');
            }
        }
        
        function viewDocument(filename) {
            const modal = new bootstrap.Modal(document.getElementById('documentModal'));
            const extension = filename.split('.').pop().toLowerCase();
            
            if (['jpg', 'jpeg', 'png', 'gif'].includes(extension)) {
                document.getElementById('documentImage').src = '../assets/uploads/documents/' + filename;
                document.getElementById('documentImage').classList.remove('d-none');
                document.getElementById('documentPdf').classList.add('d-none');
            } else if (extension === 'pdf') {
                document.getElementById('documentPdf').src = '../assets/uploads/documents/' + filename;
                document.getElementById('documentPdf').classList.remove('d-none');
                document.getElementById('documentImage').classList.add('d-none');
            } else {
                alert('Cannot preview this file type');
                return;
            }
            
            modal.show();
        }
        
        // Handle payment modal submission
        document.querySelector('#addPaymentModal form').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            
            fetch('../ajax/add-payment.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Payment recorded successfully!');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Error recording payment');
                console.error(error);
            });
        });

        function addPayment(rentalId) {
            // Show payment modal
            const modal = new bootstrap.Modal(document.getElementById('addPaymentModal'));
            modal.show();
            
            // Set rental ID
            document.getElementById('paymentRentalId').value = rentalId;
            
            // Load payment history
            loadPaymentHistory(rentalId);
        }

        function submitPayment() {
            const form = document.getElementById('paymentForm');
            const formData = new FormData(form);
            
            // Show loading
            const submitBtn = document.getElementById('submitPaymentBtn');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
            submitBtn.disabled = true;
            
            // Submit via AJAX
            fetch('../ajax/add-payment.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Payment recorded successfully!', 'success');
                    
                    // Close modal
                    bootstrap.Modal.getInstance(document.getElementById('addPaymentModal')).hide();
                    
                    // Update payment display
                    updatePaymentDisplay(data.totals);
                    
                    // Refresh payment history
                    loadPaymentHistory(data.payment.rental_id);
                    
                    // If rental was updated, refresh page
                    if (data.rental_updated) {
                        setTimeout(() => location.reload(), 1500);
                    }
                } else {
                    showToast('Error: ' + data.message, 'danger');
                }
            })
            .catch(error => {
                showToast('Network error. Please try again.', 'danger');
                console.error('Error:', error);
            })
            .finally(() => {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            });
        }

        function loadPaymentHistory(rentalId) {
            fetch(`ajax/get-payment-history.php?rental_id=${rentalId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        displayPaymentHistory(data.payments, data.totals);
                    }
                });
        }

        function displayPaymentHistory(payments, totals) {
            const container = document.getElementById('paymentHistory');
            
            if (payments.length === 0) {
                container.innerHTML = '<p class="text-muted text-center">No payments recorded</p>';
                return;
            }
            
            let html = '<div class="list-group">';
            
            payments.forEach(payment => {
                html += `
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="mb-1">₱${payment.amount.toLocaleString('en-PH', {minimumFractionDigits: 2})}</h6>
                                <small class="text-muted">
                                    ${payment.payment_method} • ${payment.payment_date}
                                </small>
                                ${payment.reference_number ? 
                                    `<br><small>Ref: ${payment.reference_number}</small>` : ''}
                                ${payment.notes ? `<br><small>${payment.notes}</small>` : ''}
                            </div>
                            <div class="text-end">
                                <span class="badge bg-${payment.status === 'paid' ? 'success' : 
                                                    payment.status === 'pending' ? 'warning' : 
                                                    payment.status === 'refunded' ? 'secondary' : 'info'}">
                                    ${payment.status}
                                </span>
                                ${payment.receipt_path ? 
                                    `<br><a href="uploads/receipts/${payment.receipt_path}" 
                                            target="_blank" 
                                            class="btn btn-sm btn-outline-primary mt-1">
                                        <i class="fas fa-receipt"></i> Receipt
                                    </a>` : ''}
                            </div>
                        </div>
                    </div>
                `;
            });
            
            html += '</div>';
            
            // Add totals summary
            html += `
                <div class="card mt-3">
                    <div class="card-body">
                        <div class="row text-center">
                            <div class="col-md-4">
                                <h5>₱${totals.rental_total.toLocaleString('en-PH', {minimumFractionDigits: 2})}</h5>
                                <small class="text-muted">Total Amount</small>
                            </div>
                            <div class="col-md-4">
                                <h5 class="text-success">₱${totals.total_paid.toLocaleString('en-PH', {minimumFractionDigits: 2})}</h5>
                                <small class="text-muted">Total Paid</small>
                            </div>
                            <div class="col-md-4">
                                <h5 class="${totals.balance > 0 ? 'text-danger' : 'text-success'}">
                                    ₱${Math.abs(totals.balance).toLocaleString('en-PH', {minimumFractionDigits: 2})}
                                </h5>
                                <small class="text-muted">
                                    ${totals.balance > 0 ? 'Balance Due' : 
                                    totals.balance < 0 ? 'Overpayment' : 'Paid in Full'}
                                </small>
                            </div>
                        </div>
                        <div class="progress mt-3" style="height: 10px;">
                            <div class="progress-bar bg-success" 
                                role="progressbar" 
                                style="width: ${totals.percentage_paid}%">
                            </div>
                        </div>
                        <div class="text-center mt-2">
                            <small>${totals.percentage_paid.toFixed(1)}% Paid</small>
                        </div>
                    </div>
                </div>
            `;
            
            container.innerHTML = html;
        }

        function quickPayment(rentalId, type) {
            const modal = new bootstrap.Modal(document.getElementById('addPaymentModal'));
            modal.show();
            
            // Set defaults based on type
            const amountField = document.getElementById('amount');
            const methodField = document.getElementById('payment_method');
            const categoryField = document.getElementById('category_id');
            const notesField = document.getElementById('notes');
            
            switch(type) {
                case 'reservation':
                    amountField.value = '<?php echo $rental['reservation_fee'] ?: "0.00"; ?>';
                    categoryField.value = '1'; // Reservation Fee
                    notesField.value = 'Reservation/Down Payment';
                    break;
                case 'balance':
                    // Calculate balance
                    fetch(`ajax/get-payment-history.php?rental_id=${rentalId}`)
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                amountField.value = data.totals.balance > 0 ? data.totals.balance : '0.00';
                            }
                        });
                    categoryField.value = '2'; // Balance Payment
                    notesField.value = 'Balance Payment';
                    break;
                case 'penalty':
                    amountField.value = '';
                    categoryField.value = '4'; // Penalty Fee
                    notesField.value = 'Late return/violation penalty';
                    break;
                case 'extension':
                    amountField.value = '';
                    categoryField.value = '3'; // Extension Fee
                    notesField.value = 'Additional days extension';
                    break;
            }
            
            methodField.value = 'Cash';
            document.getElementById('paymentRentalId').value = rentalId;
            loadPaymentHistory(rentalId);
        }
    </script>
</body>
</html>