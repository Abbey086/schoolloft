<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>School Loft - Communication</title>
  
  <link rel="icon" type="image/png" sizes="32x32" href="../global/logo32.png">
  <link rel="stylesheet" href="../remixicon.css">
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
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>
    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        
        <!-- Header Section -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Send</span> Messages
                </h2>
                <p class="text-sm text-gray-500 mt-1">Bulk send messages to employees, parents via email or sms.</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button type="button" onclick="buyCredits()" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-coins-fill text-lg"></i> Buy Credits
                </button>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <nav class="bg-gray-100 rounded flex border border-gray-300 w-auto mb-6 text-sm">
            <a href="communicate.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Overview</a>
            <a href="email.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Email</a>
            <a href="sms.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">SMS</a>
                   </nav>

        <div class="flex gap-3 py-3 my-3">
            <h2 class="font-bold text-6xl text-gray-400">Balances:</h2>
    <h2 class="font-bold text-6xl text-gray-400"><span class="text-primary opacity-100">1393</span>sms's</h2>
    <h2 class="font-bold text-6xl text-gray-400"><span class="text-primary opacity-100">1203</span>emails</h2>
</div>
<div class="bg-teal-50 rounded-lg p-2">
    <h2 class="text-teal-600"><span class="ri-ai-generate"></span> AI Overview</h2>
    <p class="text-gray-700">The learning activities sprout from the learning outcomes, which are evidenced by acquiring
and demonstrating the application of the desired skills, to show that learning has taken place.
The sample assessment strategies have been provided to guide the teacher on classroom-based
assessment. The teacher can develop more assessment strategies based on the same principles
of observation, conversation, and product, for the acquisition of the desired knowledge, skills,
values, and attitudes. (See detailed syllabus)</p>
</div>
<br/>
<div >
    <a href="email.php" class="bg-teal-100 hover:bg-primary hover:text-white rounded py-3 px-3">Send Emails <i class="ri-arrow-right-s-line"></i></a>
    <a href="sms.php" class="bg-teal-100 hover:bg-primary hover:text-white rounded py-3 px-3">Send SMS's <i class="ri-arrow-right-s-line"></i></a>
</div>

    </main>
 
</body>
</html>