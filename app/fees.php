<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>School Loft - Fees & Financials</title>
 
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
    @keyframes fadeInUp {
      from { opacity: 0; transform: translateY(30px); }
      to { opacity: 1; transform: translateY(0); }
    }
    @keyframes fadeIn {
      from { opacity: 0; }
      to { opacity: 1; }
    }
    @keyframes pulseGlow {
      0%, 100% { opacity: 0.4; transform: scale(1); }
      50% { opacity: 0.8; transform: scale(1.05); }
    }
    .animate-fade-in-up { animation: fadeInUp 0.8s ease-out forwards; }
    .animate-fade-in { animation: fadeIn 0.8s ease-out forwards; }
    .animate-pulse-glow { animation: pulseGlow 3s infinite ease-in-out; }
    
    /* Standard CSS rules preserved without nesting */
    .preview-card {
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .preview-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
    }
    .badge-coming-soon {
      background-color: #fef3c7;
      color: #b45309;
      border: 1px solid #fde68a;
      padding: 0.25rem 0.75rem;
      border-radius: 9999px;
      font-size: 0.75rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
    }
    .form-group {
      margin-bottom: 1rem;
    }
    .form-label {
      display: block;
      font-size: 0.75rem;
      font-weight: 700;
      color: #4b5563;
      text-transform: uppercase;
      margin-bottom: 0.25rem;
    }
    .form-input {
      width: 100%;
      border: 1px solid #d1d5db;
      border-radius: 0.25rem;
      padding: 0.5rem 0.75rem;
      font-size: 0.875rem;
      background-color: #f9fafb;
      color: #1f2937;
      font-weight: 500;
      transition: border-color 0.2s;
    }
    .form-input:focus {
      outline: none;
      border-color: #0d9488;
      box-shadow: 0 0 0 1px #0d9488;
    }
  </style>
