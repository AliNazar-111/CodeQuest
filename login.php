<?php
session_start();
require_once 'config.php';
require_once '../CodeQuest/includes/email-functions.php';
require __DIR__ . '/vendor/autoload.php';

// Initialize variables
$login_error = '';
$signup_error = '';
$signup_success = '';

// ===== LOGIN FORM =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $email = filter_input(INPUT_POST, 'login-email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['login-password'];
    $remember = isset($_POST['remember-me']);
    $username = $email;

    $stmt = $conn->prepare('SELECT username FROM admin_users WHERE (username = ? OR email = ?) AND is_active = 1');
    $stmt->execute([$username, $username]);
    $admin_username = $stmt->fetch();

    if (($_SERVER['REQUEST_METHOD'] === 'POST') AND ($admin_username != '')) {
        if (empty($username) || empty($password)) {
            $error = 'Please fill in all fields';
        } else {
            try {
                $stmt = $conn->prepare('SELECT id, username, email, password, full_name, role, is_active FROM admin_users WHERE (username = ? OR email = ?) AND is_active = 1');
                $stmt->execute([$username, $username]);
                $admin = $stmt->fetch();

                if ($admin && password_verify($password, $admin['password'])) {
                    // Set session variables
                    $_SESSION['admin_id'] = $admin['id'];
                    $_SESSION['admin_username'] = $admin['username'];
                    $_SESSION['admin_name'] = $admin['full_name'];
                    $_SESSION['admin_role'] = $admin['role'];
                    $_SESSION['admin_email'] = $admin['email'];

                    // Update last login
                    $stmt = $conn->prepare('UPDATE admin_users SET last_login = NOW() WHERE id = ?');
                    $stmt->execute([$admin['id']]);

                    // Log login activity
                    $stmt = $conn->prepare("INSERT INTO admin_activity_logs (admin_id, action, description, ip_address, user_agent) VALUES (?, 'login', 'Admin logged in', ?, ?)");
                    $stmt->execute([
                        $admin['id'],
                        $_SERVER['REMOTE_ADDR'] ?? null,
                        $_SERVER['HTTP_USER_AGENT'] ?? null
                    ]);

                    header('Location: http://localhost/CodeQuest/dashboard.php');
                    exit();
                } else {
                    $error = 'Invalid username or password';
                }
            } catch (PDOException $e) {
                $error = 'Database error occurred';
                error_log('Admin login error: ' . $e->getMessage());
            }
        }
    }

    if (empty($email) || empty($password)) {
        $login_error = 'Please fill in all fields';
    } else {
        try {
            $stmt = $conn->prepare('SELECT id, name, password, is_admin, is_verified FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password'])) {
                if (!$user['is_verified']) {
                    $login_error = 'Please verify your email before logging in.';
                } else {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    $_SESSION['is_admin'] = (bool) $user['is_admin'];

                    if ($remember) {
                        $token = bin2hex(random_bytes(32));
                        $expires = time() + 60 * 60 * 24 * 30;
                        $stmt = $conn->prepare('INSERT INTO remember_tokens (user_id, token, expires) VALUES (?, ?, ?)');
                        $stmt->execute([$user['id'], $token, date('Y-m-d H:i:s', $expires)]);
                        setcookie('remember_token', $token, $expires, '/', '', false, true);
                    }

                    header('Location: dashboard.php');
                    exit;
                }
            } else {
                $login_error = 'Invalid email or password';
            }
        } catch (PDOException $e) {
            $login_error = 'Login failed. Please try again.';
            error_log('Login error: ' . $e->getMessage());
        }
    }
}

