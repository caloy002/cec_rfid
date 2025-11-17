<?php
// login.php
require_once __DIR__ . '/../includes/db.php';
session_start();

// Get error message from session
$error_message = '';
if (isset($_SESSION['message'])) {
    $error_message = $_SESSION['message'];
    unset($_SESSION['message']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>CEC AttendEase - Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap');
        
        :root {
            --gold-yellow: #FFC107;
            --deep-black: #212529;
            --darker-gold: #ffb800;
            --header-color-light: #FFD966;
            --header-color-mid: #FFC000;
            --header-color-dark: #CCA300;
            --main-content-bg-light: #FFFFF0;
            --main-content-bg-dark: #FFF8E1;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: "Poppins", sans-serif;
            background: linear-gradient(135deg,rgba(104, 110, 133, 1) 0%,rgba(238, 203, 8, 1) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }

        /* Animated background elements */
        body::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 193, 7, 0.1) 0%, transparent 70%);
            animation: float 20s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translate(0, 0) rotate(0deg); }
            33% { transform: translate(30px, -30px) rotate(120deg); }
            66% { transform: translate(-20px, 20px) rotate(240deg); }
        }

        .login-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 25px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.2);
            overflow: hidden;
            max-width: 1000px;
            width: 90%;
            min-height: 600px;
            display: flex;
            position: relative;
            z-index: 10;
        }

        .login-left {
            background: linear-gradient(135deg, var(--header-color-mid) 0%, var(--header-color-light) 100%);
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 60px 40px;
            position: relative;
            overflow: hidden;
        }

        .login-left::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
            animation: pulse 4s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 0.5; }
            50% { transform: scale(1.1); opacity: 0.8; }
        }

        .logo-container {
            text-align: center;
            margin-bottom: 40px;
            position: relative;
            z-index: 2;
        }

        .logo-container img {
            height: 80px;
            margin: 10px;
            filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.2));
            transition: transform 0.3s ease;
        }

        .logo-container img:hover {
            transform: scale(1.05);
        }

        .welcome-text {
            text-align: center;
            color: var(--deep-black);
            position: relative;
            z-index: 2;
        }

        .welcome-text h1 {
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 20px;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.1);
        }

        .welcome-text p {
            font-size: 1.1rem;
            font-weight: 500;
            line-height: 1.6;
            opacity: 0.9;
        }

        .login-right {
            flex: 1;
            padding: 60px 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: white;
        }

        .login-form {
            width: 100%;
        }

        .form-title {
            font-size: 2.2rem;
            font-weight: 700;
            color: var(--deep-black);
            text-align: center;
            margin-bottom: 10px;
        }

        .form-subtitle {
            text-align: center;
            color: #6c757d;
            margin-bottom: 40px;
            font-size: 1rem;
        }

        .form-group {
            margin-bottom: 25px;
            position: relative;
        }

        .form-label {
            font-weight: 600;
            color: var(--deep-black);
            margin-bottom: 8px;
            display: block;
        }

        .input-group {
            position: relative;
        }

        .form-control {
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 15px 20px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }

        .form-control:focus {
            border-color: var(--gold-yellow);
            box-shadow: 0 0 0 0.25rem rgba(255, 193, 7, 0.25);
            background: white;
        }

        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6c757d;
            cursor: pointer;
            font-size: 1.1rem;
            transition: color 0.3s ease;
        }

        .password-toggle:hover {
            color: var(--gold-yellow);
        }

        .btn-login {
            background: linear-gradient(135deg, var(--gold-yellow) 0%, var(--darker-gold) 100%);
            border: none;
            border-radius: 12px;
            padding: 15px 30px;
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--deep-black);
            width: 100%;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(255, 193, 7, 0.3);
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(255, 193, 7, 0.4);
            color: var(--deep-black);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        .alert {
            border-radius: 12px;
            border: none;
            font-weight: 500;
            margin-bottom: 25px;
            animation: slideIn 0.5s ease;
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .alert-danger {
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
            color: #721c24;
        }

        .alert-warning {
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
            color: #856404;
        }

        .alert-success {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            color: #155724;
        }

        .form-check {
            margin-bottom: 25px;
        }

        .form-check-input {
            width: 18px;
            height: 18px;
            border-radius: 4px;
            border: 2px solid #dee2e6;
        }

        .form-check-input:checked {
            background-color: var(--gold-yellow);
            border-color: var(--gold-yellow);
        }

        .form-check-label {
            font-weight: 500;
            color: #6c757d;
        }

        /* Enhanced Responsive Design */
        @media (max-width: 992px) {
            .login-container {
                max-width: 90%;
                margin: 20px auto;
            }
        }

        @media (max-width: 768px) {
            body {
                padding: 10px;
            }

            .login-container {
                flex-direction: column;
                margin: 10px;
                width: calc(100% - 20px);
                min-height: auto;
                border-radius: 20px;
            }

            .login-left {
                padding: 30px 25px;
                order: 2;
            }

            .login-right {
                padding: 30px 25px;
                order: 1;
            }

            .welcome-text h1 {
                font-size: 1.8rem;
                margin-bottom: 15px;
            }

            .welcome-text p {
                font-size: 1rem;
            }

            .form-title {
                font-size: 1.6rem;
            }

            .form-subtitle {
                font-size: 0.9rem;
                margin-bottom: 30px;
            }

            .logo-container img {
                height: 60px;
            }
        }

        @media (max-width: 576px) {
            body {
                padding: 5px;
            }

            .login-container {
                margin: 5px;
                width: calc(100% - 10px);
                border-radius: 15px;
            }

            .login-left {
                padding: 25px 20px;
            }

            .login-right {
                padding: 25px 20px;
            }

            .welcome-text h1 {
                font-size: 1.6rem;
                margin-bottom: 10px;
            }

            .welcome-text p {
                font-size: 0.9rem;
            }

            .form-title {
                font-size: 1.4rem;
            }

            .form-subtitle {
                font-size: 0.85rem;
                margin-bottom: 25px;
            }

            .logo-container img {
                height: 50px;
                margin: 5px;
            }

            .form-control {
                padding: 12px 15px;
                font-size: 0.9rem;
            }

            .btn-login {
                padding: 12px 25px;
                font-size: 1rem;
            }

            .form-group {
                margin-bottom: 20px;
            }
        }

        @media (max-width: 400px) {
            .login-left {
                padding: 20px 15px;
            }

            .login-right {
                padding: 20px 15px;
            }

            .welcome-text h1 {
                font-size: 1.4rem;
            }

            .form-title {
                font-size: 1.2rem;
            }

            .logo-container img {
                height: 40px;
            }
        }

        /* Landscape orientation for mobile */
        @media (max-height: 500px) and (orientation: landscape) {
            .login-container {
                flex-direction: row;
                min-height: 400px;
            }
            
            .login-left {
                padding: 20px;
            }
            
            .login-right {
                padding: 20px;
            }
            
            .welcome-text h1 {
                font-size: 1.6rem;
            }
            
            .form-title {
                font-size: 1.4rem;
            }
        }

        /* Very small screens */
        @media (max-width: 320px) {
            .login-container {
                margin: 2px;
                width: calc(100% - 4px);
            }
            
            .login-left, .login-right {
                padding: 15px 10px;
            }
            
            .welcome-text h1 {
                font-size: 1.2rem;
            }
            
            .form-title {
                font-size: 1.1rem;
            }
            
            .logo-container img {
                height: 35px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <!-- Left Side - Branding -->
        <div class="login-left">
            <div class="logo-container">
                <img src="logo1.png" alt="CEC Logo 1">
                <img src="logo2.png" alt="CEC Logo 2">
            </div>
            <div class="welcome-text">
                <h1>CEC AttendEase</h1>
                <p>Efficient, Accurate and Real-time<br>Attendance Management System</p>
                <p style="margin-top: 20px; font-style: italic; font-size: 0.9rem;">Team Sahur</p>
            </div>
        </div>

        <!-- Right Side - Login Form -->
        <div class="login-right">
            <form class="login-form" method="post" action="login_process.php">
                <h2 class="form-title">Welcome Back</h2>
                <p class="form-subtitle">Sign in to your account to continue</p>

                <?php if ($error_message): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <?= htmlspecialchars($error_message) ?>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="email" class="form-label">
                        <i class="fas fa-envelope me-2"></i>Email Address
                    </label>
                    <input type="email" 
                           class="form-control" 
                           id="email" 
                           name="email" 
                           required 
                           autocomplete="email"
                           placeholder="Enter your email address"
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="password" class="form-label">
                        <i class="fas fa-lock me-2"></i>Password
                    </label>
                    <div class="input-group">
                        <input type="password" 
                               class="form-control" 
                               id="password" 
                               name="password" 
                               required 
                               autocomplete="current-password"
                               placeholder="Enter your password">
                        <button type="button" class="password-toggle" onclick="togglePassword()">
                            <i class="fas fa-eye" id="toggleIcon"></i>
                        </button>
                    </div>
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="rememberMe">
                    <label class="form-check-label" for="rememberMe">
                        Remember me for 30 days
                    </label>
                </div>

                <button type="submit" class="btn btn-login">
                    <i class="fas fa-sign-in-alt me-2"></i>Sign In
                </button>
            </form>
        </div>
    </div>

    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        // Add some interactive effects
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = document.querySelectorAll('.form-control');
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.parentElement.style.transform = 'scale(1.02)';
                });
                
                input.addEventListener('blur', function() {
                    this.parentElement.style.transform = 'scale(1)';
                });
            });
        });
    </script>
</body>
</html>