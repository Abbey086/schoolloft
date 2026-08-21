<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Academic Calendar Manager - School Loft</title>
  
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
  <style>
    @media print {
      body { background: #fff; color: #000; }
      nav, .no-print, .builder-sidebar, .builder-toolbar { display: none !important; }
      main { padding-top: 0 !important; max-width: 100% !important; }
      .shadow-sm, .border { box-shadow: none !important; border-color: #ccc !important; }
      .event-card { border: 1px solid #ddd !important; background: transparent !important; }
    }
  </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>
    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        
        <!-- Header Section -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4 no-print">
            <div>
                <h2 class="font-bold text-4xl md:text-5xl text-gray-400">
                    <span class="text-primary opacity-100">Academic</span> Calendar
                </h2>
                <p class="text-sm text-gray-500 mt-1">Schedule term dates, national examination windows, school holidays, and co-curricular milestones</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button type="button" onclick="openAddEventModal()" class="bg-primary hover:bg-primary-dark text-white px-3.5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-add-line text-lg"></i> Add Event
                </button>
                <button type="button" onclick="window.print()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-printer-line text-lg text-primary"></i> Print Calendar
                </button>
                <button type="button" onclick="publishCalendar()" class="bg-gray-800 hover:bg-gray-900 text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-checkbox-circle-line text-lg"></i> Publish Schedule
                </button>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm no-print">
            <a href="schedule_dashboard.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Dashboard</a>
            <a href="class_timetables.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Class Timetables</a>
            <a href="exam_timetables.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Exam Schedules</a>
            <a href="academic_calendar.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Academic Calendar</a>
        </nav>

        <!-- STEP 1: Academic Year & Scope Control Bar -->
        <div class="bg-white p-5 rounded-lg shadow-sm border border-gray-200 mb-6 no-print">
            <div class="flex items-center justify-between border-b border-gray-100 pb-3 mb-4">
                <h3 class="font-bold text-gray-800 text-sm uppercase tracking-wide flex items-center gap-2">
                    <i class="ri-calendar-event-line text-primary text-base"></i> 1. Select Academic Year Scope & Category Filters
                </h3>
                <span class="text-xs bg-teal-50 text-teal-800 font-bold px-2.5 py-1 rounded border border-teal-200 flex items-center gap-1">
                    <i class="ri-time-line"></i> Academic Year 2026 Active
                </span>
            </div>

            <form id="calendarConfigForm" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-4">
                <!-- Academic Year Dropdown -->
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Academic Year</label>
                    <select id="yearSelect" onchange="handleYearScopeChange()" class="w-full py-2 px-3 border border-gray-300 rounded text-sm font-semibold focus:outline-none focus:border-primary">
                        <option value="2026" selected>2026 Academic Year</option>
                        <option value="2027">2027 Academic Year</option>
                    </select>
                </div>

                <!-- Academic Term Selection -->
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Term / Horizon</label>
                    <select id="termScopeSelect" onchange="handleTermScopeChange(this.value)" class="w-full py-2 px-3 border border-gray-300 rounded text-sm font-semibold focus:outline-none focus:border-primary">
                        <option value="term2" selected>Term II (May - Aug 2026)</option>
                        <option value="term1">Term I (Feb - May 2026)</option>
                        <option value="term3">Term III (Sep - Dec 2026)</option>
                        <option value="full_year">Full Academic Year (2026)</option>
                    </select>
                </div>

                <!-- Category Filter -->
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Category Filter</label>
                    <select id="categoryFilterSelect" onchange="renderCalendarDisplay()" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                        <option value="all" selected>All Categories</option>
                        <option value="academic">Academic & Teaching</option>
                        <option value="exam">Examinations & UNEB</option>
                        <option value="holiday">Holidays & Breaks</option>
                        <option value="cocurricular">Co-Curricular & Sports</option>
                        <option value="admin">Administrative & PTA</option>
                    </select>
                </div>

                <!-- Target Level Filter -->
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Target Audience</label>
                    <select id="audienceFilterSelect" onchange="renderCalendarDisplay()" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                        <option value="all" selected>Whole School</option>
                        <option value="primary">Primary School (P.1 - P.7)</option>
                        <option value="olevel">Lower Secondary (S.1 - S.4)</option>
                        <option value="alevel">Upper Secondary (S.5 - S.6)</option>
                    </select>
                </div>

                <!-- Action Button -->
                <div class="flex items-end">
                    <button type="button" onclick="renderCalendarDisplay()" class="w-full bg-gray-800 hover:bg-gray-900 text-white font-medium py-2 px-4 rounded text-sm transition-colors flex items-center justify-center gap-1.5">
                        <i class="ri-refresh-line"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- STEP 2: Main Calendar Workspace Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">

            <!-- Sidebar: Term Metrics, Category Legend & Automation -->
            <div class="builder-sidebar space-y-6 lg:col-span-1 no-print">
                
                <!-- Term Metrics Summary Card -->
                <div class="bg-white p-4 rounded-lg shadow-sm border border-gray-200">
                    <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3 flex justify-between items-center">
                        Term Metrics
                        <span id="termProgressBadge" class="bg-teal-100 text-teal-800 font-bold text-[11px] px-2 py-0.5 rounded">12 Weeks</span>
                    </h4>
                    
                    <div class="space-y-3 text-xs">
                        <div class="flex justify-between items-center pb-2 border-b border-gray-100">
                            <span class="text-gray-500">Teaching Days:</span>
                            <span id="metricTeachingDays" class="font-bold text-gray-800">60 Days</span>
                        </div>
                        <div class="flex justify-between items-center pb-2 border-b border-gray-100">
                            <span class="text-gray-500">Exam Windows:</span>
                            <span id="metricExamDays" class="font-bold text-amber-700">10 Days</span>
                        </div>
                        <div class="flex justify-between items-center pb-2 border-b border-gray-100">
                            <span class="text-gray-500">Public Holidays:</span>
                            <span id="metricHolidays" class="font-bold text-purple-700">3 Days</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-gray-500">Co-Curricular Events:</span>
                            <span id="metricEvents" class="font-bold text-teal-700">4 Events</span>
                        </div>
                    </div>
                </div>

                <!-- Event Category Legend -->
                <div class="bg-white p-4 rounded-lg shadow-sm border border-gray-200">
                    <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">Event Categories</h4>
                    <div class="space-y-2 text-xs">
                        <div class="flex items-center gap-2">
                            <span class="w-3 h-3 rounded-full bg-teal-500 inline-block"></span>
                            <span class="text-gray-700">Academic & Teaching</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-3 h-3 rounded-full bg-amber-500 inline-block"></span>
                            <span class="text-gray-700">Examinations & UNEB Boards</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-3 h-3 rounded-full bg-purple-500 inline-block"></span>
                            <span class="text-gray-700">Holidays & School Breaks</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-3 h-3 rounded-full bg-blue-500 inline-block"></span>
                            <span class="text-gray-700">Co-Curricular & Sports</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-3 h-3 rounded-full bg-rose-500 inline-block"></span>
                            <span class="text-gray-700">Administrative & PTA</span>
                        </div>
                    </div>
                </div>

                <!-- Quick Automation Tools -->
                <div class="bg-white p-4 rounded-lg shadow-sm border border-gray-200">
                    <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">Automation & Presets</h4>
                    <div class="space-y-2">
                        <button onclick="autoPopulateNationalHolidays()" class="w-full bg-gray-100 hover:bg-gray-200 text-gray-800 text-xs font-bold py-2 px-3 rounded transition-colors text-left flex items-center justify-between">
                            <span><i class="ri-magic-line text-primary mr-1"></i> Auto-Fill National Holidays</span>
                            <i class="ri-arrow-right-s-line"></i>
                        </button>
                        <button onclick="resetCalendarEvents()" class="w-full bg-red-50 hover:bg-red-100 text-red-700 text-xs font-bold py-2 px-3 rounded transition-colors text-left flex items-center justify-between">
                            <span><i class="ri-delete-bin-line mr-1"></i> Clear Term Schedule</span>
                            <i class="ri-arrow-right-s-line"></i>
                        </button>
                    </div>
                </div>

            </div>

            <!-- Main Interactive Calendar Document -->
            <div class="lg:col-span-3">
                
                <div id="printableCalendarDocument" class="bg-white p-6 sm:p-8 rounded-lg shadow-sm border border-gray-200">
                    
                    <!-- Official Document Header -->
                    <div class="border-b-2 border-gray-800 pb-5 mb-6 flex flex-col sm:flex-row justify-between items-start gap-4">
                        <div>
                            <h1 class="text-2xl font-black text-gray-900 uppercase tracking-tight">School Loft Academy</h1>
                            <p class="text-xs text-gray-600">P.O. Box 7102, Kampala | Office of the Academic Registrar</p>
                        </div>
                        <div class="sm:text-right">
                            <span id="calendarScopeBadge" class="inline-block bg-teal-50 text-primary border border-teal-200 text-xs font-bold px-2.5 py-1 rounded uppercase tracking-wider mb-1">Official Academic Calendar 2026</span>
                            <p class="text-xs text-gray-500">Active Term: <span id="targetTermTitle" class="font-bold text-gray-800">Term II (May 25 - Aug 21, 2026)</span></p>
                        </div>
                    </div>

                    <!-- View Switching Toolbar (No Print) -->
                    <div class="flex items-center justify-between bg-gray-50 p-2 rounded border border-gray-200 mb-6 no-print">
                        <div class="flex items-center gap-1">
                            <button type="button" onclick="switchViewMode('timeline')" id="viewBtnTimeline" class="px-3 py-1.5 rounded text-xs font-bold bg-primary text-white shadow-sm transition-colors">
                                <i class="ri-git-commit-line mr-1"></i> Timeline View
                            </button>
                            <button type="button" onclick="switchViewMode('list')" id="viewBtnList" class="px-3 py-1.5 rounded text-xs font-bold text-gray-600 hover:bg-gray-200 transition-colors">
                                <i class="ri-list-check-2 mr-1"></i> Categorized List
                            </button>
                        </div>
                        <span class="text-xs text-gray-500 font-medium hidden sm:inline-block">
                            Click any event to edit or adjust scheduled dates
                        </span>
                    </div>

                    <!-- Interactive Dynamic Container for Dynamic Rendering -->
                    <div id="calendarContentCanvas">
                        <!-- Populated dynamically via JS engine -->
                    </div>

                    <!-- Official Footer Approval Signatures -->
                    <div class="mt-10 pt-6 border-t border-gray-200 grid grid-cols-2 gap-8 text-xs text-gray-600">
                        <div>
                            <p class="font-bold text-gray-700 uppercase mb-8">Director of Studies (DOS):</p>
                            <div class="border-b border-gray-400 w-48 mb-1"></div>
                            <p>Signature & Official Stamp</p>
                        </div>
                        <div class="text-right">
                            <p class="font-bold text-gray-700 uppercase mb-8">Headteacher Approval:</p>
                            <div class="border-b border-gray-400 w-48 ml-auto mb-1"></div>
                            <p>Signature & Date</p>
                        </div>
                    </div>

                </div>

            </div>

        </div>

    </main>

    <!-- Modal: Add / Edit Academic Event -->
    <div id="eventModal" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white rounded-lg shadow-xl border border-gray-200 max-w-md w-full p-6">
            <div class="flex justify-between items-center border-b border-gray-100 pb-3 mb-4">
                <h3 class="font-bold text-gray-800 text-base" id="modalEventTitle">Add New Calendar Event</h3>
                <button onclick="closeEventModal()" class="text-gray-400 hover:text-gray-600"><i class="ri-close-line text-xl"></i></button>
            </div>

            <form id="eventForm" class="space-y-4">
                <input type="hidden" id="editingEventId">

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Event Title</label>
                    <input type="text" id="modalTitleInput" placeholder="e.g. Mid-Term Assessment Window" class="w-full py-2 px-3 border border-gray-300 rounded text-sm font-semibold focus:outline-none focus:border-primary">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Category</label>
                        <select id="modalCategorySelect" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                            <option value="academic">Academic & Teaching</option>
                            <option value="exam">Examinations & UNEB</option>
                            <option value="holiday">Holidays & Breaks</option>
                            <option value="cocurricular">Co-Curricular & Sports</option>
                            <option value="admin">Administrative & PTA</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Target Audience</label>
                        <select id="modalAudienceSelect" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                            <option value="all">Whole School</option>
                            <option value="primary">Primary School</option>
                            <option value="olevel">Lower Secondary (O-Level)</option>
                            <option value="alevel">Upper Secondary (A-Level)</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Start Date</label>
                        <input type="date" id="modalStartDateInput" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">End Date</label>
                        <input type="date" id="modalEndDateInput" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Notes / Description</label>
                    <textarea id="modalDescriptionInput" rows="2" placeholder="Enter key details or instructions..." class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary"></textarea>
                </div>

                <div class="flex gap-2 pt-4 border-t border-gray-100">
                    <button type="button" id="btnDeleteEvent" onclick="deleteCurrentEvent()" class="bg-red-50 hover:bg-red-100 text-red-600 font-bold px-3 py-2 rounded text-xs transition-colors hidden">Delete</button>
                    <button type="button" onclick="saveEvent()" class="flex-1 bg-primary hover:bg-primary-dark text-white font-bold py-2 rounded text-xs transition-colors">Save Event</button>
                </div>
            </form>
        </div>
    </div>

    <!-- JavaScript Calendar Engine -->
    <script>
        // Standard Academic Datasets for 2026
        const calendarDataset = {
            term1: {
                title: "Term I (2 Feb - 1 May 2026)",
                progress: "13 Weeks",
                teachingDays: 62,
                examDays: 8,
                holidays: 2,
                events: [
                    { id: 101, title: "Opening of Term I for Boarders & Day Students", category: "academic", audience: "all", startDate: "2026-02-02", endDate: "2026-02-02", desc: "All students report by 5:00 PM." },
                    { id: 102, title: "Beginning of Term (BOT) Diagnostic Exams", category: "exam", audience: "all", startDate: "2026-02-05", endDate: "2026-02-07", desc: "Assessing vacation work standard." },
                    { id: 103, title: "Annual Inter-House Athletics Championship", category: "cocurricular", audience: "all", startDate: "2026-03-06", endDate: "2026-03-06", desc: "Main sports grounds." },
                    { id: 104, title: "Term I Mid-Term Assessments", category: "exam", audience: "all", startDate: "2026-03-16", endDate: "2026-03-20", desc: "Continuous Assessment evaluation." },
                    { id: 105, title: "S.4 & S.6 Parents' Academic Consultative Day", category: "admin", audience: "olevel", startDate: "2026-03-28", endDate: "2026-03-28", desc: "Reviewing candidate progress." },
                    { id: 106, title: "Good Friday & Easter Public Holidays", category: "holiday", audience: "all", startDate: "2026-04-03", endDate: "2026-04-06", desc: "National public holidays." },
                    { id: 107, title: "End of Term I Final Examinations", category: "exam", audience: "all", startDate: "2026-04-20", endDate: "2026-04-28", desc: "Summative evaluation." },
                    { id: 108, title: "Official Departure & Report Card Distribution", category: "academic", audience: "all", startDate: "2026-05-01", endDate: "2026-05-01", desc: "Term I officially closes." }
                ]
            },
            term2: {
                title: "Term II (25 May - 21 Aug 2026)",
                progress: "12 Weeks",
                teachingDays: 60,
                examDays: 10,
                holidays: 3,
                events: [
                    { id: 201, title: "Term II Commencement & Class Orientation", category: "academic", audience: "all", startDate: "2026-05-25", endDate: "2026-05-25", desc: "Classes begin promptly at 8:00 AM." },
                    { id: 202, title: "Uganda Martyrs Day Public Holiday", category: "holiday", audience: "all", startDate: "2026-06-03", endDate: "2026-06-03", desc: "National holiday observed." },
                    { id: 203, title: "National Heroes Day", category: "holiday", audience: "all", startDate: "2026-06-09", endDate: "2026-06-09", desc: "National holiday observed." },
                    { id: 204, title: "Term II Mid-Term Assessment Window", category: "exam", audience: "all", startDate: "2026-06-22", endDate: "2026-06-26", desc: "Standard continuous testing." },
                    { id: 205, title: "Annual Music, Dance & Drama (MDD) Festival", category: "cocurricular", audience: "all", startDate: "2026-07-11", endDate: "2026-07-11", desc: "School Main Hall." },
                    { id: 206, title: "2026 UCE & UACE Joint National Mocks", category: "exam", audience: "olevel", startDate: "2026-08-03", endDate: "2026-08-14", desc: "Senior 4 & Senior 6 Candidates." },
                    { id: 207, title: "Term II Closing & Report Release", category: "academic", audience: "all", startDate: "2026-08-21", endDate: "2026-08-21", desc: "Students depart for August holiday." }
                ]
            },
            term3: {
                title: "Term III (14 Sep - 4 Dec 2026)",
                progress: "12 Weeks",
                teachingDays: 55,
                examDays: 15,
                holidays: 1,
                events: [
                    { id: 301, title: "Term III Re-opening for Candidate Classes", category: "academic", audience: "all", startDate: "2026-09-14", endDate: "2026-09-14", desc: "Final promotional term begins." },
                    { id: 302, title: "Independence Day Public Holiday", category: "holiday", audience: "all", startDate: "2026-10-09", endDate: "2026-10-09", desc: "National holiday." },
                    { id: 303, title: "UNEB UCE National Examinations Commencement", category: "exam", audience: "olevel", startDate: "2026-10-12", endDate: "2026-11-13", desc: "National lower secondary boards." },
                    { id: 304, title: "UNEB PLE National Examinations (P.7)", category: "exam", audience: "primary", startDate: "2026-11-04", endDate: "2026-11-05", desc: "Primary Leaving Examinations." },
                    { id: 305, title: "UNEB UACE National Examinations Commencement", category: "exam", audience: "alevel", startDate: "2026-11-16", endDate: "2026-12-04", desc: "Advanced level boards." },
                    { id: 306, title: "Promotional Examinations (P.1-P.6, S.1-S.3, S.5)", category: "exam", audience: "all", startDate: "2026-11-16", endDate: "2026-11-25", desc: "Class promotion exams." },
                    { id: 307, title: "End of Academic Year Thanksgiving & Graduation", category: "admin", audience: "all", startDate: "2026-12-04", endDate: "2026-12-04", desc: "Official close of 2026 academic year." }
                ]
            }
        };

        // State Store
        let currentTermScope = 'term2';
        let currentViewMode = 'timeline'; // 'timeline' or 'list'
        let activeEventsList = [];

        // Initialize Engine
        document.addEventListener('DOMContentLoaded', () => {
            handleTermScopeChange('term2');
        });

        // Switch Scope
        function handleTermScopeChange(scopeKey) {
            currentTermScope = scopeKey;

            if (scopeKey === 'full_year') {
                activeEventsList = [
                    ...calendarDataset.term1.events,
                    ...calendarDataset.term2.events,
                    ...calendarDataset.term3.events
                ];
                document.getElementById('targetTermTitle').innerText = "Full Academic Year 2026";
                document.getElementById('termProgressBadge').innerText = "37 Weeks Total";
            } else {
                const termData = calendarDataset[scopeKey];
                activeEventsList = [...termData.events];
                document.getElementById('targetTermTitle').innerText = termData.title;
                document.getElementById('termProgressBadge').innerText = termData.progress;
                document.getElementById('metricTeachingDays').innerText = `${termData.teachingDays} Days`;
                document.getElementById('metricExamDays').innerText = `${termData.examDays} Days`;
                document.getElementById('metricHolidays').innerText = `${termData.holidays} Days`;
            }

            renderCalendarDisplay();
        }

        function handleYearScopeChange() {
            renderCalendarDisplay();
        }

        // Filter and Render Logic
        function renderCalendarDisplay() {
            const catFilter = document.getElementById('categoryFilterSelect').value;
            const audFilter = document.getElementById('audienceFilterSelect').value;

            // Apply Filters
            let filtered = activeEventsList.filter(item => {
                const matchesCat = (catFilter === 'all') || (item.category === catFilter);
                const matchesAud = (audFilter === 'all') || (item.audience === 'all') || (item.audience === audFilter);
                return matchesCat && matchesAud;
            });

            // Sort chronologically
            filtered.sort((a, b) => new Date(a.startDate) - new Date(b.startDate));

            const canvas = document.getElementById('calendarContentCanvas');

            if (currentViewMode === 'timeline') {
                renderTimelineView(canvas, filtered);
            } else {
                renderListView(canvas, filtered);
            }
        }

        // Render Method 1: Timeline View
        function renderTimelineView(container, events) {
            if (events.length === 0) {
                container.innerHTML = `<div class="p-8 text-center text-gray-400 italic">No academic calendar events match the selected filter criteria.</div>`;
                return;
            }

            let html = `<div class="relative border-l-2 border-primary/30 ml-4 pl-6 space-y-6 my-4">`;

            events.forEach(e => {
                const badgeColor = getCategoryBadgeClass(e.category);
                const categoryLabel = getCategoryLabel(e.category);

                html += `
                    <div onclick="openEditEventModal(${e.id})" class="relative group cursor-pointer">
                        <!-- Timeline Dot -->
                        <div class="absolute -left-[31px] top-1.5 w-4 h-4 rounded-full bg-primary border-4 border-white shadow-sm group-hover:scale-125 transition-transform"></div>
                        
                        <div class="bg-gray-50 border border-gray-200 hover:border-primary rounded-lg p-4 transition-all hover:shadow-md event-card">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-1.5">
                                <span class="font-bold text-gray-900 text-sm group-hover:text-primary transition-colors">${e.title}</span>
                                <span class="text-xs font-mono font-bold text-teal-800 bg-teal-50 border border-teal-200 px-2.5 py-0.5 rounded self-start sm:self-auto">
                                    <i class="ri-calendar-line text-primary mr-1"></i>${formatDateRange(e.startDate, e.endDate)}
                                </span>
                            </div>
                            
                            <p class="text-xs text-gray-600 mb-2">${e.desc || 'No additional details provided.'}</p>

                            <div class="flex items-center gap-2">
                                <span class="${badgeColor} text-[10px] font-bold px-2 py-0.5 rounded border uppercase tracking-wider">
                                    ${categoryLabel}
                                </span>
                                <span class="bg-gray-200 text-gray-700 text-[10px] font-bold px-2 py-0.5 rounded uppercase">
                                    Audience: ${e.audience}
                                </span>
                            </div>
                        </div>
                    </div>
                `;
            });

            html += `</div>`;
            container.innerHTML = html;
        }

        // Render Method 2: Categorized List View
        function renderListView(container, events) {
            if (events.length === 0) {
                container.innerHTML = `<div class="p-8 text-center text-gray-400 italic">No academic calendar events match the selected filter criteria.</div>`;
                return;
            }

            let html = `
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs border border-gray-300">
                        <thead>
                            <tr class="bg-gray-800 text-white uppercase font-semibold">
                                <th class="py-3 px-3 border border-gray-700 w-36">Scheduled Date</th>
                                <th class="py-3 px-3 border border-gray-700">Event Title & Details</th>
                                <th class="py-3 px-3 border border-gray-700 w-32">Category</th>
                                <th class="py-3 px-3 border border-gray-700 w-28">Audience</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 text-gray-800">
            `;

            events.forEach(e => {
                const badgeColor = getCategoryBadgeClass(e.category);
                const categoryLabel = getCategoryLabel(e.category);

                html += `
                    <tr onclick="openEditEventModal(${e.id})" class="hover:bg-teal-50/50 cursor-pointer transition-colors">
                        <td class="py-3 px-3 border border-gray-200 font-mono font-bold text-gray-800">
                            ${formatDateRange(e.startDate, e.endDate)}
                        </td>
                        <td class="py-3 px-3 border border-gray-200">
                            <span class="font-bold text-gray-900 block text-sm">${e.title}</span>
                            <span class="text-[11px] text-gray-500">${e.desc}</span>
                        </td>
                        <td class="py-3 px-3 border border-gray-200">
                            <span class="${badgeColor} text-[10px] font-bold px-2 py-0.5 rounded border uppercase tracking-wider inline-block">
                                ${categoryLabel}
                            </span>
                        </td>
                        <td class="py-3 px-3 border border-gray-200 font-semibold text-gray-600 uppercase text-[10px]">
                            ${e.audience}
                        </td>
                    </tr>
                `;
            });

            html += `
                        </tbody>
                    </table>
                </div>
            `;

            container.innerHTML = html;
        }

        // View Mode Switcher
        function switchViewMode(mode) {
            currentViewMode = mode;
            const btnTimeline = document.getElementById('viewBtnTimeline');
            const btnList = document.getElementById('viewBtnList');

            if (mode === 'timeline') {
                btnTimeline.className = "px-3 py-1.5 rounded text-xs font-bold bg-primary text-white shadow-sm transition-colors";
                btnList.className = "px-3 py-1.5 rounded text-xs font-bold text-gray-600 hover:bg-gray-200 transition-colors";
            } else {
                btnList.className = "px-3 py-1.5 rounded text-xs font-bold bg-primary text-white shadow-sm transition-colors";
                btnTimeline.className = "px-3 py-1.5 rounded text-xs font-bold text-gray-600 hover:bg-gray-200 transition-colors";
            }

            renderCalendarDisplay();
        }

        // Helpers
        function getCategoryBadgeClass(cat) {
            switch(cat) {
                case 'academic': return 'bg-teal-50 border-teal-200 text-teal-800';
                case 'exam': return 'bg-amber-50 border-amber-200 text-amber-800';
                case 'holiday': return 'bg-purple-50 border-purple-200 text-purple-800';
                case 'cocurricular': return 'bg-blue-50 border-blue-200 text-blue-800';
                case 'admin': return 'bg-rose-50 border-rose-200 text-rose-800';
                default: return 'bg-gray-50 border-gray-200 text-gray-800';
            }
        }

        function getCategoryLabel(cat) {
            switch(cat) {
                case 'academic': return 'Academic';
                case 'exam': return 'Examinations';
                case 'holiday': return 'Holiday';
                case 'cocurricular': return 'Co-Curricular';
                case 'admin': return 'Administrative';
                default: return 'General';
            }
        }

        function formatDateRange(startStr, endStr) {
            if (!startStr) return '';
            const d1 = new Date(startStr);
            const options = { month: 'short', day: 'numeric' };
            
            if (!endStr || startStr === endStr) {
                return d1.toLocaleDateString('en-US', options);
            }
            
            const d2 = new Date(endStr);
            return `${d1.toLocaleDateString('en-US', options)} - ${d2.toLocaleDateString('en-US', options)}`;
        }

        // Modal Operations
        function openAddEventModal() {
            document.getElementById('modalEventTitle').innerText = 'Add New Calendar Event';
            document.getElementById('editingEventId').value = '';
            document.getElementById('modalTitleInput').value = '';
            document.getElementById('modalCategorySelect').value = 'academic';
            document.getElementById('modalAudienceSelect').value = 'all';
            document.getElementById('modalStartDateInput').value = '2026-06-01';
            document.getElementById('modalEndDateInput').value = '2026-06-01';
            document.getElementById('modalDescriptionInput').value = '';
            
            document.getElementById('btnDeleteEvent').classList.add('hidden');
            document.getElementById('eventModal').classList.remove('hidden');
        }

        function openEditEventModal(eventId) {
            const eventObj = activeEventsList.find(e => e.id === eventId);
            if (!eventObj) return;

            document.getElementById('modalEventTitle').innerText = 'Edit Calendar Event';
            document.getElementById('editingEventId').value = eventObj.id;
            document.getElementById('modalTitleInput').value = eventObj.title;
            document.getElementById('modalCategorySelect').value = eventObj.category;
            document.getElementById('modalAudienceSelect').value = eventObj.audience;
            document.getElementById('modalStartDateInput').value = eventObj.startDate;
            document.getElementById('modalEndDateInput').value = eventObj.endDate;
            document.getElementById('modalDescriptionInput').value = eventObj.desc || '';

            document.getElementById('btnDeleteEvent').classList.remove('hidden');
            document.getElementById('eventModal').classList.remove('hidden');
        }

        function closeEventModal() {
            document.getElementById('eventModal').classList.add('hidden');
        }

        function saveEvent() {
            const id = document.getElementById('editingEventId').value;
            const title = document.getElementById('modalTitleInput').value;
            const category = document.getElementById('modalCategorySelect').value;
            const audience = document.getElementById('modalAudienceSelect').value;
            const startDate = document.getElementById('modalStartDateInput').value;
            const endDate = document.getElementById('modalEndDateInput').value;
            const desc = document.getElementById('modalDescriptionInput').value;

            if (!title || !startDate) {
                alert('Please enter event title and start date.');
                return;
            }

            if (id) {
                // Edit existing
                const index = activeEventsList.findIndex(e => e.id == id);
                if (index !== -1) {
                    activeEventsList[index] = { id: parseInt(id), title, category, audience, startDate, endDate, desc };
                }
            } else {
                // Create new
                const newId = Date.now();
                activeEventsList.push({ id: newId, title, category, audience, startDate, endDate, desc });
            }

            closeEventModal();
            renderCalendarDisplay();
        }

        function deleteCurrentEvent() {
            const id = document.getElementById('editingEventId').value;
            if (id && confirm('Are you sure you want to remove this event from the calendar?')) {
                activeEventsList = activeEventsList.filter(e => e.id != id);
                closeEventModal();
                renderCalendarDisplay();
            }
        }

        function autoPopulateNationalHolidays() {
            const holidays2026 = [
                { id: 901, title: "Eid al-Fitr (Public Holiday)", category: "holiday", audience: "all", startDate: "2026-03-20", endDate: "2026-03-20", desc: "Observance date subject to moon sighting." },
                { id: 902, title: "Labour Day Public Holiday", category: "holiday", audience: "all", startDate: "2026-05-01", endDate: "2026-05-01", desc: "National Public Holiday." },
                { id: 903, title: "Eid al-Adha (Public Holiday)", category: "holiday", audience: "all", startDate: "2026-05-27", endDate: "2026-05-27", desc: "National Public Holiday." }
            ];

            activeEventsList.push(...holidays2026);
            renderCalendarDisplay();
        }

        function resetCalendarEvents() {
            if (confirm('Are you sure you want to clear all events for this term view?')) {
                activeEventsList = [];
                renderCalendarDisplay();
            }
        }

        function publishCalendar() {
            alert('Academic Calendar published successfully! Parents and staff accounts updated.');
        }
    </script>
</body>
</html>