<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>School Loft - Smart, Seamless, Powerful Communication Platform</title>
 
<link rel="icon" type="image/png" sizes="32x32" href="../global/logo32.png">
 
<link rel="icon" type="image/png" sizes="16x16" href="../hero32.png">
<script src="../tw.js"></script>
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
<body class="font-sans p-2 md:px-20 antialiased">
  
  <header class="fixed top-0 left-0 right-0 bg-white/95 backdrop-blur-sm z-50 shadow-sm">
    <nav class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="flex justify-between items-center h-16">
        <div class="flex items-center space-x-2">
          <div >
            <img src="../global/logo.svg" class="w-9 h-9">
          </div>
          <span class="text-xl font-bold text-gray-900">School Loft Blog</span>
        </div>

        <div class="hidden md:flex items-center space-x-8">
          <a href="../platform.php" class="text-gray-700 hover:text-primary transition-colors">Platform</a>
          <a href="../pricing.php" class="text-gray-700 hover:text-primary transition-colors">Pricing</a>
          <a href="https://amandatechnologies.com" class="text-gray-700 hover:text-primary transition-colors">Company</a>
          <a href="../onboarding.php" class="text-gray-700 hover:text-primary transition-colors py-2">Login</a>
          <button onclick="window.location.href = '../onboarding.php'" class="bg-primary hover:bg-primary-dark text-white px-6 py-2 rounded-lg transition-colors">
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
          <a href="../platform.php" class="text-gray-700 hover:text-primary transition-colors py-2">Platform</a>
          <a href="../pricing.php" class="text-gray-700 hover:text-primary transition-colors py-2">Pricing</a>
          <a href="https://amandatechnologies.com" class="text-gray-700 hover:text-primary transition-colors py-2">Company</a>
          <a href="../onboarding.php" class="text-gray-700 hover:text-primary transition-colors py-2">Login</a>
          <button onclick="window.location.href = '../onboarding.php'" class="bg-primary hover:bg-primary-dark text-white px-6 py-2 rounded-lg transition-colors w-full">
            Register Free
          </button>
        </div>
      </div>
    </nav>
  </header>
  
  <main class="h-[75vh] mt-14 w-full  relative rounded-xl overflow-hidden">
    <img src="/global/teachers.jpg" class="w-full h-full absolute object-cover inset-0 -z-1">
    <div class="absolute bottom-0 left-0 h-[60vh] flex flex-col justify-end text-white bg-gradient-to-t z-1 p-3 from-black to-transparent w-full">
      <h2 class="font-extrabold text-white text-2xl ">Random Blog Post Title For testing</h2>
      <p class="text-slate-100 text-sm line-clamp-2">This is a sample description for this blog oost.....</p>
      <button class="rounded bg-teal-600 text-white py-2 w-32 px-4">Read More</button>
    </div>
  </main>
      <h2 class="font-extrabold mt-5 mb-2 text-2xl ">All Blog Posts</h2>
      <section class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <div class="flex flex-col rounded-lg overflow-hidden shadow-xl justify-between">
          <img src="/global/teachers.jpg" class="w-full aspect-video">
         <div class="p-2.5">
             <h2 class="font-extrabold text-xl ">Random Blog Post Title For testing</h2>
               <p class="text-gray-500 text-sm line-clamp-2">This is a sample description for this blog oost.....</p>
               <button class="rounded bg-teal-600 text-white text-sm py-1.5 w-28">Read More</button>
         </div>
        </div>
        <div class="flex flex-col rounded-lg overflow-hidden shadow-xl justify-between">
          <img src="/global/teachers.jpg" class="w-full aspect-video">
         <div class="p-2.5">
             <h2 class="font-extrabold text-xl ">Random Blog Post Title For testing</h2>
               <p class="text-gray-500 text-sm line-clamp-2">This is a sample description for this blog oost.....</p>
               <button class="rounded bg-teal-600 text-white text-sm py-1.5 w-28">Read More</button>
         </div>
        </div>
        <div class="flex flex-col rounded-lg overflow-hidden shadow-xl justify-between">
          <img src="/global/teachers.jpg" class="w-full aspect-video">
         <div class="p-2.5">
             <h2 class="font-extrabold text-xl ">Random Blog Post Title For testing</h2>
               <p class="text-gray-500 text-sm line-clamp-2">This is a sample description for this blog oost.....</p>
               <button class="rounded bg-teal-600 text-white text-sm py-1.5 w-28">Read More</button>
         </div>
        </div>
        <div class="flex flex-col rounded-lg overflow-hidden shadow-xl justify-between">
          <img src="/global/teachers.jpg" class="w-full aspect-video">
         <div class="p-2.5">
             <h2 class="font-extrabold text-xl ">Random Blog Post Title For testing</h2>
               <p class="text-gray-500 text-sm line-clamp-2">This is a sample description for this blog oost.....</p>
               <button class="rounded bg-teal-600 text-white text-sm py-1.5 w-28">Read More</button>
         </div>
        </div>
        <div class="flex flex-col rounded-lg overflow-hidden shadow-xl justify-between">
          <img src="/global/teachers.jpg" class="w-full aspect-video">
         <div class="p-2.5">
             <h2 class="font-extrabold text-xl ">Random Blog Post Title For testing</h2>
               <p class="text-gray-500 text-sm line-clamp-2">This is a sample description for this blog oost.....</p>
               <button class="rounded bg-teal-600 text-white text-sm py-1.5 w-28">Read More</button>
         </div>
        </div>
        <div class="flex flex-col rounded-lg overflow-hidden shadow-xl justify-between">
          <img src="/global/teachers.jpg" class="w-full aspect-video">
         <div class="p-2.5">
             <h2 class="font-extrabold text-xl ">Random Blog Post Title For testing</h2>
               <p class="text-gray-500 text-sm line-clamp-2">This is a sample description for this blog oost.....</p>
               <button class="rounded bg-teal-600 text-white text-sm py-1.5 w-28">Read More</button>
         </div>
        </div>
      </section>
  
  
<?php include "../footer.php";?>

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
