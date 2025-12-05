<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('../login.php');
}

$page = 'car-list';
$message = '';
$error = '';

// Handle add/edit car
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'];
    $brand = sanitize($_POST['brand']);
    $model = sanitize($_POST['model']);
    $year = sanitize($_POST['year']);
    $plate_number = sanitize($_POST['plate_number']);
    $rfid_tags = isset($_POST['rfid_tags']) ? implode(',', $_POST['rfid_tags']) : 'none';
    $rfid_accounts = sanitize($_POST['rfid_account_numbers']);
    $dashcam = sanitize($_POST['dashcam']);
    $status = sanitize($_POST['status']);
    $daily_rate = sanitize($_POST['daily_rate']);
    
    if ($action == 'add') {
        // Check if plate number exists
        $check = $db->query("SELECT id FROM cars WHERE plate_number = '$plate_number'");
        if ($check->num_rows > 0) {
            $error = 'Plate number already exists!';
        } else {
            $stmt = $db->prepare("
                INSERT INTO cars (brand, model, year, plate_number, rfid_tags, rfid_account_numbers, dashcam, status, daily_rate, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("ssisssssdi", $brand, $model, $year, $plate_number, $rfid_tags, $rfid_accounts, $dashcam, $status, $daily_rate, $_SESSION['user_id']);
            
            if ($stmt->execute()) {
                $car_id = $db->getInsertId();
                
                // Handle image uploads
                if (!empty($_FILES['car_images']['name'][0])) {
                    foreach ($_FILES['car_images']['tmp_name'] as $key => $tmp_name) {
                        $file = [
                            'name' => $_FILES['car_images']['name'][$key],
                            'type' => $_FILES['car_images']['type'][$key],
                            'tmp_name' => $tmp_name,
                            'error' => $_FILES['car_images']['error'][$key],
                            'size' => $_FILES['car_images']['size'][$key]
                        ];
                        
                        $upload = uploadFile($file, 'car');
                        if ($upload['success']) {
                            $is_primary = ($key == 0) ? 1 : 0;
                            $db->query("INSERT INTO car_images (car_id, image_path, is_primary) VALUES ($car_id, '{$upload['filename']}', $is_primary)");
                        }
                    }
                }
                
                logAction('Added new car: ' . $plate_number, 'Cars', $car_id);
                $message = 'Car added successfully!';
            } else {
                $error = 'Failed to add car: ' . $stmt->error;
            }
        }
    } elseif ($action == 'edit') {
        $car_id = $_POST['car_id'];
        
        $stmt = $db->prepare("
            UPDATE cars SET 
            brand = ?, model = ?, year = ?, plate_number = ?, rfid_tags = ?, 
            rfid_account_numbers = ?, dashcam = ?, status = ?, daily_rate = ?, 
            modified_by = ?, modified_at = NOW() 
            WHERE id = ?
        ");
        $stmt->bind_param("ssisssssdii", $brand, $model, $year, $plate_number, $rfid_tags, $rfid_accounts, $dashcam, $status, $daily_rate, $_SESSION['user_id'], $car_id);
        
        if ($stmt->execute()) {
            // Handle new image uploads
            if (!empty($_FILES['car_images']['name'][0])) {
                foreach ($_FILES['car_images']['tmp_name'] as $key => $tmp_name) {
                    $file = [
                        'name' => $_FILES['car_images']['name'][$key],
                        'type' => $_FILES['car_images']['type'][$key],
                        'tmp_name' => $tmp_name,
                        'error' => $_FILES['car_images']['error'][$key],
                        'size' => $_FILES['car_images']['size'][$key]
                    ];
                    
                    $upload = uploadFile($file, 'car');
                    if ($upload['success']) {
                        $is_primary = 0;
                        $db->query("INSERT INTO car_images (car_id, image_path, is_primary) VALUES ($car_id, '{$upload['filename']}', $is_primary)");
                    }
                }
            }
            
            logAction('Updated car: ' . $plate_number, 'Cars', $car_id);
            $message = 'Car updated successfully!';
        } else {
            $error = 'Failed to update car: ' . $stmt->error;
        }
    }
}

// Handle delete
if (isset($_GET['delete'])) {
    $car_id = intval($_GET['delete']);
    
    // Get car info for logging
    $car = $db->query("SELECT plate_number FROM cars WHERE id = $car_id")->fetch_assoc();
    
    // Delete images first
    $db->query("DELETE FROM car_images WHERE car_id = $car_id");
    
    // Delete car
    if ($db->query("DELETE FROM cars WHERE id = $car_id")) {
        logAction('Deleted car: ' . $car['plate_number'], 'Cars', $car_id);
        $message = 'Car deleted successfully!';
    } else {
        $error = 'Failed to delete car!';
    }
}

// Get cars list
$query = "SELECT c.*, CONCAT(u.first_name, ' ', u.last_name) as created_by_name 
          FROM cars c 
          LEFT JOIN users u ON c.created_by = u.id 
          ORDER BY c.created_at DESC";
$cars_result = $db->query($query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Car List | <?php echo SITE_NAME; ?></title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .car-image {
            width: 80px;
            height: 60px;
            object-fit: cover;
            border-radius: 5px;
            cursor: pointer;
            transition: transform 0.3s;
        }
        
        .car-image:hover {
            transform: scale(1.5);
            z-index: 1000;
        }
        
        .status-available { color: #198754; }
        .status-rented { color: #fd7e14; }
        .status-maintenance { color: #dc3545; }
        
        .image-preview-container {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 10px;
        }
        
        .image-preview {
            width: 100px;
            height: 80px;
            object-fit: cover;
            border-radius: 5px;
            border: 2px solid #dee2e6;
        }
        
        .car-details-modal .modal-lg {
            max-width: 900px;
        }
        
        .carousel-item img {
            height: 400px;
            object-fit: cover;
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
                    <h1 class="h2"><i class="fas fa-car"></i> Car List</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCarModal">
                            <i class="fas fa-plus"></i> Add Car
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
                
                <div class="card shadow">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-list"></i> Manage Fleet</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="carsTable" class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Image</th>
                                        <th>Brand</th>
                                        <th>Model</th>
                                        <th>Year</th>
                                        <th>Plate No.</th>
                                        <th>RFID Tags</th>
                                        <th>Dashcam</th>
                                        <th>Daily Rate</th>
                                        <th>Status</th>
                                        <th>Created By</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($car = $cars_result->fetch_assoc()): ?>
                                    <?php
                                    // Get primary image
                                    $image_result = $db->query("SELECT image_path FROM car_images WHERE car_id = {$car['id']} AND is_primary = 1 LIMIT 1");
                                    $image = $image_result->num_rows > 0 ? $image_result->fetch_assoc()['image_path'] : 'no-image.jpg';
                                    ?>
                                    <tr>
                                        <td>
                                            <img src="../assets/uploads/cars/<?php echo $image; ?>" 
                                                 class="car-image" 
                                                 onerror="this.src='https://via.placeholder.com/80x60?text=No+Image'"
                                                 data-bs-toggle="modal" 
                                                 data-bs-target="#carImagesModal<?php echo $car['id']; ?>">
                                        </td>
                                        <td><?php echo htmlspecialchars($car['brand']); ?></td>
                                        <td><?php echo htmlspecialchars($car['model']); ?></td>
                                        <td><?php echo $car['year']; ?></td>
                                        <td><strong><?php echo $car['plate_number']; ?></strong></td>
                                        <td>
                                            <?php 
                                            $rfid_tags = explode(',', $car['rfid_tags']);
                                            foreach ($rfid_tags as $tag) {
                                                echo '<span class="badge bg-info me-1">' . $tag . '</span>';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php echo $car['dashcam'] == 'Yes' ? 'success' : 'secondary'; ?>">
                                                <?php echo $car['dashcam']; ?>
                                            </span>
                                        </td>
                                        <td><?php echo formatCurrency($car['daily_rate']); ?></td>
                                        <td>
                                            <span class="badge status-<?php echo $car['status']; ?>">
                                                <i class="fas fa-circle"></i> <?php echo ucfirst($car['status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo $car['created_by_name']; ?></td>
                                        <td>
                                            <button class="btn btn-sm btn-warning edit-car" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#editCarModal"
                                                    data-car='<?php echo json_encode($car); ?>'>
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-sm btn-info view-car" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#carDetailsModal<?php echo $car['id']; ?>">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <a href="?delete=<?php echo $car['id']; ?>" 
                                               class="btn btn-sm btn-danger"
                                               onclick="return confirm('Are you sure you want to delete this car?')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    
                                    <!-- Car Details Modal -->
                                    <div class="modal fade car-details-modal" id="carDetailsModal<?php echo $car['id']; ?>" tabindex="-1">
                                        <div class="modal-dialog modal-lg">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Car Details</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <?php
                                                    $images_result = $db->query("SELECT * FROM car_images WHERE car_id = {$car['id']}");
                                                    if ($images_result->num_rows > 0):
                                                    ?>
                                                    <div id="carCarousel<?php echo $car['id']; ?>" class="carousel slide mb-4" data-bs-ride="carousel">
                                                        <div class="carousel-inner">
                                                            <?php $active = true; ?>
                                                            <?php while ($img = $images_result->fetch_assoc()): ?>
                                                            <div class="carousel-item <?php echo $active ? 'active' : ''; ?>">
                                                                <img src="../assets/uploads/cars/<?php echo $img['image_path']; ?>" 
                                                                     class="d-block w-100 rounded">
                                                            </div>
                                                            <?php $active = false; ?>
                                                            <?php endwhile; ?>
                                                        </div>
                                                        <button class="carousel-control-prev" type="button" data-bs-target="#carCarousel<?php echo $car['id']; ?>" data-bs-slide="prev">
                                                            <span class="carousel-control-prev-icon"></span>
                                                        </button>
                                                        <button class="carousel-control-next" type="button" data-bs-target="#carCarousel<?php echo $car['id']; ?>" data-bs-slide="next">
                                                            <span class="carousel-control-next-icon"></span>
                                                        </button>
                                                    </div>
                                                    <?php endif; ?>
                                                    
                                                    <div class="row">
                                                        <div class="col-md-6">
                                                            <table class="table table-bordered">
                                                                <tr>
                                                                    <th>Brand:</th>
                                                                    <td><?php echo $car['brand']; ?></td>
                                                                </tr>
                                                                <tr>
                                                                    <th>Model:</th>
                                                                    <td><?php echo $car['model']; ?></td>
                                                                </tr>
                                                                <tr>
                                                                    <th>Year:</th>
                                                                    <td><?php echo $car['year']; ?></td>
                                                                </tr>
                                                                <tr>
                                                                    <th>Plate Number:</th>
                                                                    <td><strong><?php echo $car['plate_number']; ?></strong></td>
                                                                </tr>
                                                            </table>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <table class="table table-bordered">
                                                                <tr>
                                                                    <th>RFID Tags:</th>
                                                                    <td><?php echo str_replace(',', ', ', $car['rfid_tags']); ?></td>
                                                                </tr>
                                                                <tr>
                                                                    <th>RFID Accounts:</th>
                                                                    <td><?php echo nl2br($car['rfid_account_numbers']); ?></td>
                                                                </tr>
                                                                <tr>
                                                                    <th>Dashcam:</th>
                                                                    <td><?php echo $car['dashcam']; ?></td>
                                                                </tr>
                                                                <tr>
                                                                    <th>Daily Rate:</th>
                                                                    <td><?php echo formatCurrency($car['daily_rate']); ?></td>
                                                                </tr>
                                                            </table>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Add Car Modal -->
    <div class="modal fade" id="addCarModal" tabindex="-1" aria-labelledby="addCarModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" action="" enctype="multipart/form-data">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title" id="addCarModalLabel"><i class="fas fa-plus"></i> Add New Car</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="brand" class="form-label">Brand *</label>
                                <input type="text" class="form-control" id="brand" name="brand" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="model" class="form-label">Model *</label>
                                <input type="text" class="form-control" id="model" name="model" required>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="year" class="form-label">Year *</label>
                                <select class="form-select" id="year" name="year" required>
                                    <option value="">Select Year</option>
                                    <?php for ($y = date('Y'); $y >= 2000; $y--): ?>
                                    <option value="<?php echo $y; ?>"><?php echo $y; ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="plate_number" class="form-label">Plate Number *</label>
                                <input type="text" class="form-control" id="plate_number" name="plate_number" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="daily_rate" class="form-label">Daily Rate (₱) *</label>
                                <input type="number" class="form-control" id="daily_rate" name="daily_rate" step="0.01" required>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">RFID Tags</label>
                                <div class="border rounded p-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="rfid_tags[]" value="EasyTrip" id="easytrip">
                                        <label class="form-check-label" for="easytrip">EasyTrip</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="rfid_tags[]" value="AutoSweep" id="autosweep">
                                        <label class="form-check-label" for="autosweep">AutoSweep</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="rfid_tags[]" value="One RFID" id="onerfid">
                                        <label class="form-check-label" for="onerfid">One RFID</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="rfid_tags[]" value="none" id="nones" checked>
                                        <label class="form-check-label" for="nones">None</label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label for="rfid_account_numbers" class="form-label">RFID Account Numbers</label>
                                <textarea class="form-control" id="rfid_account_numbers" name="rfid_account_numbers" rows="3" placeholder="Separate multiple accounts with semicolons (;)"></textarea>
                                <small class="text-muted">Format: RFID Type - Account Number</small>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="dashcam" class="form-label">Dashcam</label>
                                <select class="form-select" id="dashcam" name="dashcam" required>
                                    <option value="Yes">Yes</option>
                                    <option value="No" selected>No</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status" required>
                                    <option value="available" selected>Available</option>
                                    <option value="maintenance">Maintenance</option>
                                    <option value="rented">Rented</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="car_images" class="form-label">Car Images</label>
                            <input type="file" class="form-control" id="car_images" name="car_images[]" multiple accept="image/*">
                            <div class="form-text">Upload multiple images. First image will be primary.</div>
                            <div class="image-preview-container mt-2" id="imagePreview"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Car</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Car Modal -->
    <div class="modal fade" id="editCarModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form method="POST" action="" enctype="multipart/form-data">
                    <div class="modal-header bg-warning text-dark">
                        <h5 class="modal-title"><i class="fas fa-edit"></i> Edit Car</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="car_id" id="edit_car_id">
                        <!-- Form fields same as add modal, pre-filled with data -->
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning">Update Car</button>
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
    <!-- Custom JS -->
    <script src="../assets/js/main.js"></script>
    
    <script>
        $(document).ready(function() {
            // Initialize DataTable
            $('#carsTable').DataTable({
                pageLength: 10,
                order: [[0, 'desc']]
            });
            
            // Handle edit button click
            $('.edit-car').click(function() {
                const car = $(this).data('car');
                $('#edit_car_id').val(car.id);
                $('#editCarModal #brand').val(car.brand);
                $('#editCarModal #model').val(car.model);
                $('#editCarModal #year').val(car.year);
                $('#editCarModal #plate_number').val(car.plate_number);
                $('#editCarModal #daily_rate').val(car.daily_rate);
                
                // Set RFID tags
                const rfidTags = car.rfid_tags.split(',');
                $('#editCarModal input[name="rfid_tags[]"]').prop('checked', false);
                rfidTags.forEach(tag => {
                    $(`#editCarModal input[value="${tag.trim()}"]`).prop('checked', true);
                });
                
                $('#editCarModal #rfid_account_numbers').val(car.rfid_account_numbers);
                $('#editCarModal #dashcam').val(car.dashcam);
                $('#editCarModal #status').val(car.status);
            });
            
            // Image preview for upload
            $('#car_images').change(function() {
                $('#imagePreview').empty();
                const files = this.files;
                
                for (let i = 0; i < files.length; i++) {
                    const file = files[i];
                    const reader = new FileReader();
                    
                    reader.onload = function(e) {
                        const img = $('<img>').addClass('image-preview').attr('src', e.target.result);
                        $('#imagePreview').append(img);
                    }
                    
                    reader.readAsDataURL(file);
                }
            });
            
            // Handle none checkbox
            $('input[name="rfid_tags[]"][value="none"]').change(function() {
                if ($(this).is(':checked')) {
                    $('input[name="rfid_tags[]"]').not(this).prop('checked', false);
                }
            });
            
            $('input[name="rfid_tags[]"]').not('[value="none"]').change(function() {
                if ($(this).is(':checked')) {
                    $('input[name="rfid_tags[]"][value="none"]').prop('checked', false);
                }
            });
        });
    </script>
</body>
</html>