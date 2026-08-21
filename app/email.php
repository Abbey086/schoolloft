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
                    <span class="text-primary opacity-100">Send</span> Emails
                </h2>
                <p class="text-sm text-gray-500 mt-1">Bulk send messages to employees, parents via email.</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button type="button" onclick="buyCredits()" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-coins-fill text-lg"></i> Buy Credits
                </button>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <nav class="bg-gray-100 rounded flex border border-gray-300 w-auto mb-6 text-sm">
            <a href="communicate.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Overview</a>
            <a href="email.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Email</a>
            <a href="sms.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">SMS</a>
                    </nav>

                <form id="promotion-form" action="process_promotion.php" method="POST">
            <div class="flex justify-between gap-2">
            <div class="bg-white p-5 w-1/2 rounded-lg shadow-sm border border-gray-200 mb-6">
                <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-4 flex items-center gap-1.5">
                    <i class="ri-quill-pen-line text-primary"></i> Compose Message
                </h3>
                <textarea rows="4" class="w-full border rounded px-3 py-2 text-sm bg-white text-gray-800 font-bold focus:outline-none  border-primary">
</textarea>
<p class="text-primary font-semibold text-right text-sm"><span class="text-gray-600">238</span>/1024 characters</p>

</div>
            <div class="bg-white w-1/2 p-5 rounded-lg shadow-sm border border-gray-200 mb-6">
                <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-4 flex items-center gap-1.5">
                    <i class="ri-route-line text-primary"></i> Communication Recepients Configuration
                </h3>
                
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    
                    
                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Source Group</label>
                        <select id="source-group" onchange="loadGroup()" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-bold focus:outline-none focus:border-primary">
                            <option value="parents" selected>Parents</option>
                            <option value="employess">Employees</option>
                        </select>
                    </div>
                    <!-- Source Class -->
                    <div class="col-span-2">
                        <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Recepients</label>
                        <select id="source-class" onchange="loadReceipts()" class="w-full border rounded px-3 py-2 text-sm bg-gray-50 text-gray-800 font-bold focus:outline-none focus:border-primary">
                            <option value="olevel">O-level Parents</option>
                            <option value="alevel">A-level Parents</option>
                            <option value="S3" selected>Senior 3 Parents</option>
                            <option value="S1">Senior 1 Parents</option>
                            <option value="S2">Senior 2 Parents</option>
                            <option value="S4">Senior 4 Parents</option>
                            <option value="S5">Senior 5 Parents</option>
                            <option value="S6">Senior 6 Parents</option>
                        </select>
                    </div>

                    
                </div>
            </div>
