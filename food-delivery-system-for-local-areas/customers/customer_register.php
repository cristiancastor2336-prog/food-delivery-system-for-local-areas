<?php
session_start();
require_once 'customers-php/customer-conn/login_conn.php';
include('customers-php/connection_register.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration - Choose Your Role</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <style>
        body {
            background: linear-gradient(135deg, #000000 0%, #1a1a1a 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Logo styling */
        .logo {
            position: absolute;
            top: 20px;
            left: 30px;
            z-index: 1000;
        }

        .logo img {
            height: 120px;
            width: auto;
            transition: transform 0.3s ease;
        }

        .logo img:hover {
            transform: scale(1.05);
        }

        /* Main container */
        .main-container {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 80px;
            max-width: 1200px;
            width: 100%;
        }

        /* Image section */
        .illustration-section {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .illustration-section img {
            max-height: 500px;
            width: auto;
            filter: drop-shadow(0 10px 20px rgba(255, 165, 0, 0.2));
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-15px); }
        }

        /* Registration form styling */
        .register-container {
            flex: 1;
            max-width: 450px;
            background: rgba(40, 40, 40, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 40px 35px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.5);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .register-title {
            color: #ffffff;
            text-align: center;
            font-size: 2.2rem;
            margin-bottom: 10px;
            font-weight: 600;
            background: linear-gradient(45deg, #ff6600, #ff8533);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .register-subtitle {
            color: #aaa;
            text-align: center;
            margin-bottom: 35px;
            font-size: 1rem;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-label {
            color: #ffffff;
            font-weight: 500;
            margin-bottom: 8px;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-control {
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            color: #ffffff;
            padding: 14px 16px;
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-control::placeholder {
            color: rgba(255, 255, 255, 0.5);
        }

        .row {
            margin-left: 0;
            margin-right: 0;
        }

        .col-md-6 {
            padding-left: 5px;
            padding-right: 5px;
        }

        /* Role selection buttons */
        .role-selection {
            display: flex;
            gap: 15px;
            margin-bottom: 30px;
        }

        .role-btn {
            flex: 1;
            padding: 12px 5px;
            border: 2px solid rgba(255, 255, 255, 0.2);
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.05);
            color: #aaa;
            font-weight: 600;
            font-size: 0.9rem;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
        }

        .role-btn:hover {
            background: rgba(255, 102, 0, 0.1);
            border-color: rgba(255, 102, 0, 0.5);
            color: #ff8533;
            transform: translateY(-2px);
        }

        .role-btn.active {
            background: linear-gradient(45deg, #ff6600, #ff8533);
            border-color: #ff6600;
            color: white;
            box-shadow: 0 5px 15px rgba(255, 102, 0, 0.2);
        }

        .role-btn i {
            font-size: 1.2rem;
            margin-bottom: 5px;
            display: block;
        }

        /* Register button */
        .submit-btn {
            background: linear-gradient(45deg, #ff6600, #ff8533);
            border: none;
            border-radius: 12px;
            padding: 14px;
            font-size: 1rem;
            font-weight: 600;
            color: white;
            width: 100%;
            margin-top: 10px;
            transition: all 0.3s ease;
            letter-spacing: 0.5px;
            height: 50px;
        }

        .submit-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(255, 102, 0, 0.3);
            background: linear-gradient(45deg, #e65c00, #ff751a);
        }

        .submit-btn:active {
            transform: translateY(-1px);
        }

        .submit-btn:disabled {
            background: #666;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        /* Login link */
        .login-link {
            text-align: center;
            margin-top: 25px;
            color: #aaa;
            font-size: 0.95rem;
        }

        .login-link a {
            color: #ff6600;
            text-decoration: none;
            font-weight: 600;
            margin-left: 5px;
            transition: all 0.3s ease;
            border-bottom: 1px solid transparent;
        }

        .login-link a:hover {
            color: #ff8533;
            border-bottom: 1px solid #ff8533;
        }

        /* Password error message */
        .password-error-message {
            color: #dc3545 !important;
            font-size: 14px;
            margin-top: 5px;
            display: block;
        }

        .form-control.error {
            border-color: #dc3545 !important;
        }

        /* Hidden input for role */
        #userRole {
            display: none;
        }
    </style>
    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body>        
    <header class="logo">
        <img src="img/localeats_logo.png" alt="Localeats Logo">
    </header>
    
    <div class="main-container">
        
        <div class="register-container">
            <h1 class="register-title">Create Account</h1>
            <p class="register-subtitle">Choose your role to get started</p>
            
            <div class="role-selection">
                <button type="button" class="role-btn active" data-role="customer">
                    <i class="fas fa-user"></i>
                    Customer
                </button>
                <button type="button" class="role-btn" data-role="seller">
                    <i class="fas fa-store"></i>
                    Seller
                </button>
                <button type="button" class="role-btn" data-role="courier">
                    <i class="fas fa-motorcycle"></i>
                    Courier
                </button>
            </div>
            
            <form id="registerForm" method="POST" action="">
                <input type="hidden" id="userRole" name="user_role" value="customer">
                
                <div class="form-group">
                    <div class="row">
                        <div class="col-md-6">
                            <label class="form-label" for="customerFirst">First Name</label>
                            <input id="customerFirst" name="customerfirst" type="text" 
                                   class="form-control" placeholder="Enter First Name" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="customerLast">Last Name</label>
                            <input id="customerLast" name="customerlast" type="text" 
                                   class="form-control" placeholder="Enter Last Name" required>
                        </div>
                    </div>  
                </div>

                <div class="form-group">
                    <label class="form-label" for="customerAddress">Address</label>
                    <input type="text" name="customer_address" id="customerAddress" 
                           class="form-control" placeholder="Enter your address" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="customerEmail">Email Address</label>
                    <input type="email" name="customeremail" id="customerEmail" 
                           class="form-control" placeholder="you@example.com" required>
                </div>
                
                
                <div class="form-group">
                    <label class="form-label" for="customerPassword">Password</label>
                    <input id="customerPassword" name="customerpassword" type="password" 
                           class="form-control" placeholder="Enter your password" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="confirmPassword">Confirm Password</label>
                    <input id="confirmPassword" name="confirmpassword" type="password" 
                           class="form-control" placeholder="Confirm your password" required>
                    <span id="passwordError" class="password-error-message" style="display: none;">Passwords do not match</span>
                </div>
                
                <!-- Register button -->
                <button class="submit-btn" id="registerBtn" name="register-btn" type="submit">
                    Create Account as <span id="roleText">Customer</span>
                </button>
            </form>
            
            <p class="login-link">
                Already have an account?
                <a href="customer_login.php" id="loginLink">Sign In</a>
            </p>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    
    <script>
        // Role selection functionality
        document.addEventListener('DOMContentLoaded', function() {
            const roleButtons = document.querySelectorAll('.role-btn');
            const userRoleInput = document.getElementById('userRole');
            const roleText = document.getElementById('roleText');
            const registerBtn = document.getElementById('registerBtn');
            const loginLink = document.getElementById('loginLink');
            const passwordError = document.getElementById('passwordError');
            
            // Function to update form based on selected role
            function updateFormForRole(role) {
                // Update hidden input
                userRoleInput.value = role;
                
                // Update button text
                roleText.textContent = role.charAt(0).toUpperCase() + role.slice(1);
                
                // Update login link based on role
                updateLoginLink(role);
            }
            
            // Update login link based on role
            function updateLoginLink(role) {
                if (role === 'customer') {
                    loginLink.href = 'customer_login.php';
                } else if (role === 'seller') {
                    loginLink.href = 'customer_login.php';
                } else if (role === 'courier') {
                    loginLink.href = 'customer_login.php';
                }
            }
            
            // Add click event listeners to role buttons
            roleButtons.forEach(button => {
                button.addEventListener('click', function() {
                    // Remove active class from all buttons
                    roleButtons.forEach(btn => btn.classList.remove('active'));
                    
                    // Add active class to clicked button
                    this.classList.add('active');
                    
                    // Get selected role
                    const selectedRole = this.getAttribute('data-role');
                    
                    // Update form for selected role
                    updateFormForRole(selectedRole);
                });
            });
            
            // Simple password validation - only check if they match
            const passwordInput = document.getElementById('customerPassword');
            const confirmPasswordInput = document.getElementById('confirmPassword');
            
            function validatePasswords() {
                if (passwordInput.value !== confirmPasswordInput.value) {
                    confirmPasswordInput.classList.add('error');
                    passwordError.style.display = 'block';
                    registerBtn.disabled = true;
                    return false;
                } else {
                    confirmPasswordInput.classList.remove('error');
                    passwordError.style.display = 'none';
                    registerBtn.disabled = false;
                    return true;
                }
            }
            
            passwordInput.addEventListener('input', validatePasswords);
            confirmPasswordInput.addEventListener('input', validatePasswords);
            
            // Form submission - only check password match
            document.getElementById('registerForm').addEventListener('submit', function(e) {
                // Validate passwords match
                if (!validatePasswords()) {
                    e.preventDefault();
                    alert('Passwords do not match!');
                    return;
                }
                
                // Check terms agreement
                const termsAgreed = document.getElementById('termsAgreement').checked;
                if (!termsAgreed) {
                    e.preventDefault();
                    alert('You must agree to the terms and conditions!');
                    return;
                }
            });
            
            // Initialize form for customer role
            updateFormForRole('customer');
        });
    </script>
</body>
</html>