<?php
header('Location: school_login.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Management - Welcome</title>
          <link rel="stylesheet" href="remixicon.css">
          <link rel="icon" type="image/png" sizes="32x32" href="global/logo32.png">
 
<link rel="icon" type="image/png" sizes="16x16" href="hero32.png">
    <script src="tw.js"></script>
</head>
<body class="bg-gradient-to-br from-teal-50 to-teal-100 min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        <!-- Logo/Header Section -->
        <div class="text-center mb-8">
            <div class="bg-teal-600 w-16 h-16 rounded-2xl flex items-center justify-center mx-auto mb-4 shadow-lg">
            <img src="global/logo.svg" class="w-20 h-20">
            </div>
            <h1 class="text-3xl font-bold text-gray-800">Welcome To</h1>
            <p class="text-gray-600 mt-2" ondblclick="window.location.href = 'admin_schools.php'" >School Loft</p>
        </div>

        <!-- Main Card -->
        <div class="bg-white rounded-2xl shadow-xl p-8">
            <!-- Step 1: User Type Selection -->
            <div id="step1" class="space-y-6">
                <div>
                    <label class="block font-semibold text-gray-700 mb-3">Choose who you are:
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <button onclick="selectUserType('student')" 
                                class="user-type-btn p-4 border-2 border-gray-200 rounded-xl hover:border-teal-500 hover:bg-teal-50 transition-all duration-200 flex flex-col items-center gap-2">
                            <svg class="w-8 h-8 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                            </svg>
                            <span class="font-medium text-gray-700">Student</span>
                        </button>
                        <button onclick="selectUserType('teacher')" 
                                class="user-type-btn p-4 border-2 border-gray-200 rounded-xl hover:border-teal-500 hover:bg-teal-50 transition-all duration-200 flex flex-col items-center gap-2">
                            <svg class="w-8 h-8 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                            <span class="font-medium text-gray-700">Teacher</span>
                        </button>
                        <button onclick="selectUserType('support')" 
                                class="user-type-btn p-4 border-2 border-gray-200 rounded-xl hover:border-teal-500 hover:bg-teal-50 transition-all duration-200 flex flex-col items-center gap-2">
                            <svg class="w-8 h-8 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z"/>
                            </svg>
                            <span class="font-medium text-gray-700">Support Staff</span>
                        </button>
                        <button onclick="selectUserType('admin')" 
                                class="user-type-btn p-4 border-2 border-gray-200 rounded-xl hover:border-teal-500 hover:bg-teal-50 transition-all duration-200 flex flex-col items-center gap-2">
                            <svg class="w-8 h-8 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <span class="font-medium text-gray-700">Administrator</span>
                        </button>
                    </div>
                </div>
                                <div class="text-center mt-6">
                    <a href="index.php" class="text-sm text-gray-600 hover:text-teal-600 transition-colors">Back to homepage</a>
                </div>

            </div>

            <!-- Step 2: Login/Signup Selection -->
            <div id="step2" class="hidden space-y-6">
                <button onclick="goBack()" class="flex items-center text-gray-600 hover:text-gray-800 transition-colors mb-4">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                    </svg>
                    Back
                </button>
                
                <div class="text-center mb-6">
                    <h2 class="text-2xl font-bold text-gray-800" id="userTypeTitle">Student Portal</h2>
                    <p class="text-gray-600 mt-1">Choose an option to continue</p>
                </div>

                <div class="space-y-3">
                    <button onclick="handleLogin(this)" 
                            class="w-full bg-teal-600 hover:bg-teal-700 text-white font-semibold py-4 rounded-xl transition-all duration-200 shadow-md hover:shadow-lg">
                        Log In
                    </button>
                    <button id="signupBtn" onclick="handleSignup(this)" 
                            class="w-full bg-white hover:bg-gray-50 text-teal-600 font-semibold py-4 rounded-xl border-2 border-teal-600 transition-all duration-200">
                        Sign Up
                    </button>
                </div>

                <div class="text-center mt-6">
                    <a href="index.php" class="text-sm text-gray-600 hover:text-teal-600 transition-colors">Back to homepage</a>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <div class="text-center mt-6 text-sm text-gray-600">
            <p>&copy; 2025 School Loft. All rights reserved.</p>
        </div>
    </div>

    <script>
        let selectedType = '';

        function selectUserType(type) {
            selectedType = type;
            
            // Remove active state from all buttons
            document.querySelectorAll('.user-type-btn').forEach(btn => {
                btn.classList.remove('border-teal-600', 'bg-teal-50');
            });
            
            // Add active state to selected button
            event.currentTarget.classList.add('border-teal-600', 'bg-teal-50');
            
            // Wait a moment for visual feedback, then proceed
            setTimeout(() => {
                showStep2(type);
            }, 200);
        }

        function showStep2(type) {
            document.getElementById('step1').classList.add('hidden');
            document.getElementById('step2').classList.remove('hidden');
            
            // Update title based on user type
            const titles = {
                'student': 'Student Portal',
                'teacher': 'Teacher Portal',
                'support': 'Support Staff Portal',
                'admin': 'Administrator Portal'
            };
            document.getElementById('userTypeTitle').textContent = titles[type];
            
            // Hide signup button for support staff
            const signupBtn = document.getElementById('signupBtn');
            if (type === 'support') {
                signupBtn.classList.add('hidden');
            } else {
                signupBtn.classList.remove('hidden');
            }
        }

        function goBack() {
            document.getElementById('step2').classList.add('hidden');
            document.getElementById('step1').classList.remove('hidden');
            selectedType = '';
            
            // Remove active state from all buttons
            document.querySelectorAll('.user-type-btn').forEach(btn => {
                btn.classList.remove('border-teal-600', 'bg-teal-50');
            });
        }

        function handleLogin(x) {
          let d;
           if(selectedType == "support"){
             d = "support_admin";
           }else{
             d= selectedType
           }
           window.location.href = `${d}`;
        }

        function handleSignup(x) {
            let d;
           if(selectedType == "support"){
             d = "support_admin";
           }else{
             d= selectedType
           }
            window.location.href = `${selectedType}?signup`;
        }
    </script>
</body>
</html>