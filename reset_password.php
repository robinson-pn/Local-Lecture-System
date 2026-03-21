<?php
session_start();
include("config/db.php");

$error = '';
$success = '';

// Check if token is provided
if(!isset($_GET['token']) || empty($_GET['token'])) {
    $error = "Invalid reset link. Please request a new password reset.";
} else {
    $token = $_GET['token'];
    
    // Verify token exists and is not expired
    $stmt = $conn->prepare("SELECT id, name FROM users WHERE reset_token = ? AND reset_expire > NOW()");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if($result->num_rows !== 1) {
        $error = "Invalid or expired reset link. Please request a new password reset.";
    }
    
    $stmt->close();
}

// Process password reset form
if(isset($_POST['reset_password']) && empty($error)) {
    $token = $_GET['token'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if(empty($new_password)) {
        $password_error = "Please enter a new password";
    } elseif(strlen($new_password) < 6) {
        $password_error = "Password must be at least 6 characters";
    } elseif($new_password !== $confirm_password) {
        $confirm_error = "Passwords do not match";
    } else {
        // Hash the new password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Update the password and clear the token
        $update_stmt = $conn->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_expire = NULL WHERE reset_token = ?");
        $update_stmt->bind_param("ss", $hashed_password, $token);
        
        if($update_stmt->execute()) {
            $success = true;
        } else {
            $error = "Error resetting password. Please try again.";
        }
        
        $update_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Local Lecture Sharing System</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .reset-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background-color: var(--bg-color, #f4f6f9);
        }

        .reset-card {
            background: var(--card-bg, #ffffff);
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.08);
            width: 100%;
            max-width: 400px;
            text-align: center;
        }

        .reset-card h2 {
            margin-bottom: 10px;
            color: var(--text-color, #333);
        }

        .reset-card p {
            color: var(--text-muted, #777);
            margin-bottom: 25px;
            font-size: 14px;
        }

        .reset-card .form-group {
            text-align: left;
        }

        .reset-card label {
            display: block;
            margin-bottom: 8px;
            color: var(--text-color, #333);
            font-weight: 500;
            font-size: 14px;
        }

        .back-to-login {
            display: inline-block;
            margin-top: 20px;
            color: var(--primary-color, #2a5298);
            text-decoration: none;
            font-size: 14px;
        }

        .back-to-login:hover {
            text-decoration: underline;
        }

        .error-banner {
            background-color: #fee;
            border: 1px solid #fcc;
            color: #c00;
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .success-banner {
            background-color: #efe;
            border: 1px solid #cfc;
            color: #270;
            padding: 20px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .success-banner h3 {
            margin-bottom: 10px;
        }

        .success-banner a {
            display: inline-block;
            margin-top: 15px;
            color: var(--primary-color, #2a5298);
            text-decoration: none;
            font-weight: 600;
        }

        .password-input-group {
            position: relative;
        }

        .password-input-group input {
            padding-right: 45px;
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: var(--text-muted, #777);
            font-size: 16px;
            padding: 5px;
        }

        .toggle-password:hover {
            color: var(--primary-color, #2a5298);
        }

        .error-message {
            color: #e74c3c;
            font-size: 12px;
            margin-top: 5px;
            display: block;
        }

        :root {
            --bg-color: #f4f6f9;
            --card-bg: #ffffff;
            --text-color: #333333;
            --text-muted: #777777;
            --primary-color: #2a5298;
        }

        @media (max-width: 480px) {
            .reset-card {
                padding: 30px 20px;
            }
        }
    </style>
</head>
<body>

<div class="reset-container">
    <div class="reset-card">
        <?php if(!empty($error)): ?>
            <div class="error-banner">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
            </div>
            <a href="login.php" class="back-to-login">
                <i class="fas fa-arrow-left"></i> Back to Login
            </a>
        <?php elseif($success === true): ?>
            <div class="success-banner">
                <i class="fas fa-check-circle" style="font-size: 40px; color: #27ae60; margin-bottom: 15px;"></i>
                <h3>Password Reset Successful!</h3>
                <p>Your password has been updated. You can now login with your new password.</p>
                <a href="login.php">
                    <i class="fas fa-sign-in-alt"></i> Go to Login
                </a>
            </div>
        <?php else: ?>
            <i class="fas fa-key" style="font-size: 40px; color: #2a5298; margin-bottom: 15px;"></i>
            <h2>Reset Your Password</h2>
            <p>Enter your new password below</p>
            
            <form method="POST">
                <div class="form-group">
                    <label for="new_password">New Password</label>
                    <div class="password-input-group">
                        <input type="password" name="new_password" id="newPassword" placeholder="Enter new password" required>
                        <button type="button" class="toggle-password" onclick="togglePassword('newPassword', 'toggleNew')">
                            <i class="fas fa-eye" id="toggleNew"></i>
                        </button>
                    </div>
                    <?php if(isset($password_error)): ?>
                        <span class="error-message"><?php echo $password_error; ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <div class="password-input-group">
                        <input type="password" name="confirm_password" id="confirmPassword" placeholder="Confirm new password" required>
                        <button type="button" class="toggle-password" onclick="togglePassword('confirmPassword', 'toggleConfirm')">
                            <i class="fas fa-eye" id="toggleConfirm"></i>
                        </button>
                    </div>
                    <?php if(isset($confirm_error)): ?>
                        <span class="error-message"><?php echo $confirm_error; ?></span>
                    <?php endif; ?>
                </div>

                <button type="submit" name="reset_password" class="btn-primary" style="margin-top: 10px;">
                    Reset Password
                </button>
            </form>

            <a href="login.php" class="back-to-login">
                <i class="fas fa-arrow-left"></i> Back to Login
            </a>
        <?php endif; ?>
    </div>
</div>

<script>
function togglePassword(passwordFieldId, toggleIconId) {
    const passwordField = document.getElementById(passwordFieldId);
    const toggleIcon = document.getElementById(toggleIconId);
    
    if (passwordField.type === "password") {
        passwordField.type = "text";
        toggleIcon.classList.remove("fa-eye");
        toggleIcon.classList.add("fa-eye-slash");
    } else {
        passwordField.type = "password";
        toggleIcon.classList.remove("fa-eye-slash");
        toggleIcon.classList.add("fa-eye");
    }
}
</script>

</body>
</html>
