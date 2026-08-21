<?php
require_once 'db.php';

// Get ID from URL (supports query param ?id=X)
$id = $_GET['id'] ?? null;

// Use path info if rewrite rules are active (e.g. itinerary.php/123)
if (!$id && isset($_SERVER['PATH_INFO'])) {
    $id = ltrim($_SERVER['PATH_INFO'], '/');
}

if (!$id) die("Itinerary not found.");

// Fetch Data
$stmt = $pdo->prepare("SELECT * FROM itineraries WHERE id = ?");
$stmt->execute([$id]);
$itin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$itin) die("Itinerary not found.");

$schedule = json_decode($itin['schedule_json'] ?? '[]', true);
$photos = json_decode($itin['photos_json'] ?? '[]', true);

$formattedDate = date('F j, Y', strtotime($itin['start_date']));
?>
<!doctype html>
<html lang="en" class="scroll-smooth">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Trip to <?php echo htmlspecialchars($itin['country']); ?> | Travel Time Africa</title>
    <script src="https://cdn.tailwindcss.com"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link
      href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600&display=swap"
      rel="stylesheet"
    />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />

    <style>
      body {
        font-family: "Inter", sans-serif;
        background: #fcf9f5;
        color: #1a1a1a;
        overflow-x: hidden;
      }

      h1, h2, h3, h4, h5 {
        font-family: "Cormorant Garamond", serif;
        letter-spacing: 2px;
      }

      .text-gold { color: #c5a059; }
      .bg-gold { background-color: #c5a059; }
      .border-gold { border-color: #c5a059; }
      
      .text-earth { color: #3e2723; }
      .bg-earth { background-color: #3e2723; }

      /* Carousel Hero */
      .hero-slider {
        position: absolute;
        top: 0; left: 0; width: 100%; height: 100%;
        z-index: 0;
      }
      .hero-slide {
        position: absolute;
        top: 0; left: 0; width: 100%; height: 100%;
        background-size: cover;
        background-position: center;
        opacity: 0;
        transition: opacity 1.5s ease-in-out, transform 8s linear;
        transform: scale(1.05);
      }
      .hero-slide.active {
        opacity: 1;
        transform: scale(1);
      }
      .hero-overlay {
        background: linear-gradient(to bottom, rgba(17, 17, 17, 0.4), rgba(17, 17, 17, 0.8));
        position: absolute;
        top: 0; left: 0; width: 100%; height: 100%;
        z-index: 1;
      }

      /* African Pattern Overlay */
      .african-pattern {
        position: relative;
      }
      .african-pattern::before {
        content: "";
        position: absolute;
        top: 0; left: 0; width: 100%; height: 100%;
        background-image: radial-gradient(#c5a059 1px, transparent 1px);
        background-size: 30px 30px;
        opacity: 0.15;
        z-index: 0;
        pointer-events: none;
      }

      .card-shadow {
        box-shadow: 0 15px 40px rgba(62, 39, 35, 0.08);
      }

      .animate-fade {
        animation: fadeUp 1s ease forwards;
        opacity: 0;
      }

      @keyframes fadeUp {
        from { opacity: 0; transform: translateY(30px); }
        to { opacity: 1; transform: translateY(0); }
      }

      .btn-main {
        background: #c5a059;
        color: #fff;
        padding: 16px 32px;
        text-transform: uppercase;
        letter-spacing: 3px;
        font-size: 12px;
        transition: 0.4s;
        border: 1px solid #c5a059;
      }

      .btn-main:hover {
        background: #111;
        border-color: #111;
        color: #c5a059;
      }

      .btn-outline {
        border: 1px solid #fff;
        color: #fff;
        padding: 16px 32px;
        text-transform: uppercase;
        letter-spacing: 3px;
        font-size: 12px;
        transition: 0.4s;
        backdrop-filter: blur(5px);
      }

      .btn-outline:hover {
        background: #fff;
        color: #111;
      }

      .timeline-line {
        position: absolute;
        left: 20px;
        top: 0;
        width: 1px;
        height: 100%;
        background: rgba(197, 160, 89, 0.5);
      }

      /* Gallery Hover */
      .gallery-item {
        overflow: hidden;
        position: relative;
      }
      .gallery-item img {
        transition: transform 0.6s ease;
      }
      .gallery-item:hover img {
        transform: scale(1.08);
      }
      .gallery-overlay {
        background: rgba(62, 39, 35, 0.6);
        opacity: 0;
        transition: 0.4s;
      }
      .gallery-item:hover .gallery-overlay {
        opacity: 1;
      }

      /* Reviews Slider */
      .review-slide {
        display: none;
        animation: fadeUp 0.6s ease;
      }
      .review-slide.active {
        display: block;
      }
    </style>

        <style>
        @media print {
            .no-print { display: none !important; }
            /* Force white background and black text for printing */
            body { background: white !important; color: black !important; background-image: none !important; }
            .print-invert { background: white !important; border: 1px solid #e5e7eb !important; color: black !important; }
            .print-text-dark { color: #111 !important; }
            h1, h2, h3, h4, p, span, div { color: black !important; }
        }
        
        /* Smooth fade for the background texture */
        .bg-african-texture {
            background-attachment: fixed;
        }
    </style>
  </head>

  <body>
    <!-- HERO -->
    <section class="relative pb-12 min-h-[80vh] flex items-center justify-center overflow-hidden">
      <!-- Background Carousel -->
      <div class="hero-slider" id="hero-slider">
        <!-- Slide 1 -->
        <div class="hero-slide active" style="background-image: url('../<?php echo htmlspecialchars($photos[0]); ?>');"></div>

         <?php
                  function isYouTubeLink($url) {
     $pattern = '~^(?:https?://)?(?:m\.|www\.)?(?:youtu\.be/|youtube\.com/(?:embed/|v/|watch\?v=|watch\?.+&v=|shorts/))((\w|-){11})(?:\S+)?$~';
    return (bool) preg_match($pattern, $url);
} 
           for($i = 1; $i < min(3, count($photos)); $i++): 
    $ffileName = $photos[$i];
    $fextension = strtolower(pathinfo($ffileName, PATHINFO_EXTENSION));
    $ffilePath = "../" . htmlspecialchars($ffileName);
?>
<?php if(!isYoutubeLink($ffileName)): ?>
          <div class="hero-slide" style="background-image: url(' <?php echo $ffilePath; ?>');"></div>
     
          <?php endif; ?> 
          <?php endfor; ?> 
   </div>
      
      <div class="hero-overlay"></div>

      <div class="relative z-10 max-w-6xl mx-auto px-6 text-center text-white mt-16">
      

        <p class="uppercase tracking-[10px] text-xs mb-6 text-gold animate-fade" style="animation-delay: 0.2s;">
          <?php echo htmlspecialchars($itin['country']); ?>
        </p>

        <h1 class="text-6xl md:text-8xl  leading-none mb-8 animate-fade" style="animation-delay: 0.4s;">
          <?php echo htmlspecialchars($itin['client_name']); ?> <br />
          <span class="font-bold italic text-gold"></span>
        </h1>

        <div class="w-20 h-[1px] bg-gold mx-auto mb-8 animate-fade" style="animation-delay: 0.6s;"></div>

     
        <div class="flex no-print flex-wrap justify-center gap-6 animate-fade" style="animation-delay: 1s;">
          <button class="btn-main" onclick="location.href = 'https://traveltimeafrica.com/plan-trip/'">Secure Your Journey</button>
          <button onclick="window.print()" class="btn-outline">Download Itinerary</button>
        </div>
      </div>
    </section>

    <!-- TRIP DETAILS BAR -->
    <div class="relative z-20 max-w-5xl mx-auto px-6 -mt-12 animate-fade" style="animation-delay: 1.2s;">
      <div class="bg-earth text-white py-8 px-10 card-shadow flex flex-col md:flex-row justify-between items-center text-center md:text-left gap-6 border-b-4 border-gold">
        <div class="flex-1">
          <p class="uppercase tracking-[3px] text-xs text-gold mb-2 opacity-80"><i class="fa-regular fa-calendar-alt mr-2"></i>Date</p>
          <h4 class="text-xl"> <?php echo $formattedDate; ?></h4>
        </div>
        <div class="hidden md:block w-[1px] h-12 bg-white/20"></div>
        <div class="flex-1 md:text-center">
          <p class="uppercase tracking-[3px] text-xs text-gold mb-2 opacity-80"><i class="fa-regular fa-clock mr-2"></i>Duration</p>
          <h4 class="text-xl"> <?php echo $itin['duration']; ?> Days</h4>
        </div>
        <div class="hidden md:block w-[1px] h-12 bg-white/20"></div>
        <div class="flex-1 md:text-right">
          <p class="uppercase tracking-[3px] text-xs text-gold mb-2 opacity-80"><i class="fa-solid fa-user-group mr-2"></i>Guests</p>
          <h4 class="text-xl"> <?php echo $itin['guests']; ?> Guests</h4>
        </div>
      </div>
    </div>

    <!-- INTRO -->
    <section class="african-pattern py-32 bg-[#fcf9f5]">
      <div class="relative z-10 max-w-7xl mx-auto px-6">
        <div class="grid lg:grid-cols-2 gap-20 items-center">
          <div class="relative">
            <img
              src="../<?php echo htmlspecialchars($photos[0]); ?>"
              class="w-full h-[600px] object-cover card-shadow rounded-sm"
              alt="Luxury Ghanaian Experience"
            />
            <div class="absolute -bottom-12 -right-12 w-72 h-72 hidden md:block">
              <img
                src="../<?php echo htmlspecialchars($photos[1]); ?>"
                class="w-full h-full object-cover border-[12px] border-[#fcf9f5] card-shadow rounded-sm"
                alt="Detail"
              />
            </div>
          </div>

          <div>
            <p class="uppercase tracking-[6px] text-xs text-gold mb-4 font-semibold">
              <?php echo htmlspecialchars($itin['occupancy']); ?> Occupancy
            </p>

            <h2 class="text-5xl md:text-6xl mb-8 leading-tight text-earth">
              Overview
            </h2>

            <div class="w-16 h-[2px] bg-gold mb-8"></div>

            <p class="text-lg leading-loose text-gray-600 mb-10 font-light">
              Welcome to your personalized travel plan. This itinerary has been carefully curated to ensure you experience the absolute best of <?php echo htmlspecialchars($itin['country']); ?> in comfort and style.
            </p>

            <div class="grid grid-cols-2 gap-6">
 

              <div class="bg-earth text-white p-8 card-shadow border-l-4 border-gold">
                <p class="uppercase text-[10px] font-bold tracking-[3px] text-gold mb-2">Single Occupancy</p>
                <h3 class="text-3xl"><?php echo htmlspecialchars($itin['currency']); ?><?php echo htmlspecialchars($itin['budget']); ?></h3>
              </div>
              <div class="bg-earth text-white p-8 card-shadow border-l-4 border-gold">
                <p class="uppercase text-[10px] font-bold tracking-[3px] text-gold mb-2">Double Occupancy</p>
                <h3 class="text-3xl"><?php echo htmlspecialchars($itin['currency']); ?><?php echo htmlspecialchars($itin['budget_d']); ?></h3>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
 
    <!-- IMMERSIVE GALLERY -->
    <section class="py-24 bg-[#fcf9f5]">
      <div class="max-w-7xl mx-auto px-6">
        <div class="text-center mb-16">
          <p class="uppercase tracking-[5px] text-gold text-xs font-bold mb-4">Visual Journey</p>
          <h2 class="text-5xl text-earth">Moments in Time</h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 auto-rows-[250px]">
           <?php
           $yt = false;
    
           for($i = 0; $i < min(20, count($photos)); $i++): 
    $fileName = $photos[$i];
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $filePath = "../" . htmlspecialchars($fileName);
?>
<?php if(!isYoutubeLink($fileName)): ?>
          <div class="gallery-item rounded-sm card-shadow">
            <img src="<?php echo $filePath; ?>" class="w-full h-full object-cover" />
          </div>
          <?php else:
          $yt = $fileName;
          ?>

          <?php endif; ?> 
          <?php endfor; ?> 
          
        </div>
        <?php if($yt):?>
        <p class="mt-4 text-center">
            <i class="fa-brands fa-youtube text-gold mr-2"></i>
            <a href="<?php echo $yt; ?>" class="text-gold underline hover:text-gold-dark">Watch Video on Youtube</a>
        </p>
        <?php endif;?>
      </div>
    </section>

    <!-- DAILY SCHEDULE -->
    <section class="african-pattern py-32 bg-white">
      <div class="relative z-10 max-w-5xl mx-auto px-6">
        <div class="text-center mb-24">
          <p class="uppercase tracking-[5px] text-gold text-xs font-bold mb-4">Day By Day</p>
          <h2 class="text-5xl md:text-6xl text-earth">The Itinerary</h2>
        </div>

<?php
// 1. Your JSON Data
 
// 2. Decode JSON to a PHP Array
$itinerary = $schedule;
?>

<div class="relative pl-12 md:pl-20">
    <div class="timeline-line"></div>

    <?php 
    $totalDays = count($itinerary);
    
    // 3. Loop through each day
    foreach ($itinerary as $index => $dayData): 
        $dayNum = $dayData['day'];
        $fullTitle = $dayData['title'];
        $description = $dayData['desc'];

        // Determine if it is an Odd or Even Day for styling
        $isOdd = ($dayNum % 2 !== 0);
        
        // Check if it's the last item (to remove the bottom margin)
        $isLast = ($index === $totalDays - 1);

        // Assign CSS Classes dynamically based on Odd/Even
        $wrapperClass = "relative animate-fade " . ($isLast ? "" : "mb-16");
        $circleClass = $isOdd ? "bg-earth text-gold" : "bg-gold text-earth";
        $cardClass = $isOdd ? "bg-[#fcf9f5] p-8 md:p-12 card-shadow rounded-sm border-t-2 border-gold" : "bg-earth text-white p-8 md:p-12 card-shadow rounded-sm";
        $titleClass = $isOdd ? "text-3xl md:text-4xl mb-6 text-earth" : "text-3xl md:text-4xl mb-6";
        $listTextClass = $isOdd ? "text-gray-600" : "text-gray-300";

        // Extract Location (e.g., "Accra") for the subtitle using Regex
        preg_match('/\((.*?)\)/', $fullTitle, $matches);
        $subtitle = isset($matches[1]) ? trim($matches[1]) : 'TOUR ITINERARY';
        
        // Clean Title: Remove the bracketed location for the main H3 tag
        $cleanTitle = preg_replace('/\s*\(.*?\)\s*/', '', $fullTitle);

        // Parse Description string into an array of individual lines
        $descLines = preg_split('/\r\n|\r|\n/', $description);
    ?>
    
    <!-- DAY <?= $dayNum ?> -->
    <div class="<?= $wrapperClass ?>">
        <div class="absolute left-[-48px] md:left-[-80px] top-4 w-12 h-12 rounded-full <?= $circleClass ?> flex items-center justify-center font-serif text-xl border-4 border-white shadow-md z-10">
            <?= $dayNum ?>
        </div>
        
        <div class="<?= $cardClass ?>">
            <p class="uppercase tracking-[4px] text-[10px] font-bold text-gold mb-3"><?= htmlspecialchars($subtitle) ?></p>
            <h3 class="<?= $titleClass ?>"><?= htmlspecialchars($cleanTitle) ?></h3>
            
            <ul class="space-y-4 <?= $listTextClass ?> font-light leading-relaxed">
                <?php 
                // Iterate through the description lines
                foreach ($descLines as $line):
                    $line = trim($line);
                    
                    // Skip blank lines
                    if (empty($line)) continue; 

                    // Remove bullet point characters and leading spaces safely
                    $lineText = preg_replace('/^•\s*/u', '', $line);

                    // Bold lines containing "Overnight"
                    if (stripos($lineText, 'Overnight') !== false) {
                        $lineText = preg_replace('/(Overnight.*)/i', '<strong>$1</strong>', $lineText);
                    }
                ?>
                <li class="flex items-start">
                    <!-- Note: Used a generic map marker icon since data doesn't map to specific icons easily -->
                    <i class="fa-solid fa-location-dot text-gold mt-1 mr-4"></i> 
                    <span><?= $lineText ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    
    <?php endforeach; ?>
</div>
      </div>
    </section>

    <!-- INCLUSIONS -->
    <section class="py-32 bg-[#fcf9f5]">
      <div class="max-w-6xl mx-auto px-6">
        <div class="grid lg:grid-cols-2 gap-8">
          <div class="bg-white p-12 md:p-16 card-shadow rounded-sm border-b-4 border-gold">
            <div class="w-12 h-12 bg-gold/10 rounded-full flex items-center justify-center mb-6">
              <i class="fa-solid fa-check text-gold text-xl"></i>
            </div>
            <p class="uppercase tracking-[5px] text-[10px] font-bold text-gray-400 mb-2">The Package</p>
            <h2 class="text-4xl mb-10 text-earth">Included</h2>
            <ul class="space-y-5 text-gray-600 font-light">
                <?php
                 $items = preg_split('/\r\n|\r|\n/',$itin['inclusions']);
                  foreach($items as $item):
                 ?>
                 <li class="flex items-center"><i class="fa-solid fa-circle-check text-gold mr-4 text-sm"></i> <?php echo htmlspecialchars($item); ?></li>
                  <?php endforeach; ?>
             </ul>
          </div>

          <div class="bg-earth text-white p-12 md:p-16 card-shadow rounded-sm border-b-4 border-red-900/50">
            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center mb-6">
              <i class="fa-solid fa-xmark text-white/50 text-xl"></i>
            </div>
            <p class="uppercase tracking-[5px] text-[10px] font-bold text-gold mb-2">Guest Responsibility</p>
            <h2 class="text-4xl mb-10">Excluded</h2>
            <ul class="space-y-5 text-gray-300 font-light">
              <?php
                 $items = preg_split('/\r\n|\r|\n/',$itin['exclusions']);
                  foreach($items as $item):
                 ?>
                 <li class="flex items-center"><i class="fa-solid fa-circle-xmark text-white/30 mr-4 text-sm"></i> <?php echo htmlspecialchars($item); ?></li>
                  <?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>
    </section>

    
    <!-- TERMS & CONDITIONS -->
    <section class="african-pattern py-32 bg-[#fcf9f5] border-t border-gray-100">
      <div class="relative z-10 max-w-5xl mx-auto px-6">
        <div class="text-center mb-20">
          <p class="uppercase tracking-[5px] text-gold text-xs font-bold mb-4">
            Important Information
          </p>
          <h2 class="text-5xl md:text-6xl text-earth">Terms & Conditions</h2>
          <div class="w-16 h-[1px] bg-gold mx-auto mt-6"></div>
        </div>

        <div class="bg-white p-10 md:p-16 card-shadow rounded-sm border-t-4 border-gold">
          <div class="  text-gray-600 font-light leading-loose whitespace-pre-wrap columns-1 md:columns-2 gap-12">
              <?php 
                function formatText($text) {
    // Escaping logic would go here if needed (e.g., htmlspecialchars)
    $escaped = $text; 

    $result = "";
    $length = strlen($escaped);
    $i = 0;

    while ($i < $length) {
        // Check for "b(" pattern
        if ($i + 1 < $length && $escaped[$i] === "b" && $escaped[$i + 1] === "(") {
            $parenCount = 1;
            $j = $i + 2;

            // Look for the matching closing parenthesis
            while ($j < $length && $parenCount > 0) {
                if ($escaped[$j] === "(") {
                    $parenCount++;
                } elseif ($escaped[$j] === ")") {
                    $parenCount--;
                }
                $j++;
            }

            if ($parenCount === 0) {
                // Found matching closing parenthesis
                // Extract content (everything between b( and ))
                $content = substr($escaped, $i + 2, $j - $i - 3);
                $result .= "<b>" . $content . "</b>";
                $i = $j;
            } else {
                // No matching closing parenthesis found
                $result .= $escaped[$i];
                $i++;
            }
        } else {
            $result .= $escaped[$i];
            $i++;
        }
    }

    return $result;
}
                echo formatText(htmlspecialchars($itin['terms_content']));
                
                ?>

          </div>

          <!-- Bottom Note -->
          <div class="mt-12 pt-8 border-t border-gray-100 text-center">
            <p class="text-xs text-gray-400 italic">
              By securing your deposit with Travel Time Africa, you acknowledge and agree to the comprehensive terms detailed above.
            </p>
          </div>
        </div>
      </div>
    </section>

    <!-- FOOTER -->
    <footer class="bg-[#000] text-white pt-24 pb-10 border-t-8 border-gold">
      <div class="max-w-7xl mx-auto px-6">
        <div class="grid md:grid-cols-2 gap-12 mb-16">
          <div class="md:col-span-1">
            <img src="https://traveltimeafrica.com/wp-content/uploads/2022/07/Travel-Time-Africa-Logo-e1764879383705.png" class="w-32 rounded mb-6 " alt="Logo" />
            <p class="text-gray-400 font-light leading-relaxed mb-6">
              Luxury African travel experiences crafted with culture, unmatched elegance, and undeniable authenticity.
            </p>
            <div class="flex gap-4">
              <a href="https://instagram.com/traveltimeafrica_" class="w-10 h-10 rounded-full bg-white/10 flex items-center justify-center hover:bg-gold transition"><i class="fa-brands fa-instagram"></i></a>
              <a href="https://facebook.com/traveltimeafrica.gh" class="w-10 h-10 rounded-full bg-white/10 flex items-center justify-center hover:bg-gold transition"><i class="fa-brands fa-facebook-f"></i></a>
              <a href="https://youtube.com/@traveltimeafrica" class="w-10 h-10 rounded-full bg-white/10 flex items-center justify-center hover:bg-gold transition"><i class="fa-brands fa-youtube"></i></a>
            </div>
          </div>

          <div>
            <h4 class="uppercase tracking-[4px] text-[10px] font-bold mb-6 text-gold">Reach Us</h4>
            <ul class="space-y-4 text-gray-400 font-light text-sm">
              <li class="hover:text-white transition cursor-pointer"><i class="fa-regular fa-envelope mr-3 text-gold"></i> travel@traveltimeafrica.com</li>
              <li class="hover:text-white transition cursor-pointer"><i class="fa-solid fa-phone mr-3 text-gold"></i> +233 533 577 345</li>
              <li class="hover:text-white transition cursor-pointer"><i class="fa-solid fa-globe mr-3 text-gold"></i> https://www.traveltimeafrica.com</li>
            </ul>
          </div>

        </div>

        <div class="border-t border-white/10 pt-8 flex flex-col md:flex-row justify-between items-center text-gray-500 text-xs font-light tracking-wide">
          <p>© 2026 Travel Time Africa. All Rights Reserved.</p>
          <p class="mt-2 md:mt-0">Designed for Unforgettable Experiences.</p>
        </div>
      </div>
    </footer>

    <!-- INTERACTIVITY SCRIPTS -->
    <script>
      // 1. Hero Image Carousel Logic
      const slides = document.querySelectorAll('.hero-slide');
      let currentSlide = 0;
      
      function nextHeroSlide() {
        slides[currentSlide].classList.remove('active');
        currentSlide = (currentSlide + 1) % slides.length;
        slides[currentSlide].classList.add('active');
      }
      // Change slide every 6 seconds
      setInterval(nextHeroSlide, 6000);


    
  </script>
  </body>
</html>