// ===== SIGNUP FORM =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['signup'])) {
    $name = filter_input(INPUT_POST, 'full-name', FILTER_SANITIZE_STRING);
    $email = filter_input(INPUT_POST, 'signup-email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['signup-password'];
    $confirm_password = $_POST['confirm-password'];
    $terms_agree = isset($_POST['terms-agree']);

    if (empty($name) || empty($email) || empty($password) || empty($confirm_password)) {
        $signup_error = 'Please fill in all fields';
    } elseif ($password !== $confirm_password) {
        $signup_error = 'Passwords do not match';
    } elseif (strlen($password) < 8) {
        $signup_error = 'Password must be at least 8 characters';
    } elseif (!$terms_agree) {
        $signup_error = 'You must agree to the Terms';
    } else {
        try {
            $stmt = $conn->prepare('SELECT id FROM users WHERE email = ?');
            $stmt->execute([$email]);

            if ($stmt->rowCount() > 0) {
                $signup_error = 'Email already exists.';
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $verification_token = bin2hex(random_bytes(32));
                $token_expiry = date('Y-m-d H:i:s', strtotime('+24 hours'));

                $conn->beginTransaction();

                $stmt = $conn->prepare('INSERT INTO users (name, email, password, is_admin, is_verified) VALUES (?, ?, ?, 0, 0)');
                $stmt->execute([$name, $email, $hashed_password]);
                $user_id = $conn->lastInsertId();

                $stmt = $conn->prepare('INSERT INTO verification_tokens (user_id, token, expires) VALUES (?, ?, ?)');
                $stmt->execute([$user_id, $verification_token, $token_expiry]);

                if (sendVerificationEmail($email, $name, $verification_token)) {
                    $conn->commit();
                    $signup_success = 'Account created! Check your email for verification.';
                    $name = $email = '';
                } else {
                    $conn->rollBack();
                    $signup_error = 'Could not send verification email.';
                }
            }
        } catch (PDOException $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
            $signup_error = 'Registration failed.';
            error_log('Signup error: ' . $e->getMessage());
        }
    }
}

// ===== GOOGLE LOGIN - FIXED =====
$client = new Google\Client();
$client->setClientId('YOUR_GOOGLE_CLIENT_ID');
$client->setClientSecret('YOUR_GOOGLE_CLIENT_SECRET');
$client->setRedirectUri('http://localhost/CodeQuest/login.php');
$client->addScope('email');
$client->addScope('profile');
$url = $client->createAuthUrl();

// Handle Google OAuth callback
if (isset($_GET['code'])) {
    try {
        $token = $client->fetchAccessTokenWithAuthCode($_GET['code']);
        if (isset($token['access_token'])) {
            $client->setAccessToken($token['access_token']);
            $oauth = new Google\Service\Oauth2($client);
            $userinfo = $oauth->userinfo->get();

            $email = $userinfo->email ?? '';
            $name = $userinfo->name ?? '';
            $google_id = $userinfo->id ?? '';

            if (!$email || !$name) {
                $login_error = 'Google account data is missing.';
            } else {
                // Check if user exists
                $stmt = $conn->prepare('SELECT * FROM users WHERE email = ?');
                $stmt->execute([$email]);
                $existingUser = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$existingUser) {
                    // Create new user
                    $defaultPassword = 'google_' . bin2hex(random_bytes(8));
                    $hashed_password = password_hash($defaultPassword, PASSWORD_DEFAULT);

                    $stmt = $conn->prepare('INSERT INTO users (name, email, password, is_admin, is_verified) VALUES (?, ?, ?, 0, 1)');
                    $stmt->execute([$name, $email, $hashed_password]);
                    $user_id = $conn->lastInsertId();
                } else {
                    // Update existing user with Google ID if not set
                    $user_id = $existingUser['id'];
                    $name = $existingUser['name'];

                    if (empty($existingUser['id'])) {
                        $stmt = $conn->prepare('UPDATE users SET id = ?, is_verified = 1 WHERE id = ?');
                        $stmt->execute([$user_id, $user_id]);
                    }
                }

                // Set session variables
                $_SESSION['user_id'] = $user_id;
                $_SESSION['user_name'] = $name;
                $_SESSION['is_admin'] = isset($existingUser['is_admin']) ? (bool) $existingUser['is_admin'] : false;

                // Redirect to index page
                header('Location: index.php');
                exit;
            }
        } else {
            $login_error = 'Error fetching Google access token.';
            error_log('Google OAuth token error: ' . json_encode($token));
        }
    } catch (Exception $e) {
        $login_error = 'Google sign-in failed. Reason: ' . $e->getMessage();
        error_log('Google sign-in error: ' . $e->getMessage());
    }
}

