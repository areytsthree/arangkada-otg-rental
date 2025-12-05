<?php
require_once 'config/constants.php';
require_once 'config/functions.php';

// Redirect if already logged in
if (isLoggedIn()) {
    redirect('dashboard.php');
}

$message = '';
$error = '';
$show_form = false;

// Check for token
$token = isset($_GET['token']) ? $_GET['token'] : '';

if (empty($token)) {
    $error = 'Invalid or missing reset token.';
} else {
    // Validate token
    $stmt = $db->prepare("SELECT email, expires_at, used FROM password_reset_tokens WHERE token = ?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows == 1) {
        $token_data = $result->fetch_assoc();
        
        // Check if token is expired
        if (strtotime($token_data['expires_at']) < time()) {
            $error = 'Reset token has expired. Please request a new password reset.';
            // Delete expired token
            $db->query("DELETE FROM password_reset_tokens WHERE token = '$token'");
        } elseif ($token_data['used']) {
            $error = 'This reset token has already been used. Please request a new password reset.';
        } else {
            $show_form = true;
            $email = $token_data['email'];
        }
    } else {
        $error = 'Invalid reset token.';
    }
}

// Handle password reset form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reset_password'])) {
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    $token = $_POST['token'];
    
    if (empty($new_password) || empty($confirm_password)) {
        $error = 'Please fill in all fields.';
    } elseif ($new_password !== $confirm_password) {
        $error = 'Passwords do not match.';
    } elseif (strlen($new_password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } else {
        // Get email from token
        $stmt = $db->prepare("SELECT email FROM password_reset_tokens WHERE token = ? AND used = 0");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 1) {
            $token_data = $result->fetch_assoc();
            $email = $token_data['email'];
            
            // Hash the new password
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            
            // Update user's password
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE email = ?");
            $stmt->bind_param("ss", $hashed_password, $email);
            
            if ($stmt->execute()) {
                // Mark token as used
                $db->query("UPDATE password_reset_tokens SET used = 1 WHERE token = '$token'");
                
                // Get user info for logging
                $user_result = $db->query("SELECT id FROM users WHERE email = '$email'");
                $user = $user_result->fetch_assoc();
                
                // Log the password reset
                logAction('Password reset via email link', 'Authentication', $user['id']);
                
                $message = 'Password has been reset successfully! You can now login with your new password.';
                $show_form = false;
            } else {
                $error = 'Failed to reset password. Please try again.';
            }
        } else {
            $error = 'Invalid or expired reset token.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | <?php echo SITE_NAME; ?></title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/custom.css">
    <style>
        .reset-container {
            min-height: 100vh;
            background: linear-gradient(135deg, var(--light-blue) 0%, var(--secondary-blue) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .reset-card {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 60px rgba(30, 58, 138, 0.3);
            width: 100%;
            max-width: 500px;
        }
        
        .brand-logo {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .brand-logo i {
            font-size: 40px;
            color: white;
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
        
        .requirements-list {
            list-style: none;
            padding-left: 0;
            margin-top: 10px;
        }
        
        .requirements-list li {
            padding: 5px 0;
            font-size: 14px;
        }
        
        .requirements-list li.valid {
            color: #198754;
        }
        
        .requirements-list li.invalid {
            color: #6c757d;
        }
        
        .requirements-list li i {
            margin-right: 8px;
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <div class="reset-card">
            <div class="text-center mb-4">
                <div class="brand-logo">
                    <i class="fas fa-key"></i>
                </div>
                <h2>Reset Password</h2>
                <p class="text-muted">Create a new password for your account</p>
            </div>
            
            <?php if ($message): ?>
            <div class="alert alert-success" role="alert">
                <i class="fas fa-check-circle"></i> <?php echo $message; ?>
                <div class="mt-3">
                    <a href="login.php" class="btn btn-success">
                        <i class="fas fa-sign-in-alt"></i> Go to Login
                    </a>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
            <div class="alert alert-danger" role="alert">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                <div class="mt-3">
                    <a href="forgot-password.php" class="btn btn-primary">
                        <i class="fas fa-redo"></i> Request New Reset Link
                    </a>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($show_form): ?>
            <form method="POST" action="" id="resetPasswordForm">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                <input type="hidden" name="reset_password" value="1">
                
                <div class="mb-3">
                    <label for="new_password" class="form-label">New Password *</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" class="form-control" id="new_password" name="new_password" 
                               required onkeyup="checkPasswordStrength(this.value)">
                        <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('new_password')">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <div class="password-strength">
                        <div class="password-strength-bar" id="passwordStrengthBar"></div>
                    </div>
                    <div class="form-text" id="passwordStrengthText">Password strength</div>
                    
                    <ul class="requirements-list" id="passwordRequirements">
                        <li class="invalid" id="reqLength">
                            <i class="far fa-circle"></i> At least 6 characters
                        </li>
                        <li class="invalid" id="reqUpper">
                            <i class="far fa-circle"></i> At least one uppercase letter
                        </li>
                        <li class="invalid" id="reqLower">
                            <i class="far fa-circle"></i> At least one lowercase letter
                        </li>
                        <li class="invalid" id="reqNumber">
                            <i class="far fa-circle"></i> At least one number
                        </li>
                    </ul>
                </div>
                
                <div class="mb-3">
                    <label for="confirm_password" class="form-label">Confirm New Password *</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                               required onkeyup="checkPasswordMatch()">
                        <button type="button" class="btn btn-outline-secondary" onclick="togglePassword('confirm_password')">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <div class="form-text" id="passwordMatchText"></div>
                </div>
                
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary" id="resetBtn">
                        <i class="fas fa-sync-alt"></i> Reset Password
                    </button>
                    <a href="login.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Login
                    </a>
                </div>
            </form>
            <?php endif; ?>
            
            <?php if (!$show_form && !$message && !$error): ?>
            <div class="text-center py-4">
                <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                <h4>Invalid Request</h4>
                <p class="text-muted">The password reset link is invalid or has expired.</p>
                <a href="forgot-password.php" class="btn btn-primary">
                    <i class="fas fa-redo"></i> Request New Reset Link
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script>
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
            const requirements = {
                length: document.getElementById('reqLength'),
                upper: document.getElementById('reqUpper'),
                lower: document.getElementById('reqLower'),
                number: document.getElementById('reqNumber')
            };
            
            let strength = 0;
            let message = '';
            let color = '';
            
            // Check requirements
            if (password.length >= 6) {
                requirements.length.classList.remove('invalid');
                requirements.length.classList.add('valid');
                requirements.length.querySelector('i').className = 'fas fa-check-circle';
                strength++;
            } else {
                requirements.length.classList.remove('valid');
                requirements.length.classList.add('invalid');
                requirements.length.querySelector('i').className = 'far fa-circle';
            }
            
            if (/[A-Z]/.test(password)) {
                requirements.upper.classList.remove('invalid');
                requirements.upper.classList.add('valid');
                requirements.upper.querySelector('i').className = 'fas fa-check-circle';
                strength++;
            } else {
                requirements.upper.classList.remove('valid');
                requirements.upper.classList.add('invalid');
                requirements.upper.querySelector('i').className = 'far fa-circle';
            }
            
            if (/[a-z]/.test(password)) {
                requirements.lower.classList.remove('invalid');
                requirements.lower.classList.add('valid');
                requirements.lower.querySelector('i').className = 'fas fa-check-circle';
                strength++;
            } else {
                requirements.lower.classList.remove('valid');
                requirements.lower.classList.add('invalid');
                requirements.lower.querySelector('i').className = 'far fa-circle';
            }
            
            if (/[0-9]/.test(password)) {
                requirements.number.classList.remove('invalid');
                requirements.number.classList.add('valid');
                requirements.number.querySelector('i').className = 'fas fa-check-circle';
                strength++;
            } else {
                requirements.number.classList.remove('valid');
                requirements.number.classList.add('invalid');
                requirements.number.querySelector('i').className = 'far fa-circle';
            }
            
            // Determine strength level
            if (password.length === 0) {
                message = 'Password strength';
                color = '';
                bar.style.width = '0%';
            } else if (strength <= 1) {
                message = 'Very Weak';
                color = 'bg-danger';
                bar.style.width = '25%';
            } else if (strength <= 2) {
                message = 'Weak';
                color = 'bg-warning';
                bar.style.width = '50%';
            } else if (strength <= 3) {
                message = 'Good';
                color = 'bg-info';
                bar.style.width = '75%';
            } else {
                message = 'Strong';
                color = 'bg-success';
                bar.style.width = '100%';
            }
            
            bar.className = 'password-strength-bar ' + color;
            text.textContent = message;
            
            // Also check password match
            checkPasswordMatch();
        }
        
        // Check password match
        function checkPasswordMatch() {
            const password = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const matchText = document.getElementById('passwordMatchText');
            
            if (confirmPassword === '') {
                matchText.textContent = '';
                matchText.className = 'form-text';
            } else if (password === confirmPassword) {
                matchText.textContent = '✓ Passwords match';
                matchText.className = 'form-text text-success';
            } else {
                matchText.textContent = '✗ Passwords do not match';
                matchText.className = 'form-text text-danger';
            }
        }
        
        // Form validation
        document.getElementById('resetPasswordForm').addEventListener('submit', function(e) {
            const password = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            // Check password requirements
            const hasLength = password.length >= 6;
            const hasUpper = /[A-Z]/.test(password);
            const hasLower = /[a-z]/.test(password);
            const hasNumber = /[0-9]/.test(password);
            
            if (!hasLength || !hasUpper || !hasLower || !hasNumber) {
                e.preventDefault();
                alert('Please meet all password requirements: at least 6 characters with uppercase, lowercase, and number.');
                return false;
            }
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match. Please confirm your new password.');
                return false;
            }
            
            return true;
        });
        
        // Auto-focus password field when form is shown
        <?php if ($show_form): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('new_password').focus();
        });
        <?php endif; ?>
    </script>
</body>
</html>