</div>
            <!-- Student Roster & Exclusion Table -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden mb-6">
                <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <input type="checkbox" id="select-all" checked onchange="toggleSelectAll(this)" class="w-4 h-4 text-primary rounded border-gray-300 focus:ring-primary">
                        <label for="select-all" class="font-bold text-xs uppercase text-gray-700 cursor-pointer">
                            Select All for Communication (<span id="selected-count">5</span>/<span id="total-count">5</span>)
                        </label>
                    </div>

                    <div class="flex items-center gap-3">
                        <!-- Quick Search Filter -->
                        <div class="relative">
                            <i class="ri-search-line absolute left-2.5 top-2 text-gray-400 text-xs"></i>
                            <input type="text" id="search-input" onkeyup="filterRoster()" placeholder="Search name or student..." class="pl-7 pr-3 py-1 border rounded text-xs focus:outline-none focus:border-primary w-52">
                        </div>
                        <span class="text-xs text-gray-500">Uncheck individual members to exclude them (e.g., exclusives)</span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-sm" id="roster-table">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                                <th class="py-3 px-4 w-12 text-center">Message</th>
                                <th class="py-3 px-4">Parent Name</th>
                                <th class="py-3 px-4">Student Name</th>
                                <th class="py-3 px-4">Student Current Class & Stream</th>
                                <th class="py-3 px-4 text-center">Email address</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 text-gray-700" id="student-roster-body">
                            
                            <!-- Student Row 1 -->
                            <tr class="roster-row">
                                <td class="py-3 px-4 text-center">
                                    <input type="checkbox" name="student_ids[]" value="STD001" checked onchange="updateCounts()" class="student-checkbox w-4 h-4 text-primary rounded border-gray-300 focus:ring-primary">
                                </td>
                                <td class="py-3 px-4 font-bold text-gray-800 student-name">Akello Sarah</td>
                                <td class="py-3 px-4 font-bold text-gray-800 student-name">Akello Sarah</td>
                                <td class="py-3 px-4"><span class="bg-gray-100 text-gray-700 px-2 py-0.5 rounded text-xs font-medium">Senior 3 - East</span></td> 
                                <td class="py-3 px-4 text-center status-cell">
                                    <span class="inline-flex items-center gap-1 text-xs font-bold text-teal-800 bg-teal-50 border border-teal-200 px-2.5 py-0.5 rounded-full">
                                        <i class="ri-mail-fill text-primary"></i> akello@gmail.com
                                    </span>
                                </td>
                            </tr>

                            <!-- Student Row 2 -->
                            <tr class="roster-row">
                                <td class="py-3 px-4 text-center">
                                    <input type="checkbox" name="student_ids[]" value="STD002" checked onchange="updateCounts()" class="student-checkbox w-4 h-4 text-primary rounded border-gray-300 focus:ring-primary">
                                </td> 
                                <td class="py-3 px-4 font-bold text-gray-800 student-name">Kato Paul</td>
                                <td class="py-3 px-4 font-bold text-gray-800 student-name">Kato Paul</td>
                                <td class="py-3 px-4"><span class="bg-gray-100 text-gray-700 px-2 py-0.5 rounded text-xs font-medium">Senior 3 - East</span></td> 
                                <td class="py-3 px-4 text-center status-cell">
                                    <span class="inline-flex items-center gap-1 text-xs font-bold text-teal-800 bg-teal-50 border border-teal-200 px-2.5 py-0.5 rounded-full">
                                        <i class="ri-mail-fill text-primary"></i> kato@gmail.com
                                    </span>
                                </td>
                            </tr>

                            <!-- Student Row 3 (Excluded / Repeater Example) -->
                            <tr class="roster-row bg-red-50/40">
                                <td class="py-3 px-4 text-center">
                                    <input type="checkbox" name="student_ids[]" value="STD003" onchange="updateCounts()" class="student-checkbox w-4 h-4 text-primary rounded border-gray-300 focus:ring-primary">
                                </td> 
                                <td class="py-3 px-4 font-bold text-gray-800 student-name">Mukasa John</td>
                                <td class="py-3 px-4 font-bold text-gray-800 student-name">Mukasa John</td>
                                <td class="py-3 px-4"><span class="bg-gray-100 text-gray-700 px-2 py-0.5 rounded text-xs font-medium">Senior 3 - East</span></td> 
                                <td class="py-3 px-4 text-center status-cell">
                                    <span class="inline-flex items-center gap-1 text-xs font-bold text-teal-800 bg-teal-50 border border-teal-200 px-2.5 py-0.5 rounded-full">
                                       <i class="ri-mail-fill text-primary"></i> mjohn@gmail.com
                                    </span>
                                </td>
                            </tr>

                            <!-- Student Row 4 -->
                            <tr class="roster-row">
                                <td class="py-3 px-4 text-center">
                                    <input type="checkbox" name="student_ids[]" value="STD004" checked onchange="updateCounts()" class="student-checkbox w-4 h-4 text-primary rounded border-gray-300 focus:ring-primary">
                                </td> 
                                <td class="py-3 px-4 font-bold text-gray-800 student-name">Nakamya Joan</td>
                                <td class="py-3 px-4 font-bold text-gray-800 student-name">Nakamya Joan</td>
                                <td class="py-3 px-4"><span class="bg-gray-100 text-gray-700 px-2 py-0.5 rounded text-xs font-medium">Senior 3 - East</span></td>
                                <td class="py-3 px-4 text-center status-cell">
                                    <span class="inline-flex items-center gap-1 text-xs font-bold text-red-500 bg-red-50 border border-red-200 px-2.5 py-0.5 rounded-full">
                                        <i class="ri-close-circle-fill text-red-500"></i> No email found
                                    </span>
                                </td>
                            </tr>

                            <!-- Student Row 5 -->
                            <tr class="roster-row">
                                <td class="py-3 px-4 text-center">
                                    <input type="checkbox" name="student_ids[]" value="STD005" checked onchange="updateCounts()" class="student-checkbox w-4 h-4 text-primary rounded border-gray-300 focus:ring-primary">
                                </td> 
                                <td class="py-3 px-4 font-bold text-gray-800 student-name">Okollo Brian</td>
                                <td class="py-3 px-4 font-bold text-gray-800 student-name">Okollo Brian</td>
                                <td class="py-3 px-4"><span class="bg-gray-100 text-gray-700 px-2 py-0.5 rounded text-xs font-medium">Senior 3 - East</span></td> 
                                <td class="py-3 px-4 text-center status-cell">
                                    <span class="inline-flex items-center gap-1 text-xs font-bold text-red-500 bg-red-50 border border-red-200 px-2.5 py-0.5 rounded-full">
                                        <i class="ri-close-circle-fill text-red-500"></i> No email found
                                    </span>
                                </td>
                            </tr>

                        </tbody>
                    </table>
                </div>

                <div class="p-4 bg-gray-50 border-t flex flex-col sm:flex-row justify-between items-center gap-3 text-xs text-gray-600">
                    <div>
                        Sending <strong id="summary-moving-count" class="text-primary font-bold">4</strong> emails to <strong id="summary-target-label" class="text-gray-800">O-level parents</strong>. 
                        (<span id="summary-staying-count" class="text-red-600 font-bold">1</span> excluded).
                    </div>
                    <button type="button" onclick="executePromotion()" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow font-bold text-xs transition-colors flex items-center gap-1.5">
                        <i class="ri-check-double-line text-sm"></i> Confirm & Execute Messaging
                    </button>
                </div>
            </div>

        </form>  

    </main>
 
</body>
</html>