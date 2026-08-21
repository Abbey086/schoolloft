<?php
// Dynamic action routing
$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$account = isset($_GET['account']) ? $_GET['account'] : 'stanbic';

// Simulated Bank Reconciliation Metrics (UGX)
$cashbook_balance = 48250000;
$bank_statement_balance = 52100000;
$total_uncredited_deposits = 3500000; // Cash/Cheques deposited in bank but not yet reflected on statement
$total_uncleared_cheques = 7350000;   // Cheques issued to suppliers/staff not yet presented to bank
$adjusted_bank_balance = $bank_statement_balance + $total_uncredited_deposits - $total_uncleared_cheques;
$variance = $cashbook_balance - $adjusted_bank_balance;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Bank Reconciliation - School Loft</title>
  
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
                    <span class="text-primary opacity-100">Bank</span> Reconciliation
                </h2>
                <p class="text-sm text-gray-500 mt-1">Reconcile cashbook entries with bank statements, track uncleared cheques, and generate audit reports</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <?php if ($action === 'work' || $action === 'statement' || $action === 'import'): ?>
                    <a href="bankrec.php" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-arrow-left-line text-lg text-primary"></i> Back to Bank Rec Dashboard
                    </a>
                <?php endif; ?>

                <?php if ($action === 'statement'): ?>
                    <button onclick="window.print()" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-printer-line text-lg"></i> Print Reconciliation Statement
                    </button>
                <?php elseif ($action === 'list'): ?>
                    <a href="bankrec.php?action=import" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-upload-cloud-2-line text-lg text-primary"></i> Import Bank Statement
                    </a>
                    <a href="bankrec.php?action=work" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-checkbox-multiple-line text-lg"></i> Start Rec Session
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
            <a href="pettycash.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Petty Cash</a>
            <a href="bankrec.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Bank Rec</a>
            <a href="financials.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Income & Expense</a>
        </nav>

        <?php if ($action === 'import'): ?>
        <!-- ACTION MODE: IMPORT BANK STATEMENT CSV / MT940 -->
        <div class="bg-white p-6 sm:p-8 rounded-lg shadow-sm border border-gray-200 no-print max-w-4xl mx-auto">
            <div class="border-b border-gray-200 pb-4 mb-6">
                <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                    <i class="ri-file-upload-line text-primary"></i> Upload Electronic Bank Statement
                </h3>
                <p class="text-xs text-gray-500">Import CSV or Excel files directly from Stanbic, Centenary, or Equity internet banking portals.</p>
            </div>

            <form action="bankrec.php?action=work" method="POST" enctype="multipart/form-data" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Target School Bank Account</label>
                        <select class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary font-bold">
                            <option value="stanbic">Stanbic Bank - Main Operations (1039820019)</option>
                            <option value="centenary">Centenary Bank - School Fees Collection (310291004)</option>
                            <option value="equity">Equity Bank - Development Fund (1004291008)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Statement Period Ending</label>
                        <input type="date" value="<?php echo date('Y-m-d'); ?>" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                    </div>
                </div>

                <div class="border-2 border-dashed border-gray-300 rounded-lg p-8 text-center hover:border-primary transition-colors bg-gray-50/50">
                    <i class="ri-upload-cloud-line text-4xl text-gray-400 block mb-2"></i>
                    <p class="text-sm font-bold text-gray-700 mb-1">Drag & drop your statement file here, or click to browse</p>
                    <p class="text-xs text-gray-400">Supports CSV, XLS, XLSX, or OFX format (Max 10MB)</p>
                    <input type="file" class="hidden" id="file-upload">
                    <button type="button" onclick="document.getElementById('file-upload').click()" class="mt-4 px-4 py-2 bg-white border border-gray-300 rounded text-xs font-bold text-gray-700 shadow-sm hover:bg-gray-50">Choose File</button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Closing Balance on Statement (UGX)</label>
                        <input type="number" placeholder="e.g. 52100000" class="w-full py-2 px-3 border border-gray-300 rounded text-sm font-bold text-gray-800 focus:outline-none focus:border-primary">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Statement Reference / Page No.</label>
                        <input type="text" placeholder="e.g. STMT-2026-AUG-01" class="w-full py-2 px-3 border border-gray-300 rounded text-sm font-mono focus:outline-none focus:border-primary">
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-200">
                    <a href="bankrec.php" class="px-4 py-2 border border-gray-300 rounded text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</a>
                    <button type="submit" class="px-6 py-2 bg-primary hover:bg-primary-dark text-white rounded text-sm font-medium shadow transition-colors flex items-center gap-1.5">
                        <i class="ri-play-line text-lg"></i> Process & Match Transactions
                    </button>
                </div>
            </form>
        </div>

        <?php elseif ($action === 'work'): ?>
        <!-- ACTION MODE: ACTIVE RECONCILIATION WORKING SHEET -->
        <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200 no-print mb-6">
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center border-b border-gray-200 pb-4 mb-6 gap-4">
                <div>
                    <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                        <i class="ri-checkbox-multiple-line text-primary"></i> Active Reconciliation Session
                    </h3>
                    <p class="text-xs text-gray-500">Stanbic Operations Account (#1039820019) | Period Ended: <strong>31 Jul 2026</strong></p>
                </div>
                <div class="flex items-center gap-3">
                    <div class="text-right">
                        <span class="text-[11px] font-bold text-gray-400 uppercase block">Variance Unmatched</span>
                        <span class="text-lg font-mono font-bold <?php echo $variance == 0 ? 'text-green-600' : 'text-red-600'; ?>">
                            UGX <?php echo number_format($variance); ?>
                        </span>
                    </div>
                    <a href="bankrec.php?action=statement" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded text-xs font-bold shadow transition-colors flex items-center gap-1">
                        <i class="ri-file-text-line"></i> Generate Final Statement
                    </a>
                </div>
            </div>

            <!-- Matching Layout (Cashbook vs Bank Statement) -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                
                <!-- Cashbook Outstanding Section -->
                <div class="border border-gray-200 rounded p-4 bg-gray-50/50">
                    <div class="flex justify-between items-center mb-3">
                        <span class="text-xs font-bold uppercase text-gray-700 flex items-center gap-1.5">
                            <i class="ri-book-read-line text-primary"></i> Cashbook Outstanding Entries
                        </span>
                        <span class="text-xs font-mono font-bold text-gray-600">UGX <?php echo number_format($cashbook_balance); ?></span>
                    </div>

                    <div class="space-y-2 max-h-96 overflow-y-auto text-xs">
                        <!-- Item 1 -->
                        <div class="p-2.5 bg-white border border-gray-200 rounded flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <input type="checkbox" checked class="w-4 h-4 text-primary rounded focus:ring-primary">
                                <div>
                                    <span class="font-bold text-gray-800 block">Chq #CHQ-00194 - Kampala Stationery</span>
                                    <span class="text-[11px] text-gray-400">18 Feb 2026 | Payment Voucher PV-0319</span>
                                </div>
                            </div>
                            <span class="font-mono font-bold text-red-600">- 1,200,000</span>
                        </div>
                        <!-- Item 2 -->
                        <div class="p-2.5 bg-white border border-gray-200 rounded flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <input type="checkbox" class="w-4 h-4 text-primary rounded focus:ring-primary">
                                <div>
                                    <span class="font-bold text-gray-800 block">Chq #CHQ-00198 - Crested Water Supplies</span>
                                    <span class="text-[11px] text-gray-400">24 Jul 2026 | Payment Voucher PV-0312</span>
                                </div>
                            </div>
                            <span class="font-mono font-bold text-red-600">- 4,800,000</span>
                        </div>
                        <!-- Item 3 -->
                        <div class="p-2.5 bg-white border border-gray-200 rounded flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <input type="checkbox" class="w-4 h-4 text-primary rounded focus:ring-primary">
                                <div>
                                    <span class="font-bold text-gray-800 block">Direct Banking Deposit - S1 Fees Batch</span>
                                    <span class="text-[11px] text-gray-400">30 Jul 2026 | Receipt Batch REC-990</span>
                                </div>
                            </div>
                            <span class="font-mono font-bold text-green-600">+ 3,500,000</span>
                        </div>
                    </div>
                </div>

                <!-- Bank Statement Imports Section -->
                <div class="border border-gray-200 rounded p-4 bg-gray-50/50">
                    <div class="flex justify-between items-center mb-3">
                        <span class="text-xs font-bold uppercase text-gray-700 flex items-center gap-1.5">
                            <i class="ri-bank-line text-primary"></i> Imported Bank Statement Lines
                        </span>
                        <span class="text-xs font-mono font-bold text-gray-600">UGX <?php echo number_format($bank_statement_balance); ?></span>
                    </div>

                    <div class="space-y-2 max-h-96 overflow-y-auto text-xs">
                        <!-- Item 1 -->
                        <div class="p-2.5 bg-white border border-gray-200 rounded flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <input type="checkbox" checked class="w-4 h-4 text-primary rounded focus:ring-primary">
                                <div>
                                    <span class="font-bold text-gray-800 block">NSSF Direct Debit Contribution</span>
                                    <span class="text-[11px] text-gray-400">28 Jul 2026 | Ref: DD-NSSF-881</span>
                                </div>
                            </div>
                            <span class="font-mono font-bold text-red-600">- 2,150,000</span>
                        </div>
                        <!-- Item 2 -->
                        <div class="p-2.5 bg-white border border-gray-200 rounded flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <input type="checkbox" class="w-4 h-4 text-primary rounded focus:ring-primary">
                                <div>
                                    <span class="font-bold text-gray-800 block">Bank Service Charges & Ledger Fees</span>
                                    <span class="text-[11px] text-gray-400">31 Jul 2026 | Ref: SC-STANBIC-JUL</span>
                                </div>
                            </div>
                            <span class="font-mono font-bold text-red-600">- 145,000</span>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <?php elseif ($action === 'statement'): ?>
        <!-- ACTION MODE: FORMAL BANK RECONCILIATION STATEMENT -->
        <div class="bg-white p-6 sm:p-10 rounded-lg shadow-sm border border-gray-200 max-w-4xl mx-auto print-border">
            
            <!-- Statement Header -->
            <div class="border-b-2 border-gray-900 pb-4 mb-6 flex justify-between items-start">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 uppercase tracking-tight">School Loft Academy</h1>
                    <p class="text-xs text-gray-600">P.O. Box 7102, Kampala | Tel: +256 700 000 000</p>
                    <p class="text-xs text-gray-600 font-bold mt-0.5">BANK RECONCILIATION STATEMENT</p>
                </div>
                <div class="text-right">
                    <span class="text-xs font-mono font-bold text-gray-500 block">Period Ended: 31 Jul 2026</span>
                    <p class="text-xs text-gray-700 font-bold mt-1">Stanbic Bank Operations Account</p>
                    <p class="text-xs font-mono text-gray-500">Acc No: 1039820019</p>
                </div>
            </div>

            <!-- Reconciliation Computation Table -->
            <div class="mb-8">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-900 text-white text-xs uppercase font-semibold">
                            <th class="py-2.5 px-4">Particulars</th>
                            <th class="py-2.5 px-4 text-right w-44">Amount (UGX)</th>
                            <th class="py-2.5 px-4 text-right w-44">Net Total (UGX)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-800">
                        <!-- Balance per Cashbook -->
                        <tr class="bg-gray-50 font-bold">
                            <td class="py-3 px-4">Balance as per Cashbook (Ledger)</td>
                            <td class="py-3 px-4 text-right font-mono"></td>
                            <td class="py-3 px-4 text-right font-mono text-gray-900"><?php echo number_format($cashbook_balance); ?></td>
                        </tr>

                        <!-- ADD: Uncleared Cheques Issued -->
                        <tr>
                            <td class="py-3 px-4 pl-8">
                                <span class="font-bold block text-gray-900">ADD: Unpresented Cheques (Issued but not presented to Bank)</span>
                                <span class="text-xs text-gray-500 block">Cheque #CHQ-00198 - Crested Water Supplies (UGX 4,850,000)</span>
                                <span class="text-xs text-gray-500 block">Cheque #CHQ-00201 - TotalEnergies Fuel (UGX 2,500,000)</span>
                            </td>
                            <td class="py-3 px-4 text-right font-mono text-gray-700"><?php echo number_format($total_uncleared_cheques); ?></td>
                            <td class="py-3 px-4 text-right font-mono"></td>
                        </tr>

                        <!-- SUBTRACT: Uncredited Deposits -->
                        <tr>
                            <td class="py-3 px-4 pl-8">
                                <span class="font-bold block text-gray-900">LESS: Uncredited Deposits (In Transit / Direct Banking)</span>
                                <span class="text-xs text-gray-500 block">S1 Fees Direct Bank Deposit (Receipt Batch #REC-990)</span>
                            </td>
                            <td class="py-3 px-4 text-right font-mono text-gray-700">(<?php echo number_format($total_uncredited_deposits); ?>)</td>
                            <td class="py-3 px-4 text-right font-mono"></td>
                        </tr>

                        <!-- LESS: Bank Charges not in Cashbook -->
                        <tr>
                            <td class="py-3 px-4 pl-8">
                                <span class="font-bold block text-gray-900">LESS: Bank Service Charges & Commission</span>
                                <span class="text-xs text-gray-500 block">Ledger Maintenance & Excise Duty Charges for July 2026</span>
                            </td>
                            <td class="py-3 px-4 text-right font-mono text-gray-700">(145,000)</td>
                            <td class="py-3 px-4 text-right font-mono"></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="bg-teal-50/80 font-bold border-t-2 border-b-2 border-gray-900 text-gray-900">
                            <td class="py-3.5 px-4 uppercase text-xs font-black">Balance as per Bank Statement (Reconciled)</td>
                            <td class="py-3.5 px-4 text-right font-mono"></td>
                            <td class="py-3.5 px-4 text-right font-mono text-lg text-primary">UGX <?php echo number_format($adjusted_bank_balance); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Signatures Section -->
            <div class="grid grid-cols-2 gap-8 text-xs text-gray-600 pt-6 border-t border-gray-200">
                <div>
                    <p class="font-bold text-gray-700 uppercase mb-8">Prepared By (Bursar / Accountant):</p>
                    <div class="border-b border-gray-400 w-full mb-1"></div>
                    <p>Name, Signature & Date</p>
                </div>
                <div>
                    <p class="font-bold text-gray-700 uppercase mb-8">Approved By (Auditor / Headteacher):</p>
                    <div class="border-b border-gray-400 w-full mb-1"></div>
                    <p>Name, Signature & Stamp</p>
                </div>
            </div>

        </div>

        <?php else: ?>
        <!-- LIST MODE: SUMMARY DASHBOARD & RECONCILIATION LOG -->
        
        <!-- Metrics Bar -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6 no-print">
            <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                <span class="text-xs font-bold text-gray-500 uppercase block">Cashbook Balance</span>
                <span class="text-xl font-bold font-mono text-gray-800">UGX <?php echo number_format($cashbook_balance); ?></span>
                <span class="text-[11px] text-gray-400 block mt-0.5">System Ledger Balance</span>
            </div>

            <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                <span class="text-xs font-bold text-gray-500 uppercase block">Bank Statement Balance</span>
                <span class="text-xl font-bold font-mono text-primary">UGX <?php echo number_format($bank_statement_balance); ?></span>
                <span class="text-[11px] text-gray-400 block mt-0.5">Stanbic Bank Statement</span>
            </div>

            <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                <span class="text-xs font-bold text-gray-500 uppercase block">Unpresented Cheques</span>
                <span class="text-xl font-bold font-mono text-red-600">UGX <?php echo number_format($total_uncleared_cheques); ?></span>
                <span class="text-[11px] text-gray-400 block mt-0.5">2 Pending Cheques</span>
            </div>

            <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                <span class="text-xs font-bold text-gray-500 uppercase block">Uncredited Deposits</span>
                <span class="text-xl font-bold font-mono text-amber-600">UGX <?php echo number_format($total_uncredited_deposits); ?></span>
                <span class="text-[11px] text-gray-400 block mt-0.5">1 Deposit in Transit</span>
            </div>
        </div>

        <!-- Bank Accounts List Table -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden no-print">
            <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3">
                <span class="font-bold text-xs uppercase tracking-wide text-gray-700">School Bank Accounts & Rec Status</span>
                
                <div class="flex items-center gap-2 w-full sm:w-auto">
                    <input type="text" placeholder="Search account..." class="py-1 px-3 border border-gray-300 rounded text-xs focus:outline-none focus:border-primary w-full sm:w-48">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4">Bank & Account Name</th>
                            <th class="py-3 px-4 font-mono">Account No.</th>
                            <th class="py-3 px-4">Last Rec Date</th>
                            <th class="py-3 px-4 text-right">Cashbook (UGX)</th>
                            <th class="py-3 px-4 text-right">Bank Stmt (UGX)</th>
                            <th class="py-3 px-4 text-center">Status</th>
                            <th class="py-3 px-4 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700">
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 px-4 font-bold text-gray-800">
                                Stanbic Bank - Main Operations
                            </td>
                            <td class="py-3 px-4 font-mono text-xs">1039820019</td>
                            <td class="py-3 px-4 text-xs">31 Jul 2026</td>
                            <td class="py-3 px-4 text-right font-mono font-bold">48,250,000</td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-primary">52,100,000</td>
                            <td class="py-3 px-4 text-center">
                                <span class="text-amber-700 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded text-xs font-bold">Pending Clearance</span>
                            </td>
                            <td class="py-3 px-4 text-center space-x-1">
                                <a href="bankrec.php?action=work&account=stanbic" class="text-xs bg-primary hover:bg-primary-dark text-white px-2.5 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-checkbox-multiple-line"></i> Rec Session
                                </a>
                                <a href="bankrec.php?action=statement&account=stanbic" class="text-xs bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 px-2 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-file-text-line"></i> Statement
                                </a>
                            </td>
                        </tr>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 px-4 font-bold text-gray-800">
                                Centenary Bank - Fees Collection
                            </td>
                            <td class="py-3 px-4 font-mono text-xs">310291004</td>
                            <td class="py-3 px-4 text-xs">30 Jun 2026</td>
                            <td class="py-3 px-4 text-right font-mono font-bold">112,400,000</td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-primary">112,400,000</td>
                            <td class="py-3 px-4 text-center">
                                <span class="text-green-700 bg-green-50 border border-green-200 px-2 py-0.5 rounded text-xs font-bold">Reconciled</span>
                            </td>
                            <td class="py-3 px-4 text-center space-x-1">
                                <a href="bankrec.php?action=work&account=centenary" class="text-xs bg-primary hover:bg-primary-dark text-white px-2.5 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-checkbox-multiple-line"></i> Rec Session
                                </a>
                                <a href="bankrec.php?action=statement&account=centenary" class="text-xs bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 px-2 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-file-text-line"></i> Statement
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