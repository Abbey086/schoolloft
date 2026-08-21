<?php
// Dynamic tab & action switching
$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$receipt_id = isset($_GET['id']) ? $_GET['id'] : 'RCT-8041';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Fee Receipts - School Loft</title>
  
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
                    <span class="text-primary opacity-100">Fee</span> Receipts
                </h2>
                <p class="text-sm text-gray-500 mt-1">Issue official cash and bank payment receipts, audit history, and print customer vouchers</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <?php if ($action === 'new' || $action === 'view'): ?>
                    <a href="receipts.php" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-arrow-left-line text-lg text-primary"></i> Back to All Receipts
                    </a>
                <?php endif; ?>
                
                <?php if ($action === 'view'): ?>
                    <button onclick="window.print()" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-printer-line text-lg"></i> Print Receipt
                    </button>
                <?php elseif ($action !== 'new'): ?>
                    <a href="receipts.php?action=new" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-add-line text-lg"></i> Issue New Receipt
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm no-print">
            <a href="accounting.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Dashboard</a>
            <a href="ledgers.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Student Ledgers</a>
            <a href="receipts.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Fee Receipts</a>
            <a href="vouchers.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Payment Vouchers</a>
            <a href="pettycash.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Petty Cash</a>
            <a href="bankrec.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Bank Rec</a>
            <a href="financials.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Income & Expense</a>
        </nav>

        <?php if ($action === 'new'): ?>
        <!-- ACTION MODE: ISSUE NEW RECEIPT FORM -->
        <div class="bg-white p-6 sm:p-8 rounded-lg shadow-sm border border-gray-200 no-print">
            <div class="border-b border-gray-200 pb-4 mb-6">
                <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                    <i class="ri-receipt-line text-primary"></i> Issue Official Fee Payment Receipt
                </h3>
                <p class="text-xs text-gray-500">Post payment credit to student general ledger account and generate printable voucher.</p>
            </div>

            <form action="receipts.php?action=view" method="POST" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Receipt Number</label>
                        <input type="text" value="RCT-8042" readonly class="w-full py-2 px-3 bg-gray-100 border border-gray-300 rounded font-mono text-sm font-bold text-gray-700 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Date of Payment</label>
                        <input type="date" value="<?php echo date('Y-m-d'); ?>" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Academic Term</label>
                        <select class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                            <option value="2026-T1" selected>2026 - Term I</option>
                            <option value="2026-T2">2026 - Term II</option>
                            <option value="2026-T3">2026 - Term III</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Select Student (Reg No. / Name)</label>
                        <select class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                            <option value="SL-2026-0412">Akello Sarah (SL-2026-0412) - Senior 4 East [Bal: UGX 600,000]</option>
                            <option value="SL-2026-0189">Mugisha Ivan (SL-2026-0189) - Senior 2 West [Bal: UGX 1,200,000]</option>
                            <option value="SL-2026-0501">Kato Paul (SL-2026-0501) - Senior 6 Arts [Bal: UGX 450,000]</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Payer Name (Parent / Guardian / Self)</label>
                        <input type="text" placeholder="e.g. Okello David" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Payment Method</label>
                        <select class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                            <option value="Bank Deposit">Bank Deposit Slip</option>
                            <option value="Direct Transfer">Direct Bank Transfer / EFT</option>
                            <option value="Mobile Money">Mobile Money (MTN/Airtel)</option>
                            <option value="Cash">Cash at Bursar Desk</option>
                            <option value="Bank Draft">Bank Draft / Check</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Bank / Transaction Ref No.</label>
                        <input type="text" placeholder="e.g. SLIP-88412 or Txn ID" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Amount Paid (UGX)</label>
                        <input type="number" placeholder="e.g. 600000" class="w-full py-2 px-3 border border-gray-300 rounded text-sm font-bold text-gray-900 focus:outline-none focus:border-primary">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Payment Remarks / Allocation Breakdown</label>
                    <textarea rows="2" placeholder="e.g. Final clearance for Term I Tuition and Lab Fee" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary"></textarea>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-200">
                    <a href="receipts.php" class="px-4 py-2 border border-gray-300 rounded text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</a>
                    <button type="submit" class="px-6 py-2 bg-primary hover:bg-primary-dark text-white rounded text-sm font-medium shadow transition-colors flex items-center gap-1.5">
                        <i class="ri-check-line text-lg"></i> Post & View Receipt
                    </button>
                </div>
            </form>
        </div>

        <?php elseif ($action === 'view'): ?>
        <!-- ACTION MODE: VIEW/PRINT FORMAL RECEIPT VOUCHER -->
        <div class="bg-white p-6 sm:p-10 rounded-lg shadow-sm border border-gray-200 max-w-4xl mx-auto print-border">
            
            <!-- Receipt Header -->
            <div class="border-b-2 border-gray-900 pb-4 mb-6 flex justify-between items-start">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 uppercase tracking-tight">School Loft Academy</h1>
                    <p class="text-xs text-gray-600">P.O. Box 7102, Kampala | Tel: +256 700 000 000</p>
                    <p class="text-xs text-gray-600 font-bold mt-0.5">OFFICIAL FEE PAYMENT RECEIPT</p>
                </div>
                <div class="text-right">
                    <span class="text-xl font-mono font-black text-primary block">RCT-8041</span>
                    <p class="text-xs text-gray-500">Date: <span class="font-bold text-gray-800">18 Feb 2026</span></p>
                    <p class="text-xs text-gray-500">Term: <span class="font-bold text-gray-800">2026 Term I</span></p>
                </div>
            </div>

            <!-- Receipt Meta Details Grid -->
            <div class="grid grid-cols-2 gap-4 bg-gray-50 p-4 rounded border border-gray-200 text-sm mb-6">
                <div>
                    <span class="block text-[11px] font-bold text-gray-500 uppercase">Received From (Student)</span>
                    <span class="font-bold text-gray-900 text-base">Akello Sarah</span>
                    <span class="block text-xs text-gray-600">Reg No: <span class="font-mono font-bold">SL-2026-0412</span> | Class: S.4 East</span>
                </div>
                <div>
                    <span class="block text-[11px] font-bold text-gray-500 uppercase">Payer / Guardian</span>
                    <span class="font-bold text-gray-800">Okello David</span>
                    <span class="block text-xs text-gray-600">Payment Ref: <span class="font-mono font-bold">STANBIC-TXN-99012</span></span>
                </div>
            </div>

            <!-- Payment Breakdown Table -->
            <div class="mb-6">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-800 text-white text-xs uppercase font-semibold">
                            <th class="py-2.5 px-3">Description / Fee Category</th>
                            <th class="py-2.5 px-3 w-36">Payment Mode</th>
                            <th class="py-2.5 px-3 w-36 text-right">Amount Paid</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-800">
                        <tr>
                            <td class="py-3 px-3">
                                <span class="font-bold block">Tuition & Functional Fees - Mid-Term Installment</span>
                                <span class="text-xs text-gray-500">Credited to Student Ledger Account (Ref: INV-2026-01)</span>
                            </td>
                            <td class="py-3 px-3 text-xs font-semibold">Direct Bank Transfer</td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-lg text-teal-800">UGX 850,000</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="bg-gray-100 font-bold border-t-2 border-b-2 border-gray-800">
                            <td colspan="2" class="py-3 px-3 uppercase text-xs">Total Amount Received</td>
                            <td class="py-3 px-3 text-right font-mono text-xl text-primary">UGX 850,000</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Words Representation & Ledger Status -->
            <div class="space-y-2 mb-6 text-sm">
                <div class="p-3 bg-teal-50 border border-teal-200 rounded">
                    <span class="text-xs font-bold text-teal-800 uppercase block">Amount in Words:</span>
                    <span class="font-bold text-gray-800 italic">Eight Hundred Fifty Thousand Uganda Shillings Only</span>
                </div>
                <div class="grid grid-cols-2 gap-4 text-xs pt-2">
                    <div class="p-2 border border-gray-200 rounded">
                        <span class="text-gray-500 uppercase block font-bold">Previous Balance:</span>
                        <span class="font-mono font-bold text-gray-800">UGX 1,450,000 DR</span>
                    </div>
                    <div class="p-2 border border-gray-200 rounded bg-red-50">
                        <span class="text-red-600 uppercase block font-bold">Remaining Balance:</span>
                        <span class="font-mono font-bold text-red-600">UGX 600,000 DR</span>
                    </div>
                </div>
            </div>

            <!-- Signatures -->
            <div class="pt-8 border-t border-gray-200 grid grid-cols-2 gap-8 text-xs text-gray-600">
                <div>
                    <p class="font-bold text-gray-700 uppercase mb-8">Issued By (Bursar):</p>
                    <div class="border-b border-gray-400 w-48 mb-1"></div>
                    <p>Accounts Officer Stamp</p>
                </div>
                <div class="text-right">
                    <p class="font-bold text-gray-700 uppercase mb-8">Official Stamp & Date:</p>
                    <div class="border-b border-gray-400 w-48 ml-auto mb-1"></div>
                    <p>School Loft Cashier Desk</p>
                </div>
            </div>

        </div>

        <?php else: ?>
        <!-- LIST MODE: RECENT RECEIPTS TABLE -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden no-print">
            <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3">
                <span class="font-bold text-xs uppercase tracking-wide text-gray-700">Official Receipt Audit History</span>
                
                <div class="flex items-center gap-2 w-full sm:w-auto">
                    <input type="text" placeholder="Search receipt or student..." class="py-1 px-3 border border-gray-300 rounded text-xs focus:outline-none focus:border-primary w-full sm:w-64">
                    <button class="bg-gray-800 hover:bg-gray-900 text-white px-3 py-1 rounded text-xs font-medium">Filter</button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-28">Receipt No</th>
                            <th class="py-3 px-4 w-28">Date</th>
                            <th class="py-3 px-4">Student Name</th>
                            <th class="py-3 px-4">Payer / Guardian</th>
                            <th class="py-3 px-4">Payment Method</th>
                            <th class="py-3 px-4 text-right">Amount (UGX)</th>
                            <th class="py-3 px-4 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700">
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 px-4 font-mono text-xs font-bold text-primary">RCT-8041</td>
                            <td class="py-3 px-4 text-xs">18 Feb 2026</td>
                            <td class="py-3 px-4 font-bold text-gray-800">Akello Sarah <span class="block text-xs font-normal text-gray-500">SL-2026-0412 (S.4E)</span></td>
                            <td class="py-3 px-4 text-xs">Okello David</td>
                            <td class="py-3 px-4 text-xs"><span class="bg-blue-50 text-blue-800 border border-blue-200 px-2 py-0.5 rounded text-[11px] font-bold">Bank Transfer</span></td>
                            <td class="py-3 px-4 text-right font-bold text-teal-800">+ 850,000</td>
                            <td class="py-3 px-4 text-center">
                                <a href="receipts.php?action=view&id=RCT-8041" class="text-xs bg-teal-50 hover:bg-teal-100 text-primary border border-teal-200 px-2.5 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-eye-line"></i> View / Print
                                </a>
                            </td>
                        </tr>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 px-4 font-mono text-xs font-bold text-primary">RCT-7102</td>
                            <td class="py-3 px-4 text-xs">28 Jan 2026</td>
                            <td class="py-3 px-4 font-bold text-gray-800">Akello Sarah <span class="block text-xs font-normal text-gray-500">SL-2026-0412 (S.4E)</span></td>
                            <td class="py-3 px-4 text-xs">Okello David</td>
                            <td class="py-3 px-4 text-xs"><span class="bg-teal-50 text-teal-800 border border-teal-200 px-2 py-0.5 rounded text-[11px] font-bold">Centenary Deposit</span></td>
                            <td class="py-3 px-4 text-right font-bold text-teal-800">+ 400,000</td>
                            <td class="py-3 px-4 text-center">
                                <a href="receipts.php?action=view&id=RCT-7102" class="text-xs bg-teal-50 hover:bg-teal-100 text-primary border border-teal-200 px-2.5 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-eye-line"></i> View / Print
                                </a>
                            </td>
                        </tr>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 px-4 font-mono text-xs font-bold text-primary">RCT-7099</td>
                            <td class="py-3 px-4 text-xs">25 Jan 2026</td>
                            <td class="py-3 px-4 font-bold text-gray-800">Mugisha Ivan <span class="block text-xs font-normal text-gray-500">SL-2026-0189 (S.2W)</span></td>
                            <td class="py-3 px-4 text-xs">Mugisha Peter</td>
                            <td class="py-3 px-4 text-xs"><span class="bg-yellow-50 text-yellow-800 border border-yellow-200 px-2 py-0.5 rounded text-[11px] font-bold">Mobile Money</span></td>
                            <td class="py-3 px-4 text-right font-bold text-teal-800">+ 650,000</td>
                            <td class="py-3 px-4 text-center">
                                <a href="receipts.php?action=view&id=RCT-7099" class="text-xs bg-teal-50 hover:bg-teal-100 text-primary border border-teal-200 px-2.5 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-eye-line"></i> View / Print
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