<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

header('Content-Type: application/json');

// Allow only POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get POST data
$first_name = isset($_POST['first_name']) ? trim($_POST['first_name']) : '';
$last_name = isset($_POST['last_name']) ? trim($_POST['last_name']) : '';
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$mobile_number = isset($_POST['mobile_number']) ? trim($_POST['mobile_number']) : '';
$password = isset($_POST['password']) ? $_POST['password'] : '';
$confirm_password = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

// Validate input
$errors = [];

// First name validation
if (empty($first_name)) {
    $errors['first_name'] = 'First name is required';
} elseif (strlen($first_name) < 2) {
    $errors['first_name'] = 'First name must be at least 2 characters';
} elseif (!preg_match('/^[a-zA-Z\s]+$/', $first_name)) {
    $errors['first_name'] = 'First name can only contain letters and spaces';
}

// Last name validation
if (empty($last_name)) {
    $errors['last_name'] = 'Last name is required';
} elseif (strlen($last_name) < 2) {
    $errors['last_name'] = 'Last name must be at least 2 characters';
} elseif (!preg_match('/^[a-zA-Z\s]+$/', $last_name)) {
    $errors['last_name'] = 'Last name can only contain letters and spaces';
}

// Email validation
if (empty($email)) {
    $errors['email'] = 'Email is required';
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Invalid email format';
} else {
    // Check if email already exists
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $errors['email'] = 'Email already registered';
    }
}

// Mobile number validation
if (empty($mobile_number)) {
    $errors['mobile_number'] = 'Mobile number is required';
} elseif (!preg_match('/^09[0-9]{9}$/', $mobile_number)) {
    $errors['mobile_number'] = 'Mobile number must be 11 digits starting with 09';
} else {
    // Check if mobile number already exists
    $stmt = $db->prepare("SELECT id FROM users WHERE mobile_number = ?");
    $stmt->bind_param("s", $mobile_number);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $errors['mobile_number'] = 'Mobile number already registered';
    }
}

// Password validation
if (empty($password)) {
    $errors['password'] = 'Password is required';
} elseif (strlen($password) < 6) {
    $errors['password'] = 'Password must be at least 6 characters';
} elseif (!preg_match('/[A-Z]/', $password)) {
    $errors['password'] = 'Password must contain at least one uppercase letter';
} elseif (!preg_match('/[a-z]/', $password)) {
    $errors['password'] = 'Password must contain at least one lowercase letter';
} elseif (!preg_match('/[0-9]/', $password)) {
    $errors['password'] = 'Password must contain at least one number';
}

// Confirm password validation
if (empty($confirm_password)) {
    $errors['confirm_password'] = 'Please confirm your password';
} elseif ($password !== $confirm_password) {
    $errors['confirm_password'] = 'Passwords do not match';
}

// If there are validation errors
if (!empty($errors)) {
    echo json_encode(['success' => false, 'message' => 'Validation failed', 'errors' => $errors]);
    exit;
}

// Hash password
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// Generate verification token
$verification_token = bin2hex(random_bytes(32));
$verification_expires = date('Y-m-d H:i:s', strtotime('+24 hours'));

// Insert user into database
$stmt = $db->prepare("
    INSERT INTO users (first_name, last_name, email, mobile_number, password, user_type, verification_token, verification_expires, created_at) 
    VALUES (?, ?, ?, ?, ?, 'admin', ?, ?, NOW())
");

$stmt->bind_param("sssssss", $first_name, $last_name, $email, $mobile_number, $hashed_password, $verification_token, $verification_expires);

if ($stmt->execute()) {
    $user_id = $db->getInsertId();
    
    // Log the registration
    logAction('New user registered', 'Authentication', $user_id);
    
    // Send verification email (in production)
    // sendVerificationEmail($email, $first_name, $verification_token);
    
    // Auto-login the user
    session_start();
    $_SESSION['user_id'] = $user_id;
    $_SESSION['user_name'] = $first_name . ' ' . $last_name;
    $_SESSION['user_email'] = $email;
    $_SESSION['user_type'] = 'admin';
    $_SESSION['profile_pic'] = 'default.png';
    $_SESSION['login_time'] = time();
    $_SESSION['session_timeout'] = time() + (30 * 60);
    
    echo json_encode([
        'success' => true,
        'message' => 'Registration successful! You have been logged in.',
        'redirect' => 'dashboard.php',
        'user' => [
            'name' => $first_name . ' ' . $last_name,
            'email' => $email
        ]
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Registration failed. Please try again.']);
}

function sendVerificationEmail($email, $name, $token) {
    $subject = 'Verify Your Email - ' . SITE_NAME;
    $verification_link = SITE_URL . 'verify-email.php?token=' . $token;
    
    $message = "
        <html>
        <head>
            <title>Email Verification</title>
        </head>
        <body>
            <h2>Welcome to " . SITE_NAME . "!</h2>
            <p>Hello $name,</p>
            <p>Thank you for registering. Please verify your email address by clicking the link below:</p>
            <p><a href='$verification_link'>Verify Email Address</a></p>
            <p>This link will expire in 24 hours.</p>
            <p>If you didn't create an account, you can safely ignore this email.</p>
            <br>
            <p>Best regards,<br>" . SITE_NAME . " Team</p>
        </body>
        </html>
    ";
    
    // In production, use PHPMailer or similar library
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= 'From: ' . ADMIN_EMAIL . "\r\n";
    
    mail($email, $subject, $message, $headers);
}
?>