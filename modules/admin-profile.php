<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('../login.php');
}

$page = 'admin-profile';
$message = '';
$error = '';
$success = '';

// Get current user info
$user_id = $_SESSION['user_id'];
$query = "SELECT * FROM users WHERE id = $user_id";
$user_result = $db->query($query);
$user = $user_result->fetch_assoc();

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_profile'])) {
        $first_name = sanitize($_POST['first_name']);
        $last_name = sanitize($_POST['last_name']);
        $email = sanitize($_POST['email']);
        $mobile_number = sanitize($_POST['mobile_number']);
        
        // Check if email exists for another user
        $email_check = $db->query("SELECT id FROM users WHERE email = '$email' AND id != $user_id");
        if ($email_check->num_rows > 0) {
            $error = 'Email already exists for another user';
        } else {
            // Handle profile picture upload
            $profile_pic = $user['profile_pic'];
            if (!empty($_FILES['profile_pic']['name'])) {
                $upload = uploadFile($_FILES['profile_pic'], 'profile');
                if ($upload['success']) {
                    // Delete old profile picture if not default
                    if ($profile_pic != 'default.png') {
                        @unlink(PROFILE_UPLOAD_PATH . $profile_pic);
                    }
                    $profile_pic = $upload['filename'];
                } else {
                    $error = $upload['message'];
                }
            }
            
            if (empty($error)) {
                $stmt = $db->prepare("
                    UPDATE users SET 
                    first_name = ?, last_name = ?, email = ?, mobile_number = ?, profile_pic = ?
                    WHERE id = ?
                ");
                $stmt->bind_param("sssssi", $first_name, $last_name, $email, $mobile_number, $profile_pic, $user_id);
                
                if ($stmt->execute()) {
                    // Update session
                    $_SESSION['user_name'] = $first_name . ' ' . $last_name;
                    $_SESSION['user_email'] = $email;
                    $_SESSION['profile_pic'] = $profile_pic;
                    
                    logAction('Updated profile information', 'Profile', $user_id);
                    $success = 'Profile updated successfully!';
                    $message = $success;
                } else {
                    $error = 'Failed to update profile: ' . $stmt->error;
                }
            }
        }
    }
    
    // Handle password change
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        if (password_verify($current_password, $user['password'])) {
            if ($new_password === $confirm_password) {
                if (strlen($new_password) >= 6) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $db->query("UPDATE users SET password = '$hashed_password' WHERE id = $user_id");
                    
                    logAction('Changed password', 'Profile', $user_id);
                    $success = 'Password changed successfully!';
                    $message = $success;
                } else {
                    $error = 'New password must be at least 6 characters';
                }
            } else {
                $error = 'New passwords do not match';
            }
        } else {
            $error = 'Current password is incorrect';
        }
    }
}

// Get user activity
$activity_query = "
    SELECT * FROM action_trail 
    WHERE user_id = $user_id 
    ORDER BY created_at DESC 
    LIMIT 20
