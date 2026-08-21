<?php
declare(strict_types=1);
session_start();

require_once __DIR__ . '/../config.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    die('Database connection ($pdo) not available. Check config.php.');
}
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

// Ensure the storage directory exists
$uploadDir = __DIR__ . '/files/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

// Constant: 1.0 GB storage cap in bytes
define('MAX_STORAGE_BYTES', 1073741824); 

function str_field($arr, $key, string $default = ''): string
{
    return trim((string) ($arr[$key] ?? $default));
}

function require_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'] ?? '', (string) $sent)) {
        json_out(['ok' => false, 'error' => 'Invalid or expired session token. Please refresh the page.'], 419);
    }
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

if (empty($_SESSION['user_id'])) {
    header('Location: ../school_login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// Helper to format bytes into readable units
function formatBytes(int $bytes, int $precision = 2): string
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

$action = $_GET['action'] ?? $_POST['action'] ?? null;

if ($action !== null) {
    // API: Fetch Data, Metrics & Employees List
    if ($action === 'data') {
        // Fetch all documents with staff names
        $stmt = $pdo->prepare("
            SELECT d.*, e.full_name AS employee_name 
            FROM documents d 
            LEFT JOIN employees e ON d.employee_id = e.id 
            WHERE d.user_id = ? 
            ORDER BY d.id DESC
        ");
        $stmt->execute([$userId]);
        $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Fetch employees for dropdown
        $empStmt = $pdo->prepare("SELECT id, full_name FROM employees WHERE user_id = ? ORDER BY full_name ASC");
        $empStmt->execute([$userId]);
        $employees = $empStmt->fetchAll(PDO::FETCH_ASSOC);

        // Calculate storage used
        $sizeStmt = $pdo->prepare("SELECT COALESCE(SUM(file_size), 0) FROM documents WHERE user_id = ?");
        $sizeStmt->execute([$userId]);
        $usedStorage = (int) $sizeStmt->fetchColumn();

        // Calculate metric counts
        $totalFiles = count($documents);
        
        $expiringCount = 0;
        $pendingCount = 0;
        $today = date('Y-m-d');
        $thirtyDays = date('Y-m-d', strtotime('+30 days'));

        foreach ($documents as $doc) {
            if ($doc['status'] === 'pending') {
                $pendingCount++;
            }
            if (!empty($doc['expiry_date']) && $doc['expiry_date'] >= $today && $doc['expiry_date'] <= $thirtyDays) {
                $expiringCount++;
            }
        }

        json_out([
            'ok' => true,
            'documents' => $documents,
            'employees' => $employees,
            'stats' => [
                'total_files' => $totalFiles,
                'expiring_contracts' => $expiringCount,
                'pending_verification' => $pendingCount,
                'used_storage' => $usedStorage,
                'used_storage_formatted' => formatBytes($usedStorage),
                'max_storage_formatted' => '1.0 GB',
                'storage_percentage' => min(100, round(($usedStorage / MAX_STORAGE_BYTES) * 100, 1))
            ]
        ]);
    }

    // API: Upload Document with storage cap check and custom file rename
    if ($action === 'upload_document' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();

        $employeeId = (int) ($_POST['employee_id'] ?? 0);
        $category = str_field($_POST, 'category');
        $title = str_field($_POST, 'document_title');
        $expiryDate = str_field($_POST, 'expiry_date');
        $expiryDate = $expiryDate !== '' ? $expiryDate : null;

        if ($employeeId <= 0 || $category === '' || $title === '') {
            json_out(['ok' => false, 'error' => 'Please fill in all required fields.'], 422);
        }

        if (!isset($_FILES['file_upload']) || $_FILES['file_upload']['error'] !== UPLOAD_ERR_OK) {
            json_out(['ok' => false, 'error' => 'Please select a valid file to upload.'], 422);
        }

        $file = $_FILES['file_upload'];
        $fileSize = (int) $file['size'];

        // 1. Check current storage capacity against 1.0 GB limit
        $sizeStmt = $pdo->prepare("SELECT COALESCE(SUM(file_size), 0) FROM documents WHERE user_id = ?");
        $sizeStmt->execute([$userId]);
        $currentUsed = (int) $sizeStmt->fetchColumn();

        if (($currentUsed + $fileSize) > MAX_STORAGE_BYTES) {
            json_out([
                'ok' => false, 
                'error' => 'Upload failed. Exceeds max account storage quota of 1.0 GB. Free up space and try again.'
            ], 400);
        }

        // 2. Format and rename file (Title + Time)
        $origExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowedExts = ['pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg'];
        
        if (!in_array($origExt, $allowedExts, true)) {
            json_out(['ok' => false, 'error' => 'Unsupported file format. Allowed: PDF, DOC, DOCX, PNG, JPG.'], 422);
        }

        // Create clean filename slug from title and timestamp
        $cleanTitle = preg_replace('/[^a-zA-Z0-9_\-]/', '_', strtolower($title));
        $cleanTitle = trim(preg_replace('/_+/', '_', $cleanTitle), '_');
        $newFilename = sprintf('%s_%s.%s', $cleanTitle, time(), $origExt);
        $destination = $uploadDir . $newFilename;

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            json_out(['ok' => false, 'error' => 'Failed to save uploaded file to storage folder.'], 500);
        }

        // 3. Save database entry
        try {
            $stmt = $pdo->prepare("
                INSERT INTO documents 
                (user_id, employee_id, category, title, file_name, file_size, file_type, expiry_date, status, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
            ");
            $stmt->execute([
                $userId,
                $employeeId,
                $category,
                $title,
                $newFilename,
                $fileSize,
                strtoupper($origExt),
                $expiryDate
            ]);

            json_out(['ok' => true]);
        } catch (PDOException $e) {
            @unlink($destination); // Clean up orphaned file on DB failure
            json_out(['ok' => false, 'error' => 'Database failure saving record.'], 500);
        }
    }

    // API: Verify Document
    if ($action === 'verify_document' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $docId = (int) ($_POST['id'] ?? 0);

        $stmt = $pdo->prepare("UPDATE documents SET status = 'verified' WHERE id = ? AND user_id = ?");
        $stmt->execute([$docId, $userId]);

        json_out(['ok' => true]);
    }

    // Download Single File
    if ($action === 'download') {
        $docId = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM documents WHERE id = ? AND user_id = ?");
        $stmt->execute([$docId, $userId]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$doc) {
            die('File not found or access denied.');
        }

        $filePath = $uploadDir . $doc['file_name'];
        if (!file_exists($filePath)) {
            die('File does not exist on disk.');
        }

        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($doc['file_name']) . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($filePath));
        readfile($filePath);
        exit;
    }

    // API: Generate & Download ZIP Audit Pack
    if ($action === 'download_zip') {
        $stmt = $pdo->prepare("SELECT * FROM documents WHERE user_id = ?");
        $stmt->execute([$userId]);
        $docs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($docs)) {
            die('No document entries available to export.');
        }

        if (!class_exists('ZipArchive')) {
            die('PHP ZipArchive extension is required on your server.');
        }

        $zip = new ZipArchive();
        $zipName = sys_get_temp_dir() . '/audit_pack_' . $userId . '_' . time() . '.zip';

        if ($zip->open($zipName, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            die('Could not create ZIP archive.');
        }

        foreach ($docs as $d) {
            $fPath = $uploadDir . $d['file_name'];
            if (file_exists($fPath)) {
                $zip->addFile($fPath, $d['category'] . '/' . $d['file_name']);
            }
        }

        $zip->close();

        if (file_exists($zipName)) {
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="School_Loft_Audit_Pack_' . date('Y_m_d') . '.zip"');
            header('Content-Length: ' . filesize($zipName));
            readfile($zipName);
            @unlink($zipName);
            exit;
        }
        die('ZIP file generation failed.');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>School Loft - Document Center</title>
 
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
    .animate-fade-in-up { animation: fadeInUp 0.8s ease-out forwards; }
    .animate-fade-in { animation: fadeIn 0.8s ease-out forwards; }
    
    .table-row-hover:hover {
      background-color: rgba(20, 184, 166, 0.05);
    }
    .stat-card {
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .stat-card:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
    }
    .badge {
      padding: 0.25rem 0.6rem;
      border-radius: 9999px;
      font-size: 0.70rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
    }
    .badge-verified {
      background-color: #dcfce7;
      color: #15803d;
      border: 1px solid #bbf7d0;
    }
    .badge-pending {
      background-color: #fef3c7;
      color: #b45309;
      border: 1px solid #fde68a;
    }
    .badge-expiring {
      background-color: #fee2e2;
      color: #b91c1c;
      border: 1px solid #fecaca;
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
                    <span class="text-primary opacity-100">Document</span> Center
                </h2>
                <p class="text-sm text-gray-500 mt-1">Centralized repository for staff contracts, academic credentials, identity records, and tax forms</p>
            </div>
            <div class="flex items-center gap-2 self-start sm:self-auto">
                <a href="?action=download_zip" class="bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-3 py-2 rounded shadow-sm text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-folder-zip-line text-base text-amber-600"></i> Download Audit Pack (.ZIP)
                </a>
                <button onclick="openModal('upload-doc-modal')" class="bg-primary hover:bg-primary-dark text-white px-5 py-2 rounded shadow text-sm font-medium transition-colors flex items-center gap-1.5">
                    <i class="ri-upload-2-line text-lg"></i> Upload Document
                </button>
            </div>
        </div>

        <!-- Navigation Tabs for Employee Management -->
        <nav class="bg-gray-100 rounded flex overflow-x-auto border border-gray-300 mb-6 text-sm animate-fade-in">
            <a href="employees.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Employees Directory</a>
            <a href="payroll.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Payroll Management</a>
            <a href="leave_attendance.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Leave & Attendance</a>
            <a href="departments.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Departments & Roles</a>
            <a href="appraisals.php" class="p-3 border-r border-gray-300 hover:bg-primary hover:text-white text-gray-700 transition-colors whitespace-nowrap">Performance & Appraisals</a>
            <a href="document_center.php" class="p-3 bg-primary text-white font-semibold whitespace-nowrap">Document Center</a>
        </nav>

        <!-- Document Metrics -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
            <div class="stat-card bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
                <div class="text-xs text-gray-500 font-bold uppercase mb-1">Total Archived Files</div>
                <div class="text-2xl font-black text-gray-800"><span id="stat-total-files">0</span> <span class="text-xs font-normal text-gray-400">Files</span></div>
            </div>
            <div class="stat-card bg-amber-50 p-4 rounded-lg border border-amber-200 shadow-sm">
                <div class="text-xs text-amber-700 font-bold uppercase mb-1">Contracts Expiring Soon</div>
                <div class="text-2xl font-black text-amber-700"><span id="stat-expiring">0</span> Staff</div>
            </div>
            <div class="stat-card bg-blue-50 p-4 rounded-lg border border-blue-200 shadow-sm">
                <div class="text-xs text-blue-700 font-bold uppercase mb-1">Pending Verification</div>
                <div class="text-2xl font-black text-blue-700"><span id="stat-pending">0</span> Files</div>
            </div>
            <div class="stat-card bg-teal-50 p-4 rounded-lg border border-teal-200 shadow-sm">
                <div class="text-xs text-teal-800 font-bold uppercase mb-1">Storage Allocation</div>
                <div class="text-2xl font-black text-teal-800"><span id="stat-used-storage">0 MB</span> <span class="text-xs font-normal text-gray-500">/ 1.0 GB</span></div>
                <div class="w-full bg-gray-200 rounded-full h-1.5 mt-2">
                    <div id="storage-bar" class="bg-primary h-1.5 rounded-full" style="width: 0%"></div>
                </div>
            </div>
        </div>

        <!-- Filter & Search Controls -->
        <div class="bg-white p-4 rounded-t-lg shadow-sm border-t border-l border-r border-gray-200 animate-fade-in-up delay-100 flex flex-col md:flex-row gap-4 justify-between items-center">
            <div class="flex-1 w-full md:w-auto relative">
                <i class="ri-search-line absolute left-3 top-2.5 text-gray-400"></i>
                <input type="text" id="search-input" oninput="applyFilters()" placeholder="Search file title, staff member, or document category..." class="w-full pl-9 pr-4 py-2 border rounded text-sm bg-gray-50 focus:outline-none focus:border-primary">
            </div>
            <div class="flex flex-wrap gap-2 w-full md:w-auto">
                <select id="filter-category" onchange="applyFilters()" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">All Categories</option>
                    <option value="CONTRACT">Employment Contracts</option>
                    <option value="ACADEMIC">Academic Credentials</option>
                    <option value="IDENTITY">National ID & Passports</option>
                    <option value="TAX_NSSF">Tax / NSSF Forms</option>
                    <option value="MEDICAL">Medical Reports</option>
                    <option value="OTHER">Other / Misc</option>
                </select>
                <select id="filter-status" onchange="applyFilters()" class="border rounded px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:border-primary">
                    <option value="">Verification Status</option>
                    <option value="verified">Verified</option>
                    <option value="pending">Pending Audit</option>
                </select>
            </div>
        </div>

        <!-- Document Table -->
        <div class="bg-white rounded-b-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in-up delay-200">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-gray-600 text-xs uppercase font-semibold">
                            <th class="py-3 px-4 w-72">Document Title & File</th>
                            <th class="py-3 px-4">Associated Staff</th>
                            <th class="py-3 px-4">Category</th>
                            <th class="py-3 px-4">Upload / Expiry Date</th>
                            <th class="py-3 px-4 w-28 text-center">Status</th>
                            <th class="py-3 px-4 w-28 text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 text-gray-700" id="docs-tbody">
                    </tbody>
                </table>
            </div>
            
            <!-- Table Footer -->
            <div class="bg-gray-50 border-t border-gray-200 p-4 flex items-center justify-between text-xs text-gray-500">
                <div id="file-counter-info">Showing 0 entries</div>
            </div>
        </div>

    </main>

    <!-- Modal: Upload New Document -->
    <div id="upload-doc-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-xl overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-upload-cloud-2-line"></i> Upload Staff Document</h3>
                <button onclick="closeModal('upload-doc-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>
            
            <form id="process_upload_form" method="POST" enctype="multipart/form-data" class="p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="form-group md:col-span-2">
                        <label class="form-label">Assign to Staff Member *</label>
                        <select name="employee_id" id="upload_employee_id" required class="form-input">
                            <option value="">Select Staff Member...</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Document Category *</label>
                        <select name="category" required class="form-input">
                            <option value="CONTRACT">Employment Contract</option>
                            <option value="ACADEMIC">Academic Credential / Transcripts</option>
                            <option value="IDENTITY">National ID / Passport / Visa</option>
                            <option value="TAX_NSSF">TAX (URA) / NSSF Certificate</option>
                            <option value="MEDICAL">Medical Clearance Form</option>
                            <option value="OTHER">Other / Miscellaneous</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Expiration Date (If applicable)</label>
                        <input type="date" name="expiry_date" class="form-input">
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="form-label">Document Title / Display Name *</label>
                        <input type="text" name="document_title" required placeholder="e.g. Master's Degree Certificate" class="form-input">
                    </div>

                    <div class="form-group md:col-span-2">
                        <label class="form-label">Select File (PDF, DOCX, PNG, JPG) *</label>
                        <div class="border-2 border-dashed border-gray-300 rounded-lg p-4 text-center bg-gray-50 hover:bg-gray-100 transition-colors cursor-pointer relative">
                            <i class="ri-cloud-upload-line text-3xl text-gray-400 block mb-1"></i>
                            <span class="text-xs font-semibold text-gray-600 block">Click to select file or drag & drop</span>
                            <input type="file" name="file_upload" required class="mt-2 text-xs text-gray-500 w-full">
                        </div>
                    </div>

                    <p class="text-red-500 text-xs hidden md:col-span-2" id="upload-error"></p>
                </div>

                <div class="flex justify-end gap-3 pt-6 mt-2 border-t border-gray-100">
                    <button type="button" onclick="closeModal('upload-doc-modal')" class="px-4 py-2 border rounded text-sm text-gray-600 font-medium hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit" id="upload-submit-btn" class="px-5 py-2 bg-primary text-white rounded text-sm font-bold hover:bg-primary-dark transition-colors shadow-sm">Save & Upload</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: View Info -->
    <div id="view-doc-modal" class="fixed inset-0 bg-black bg-opacity-60 hidden z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-xl w-full max-w-md overflow-hidden animate-fade-in-up">
            <div class="bg-primary px-6 py-4 flex justify-between items-center text-white">
                <h3 class="font-bold text-lg flex items-center gap-2"><i class="ri-file-info-line"></i> Document Overview</h3>
                <button onclick="closeModal('view-doc-modal')" class="text-white hover:text-gray-200 transition-colors"><i class="ri-close-line text-xl"></i></button>
            </div>
            <div class="p-6 space-y-4 text-sm">
                <div>
                    <span class="text-xs font-bold text-gray-400 uppercase">Document Title</span>
                    <div class="font-bold text-gray-800 text-base" id="info-title">-</div>
                </div>
                <div>
                    <span class="text-xs font-bold text-gray-400 uppercase">Assigned Employee</span>
                    <div class="font-semibold text-gray-700" id="info-employee">-</div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <span class="text-xs font-bold text-gray-400 uppercase">Category</span>
                        <div class="text-gray-800 font-semibold" id="info-category">-</div>
                    </div>
                    <div>
                        <span class="text-xs font-bold text-gray-400 uppercase">File Size</span>
                        <div class="text-gray-800 font-mono text-xs" id="info-size">-</div>
                    </div>
                </div>
                <div>
                    <span class="text-xs font-bold text-gray-400 uppercase">Saved Filename</span>
                    <div class="font-mono text-xs text-gray-600 bg-gray-100 p-2 rounded break-all" id="info-filename">-</div>
                </div>
            </div>
            <div class="bg-gray-50 px-6 py-3 border-t border-gray-200 flex justify-end">
                <button onclick="closeModal('view-doc-modal')" class="px-4 py-1.5 bg-gray-200 text-gray-700 rounded text-xs font-bold hover:bg-gray-300">Close</button>
            </div>
        </div>
    </div>

    <script>
        const CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
        let globalDocs = [];
        let globalEmployees = [];

        function openModal(id) {
            document.getElementById(id).classList.remove('hidden');
        }

        function closeModal(id) {
            document.getElementById(id).classList.add('hidden');
        }

        async function api(action, opts = {}) {
            const isPost = !!opts.body;
            const url = isPost ? `?action=${encodeURIComponent(action)}` : `?action=${encodeURIComponent(action)}${opts.query || ''}`;
            const res = await fetch(url, {
                method: isPost ? 'POST' : 'GET',
                headers: isPost ? { 'X-CSRF-Token': CSRF_TOKEN } : {},
                body: opts.body,
            });
            let data;
            try { data = await res.json(); } catch { data = { ok: false, error: 'Unexpected server response.' }; }
            return data;
        }

        function formatBytesJS(bytes) {
            if (bytes === 0) return '0 B';
            const k = 1024;
            const sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        async function loadData() {
            const response = await api('data');
            if (!response.ok) {
                console.error(response.error || 'Failed to load document center data.');
                return;
            }

            globalDocs = response.documents || [];
            globalEmployees = response.employees || [];

            // Update stats
            document.getElementById('stat-total-files').textContent = response.stats.total_files;
            document.getElementById('stat-expiring').textContent = response.stats.expiring_contracts;
            document.getElementById('stat-pending').textContent = response.stats.pending_verification;
            document.getElementById('stat-used-storage').textContent = response.stats.used_storage_formatted;
            document.getElementById('storage-bar').style.width = `${response.stats.storage_percentage}%`;

            // Populate employee select options
            const empSelect = document.getElementById('upload_employee_id');
            empSelect.innerHTML = '<option value="">Select Staff Member...</option>' + 
                globalEmployees.map(e => `<option value="${e.id}">${e.full_name}</option>`).join('');

            applyFilters();
        }
        loadData();

        function applyFilters() {
            const query = document.getElementById('search-input').value.toLowerCase().trim();
            const category = document.getElementById('filter-category').value;
            const status = document.getElementById('filter-status').value;

            const filtered = globalDocs.filter(d => {
                const matchesQuery = (d.title && d.title.toLowerCase().includes(query)) ||
                                     (d.employee_name && d.employee_name.toLowerCase().includes(query)) ||
                                     (d.file_name && d.file_name.toLowerCase().includes(query));
                const matchesCategory = category === '' || d.category === category;
                const matchesStatus = status === '' || d.status === status;

                return matchesQuery && matchesCategory && matchesStatus;
            });

            renderDocsTable(filtered);
        }

        function getFileIcon(type) {
            const t = (type || '').toUpperCase();
            if (t === 'PDF') return '<i class="ri-file-pdf-fill text-2xl text-red-500 shrink-0"></i>';
            if (['PNG', 'JPG', 'JPEG'].includes(t)) return '<i class="ri-file-image-fill text-2xl text-blue-500 shrink-0"></i>';
            if (['DOC', 'DOCX'].includes(t)) return '<i class="ri-file-word-fill text-2xl text-blue-600 shrink-0"></i>';
            return '<i class="ri-file-unknow-fill text-2xl text-gray-400 shrink-0"></i>';
        }

        function renderDocsTable(docs) {
            const tbody = document.getElementById('docs-tbody');
            if (docs.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="py-8 text-center text-gray-400 italic">No document files found.</td></tr>';
                document.getElementById('file-counter-info').textContent = 'Showing 0 entries';
                return;
            }

            let html = '';
            docs.forEach(d => {
                const icon = getFileIcon(d.file_type);
                const isVerified = d.status === 'verified';
                const statusBadge = isVerified 
                    ? '<span class="badge badge-verified"><i class="ri-checkbox-circle-fill"></i> Verified</span>'
                    : '<span class="badge badge-pending"><i class="ri-time-line"></i> Pending</span>';

                const verifyButton = !isVerified 
                    ? `<button onclick="verifyDoc(${d.id})" class="text-gray-400 hover:text-emerald-600 transition-colors" title="Verify File"><i class="ri-shield-check-line text-lg"></i></button>`
                    : '';

                html += `
                    <tr class="table-row-hover transition-colors">
                        <td class="py-3 px-4">
                            <div class="flex items-center gap-3">
                                ${icon}
                                <div>
                                    <div class="font-bold text-gray-900 truncate max-w-xs" title="${d.title}">${d.title}</div>
                                    <div class="font-mono text-[10px] text-gray-400">${formatBytesJS(d.file_size)} • ${d.file_type} File</div>
                                </div>
                            </div>
                        </td>
                        <td class="py-3 px-4">
                            <div class="font-bold text-gray-800">${d.employee_name || 'Unassigned'}</div>
                        </td>
                        <td class="py-3 px-4">
                            <span class="bg-gray-100 text-gray-800 px-2 py-0.5 rounded text-xs font-semibold uppercase">${d.category}</span>
                        </td>
                        <td class="py-3 px-4">
                            <div class="font-semibold text-gray-800">Uploaded: ${d.created_at ? d.created_at.substring(0, 10) : 'N/A'}</div>
                            <div class="text-xs text-gray-400">${d.expiry_date ? 'Expires: ' + d.expiry_date : 'No Expiry'}</div>
                        </td>
                        <td class="py-3 px-4 text-center">
                            ${statusBadge}
                        </td>
                        <td class="py-3 px-4 text-center">
                            <div class="flex items-center justify-center gap-2">
                                <a href="?action=download&id=${d.id}" class="text-gray-400 hover:text-primary transition-colors" title="Download File">
                                    <i class="ri-download-2-line text-lg"></i>
                                </a>
                                ${verifyButton}
                                <button onclick="viewDocInfo(${d.id})" class="text-gray-400 hover:text-primary transition-colors" title="View Document Info">
                                    <i class="ri-eye-line text-lg"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            });

            tbody.innerHTML = html;
            document.getElementById('file-counter-info').textContent = `Showing ${docs.length} document entries`;
        }

        async function verifyDoc(id) {
            const fd = new FormData();
            fd.append('id', id);

            const res = await api('verify_document', { body: fd });
            if (res.ok) {
                loadData();
            } else {
                alert(res.error || 'Failed to verify file.');
            }
        }

        function viewDocInfo(id) {
            const doc = globalDocs.find(d => d.id == id);
            if (!doc) return;

            document.getElementById('info-title').textContent = doc.title;
            document.getElementById('info-employee').textContent = doc.employee_name || 'Unassigned';
            document.getElementById('info-category').textContent = doc.category;
            document.getElementById('info-size').textContent = formatBytesJS(doc.file_size);
            document.getElementById('info-filename').textContent = doc.file_name;

            openModal('view-doc-modal');
        }

        // Handle File Upload Form Submission
        document.getElementById('process_upload_form').addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const errorBox = document.getElementById('upload-error');
            const submitBtn = document.getElementById('upload-submit-btn');

            errorBox.classList.add('hidden');
            submitBtn.disabled = true;
            submitBtn.textContent = 'Uploading...';

            const fd = new FormData(ev.target);
            const res = await api('upload_document', { body: fd });

            submitBtn.disabled = false;
            submitBtn.textContent = 'Save & Upload';

            if (!res.ok) {
                errorBox.textContent = res.error || 'Could not complete upload.';
                errorBox.classList.remove('hidden');
                return;
            }

            ev.target.reset();
            closeModal('upload-doc-modal');
            loadData();
        });
    </script>
</body>
</html>