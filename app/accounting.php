<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>School Loft - Finance & Accounting</title>
  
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
                    <span class="text-primary opacity-100">School</span> Accounting
                </h2>
                <p class="text-sm text-gray-500 mt-1">Manage student fee accounts, disbursements, bank reconciliations, and financial statements</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <a href="receipts.php?action=new" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-add-line text-lg text-primary"></i> Issue Receipt
                </a>
                <a href="vouchers.php?action=new" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-money-dollar-circle-line text-lg"></i> New Payment Voucher
                </a>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm">
            <a href="accounting.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Dashboard</a>
            <a href="ledgers.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Student Ledgers</a>
            <a href="receipts.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Fee Receipts</a>
            <a href="vouchers.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Payment Vouchers</a>
            <a href="pettycash.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Petty Cash</a>
            <a href="bankrec.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Bank Rec</a>
            <a href="financials.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Income & Expense</a>
        </nav>

        <!-- Essential Financial Metric Cards (Condensed 4-Card Grid) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
            
            <!-- Card 1: Total Collections -->
            <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <span class="block text-xs font-bold uppercase text-gray-500">Term Revenue</span>
                    <span class="text-2xl font-black text-gray-800 mt-1 block">UGX 142.5M</span>
                    <span class="text-[11px] font-bold text-teal-700 flex items-center gap-1 mt-0.5">
                        <i class="ri-arrow-up-line"></i> 82% Expected Collected
                    </span>
                </div>
                <div class="w-10 h-10 rounded-full bg-teal-50 text-primary flex items-center justify-center text-xl font-bold">
                    <i class="ri-wallet-3-line"></i>
                </div>
            </div>

            <!-- Card 2: Fee Arrears -->
            <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <span class="block text-xs font-bold uppercase text-gray-500">Outstanding Balances</span>
                    <span class="text-2xl font-black text-red-600 mt-1 block">UGX 31.2M</span>
                    <span class="text-[11px] text-gray-500 mt-0.5 block">Across 148 Students</span>
                </div>
                <div class="w-10 h-10 rounded-full bg-red-50 text-red-600 flex items-center justify-center text-xl font-bold">
                    <i class="ri-error-warning-line"></i>
                </div>
            </div>

            <!-- Card 3: Total Expenses -->
            <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <span class="block text-xs font-bold uppercase text-gray-500">Total Disbursements</span>
                    <span class="text-2xl font-black text-gray-800 mt-1 block">UGX 48.9M</span>
                    <span class="text-[11px] text-gray-500 mt-0.5 block">Vouchers & Petty Cash</span>
                </div>
                <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center text-xl font-bold">
                    <i class="ri-shopping-bag-3-line"></i>
                </div>
            </div>

            <!-- Card 4: Net Operating Surplus -->
            <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <span class="block text-xs font-bold uppercase text-gray-500">Net Operating Position</span>
                    <span class="text-2xl font-black text-teal-800 mt-1 block">UGX 93.6M</span>
                    <span class="text-[11px] text-teal-700 font-bold mt-0.5 block">Positive Cashflow</span>
                </div>
                <div class="w-10 h-10 rounded-full bg-teal-100 text-teal-800 flex items-center justify-center text-xl font-bold">
                    <i class="ri-scales-3-line"></i>
                </div>
            </div>

        </div>

        <!-- Primary 6-Document Core Workflow Modules -->
        <div class="bg-white p-5 rounded-lg shadow-sm border border-gray-200 mb-6">
            <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-4 flex items-center gap-1.5">
                <i class="ri-file-list-3-line text-primary"></i> Core Financial Accounting Documents
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                
                <!-- Doc 1: Student Ledgers -->
                <a href="ledgers.php" class="p-4 rounded border border-gray-200 hover:border-primary hover:bg-teal-50/30 transition-all flex items-start gap-3 group">
                    <div class="p-2.5 rounded bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors">
                        <i class="ri-user-shared-line text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-sm text-gray-800 group-hover:text-primary">1. Student Ledgers</h4>
                        <p class="text-xs text-gray-500 mt-0.5">Individual student account statements, fee billings, and running balances.</p>
                    </div>
                </a>

                <!-- Doc 2: Official Receipts -->
                <a href="receipts.php" class="p-4 rounded border border-gray-200 hover:border-primary hover:bg-teal-50/30 transition-all flex items-start gap-3 group">
                    <div class="p-2.5 rounded bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors">
                        <i class="ri-receipt-line text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-sm text-gray-800 group-hover:text-primary">2. Official Fee Receipts</h4>
                        <p class="text-xs text-gray-500 mt-0.5">Issue and verify payment receipts for school fees and bank transfers.</p>
                    </div>
                </a>

                <!-- Doc 3: Payment Vouchers -->
                <a href="vouchers.php" class="p-4 rounded border border-gray-200 hover:border-primary hover:bg-teal-50/30 transition-all flex items-start gap-3 group">
                    <div class="p-2.5 rounded bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors">
                        <i class="ri-file-paper-2-line text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-sm text-gray-800 group-hover:text-primary">3. Payment Vouchers (PV)</h4>
                        <p class="text-xs text-gray-500 mt-0.5">Internal approval, supplier invoices, and authorized check/bank payments.</p>
                    </div>
                </a>

                <!-- Doc 4: Petty Cash Log -->
                <a href="pettycash.php" class="p-4 rounded border border-gray-200 hover:border-primary hover:bg-teal-50/30 transition-all flex items-start gap-3 group">
                    <div class="p-2.5 rounded bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors">
                        <i class="ri-hand-coin-line text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-sm text-gray-800 group-hover:text-primary">4. Petty Cash Register</h4>
                        <p class="text-xs text-gray-500 mt-0.5">Track daily micro-expenditures, cash float, and fund replenishment logs.</p>
                    </div>
                </a>

                <!-- Doc 5: Bank Reconciliation -->
                <a href="bankrec.php" class="p-4 rounded border border-gray-200 hover:border-primary hover:bg-teal-50/30 transition-all flex items-start gap-3 group">
                    <div class="p-2.5 rounded bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors">
                        <i class="ri-bank-line text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-sm text-gray-800 group-hover:text-primary">5. Bank Reconciliation</h4>
                        <p class="text-xs text-gray-500 mt-0.5">Match cash book records with official bank statements and uncredited checks.</p>
                    </div>
                </a>

                <!-- Doc 6: Income & Expenditure -->
                <a href="financials.php" class="p-4 rounded border border-gray-200 hover:border-primary hover:bg-teal-50/30 transition-all flex items-start gap-3 group">
                    <div class="p-2.5 rounded bg-teal-50 text-primary group-hover:bg-primary group-hover:text-white transition-colors">
                        <i class="ri-line-chart-line text-xl"></i>
                    </div>
                    <div>
                        <h4 class="font-bold text-sm text-gray-800 group-hover:text-primary">6. Income & Expenditure</h4>
                        <p class="text-xs text-gray-500 mt-0.5">Generate termly Profit & Loss reports and executive financial statements.</p>
                    </div>
                </a>

            </div>
        </div>

        <!-- Recent Transactions Log Table -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
            <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                <span class="font-bold text-xs uppercase tracking-wide text-gray-700">Recent Accounting Transactions</span>
                <a href="ledgers.php" class="text-xs text-primary hover:underline font-medium">View Full Audit Log &rarr;</a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-28">Ref No</th>
                            <th class="py-3 px-4 w-28">Date</th>
                            <th class="py-3 px-4">Doc Type</th>
                            <th class="py-3 px-4">Payee / Payer</th>
                            <th class="py-3 px-4">Category / Purpose</th>
                            <th class="py-3 px-4 text-right">Amount (UGX)</th>
                            <th class="py-3 px-4 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700">
                        <tr>
                            <td class="py-3 px-4 font-mono text-xs font-bold text-gray-700">RCT-8041</td>
                            <td class="py-3 px-4 text-xs">Today, 10:15 AM</td>
                            <td class="py-3 px-4"><span class="bg-teal-50 text-teal-800 border border-teal-200 px-2 py-0.5 rounded text-[11px] font-bold">Fee Receipt</span></td>
                            <td class="py-3 px-4 font-bold text-gray-800">Akello Sarah (S.4E)</td>
                            <td class="py-3 px-4 text-xs">Tuition Fee Payment</td>
                            <td class="py-3 px-4 text-right font-bold text-teal-800">+ 850,000</td>
                            <td class="py-3 px-4 text-center"><span class="text-green-700 bg-green-50 px-2 py-0.5 rounded text-xs font-bold">Cleared</span></td>
                        </tr>
                        <tr>
                            <td class="py-3 px-4 font-mono text-xs font-bold text-gray-700">PV-0319</td>
                            <td class="py-3 px-4 text-xs">Today, 09:30 AM</td>
                            <td class="py-3 px-4"><span class="bg-blue-50 text-blue-800 border border-blue-200 px-2 py-0.5 rounded text-[11px] font-bold">Payment Voucher</span></td>
                            <td class="py-3 px-4 font-bold text-gray-800">Kampala Stationery Ltd</td>
                            <td class="py-3 px-4 text-xs">Exam Printing Papers</td>
                            <td class="py-3 px-4 text-right font-bold text-red-600">- 1,200,000</td>
                            <td class="py-3 px-4 text-center"><span class="text-green-700 bg-green-50 px-2 py-0.5 rounded text-xs font-bold">Approved</span></td>
                        </tr>
                        <tr>
                            <td class="py-3 px-4 font-mono text-xs font-bold text-gray-700">PC-0092</td>
                            <td class="py-3 px-4 text-xs">Yesterday</td>
                            <td class="py-3 px-4"><span class="bg-yellow-50 text-yellow-800 border border-yellow-200 px-2 py-0.5 rounded text-[11px] font-bold">Petty Cash</span></td>
                            <td class="py-3 px-4 font-bold text-gray-800">Office Administrator</td>
                            <td class="py-3 px-4 text-xs">Emergency Plumbing Repair</td>
                            <td class="py-3 px-4 text-right font-bold text-red-600">- 45,000</td>
                            <td class="py-3 px-4 text-center"><span class="text-green-700 bg-green-50 px-2 py-0.5 rounded text-xs font-bold">Paid</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

    </main>
</body>
</html>