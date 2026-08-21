<?php
session_start();
require_once 'config.php';

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $password = $_POST['password'] ?? '';

    if (!$email || empty($password)) {
        $error_message = 'Please provide a valid email and password.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, name, password FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];

                header('Location: app/dashboard.php');
                exit;
            } else {
                $error_message = 'Invalid email or password.';
            }
        } catch (PDOException $e) {
            $error_message = 'A system error occurred. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Loft - Log in</title>
    <link rel="icon" type="image/png" sizes="32x32" href="global/logo32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="hero32.png">
    <link rel="stylesheet" href="remixicon.css">
    <script src="tw.js"></script>
</head>
<body class="min-h-screen">
     <div class="w-full md:w-7/12 relative md:left-1/2 h-4/12 md:h-screen">
        <img class="h-full object-cover brightness-50" src="global/teachers.jpg"/>
        <h1 class="absolute text-center top-8 text-white text-4xl pl-12 md:text-6xl font-bold w-full right-0 z-30">Log In</h1>
     </div>

     <div class="bg-teal-50 md:p-6 rounded-xl py-10 md:py-9 md:h-screen w-full md:w-7/12 fixed bottom-0 md:top-0 left-0 overflow-y-auto">
        <img src="global/logo.svg" class="w-12 md:w-16 my-2 md:my-4 mx-auto">

        <h2 class="text-teal-500 ml-3 text-2xl md:text-3xl font-bold">School Log In</h2>

        <?php if (!empty($error_message)): ?>
            <div class="mx-6 my-2 p-3 bg-red-100 border border-red-400 text-red-700 text-sm rounded">
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <form id="loginForm" action="" method="POST" class="py-3 px-6" novalidate>
            <div class="py-3">
                <label class="text-gray-900" for="email">Your Email:</label>
                <input name="email" id="email" type="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" class="border border-gray-800 rounded bg-white w-full p-2 transition-colors focus:outline-none"/>
                <p id="emailError" class="text-red-500 text-xs mt-1 hidden"></p>
            </div>

            <div class="py-3">
                <label class="text-gray-900 flex justify-between" for="password">Password: <a href="forgot_password.php" class="text-teal-600">Forgot Password?</a></label>
                <div class="relative flex items-center mt-1">
                    <input name="password" id="password" type="password" class="border border-gray-800 rounded bg-white w-full p-2 pr-10 transition-colors focus:outline-none"/>
                    <i id="togglePassword" class="ri-eye-off-line absolute right-3 cursor-pointer text-gray-600 text-xl select-none"></i>
                </div>
                <p id="passwordError" class="text-red-500 text-xs mt-1 hidden"></p>
            </div>

            <button type="submit" class="bg-teal-500 text-white rounded p-3 my-2 w-full md:w-auto">Continue</button>
        </form>

        <p class="text-teal-500 text-center text-sm"> Have no account? <a href="school_signup.php" class="underline">Create Account</a></p>
        <p class="text-gray-500 text-center text-sm mt-6 mb-4"> Copyright &copy; 2026. All rights reserved.</p>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.getElementById('loginForm');
            const emailInput = document.getElementById('email');
            const passwordInput = document.getElementById('password');

            const emailError = document.getElementById('emailError');
            const passwordError = document.getElementById('passwordError');

            const togglePasswordBtn = document.getElementById('togglePassword');

          
            togglePasswordBtn.addEventListener('click', () => {
                const isPassword = passwordInput.getAttribute('type') === 'password';
                passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
                
                togglePasswordBtn.classList.toggle('ri-eye-line', isPassword);
                togglePasswordBtn.classList.toggle('ri-eye-off-line', !isPassword);
            });

           
            const setError = (input, errorEl, message) => {
                input.classList.add('border-red-500');
                input.classList.remove('border-gray-800', 'border-teal-500');
                errorEl.textContent = message;
                errorEl.classList.remove('hidden');
            };

            const setSuccess = (input, errorEl) => {
                input.classList.remove('border-red-500', 'border-gray-800');
                input.classList.add('border-teal-500');
                errorEl.textContent = '';
                errorEl.classList.add('hidden');
            };

            const validateEmail = () => {
                const val = emailInput.value.trim();
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (val === '') {
                    setError(emailInput, emailError, 'Email address is required.');
                    return false;
                } else if (!emailRegex.test(val)) {
                    setError(emailInput, emailError, 'Please enter a valid email address.');
                    return false;
                }
                setSuccess(emailInput, emailError);
                return true;
            };

            const validatePassword = () => {
                const val = passwordInput.value;
                if (val === '') {
                    setError(passwordInput, passwordError, 'Password is required.');
                    return false;
                }
                setSuccess(passwordInput, passwordError);
                return true;
            };

            // --- Real-time Listeners ---
            emailInput.addEventListener('input', validateEmail);
            passwordInput.addEventListener('input', validatePassword);

            // --- Form Submission Guard ---
            form.addEventListener('submit', (e) => {
                const isEmailValid = validateEmail();
                const isPasswordValid = validatePassword();

                if (!isEmailValid || !isPasswordValid) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>
</html>