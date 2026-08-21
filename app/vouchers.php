<?php
// Dynamic tab & action switching
$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$voucher_id = isset($_GET['id']) ? $_GET['id'] : 'PV-0319';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Payment Vouchers - School Loft</title>
  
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
                    <span class="text-primary opacity-100">Payment</span> Vouchers
                </h2>
                <p class="text-sm text-gray-500 mt-1">Manage supplier disbursements, budget allocation, and authorization audit controls</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <?php if ($action === 'new' || $action === 'view'): ?>
                    <a href="vouchers.php" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-arrow-left-line text-lg text-primary"></i> Back to All Vouchers
                    </a>
                <?php endif; ?>
                
                <?php if ($action === 'view'): ?>
                    <button onclick="window.print()" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-printer-line text-lg"></i> Print Voucher
                    </button>
                <?php elseif ($action !== 'new'): ?>
                    <a href="vouchers.php?action=new" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                        <i class="ri-add-line text-lg"></i> New Payment Voucher
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm no-print">
            <a href="accounting.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Dashboard</a>
            <a href="ledgers.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Student Ledgers</a>
            <a href="receipts.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Fee Receipts</a>
            <a href="vouchers.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Payment Vouchers</a>
            <a href="pettycash.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Petty Cash</a>
            <a href="bankrec.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Bank Rec</a>
            <a href="financials.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Income & Expense</a>
        </nav>

        <?php if ($action === 'new'): ?>
        <!-- ACTION MODE: CREATE NEW PAYMENT VOUCHER FORM -->
        <div class="bg-white p-6 sm:p-8 rounded-lg shadow-sm border border-gray-200 no-print">
            <div class="border-b border-gray-200 pb-4 mb-6">
                <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                    <i class="ri-file-paper-2-line text-primary"></i> Raise New Payment Voucher (PV)
                </h3>
                <p class="text-xs text-gray-500">Initiate disbursement request for supplier, contractor, or operational expenditure.</p>
            </div>

            <form action="vouchers.php?action=view" method="POST" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Voucher Number</label>
                        <input type="text" value="PV-0320" readonly class="w-full py-2 px-3 bg-gray-100 border border-gray-300 rounded font-mono text-sm font-bold text-gray-700 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Requisition Date</label>
                        <input type="date" value="<?php echo date('Y-m-d'); ?>" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Budget Allocation Line</label>
                        <select class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                            <option value="6001 - Scholastic Materials">6001 - Scholastic & Printing Materials</option>
                            <option value="6002 - Repairs & Maintenance">6002 - Repairs & Facilities Maintenance</option>
                            <option value="6003 - Laboratory Supplies">6003 - Science Lab Equipment & Supplies</option>
                            <option value="6004 - Staff Welfare & Catering">6004 - Staff Catering & Food Stocks</option>
                            <option value="6005 - Utilities">6005 - Utilities (Electricity & Water)</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Payee / Vendor Name</label>
                        <input type="text" placeholder="e.g. Kampala Stationery Ltd" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary font-bold">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Supplier Invoice / Ref No.</label>
                        <input type="text" placeholder="e.g. INV-99081" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Disbursement Mode</label>
                        <select class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                            <option value="Bank Cheque">Bank Cheque</option>
                            <option value="EFT / Direct Transfer">EFT / Direct Bank Transfer</option>
                            <option value="Cash Disbursement">Cash (Office Main Float)</option>
                            <option value="Mobile Money Corporate">Mobile Money Corporate</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Bank / Cheque No.</label>
                        <input type="text" placeholder="e.g. CHQ-00194" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Total Amount (UGX)</label>
                        <input type="number" placeholder="e.g. 1200000" class="w-full py-2 px-3 border border-gray-300 rounded text-sm font-bold text-red-600 focus:outline-none focus:border-primary">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Payment Particulars & Justification</label>
                    <textarea rows="3" placeholder="Detailed description of goods/services rendered..." class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary"></textarea>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-gray-200">
                    <a href="vouchers.php" class="px-4 py-2 border border-gray-300 rounded text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</a>
                    <button type="submit" class="px-6 py-2 bg-primary hover:bg-primary-dark text-white rounded text-sm font-medium shadow transition-colors flex items-center gap-1.5">
                        <i class="ri-check-line text-lg"></i> Save & Submit for Approval
                    </button>
                </div>
            </form>
        </div>

        <?php elseif ($action === 'view'): ?>
        <!-- ACTION MODE: FORMAL PAYMENT VOUCHER VIEW -->
        <div class="bg-white p-6 sm:p-10 rounded-lg shadow-sm border border-gray-200 max-w-4xl mx-auto print-border">
            
            <!-- Voucher Header -->
            <div class="border-b-2 border-gray-900 pb-4 mb-6 flex justify-between items-start">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 uppercase tracking-tight">School Loft Academy</h1>
                    <p class="text-xs text-gray-600">P.O. Box 7102, Kampala | Tel: +256 700 000 000</p>
                    <p class="text-xs text-gray-600 font-bold mt-0.5">DISBURSEMENT PAYMENT VOUCHER</p>
                </div>
                <div class="text-right">
                    <span class="text-xl font-mono font-black text-red-600 block">PV-0319</span>
                    <p class="text-xs text-gray-500">Date: <span class="font-bold text-gray-800">18 Feb 2026</span></p>
                    <p class="text-xs text-gray-500">Status: <span class="inline-block bg-green-50 text-green-700 border border-green-200 text-[10px] font-bold px-2 py-0.5 rounded uppercase">APPROVED & PAID</span></p>
                </div>
            </div>

            <!-- Voucher Meta Data Grid -->
            <div class="grid grid-cols-2 gap-4 bg-gray-50 p-4 rounded border border-gray-200 text-sm mb-6">
                <div>
                    <span class="block text-[11px] font-bold text-gray-500 uppercase">Paid To (Payee / Vendor)</span>
                    <span class="font-bold text-gray-900 text-base">Kampala Stationery Ltd</span>
                    <span class="block text-xs text-gray-600">Vendor Ref: <span class="font-mono font-bold">INV-99081</span></span>
                </div>
                <div>
                    <span class="block text-[11px] font-bold text-gray-500 uppercase">Budget Allocation Line</span>
                    <span class="font-bold text-gray-800">6001 - Scholastic & Printing Materials</span>
                    <span class="block text-xs text-gray-600">Disbursement Mode: <span class="font-semibold">Bank Cheque (#CHQ-00194)</span></span>
                </div>
            </div>

            <!-- Payment Line Breakdown Table -->
            <div class="mb-6">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-800 text-white text-xs uppercase font-semibold">
                            <th class="py-2.5 px-3">Particulars / Item Description</th>
                            <th class="py-2.5 px-3 w-20 text-center">Qty</th>
                            <th class="py-2.5 px-3 w-28 text-right">Unit Price</th>
                            <th class="py-2.5 px-3 w-32 text-right">Total (UGX)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-800">
                        <tr>
                            <td class="py-3 px-3">
                                <span class="font-bold block">A4 Examination Duplicating Paper Cartons</span>
                                <span class="text-xs text-gray-500">Term I End of Term Examinations Printing Supply</span>
                            </td>
                            <td class="py-3 px-3 text-center">40</td>
                            <td class="py-3 px-3 text-right font-mono text-xs">25,000</td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-gray-900">1,000,000</td>
                        </tr>
                        <tr>
                            <td class="py-3 px-3">
                                <span class="font-bold block">Heavy Duty Stencil Inks & Cartridges</span>
                                <span class="text-xs text-gray-500">Riso duplicator toner replacement</span>
                            </td>
                            <td class="py-3 px-3 text-center">2</td>
                            <td class="py-3 px-3 text-right font-mono text-xs">100,000</td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-gray-900">200,000</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="bg-gray-100 font-bold border-t-2 border-b-2 border-gray-800">
                            <td colspan="3" class="py-3 px-3 uppercase text-xs">Total Authorized Payable</td>
                            <td class="py-3 px-3 text-right font-mono text-xl text-red-600">UGX 1,200,000</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Words Representation -->
            <div class="p-3 bg-red-50/50 border border-red-200 rounded mb-8 text-sm">
                <span class="text-xs font-bold text-red-800 uppercase block">Amount in Words:</span>
                <span class="font-bold text-gray-800 italic">One Million Two Hundred Thousand Uganda Shillings Only</span>
            </div>

            <!-- Authorization & Approval Signatures -->
            <div class="grid grid-cols-3 gap-6 text-xs text-gray-600 pt-4 border-t border-gray-200">
                <div>
                    <p class="font-bold text-gray-700 uppercase mb-6">Prepared By (Bursar):</p>
                    <div class="border-b border-gray-400 w-full mb-1"></div>
                    <p>Sig & Date</p>
                </div>
                <div>
                    <p class="font-bold text-gray-700 uppercase mb-6">Verified (Auditor):</p>
                    <div class="border-b border-gray-400 w-full mb-1"></div>
                    <p>Sig & Date</p>
                </div>
                <div>
                    <p class="font-bold text-gray-700 uppercase mb-6">Authorized (Headteacher):</p>
                    <div class="border-b border-gray-400 w-full mb-1"></div>
                    <p>Sig & Stamp</p>
                </div>
            </div>

            <!-- Receiver Acknowledgment -->
            <div class="mt-8 pt-4 border-t border-dashed border-gray-300 text-xs text-gray-500 flex justify-between items-center">
                <div>
                    <span>Received By (Payee Signature): ________________________</span>
                </div>
                <div>
                    <span>Date Received: ____ / ____ / 2026</span>
                </div>
            </div>

        </div>

        <?php else: ?>
        <!-- LIST MODE: RECENT VOUCHERS AUDIT TABLE -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden no-print">
            <div class="bg-gray-100 px-4 py-3 border-b border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3">
                <span class="font-bold text-xs uppercase tracking-wide text-gray-700">Disbursement Audit Log</span>
                
                <div class="flex items-center gap-2 w-full sm:w-auto">
                    <input type="text" placeholder="Search voucher or vendor..." class="py-1 px-3 border border-gray-300 rounded text-xs focus:outline-none focus:border-primary w-full sm:w-64">
                    <button class="bg-gray-800 hover:bg-gray-900 text-white px-3 py-1 rounded text-xs font-medium">Filter</button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-28">Voucher No</th>
                            <th class="py-3 px-4 w-28">Date</th>
                            <th class="py-3 px-4">Payee / Supplier</th>
                            <th class="py-3 px-4">Budget Line</th>
                            <th class="py-3 px-4">Disbursement Mode</th>
                            <th class="py-3 px-4 text-right">Amount (UGX)</th>
                            <th class="py-3 px-4 text-center">Status</th>
                            <th class="py-3 px-4 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700">
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 px-4 font-mono text-xs font-bold text-gray-800">PV-0319</td>
                            <td class="py-3 px-4 text-xs">18 Feb 2026</td>
                            <td class="py-3 px-4 font-bold text-gray-800">Kampala Stationery Ltd</td>
                            <td class="py-3 px-4 text-xs">6001 - Printing Materials</td>
                            <td class="py-3 px-4 text-xs"><span class="bg-blue-50 text-blue-800 border border-blue-200 px-2 py-0.5 rounded text-[11px] font-bold">Cheque #CHQ-00194</span></td>
                            <td class="py-3 px-4 text-right font-bold text-red-600">- 1,200,000</td>
                            <td class="py-3 px-4 text-center"><span class="text-green-700 bg-green-50 px-2 py-0.5 rounded text-xs font-bold">Paid</span></td>
                            <td class="py-3 px-4 text-center">
                                <a href="vouchers.php?action=view&id=PV-0319" class="text-xs bg-teal-50 hover:bg-teal-100 text-primary border border-teal-200 px-2.5 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-eye-line"></i> View / Print
                                </a>
                            </td>
                        </tr>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 px-4 font-mono text-xs font-bold text-gray-800">PV-0318</td>
                            <td class="py-3 px-4 text-xs">14 Feb 2026</td>
                            <td class="py-3 px-4 font-bold text-gray-800">TotalEnergies Service Station</td>
                            <td class="py-3 px-4 text-xs">6005 - Generator Fuel</td>
                            <td class="py-3 px-4 text-xs"><span class="bg-teal-50 text-teal-800 border border-teal-200 px-2 py-0.5 rounded text-[11px] font-bold">EFT Transfer</span></td>
                            <td class="py-3 px-4 text-right font-bold text-red-600">- 850,000</td>
                            <td class="py-3 px-4 text-center"><span class="text-green-700 bg-green-50 px-2 py-0.5 rounded text-xs font-bold">Paid</span></td>
                            <td class="py-3 px-4 text-center">
                                <a href="vouchers.php?action=view&id=PV-0318" class="text-xs bg-teal-50 hover:bg-teal-100 text-primary border border-teal-200 px-2.5 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
                                    <i class="ri-eye-line"></i> View / Print
                                </a>
                            </td>
                        </tr>
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="py-3 px-4 font-mono text-xs font-bold text-gray-800">PV-0317</td>
                            <td class="py-3 px-4 text-xs">10 Feb 2026</td>
                            <td class="py-3 px-4 font-bold text-gray-800">Umeme Limited</td>
                            <td class="py-3 px-4 text-xs">6005 - Electricity Utility</td>
                            <td class="py-3 px-4 text-xs"><span class="bg-yellow-50 text-yellow-800 border border-yellow-200 px-2 py-0.5 rounded text-[11px] font-bold">Mobile Money</span></td>
                            <td class="py-3 px-4 text-right font-bold text-red-600">- 2,400,000</td>
                            <td class="py-3 px-4 text-center"><span class="text-yellow-700 bg-yellow-50 px-2 py-0.5 rounded text-xs font-bold">Pending Approval</span></td>
                            <td class="py-3 px-4 text-center">
                                <a href="vouchers.php?action=view&id=PV-0317" class="text-xs bg-teal-50 hover:bg-teal-100 text-primary border border-teal-200 px-2.5 py-1 rounded font-semibold transition-colors inline-flex items-center gap-1">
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