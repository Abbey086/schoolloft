<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Income & Expense Statement - School Loft</title>
  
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
                    <span class="text-primary opacity-100">Income &</span> Expenses
                </h2>
                <p class="text-sm text-gray-500 mt-1">General financial statement, revenue streams, and operational expense audit</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <button onclick="window.print()" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-printer-line text-lg text-primary"></i> Print Statement
                </button>
                <a href="vouchers.php?action=new" class="bg-primary hover:bg-primary-dark text-white px-4 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-add-line text-lg"></i> Record Transaction
                </a>
            </div>
        </div>

        <!-- Navigation Tabs -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm no-print">
            <a href="accounting.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Dashboard</a>
            <a href="ledgers.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Student Ledgers</a>
            <a href="receipts.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Fee Receipts</a>
            <a href="vouchers.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Payment Vouchers</a>
            <a href="pettycash.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Petty Cash</a>
            <a href="bankrec.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Bank Rec</a>
            <a href="financials.php" class="p-3 border-r border-gray-300 bg-primary text-white font-semibold whitespace-nowrap">Income & Expense</a>
        </nav>

        <!-- Filters & Search Bar -->
        <div class="bg-white p-4 rounded-lg shadow-sm border border-gray-200 mb-6 no-print">
            <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Academic Period</label>
                    <select name="term" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                        <option value="2026-T1" selected>2026 - Term I</option>
                        <option value="2026-T2">2026 - Term II</option>
                        <option value="2025-ALL">2025 - Full Year</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Transaction Category</label>
                    <select name="category" class="w-full py-2 px-3 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                        <option value="all" selected>All Accounts</option>
                        <option value="income">Income Only</option>
                        <option value="expense">Expenses Only</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Search Description / Ref</label>
                    <div class="relative">
                        <i class="ri-search-line absolute left-3 top-2.5 text-gray-400"></i>
                        <input type="text" name="search" placeholder="e.g. Tuition, Salaries..." class="w-full pl-9 pr-3 py-2 border border-gray-300 rounded text-sm focus:outline-none focus:border-primary">
                    </div>
                </div>
                <div class="flex items-end">
                    <button type="submit" class="w-full bg-gray-800 hover:bg-gray-900 text-white font-medium py-2 px-4 rounded text-sm transition-colors flex items-center justify-center gap-1.5">
                        <i class="ri-filter-3-line"></i> Filter Statement
                    </button>
                </div>
            </form>
        </div>

        <!-- Formal Financial Statement Document -->
        <div class="bg-white p-6 sm:p-8 rounded-lg shadow-sm border border-gray-200">
            
            <!-- Document Header -->
            <div class="border-b-2 border-gray-800 pb-6 mb-6 flex flex-col sm:flex-row justify-between items-start gap-4">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 uppercase tracking-tight">School Loft Academy</h1>
                    <p class="text-xs text-gray-600">P.O. Box 7102, Kampala | Tel: +256 700 000 000</p>
                    <p class="text-xs text-gray-600">Department of Finance & Accounts</p>
                </div>
                <div class="sm:text-right">
                    <span class="inline-block bg-teal-50 text-primary border border-teal-200 text-xs font-bold px-2.5 py-1 rounded uppercase tracking-wider mb-1">Income & Expense Statement</span>
                    <p class="text-xs text-gray-500">Date Generated: <span class="font-bold text-gray-700"><?php echo date('d M Y'); ?></span></p>
                    <p class="text-xs text-gray-500">Fiscal Status: <span class="text-teal-600 font-bold">Surplus Position</span></p>
                </div>
            </div>

            <!-- Account Meta Details -->
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 bg-gray-50 p-4 rounded border border-gray-200 mb-6 text-sm">
                <div>
                    <span class="block text-[11px] font-bold text-gray-500 uppercase">Statement Period</span>
                    <span class="font-bold text-gray-800 text-base">Term I - 2026</span>
                </div>
                <div>
                    <span class="block text-[11px] font-bold text-gray-500 uppercase">Accounting Method</span>
                    <span class="font-mono font-bold text-gray-800">Accrual Basis</span>
                </div>
                <div>
                    <span class="block text-[11px] font-bold text-gray-500 uppercase">Currency</span>
                    <span class="font-bold text-gray-800">UGX (Ugandan Shilling)</span>
                </div>
                <div>
                    <span class="block text-[11px] font-bold text-gray-500 uppercase">Auditor / Officer</span>
                    <span class="font-bold text-gray-800">Bursar Office (#FIN-01)</span>
                </div>
            </div>

            <!-- Summary Statement Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                <div class="border border-teal-200 p-3 rounded bg-teal-50/50">
                    <span class="text-xs font-bold text-teal-700 uppercase block">Total Revenue (Income)</span>
                    <span class="text-xl font-bold text-teal-800">UGX 145,200,000</span>
                </div>
                <div class="border border-red-200 p-3 rounded bg-red-50/50">
                    <span class="text-xs font-bold text-red-600 uppercase block">Total Operational Expenses</span>
                    <span class="text-xl font-bold text-red-700">UGX 82,450,000</span>
                </div>
                <div class="border border-gray-200 p-3 rounded bg-gray-50">
                    <span class="text-xs font-bold text-gray-600 uppercase block">Net Operating Surplus</span>
                    <span class="text-xl font-black text-gray-900">UGX 62,750,000</span>
                </div>
            </div>

            <!-- Financials Table -->
            <div class="overflow-x-auto mb-6">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-800 text-white text-xs uppercase font-semibold">
                            <th class="py-2.5 px-3 w-28">Date</th>
                            <th class="py-2.5 px-3 w-28">Ref No.</th>
                            <th class="py-2.5 px-3 w-40">Category</th>
                            <th class="py-2.5 px-3">Description / Details</th>
                            <th class="py-2.5 px-3 w-32 text-right">Income (UGX)</th>
                            <th class="py-2.5 px-3 w-32 text-right">Expense (UGX)</th>
                            <th class="py-2.5 px-3 w-32 text-right">Net Position</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700 font-sans">
                        
                        <!-- Row 1: Income -->
                        <tr class="bg-teal-50/20">
                            <td class="py-2.5 px-3 text-xs">10/01/2026</td>
                            <td class="py-2.5 px-3 font-mono text-xs font-bold text-primary">REV-2026-01</td>
                            <td class="py-2.5 px-3 text-xs font-semibold text-gray-600">Tuition Fees</td>
                            <td class="py-2.5 px-3">
                                Term I Student Tuition Collections
                                <span class="block text-[11px] text-gray-500">Bank deposits & direct transfer receipts</span>
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-teal-800">110,000,000</td>
                            <td class="py-2.5 px-3 text-right font-mono text-gray-400">-</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-teal-800">+110,000,000</td>
                        </tr>

                        <!-- Row 2: Income -->
                        <tr class="bg-teal-50/20">
                            <td class="py-2.5 px-3 text-xs">12/01/2026</td>
                            <td class="py-2.5 px-3 font-mono text-xs font-bold text-primary">REV-2026-02</td>
                            <td class="py-2.5 px-3 text-xs font-semibold text-gray-600">Boarding & Welfare</td>
                            <td class="py-2.5 px-3">
                                Boarders Support & Facility Fees
                                <span class="block text-[11px] text-gray-500">Term I boarding accommodation revenue</span>
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-teal-800">35,200,000</td>
                            <td class="py-2.5 px-3 text-right font-mono text-gray-400">-</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-teal-800">+145,200,000</td>
                        </tr>

                        <!-- Row 3: Expense -->
                        <tr>
                            <td class="py-2.5 px-3 text-xs">25/01/2026</td>
                            <td class="py-2.5 px-3 font-mono text-xs font-bold text-gray-700">PV-2026-081</td>
                            <td class="py-2.5 px-3 text-xs font-semibold text-gray-600">Payroll & Wages</td>
                            <td class="py-2.5 px-3">
                                Staff Monthly Salaries & Allowances
                                <span class="block text-[11px] text-gray-500">January teaching & non-teaching payroll</span>
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono text-gray-400">-</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-red-600">48,000,000</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-teal-800">+97,200,000</td>
                        </tr>

                        <!-- Row 4: Expense -->
                        <tr>
                            <td class="py-2.5 px-3 text-xs">02/02/2026</td>
                            <td class="py-2.5 px-3 font-mono text-xs font-bold text-gray-700">PV-2026-094</td>
                            <td class="py-2.5 px-3 text-xs font-semibold text-gray-600">Food & Catering</td>
                            <td class="py-2.5 px-3">
                                Bulk Kitchen Supplies & Provisions
                                <span class="block text-[11px] text-gray-500">Posho, beans, & general dining inventory</span>
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono text-gray-400">-</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-red-600">22,150,000</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-teal-800">+75,050,000</td>
                        </tr>

                        <!-- Row 5: Expense -->
                        <tr>
                            <td class="py-2.5 px-3 text-xs">14/02/2026</td>
                            <td class="py-2.5 px-3 font-mono text-xs font-bold text-gray-700">PV-2026-110</td>
                            <td class="py-2.5 px-3 text-xs font-semibold text-gray-600">Utilities</td>
                            <td class="py-2.5 px-3">
                                Electricity & Water Monthly Invoices
                                <span class="block text-[11px] text-gray-500">Umeme Power & NWSC Water billing</span>
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono text-gray-400">-</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-red-600">12,300,000</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-teal-800">+62,750,000</td>
                        </tr>

                    </tbody>
                    
                    <!-- Total Reconciliation Footer -->
                    <tfoot>
                        <tr class="bg-gray-100 font-bold border-t-2 border-b-2 border-gray-800 text-gray-900">
                            <td colspan="4" class="py-3 px-3 uppercase text-xs">Totals & Net Period Surplus</td>
                            <td class="py-3 px-3 text-right font-mono text-teal-800">145,200,000</td>
                            <td class="py-3 px-3 text-right font-mono text-red-600">82,450,000</td>
                            <td class="py-3 px-3 text-right font-mono text-teal-800">+62,750,000</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Authorization & Audit Footer -->
            <div class="mt-8 pt-6 border-t border-gray-200 grid grid-cols-2 gap-8 text-xs text-gray-600">
                <div>
                    <p class="font-bold text-gray-700 uppercase mb-8">Prepared By (Bursar):</p>
                    <div class="border-b border-gray-400 w-48 mb-1"></div>
                    <p>Signature & Official Stamp</p>
                </div>
                <div class="text-right">
                    <p class="font-bold text-gray-700 uppercase mb-8">Approved By (Headteacher):</p>
                    <div class="border-b border-gray-400 w-48 ml-auto mb-1"></div>
                    <p>Signature & Date</p>
                </div>
            </div>

        </div>

    </main>
</body>
</html>