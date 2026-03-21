<?php
session_start();
include("config/db.php");

// Load mail configuration
$mail_config = include("config/mail.php");

// PHPMailer classes
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

$login_error = '';
$email_error = '';
$password_error = '';

// handle wrong email or password, and also show a clear message if a blocked user was redirected here
$login_email_error = '';
$login_password_error = '';

$forgot_email_error = '';
$forgot_success = false;
$forgot_show_link = false;
$reset_link = '';

// If a blocked user was redirected here, show a clear message
if(isset($_GET['blocked'])){
    $login_error = "Your account has been blocked by the administrator. Please contact the admin.";
}

// Get initial tab from URL parameter (for redirects from index.php)
$initial_tab = 'login';
if(isset($_GET['tab'])){
    $tab = $_GET['tab'];
    if($tab === 'register'){
        $initial_tab = 'register';
    } elseif($tab === 'forgot'){
        $initial_tab = 'forgot';
    }
}

/* ================================
   REGISTRATION LOGIC
================================ */
if(isset($_POST['register'])){

    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $role = $_POST['role'];

    // Validation
    if(empty($name)){
        $name_error = "Full name is required";
    }
    
    if(empty($email)){
        $email_error = "Email is required";
    } elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)){
        $email_error = "Please enter a valid email address";
    }
    
    if(empty($_POST['password'])){
        $password_error = "Password is required";
    } elseif(strlen($_POST['password']) < 6){
        $password_error = "Password must be at least 6 characters";
    }

    // Check if email already exists
    $check_stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $check_stmt->bind_param("s", $email);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if($check_result->num_rows > 0){
        $email_error = "Email already registered";
        $check_stmt->close();
    } elseif(empty($name_error) && empty($email_error) && empty($password_error)){
        // Secure password hashing
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);

        $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $name, $email, $password, $role);

        if($stmt->execute()){
            $registration_success = true;
            $registered_email = $email;
        } else {
            $email_error = "Error: Email may already exist.";
        }

        $stmt->close();
    }
}



/* ================================
   LOGIN LOGIC
================================ */
if(isset($_POST['login'])){

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validate email
    if(empty($email)){
        $login_email_error = "Email is required";
    } elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)){
        $login_email_error = "Please enter a valid email address";
    }

    // Validate password
    if(empty($password)){
        $login_password_error = "Password is required";
    }

    // If no validation errors, check user
    if(empty($login_email_error) && empty($login_password_error)){

        $stmt = $conn->prepare("SELECT id, name, email, password, role, status FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if($result->num_rows === 1){
            $user = $result->fetch_assoc();

            // Verify password
            if(password_verify($password, $user['password'])){
                // Check if account is active
                if($user['status'] === 'blocked'){
                    $login_error = "Your account has been blocked by the administrator.";
                } else {
                    // Set session
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['name'] = $user['name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];
                    
                    // Redirect based on role
                    if($user['role'] === 'admin'){
                        header("Location: admin.php");
                    } elseif($user['role'] === 'lecturer'){
                        header("Location: dashboard.php");
                    } else {
                        header("Location: dashboard.php");
                    }
                    exit();
                }
            } else {
                $login_error = "Invalid email or password.";
            }
        } else {
            $login_error = "Invalid email or password.";
        }

        $stmt->close();
    }
}