";
$activity_result = $db->query($activity_query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile | <?php echo SITE_NAME; ?></title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .profile-header {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            padding: 40px 20px;
            border-radius: 10px;
            margin-bottom: 30px;
            text-align: center;
        }
        
        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 4px solid white;
            margin: 0 auto 20px;
            overflow: hidden;
            position: relative;
        }
        
        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .profile-avatar-upload {
            position: absolute;
            bottom: 0;
            right: 0;
            background: rgba(0,0,0,0.7);
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        
        .profile-avatar-upload:hover {
            background: rgba(0,0,0,0.9);
        }
        
        .profile-stats {
            display: flex;
            justify-content: center;
            gap: 30px;
            margin-top: 20px;
        }
        
        .stat-item {
            text-align: center;
        }
        
        .stat-number {
            font-size: 24px;
            font-weight: bold;
            color: white;
        }
        
        .stat-label {
            font-size: 14px;
            opacity: 0.8;
        }
        
        .profile-tabs .nav-link {
            color: #495057;
            border: none;
            border-bottom: 3px solid transparent;
            padding: 10px 20px;
            font-weight: 500;
        }
        
        .profile-tabs .nav-link.active {
            color: #1e3a8a;
            border-bottom-color: #1e3a8a;
            background: none;
        }
        
        .profile-tabs .nav-link:hover {
            color: #3b82f6;
        }
        
        .info-card {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #f8f9fa;
        }
        
        .info-item:last-child {
            border-bottom: none;
        }
        
        .info-label {
            font-weight: 600;
            color: #495057;
        }
        
        .info-value {
            color: #6c757d;
        }
        
        .activity-item {
            padding: 15px;
            border-left: 3px solid #3b82f6;
            margin-bottom: 10px;
            background: #f8f9fa;
            border-radius: 0 5px 5px 0;
        }
        
        .activity-item:hover {
            background: #e9ecef;
        }
        
        .activity-time {
            font-size: 12px;
            color: #6c757d;
        }
        
        .password-strength {
            height: 5px;
            background: #dee2e6;
            margin-top: 5px;
            border-radius: 3px;
            overflow: hidden;
        }
        
        .password-strength-bar {
            height: 100%;
            width: 0%;
            transition: width 0.3s;
        }
        
        .strength-weak { background: #dc3545; }
        .strength-fair { background: #ffc107; }
        .strength-good { background: #198754; }
        .strength-strong { background: #198754; }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../includes/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2"><i class="fas fa-user-cog"></i> Admin Profile</h1>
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
                
                <!-- Profile Header -->
                <div class="profile-header">
                    <div class="profile-avatar">
                        <img src="../assets/uploads/profile/<?php echo $user['profile_pic']; ?>" 
                             id="profileAvatar"
                             onerror="this.src='https://ui-avatars.com/api/?name=<?php echo urlencode($user['first_name'] . '+' . $user['last_name']); ?>&background=3b82f6&color=fff'">
                        <div class="profile-avatar-upload" onclick="document.getElementById('profilePicInput').click()">
                            <i class="fas fa-camera"></i>
                        </div>
                    </div>
                    <h3><?php echo $user['first_name'] . ' ' . $user['last_name']; ?></h3>
                    <p class="mb-0">Administrator</p>
                    
                    <div class="profile-stats">
                        <div class="stat-item">
                            <div class="stat-number">
                                <?php 
                                $rentals_count = $db->query("SELECT COUNT(*) as count FROM rentals WHERE created_by = $user_id")->fetch_assoc()['count'];
                                echo $rentals_count;
                                ?>
                            </div>
                            <div class="stat-label">Rentals Created</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-number">
                                <?php 
                                $cars_count = $db->query("SELECT COUNT(*) as count FROM cars WHERE created_by = $user_id")->fetch_assoc()['count'];
                                echo $cars_count;
                                ?>
                            </div>
                            <div class="stat-label">Cars Added</div>
                        </div>
                        <div class="stat-item">
                            <div class="stat-number">
                                <?php 
                                $activity_count = $db->query("SELECT COUNT(*) as count FROM action_trail WHERE user_id = $user_id")->fetch_assoc()['count'];
                                echo $activity_count;
                                ?>
                            </div>
                            <div class="stat-label">Activities</div>
                        </div>
                    </div>
                </div>
                
                <!-- Tabs -->
                <ul class="nav nav-tabs profile-tabs" id="profileTab" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="profile-tab" data-bs-toggle="tab" data-bs-target="#profile" type="button">
                            <i class="fas fa-user"></i> Profile Information
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="password-tab" data-bs-toggle="tab" data-bs-target="#password" type="button">
                            <i class="fas fa-lock"></i> Change Password
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="activity-tab" data-bs-toggle="tab" data-bs-target="#activity" type="button">
                            <i class="fas fa-history"></i> Activity Log
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="settings-tab" data-bs-toggle="tab" data-bs-target="#settings" type="button">
                            <i class="fas fa-cog"></i> Settings
                        </button>
                    </li>
                </ul>
                
                <div class="tab-content" id="profileTabContent">
                    <!-- Profile Information Tab -->
                    <div class="tab-pane fade show active" id="profile" role="tabpanel">
                        <div class="row mt-4">
                            <div class="col-lg-8">
                                <div class="card shadow">
                                    <div class="card-header bg-primary text-white">
                                        <h5 class="mb-0"><i class="fas fa-user-edit"></i> Edit Profile</h5>
                                    </div>
                                    <div class="card-body">
                                        <form method="POST" action="" enctype="multipart/form-data">
                                            <input type="hidden" name="update_profile" value="1">
                                            <input type="file" id="profilePicInput" name="profile_pic" accept="image/*" class="d-none" onchange="previewProfileImage(this)">
                                            
                                            <div class="row">
                                                <div class="col-md-6 mb-3">
                                                    <label for="first_name" class="form-label">First Name *</label>
                                                    <input type="text" class="form-control" id="first_name" name="first_name" value="<?php echo $user['first_name']; ?>" required>
                                                </div>
                                                <div class="col-md-6 mb-3">
                                                    <label for="last_name" class="form-label">Last Name *</label>
                                                    <input type="text" class="form-control" id="last_name" name="last_name" value="<?php echo $user['last_name']; ?>" required>
                                                </div>
                                            </div>
                                            
                                            <div class="row">
                                                <div class="col-md-6 mb-3">
                                                    <label for="email" class="form-label">Email Address *</label>
                                                    <input type="email" class="form-control" id="email" name="email" value="<?php echo $user['email']; ?>" required>
                                                </div>
                                                <div class="col-md-6 mb-3">
                                                    <label for="mobile_number" class="form-label">Mobile Number *</label>
                                                    <input type="tel" class="form-control" id="mobile_number" name="mobile_number" value="<?php echo $user['mobile_number']; ?>" pattern="[0-9]{11}" required>
                                                </div>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <label class="form-label">Profile Picture</label>
                                                <div class="input-group">
                                                    <input type="text" class="form-control" value="<?php echo $user['profile_pic']; ?>" readonly>
                                                    <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('profilePicInput').click()">
                                                        <i class="fas fa-upload"></i> Upload
                                                    </button>
                                                </div>
                                                <div class="form-text">Click upload button to change profile picture</div>
                                            </div>
                                            
                                            <div class="text-end">
                                                <button type="submit" class="btn btn-primary">
                                                    <i class="fas fa-save"></i> Save Changes
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-lg-4">
                                <div class="card shadow">
                                    <div class="card-header bg-info text-white">
                                        <h5 class="mb-0"><i class="fas fa-info-circle"></i> Account Information</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="info-card">
                                            <div class="info-item">
                                                <span class="info-label">User Type:</span>
                                                <span class="info-value"><?php echo ucfirst($user['user_type']); ?></span>
                                            </div>
                                            <div class="info-item">
                                                <span class="info-label">Account Status:</span>
                                                <span class="info-value">
                                                    <span class="badge bg-success">Active</span>
                                                </span>
                                            </div>
                                            <div class="info-item">
                                                <span class="info-label">Member Since:</span>
                                                <span class="info-value"><?php echo date('F d, Y', strtotime($user['created_at'])); ?></span>
                                            </div>
                                            <div class="info-item">
                                                <span class="info-label">Last Login:</span>
                                                <span class="info-value">
                                                    <?php 
                                                    $last_login = $db->query("
                                                        SELECT created_at FROM action_trail 
                                                        WHERE user_id = $user_id AND action = 'User logged in' 
                                                        ORDER BY created_at DESC LIMIT 1
                                                    ")->fetch_assoc();
                                                    echo $last_login ? date('M d, Y H:i', strtotime($last_login['created_at'])) : 'Never';
                                                    ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Change Password Tab -->
                    <div class="tab-pane fade" id="password" role="tabpanel">
                        <div class="row mt-4">
                            <div class="col-lg-6">
                                <div class="card shadow">
                                    <div class="card-header bg-warning">
                                        <h5 class="mb-0"><i class="fas fa-key"></i> Change Password</h5>
                                    </div>
                                    <div class="card-body">
                                        <form method="POST" action="">
                                            <input type="hidden" name="change_password" value="1">
                                            
                                            <div class="mb-3">
                                                <label for="current_password" class="form-label">Current Password *</label>
                                                <div class="input-group">
                                                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                                                    <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('current_password')">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <label for="new_password" class="form-label">New Password *</label>
                                                <div class="input-group">
                                                    <input type="password" class="form-control" id="new_password" name="new_password" required onkeyup="checkPasswordStrength(this.value)">
                                                    <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('new_password')">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                </div>
                                                <div class="password-strength">
                                                    <div class="password-strength-bar" id="passwordStrengthBar"></div>
                                                </div>
                                                <div class="form-text" id="passwordStrengthText">Password strength</div>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <label for="confirm_password" class="form-label">Confirm New Password *</label>
                                                <div class="input-group">
                                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                                    <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('confirm_password')">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            
                                            <div class="text-end">
                                                <button type="submit" class="btn btn-warning">
                                                    <i class="fas fa-sync-alt"></i> Change Password
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-lg-6">
                                <div class="card shadow">
                                    <div class="card-header bg-light">
                                        <h5 class="mb-0"><i class="fas fa-shield-alt"></i> Password Requirements</h5>
                                    </div>
                                    <div class="card-body">
                                        <ul class="list-group list-group-flush">
                                            <li class="list-group-item">
                                                <i class="fas fa-check text-success me-2"></i>
                                                Minimum 6 characters
                                            </li>
                                            <li class="list-group-item">
                                                <i class="fas fa-check text-success me-2"></i>
                                                Use both letters and numbers
                                            </li>
                                            <li class="list-group-item">
                                                <i class="fas fa-check text-success me-2"></i>
                                                Include special characters
                                            </li>
                                            <li class="list-group-item">
                                                <i class="fas fa-check text-success me-2"></i>
                                                Avoid common passwords
                                            </li>
                                            <li class="list-group-item">
                                                <i class="fas fa-check text-success me-2"></i>
                                                Don't reuse old passwords
                                            </li>
                                        </ul>
                                        <div class="alert alert-info mt-3">
                                            <i class="fas fa-info-circle"></i>
                                            <strong>Tip:</strong> Use a combination of uppercase, lowercase, numbers, and symbols for a strong password.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Activity Log Tab -->
                    <div class="tab-pane fade" id="activity" role="tabpanel">
                        <div class="card shadow mt-4">
                            <div class="card-header bg-secondary text-white">
                                <h5 class="mb-0"><i class="fas fa-history"></i> Recent Activity</h5>
                            </div>
                            <div class="card-body">
                                <?php if ($activity_result->num_rows > 0): ?>
                                <div class="activity-list">
                                    <?php while ($activity = $activity_result->fetch_assoc()): ?>
                                    <div class="activity-item">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <p class="mb-1"><?php echo htmlspecialchars($activity['action']); ?></p>
                                                <?php if ($activity['module']): ?>
                                                <span class="badge bg-info"><?php echo $activity['module']; ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-end">
                                                <div class="activity-time">
                                                    <?php echo date('M d, Y H:i', strtotime($activity['created_at'])); ?>
                                                </div>
                                                <?php if ($activity['ip_address']): ?>
                                                <small class="text-muted"><?php echo $activity['ip_address']; ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endwhile; ?>
                                </div>
                                <?php else: ?>
                                <p class="text-muted text-center py-4">No activity recorded yet</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Settings Tab -->
                    <div class="tab-pane fade" id="settings" role="tabpanel">
                        <div class="row mt-4">
                            <div class="col-lg-6">
                                <div class="card shadow">
                                    <div class="card-header bg-dark text-white">
                                        <h5 class="mb-0"><i class="fas fa-bell"></i> Notification Settings</h5>
                                    </div>
                                    <div class="card-body">
                                        <form>
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="emailNotifications" checked>
                                                <label class="form-check-label" for="emailNotifications">
                                                    Email Notifications
                                                </label>
                                            </div>
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="smsNotifications">
                                                <label class="form-check-label" for="smsNotifications">
                                                    SMS Notifications
                                                </label>
                                            </div>
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="bookingAlerts" checked>
                                                <label class="form-check-label" for="bookingAlerts">
                                                    New Booking Alerts
                                                </label>
                                            </div>
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="paymentAlerts" checked>
                                                <label class="form-check-label" for="paymentAlerts">
                                                    Payment Alerts
                                                </label>
                                            </div>
                                            <div class="form-check form-switch mb-3">
                                                <input class="form-check-input" type="checkbox" id="maintenanceAlerts">
                                                <label class="form-check-label" for="maintenanceAlerts">
                                                    Maintenance Alerts
                                                </label>
                                            </div>
                                            <div class="text-end">
                                                <button type="button" class="btn btn-dark" onclick="saveNotificationSettings()">
                                                    <i class="fas fa-save"></i> Save Settings
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-lg-6">
                                <div class="card shadow">
                                    <div class="card-header bg-danger text-white">
                                        <h5 class="mb-0"><i class="fas fa-exclamation-triangle"></i> Danger Zone</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="alert alert-warning">
                                            <i class="fas fa-exclamation-triangle"></i>
                                            <strong>Warning:</strong> These actions are irreversible. Please proceed with caution.
                                        </div>
                                        
                                        <div class="mb-3">
                                            <h6>Export Data</h6>
                                            <p class="text-muted">Export all your data in JSON format.</p>
                                            <button type="button" class="btn btn-outline-primary" onclick="exportUserData()">
                                                <i class="fas fa-download"></i> Export My Data
                                            </button>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <h6>Delete Account</h6>
                                            <p class="text-muted">Permanently delete your account and all associated data.</p>
                                            <button type="button" class="btn btn-outline-danger" onclick="showDeleteAccountModal()">
                                                <i class="fas fa-trash"></i> Delete Account
                                            </button>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <h6>Session Management</h6>
                                            <p class="text-muted">View and manage your active sessions.</p>
                                            <button type="button" class="btn btn-outline-info" onclick="viewSessions()">
                                                <i class="fas fa-desktop"></i> Active Sessions
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Delete Account Modal -->
    <div class="modal fade" id="deleteAccountModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">Delete Account</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-triangle"></i>
                        <strong>This action cannot be undone!</strong>
                    </div>
                    <p>Are you sure you want to delete your account? This will:</p>
                    <ul>
                        <li>Permanently delete your account</li>
                        <li>Remove all your personal information</li>
                        <li>Delete all rentals created by you</li>
                        <li>Remove all your activity logs</li>
                    </ul>
                    <p>To confirm, please type "DELETE" below:</p>
                    <input type="text" class="form-control" id="deleteConfirm" placeholder="Type DELETE to confirm">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteBtn" disabled>
                        <i class="fas fa-trash"></i> Delete Account
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Custom JS -->
    <script src="../assets/js/main.js"></script>
    
    <script>
        // Profile image preview
        function previewProfileImage(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('profileAvatar').src = e.target.result;
                }
                reader.readAsDataURL(input.files[0]);
            }
        }
        
        // Toggle password visibility
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const button = input.nextElementSibling;
            const icon = button.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }
        
        // Password strength checker
        function checkPasswordStrength(password) {
            const bar = document.getElementById('passwordStrengthBar');
            const text = document.getElementById('passwordStrengthText');
            
            let strength = 0;
            let message = '';
            let color = '';
            
            // Length check
            if (password.length >= 8) strength++;
            if (password.length >= 12) strength++;
            
            // Character variety checks
            if (/[a-z]/.test(password)) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;
            
            // Determine strength level
            if (password.length === 0) {
                message = 'Password strength';
                color = '';
                bar.style.width = '0%';
            } else if (strength <= 2) {
                message = 'Weak';
                color = 'strength-weak';
                bar.style.width = '25%';
            } else if (strength <= 4) {
                message = 'Fair';
                color = 'strength-fair';
                bar.style.width = '50%';
            } else if (strength <= 5) {
                message = 'Good';
                color = 'strength-good';
                bar.style.width = '75%';
            } else {
                message = 'Strong';
                color = 'strength-strong';
                bar.style.width = '100%';
            }
            
            bar.className = 'password-strength-bar ' + color;
            text.textContent = message;
        }
        
        // Delete account confirmation
        function showDeleteAccountModal() {
            const modal = new bootstrap.Modal(document.getElementById('deleteAccountModal'));
            modal.show();
            
            document.getElementById('deleteConfirm').addEventListener('input', function() {
                document.getElementById('confirmDeleteBtn').disabled = 
                    this.value.toUpperCase() !== 'DELETE';
            });
            
            document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
                if (confirm('Are you absolutely sure? This cannot be undone!')) {
                    // Submit delete request
                    fetch('ajax/delete-account.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({ confirm: true })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Account deleted successfully. You will be logged out.');
                            window.location.href = '../logout.php';
                        } else {
                            alert('Error: ' + data.message);
                        }
                    })
                    .catch(error => {
                        alert('Error deleting account');
                        console.error(error);
                    });
                }
            });
        }
        
        // Save notification settings
        function saveNotificationSettings() {
            const settings = {
                email: document.getElementById('emailNotifications').checked,
                sms: document.getElementById('smsNotifications').checked,
                booking: document.getElementById('bookingAlerts').checked,
                payment: document.getElementById('paymentAlerts').checked,
                maintenance: document.getElementById('maintenanceAlerts').checked
            };
            
            fetch('ajax/save-settings.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(settings)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Settings saved successfully!');
                } else {
                    alert('Error saving settings');
                }
            });
        }
        
        // Export user data
        function exportUserData() {
            if (confirm('Export all your data? This may take a moment.')) {
                fetch('ajax/export-data.php')
                    .then(response => response.blob())
                    .then(blob => {
                        const url = window.URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = url;
                        a.download = `user-data-${new Date().toISOString().split('T')[0]}.json`;
                        document.body.appendChild(a);
                        a.click();
                        window.URL.revokeObjectURL(url);
                        document.body.removeChild(a);
                    });
            }
        }
        
        // View active sessions
        function viewSessions() {
            fetch('ajax/get-sessions.php')
                .then(response => response.json())
                .then(data => {
                    let html = '<h5>Active Sessions</h5>';
                    if (data.length > 0) {
                        html += '<div class="list-group mt-3">';
                        data.forEach(session => {
                            html += `
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <strong>${session.browser}</strong><br>
                                            <small>${session.ip_address} - ${session.last_activity}</small>
                                        </div>
                                        ${session.current ? 
                                            '<span class="badge bg-success">Current</span>' : 
                                            '<button class="btn btn-sm btn-danger" onclick="revokeSession(${session.id})">Revoke</button>'
                                        }
                                    </div>
                                </div>
                            `;
                        });
                        html += '</div>';
                    } else {
                        html += '<p class="text-muted">No active sessions</p>';
                    }
                    
                    // Show in modal or alert
                    alertModal('Active Sessions', html);
                });
        }
        
        function alertModal(title, content) {
            // Create modal dynamically
            const modalHtml = `
                <div class="modal fade" id="alertModal">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">${title}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                ${content}
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            // Remove existing modal if any
            const existingModal = document.getElementById('alertModal');
            if (existingModal) {
                existingModal.remove();
            }
            
            // Add modal to body
            document.body.insertAdjacentHTML('beforeend', modalHtml);
            
            // Show modal
            const modal = new bootstrap.Modal(document.getElementById('alertModal'));
            modal.show();
        }
        
        // Revoke session
        function revokeSession(sessionId) {
            if (confirm('Revoke this session?')) {
                fetch('ajax/revoke-session.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ session_id: sessionId })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Session revoked successfully');
                        viewSessions();
                    } else {
                        alert('Error revoking session');
                    }
                });
            }
        }
    </script>
</body>
</html>