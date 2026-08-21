<?php
require("config.php");

    function generateUniquePln($conn) {
        do {
            $prefix = 'PLN';
            $random = str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT);
            $pln = $prefix. $random;

            $stmt = $conn->prepare("SELECT id FROM plans WHERE pln = :pln");
            $stmt->bindValue(':pln', $pln, SQLITE3_TEXT);
            $result = $stmt->execute();
        } while ($result->fetchArray(SQLITE3_ASSOC));

        return $pln;
    }
    
     $pln = generateUniquePln($conn);
     
     if($_SERVER["REQUEST_METHOD"] == "POST"){
       $stmt = $conn->prepare("INSERT INTO plans (pln, payment, custom, students, teachers, supports, gbs) VALUES (:pln, :payment, :custom, :students, :teachers, :supports, :gbs)");
            $stmt->bindValue(':pln', $_POST["pln"], SQLITE3_TEXT);
            $stmt->bindValue(':payment', $_POST["payment"], SQLITE3_TEXT);
            $stmt->bindValue(':custom', $_POST["custom"], SQLITE3_TEXT);
            $stmt->bindValue(':students', $_POST["students"], SQLITE3_INTEGER);
            $stmt->bindValue(':teachers', $_POST["teachers"], SQLITE3_INTEGER);
            $stmt->bindValue(':supports', $_POST["supports"], SQLITE3_INTEGER);
            $stmt->bindValue(':gbs', $_POST["gbs"], SQLITE3_INTEGER);
            $result = $stmt->execute();
            
            $message = $_POST["pln"];
     }
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Pricing (School Loft) - Smart, Seamless, Powerful Communication Platform</title>
 
<link rel="icon" type="image/png" sizes="32x32" href="global/logo32.png">
 
<link rel="stylesheet" href="remixicon.css">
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


  <section class="py-20 px-4 sm:px-6 lg:px-8 bg-gray-50">
    <div class="max-w-7xl flex gap-4 mx-auto">
      <div class=" ">
        <h2 class="text-3xl sm:text-4xl font-bold text-gray-900 mb-4 hidden-element" data-animate="fade-in-up">
          We understand no size fits all
        </h2>
        <p class="text-gray-600 max-w-2xl mx-auto hidden-element" data-animate="fade-in-up" style="animation-delay: 0.2s;">
          Craft your own pricing plan and let us negotiate a price with you.
        </p>
      </div>
      <div class="md:flex gap-4 md:justify-center">

<?php if(isset($message)):?>
      <div class="grid gap-6 items-center rounded-2xl bg-white shadow-2xl pb-12 shadow overflow-hidden mb-6">
        <div class="hidden-element bg-teal-500 w-full h-6" data-animate="slide-in-left">
        </div>
        <p class="text-gray-500 text-center">This is your plan location number</p>
        <h2 class="font-bold text-5xl text-center"><?php echo $message;?></h2>
        <p class="text-gray-500 text-center">Copy it to make the ordering faster.<br/><br/>
        <a class="underline text-teal-500" href="view_plan.php?pln=<?php echo $message;?>">View Plan Receipt</a>
        </p>
        </div>
<?php endif;?>
<?php if(!isset($message)):?>
      <div class="grid gap-6 items-center rounded-2xl bg-white shadow-2xl shadow overflow-hidden mb-6">
        <div class="hidden-element bg-teal-500 w-full h-6" data-animate="slide-in-left">
        </div>
        <form method="POST" class="hidden-element p-2" data-animate="slide-in-right">
          <h3 class="text-3xl font-bold text-center text-teal-900 mb-4">$***<sup class="text-sm">/month</sup></h3>
          <ul class="space-y-3 *:border-t border-gray-300 *:py-2 px-1">
            <input name="pln" type="hidden" value="<?php echo $pln;?>">
            <li class="flex gap-2 items-center">
              <input type="number" name="students" class="w-20 p-1.5 rounded outline-0 border-2 border-teal-400 ">
              <span class="text-lg text-gray-700">Students</span>
            </li>
            <li class="flex gap-2 items-center">
              <input type="number" name="teachers" class="w-20 p-1.5 rounded outline-0 border-2 border-teal-400 ">
              <span class="text-lg text-gray-700">Teachers</span>
            </li> 
            <li class="flex gap-2 items-center">
              <input type="number" name="supports" class="w-20 p-1.5 rounded outline-0 border-2 border-teal-400 ">
              <span class="text-lg text-gray-700">Support Admins</span>
            </li>
            <li class="flex gap-2 items-center">
              <select type="number" name="payment" class="w-auto bg-white py-1.5 rounded outline-0 border-2 border-teal-400 ">
                <option value="monthly">Monthly</option>
                <option value="termly">Termly (4 months)</option>
                <option value="yearly">Yearly</option>
              </select>
              <span class="text-lg text-gray-700">Payment period</span>
            </li>
         
            <li class="space-y-1 text-gray-700">
              <i class="ri-information-fill"></i>
              <span>Write the number of resources you will need in the text spaces above.</span>
            </li>
          
          </ul>
          
                    <button class="mt-4 bg-teal-600 hover:bg-primary-dark text-white px-6 py-2 rounded-lg transition-colors w-full" type="submit">Start the journey</button>
        </form>
      </div>
<?php endif;?>
   
</div>
    </div>
    <a href="demo.php" class="underline text-teal-600 w-screen block mt-12 text-center">Still lost? View Demo</a>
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
      rootMargin: '0px 0px -30px 0px'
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
