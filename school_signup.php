<?php
session_start();

require_once 'config.php';

$error_message = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name'] ?? '');
    $email    = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $password = $_POST['password'] ?? '';
    $eula     = $_POST['eula'] ?? null;

    if (empty($name) || !$email || empty($password)) {
        $error_message = 'Please fill in all required fields with a valid email.';
    } elseif (!$eula) {
        $error_message = 'You must accept the End User License Agreement to continue.';
    } elseif (strlen($password) < 8) {
        $error_message = 'Password must be at least 8 characters long.';
    } else {
        try {
            

            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            
            if ($stmt->fetch()) {
                $error_message = 'An account with this email address already exists.';
            } else {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                $insertStmt = $pdo->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, ?)");
                $insertStmt->execute([$name, $email, $hashedPassword]);

                $_SESSION['user_id'] = $pdo->lastInsertId();
                $_SESSION['user_name'] = $name;

                header('Location: app/dashboard.php');
                exit;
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
    <title>School Loft - Sign up</title>
    <link rel="icon" type="image/png" sizes="32x32" href="global/logo32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="hero32.png">
    <link rel="stylesheet" href="remixicon.css">
    <script src="tw.js"></script>
</head>
<body class="min-h-screen">
     <div class="w-full md:w-6/12 h-4/12 md:h-screen">
        <img class="h-full object-cover brightness-50" src="global/teachers.jpg"/>
        <h1 class="absolute text-center top-8 text-white text-4xl md:text-6xl font-bold w-full md:w-5/12 left-0 z-30">Sign Up</h1>
     </div>

     <div class="bg-teal-50 md:p-6 rounded-xl h-9/12 md:h-screen w-full md:w-7/12 fixed bottom-0 md:top-0 right-0 overflow-y-auto">
        <img src="global/logo.svg" class="w-12 md:w-16 my-2 md:my-4 mx-auto">

        <h2 class="text-teal-500 ml-3 text-2xl md:text-3xl font-bold">School Sign Up</h2>

        <?php if (!empty($error_message)): ?>
            <div class="mx-6 my-2 p-3 bg-red-100 border border-red-400 text-red-700 text-sm rounded">
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <form id="signupForm" action="" method="POST" class="py-3 px-6" novalidate>

            <div class="py-3">
                <label class="text-gray-900" for="name">Your Name:</label>
                <input name="name" id="name" type="text" value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" class="border border-gray-800 rounded bg-white w-full p-2 transition-colors focus:outline-none"/>
                <p id="nameError" class="text-red-500 text-xs mt-1 hidden"></p>
            </div>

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

            <div class="py-2">
                <div class="flex items-center gap-2"> 
                    <input type="checkbox" id="eula" name="eula"/> 
                    <label for="eula">I have read and accepted the <a href="" class="text-teal-600 underline">End User License Agreement</a></label>
                </div>
                <p id="eulaError" class="text-red-500 text-xs mt-1 hidden"></p>
            </div>

            <button type="submit" class="bg-teal-500 text-white rounded p-3 my-2 w-full md:w-auto">Continue</button>

        </form>

        <p class="text-teal-500 text-center text-sm"> Already have an account? <a href="school_login.php" class="underline">Log in</a></p>
        <p class="text-gray-500 text-center text-sm mt-6 mb-4"> Copyright &copy; 2026. All rights reserved.</p>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.getElementById('signupForm');
            const nameInput = document.getElementById('name');
            const emailInput = document.getElementById('email');
            const passwordInput = document.getElementById('password');
            const eulaInput = document.getElementById('eula');
            
            const nameError = document.getElementById('nameError');
            const emailError = document.getElementById('emailError');
            const passwordError = document.getElementById('passwordError');
            const eulaError = document.getElementById('eulaError');

            const togglePasswordBtn = document.getElementById('togglePassword');

            // --- Password Visibility Toggle ---
            togglePasswordBtn.addEventListener('click', () => {
                const isPassword = passwordInput.getAttribute('type') === 'password';
                passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
                
                togglePasswordBtn.classList.toggle('ri-eye-line', isPassword);
                togglePasswordBtn.classList.toggle('ri-eye-off-line', !isPassword);
            });

            // --- Inline Validation Helpers ---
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

            const validateName = () => {
                const val = nameInput.value.trim();
                if (val === '') {
                    setError(nameInput, nameError, 'Name is required.');
                    return false;
                } else if (val.length < 2) {
                    setError(nameInput, nameError, 'Name must be at least 2 characters long.');
                    return false;
                }
                setSuccess(nameInput, nameError);
                return true;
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
                } else if (val.length < 8) {
                    setError(passwordInput, passwordError, 'Password must be at least 8 characters long.');
                    return false;
                }
                setSuccess(passwordInput, passwordError);
                return true;
            };

            const validateEula = () => {
                if (!eulaInput.checked) {
                    eulaError.textContent = 'You must accept the agreement to continue.';
                    eulaError.classList.remove('hidden');
                    return false;
                }
                eulaError.textContent = '';
                eulaError.classList.add('hidden');
                return true;
            };

            // --- Real-time Event Listeners ---
            nameInput.addEventListener('input', validateName);
            emailInput.addEventListener('input', validateEmail);
            passwordInput.addEventListener('input', validatePassword);
            eulaInput.addEventListener('change', validateEula);

            // --- Form Submit Guard ---
            form.addEventListener('submit', (e) => {
                const isNameValid = validateName();
                const isEmailValid = validateEmail();
                const isPasswordValid = validatePassword();
                const isEulaValid = validateEula();

                if (!isNameValid || !isEmailValid || !isPasswordValid || !isEulaValid) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>
</html>