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
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$password = isset($_POST['password']) ? $_POST['password'] : '';

// Validate input
$errors = [];

if (empty($email)) {
    $errors['email'] = 'Email is required';
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Invalid email format';
}

if (empty($password)) {
    $errors['password'] = 'Password is required';
}

// If there are validation errors
if (!empty($errors)) {
    echo json_encode(['success' => false, 'message' => 'Validation failed', 'errors' => $errors]);
    exit;
}

// Check if user exists
$stmt = $db->prepare("SELECT id, first_name, last_name, email, password, user_type, profile_pic, status FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid email or password']);
    exit;
}

$user = $result->fetch_assoc();

// Check if account is active
if ($user['status'] !== 'active') {
    echo json_encode(['success' => false, 'message' => 'Account is inactive. Please contact administrator.']);
    exit;
}

// Verify password
if (!password_verify($password, $user['password'])) {
    // Log failed attempt
    logFailedLoginAttempt($email, $_SERVER['REMOTE_ADDR']);
    
    echo json_encode(['success' => false, 'message' => 'Invalid email or password']);
    exit;
}

// Check for brute force protection
if (isBruteForce($email)) {
    echo json_encode(['success' => false, 'message' => 'Too many failed attempts. Please try again later.']);
    exit;
}

// Start session and set user data
session_start();
$_SESSION['user_id'] = $user['id'];
$_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
$_SESSION['user_email'] = $user['email'];
$_SESSION['user_type'] = $user['user_type'];
$_SESSION['profile_pic'] = $user['profile_pic'];
$_SESSION['login_time'] = time();

// Set session timeout (30 minutes)
$_SESSION['session_timeout'] = time() + (30 * 60);

// Update last login
$db->query("UPDATE users SET last_login = NOW() WHERE id = {$user['id']}");

// Log successful login
logAction('User logged in', 'Authentication', $user['id']);

// Clear failed attempts
clearFailedAttempts($email);

// Set remember me cookie if requested
if (isset($_POST['remember']) && $_POST['remember'] === 'on') {
    $token = bin2hex(random_bytes(32));
    $expires = time() + (30 * 24 * 60 * 60); // 30 days
    
    setcookie('remember_token', $token, $expires, '/', '', true, true);
    
    // Store in database
    $stmt = $db->prepare("INSERT INTO remember_tokens (user_id, token, expires_at) VALUES (?, ?, ?)");
    $expires_date = date('Y-m-d H:i:s', $expires);
    $stmt->bind_param("iss", $user['id'], $token, $expires_date);
    $stmt->execute();
}

echo json_encode([
    'success' => true,
    'message' => 'Login successful',
    'redirect' => 'dashboard.php',
    'user' => [
        'name' => $user['first_name'] . ' ' . $user['last_name'],
        'email' => $user['email'],
        'type' => $user['user_type']
    ]
]);

function logFailedLoginAttempt($email, $ip) {
    global $db;
    
    $stmt = $db->prepare("INSERT INTO login_attempts (email, ip_address, attempted_at) VALUES (?, ?, NOW())");
    $stmt->bind_param("ss", $email, $ip);
    $stmt->execute();
}

function isBruteForce($email) {
    global $db;
    
    $time_window = time() - (15 * 60); // 15 minutes ago
    $time_window_str = date('Y-m-d H:i:s', $time_window);
    
    $result = $db->query("
        SELECT COUNT(*) as attempts 
        FROM login_attempts 
        WHERE email = '$email' 
        AND attempted_at > '$time_window_str'
        AND success = 0
    ");
    
    $row = $result->fetch_assoc();
    return $row['attempts'] >= 5; // 5 failed attempts in 15 minutes
}

function clearFailedAttempts($email) {
    global $db;
    $db->query("DELETE FROM login_attempts WHERE email = '$email'");
}
?>