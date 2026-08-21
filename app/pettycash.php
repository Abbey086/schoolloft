<?php
// Dynamic action routing
$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$pc_id = isset($_GET['id']) ? $_GET['id'] : 'PC-0842';

// Simulated Float Thresholds (UGX)
$max_float = 2000000;
$current_balance = 485000;
$total_spent_this_month = 1515000;
$float_percentage = round(($current_balance / $max_float) * 100);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Petty Cash Management - School Loft</title>
  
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
      nav, .no-print { display: none !important; }
      main { padding-top: 0 !important; max-width: 100% !important; }
      .shadow-sm, .border { box-shadow: none !important; border-color: #ccc !important; }
      .print-border { border: 2px solid #000 !important; }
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
                    <span class="text-primary opacity-100">Petty</span> Cash
                </h2>
                <p class="text-sm text-gray-500 mt-1">Track micro-disbursements, manage office cash floats, and trigger float replenishments</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <?php if ($action === 'new' || $action === 'replenish' || $action === 'view'): ?>
                    <a href="pettycash.php" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-arrow-left-line text-lg text-primary"></i> Back to Petty Cash Log
                    </a>
                <?php endif; ?>

                <?php if ($action === 'view'): ?>
                    <button onclick="window.print()" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-printer-line text-lg"></i> Print Voucher
                    </button>
                <?php elseif ($action === 'list'): ?>
                    <a href="pettycash.php?action=replenish" class="bg-amber-600 hover:bg-amber-700 text-white px-3.5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-refresh-line text-lg"></i> Request Replenishment
                    </a>
                    <a href="pettycash.php?action=new" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-add-line text-lg"></i> Record Expense
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm no-print">
            <a href="accounting.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Dashboard</a>
            <a href="ledgers.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Student Ledgers</a>
            <a href="receipts.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Fee Receipts</a>
            <a href="vouchers.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Payment Vouchers</a>
            <a href="pettycash.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Petty Cash</a>
            <a href="bankrec.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Bank Rec</a>
            <a href="financials.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Income & Expense</a>
        </nav>

        <?php if ($action === 'new'): ?>
        <!-- ACTION MODE: RECORD NEW PETTY CASH EXPENSE -->
        <div class="bg-white p-6 sm:p-8 rounded-lg shadow-sm border border-gray-200 no-print max-w-4xl mx-auto">
            <div class="border-b border-gray-200 pb-4 mb-6">
                <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                    <i class="ri-hand-coin-line text-primary"></i> Issue Petty Cash Disbursement
                </h3>
                <p class="text-xs text-gray-500">Record micro-expenses such as emergency office supplies, staff refreshments, local transport, or quick repairs.</p>
            </div>

            <form action="pettycash.php?action=view" method="POST" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">PC Voucher No.</label>
                        <input type="text" value="PC-0843" readonly class="w-full py-2 px-3 bg-gray-100 border border-gray-300 rounded font-mono text-sm font-bold text-gray-700 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Disbursement Date</label>
                        <input type="date" value="<?php echo date('Y-m-d'); ?>" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Expense Category</label>
                        <select class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                            <option value="Staff Refreshments & Catering">Staff Refreshments & Catering</option>
                            <option value="Local Transport & Taxi Fare">Local Transport & Taxi Fare</option>
                            <option value="Office Cleaning & Sundries">Office Cleaning & Sundries</option>
                            <option value="Emergency Repairs">Emergency Minor Repairs</option>
                            <option value="Postal & Courier Services">Postal & Courier Services</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Payee / Recipient Name</label>
                        <input type="text" placeholder="e.g. John Mukasa (Driver)" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary font-bold">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Amount Requested (UGX)</label>
                        <input type="number" placeholder="e.g. 45000" class="w-full py-2 px-3 border border-gray-300 rounded text-sm font-bold text-red-600 focus:outline-none focus:border-primary">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Purpose / Itemized Breakdown</label>
                    <textarea rows="3" placeholder="e.g. Emergency fuel for generator and bottled water for visitor meeting..." class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary"></textarea>
                </div>

                <div class="p-3 bg-amber-50 border border-amber-200 rounded text-xs text-amber-800 flex items-center gap-2">
                    <i class="ri-error-warning-line text-lg text-amber-600"></i>
                    <span>Available Float Balance: <strong>UGX 485,000</strong>. Disbursements exceeding UGX 200,000 require main payment voucher authorization.</span>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-200">
                    <a href="pettycash.php" class="px-4 py-2 border border-gray-300 rounded text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</a>
                    <button type="submit" class="px-6 py-2 bg-primary hover:bg-primary-dark text-white rounded text-sm font-medium shadow transition-colors flex items-center gap-1.5">
                        <i class="ri-check-line text-lg"></i> Issue Cash & Print Slip
                    </button>
                </div>
            </form>
        </div>

        <?php elseif ($action === 'replenish'): ?>
        <!-- ACTION MODE: REQUEST FLOAT REPLENISHMENT -->
        <div class="bg-white p-6 sm:p-8 rounded-lg shadow-sm border border-gray-200 no-print max-w-4xl mx-auto">
            <div class="border-b border-gray-200 pb-4 mb-6">
                <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                    <i class="ri-refresh-line text-amber-600"></i> Request Petty Cash Float Replenishment
                </h3>
                <p class="text-xs text-gray-500">Initiate a main bank cheque or transfer request to top up the office cash float back to ceiling level.</p>
            </div>

            <form action="pettycash.php" method="POST" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Float Ceiling Level</label>
                        <input type="text" value="UGX 2,000,000" readonly class="w-full py-2 px-3 bg-gray-100 border border-gray-300 rounded text-sm font-bold text-gray-700 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Current Cash in Safe</label>
                        <input type="text" value="UGX 485,000" readonly class="w-full py-2 px-3 bg-gray-100 border border-gray-300 rounded text-sm font-bold text-red-600 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Replenishment Top-Up Amount</label>
                        <input type="text" value="UGX 1,515,000" readonly class="w-full py-2 px-3 bg-teal-50 border border-teal-300 rounded text-sm font-bold text-primary focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Linked Main Bank Account</label>
                        <select class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                            <option value="Stanbic Operations Account">Stanbic Bank - Operations Acc (103982...)</option>
                            <option value="Centenary Collection Account">Centenary Bank - Collection Acc (310291...)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Requested By (Custodian)</label>
                        <input type="text" value="Sarah Namubiru (Assistant Bursar)" readonly class="w-full py-2 px-3 bg-gray-100 border border-gray-300 rounded text-sm font-bold text-gray-700">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Audit Summary / Remarks</label>
                    <textarea rows="3" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">Replenishment request for petty cash expenditure incurred between 01 Feb 2026 and 18 Feb 2026. All 18 physical vouchers attached.</textarea>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-200">
                    <a href="pettycash.php" class="px-4 py-2 border border-gray-300 rounded text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</a>
                    <button type="submit" class="px-6 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded text-sm font-medium shadow transition-colors flex items-center gap-1.5">
                        <i class="ri-send-plane-line text-lg"></i> Submit Replenishment Requisition
                    </button>
                </div>
            </form>
        </div>

        <?php elseif ($action === 'view'): ?>
        <!-- ACTION MODE: FORMAL PETTY CASH VOUCHER PRINT SLIP -->
        <div class="bg-white p-6 sm:p-10 rounded-lg shadow-sm border border-gray-200 max-w-2xl mx-auto print-border">
            
            <div class="border-b-2 border-gray-900 pb-3 mb-4 flex justify-between items-start">
                <div>
                    <h1 class="text-xl font-black text-gray-900 uppercase">School Loft Academy</h1>
                    <p class="text-xs text-gray-600">PETTY CASH DISBURSEMENT VOUCHER</p>
                </div>
                <div class="text-right">
                    <span class="text-lg font-mono font-black text-red-600 block">PC-0842</span>
                    <p class="text-[11px] text-gray-500">Date: <span class="font-bold text-gray-800">18 Feb 2026</span></p>
                </div>
            </div>

            <div class="space-y-3 text-sm mb-6">
                <div class="flex justify-between border-b border-gray-200 pb-2">
                    <span class="text-xs font-bold text-gray-500 uppercase">Paid To:</span>
                    <span class="font-bold text-gray-900">John Mukasa (Driver)</span>
                </div>
                <div class="flex justify-between border-b border-gray-200 pb-2">
                    <span class="text-xs font-bold text-gray-500 uppercase">Expense Category:</span>
                    <span class="font-semibold text-gray-800">Local Transport & Taxi Fare</span>
                </div>
                <div class="flex justify-between border-b border-gray-200 pb-2">
                    <span class="text-xs font-bold text-gray-500 uppercase">Particulars:</span>
                    <span class="text-gray-700 text-right max-w-xs">Fuel top-up for school van collecting UNEB registration documents</span>
                </div>
                <div class="flex justify-between border-b-2 border-gray-900 pb-2 bg-gray-50 p-2 rounded">
                    <span class="text-xs font-black text-gray-700 uppercase">Amount Disbursed:</span>
                    <span class="font-mono font-bold text-lg text-red-600">UGX 45,000</span>
                </div>
            </div>

            <div class="p-2.5 bg-gray-100 rounded text-xs mb-8">
                <span class="font-bold text-gray-700 block mb-0.5">Amount in Words:</span>
                <span class="italic text-gray-800">Forty Five Thousand Uganda Shillings Only</span>
            </div>

            <!-- Dual Signature Section -->
            <div class="grid grid-cols-2 gap-8 text-xs text-gray-600 pt-4 border-t border-gray-200">
                <div>
                    <p class="font-bold text-gray-700 uppercase mb-8">Issued By (Custodian):</p>
                    <div class="border-b border-gray-400 w-full mb-1"></div>
                    <p>Signature & Date</p>
                </div>
                <div>
                    <p class="font-bold text-gray-700 uppercase mb-8">Received By (Payee):</p>
                    <div class="border-b border-gray-400 w-full mb-1"></div>
                    <p>Signature & Date</p>
                </div>
            </div>
        </div>

        <?php else: ?>
        <!-- LIST MODE: SUMMARY DASHBOARD & RECENT EXPENDITURES -->
        
        <!-- Float Balance Bar -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6 no-print">
            <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <span class="text-xs font-bold text-gray-500 uppercase block">Current Float in Safe</span>
                    <span class="text-2xl font-bold font-mono text-teal-700">UGX <?php echo number_format($current_balance); ?></span>
                    <span class="text-[11px] text-gray-400 block mt-0.5"><?php echo $float_percentage; ?>% of UGX <?php echo number_format($max_float); ?> ceiling</span>
                </div>
                <div class="w-12 h-12 rounded-full bg-teal-50 border border-teal-200 flex items-center justify-center text-primary">
                    <i class="ri-safe-2-line text-2xl"></i>
                </div>
            </div>

            <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <span class="text-xs font-bold text-gray-500 uppercase block">Incurred (This Month)</span>
                    <span class="text-2xl font-bold font-mono text-red-600">UGX <?php echo number_format($total_spent_this_month); ?></span>
                    <span class="text-[11px] text-gray-400 block mt-0.5">18 Total Micro-Vouchers</span>
                </div>
                <div class="w-12 h-12 rounded-full bg-red-50 border border-red-200 flex items-center justify-center text-red-600">
                    <i class="ri-shopping-bag-3-line text-2xl"></i>
                </div>
            </div>

            <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm flex items-center justify-between">
                <div>
                    <span class="text-xs font-bold text-gray-500 uppercase block">Pending Replenishment</span>
                    <span class="text-2xl font-bold font-mono text-amber-600">UGX 1,515,000</span>
                    <span class="text-[11px] text-amber-600 font-semibold block mt-0.5">Action Recommended</span>
                </div>
                <div class="w-12 h-12 rounded-full bg-amber-50 border border-amber-200 flex items-center justify-center text-amber-600">
                    <i class="ri-history-line text-2xl"></i>
                </div>
            </div>
        </div>

        <!-- Petty Cash Register Table -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden no-print">
            <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3">
                <span class="font-bold text-xs uppercase tracking-wide text-gray-700">Petty Cash Transaction Ledger</span>
                
                <div class="flex items-center gap-2 w-full sm:w-auto">
                    <select class="py-1 px-3 border border-gray-300 rounded text-xs focus:outline-none focus:border-primary">
                        <option value="all">All Categories</option>
                        <option value="refreshments">Staff Refreshments</option>
                        <option value="transport">Local Transport</option>
                        <option value="cleaning">Cleaning & Sundries</option>
                    </select>
                    <input type="text" placeholder="Search payee or voucher..." class="py-1 px-3 border border-gray-300 rounded text-xs focus:outline-none focus:border-primary w-full sm:w-48">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-24">PC Code</th>
                            <th class="py-3 px-4 w-28">Date</th>
                            <th class="py-3 px-4">Payee / Recipient</th>
                            <th class="py-3 px-4">Category</th>
                            <th class="py-3 px-4">Particulars</th>
                            <th class="py-3 px-4 text-right">Amount (UGX)</th>
                            <th class="py-3 px-4 text-center">Status</th>
                            <th class="py-3 px-4 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700">
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 px-4 font-mono text-xs font-bold text-gray-800">PC-0842</td>
                            <td class="py-3 px-4 text-xs">18 Feb 2026</td>
                            <td class="py-3 px-4 font-bold text-gray-800">John Mukasa</td>
                            <td class="py-3 px-4 text-xs"><span class="bg-purple-50 text-purple-800 border border-purple-200 px-2 py-0.5 rounded text-[11px]">Local Transport</span></td>
                            <td class="py-3 px-4 text-xs text-gray-600">Fuel top-up for van collecting UNEB documents</td>
                            <td class="py-3 px-4 text-right font-bold text-red-600">- 45,000</td>
                            <td class="py-3 px-4 text-center"><span class="text-green-700 bg-green-50 px-2 py-0.5 rounded text-xs font-bold">Disbursed</span></td>
                            <td class="py-3 px-4 text-center">
                                <a href="pettycash.php?action=view&id=PC-0842" class="text-xs bg-teal-50 hover:bg-teal-100 text-primary border border-teal-200 px-2.5 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-printer-line"></i> Slip
                                </a>
                            </td>
                        </tr>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 px-4 font-mono text-xs font-bold text-gray-800">PC-0841</td>
                            <td class="py-3 px-4 text-xs">16 Feb 2026</td>
                            <td class="py-3 px-4 font-bold text-gray-800">Grace Atuhaire</td>
                            <td class="py-3 px-4 text-xs"><span class="bg-blue-50 text-blue-800 border border-blue-200 px-2 py-0.5 rounded text-[11px]">Refreshments</span></td>
                            <td class="py-3 px-4 text-xs text-gray-600">Tea & snacks for visiting school inspectors</td>
                            <td class="py-3 px-4 text-right font-bold text-red-600">- 60,000</td>
                            <td class="py-3 px-4 text-center"><span class="text-green-700 bg-green-50 px-2 py-0.5 rounded text-xs font-bold">Disbursed</span></td>
                            <td class="py-3 px-4 text-center">
                                <a href="pettycash.php?action=view&id=PC-0841" class="text-xs bg-teal-50 hover:bg-teal-100 text-primary border border-teal-200 px-2.5 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-printer-line"></i> Slip
                                </a>
                            </td>
                        </tr>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 px-4 font-mono text-xs font-bold text-gray-800">PC-0840</td>
                            <td class="py-3 px-4 text-xs">12 Feb 2026</td>
                            <td class="py-3 px-4 font-bold text-gray-800">Samson Plumbers</td>
                            <td class="py-3 px-4 text-xs"><span class="bg-orange-50 text-orange-800 border border-orange-200 px-2 py-0.5 rounded text-[11px]">Minor Repairs</span></td>
                            <td class="py-3 px-4 text-xs text-gray-600">Replaced leaking pipe valve in staff quarters</td>
                            <td class="py-3 px-4 text-right font-bold text-red-600">- 35,000</td>
                            <td class="py-3 px-4 text-center"><span class="text-green-700 bg-green-50 px-2 py-0.5 rounded text-xs font-bold">Disbursed</span></td>
                            <td class="py-3 px-4 text-center">
                                <a href="pettycash.php?action=view&id=PC-0840" class="text-xs bg-teal-50 hover:bg-teal-100 text-primary border border-teal-200 px-2.5 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-printer-line"></i> Slip
                                </a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

    </main>
</body>
</html>