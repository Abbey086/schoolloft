<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>School Loft - Smart, Seamless, Powerful Communication Platform</title>
 
<link rel="icon" type="image/png" sizes="32x32" href="global/logo32.png">
 
<link rel="icon" type="image/png" sizes="16x16" href="hero32.png">
<script src="tw.js"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            primary: '#0d9488',
            'primary-dark': '#0d7468',
          }
        }
      }
    }
  </script>
  <style>
    @keyframes fadeInUp {
      from {
        opacity: 0;
        transform: translateY(30px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @keyframes fadeIn {
      from { opacity: 0; }
      to { opacity: 1; }
    }

    @keyframes slideInLeft {
      from {
        opacity: 0;
        transform: translateX(-50px);
      }
      to {
        opacity: 1;
        transform: translateX(0);
      }
    }

    @keyframes slideInRight {
      from {
        opacity: 0;
        transform: translateX(50px);
      }
      to {
        opacity: 1;
        transform: translateX(0);
      }
    }

    @keyframes float {
      0%, 100% { transform: translateY(0px); }
      50% { transform: translateY(-20px); }
    }

    .animate-fade-in-up {
      animation: fadeInUp 0.8s ease-out forwards;
    }

    .animate-fade-in {
      animation: fadeIn 0.8s ease-out forwards;
    }

    .animate-slide-in-left {
      animation: slideInLeft 0.8s ease-out forwards;
    }

    .animate-slide-in-right {
      animation: slideInRight 0.8s ease-out forwards;
    }

    .animate-float {
      animation: float 3s ease-in-out infinite;
    }

    .hidden-element {
      opacity: 0;
    }

    .gradient-blob {
      background: linear-gradient(135deg, #A78BFA 0%, #818CF8 100%);
      filter: blur(80px);
      opacity: 0.3;
    }
  </style>
</head>
<body class="font-sans antialiased">
  
  <header class="fixed top-0 left-0 right-0 bg-white/95 backdrop-blur-sm z-50 shadow-sm">
    <nav class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="flex justify-between items-center h-16">
        <div class="flex items-center space-x-2">
          <div >
            <img src="global/logo.svg" class="w-9 h-9">
          </div>
          <span class="text-xl font-bold text-gray-900">School Loft</span>
        </div>

        <div class="hidden md:flex items-center space-x-8">
          <a href="platform.php" class="text-gray-700 hover:text-primary transition-colors">Platform</a>
          <a href="pricing.php" class="text-gray-700 hover:text-primary transition-colors">Pricing</a>
          <a href="https://amandatechnologies.com" class="text-gray-700 hover:text-primary transition-colors">Company</a>
          <a href="onboarding.php" class="text-gray-700 hover:text-primary transition-colors py-2">Login</a>
          <button onclick="window.location.href = 'onboarding.php'" class="bg-primary hover:bg-primary-dark text-white px-6 py-2 rounded-lg transition-colors">
            Register Free
          </button>
        </div>

        <button id="mobile-menu-btn" class="md:hidden p-2 rounded-lg hover:bg-gray-100">
          <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
          </svg>
        </button>
      </div>

      <div id="mobile-menu" class="hidden md:hidden pb-4">
        <div class="flex flex-col space-y-3">
          <a href="platform.php" class="text-gray-700 hover:text-primary transition-colors py-2">Platform</a>
          <a href="pricing.php" class="text-gray-700 hover:text-primary transition-colors py-2">Pricing</a>
          <a href="https://amandatechnologies.com" class="text-gray-700 hover:text-primary transition-colors py-2">Company</a>
          <a href="onboarding.php" class="text-gray-700 hover:text-primary transition-colors py-2">Login</a>
          <button onclick="window.location.href = 'onboarding.php'" class="bg-primary hover:bg-primary-dark text-white px-6 py-2 rounded-lg transition-colors w-full">
            Register Free
          </button>
        </div>
      </div>
    </nav>
  </header>

  <section class="pt-24 pb-7 px-4 sm:px-6 lg:px-8 overflow-hidden relative">
    <div class="max-w-7xl mx-auto">
      <div class="text-center mb-1">
        <h1 class="text-3xl sm:text-4xl lg:text-5xl font-bold text-gray-900 mb-4 hidden-element" data-animate="fade-in-up">
          School Loft &mdash; One<br>Education Portal for All</h1>
        <p class="text-gray-600  max-w-2xl mx-auto mb-8 hidden-element" data-animate="fade-in-up" style="animation-delay: 0.2s;">
          Empower Communication and Management between all entities in a School &mdash; Administrators, Teachers, Students.
        </p>
        <div class="flex flex-row gap-4 justify-center hidden-element" data-animate="fade-in-up" style="animation-delay: 0.4s;">
          <a class="bg-primary hover:bg-primary-dark text-white px-5 py-2 grid place-items-center rounded-lg font-semibold transition-all hover:scale-105" href="onboarding.php">
            Get Started
          </a>
          <a href="demo.php" class="border-2 border-gray-300 hover:border-primary text-gray-700 hover:text-primary px-4 py-2 rounded-lg font-semibold transition-all">
            View Demo
          </a>
        </div>
      </div>

      <div class="relative max-w-4xl mx-auto hidden-element" data-animate="fade-in" style="animation-delay: 0.6s;">
        <div class="absolute top-1/2 left-1/2 transform -translate-x-1/2 -translate-y-1/2 w-96 h-96 gradient-blob rounded-full"></div>
        
        <div class="relative z-10">
          <img src="global/hero.png" alt="Happy student" class="mx-auto w-64 md:w-96 rounded-2xl">
        </div>

        <div class="absolute left-0 z-10 top-1/3 mt-16 animate-float sm:block" style="animation-delay: 0.5s;">
          <div class="flex bg-white rounded-xl shadow-xl p-4 scale-[0.85] md:scale-100 transform  items-center space-x-3">
            <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
              <svg class="w-6 h-6 text-blue-600" fill="currentColor" viewBox="0 0 20 20">
                <path d="M9 6a3 3 0 11-6 0 3 3 0 016 0zM17 6a3 3 0 11-6 0 3 3 0 016 0zM12.93 17c.046-.327.07-.66.07-1a6.97 6.97 0 00-1.5-4.33A5 5 0 0119 16v1h-6.07zM6 11a5 5 0 015 5v1H1v-1a5 5 0 015-5z"/>
              </svg>
            </div>
            <div>
              <div class=" font-bold text-gray-900" id="student-counter">0</div>
              <div class="text-sm text-gray-600">New Students</div>
            </div>
          </div>
        </div>

        <div class="absolute right-0 bottom-1/4 z-10 animate-float  sm:block" style="animation-delay: 1s;">
          <div class="flex  bg-white rounded-xl shadow-xl p-3 scale-[0.85] md:scale-100 transform items-center space-x-3">
            <div class="w-10 h-10 rounded-full bg-gradient-to-br from-green-400 to-blue-500 flex items-center justify-center">
              <div class="text-white font-bold " id="rating-counter">0</div>
            </div>
            <div>
              <div class="text-sm text-gray-600">Rating</div>
              <div class="flex text-yellow-400">
                ★★★★★
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="mt-16 hidden-element" data-animate="fade-in-up" style="animation-delay: 0.8s;">
        <div class="flex flex-wrap justify-center items-center gap-8 opacity-60">
          <span class="text-2xl font-bold text-gray-700">administrators</span>
          <span class="text-2xl font-bold text-gray-700">teachers</span>
          <span class="text-2xl font-bold text-gray-700">students</span>
        </div>
      </div>
    </div>
  </section>

  <section class="py-16 px-4 sm:px-6 lg:px-8 bg-gray-50">
    <div class="max-w-7xl mx-auto">
      <div class="text-center mb-16">
        <h2 class="text-3xl sm:text-4xl font-bold text-gray-900 mb-4 hidden-element" data-animate="fade-in-up">
          Unlock the future of learning<br>with School Loft
        </h2>
        <p class="text-gray-600 max-w-2xl mx-auto hidden-element" data-animate="fade-in-up" style="animation-delay: 0.2s;">
          Harness the power of technology and AI to create personalized learning experiences and Seamless Communication.
        </p>
      </div>

      <div class="grid md:grid-cols-2 gap-6 items-center rounded-2xl bg-white shadow-2xl shadow p-2 mb-16">
        <div class="hidden-element" data-animate="slide-in-left">
          <img src="global/teachers.jpg" alt="AI Learning Dashboard" class=" rounded-2xl">
        </div>
        <div class="hidden-element p-2" data-animate="slide-in-right">
          <h3 class="text-2xl font-bold text-gray-900 mb-4">Administration</h3>
          <p class="text-gray-600 mb-6">
            Leverage cutting-edge AI technology to explain stats, predict using data from your School, Manage teachers, students and school programs
          </p>
          <ul class="space-y-3 pb-5">
            <li class="flex items-start">
              <svg class="w-6 h-6 text-primary mr-2 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
              </svg>
              <span class="text-gray-700">Teacher and Student Management</span>
            </li>
            <li class="flex items-start">
              <svg class="w-6 h-6 text-primary mr-2 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
              </svg>
              <span class="text-gray-700"> AI AI-powered analytics</span>
            </li>
            <li class="flex items-start">
              <svg class="w-6 h-6 text-primary mr-2 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
              </svg>
              <span class="text-gray-700">Programs and Communication Management</span>
            </li>
          </ul>
        </div>
      </div>
      <div class="grid md:grid-cols-2 gap-6 items-center rounded-2xl bg-white shadow-2xl shadow p-2 mb-16">
       
        <div class="hidden-element p-2" data-animate="slide-in-left">
          <h3 class="text-2xl font-bold text-gray-900 mb-4">Teachers</h3>
          <p class="text-gray-600 mb-6">
            Harness Communication with technology to students. Get the classroom experience at palm and with AI-powered teaching mechanisms.
          </p>
          <ul class="space-y-3 pb-5">
            <li class="flex items-start">
              <svg class="w-6 h-6 text-primary mr-2 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
              </svg>
              <span class="text-gray-700">Education Resource Sharing</span>
            </li>
            <li class="flex items-start">
              <svg class="w-6 h-6 text-primary mr-2 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
              </svg>
              <span class="text-gray-700">AI-powered teaching </span>
            </li>
            <li class="flex items-start">
              <svg class="w-6 h-6 text-primary mr-2 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
              </svg>
              <span class="text-gray-700">Programs and Communication Management</span>
            </li>
          </ul>
        </div>
         <div class="hidden-element" data-animate="slide-in-right">
          <img src="global/teachers.jpg" alt="AI Learning Dashboard" class=" rounded-2xl">
        </div>
      </div>
      <div class="grid md:grid-cols-2 gap-6 items-center rounded-2xl bg-white shadow-2xl shadow p-2 mb-16">
        <div class="hidden-element" data-animate="slide-in-left">
          <img src="global/teachers.jpg" alt="AI Learning Dashboard" class=" rounded-2xl">
        </div>
        <div class="hidden-element p-2" data-animate="slide-in-right">
          <h3 class="text-2xl font-bold text-gray-900 mb-4">Students</h3>
          <p class="text-gray-600 mb-6">
            Discover the easiest way to learn online with your very same teachers and school anytime, anywhere. Book teacher meetups, Access notes, assignments and marking.
          </p>
          <ul class="space-y-3 pb-5">
            <li class="flex items-start">
              <svg class="w-6 h-6 text-primary mr-2 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
              </svg>
              <span class="text-gray-700">Access to study materials</span>
            </li>
            <li class="flex items-start">
              <svg class="w-6 h-6 text-primary mr-2 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
              </svg>
              <span class="text-gray-700">Book teacher meet ups</span>
            </li>
            <li class="flex items-start">
              <svg class="w-6 h-6 text-primary mr-2 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
              </svg>
              <span class="text-gray-700">Access to the School Timetable</span>
            </li>
          </ul>
        </div>
      </div>

    </div>
  </section>

  <section class="py-16 px-4 sm:px-6 lg:px-8">
    <div class="max-w-7xl mx-auto">
      <div class="grid md:grid-cols-2 gap-12 items-center">
        <div class="hidden-element" data-animate="slide-in-left">
          <h2 class="text-5xl sm:text-4xl font-bold text-gray-900 mb-6">
            Staying ahead of <br>global learner growth
          </h2>
          <p class="text-gray-600 mb-6">
            With our global platform, you can scale your education communication programs to reach learners worldwide. Our advanced analytics and insights help you stay ahead of trends and continuously improve your learning outcomes.
          </p>
          <p class="text-gray-600 mb-8">
            Join organizations that trust School Loft to deliver world-class education experiences that drive real business results.
          </p>
          <a class="bg-primary hover:bg-primary-dark text-white px-4 py-3 flex w-36 place-items-center text-center rounded-lg font-semibold transition-all hover:scale-105" href="onboarding.php">
            Get Started
          </a>
        </div>
        <div class="hidden-element" data-animate="slide-in-right">
          <img src="global/student.png" alt="Woman working on laptop" class="rounded-2xl h-3/4 shadow-2xl">
        </div>
      </div>
    </div>
  </section>

  <section class="py-16 px-4 sm:px-6 lg:px-8 bg-gray-50">
    <div class="max-w-7xl mx-auto">
      <h2 class="text-3xl sm:text-4xl font-bold text-gray-900 text-center mb-16 hidden-element" data-animate="fade-in-up">
        The sound of success
      </h2>

      <div class="grid md:grid-cols-3 gap-8 mb-12">
        <div class="bg-white p-6 rounded-xl shadow-lg hidden-element" data-animate="fade-in-up">
          <p class="text-gray-700 mb-6">
            "School Loft aims at transforming education in the emerging times of AI and technology. While other fields are shifting, education just take simple measures just for the case of '21st' "
          </p>
          <div class="flex items-center">
            <img src="global/student.png" alt="Jenny Molla" class="w-12 h-12 rounded-full mr-3">
            <div>
              <div class="font-semibold text-gray-900">Mukiibi Abbey J.</div>
              <div class="text-sm text-gray-600">Chief Executive, Amanda Inc.(Developers)</div>
            </div>
          </div>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-lg hidden-element" data-animate="fade-in-up">
          <p class="text-gray-700 mb-6">
            "School Loft strives to bring all the necessary features  for the growth of every entity in an education institution at a tap of a finger hence making learning better and more fruitfull"
          </p>
          <div class="flex items-center">
            <img src="global/student.png" alt="Jenny Molla" class="w-12 h-12 rounded-full mr-3">
            <div>
              <div class="font-semibold text-gray-900">Kisakye Ronnie</div>
              <div class="text-sm text-gray-600">Project Lead, School Loft</div>
            </div>
          </div>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-lg hidden-element" data-animate="fade-in-up">
          <p class="text-gray-700 mb-6">
            "We focus on delivering world-class experience to any person that registers for School Loft. And its from that experience, the organizations grow exponentially by harnessing the power of modern technology."
          </p>
          <div class="flex items-center">
            <img src="global/student.png" alt="Jenny Molla" class="w-12 h-12 rounded-full mr-3">
            <div>
              <div class="font-semibold text-gray-900">Kato Solomon</div>
              <div class="text-sm text-gray-600">Consumer Relations Manager</div>
            </div>
          </div>
        </div>

      </div>

      <div class="text-center">
        <button class="bg-primary hover:bg-primary-dark text-white px-4 py-3 rounded-lg font-semibold transition-all hover:scale-105 hidden-element" data-animate="fade-in-up" style="animation-delay: 0.6s;">
          See all stories
        </button>
      </div>
    </div>
  </section>


  <section class="py-16 px-4 sm:px-6 lg:px-8 bg-gray-50">
    <div class="max-w-7xl mx-auto">
      <h2 class="text-3xl sm:text-4xl font-bold text-gray-900 text-center mb-4 hidden-element" data-animate="fade-in-up">
        For every team and every need
      </h2>
      <p class="text-gray-600 text-center mb-12 hidden-element" data-animate="fade-in-up" style="animation-delay: 0.2s;">
        Comprehensive Communication solutions tailored to your organization's unique requirements.
      </p>

      <div class="grid md:grid-cols-3 gap-8 mb-12">
        <div class="bg-white rounded-xl overflow-hidden shadow-lg hover:shadow-2xl transition-shadow hidden-element" data-animate="fade-in-up">
          <img src="global/teachers.jpg" alt="Employee Communication" class="w-full h-48 object-cover">
          <div class="p-6">
            <h3 class="text-xl font-bold text-gray-900 mb-3">School Programs Management</h3>
            <p class="text-gray-600">
             Manage the institutional programs with our customisable and accessable timetable features. Updates are pushed automatically and fast.
            </p>
          </div>
        </div>

        <div class="bg-white rounded-xl overflow-hidden shadow-lg hover:shadow-2xl transition-shadow hidden-element" data-animate="fade-in-up" style="animation-delay: 0.2s;">
          <img src="global/teachers.jpg" alt="Employee Communication" class="w-full h-48 object-cover">
          <div class="p-6">
            <h3 class="text-xl font-bold text-gray-900 mb-3">Manage Easily</h3>
            <p class="text-gray-600">
              Don't take all stress! School Loft allows you to distribute duties amongst other support stuff like finance managers, DOS', Headteachers without risking your account
            </p>
          </div>
        </div>

        <div class="bg-white rounded-xl overflow-hidden shadow-lg hover:shadow-2xl transition-shadow hidden-element" data-animate="fade-in-up" style="animation-delay: 0.4s;">
          <img src="global/teachers.jpg" alt="Employee Communication" class="w-full h-48 object-cover">
          <div class="p-6">
            <p class="text-gray-600">
            <h3 class="text-xl font-bold text-gray-900 mb-3">See stuff before they happen</h3>
              With our AI powered analytics support, you can analyze, organize and predict the future of your organization from the screen.
            </p>
          </div>
        </div>
      </div>

      <div class="text-center">
        <a class="bg-primary hover:bg-primary-dark text-white px-4 py-3 rounded-lg font-semibold transition-all grid w-36 place-items-center hover:scale-105 hidden-element" data-animate="fade-in-up" style="animation-delay: 0.6s;" href="onboarding.php">
          Start
        </a>
      </div>
    </div>
  </section>

  <section class="py-16 px-4 sm:px-6 lg:px-8 relative overflow-hidden">
    <div class="absolute inset-0 bg-gradient-to-br from-purple-400 via-primary to-blue-500 opacity-90"></div>
    <div class="max-w-7xl mx-auto relative z-10">
      <div class="grid md:grid-cols-2 gap-12 items-center">
        <div class="text-white hidden-element" data-animate="slide-in-left">
          <h2 class="text-3xl sm:text-4xl font-bold mb-6">
            Create a More Agile and<br>Intelligent Organization
          </h2>
          <p class="text-white/90 mb-8">
            Transform your learning and development strategy with School Loft. Start building a smarter, more capable learning community today.
          </p>
          <a class="bg-white text-primary hover:bg-gray-100 px-4 py-3 rounded-lg font-semibold grid w-36 place-items-center transition-all hover:scale-105" href="onboarding.php">
            Get Started
          </a>
        </div>
        <div class="hidden-element" data-animate="slide-in-right">
          <img src="global/teachers.jpg" alt="Team collaboration" class="rounded-2xl shadow-2xl">
        </div>
      </div>
    </div>
  </section>

<?php include "footer.php";?>

  <script>
    // Mobile menu toggle
    const mobileMenuBtn = document.getElementById('mobile-menu-btn');
    const mobileMenu = document.getElementById('mobile-menu');

    mobileMenuBtn.addEventListener('click', () => {
      mobileMenu.classList.toggle('hidden');
    });

    // Smooth scroll for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
      anchor.addEventListener('click', function (e) {
        e.preventDefault();
        const target = document.querySelector(this.getAttribute('href'));
        if (target) {
          target.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
          });
          // Close mobile menu if open
          mobileMenu.classList.add('hidden');
        }
      });
    });

    // Intersection Observer for scroll animations
    const observerOptions = {
      threshold: 0.1,
      rootMargin: '0px 0px -50px 0px'
    };

    const observer = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          const animationType = entry.target.getAttribute('data-animate');
          entry.target.classList.remove('hidden-element');
          entry.target.classList.add(`animate-${animationType}`);
          observer.unobserve(entry.target);
        }
      });
    }, observerOptions);

    // Observe all elements with data-animate attribute
    document.querySelectorAll('[data-animate]').forEach(el => {
      observer.observe(el);
    });

    // Counter animation for stats
    function animateCounter(element, target, duration = 2000) {
      let start = 0;
      const increment = target / (duration / 16);
      
      const timer = setInterval(() => {
        start += increment;
        if (start >= target) {
          element.textContent = target.toLocaleString();
          clearInterval(timer);
        } else {
          element.textContent = Math.floor(start).toLocaleString();
        }
      }, 16);
    }

    // Trigger counter animations when hero section is visible
    const heroObserver = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          const studentCounter = document.getElementById('student-counter');
          const ratingCounter = document.getElementById('rating-counter');
          
          if (studentCounter) animateCounter(studentCounter, 12768);
          if (ratingCounter) animateCounter(ratingCounter, 108);
          
          heroObserver.unobserve(entry.target);
        }
      });
    }, { threshold: 0.3 });

    const heroSection = document.querySelector('section');
    if (heroSection) heroObserver.observe(heroSection);

    // Add scroll effect to header
    let lastScroll = 0;
    const header = document.querySelector('header');

    window.addEventListener('scroll', () => {
      const currentScroll = window.pageYOffset;
      
      if (currentScroll > 100) {
        header.classList.add('shadow-md');
      } else {
        header.classList.remove('shadow-md');
      }
      
      lastScroll = currentScroll;
    });

    // Button hover effects
    document.querySelectorAll('button').forEach(button => {
      button.addEventListener('mouseenter', function() {
        this.style.transform = 'translateY(-2px)';
      });
      
      button.addEventListener('mouseleave', function() {
        this.style.transform = 'translateY(0)';
      });
    });

    console.log('[v0] School Loft landing page loaded successfully');
  </script>
</body>
</html>