/* ================================
   PASSWORD RESET LOGIC (PHPMailer)
================================ */
if(isset($_POST['forgot_password'])){
    $forgot_email = trim($_POST['forgot_email'] ?? '');
    
    if(empty($forgot_email)){
        $forgot_email_error = "Email is required";
    } elseif(!filter_var($forgot_email, FILTER_VALIDATE_EMAIL)){
        $forgot_email_error = "Please enter a valid email address";
    } else {
        // Check if email exists
        $stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $forgot_email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if($result->num_rows === 1){
            $user = $result->fetch_assoc();
            
            // Generate reset token
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));
            
            // Store token in database
            $update_stmt = $conn->prepare("UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?");
            $update_stmt->bind_param("ssi", $token, $expires, $user['id']);
            $update_stmt->execute();
            $update_stmt->close();
            
            // Create reset link
            $reset_link = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . "/reset_password.php?token=" . $token . "&email=" . urlencode($forgot_email);
            
            // Send email using PHPMailer
            $mail = new PHPMailer(true);
            
            try {
                // Server settings
                $mail->SMTPDebug = SMTP::DEBUG_OFF;
                $mail->isSMTP();
                $mail->Host       = $mail_config['host'];
                $mail->SMTPAuth   = true;
                $mail->Username   = $mail_config['username'];
                $mail->Password   = $mail_config['password'];
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = $mail_config['port'];

                // Recipients
                $mail->setFrom($mail_config['from_email'], $mail_config['from_name']);
                $mail->addAddress($forgot_email, $user['name']);

                // Content
                $mail->isHTML(true);
                $mail->Subject = 'Password Reset - Local Lecture Sharing System';
                $mail->Body    = '
                <!DOCTYPE html>
                <html>
                <head>
                    <style>
                        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                        .header { background: linear-gradient(135deg, #1e3c72, #2a5298); color: white; padding: 30px; text-align: center; border-radius: 10px 10px 0 0; }
                        .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
                        .button { display: inline-block; background: #1e3c72; color: white; padding: 15px 30px; text-decoration: none; border-radius: 5px; margin: 20px 0; }
                        .footer { text-align: center; margin-top: 20px; font-size: 12px; color: #666; }
                    </style>
                </head>
                <body>
                    <div class="container">
                        <div class="header">
                            <h1>Password Reset</h1>
                        </div>
                        <div class="content">
                            <p>Hello <strong>'.htmlspecialchars($user['name']).'</strong>,</p>
                            <p>We received a request to reset your password. Click the button below to create a new password:</p>
                            <p style="text-align: center;">
                                <a href="'.$reset_link.'" class="button">Reset Password</a>
                            </p>
                            <p>Or copy and paste this link in your browser:</p>
                            <p style="word-break: break-all; font-size: 12px; color: #666;">'.$reset_link.'</p>
                            <p>This link will expire in 1 hour for security reasons.</p>
                            <p>If you did not request this password reset, please ignore this email.</p>
                        </div>
                        <div class="footer">
                            <p>&copy; '.date('Y').' Local Lecture Sharing & Communication System</p>
                        </div>
                    </div>
                </body>
                </html>
                ';
                $mail->AltBody = 'Hello '.$user['name'].',\n\nWe received a request to reset your password. Click the link below to create a new password:\n\n'.$reset_link.'\n\nThis link will expire in 1 hour.\n\nIf you did not request this, please ignore this email.';

                $mail->send();
                $forgot_success = true;
            } catch (Exception $e) {
                // If email fails, show the link for testing purposes
                $forgot_success = true;
                $forgot_show_link = true;
            }
        } else {
            $forgot_email_error = "No account found with this email address.";
        }
        
        $stmt->close();
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Local Lecture Sharing & Communication System</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <style>
        :root {
            --primary: #1e3c72;
            --primary-light: #2a5298;
            --secondary: #f5f7fa;
            --text: #2d3748;
            --text-muted: #718096;
            --white: #ffffff;
            --success: #38a169;
            --danger: #e53e3e;
            --border: #e2e8f0;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .login-container {
            background: var(--white);
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            width: 100%;
            max-width: 900px;
            overflow: hidden;
            display: grid;
            grid-template-columns: 1fr 1fr;
        }

        .login-visual {
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            padding: 40px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            color: white;
        }

        .login-visual i {
            font-size: 80px;
            margin-bottom: 20px;
        }

        .login-visual h2 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 15px;
        }

        .login-visual p {
            font-size: 14px;
            opacity: 0.9;
            line-height: 1.6;
        }

        .login-form-section {
            padding: 40px;
        }

        .form-header {
            text-align: center;
            margin-bottom: 30px;
        }

        .form-header h1 {
            font-size: 24px;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 8px;
        }

        .form-header p {
            color: var(--text-muted);
            font-size: 14px;
        }

        .form-tabs {
            display: flex;
            margin-bottom: 25px;
            border-bottom: 2px solid var(--border);
        }

        .form-tab {
            flex: 1;
            padding: 12px;
            text-align: center;
            cursor: pointer;
            font-weight: 600;
            color: var(--text-muted);
            border-bottom: 2px solid transparent;
            margin-bottom: -2px;
            transition: all 0.3s ease;
        }

        .form-tab.active {
            color: var(--primary);
            border-bottom-color: var(--primary);
        }

        .form-content {
            display: none;
        }

        .form-content.active {
            display: block;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 6px;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid var(--border);
            border-radius: 10px;
            font-size: 14px;
            font-family: inherit;
            transition: all 0.3s ease;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(30, 60, 114, 0.1);
        }

        .form-group input::placeholder {
            color: var(--text-muted);
        }

        .error-message {
            color: var(--danger);
            font-size: 12px;
            margin-top: 5px;
        }

        .success-message {
            background: rgba(56, 161, 105, 0.1);
            border: 1px solid var(--success);
            color: var(--success);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
            text-align: center;
        }

        .btn-primary {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(30, 60, 114, 0.4);
        }

        .back-link {
            text-align: center;
            margin-top: 20px;
        }

        .back-link a {
            color: var(--primary);
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
        }

        .back-link a:hover {
            text-decoration: underline;
        }

        .forgot-password {
            text-align: right;
            margin-top: -10px;
            margin-bottom: 20px;
        }

        .forgot-password a {
            color: var(--primary);
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
        }

        .forgot-password a:hover {
            text-decoration: underline;
        }

        .role-selector {
            display: flex;
            gap: 10px;
            margin-bottom: 18px;
        }

        .role-option {
            flex: 1;
            position: relative;
        }

        .role-option input {
            position: absolute;
            opacity: 0;
        }

        .role-option label {
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 15px;
            border: 2px solid var(--border);
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
        }

        .role-option label i {
            font-size: 24px;
            margin-bottom: 8px;
            color: var(--text-muted);
        }

        .role-option input:checked + label {
            border-color: var(--primary);
            background: rgba(30, 60, 114, 0.05);
        }

        .role-option input:checked + label i {
            color: var(--primary);
        }

        .role-option label span {
            font-size: 13px;
            font-weight: 500;
            color: var(--text);
        }

        .reset-link-box {
            background: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 10px;
            padding: 15px;
            margin-top: 15px;
            font-size: 12px;
            word-break: break-all;
        }

        .reset-link-box a {
            color: var(--primary);
            font-weight: 600;
        }

        @media (max-width: 768px) {
            .login-container {
                grid-template-columns: 1fr;
                max-width: 450px;
            }

            .login-visual {
                display: none;
            }

            .login-form-section {
                padding: 30px;
            }
        }
    </style>
</head>
<body>

<div class="login-container">
    <div class="login-visual">
        <i class="fas fa-graduation-cap"></i>
        <h2>Local Lecture Sharing & Communication System</h2>
        <p>Access your courses, connect with instructors, and stay updated with announcements all in one place.</p>
        <div style="margin-top: 30px;">
            <a href="index.php" style="color: white; text-decoration: none; font-size: 14px;">
                <i class="fas fa-home"></i> Back to Home
            </a>
        </div>
    </div>

    <div class="login-form-section">
        <div class="form-header">
            <h1>Welcome Back</h1>
            <p>Sign in to continue to your dashboard</p>
        </div>

        <div class="form-tabs">
            <div class="form-tab active" onclick="showTab('login')">Login</div>
            <div class="form-tab" onclick="showTab('register')">Register</div>
        </div>

        <!-- Login Form -->
        <div class="form-content active" id="login-form">
            <?php if($login_error): ?>
                <div class="error-message" style="background: rgba(229, 62, 62, 0.1); padding: 12px; border-radius: 8px; margin-bottom: 18px; text-align: center;">
                    <?php echo htmlspecialchars($login_error); ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" name="email" placeholder="Enter your email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                    <?php if(!empty($login_email_error)): ?>
                        <div class="error-message"><?php echo $login_email_error; ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="Enter your password" required>
                    <?php if(!empty($login_password_error)): ?>
                        <div class="error-message"><?php echo $login_password_error; ?></div>
                    <?php endif; ?>
                </div>

                <div class="forgot-password">
                    <a href="#" onclick="showTab('forgot'); return false;">
                        <i class="fas fa-key"></i> Forgot Password?
                    </a>
                </div>

                <button type="submit" name="login" class="btn-primary">
                    <i class="fas fa-sign-in-alt"></i> Sign In
                </button>
            </form>

            <div class="back-link">
                <a href="index.php">
                    <i class="fas fa-arrow-left"></i> Back to Home
                </a>
            </div>
        </div>

        <!-- Register Form -->
        <div class="form-content" id="register-form">
            <?php if(isset($registration_success)): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i> Registration successful! Please login with your credentials.
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="name" placeholder="Enter your full name" value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
                    <?php if(!empty($name_error)): ?>
                        <div class="error-message"><?php echo $name_error; ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" name="email" placeholder="Enter your email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                    <?php if(!empty($email_error)): ?>
                        <div class="error-message"><?php echo $email_error; ?></div>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label>I am a</label>
                    <div class="role-selector">
                        <div class="role-option">
                            <input type="radio" name="role" id="role_student" value="student" <?php echo ($_POST['role'] ?? 'student') === 'student' ? 'checked' : ''; ?>>
                            <label for="role_student">
                                <i class="fas fa-user-graduate"></i>
                                <span>Student</span>
                            </label>
                        </div>
                        <div class="role-option">
                            <input type="radio" name="role" id="role_lecturer" value="lecturer" <?php echo ($_POST['role'] ?? '') === 'lecturer' ? 'checked' : ''; ?>>
                            <label for="role_lecturer">
                                <i class="fas fa-chalkboard-teacher"></i>
                                <span>Lecturer</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" placeholder="Create a password (min 6 characters)" required>
                    <?php if(!empty($password_error)): ?>
                        <div class="error-message"><?php echo $password_error; ?></div>
                    <?php endif; ?>
                </div>

                <button type="submit" name="register" class="btn-primary">
                    <i class="fas fa-user-plus"></i> Create Account
                </button>
            </form>

            <div class="back-link">
                <a href="index.php">
                    <i class="fas fa-arrow-left"></i> Back to Home
                </a>
            </div>
        </div>

        <!-- Forgot Password Form -->
        <div class="form-content" id="forgot-form">
            <?php if($forgot_success): ?>
                <div class="success-message">
                    <i class="fas fa-envelope"></i> Password reset link has been sent to your email!
                </div>
                <?php if($forgot_show_link): ?>
                    <div class="reset-link-box">
                        <strong>For testing - Copy this link:</strong><br>
                        <a href="<?php echo htmlspecialchars($reset_link); ?>"><?php echo htmlspecialchars($reset_link); ?></a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if(!empty($forgot_email_error)): ?>
                <div class="error-message" style="background: rgba(229, 62, 62, 0.1); padding: 12px; border-radius: 8px; margin-bottom: 18px; text-align: center;">
                    <?php echo htmlspecialchars($forgot_email_error); ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label>Enter your email address</label>
                    <input type="email" name="forgot_email" placeholder="Enter your registered email" value="<?php echo htmlspecialchars($_POST['forgot_email'] ?? ''); ?>" required>
                    <p style="font-size: 12px; color: var(--text-muted); margin-top: 8px;">
                        We'll send you a password reset link to your email.
                    </p>
                </div>

                <button type="submit" name="forgot_password" class="btn-primary">
                    <i class="fas fa-paper-plane"></i> Send Reset Link
                </button>
            </form>

            <div class="back-link">
                <a href="#" onclick="showTab('login'); return false;">
                    <i class="fas fa-arrow-left"></i> Back to Login
                </a>
            </div>
        </div>
    </div>
</div>

<script>
function showTab(tab) {
    document.querySelectorAll('.form-tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.form-content').forEach(c => c.classList.remove('active'));
    
    if(tab === 'login') {
        document.querySelectorAll('.form-tab')[0].classList.add('active');
        document.getElementById('login-form').classList.add('active');
    } else if(tab === 'register') {
        document.querySelectorAll('.form-tab')[1].classList.add('active');
        document.getElementById('register-form').classList.add('active');
    } else if(tab === 'forgot') {
        document.getElementById('forgot-form').classList.add('active');
    }
}

// Initialize correct tab based on URL parameter
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const tab = urlParams.get('tab');
    if(tab) {
        showTab(tab);
    }
});
</script>

</body>
</html>
