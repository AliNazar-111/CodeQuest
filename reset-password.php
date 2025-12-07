<?php
session_start();
require_once 'config.php';

// Initialize variables
$message = '';
$message_type = '';
$token = '';
$valid_token = false;

// Get token from URL
if (isset($_GET['token'])) {
    $token = $_GET['token'];
    
    // Validate token
    try {
        $stmt = $conn->prepare("SELECT id, name, email, reset_expires FROM users WHERE reset_token = ? AND reset_expires > NOW()");
        $stmt->execute([$token]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            $valid_token = true;
        } else {
            $message = 'Invalid or expired reset token. Please request a new password reset.';
            $message_type = 'error';
        }
    } catch (PDOException $e) {
        error_log("Token validation error: " . $e->getMessage());
        $message = 'An error occurred. Please try again later.';
        $message_type = 'error';
    }
} else {
    $message = 'No reset token provided.';
    $message_type = 'error';
}

// Handle password reset form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_password']) && $valid_token) {
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (empty($password) || empty($confirm_password)) {
        $message = 'Please fill in all fields.';
        $message_type = 'error';
    } elseif ($password !== $confirm_password) {
        $message = 'Passwords do not match.';
        $message_type = 'error';
    } elseif (strlen($password) < 8) {
        $message = 'Password must be at least 8 characters long.';
        $message_type = 'error';
    } else {
        try {
            // Hash the new password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Update password and clear reset token
            $stmt = $conn->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_expires = NULL WHERE reset_token = ?");
            $stmt->execute([$hashed_password, $token]);
            
            if ($stmt->rowCount() > 0) {
                $message = 'Your password has been successfully reset. You can now log in with your new password.';
                $message_type = 'success';
                $valid_token = false; // Hide the form
                
                // Optional: Auto-redirect to login page after 3 seconds
                echo '<script>
                    setTimeout(function() {
                        window.location.href = "login.php";
                    }, 3000);
                </script>';
            } else {
                $message = 'Failed to reset password. Please try again.';
                $message_type = 'error';
            }
        } catch (PDOException $e) {
            error_log("Password reset error: " . $e->getMessage());
            $message = 'An error occurred. Please try again later.';
            $message_type = 'error';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - CodeQuest</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            /* Enhanced Color Palette */
            --primary: #0ea5e9;
            --primary-dark: #0284c7;
            --primary-light: #e0f2fe;
            --primary-gradient: linear-gradient(135deg, #0ea5e9 0%, #06b6d4 100%);
            
         --secondary: #14b8a6;
            --secondary-dark: #0d9488;
            --secondary-light: #ccfbf1;
            --secondary-gradient: linear-gradient(135deg, #14b8a6 0%, #06b6d4 100%);
            
            --accent: #4facfe;
            --accent-dark: #00f2fe;
            --accent-light: #e0f7ff;
            --accent-gradient: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            
            --success: #10b981;
            --success-light: #d1fae5;
            --warning: #f59e0b;
            --warning-light: #fef3c7;
            --danger: #ef4444;
            --danger-light: #fee2e2;
            
            --dark: #1f2937;
            --gray-900: #111827;
            --gray-800: #1f2937;
            --gray-700: #374151;
            --gray-600: #4b5563;
            --gray-500: #6b7280;
            --gray-400: #9ca3af;
            --gray-300: #d1d5db;
            --gray-200: #e5e7eb;
            --gray-100: #f3f4f6;
            --gray-50: #f9fafb;
            --white: #ffffff;
            
            /* Enhanced Shadows */
            --shadow-xs: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-sm: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --shadow-2xl: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            
            /* Enhanced Border Radius */
            --radius-sm: 0.375rem;
            --radius-md: 0.5rem;
            --radius-lg: 0.75rem;
            --radius-xl: 1rem;
            --radius-2xl: 1.5rem;
            --radius-full: 9999px;
            
            /* Enhanced Transitions */
            --transition-fast: 150ms ease-in-out;
            --transition-normal: 300ms ease-in-out;
            --transition-slow: 500ms ease-in-out;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            color: var(--gray-800);
            min-height: 100vh;
            overflow-x: hidden;
            font-feature-settings: 'kern' 1, 'liga' 1;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        
        .page-container {
            display: flex;
            min-height: 100vh;
        }
        
        /* Enhanced Left panel - Illustration */
        .illustration-panel {
            flex: 1;
            background: var(--primary-gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }
        
        .illustration-content {
            position: relative;
            z-index: 3;
            max-width: 80%;
            text-align: center;
            opacity: 0;
            transform: translateY(30px);
            animation: fadeInUp 1s ease 0.5s forwards;
        }
        
        @keyframes fadeInUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .illustration-title {
            font-size: 3rem;
            font-weight: 800;
            color: var(--white);
            margin-bottom: 1.5rem;
            line-height: 1.2;
        }
        
        .illustration-text {
            color: rgba(255, 255, 255, 0.9);
            font-size: 1.2rem;
            margin-bottom: 2rem;
            line-height: 1.6;
        }
        
        .illustration-icon {
            font-size: 8rem;
            color: rgba(255, 255, 255, 0.3);
            margin-bottom: 2rem;
            animation: float 3s ease-in-out infinite;
        }
        
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-20px); }
        }
        
        .wave-bg {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 20%;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1440 320'%3E%3Cpath fill='%23ffffff' fill-opacity='0.1' d='M0,224L48,213.3C96,203,192,181,288,181.3C384,181,480,203,576,224C672,245,768,267,864,261.3C960,256,1056,224,1152,208C1248,192,1344,192,1392,192L1440,192L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z'%3E%3C/path%3E%3C/svg%3E");
            background-size: cover;
            background-position: center;
        }
        
        .circles {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            overflow: hidden;
            z-index: 1;
        }
        
        .circles li {
            position: absolute;
            display: block;
            list-style: none;
            width: 20px;
            height: 20px;
            background: rgba(255, 255, 255, 0.1);
            animation: animate 25s linear infinite;
            bottom: -150px;
            border-radius: 50%;
            backdrop-filter: blur(2px);
        }
        
        .circles li:nth-child(1) {
            left: 25%;
            width: 80px;
            height: 80px;
            animation-delay: 0s;
        }
        
        .circles li:nth-child(2) {
            left: 10%;
            width: 20px;
            height: 20px;
            animation-delay: 2s;
            animation-duration: 12s;
        }
        
        .circles li:nth-child(3) {
            left: 70%;
            width: 20px;
            height: 20px;
            animation-delay: 4s;
        }
        
        .circles li:nth-child(4) {
            left: 40%;
            width: 60px;
            height: 60px;
            animation-delay: 0s;
            animation-duration: 18s;
        }
        
        .circles li:nth-child(5) {
            left: 65%;
            width: 20px;
            height: 20px;
            animation-delay: 0s;
        }
        
        .circles li:nth-child(6) {
            left: 75%;
            width: 110px;
            height: 110px;
            animation-delay: 3s;
        }
        
        .circles li:nth-child(7) {
            left: 35%;
            width: 150px;
            height: 150px;
            animation-delay: 7s;
        }
        
        .circles li:nth-child(8) {
            left: 50%;
            width: 25px;
            height: 25px;
            animation-delay: 15s;
            animation-duration: 45s;
        }
        
        .circles li:nth-child(9) {
            left: 20%;
            width: 15px;
            height: 15px;
            animation-delay: 2s;
            animation-duration: 35s;
        }
        
        .circles li:nth-child(10) {
            left: 85%;
            width: 150px;
            height: 150px;
            animation-delay: 0s;
            animation-duration: 11s;
        }
        
        @keyframes animate {
            0% {
                transform: translateY(0) rotate(0deg);
                opacity: 1;
                border-radius: 0;
            }
            100% {
                transform: translateY(-1000px) rotate(720deg);
                opacity: 0;
                border-radius: 50%;
            }
        }
        
        /* Enhanced Right panel - Form */
        .form-panel {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 2rem;
            position: relative;
            background: var(--white);
        }
        
        .logo {
            position: absolute;
            top: 2rem;
            left: 2rem;
            display: flex;
            align-items: center;
            text-decoration: none;
            font-weight: 800;
            font-size: 1.5rem;
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            transition: var(--transition-normal);
        }
        
        .logo:hover {
            transform: translateY(-2px);
        }
        
        .logo-icon {
            margin-right: 0.75rem;
            font-size: 2rem;
            filter: drop-shadow(0 2px 4px rgba(102, 126, 234, 0.3));
        }
        
        .form-container {
            width: 100%;
            max-width: 450px;
            opacity: 0;
            transform: translateY(20px);
            animation: fadeInUp 0.8s ease 0.3s forwards;
        }
        
        .form-header {
            text-align: center;
            margin-bottom: 2.5rem;
        }
        
        .form-title {
            font-size: 2.5rem;
            font-weight: 800;
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
        }
        
        .form-subtitle {
            color: var(--gray-600);
            font-size: 1rem;
            line-height: 1.6;
        }
        
        .form-icon {
            font-size: 4rem;
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 1rem;
            animation: pulse 2s ease-in-out infinite;
        }
        
        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        .form-label {
            display: block;
            margin-bottom: 0.75rem;
            font-weight: 600;
            color: var(--gray-800);
            font-size: 0.95rem;
        }
        
        .form-control {
            width: 100%;
            padding: 1rem 1.25rem;
            font-size: 1rem;
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-lg);
            transition: var(--transition-normal);
            font-family: 'Inter', sans-serif;
            background: var(--white);
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
            transform: translateY(-1px);
        }
        
        .password-field {
            position: relative;
        }
        
        .password-toggle {
            position: absolute;
            right: 1rem;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: var(--gray-400);
            background: none;
            border: none;
            font-size: 1.2rem;
            transition: var(--transition-normal);
            padding: 0.25rem;
            border-radius: var(--radius-sm);
        }
        
        .password-toggle:hover {
            color: var(--gray-600);
            background: var(--gray-100);
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 1rem 1.5rem;
            font-size: 1rem;
            font-weight: 600;
            text-align: center;
            text-decoration: none;
            border-radius: var(--radius-lg);
            border: none;
            cursor: pointer;
            transition: var(--transition-normal);
            font-family: 'Inter', sans-serif;
            position: relative;
            overflow: hidden;
        }
        
        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: var(--transition-normal);
        }
        
        .btn:hover::before {
            left: 100%;
        }
        
        .btn-primary {
            background: var(--primary-gradient);
            color: var(--white);
            width: 100%;
            box-shadow: var(--shadow-md);
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }
        
        .btn-primary:active {
            transform: translateY(0);
        }
        
        .form-message {
            padding: 1rem 1.25rem;
            border-radius: var(--radius-lg);
            margin-bottom: 1.5rem;
            font-size: 0.9rem;
            display: none;
            font-weight: 500;
        }
        
        .form-message.error {
            background: linear-gradient(135deg, var(--danger-light), #fecaca);
            color: var(--danger);
            border-left: 4px solid var(--danger);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .form-message.error::before {
            content: '\f071';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
        }
        
        .form-message.success {
            background: linear-gradient(135deg, var(--success-light), #bbf7d0);
            color: var(--success);
            border-left: 4px solid var(--success);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .form-message.success::before {
            content: '\f00c';
            font-family: 'Font Awesome 6 Free';
            font-weight: 900;
        }
        
        .form-footer {
            text-align: center;
            margin-top: 2rem;
            padding-top: 2rem;
            border-top: 1px solid var(--gray-200);
        }
        
        .form-footer a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition-normal);
        }
        
        .form-footer a:hover {
            color: var(--primary-dark);
            text-decoration: underline;
        }
        
        .password-strength-meter {
            height: 6px;
            background: var(--gray-200);
            border-radius: var(--radius-full);
            margin-top: 0.75rem;
            overflow: hidden;
        }
        
        .password-strength-meter-fill {
            height: 100%;
            border-radius: var(--radius-full);
            transition: width 0.3s ease, background-color 0.3s ease;
            width: 0;
        }
        
        .strength-weak {
            background: linear-gradient(90deg, #ff6b6b, #ff5252);
            width: 25%;
        }
        
        .strength-fair {
            background: linear-gradient(90deg, #ffd43b, #ffcc02);
            width: 50%;
        }
        
        .strength-good {
            background: linear-gradient(90deg, #69db7c, #51cf66);
            width: 75%;
        }
        
        .strength-strong {
            background: linear-gradient(90deg, #20c997, #12b886);
            width: 100%;
        }
        
        .password-strength-text {
            font-size: 0.8rem;
            margin-top: 0.5rem;
            font-weight: 600;
        }
        
        .form-text {
            font-size: 0.8rem;
            color: var(--gray-500);
            margin-top: 0.5rem;
            line-height: 1.5;
        }
        
        /* Enhanced Responsive styles */
        @media (max-width: 992px) {
            .page-container {
                flex-direction: column;
            }
            
            .illustration-panel {
                min-height: 40vh;
            }
            
            .illustration-title {
                font-size: 2.5rem;
            }
            
            .form-panel {
                min-height: 60vh;
                padding-top: 5rem;
            }
            
            .logo {
                top: 1.5rem;
                left: 1.5rem;
            }
        }
        
        @media (max-width: 576px) {
            .illustration-panel {
                min-height: 30vh;
            }
            
            .illustration-title {
                font-size: 2rem;
            }
            
            .illustration-text {
                font-size: 1rem;
            }
            
            .form-panel {
                padding: 1.5rem;
                padding-top: 5rem;
            }
            
            .logo {
                top: 1rem;
                left: 1rem;
                font-size: 1.3rem;
            }
            
            .logo-icon {
                font-size: 1.5rem;
            }
            
            .form-title {
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>
    <div class="page-container">
        <!-- Enhanced Left panel - Illustration -->
        <div class="illustration-panel">
            <ul class="circles">
                <li></li>
                <li></li>
                <li></li>
                <li></li>
                <li></li>
                <li></li>
                <li></li>
                <li></li>
                <li></li>
                <li></li>
            </ul>
            
            <div class="illustration-content">
                <div class="illustration-icon">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <h1 class="illustration-title">Secure Reset</h1>
                <p class="illustration-text">Create a new, strong password for your CodeQuest account. Your security is our priority.</p>
            </div>
            
            <div class="wave-bg"></div>
        </div>
        
        <!-- Enhanced Right panel - Form -->
        <div class="form-panel">
            <a href="index.php" class="logo">
                <span class="logo-icon">🛡</span> CodeQuest
            </a>
            
            <div class="form-container">
                <div class="form-header">
                    <div class="form-icon">
                        <i class="fas fa-key"></i>
                    </div>
                    <h2 class="form-title">New Password</h2>
                    <p class="form-subtitle">Enter your new password below</p>
                </div>
                
                <?php if (!empty($message)): ?>
                <div class="form-message <?php echo $message_type; ?>"><?php echo $message; ?></div>
                <?php endif; ?>
                
                <?php if ($valid_token): ?>
                <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] . '?token=' . urlencode($token)); ?>">
                    <div class="form-group">
                        <label for="password" class="form-label">
                            <i class="fas fa-lock" style="margin-right: 0.5rem; color: var(--primary);"></i>
                            New Password
                        </label>
                        <div class="password-field">
                            <input type="password" id="password" name="password" class="form-control" 
                                   placeholder="Enter your new password" required>
                            <button type="button" class="password-toggle" id="password-toggle">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="password-strength-meter">
                            <div class="password-strength-meter-fill" id="password-strength-meter-fill"></div>
                        </div>
                        <div class="password-strength-text" id="password-strength-text"></div>
                        <small class="form-text">Password must be at least 8 characters long.</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password" class="form-label">
                            <i class="fas fa-lock" style="margin-right: 0.5rem; color: var(--primary);"></i>
                            Confirm New Password
                        </label>
                        <div class="password-field">
                            <input type="password" id="confirm_password" name="confirm_password" class="form-control" 
                                   placeholder="Confirm your new password" required>
                            <button type="button" class="password-toggle" id="confirm-password-toggle">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <button type="submit" name="reset_password" class="btn btn-primary">
                        <i class="fas fa-check" style="margin-right: 0.5rem;"></i>
                        Reset Password
                    </button>
                </form>
                <?php endif; ?>
                
                <div class="form-footer">
                    <p><a href="login.php">Back to Login</a></p>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Toggle password visibility
        const passwordToggles = document.querySelectorAll('.password-toggle');
        
        passwordToggles.forEach(toggle => {
            toggle.addEventListener('click', function() {
                const passwordField = this.previousElementSibling;
                const icon = this.querySelector('i');
                
                const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordField.setAttribute('type', type);
                
                icon.className = type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
            });
        });
        
        // Password strength meter
        const passwordInput = document.getElementById('password');
        const strengthMeter = document.getElementById('password-strength-meter-fill');
        const strengthText = document.getElementById('password-strength-text');
        
        if (passwordInput && strengthMeter && strengthText) {
            passwordInput.addEventListener('input', function() {
                const password = this.value;
                const strength = checkPasswordStrength(password);
                
                strengthMeter.className = 'password-strength-meter-fill';
                
                if (password.length === 0) {
                    strengthMeter.style.width = '0';
                    strengthText.textContent = '';
                    return;
                }
                
                switch (strength) {
                    case 1:
                        strengthMeter.classList.add('strength-weak');
                        strengthText.textContent = 'Weak';
                        strengthText.style.color = '#ff6b6b';
                        break;
                    case 2:
                        strengthMeter.classList.add('strength-fair');
                        strengthText.textContent = 'Fair';
                        strengthText.style.color = '#ffd43b';
                        break;
                    case 3:
                        strengthMeter.classList.add('strength-good');
                        strengthText.textContent = 'Good';
                        strengthText.style.color = '#69db7c';
                        break;
                    case 4:
                        strengthMeter.classList.add('strength-strong');
                        strengthText.textContent = 'Strong';
                        strengthText.style.color = '#20c997';
                        break;
                }
            });
        }
        
        function checkPasswordStrength(password) {
            let strength = 0;
            
            if (password.length >= 8) {
                strength += 1;
            }
            
            if (password.match(/[a-z]/) && password.match(/[A-Z]/)) {
                strength += 1;
            }
            
            if (password.match(/\d/)) {
                strength += 1;
            }
            
            if (password.match(/[^a-zA-Z\d]/)) {
                strength += 1;
            }
            
            return strength;
        }
    </script>
</body>
</html>