</head>
<body class="bg-gray-50 text-gray-800">
    <?php include "nav.php"; ?>
    
    <main class="pt-20 px-4 max-w-7xl mx-auto pb-16">
        
        <!-- Header Section -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4 animate-fade-in-up">
            <div>
                <h2 class="font-bold text-5xl md:text-6xl text-gray-400">
                    <span class="text-primary opacity-100">Fees</span> & Financials
                </h2>
                <p class="text-sm text-gray-500 mt-1">Tuition collection, student ledger management, mobile money reconciliation, and financial reporting</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button onclick="openModal('notify-modal')" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-notification-3-line text-base"></i> Request Early Access
                </button>
            </div>
        </div>

        
        <!-- Main Coming Soon Hero Card -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden animate-fade-in-up mb-8 relative">
            <div class="p-8 md:p-12 text-center relative z-10 max-w-3xl mx-auto">
                
                <!-- Animated Icon Container -->
                <div class="relative inline-block mb-6">
                    <div class="absolute inset-0 bg-teal-200 rounded-full blur-xl animate-pulse-glow"></div>
                    <div class="relative w-20 h-20 bg-teal-50 border border-teal-200 rounded-2xl flex items-center justify-center text-primary text-4xl shadow-sm mx-auto">
                        <i class="ri-bank-card-line"></i>
                    </div>
                </div>

                <div class="mb-3">
                    <span class="badge-coming-soon">
                        <i class="ri-time-line"></i> Under Development • Term 3 Launch
                    </span>
                </div>

                <h3 class="text-2xl md:text-3xl font-black text-gray-900 mb-3">
                    Fees & Student Accounting Module is Coming Soon
                </h3>

                <p class="text-gray-600 text-sm md:text-base leading-relaxed mb-6">
                    We are engineering an automated, real-time student ledger system designed to simplify tuition billing, process instant Mobile Money & bank payments, and send automatic SMS payment receipts to parents.
                </p>

                <div class="flex flex-wrap justify-center items-center gap-3">
                    <button onclick="openModal('notify-modal')" class="bg-primary hover:bg-primary-dark text-white px-6 py-2.5 rounded-lg font-bold text-sm transition-colors shadow-sm flex items-center gap-2">
                        <i class="ri-mail-send-line"></i> Notify Me On Release
                    </button>
                    <a href="employees.php" class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-5 py-2.5 rounded-lg font-semibold text-sm transition-colors flex items-center gap-2">
                        <i class="ri-arrow-left-line"></i> Return to Dashboard
                    </a>
                </div>
            </div>

            <!-- Decorative Grid Background Effect -->
            <div class="absolute inset-0 bg-[radial-gradient(#0d9488_1px,transparent_1px)] [background-size:16px_16px] opacity-5 pointer-events-none"></div>
        </div>

        <!-- Planned Features Preview Grid -->
        <div class="mb-4 animate-fade-in-up delay-100">
            <h4 class="text-xs font-bold uppercase text-gray-400 tracking-wider mb-4 flex items-center gap-2">
                <i class="ri-sparkles-line text-primary"></i> Planned Features & Capabilities
            </h4>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                
                <!-- Feature 1 -->
                <div class="preview-card bg-white p-5 rounded-lg border border-gray-200 shadow-sm">
                    <div class="w-10 h-10 bg-teal-50 text-primary rounded-lg flex items-center justify-center text-xl font-bold mb-3">
                        <i class="ri-smartphone-line"></i>
                    </div>
                    <h5 class="font-bold text-gray-900 text-base mb-1">Mobile Money Integration</h5>
                    <p class="text-xs text-gray-500 leading-relaxed">
                        Direct reconciliation for MTN MoMo & Airtel Money student payments with instant status verification.
                    </p>
                </div>

                <!-- Feature 2 -->
                <div class="preview-card bg-white p-5 rounded-lg border border-gray-200 shadow-sm">
                    <div class="w-10 h-10 bg-blue-50 text-blue-600 rounded-lg flex items-center justify-center text-xl font-bold mb-3">
                        <i class="ri-file-list-3-line"></i>
                    </div>
                    <h5 class="font-bold text-gray-900 text-base mb-1">Automated Termly Invoicing</h5>
                    <p class="text-xs text-gray-500 leading-relaxed">
                        Batch-generate fee structures per class or stream, factoring in bursaries, discounts, and boarding options.
                    </p>
                </div>

                <!-- Feature 3 -->
                <div class="preview-card bg-white p-5 rounded-lg border border-gray-200 shadow-sm">
                    <div class="w-10 h-10 bg-amber-50 text-amber-600 rounded-lg flex items-center justify-center text-xl font-bold mb-3">
                        <i class="ri-message-3-line"></i>
                    </div>
                    <h5 class="font-bold text-gray-900 text-base mb-1">Parent SMS Notifications</h5>
                    <p class="text-xs text-gray-500 leading-relaxed">
                        Automatic SMS payment confirmations and balance reminders sent directly to registered parent contacts.
                    </p>
                </div>

            </div>
        </div>

    </main>

    <!-- Modal: Request Early Access / Beta Notification -->
    <div id="notify-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-base flex items-center gap-2"><i class="ri-notification-3-line"></i> Get Fees Module Updates</h3>
                <button onclick="closeModal('notify-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>
            
            <form action="#" method="POST" onsubmit="event.preventDefault(); alert('Thank you! You will be notified as soon as the Fees section is live.'); closeModal('notify-modal');" class="p-6 space-y-4">
                
                <div class="form-group">
                    <label class="form-label">Administrator Name *</label>
                    <input type="text" required placeholder="e.g. Dr. Elizabeth Kato" class="form-input">
                </div>

                <div class="form-group">
                    <label class="form-label">Work Email Address *</label>
                    <input type="email" required placeholder="admin@schoolloft.ac.ug" class="form-input">
                </div>

                <div class="form-group">
                    <label class="form-label">Beta Request Note (Optional)</label>
                    <textarea rows="2" placeholder="Tell us which financial features your school needs most..." class="form-input resize-none"></textarea>
                </div>

                <div class="flex justify-end gap-3 pt-3 border-t border-gray-100">
                    <button type="button" onclick="closeModal('notify-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Request Access</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal(id) {
            document.getElementById(id).classList.remove('hidden');
        }

        function closeModal(id) {
            document.getElementById(id).classList.add('hidden');
        }
    </script>
</body>
</html>