$showSignup = isset($_GET['action']) && $_GET['action'] === 'signup';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login & Sign Up - CodeQuest</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            /* Modern Blue/Teal Theme */
            --primary: #0ea5e9;
            --primary-dark: #0284c7;
            --primary-light: #e0f2fe;
            --primary-gradient: linear-gradient(135deg, #0ea5e9 0%, #06b6d4 100%);
            
            --secondary: #14b8a6;
            --secondary-dark: #0d9488;
            --secondary-light: #ccfbf1;
            --secondary-gradient: linear-gradient(135deg, #14b8a6 0%, #06b6d4 100%);
            
            --accent: #3b82f6;
            --accent-dark: #2563eb;
            --accent-light: #dbeafe;
            --accent-gradient: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            
            --success: #10b981;
            --success-light: #d1fae5;
            --warning: #f59e0b;
            --warning-light: #fef3c7;
            --danger: #ef4444;
            --danger-light: #fee2e2;
            
            --dark: #0f172a;
            --gray-900: #0f172a;
            --gray-800: #1e293b;
            --gray-700: #334155;
            --gray-600: #475569;
            --gray-500: #64748b;
            --gray-400: #94a3b8;
            --gray-300: #cbd5e1;
            --gray-200: #e2e8f0;
            --gray-100: #f1f5f9;
            --gray-50: #f8fafc;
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
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 50%, #cffafe 100%);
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
        
        /* Enhanced Left panel - Medical Illustration */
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
            text-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        
        .illustration-text {
            color: rgba(255, 255, 255, 0.9);
            font-size: 1.2rem;
            margin-bottom: 2rem;
            line-height: 1.6;
        }
        
        .coding-icons {
            display: flex;
            justify-content: center;
            gap: 2rem;
            margin-top: 2rem;
            flex-wrap: wrap;
        }
        
        .coding-icon {
            width: 80px;
            height: 80px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: white;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            animation: float 3s ease-in-out infinite;
        }
        
        .coding-icon:nth-child(2) {
            animation-delay: 0.5s;
        }
        
        .coding-icon:nth-child(3) {
            animation-delay: 1s;
        }
        
        .coding-icon:nth-child(4) {
            animation-delay: 1.5s;
        }
        
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-10px); }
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
        
        /* Enhanced Right panel - Auth forms */
        .auth-panel {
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
            filter: drop-shadow(0 2px 4px rgba(14, 165, 233, 0.3));
        }
        
        .auth-container {
            width: 100%;
            max-width: 450px;
            opacity: 0;
            transform: translateY(20px);
            animation: fadeInUp 0.8s ease 0.3s forwards;
        }
        
        .auth-header {
            text-align: center;
            margin-bottom: 2.5rem;
        }
        
        .auth-title {
            font-size: 2.5rem;
            font-weight: 800;
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
        }
        
        .auth-subtitle {
            color: var(--gray-600);
            font-size: 1rem;
            line-height: 1.6;
        }
        
        .auth-modes {
            display: flex;
            margin-bottom: 2rem;
            background: var(--gray-100);
            border-radius: var(--radius-lg);
            padding: 0.25rem;
        }
        
        .auth-mode {
            flex: 1;
            padding: 0.75rem 1rem;
            text-align: center;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition-normal);
            border-radius: var(--radius-md);
            color: var(--gray-600);
        }
        
        .auth-mode.active {
            background: var(--white);
            color: var(--primary);
            box-shadow: var(--shadow-sm);
            transform: translateY(-1px);
        }
        
        .auth-form {
            display: none;
        }
        
        .auth-form.active {
            display: block;
            animation: fadeIn 0.5s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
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
            box-shadow: 0 0 0 4px rgba(14, 165, 233, 0.1);
            transform: translateY(-1px);
        }
        
        .form-check {
            display: flex;
            align-items: center;
            margin-bottom: 1.5rem;
            gap: 0.75rem;
        }
        
        .form-check-input {
            width: 20px;
            height: 20px;
            accent-color: var(--primary);
            cursor: pointer;
        }
        
        .form-check-label {
            font-size: 0.9rem;
            color: var(--gray-600);
            flex: 1;
        }
        
        .forgot-link {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9rem;
            transition: var(--transition-normal);
            
        }
        
        .forgot-link:hover {
            color: var(--primary-dark);
            text-decoration: none;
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
        
        .divider {
            display: flex;
            align-items: center;
            margin: 2rem 0;
            color: var(--gray-400);
            font-size: 0.9rem;
        }
        
        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--gray-300), transparent);
        }
        
        .divider span {
            padding: 0 1.5rem;
            background: var(--white);
        }
        
        /* Enhanced Google Button */
        .google-signin-container {
            margin-bottom: 1.5rem;
        }
        
        .google-signin-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: 1rem 1.5rem;
            background: linear-gradient(135deg, #ffffff 0%, #f8f9fa 100%);
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-lg);
            text-decoration: none;
            color: var(--gray-700);
            font-weight: 600;
            font-size: 1rem;
            transition: var(--transition-normal);
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }
        
        .google-signin-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(14, 165, 233, 0.1), transparent);
            transition: var(--transition-normal);
        }
        
        .google-signin-btn:hover::before {
            left: 100%;
        }
        
        .google-signin-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary);
            background: linear-gradient(135deg, #ffffff 0%, #f0f9ff 100%);
        }
        
        .google-logo {
            width: 20px;
            height: 20px;
            margin-right: 12px;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 48 48'%3E%3Cpath fill='%23EA4335' d='M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z'/%3E%3Cpath fill='%2334A853' d='M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z'/%3E%3Cpath fill='%23FBBC05' d='M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z'/%3E%3Cpath fill='%23EA4335' d='M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z'/%3E%3Cpath fill='none' d='M0 0h48v48H0z'/%3E%3C/svg%3E");
            background-size: contain;
            background-repeat: no-repeat;
            background-position: center;
        }
        
        .auth-footer {
            text-align: center;
            margin-top: 1.5rem;
            font-size: 0.9rem;
            color: var(--gray-600);
        }
        
        .auth-footer a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition-normal);
        }
        
        .auth-footer a:hover {
            color: var(--primary-dark);
            text-decoration: underline;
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
        
        .form-text {
            font-size: 0.8rem;
            color: var(--gray-500);
            margin-top: 0.5rem;
            line-height: 1.5;
        }
        
        /* Enhanced Multi-step form */
        .step {
            display: none;
        }
        
        .step.active {
            display: block;
            animation: fadeIn 0.5s ease;
        }
        
        .step-indicator {
            display: flex;
            justify-content: center;
            margin-bottom: 2rem;
            gap: 1rem;
        }
        
        .step-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--gray-300);
            transition: var(--transition-normal);
            position: relative;
        }
        
        .step-dot.active {
            background: var(--primary);
            transform: scale(1.3);
            box-shadow: 0 0 0 4px rgba(14, 165, 233, 0.2);
        }
        
        .step-dot.active::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 6px;
            height: 6px;
            background: var(--white);
            border-radius: 50%;
        }
        
        .step-buttons {
            display: flex;
            justify-content: space-between;
            margin-top: 2rem;
            gap: 1rem;
        }
        
        .btn-step {
            padding: 0.75rem 1.5rem;
            background: var(--white);
            color: var(--primary);
            border: 2px solid var(--primary);
            border-radius: var(--radius-lg);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition-normal);
            font-family: 'Inter', sans-serif;
        }
        
        .btn-step:hover {
            background: var(--primary);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        
        .btn-step.next {
            background: var(--primary);
            color: var(--white);
        }
        
        .btn-step.next:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }
        
        /* Enhanced Password strength meter */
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
            
            .auth-panel {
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
            
            .auth-panel {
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
            
            .auth-title {
                font-size: 2rem;
            }
            
            .step-buttons {
                flex-direction: column;
            }
            
            .btn-step {
                width: 100%;
                justify-content: center;
            }
            
            .coding-icons {
                gap: 1rem;
            }
            
            .coding-icon {
                width: 60px;
                height: 60px;
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="page-container">
        <!-- Enhanced Left panel - Medical Illustration -->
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
                <h1 class="illustration-title">Your Coding Journey Starts Here</h1>
                <p class="illustration-text">CodeQuest empowers developers with AI-driven tools and personalized coding support to streamline your development journey.</p>
                
                <div class="coding-icons">
                    <div class="coding-icon">
                        <i class="fas fa-code"></i>
                    </div>
                    <div class="coding-icon">
                        <i class="fas fa-bug"></i>
                    </div>
                    <div class="coding-icon">
                        <i class="fas fa-database"></i>
                    </div>
                    <div class="coding-icon">
                        <i class="fas fa-server"></i>
                    </div>
                </div>
            </div>
            
            <div class="wave-bg"></div>
        </div>
        
        <!-- Enhanced Right panel - Auth forms -->
        <div class="auth-panel">
            <a href="index.php" class="logo">
                <span class="logo-icon">🏥</span> CodeQuest
            </a>
            
            <div class="auth-container">
                <div class="auth-header">
                    <h2 class="auth-title"><?php echo $showSignup ? 'Create Account' : 'Welcome Back'; ?></h2>
                    <p class="auth-subtitle"><?php echo $showSignup ? 'Join CodeQuest to manage your Codding Skills' : 'Please enter your details to continue'; ?></p>
                </div>
                
                <div class="auth-modes">
                    <div class="auth-mode <?php echo !$showSignup ? 'active' : ''; ?>" id="login-mode">
                        <i class="fas fa-sign-in-alt" style="margin-right: 0.5rem;"></i>
                        Login
                    </div>
                    <div class="auth-mode <?php echo $showSignup ? 'active' : ''; ?>" id="signup-mode">
                        <i class="fas fa-user-plus" style="margin-right: 0.5rem;"></i>
                        Sign Up
                    </div>
                </div>
                
                <!-- Enhanced Login Form -->
                <form class="auth-form <?php echo !$showSignup ? 'active' : ''; ?>" id="login-form" method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                    <?php if (!empty($login_error)): ?>
                    <div class="form-message error" id="login-message"><?php echo $login_error; ?></div>
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label for="login-email" class="form-label">
                            <i class="fas fa-envelope" style="margin-right: 0.5rem; color: var(--primary);"></i>
                            Email
                        </label>
                        <input type="email" id="login-email" name="login-email" class="form-control" placeholder="Enter your email" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="login-password" class="form-label">
                            <i class="fas fa-lock" style="margin-right: 0.5rem; color: var(--primary);"></i>
                            Password
                        </label>
                        <div class="password-field">
                            <input type="password" id="login-password" name="login-password" class="form-control" placeholder="Enter your password" required>
                            <button type="button" class="password-toggle" id="login-password-toggle">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-check">
                        <a href="forgot-password.php" class="forgot-link">Forgot password?</a>
                    </div>
                    
                    <button type="submit" name="login" class="btn btn-primary">
                        <i class="fas fa-sign-in-alt" style="margin-right: 0.5rem;"></i>
                        Sign In
                    </button>
                    
                    <div class="divider">
                        <span>or continue with</span>
                    </div>
                    
                    <!-- Enhanced Google Sign-In Button -->
                    <div class="google-signin-container">
                        <a href="<?= htmlspecialchars($url) ?>" class="google-signin-btn">
                            <div class="google-logo"></div>
                            Continue with Google
                        </a>
                    </div>
                    
                    <div class="auth-footer">
                        <p>Don't have an account? <a href="#" id="show-signup">Sign up</a></p>
                    </div>
                </form>
                
                <!-- Enhanced Sign Up Form (Multi-step) -->
                <form class="auth-form <?php echo $showSignup ? 'active' : ''; ?>" id="signup-form" method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                    <?php if (!empty($signup_error)): ?>
                    <div class="form-message error" id="signup-message"><?php echo $signup_error; ?></div>
                    <?php elseif (!empty($signup_success)): ?>
                    <div class="form-message success" id="signup-message"><?php echo $signup_success; ?></div>
                    <?php endif; ?>
                    
                    <div class="step-indicator">
                        <div class="step-dot active" data-step="1"></div>
                        <div class="step-dot" data-step="2"></div>
                        <div class="step-dot" data-step="3"></div>
                    </div>
                    
                    <!-- Step 1: Basic Info -->
                    <div class="step active" id="step-1">
                        <div class="form-group">
                            <label for="full-name" class="form-label">
                                <i class="fas fa-user" style="margin-right: 0.5rem; color: var(--primary);"></i>
                                Full Name
                            </label>
                            <input type="text" id="full-name" name="full-name" class="form-control" placeholder="Enter your full name" required value="<?php echo isset($name) ? htmlspecialchars($name) : ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="signup-email" class="form-label">
                                <i class="fas fa-envelope" style="margin-right: 0.5rem; color: var(--primary);"></i>
                                Email
                            </label>
                            <input type="email" id="signup-email" name="signup-email" class="form-control" placeholder="Enter your email" required value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>">
                        </div>
                        
                        <div class="step-buttons">
                            <button type="button" class="btn-step next" id="to-step-2">
                                Continue
                                <i class="fas fa-arrow-right" style="margin-left: 0.5rem;"></i>
                            </button>
                        </div>
                    </div>
                    
                    <!-- Step 2: Password -->
                    <div class="step" id="step-2">
                        <div class="form-group">
                            <label for="signup-password" class="form-label">
                                <i class="fas fa-lock" style="margin-right: 0.5rem; color: var(--primary);"></i>
                                Password
                            </label>
                            <div class="password-field">
                                <input type="password" id="signup-password" name="signup-password" class="form-control" placeholder="Create a password" required>
                                <button type="button" class="password-toggle" id="signup-password-toggle">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="password-strength-meter">
                                <div class="password-strength-meter-fill" id="password-strength-meter-fill"></div>
                            </div>
                            <div class="password-strength-text" id="password-strength-text"></div>
                            <small class="form-text">Password must be at least 8 characters long and include a number and a special character.</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="confirm-password" class="form-label">
                                <i class="fas fa-lock" style="margin-right: 0.5rem; color: var(--primary);"></i>
                                Confirm Password
                            </label>
                            <div class="password-field">
                                <input type="password" id="confirm-password" name="confirm-password" class="form-control" placeholder="Confirm your password" required>
                                <button type="button" class="password-toggle" id="confirm-password-toggle">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="step-buttons">
                            <button type="button" class="btn-step" id="back-to-step-1">
                                <i class="fas fa-arrow-left" style="margin-right: 0.5rem;"></i>
                                Back
                            </button>
                            <button type="button" class="btn-step next" id="to-step-3">
                                Continue
                                <i class="fas fa-arrow-right" style="margin-left: 0.5rem;"></i>
                            </button>
                        </div>
                    </div>
                    
                    <!-- Step 3: Terms and Finish -->
                    <div class="step" id="step-3">
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-file-contract" style="margin-right: 0.5rem; color: var(--primary);"></i>
                                Terms and Conditions
                            </label>
                            <div style="height: 150px; overflow-y: auto; padding: 1.5rem; border: 2px solid var(--gray-200); border-radius: var(--radius-lg); margin-bottom: 1rem; font-size: 0.9rem; color: var(--gray-600); background: var(--gray-50);">
                                <p>By creating an account with CodeQuest, you agree to our Terms of Service and Privacy Policy. We take your privacy seriously and will only use your information to provide and improve our services.</p>
                                <p style="margin-top: 1rem;">CodeQuest is not a substitute for professional software consulting, code auditing, or technical support. Always seek advice from experienced developers or IT professionals for critical programming issues, security concerns, or production system errors.</p>
                            </div>
                        </div>
                        
                        <div class="form-check">
                            <input type="checkbox" id="terms-agree" name="terms-agree" class="form-check-input" required>
                            <label for="terms-agree" class="form-check-label">I agree to the <a href="terms.php" style="color: var(--primary); font-weight: 600;">Terms of Service</a> and <a href="privacy.php" style="color: var(--primary); font-weight: 600;">Privacy Policy</a></label>
                        </div>
                        
                        <div class="step-buttons">
                            <button type="button" class="btn-step" id="back-to-step-2">
                                <i class="fas fa-arrow-left" style="margin-right: 0.5rem;"></i>
                                Back
                            </button>
                            <button type="submit" name="signup" class="btn btn-primary">
                                <i class="fas fa-user-plus" style="margin-right: 0.5rem;"></i>
                                Create Account
                            </button>
                        </div>
                        
                        <!-- Google Sign-up Option -->
                        <div class="divider">
                            <span>or sign up with</span>
                        </div>
                        
                        <div class="google-signin-container">
                            <a href="<?= htmlspecialchars($url) ?>" class="google-signin-btn">
                                <div class="google-logo"></div>
                                Continue with Google
                            </a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Enhanced toggle between login and signup modes
        const loginMode = document.getElementById('login-mode');
        const signupMode = document.getElementById('signup-mode');
        const loginForm = document.getElementById('login-form');
        const signupForm = document.getElementById('signup-form');
        const showSignup = document.getElementById('show-signup');
        
        function activateLoginMode() {
            loginMode.classList.add('active');
            signupMode.classList.remove('active');
            loginForm.classList.add('active');
            signupForm.classList.remove('active');
            
            const authTitle = document.querySelector('.auth-title');
            const authSubtitle = document.querySelector('.auth-subtitle');
            
            if (authTitle) {
                authTitle.textContent = 'Welcome Back';
            }
            
            if (authSubtitle) {
                authSubtitle.textContent = 'Please enter your details to continue';
            }
        }
        
        function activateSignupMode() {
            signupMode.classList.add('active');
            loginMode.classList.remove('active');
            signupForm.classList.add('active');
            loginForm.classList.remove('active');
            
            const authTitle = document.querySelector('.auth-title');
            const authSubtitle = document.querySelector('.auth-subtitle');
            
            if (authTitle) {
                authTitle.textContent = 'Create Account';
            }
            
            if (authSubtitle) {
                authSubtitle.textContent = 'Join CodeQuest to manage your coding';
            }
            
            // Reset to first step
            document.querySelectorAll('.step').forEach(step => step.classList.remove('active'));
            document.getElementById('step-1').classList.add('active');
            document.querySelectorAll('.step-dot').forEach((dot, index) => {
                dot.classList.toggle('active', index === 0);
            });
        }
        
        if (loginMode) {
            loginMode.addEventListener('click', activateLoginMode);
        }
        
        if (signupMode) {
            signupMode.addEventListener('click', activateSignupMode);
        }
        
        if (showSignup) {
            showSignup.addEventListener('click', function(e) {
                e.preventDefault();
                activateSignupMode();
            });
        }
        
        // Enhanced Multi-step form navigation
        const toStep2 = document.getElementById('to-step-2');
        const toStep3 = document.getElementById('to-step-3');
        const backToStep1 = document.getElementById('back-to-step-1');
        const backToStep2 = document.getElementById('back-to-step-2');
        
        if (toStep2) {
            toStep2.addEventListener('click', function() {
                const name = document.getElementById('full-name').value;
                const email = document.getElementById('signup-email').value;
                
                if (!name || !email) {
                    const signupMessage = document.getElementById('signup-message');
                    if (signupMessage) {
                        signupMessage.textContent = 'Please fill in all fields';
                        signupMessage.className = 'form-message error';
                        signupMessage.style.display = 'flex';
                    }
                    return;
                }
                
                const step1 = document.getElementById('step-1');
                const step2 = document.getElementById('step-2');
                
                if (step1) step1.classList.remove('active');
                if (step2) step2.classList.add('active');
                
                document.querySelectorAll('.step-dot').forEach((dot, index) => {
                    dot.classList.toggle('active', index === 1);
                });
            });
        }
        
        if (toStep3) {
            toStep3.addEventListener('click', function() {
                const password = document.getElementById('signup-password')?.value;
                const confirmPassword = document.getElementById('confirm-password')?.value;
                const signupMessage = document.getElementById('signup-message');
                
                if (!password || !confirmPassword) {
                    if (signupMessage) {
                        signupMessage.textContent = 'Please fill in all fields';
                        signupMessage.className = 'form-message error';
                        signupMessage.style.display = 'flex';
                    }
                    return;
                }
                
                if (password !== confirmPassword) {
                    if (signupMessage) {
                        signupMessage.textContent = 'Passwords do not match';
                        signupMessage.className = 'form-message error';
                        signupMessage.style.display = 'flex';
                    }
                    return;
                }
                
                if (password.length < 8) {
                    if (signupMessage) {
                        signupMessage.textContent = 'Password must be at least 8 characters long';
                        signupMessage.className = 'form-message error';
                        signupMessage.style.display = 'flex';
                    }
                    return;
                }
                
                if (signupMessage) {
                    signupMessage.style.display = 'none';
                }
                
                const step2 = document.getElementById('step-2');
                const step3 = document.getElementById('step-3');
                
                if (step2) step2.classList.remove('active');
                if (step3) step3.classList.add('active');
                
                document.querySelectorAll('.step-dot').forEach((dot, index) => {
                    dot.classList.toggle('active', index === 2);
                });
            });
        }
        
        if (backToStep1) {
            backToStep1.addEventListener('click', function() {
                const step2 = document.getElementById('step-2');
                const step1 = document.getElementById('step-1');
                
                if (step2) step2.classList.remove('active');
                if (step1) step1.classList.add('active');
                
                document.querySelectorAll('.step-dot').forEach((dot, index) => {
                    dot.classList.toggle('active', index === 0);
                });
            });
        }
        
        if (backToStep2) {
            backToStep2.addEventListener('click', function() {
                const step3 = document.getElementById('step-3');
                const step2 = document.getElementById('step-2');
                
                if (step3) step3.classList.remove('active');
                if (step2) step2.classList.add('active');
                
                document.querySelectorAll('.step-dot').forEach((dot, index) => {
                    dot.classList.toggle('active', index === 1);
                });
            });
        }
        
        // Enhanced Toggle password visibility
        const passwordToggles = document.querySelectorAll('.password-toggle');
        
        passwordToggles.forEach(toggle => {
            if (toggle) {
                toggle.addEventListener('click', function() {
                    const passwordField = this.previousElementSibling;
                    const icon = this.querySelector('i');
                    
                    if (passwordField) {
                        const type = passwordField.getAttribute('type') === 'password' ? 'text' : 'password';
                        passwordField.setAttribute('type', type);
                        
                        if (icon) {
                            icon.className = type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
                        }
                    }
                });
            }
        });
        
        // Enhanced Password strength meter
        const passwordInput = document.getElementById('signup-password');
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
