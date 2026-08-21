<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>App Demo Player</title>
  <script src="tw.js"></script>
</head>
<body class="min-h-screen flex items-center justify-center p-4">
  <div class="w-full ">
    <div class="bg-white md:grid md:grid-cols-4 fixed inset-0 overflow-hidden">
      <!-- Video Selection -->
      <div class="p-6 md:col-span-1 border-b border-gray-100">
        <h1 class="text-2xl font-bold text-gray-900 mb-4">App Demo</h1>
        <div class="flex md:flex-col gap-3">
          <button 
            class="demo-btn flex-1 px-2 py-4 rounded-xl font-semibold transition-all"
            data-video="short">
            Short (Quick feature walkthrough)
            <span class="block text-sm font-normal mt-1">10 min</span>
          </button>
          <button 
            class="demo-btn flex-1 px-2 py-4 rounded-xl font-semibold transition-all"
            data-video="medium">
            Medium (Explanation of the features)
            <span class="block text-sm font-normal mt-1">30 min</span>
          </button>
          <button 
            class="demo-btn flex-1 px-6 py-4 rounded-xl font-semibold transition-all"
            data-video="long">
            Long (Complete Tutorial)
            <span class="block text-sm font-normal mt-1">60 min</span>
          </button>
        </div>
      </div>

      <!-- Video Player -->
      <div class="aspect-video md:col-span-3 bg-black">
        <iframe 
          id="youtube-player"
          width="100%" 
          height="100%" 
          src="https://www.youtube.com/embed/dQw4w9WgXcQ" 
          frameborder="0" 
          allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" 
          allowfullscreen>
        </iframe>
      </div>
    </div>
  </div>

  <script>
    const videos = {
      short: 'dQw4w9WgXcQ',   // Replace with actual YouTube ID
      medium: 'jNQXAC9IVRw',  // Replace with actual YouTube ID
      long: '9bZkp7q19f0'     // Replace with actual YouTube ID
    };

    const iframe = document.getElementById('youtube-player');

    function loadVideo(videoKey) {
      iframe.src = `https://www.youtube.com/embed/${videos[videoKey]}`;

      document.querySelectorAll('.demo-btn').forEach(btn => {
        if (btn.dataset.video === videoKey) {
          btn.classList.add('bg-teal-600', 'text-white', 'shadow-lg', 'scale-105');
          btn.classList.remove('bg-gray-100', 'text-gray-700', 'hover:bg-gray-200');
        } else {
          btn.classList.remove('bg-teal-600', 'text-white', 'shadow-lg', 'scale-105');
          btn.classList.add('bg-gray-100', 'text-gray-700', 'hover:bg-gray-200');
        }
      });
    }

    document.querySelectorAll('.demo-btn').forEach(btn => {
      btn.addEventListener('click', () => loadVideo(btn.dataset.video));
    });

    loadVideo('short');
  </script>
</body>
</html>