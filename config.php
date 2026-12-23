<?php
// Database configuration
// DB_TYPE=mysql uses MySQL database name `voltes_v`.
// DB_TYPE=sqlite uses SQLite file `voltes_v.db` as a fallback.
define('DB_TYPE', getenv('DB_TYPE') ?: 'mysql');
define('DB_NAME', getenv('DB_NAME') ?: 'voltes_v.db');

// MySQL configuration
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: 3306);
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASSWORD', getenv('DB_PASSWORD') ?: '');
define('MYSQL_DATABASE', getenv('MYSQL_DATABASE') ?: 'voltes_v');
define('DB_NAME_MON', getenv('DB_NAME_MON') ?: MYSQL_DATABASE);
define('DB_HOST_MON', getenv('DB_HOST_MON') ?: DB_HOST);
define('DB_USER_MON', getenv('DB_USER_MON') ?: DB_USER);
define('DB_PASS_MON', getenv('DB_PASS_MON') ?: DB_PASSWORD);

// Admin credentials
define('DEFAULT_ADMIN_USERNAME', getenv('DEFAULT_ADMIN_USERNAME') ?: 'itadmin');
define('DEFAULT_ADMIN_EMAIL', getenv('DEFAULT_ADMIN_EMAIL') ?: 'itadmin@company.com');
define('DEFAULT_ADMIN_PASSWORD', getenv('DEFAULT_ADMIN_PASSWORD') ?: 'Admin123!');
define('SUPER_IT_USERNAME', getenv('SUPER_IT_USERNAME') ?: 'Super_IT');
define('SUPER_IT_EMAIL', getenv('SUPER_IT_EMAIL') ?: 'superit@company.com');
// Set this ONCE to the Super IT password you want, let the account be created, then clear it back to ''.
define('SUPER_IT_PASSWORD', getenv('SUPER_IT_PASSWORD') ?: '');

// Session configuration
define('SESSION_NAME', 'IT_ASSET_SESSION');

// Upload configuration
define('UPLOAD_DIR', __DIR__ . '/uploads');
if (!is_dir(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0755, true);
}

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_start();
}

// Get database connection
function get_db() {
    static $pdo = null;
    
    if ($pdo !== null) {
        return $pdo;
    }
    
    try {
        if (DB_TYPE === 'mysql') {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . MYSQL_DATABASE;
            $pdo = new PDO($dsn, DB_USER, DB_PASSWORD);
        } else {
            $dsn = "sqlite:" . __DIR__ . "/" . DB_NAME;
            $pdo = new PDO($dsn);
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch (Exception $e) {
        die("Database connection failed: " . $e->getMessage());
    }
}

function generate_request_code(PDO $pdo, string $request_date): string {
    $date = DateTime::createFromFormat('Y-m-d', trim($request_date));
    if (!$date) {
        $date = new DateTime();
    }

    $prefix = $date->format('Ym');
    $stmt = $pdo->prepare("SELECT request_code FROM requests WHERE request_code LIKE ? ORDER BY request_code DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    $lastCode = $stmt->fetchColumn();

    $nextSequence = 1;
    if ($lastCode) {
        $suffix = preg_replace('/[^0-9]/', '', substr($lastCode, strlen($prefix)));
        $nextSequence = max(1, intval($suffix) + 1);
    }

    return sprintf('%s%03d', $prefix, $nextSequence);
}

// Initialize database
function sync_processed_request_to_monitoring(PDO $pdo, array $request, array $accountability = []): void {
    if (empty($request['id'])) {
        return;
    }

    $status = strtoupper(trim((string)($request['status'] ?? '')));
    if (!in_array($status, ['PROCESSED', 'DONE', 'RETURNED', 'TURNED OVER'], true)) {
        return;
    }

    $monitoringPdo = pdo();
    ensureAssetsTable($monitoringPdo);

    $requestCode = trim((string)($request['request_code'] ?? ''));
    $assetId = $requestCode !== '' ? $requestCode : 'REQ-' . (int)$request['id'];
    $assetTag = $requestCode !== '' ? $requestCode : 'REQ-' . (int)$request['id'];

    $accountabilityData = [];
    if (!empty($accountability)) {
        $accountabilityData = $accountability;
    } elseif (!empty($request['accountability'])) {
        $decoded = json_decode((string)$request['accountability'], true);
        if (is_array($decoded)) {
            $accountabilityData = $decoded;
        }
    } elseif (!empty($request['id'])) {
        $acctStmt = $pdo->prepare('SELECT * FROM accountability WHERE request_id = ? AND created_by = ? LIMIT 1');
        $acctStmt->execute([(int)$request['id'], (int)($request['created_by'] ?? 0)]);
        $acctRow = $acctStmt->fetch(PDO::FETCH_ASSOC);
        if ($acctRow) {
            $accountabilityData = [
                'employee_name' => $acctRow['employee_name'] ?? '',
                'company' => $acctRow['company'] ?? '',
                'specs' => $acctRow['specs'] ?? '',
                'serial_number' => $acctRow['serial_number'] ?? '',
                'brand' => $acctRow['brand'] ?? '',
                'model' => $acctRow['model'] ?? '',
                'monitor' => $acctRow['monitor'] ?? '',
                'mouse' => $acctRow['mouse'] ?? '',
                'keyboard' => $acctRow['keyboard'] ?? '',
                'remarks' => $acctRow['remarks'] ?? '',
            ];
        }
    }

    if (empty($accountabilityData) || (trim((string)($accountabilityData['specs'] ?? '')) === '' && trim((string)($accountabilityData['serial_number'] ?? '')) === '' && trim((string)($accountabilityData['brand'] ?? '')) === '' && trim((string)($accountabilityData['model'] ?? '')) === '')) {
        return;
    }

    $employeeName = trim((string)($request['employee_name'] ?? $accountabilityData['employee_name'] ?? ''));
    $department = trim((string)($request['department'] ?? ''));
    $company = trim((string)($request['company'] ?? $accountabilityData['company'] ?? ''));
    $assetType = trim((string)($request['asset_type'] ?? ''));

    $assetId = $requestCode !== '' ? $requestCode : 'REQ-' . (int)$request['id'];
    $serialNumber = trim((string)($accountabilityData['serial_number'] ?? '')) !== '' ? trim((string)$accountabilityData['serial_number']) : $assetId;
    $brand = $company !== '' ? $company : 'Unknown';
    $model = trim((string)($accountabilityData['model'] ?? '')) !== '' ? trim((string)$accountabilityData['model']) : ($assetType !== '' ? $assetType : 'Equipment');
    $specs = trim((string)($accountabilityData['specs'] ?? $assetType ?? ''));

    $notes = 'Synced from IT asset request. Status: ' . ucfirst(strtolower($status));
    if (!empty($accountabilityData['remarks'])) {
        $notes .= ' | ' . trim((string)$accountabilityData['remarks']);
    }

    $existing = $monitoringPdo->prepare('SELECT id FROM assets WHERE asset_id = ? OR asset_tag = ? OR serial = ? LIMIT 1');
    $existing->execute([$assetId, $assetTag, $serialNumber]);
    $existingRow = $existing->fetch(PDO::FETCH_ASSOC);

    $assetPayload = [
        'asset_id' => $assetId,
        'category' => 'IT Equipment',
        'type' => 'Equipment',
        'brand' => $brand,
        'model' => $model,
        'serial' => $serialNumber,
        'asset_tag' => $assetTag,
        'purchase_date' => null,
        'purchase_cost' => 0,
        'warranty_expiration' => null,
        'supplier' => 'TBD',
        'status' => $status === 'RETURNED' || $status === 'TURNED OVER' ? 'Inactive' : 'Active',
        'assigned_employee' => $employeeName !== '' ? $employeeName : 'Unassigned',
        'department' => $department !== '' ? $department : 'IT',
        'location' => $company !== '' ? $company : 'HQ',
        'ip_address' => null,
        'mac_address' => null,
        'os' => null,
        'specifications' => $specs,
        'notes' => $notes,
        'maintenance_due' => null,
        'last_seen' => date('Y-m-d H:i:s'),
    ];

    if ($existingRow) {
        $updateSql = 'UPDATE assets SET asset_id = :asset_id, category = :category, type = :type, brand = :brand, model = :model, serial = :serial, asset_tag = :asset_tag, purchase_date = :purchase_date, purchase_cost = :purchase_cost, warranty_expiration = :warranty_expiration, supplier = :supplier, status = :status, assigned_employee = :assigned_employee, department = :department, location = :location, ip_address = :ip_address, mac_address = :mac_address, os = :os, specifications = :specifications, notes = :notes, maintenance_due = :maintenance_due, last_seen = :last_seen WHERE id = :id';
        $stmt = $monitoringPdo->prepare($updateSql);
        $stmt->execute(array_merge($assetPayload, ['id' => (int)$existingRow['id'], 'purchase_date' => null]));
    } else {
        $cols = ['asset_id','category','type','brand','model','serial','asset_tag','purchase_date','purchase_cost','warranty_expiration','supplier','status','assigned_employee','department','location','ip_address','mac_address','os','specifications','notes','maintenance_due','last_seen'];
        $fields = implode(',', array_map(fn($c) => "`$c`", $cols));
        $placeholders = implode(',', array_map(fn($c) => ":$c", $cols));
        $sql = "INSERT INTO assets ($fields) VALUES ($placeholders)";
        $stmt = $monitoringPdo->prepare($sql);
        $params = [];
        foreach ($cols as $c) {
            $params[":$c"] = $assetPayload[$c] ?? null;
        }
        $stmt->execute($params);
    }
}

function sync_all_processed_requests_to_monitoring(PDO $pdo): void {
    $stmt = $pdo->prepare('SELECT * FROM requests WHERE UPPER(TRIM(COALESCE(status, ""))) IN ("PROCESSED", "DONE", "RETURNED", "TURNED OVER") ORDER BY id DESC');
    $stmt->execute();
    $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($requests as $request) {
        sync_processed_request_to_monitoring($pdo, $request);
    }
}

function init_db() {
    $pdo = get_db();
    
    if (DB_TYPE === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(80) NOT NULL UNIQUE,
                email VARCHAR(120) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                role VARCHAR(30) NOT NULL DEFAULT 'user',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS requests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                request_code VARCHAR(20) NOT NULL UNIQUE,
                employee_name VARCHAR(120) NOT NULL,
                department VARCHAR(80) NOT NULL,
                company VARCHAR(80) NOT NULL,
                asset_type VARCHAR(120) NOT NULL,
                request_date VARCHAR(30) NOT NULL,
                processed_date VARCHAR(30) DEFAULT NULL,
                request_image VARCHAR(255),
                boss_approval_image VARCHAR(255),
                status VARCHAR(80) NOT NULL DEFAULT 'Waiting for request letter',
                created_by INT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        try {
            $pdo->exec("ALTER TABLE requests ADD COLUMN request_code VARCHAR(20) NOT NULL UNIQUE");
        } catch (Exception $e) {
            // Column already exists or cannot be added.
        }
        try {
            $pdo->exec("ALTER TABLE requests ADD COLUMN processed_date VARCHAR(30) DEFAULT NULL");
        } catch (Exception $e) {
            // Column already exists or cannot be added.
        }

        if (DB_TYPE !== 'mysql') {
            try {
                $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_requests_request_code ON requests(request_code)");
            } catch (Exception $e) {
                // ignore index create failures for older sqlite versions
            }
        }

        try {
            $missing = $pdo->query("SELECT id, request_date FROM requests WHERE request_code IS NULL OR request_code = '' ORDER BY request_date, id");
            while ($row = $missing->fetch(PDO::FETCH_ASSOC)) {
                $code = generate_request_code($pdo, $row['request_date'] ?? '');
                $update = $pdo->prepare("UPDATE requests SET request_code = ? WHERE id = ?");
                $update->execute([$code, $row['id']]);
            }
        } catch (Exception $e) {
            // ignore existing data migration issues
        }
        // Ensure accountability column exists for storing JSON/text
        try {
            $pdo->exec("ALTER TABLE requests ADD COLUMN accountability TEXT NULL");
        } catch (Exception $e) {
            // ignore if column exists or cannot be added
        }
        // Create separate accountability table that keeps a snapshot of request fields
        $pdo->exec("CREATE TABLE IF NOT EXISTS accountability (
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_id INT NOT NULL,
            employee_name VARCHAR(120),
            department VARCHAR(80),
            company VARCHAR(80),
            asset_type VARCHAR(120),
            request_date VARCHAR(30),
            processed_date VARCHAR(30),
            specs TEXT,
            serial_number VARCHAR(255),
            control_number VARCHAR(255),
            date_acquired VARCHAR(30),
            date_issued VARCHAR(30),
            brand VARCHAR(255),
            model VARCHAR(255),
            monitor VARCHAR(255),
            mouse VARCHAR(255),
            keyboard VARCHAR(255),
            others TEXT,
            additional_info TEXT,
            created_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (request_id),
            INDEX (created_by),
            CONSTRAINT fk_accountability_request FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
        // attempt to add snapshot columns if table existed previously without them
        try { $pdo->exec("ALTER TABLE accountability ADD COLUMN employee_name VARCHAR(120)"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE accountability ADD COLUMN department VARCHAR(80)"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE accountability ADD COLUMN company VARCHAR(80)"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE accountability ADD COLUMN asset_type VARCHAR(120)"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE accountability ADD COLUMN request_date VARCHAR(30)"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE accountability ADD COLUMN processed_date VARCHAR(30)"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE accountability ADD COLUMN control_number VARCHAR(255)"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE accountability ADD COLUMN date_acquired VARCHAR(30)"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE accountability ADD COLUMN date_issued VARCHAR(30)"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE accountability ADD COLUMN additional_info TEXT"); } catch (Exception $e) {}
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT 'user',
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS requests (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                employee_name TEXT NOT NULL,
                department TEXT NOT NULL,
                company TEXT NOT NULL,
                asset_type TEXT NOT NULL,
                request_date TEXT NOT NULL,
                processed_date TEXT,
                request_image TEXT,
                boss_approval_image TEXT,
                status TEXT NOT NULL DEFAULT 'Waiting for request letter',
                created_by INTEGER,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        try {
            $pdo->exec("ALTER TABLE requests ADD COLUMN processed_date TEXT");
        } catch (Exception $e) {
            // Column already exists or SQLite alter may not be supported.
        }
        // Ensure accountability column exists for storing JSON/text
        try {
            $pdo->exec("ALTER TABLE requests ADD COLUMN accountability TEXT");
        } catch (Exception $e) {
            // ignore if column exists or cannot be added
        }
            // Create separate accountability table for SQLite with request snapshot fields
            try {
                $pdo->exec("CREATE TABLE IF NOT EXISTS accountability (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    request_id INTEGER NOT NULL,
                    employee_name TEXT,
                    department TEXT,
                    company TEXT,
                    asset_type TEXT,
                    request_date TEXT,
                    processed_date TEXT,
                    specs TEXT,
                    serial_number TEXT,
                    control_number TEXT,
                    date_acquired TEXT,
                    date_issued TEXT,
                    brand TEXT,
                    model TEXT,
                    monitor TEXT,
                    mouse TEXT,
                    keyboard TEXT,
                    others TEXT,
                    additional_info TEXT,
                    created_by INTEGER,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )");
            } catch (Exception $e) {
                // ignore
            }
            // attempt to add snapshot columns if table existed previously without them
            try { $pdo->exec("ALTER TABLE accountability ADD COLUMN employee_name TEXT"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE accountability ADD COLUMN department TEXT"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE accountability ADD COLUMN company TEXT"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE accountability ADD COLUMN asset_type TEXT"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE accountability ADD COLUMN request_date TEXT"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE accountability ADD COLUMN processed_date TEXT"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE accountability ADD COLUMN control_number TEXT"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE accountability ADD COLUMN date_acquired TEXT"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE accountability ADD COLUMN date_issued TEXT"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE accountability ADD COLUMN additional_info TEXT"); } catch (Exception $e) {}
    }
}

// Seed default admin
function seed_default_admin() {
    $pdo = get_db();
    $stmt = $pdo->query("SELECT id FROM users LIMIT 1");
    if ($stmt->fetch()) {
        return;
    }
    
    $hashed = password_hash(DEFAULT_ADMIN_PASSWORD, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, ?)");
    $stmt->execute([DEFAULT_ADMIN_USERNAME, DEFAULT_ADMIN_EMAIL, $hashed, 'super_it']);
}

// Flash message handling
function flash($key, $value) {
    if (!isset($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }
    $_SESSION['flash'][$key] = $value;
}

function get_flash($key) {
    if (isset($_SESSION['flash'][$key])) {
        $value = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $value;
    }
    return null;
}

// Check if user is logged in
function is_logged_in() {
    return isset($_SESSION['user_id']);
}

// Redirect if not logged in
function require_login() {
    if (!is_logged_in()) {
        flash('error', 'Please log in first.');
        header('Location: login.php');
        exit;
    }
}

// Save uploaded file
function save_upload($file_key) {
    if (!isset($_FILES[$file_key]) || $_FILES[$file_key]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    
    $file = $_FILES[$file_key];
    $filename = basename($file['name']);
    $unique_name = bin2hex(random_bytes(8)) . '_' . $filename;
    $save_path = UPLOAD_DIR . '/' . $unique_name;
    
    if (move_uploaded_file($file['tmp_name'], $save_path)) {
        return 'uploads/' . $unique_name;
    }
    
    return null;
}

// WhatsApp / Viber notifications
require_once __DIR__ . '/notify.php';

// Initialize database on first run
init_db();
seed_default_admin();
try {
    sync_all_processed_requests_to_monitoring(get_db());
} catch (Throwable $e) {
    // ignore and continue
}

// ========== MONITORING SYSTEM CONFIGURATION ==========

const DB_ENABLED = true;

function pdo(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . MYSQL_DATABASE . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASSWORD, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    } catch (PDOException $e) {
        try {
            $tmp = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASSWORD, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $tmp->exec('CREATE DATABASE IF NOT EXISTS `' . MYSQL_DATABASE . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo = new PDO($dsn, DB_USER, DB_PASSWORD, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        } catch (PDOException $e2) {
            $pdo = new PDO('sqlite::memory:');
        }
    }

    ensureAssetsTable($pdo);
    ensureAccountabilityTable($pdo);
    ensureTransmittalTable($pdo);
    ensureAssetReturnTable($pdo);
    return $pdo;
}

function ensureAssetsTable(PDO $pdo): void {
    $sql = "CREATE TABLE IF NOT EXISTS `assets` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      `asset_id` VARCHAR(100) NOT NULL,
      `category` VARCHAR(100) DEFAULT NULL,
      `type` VARCHAR(100) DEFAULT NULL,
      `device_type` VARCHAR(50) DEFAULT NULL,
      `brand` VARCHAR(100) DEFAULT NULL,
      `model` VARCHAR(150) DEFAULT NULL,
      `serial` VARCHAR(150) DEFAULT NULL,
      `asset_tag` VARCHAR(100) DEFAULT NULL,
      `purchase_date` DATE DEFAULT NULL,
      `purchase_cost` DECIMAL(12,2) DEFAULT 0,
      `warranty_expiration` DATE DEFAULT NULL,
      `supplier` VARCHAR(200) DEFAULT NULL,
      `status` VARCHAR(50) DEFAULT 'Active',
      `assigned_employee` VARCHAR(200) DEFAULT 'Unassigned',
      `department` VARCHAR(150) DEFAULT NULL,
      `location` VARCHAR(150) DEFAULT NULL,
      `ip_address` VARCHAR(45) DEFAULT NULL,
      `mac_address` VARCHAR(50) DEFAULT NULL,
      `os` VARCHAR(150) DEFAULT NULL,
      `specifications` TEXT DEFAULT NULL,
      `notes` TEXT DEFAULT NULL,
      `maintenance_due` DATE DEFAULT NULL,
      `last_seen` DATETIME DEFAULT NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $pdo->exec($sql);

    try {
        $pdo->exec("ALTER TABLE `assets` ADD COLUMN `device_type` VARCHAR(50) DEFAULT NULL");
    } catch (Exception $e) {
        // Column already exists.
    }

    try {
        $pdo->exec("UPDATE `assets` SET `device_type` = LOWER(TRIM(COALESCE(`device_type`, ''))) WHERE `device_type` IS NULL OR `device_type` = ''");
    } catch (Exception $e) {
        // Ignore if the table is missing the column or the data is not writable.
    }
}

function ensureAccountabilityTable(PDO $pdo): void {
    $sql = "CREATE TABLE IF NOT EXISTS `accountability_forms` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      `form_type` VARCHAR(50) DEFAULT NULL,
      `employee_name` VARCHAR(200) DEFAULT NULL,
      `department_project` VARCHAR(200) DEFAULT NULL,
      `company` VARCHAR(100) DEFAULT NULL,
      `items` JSON DEFAULT NULL,
      `additional_info` TEXT DEFAULT NULL,
      `note` TEXT DEFAULT NULL,
      `employee_signature` VARCHAR(255) DEFAULT NULL,
      `checked_by` VARCHAR(200) DEFAULT NULL,
      `noted_by` VARCHAR(200) DEFAULT NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $pdo->exec($sql);

    // Employee position (name / position)
    static $positionChecked = false;
    if (!$positionChecked) {
        $positionChecked = true;
        try {
            $has = $pdo->query("SHOW COLUMNS FROM `accountability_forms` LIKE 'employee_position'")->fetch();
            if (!$has) {
                $pdo->exec("ALTER TABLE `accountability_forms` ADD COLUMN `employee_position` VARCHAR(150) DEFAULT NULL AFTER `employee_name`");
            }
        } catch (Throwable $e) {
            // ignore
        }
    }
}

function ensureTransmittalTable(PDO $pdo): void {
    $sql = "CREATE TABLE IF NOT EXISTS `transmittal_slips` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      `company` VARCHAR(100) DEFAULT NULL,
      `transmittal_no` VARCHAR(100) DEFAULT NULL,
      `date_sent` DATE DEFAULT NULL,
      `from_office` VARCHAR(200) DEFAULT NULL,
      `to_office` VARCHAR(200) DEFAULT NULL,
      `department` VARCHAR(150) DEFAULT NULL,
      `subject` VARCHAR(255) DEFAULT NULL,
      `purpose` TEXT DEFAULT NULL,
      `items` JSON DEFAULT NULL,
      `remarks` TEXT DEFAULT NULL,
      `prepared_by` VARCHAR(200) DEFAULT NULL,
      `checked_by` VARCHAR(200) DEFAULT NULL,
      `approved_by` VARCHAR(200) DEFAULT NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $pdo->exec($sql);
}

function ensureAssetReturnTable(PDO $pdo): void {
    $sql = "CREATE TABLE IF NOT EXISTS `asset_return_forms` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      `company` VARCHAR(100) DEFAULT NULL,
      `return_date` DATE DEFAULT NULL,
      `employee_name` VARCHAR(200) DEFAULT NULL,
      `department_project` VARCHAR(200) DEFAULT NULL,
      `asset_tag` VARCHAR(100) DEFAULT NULL,
      `serial_number` VARCHAR(150) DEFAULT NULL,
      `item_description` VARCHAR(255) DEFAULT NULL,
      `model` VARCHAR(150) DEFAULT NULL,
      `category` VARCHAR(100) DEFAULT NULL,
      `asset_condition` VARCHAR(100) DEFAULT NULL,
      `return_reason` TEXT DEFAULT NULL,
      `remarks` TEXT DEFAULT NULL,
      `returned_by` VARCHAR(200) DEFAULT NULL,
      `received_by` VARCHAR(200) DEFAULT NULL,
      `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    $pdo->exec($sql);

    try {
        $pdo->exec("ALTER TABLE `asset_return_forms` CHANGE COLUMN `condition` `asset_condition` VARCHAR(100) DEFAULT NULL");
    } catch (PDOException $e) {
        // Ignore if the rename is not needed or the column already uses the new name.
    }

    $extra = [
        "employee_id VARCHAR(60) DEFAULT NULL",
        "job_title VARCHAR(150) DEFAULT NULL",
        "supervisor VARCHAR(200) DEFAULT NULL",
        "return_reasons TEXT DEFAULT NULL",
        "return_reason_other TEXT DEFAULT NULL",
        "items LONGTEXT DEFAULT NULL",
        "declaration_accepted TINYINT(1) NOT NULL DEFAULT 0",
        "employee_signature VARCHAR(200) DEFAULT NULL",
        "receiver_designation VARCHAR(200) DEFAULT NULL",
        "receiver_department VARCHAR(200) DEFAULT NULL",
        "date_received DATE DEFAULT NULL",
    ];
    foreach ($extra as $col) {
        try {
            $pdo->exec("ALTER TABLE `asset_return_forms` ADD COLUMN IF NOT EXISTS " . $col);
        } catch (PDOException $e) {
            // Column already exists on this server; nothing to do.
        }
    }
}

// ========== MONITORING SYSTEM FUNCTIONS ==========

function sanitize($input) {
    if (is_array($input)) {
        return array_map('sanitize', $input);
    }
    return htmlspecialchars(trim((string)$input), ENT_QUOTES, 'UTF-8');
}

function normalizeStringValue(mixed $value): string {
    if (is_array($value)) {
        return (string)($value[0] ?? '');
    }
    return (string)$value;
}

function normalizeStatus(string $status): string {
    return strtoupper(trim($status));
}

function statusSlug(string $status): string {
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($status)), '-');
}

function countAvailablePcs(array $assets): int {
    return count(array_filter($assets, function (array $asset): bool {
        return normalizeStatus($asset['status'] ?? '') === 'INACTIVE';
    }));
}

function loadAssets(): array {
    if (!DB_ENABLED) {
        return [];
    }
    $pdo = pdo();
    $stmt = $pdo->query('SELECT * FROM assets ORDER BY id DESC');
    $rows = $stmt->fetchAll();
    return array_map(function ($r) {
        $r['purchase_cost'] = isset($r['purchase_cost']) ? (float)$r['purchase_cost'] : 0.0;
        return $r;
    }, $rows);
}

function saveAsset(array $asset): int {
    $pdo = pdo();
    $cols = [
        'asset_id','category','type','device_type','brand','model','serial','asset_tag','purchase_date','purchase_cost','warranty_expiration','supplier','status','assigned_employee','department','location','ip_address','mac_address','os','specifications','notes','maintenance_due','last_seen'
    ];
    $fields = implode(',', array_map(fn($c) => "`$c`", $cols));
    $placeholders = implode(',', array_map(fn($c) => ":$c", $cols));
    $sql = "INSERT INTO assets ($fields) VALUES ($placeholders)";
    $stmt = $pdo->prepare($sql);
    $params = [];
    foreach ($cols as $c) {
        $params[":$c"] = $asset[$c] ?? null;
    }
    $stmt->execute($params);
    return (int)$pdo->lastInsertId();
}

function loadAsset(int $id): ?array {
    $pdo = pdo();
    $stmt = $pdo->prepare('SELECT * FROM assets WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $asset = $stmt->fetch();
    return $asset === false ? null : $asset;
}

function updateAsset(int $id, array $asset): void {
    $pdo = pdo();
    $cols = [
        'asset_id','category','type','device_type','brand','model','serial','asset_tag','purchase_date','purchase_cost','warranty_expiration','supplier','status','assigned_employee','department','location','ip_address','mac_address','os','specifications','notes','maintenance_due','last_seen'
    ];
    $setClause = implode(', ', array_map(fn($c) => "`$c` = :$c", $cols));
    $sql = "UPDATE assets SET $setClause WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $params = [':id' => $id];
    foreach ($cols as $c) {
        $params[":$c"] = $asset[$c] ?? null;
    }
    $stmt->execute($params);
}

function deleteAsset(int $id): void {
    $pdo = pdo();
    $stmt = $pdo->prepare('DELETE FROM assets WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

function loadAccountabilityForms(): array {
    $pdo = pdo();
    $stmt = $pdo->query('SELECT * FROM accountability_forms ORDER BY id DESC');
    return $stmt->fetchAll();
}

function deleteAccountabilityForm(int $id): void {
    $pdo = pdo();
    $stmt = $pdo->prepare('DELETE FROM accountability_forms WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

function loadTransmittalSlips(): array {
    $pdo = pdo();
    $stmt = $pdo->query('SELECT * FROM transmittal_slips ORDER BY id DESC');
    return $stmt->fetchAll();
}

function loadTransmittalSlip(int $id): ?array {
    $pdo = pdo();
    $stmt = $pdo->prepare('SELECT * FROM transmittal_slips WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function saveTransmittalSlip(array $data): int {
    $pdo = pdo();
    $sql = "INSERT INTO transmittal_slips (company, transmittal_no, date_sent, from_office, to_office, department, subject, purpose, items, remarks, prepared_by, checked_by, approved_by) VALUES (:company, :transmittal_no, :date_sent, :from_office, :to_office, :department, :subject, :purpose, :items, :remarks, :prepared_by, :checked_by, :approved_by)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':company' => $data['company'] ?? null,
        ':transmittal_no' => $data['transmittal_no'] ?? null,
        ':date_sent' => $data['date_sent'] ?? null,
        ':from_office' => $data['from_office'] ?? null,
        ':to_office' => $data['to_office'] ?? null,
        ':department' => $data['department'] ?? null,
        ':subject' => $data['subject'] ?? null,
        ':purpose' => $data['purpose'] ?? null,
        ':items' => $data['items'] ?? null,
        ':remarks' => $data['remarks'] ?? null,
        ':prepared_by' => $data['prepared_by'] ?? null,
        ':checked_by' => $data['checked_by'] ?? null,
        ':approved_by' => $data['approved_by'] ?? null,
    ]);
    $slipId = (int)$pdo->lastInsertId();
    notifyEvent('New Transmittal Slip', [
        'No.'     => $data['transmittal_no'] ?? '',
        'From'    => $data['from_office'] ?? '',
        'To'      => $data['to_office'] ?? '',
        'Subject' => $data['subject'] ?? '',
        'Company' => $data['company'] ?? '',
    ]);
    return $slipId;
}

function updateTransmittalSlip(int $id, array $data): void {
    $pdo = pdo();
    $sql = "UPDATE transmittal_slips SET company = :company, transmittal_no = :transmittal_no, date_sent = :date_sent, from_office = :from_office, to_office = :to_office, department = :department, subject = :subject, purpose = :purpose, items = :items, remarks = :remarks, prepared_by = :prepared_by, checked_by = :checked_by, approved_by = :approved_by WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':id' => $id,
        ':company' => $data['company'] ?? null,
        ':transmittal_no' => $data['transmittal_no'] ?? null,
        ':date_sent' => $data['date_sent'] ?? null,
        ':from_office' => $data['from_office'] ?? null,
        ':to_office' => $data['to_office'] ?? null,
        ':department' => $data['department'] ?? null,
        ':subject' => $data['subject'] ?? null,
        ':purpose' => $data['purpose'] ?? null,
        ':items' => $data['items'] ?? null,
        ':remarks' => $data['remarks'] ?? null,
        ':prepared_by' => $data['prepared_by'] ?? null,
        ':checked_by' => $data['checked_by'] ?? null,
        ':approved_by' => $data['approved_by'] ?? null,
    ]);
}

function deleteTransmittalSlip(int $id): void {
    $pdo = pdo();
    $stmt = $pdo->prepare('DELETE FROM transmittal_slips WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

/**
 * Turns the posted form into table columns.
 * `items` is a list of ['description','serial','asset_tag','condition','issued','remarks'].
 * The first item is also copied into the legacy single-item columns so older views keep working.
 */
function assetReturnColumns(array $data): array
{
    $items = [];
    foreach (($data['items'] ?? []) as $it) {
        if (trim((string)($it['description'] ?? '')) === '') continue;
        $items[] = [
            'description' => trim((string)$it['description']),
            'serial'      => trim((string)($it['serial'] ?? '')),
            'asset_tag'   => trim((string)($it['asset_tag'] ?? '')),
            'condition'   => trim((string)($it['condition'] ?? '')),
            'issued'      => trim((string)($it['issued'] ?? '')),
            'remarks'     => trim((string)($it['remarks'] ?? '')),
        ];
    }
    $first = $items[0] ?? [];
    $reasons = array_values(array_filter(array_map('trim', (array)($data['return_reasons'] ?? []))));
    $otherReason = trim((string)($data['return_reason_other'] ?? ''));
    $reasonText = implode(', ', array_map(fn($r) => $r === 'Other' && $otherReason !== '' ? 'Other: ' . $otherReason : $r, $reasons));

    return [
        'company'              => $data['company'] ?? null,
        'return_date'          => $data['return_date'] ?? null,
        'employee_name'        => $data['employee_name'] ?? null,
        'employee_id'          => $data['employee_id'] ?? null,
        'job_title'            => $data['job_title'] ?? null,
        'supervisor'           => $data['supervisor'] ?? null,
        'department_project'   => $data['department_project'] ?? null,
        'asset_tag'            => $first['asset_tag'] ?? null,
        'serial_number'        => $first['serial'] ?? null,
        'item_description'     => $first['description'] ?? null,
        'model'                => null,
        'category'             => null,
        'asset_condition'      => $first['condition'] ?? null,
        'return_reason'        => $reasonText !== '' ? $reasonText : null,
        'return_reasons'       => json_encode($reasons, JSON_UNESCAPED_UNICODE),
        'return_reason_other'  => $otherReason !== '' ? $otherReason : null,
        'items'                => json_encode($items, JSON_UNESCAPED_UNICODE),
        'remarks'              => $data['remarks'] ?? null,
        'returned_by'          => $data['employee_name'] ?? null,
        'employee_signature'   => $data['employee_signature'] ?? null,
        'declaration_accepted' => !empty($data['declaration_accepted']) ? 1 : 0,
        'received_by'          => $data['received_by'] ?? null,
        'receiver_designation' => $data['receiver_designation'] ?? null,
        'receiver_department'  => $data['receiver_department'] ?? null,
        'date_received'        => ($data['date_received'] ?? '') ?: null,
    ];
}

function saveAssetReturnForm(array $data): int {
    $pdo = pdo();
    $cols = assetReturnColumns($data);
    $names = array_keys($cols);
    $sql = 'INSERT INTO asset_return_forms (' . implode(', ', $names) . ') VALUES (:' . implode(', :', $names) . ')';
    $params = [];
    foreach ($cols as $k => $v) $params[':' . $k] = $v;
    $pdo->prepare($sql)->execute($params);
    $returnId = (int)$pdo->lastInsertId();
    $first = json_decode((string)$cols['items'], true)[0] ?? [];
    notifyEvent('New Asset Return', [
        'Employee'  => $data['employee_name'] ?? '',
        'Item'      => $first['description'] ?? '',
        'Asset tag' => $first['asset_tag'] ?? '',
        'Condition' => $first['condition'] ?? '',
        'Reason'    => $cols['return_reason'] ?? '',
        'Company'   => $data['company'] ?? '',
    ]);
    return $returnId;
}

function loadAssetReturnForm(int $id): ?array {
    $pdo = pdo();
    $stmt = $pdo->prepare('SELECT * FROM asset_return_forms WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $form = $stmt->fetch();
    return $form === false ? null : $form;
}

function updateAssetReturnForm(int $id, array $data): void {
    $pdo = pdo();
    $cols = assetReturnColumns($data);
    $set = [];
    $params = [':id' => $id];
    foreach ($cols as $k => $v) {
        $set[] = "$k = :$k";
        $params[':' . $k] = $v;
    }
    $pdo->prepare('UPDATE asset_return_forms SET ' . implode(', ', $set) . ' WHERE id = :id')->execute($params);
}

function loadAssetReturnForms(): array {
    $pdo = pdo();
    $stmt = $pdo->query('SELECT * FROM asset_return_forms ORDER BY id DESC');
    return $stmt->fetchAll();
}

function deleteAssetReturnForm(int $id): void {
    $pdo = pdo();
    $stmt = $pdo->prepare('DELETE FROM asset_return_forms WHERE id = :id');
    $stmt->execute([':id' => $id]);
}

function computeStats(array $assets): array {
    $totalActive = count(array_filter($assets, fn($a) => normalizeStatus($a['status'] ?? '') === 'ACTIVE'));
    $totalInactive = count(array_filter($assets, fn($a) => normalizeStatus($a['status'] ?? '') === 'INACTIVE'));
    $totalMaintenance = count(array_filter($assets, fn($a) => normalizeStatus($a['status'] ?? '') === 'MAINTENANCE'));
    $totalRetired = count(array_filter($assets, fn($a) => normalizeStatus($a['status'] ?? '') === 'RETIRED'));
    
    $departments = array_count_values(array_filter(array_map(fn($a) => $a['department'] ?? null, $assets)));
    if (empty($departments)) {
        $departments = [];
    }
    
    return [
        'total' => count($assets),
        'active' => $totalActive,
        'inactive' => $totalInactive,
        'maintenance' => $totalMaintenance,
        'retired' => $totalRetired,
        'departments' => $departments,
    ];
}

function computeLiveOps(array $assets): array {
    $categories = [];
    foreach ($assets as $asset) {
        $cat = $asset['category'] ?? 'Other';
        $categories[$cat] = ($categories[$cat] ?? 0) + 1;
    }
    
    return [
        'by_category' => $categories,
        'by_status' => [
            'active' => count(array_filter($assets, fn($a) => normalizeStatus($a['status'] ?? '') === 'ACTIVE')),
            'inactive' => count(array_filter($assets, fn($a) => normalizeStatus($a['status'] ?? '') === 'INACTIVE')),
            'maintenance' => count(array_filter($assets, fn($a) => normalizeStatus($a['status'] ?? '') === 'MAINTENANCE')),
            'retired' => count(array_filter($assets, fn($a) => normalizeStatus($a['status'] ?? '') === 'RETIRED')),
        ],
        'by_department' => array_count_values(array_filter(array_map(fn($a) => $a['department'] ?? null, $assets))),
    ];
}

function syncAssetToAccountabilityForms(array $asset, ?int $assetId = null): void {
    $pdo = pdo();
    $forms = loadAccountabilityForms();
    $assetTag = trim((string)($asset['asset_tag'] ?? ''));
    $serial = trim((string)($asset['serial'] ?? ''));
    $assetIdValue = trim((string)($asset['asset_id'] ?? ''));

    foreach ($forms as $form) {
        $items = json_decode($form['items'] ?? '[]', true);
        if (!is_array($items)) {
            continue;
        }

        $updatedItems = $items;
        $matched = false;
        foreach ($updatedItems as &$item) {
            $itemAssetTag = trim((string)($item['asset_tag'] ?? ''));
            $itemSerial = trim((string)($item['serial'] ?? ''));
            $itemDescription = trim((string)($item['description'] ?? ''));
            $shouldMatch = false;
            if ($assetTag !== '' && $itemAssetTag !== '' && $assetTag === $itemAssetTag) {
                $shouldMatch = true;
            } elseif ($serial !== '' && $itemSerial !== '' && $serial === $itemSerial) {
                $shouldMatch = true;
            } elseif ($assetIdValue !== '' && $itemAssetTag !== '' && $assetIdValue === $itemAssetTag) {
                $shouldMatch = true;
            } elseif ($assetIdValue !== '' && $itemDescription !== '' && stripos($itemDescription, $assetIdValue) !== false) {
                $shouldMatch = true;
            }

            if ($shouldMatch) {
                $matched = true;
                $item['description'] = $asset['asset_id'] ?? $item['description'];
                $item['serial'] = $asset['serial'] ?? $item['serial'];
                $item['asset_tag'] = $asset['asset_tag'] ?? $item['asset_tag'];
                $item['remarks'] = trim((string)($item['remarks'] ?? '') . ' | Status: ' . ($asset['status'] ?? 'Active'));
            }
        }
        unset($item);

        if ($matched) {
            $updateValues = [
                ':items' => json_encode($updatedItems, JSON_UNESCAPED_UNICODE),
                ':employee_name' => trim((string)($asset['assigned_employee'] ?? $form['employee_name'] ?? '')),
                ':department_project' => trim((string)($asset['department'] ?? $form['department_project'] ?? '')),
                ':id' => (int)$form['id'],
            ];
            $sql = 'UPDATE accountability_forms SET items = :items, employee_name = :employee_name, department_project = :department_project WHERE id = :id';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($updateValues);
        }
    }
}

function saveAccountabilityForm(array $data): int {
    $pdo = pdo();
    $sql = "INSERT INTO accountability_forms (form_type, employee_name, employee_position, department_project, company, items, additional_info, note, employee_signature, checked_by, noted_by) VALUES (:form_type, :employee_name, :employee_position, :department_project, :company, :items, :additional_info, :note, :employee_signature, :checked_by, :noted_by)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':form_type' => $data['form_type'] ?? null,
        ':employee_name' => $data['employee_name'] ?? null,
        ':employee_position' => $data['employee_position'] ?? null,
        ':department_project' => $data['department_project'] ?? null,
        ':company' => $data['company'] ?? null,
        ':items' => isset($data['items']) ? (is_array($data['items']) ? json_encode($data['items'], JSON_UNESCAPED_UNICODE) : $data['items']) : null,
        ':additional_info' => $data['additional_info'] ?? null,
        ':note' => $data['note'] ?? null,
        ':employee_signature' => $data['employee_signature'] ?? null,
        ':checked_by' => $data['checked_by'] ?? null,
        ':noted_by' => $data['noted_by'] ?? null,
    ]);
    $formId = (int)$pdo->lastInsertId();
    syncAssetsFromAccountabilityForm($data);
    notifyEvent('New Accountability Form (' . ($data['form_type'] ?? '') . ')', [
        'Employee'   => $data['employee_name'] ?? '',
        'Position'   => $data['employee_position'] ?? '',
        'Dept'       => $data['department_project'] ?? '',
        'Company'    => $data['company'] ?? '',
        'Checked by' => $data['checked_by'] ?? '',
        'Noted by'   => $data['noted_by'] ?? '',
    ]);
    return $formId;
}

function updateAccountabilityForm(int $id, array $data): void {
    $pdo = pdo();
    $sql = "UPDATE accountability_forms SET form_type = :form_type, employee_name = :employee_name, employee_position = :employee_position, department_project = :department_project, company = :company, items = :items, additional_info = :additional_info, note = :note, employee_signature = :employee_signature, checked_by = :checked_by, noted_by = :noted_by WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':id' => $id,
        ':form_type' => $data['form_type'] ?? null,
        ':employee_name' => $data['employee_name'] ?? null,
        ':employee_position' => $data['employee_position'] ?? null,
        ':department_project' => $data['department_project'] ?? null,
        ':company' => $data['company'] ?? null,
        ':items' => isset($data['items']) ? (is_array($data['items']) ? json_encode($data['items'], JSON_UNESCAPED_UNICODE) : $data['items']) : null,
        ':additional_info' => $data['additional_info'] ?? null,
        ':note' => $data['note'] ?? null,
        ':employee_signature' => $data['employee_signature'] ?? null,
        ':checked_by' => $data['checked_by'] ?? null,
        ':noted_by' => $data['noted_by'] ?? null,
    ]);
    syncAssetsFromAccountabilityForm($data);
}

function markAccountabilityTransferred(int $formId, string $employeeName): void {
    $pdo = pdo();
    $form = loadAccountabilityForm($formId);
    if ($form) {
        $items = json_decode($form['items'] ?? '[]', true);
        if (is_array($items)) {
            foreach ($items as &$item) {
                $item['transferred_to'] = $employeeName;
                $item['transferred_date'] = date('Y-m-d');
            }
            unset($item);
            updateAccountabilityForm($formId, [
                'form_type' => $form['form_type'],
                'employee_name' => $form['employee_name'],
                'employee_position' => $form['employee_position'] ?? null,
                'department_project' => $form['department_project'],
                'company' => $form['company'],
                'items' => $items,
                'additional_info' => $form['additional_info'],
                'note' => ($form['note'] ?? '') . "\nTransferred to: $employeeName on " . date('Y-m-d'),
                'employee_signature' => $form['employee_signature'],
                'checked_by' => $form['checked_by'],
                'noted_by' => $form['noted_by'],
            ]);
        }
    }
}

function loadAccountabilityForm(int $id): ?array {
    $pdo = pdo();
    $stmt = $pdo->prepare('SELECT * FROM accountability_forms WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $form = $stmt->fetch();
    return $form === false ? null : $form;
}

function syncAssetsFromAccountabilityForm(array $formData): void {
    $pdo = pdo();
    $items = json_decode($formData['items'] ?? '[]', true);
    if (!is_array($items)) {
        return;
    }

    foreach ($items as $item) {
        $description = trim((string)($item['description'] ?? ''));
        $serial = trim((string)($item['serial'] ?? ''));
        $assetTag = trim((string)($item['asset_tag'] ?? ''));
        if ($description === '' && $serial === '' && $assetTag === '') {
            continue;
        }

        $assetData = buildAssetPayloadFromAccountabilityItem($description, $item, $formData);
        $existingAsset = findExistingAssetForSync($pdo, $assetData);
        if ($existingAsset) {
            $merged = $existingAsset;
            $merged['asset_id'] = $assetData['asset_id'];
            $merged['category'] = $assetData['category'];
            $merged['type'] = $assetData['type'];
            $merged['brand'] = $assetData['brand'];
            $merged['model'] = $assetData['model'];
            $merged['serial'] = $assetData['serial'] !== '' ? $assetData['serial'] : $merged['serial'];
            $merged['asset_tag'] = $assetData['asset_tag'];
            $merged['purchase_date'] = $assetData['purchase_date'] ?? $merged['purchase_date'];
            $merged['status'] = $assetData['status'];
            $merged['assigned_employee'] = $assetData['assigned_employee'];
            $merged['department'] = $assetData['department'];
            $merged['specifications'] = $assetData['specifications'] !== '' ? $assetData['specifications'] : $merged['specifications'];
            $merged['notes'] = trim((string)($assetData['notes'] ?? '')); 
            $merged['last_seen'] = $assetData['last_seen'];
            updateAsset((int)$existingAsset['id'], $merged);
        } else {
            saveAsset($assetData);
        }
    }
}

function inferAssetCategory(string $description): string {
    $text = strtolower($description);
    if (strpos($text, 'laptop') !== false) {
        return 'Laptop';
    }
    if (strpos($text, 'desktop') !== false || strpos($text, 'pc') !== false || strpos($text, 'computer') !== false) {
        return 'Desktop PC';
    }
    if (strpos($text, 'monitor') !== false) {
        return 'Monitor';
    }
    if (strpos($text, 'printer') !== false) {
        return 'Printer';
    }
    if (strpos($text, 'router') !== false || strpos($text, 'switch') !== false || strpos($text, 'network') !== false) {
        return 'Networking';
    }
    if (strpos($text, 'phone') !== false || strpos($text, 'mobile') !== false) {
        return 'Mobile Device';
    }
    return 'IT Equipment';
}

function buildAssetPayloadFromAccountabilityItem(string $description, array $item, array $formData): array {
    $assetTag = trim((string)($item['asset_tag'] ?? ''));
    $serial = trim((string)($item['serial'] ?? ''));
    $issued = trim((string)($item['issued'] ?? ''));
    $assetId = trim((string)($item['asset_tag'] ?? ''));
    if ($assetId === '') {
        $assetId = $serial !== '' ? $serial : 'ACC-' . substr(md5($description . ($formData['employee_name'] ?? '') . time()), 0, 8);
    }

    return [
        'asset_id' => $assetId,
        'category' => inferAssetCategory($description),
        'type' => 'Equipment',
        'brand' => 'Unknown',
        'model' => $description !== '' ? $description : 'Equipment',
        'serial' => $serial,
        'asset_tag' => $assetTag !== '' ? $assetTag : $assetId,
        'purchase_date' => $issued !== '' ? $issued : null,
        'purchase_cost' => 0,
        'warranty_expiration' => null,
        'supplier' => 'TBD',
        'status' => 'Active',
        'assigned_employee' => trim((string)($formData['employee_name'] ?? 'Unassigned')),
        'department' => trim((string)($formData['department_project'] ?? 'IT')),
        'location' => 'HQ',
        'ip_address' => null,
        'mac_address' => null,
        'os' => null,
        'specifications' => trim((string)($item['remarks'] ?? '')),
        'notes' => trim((string)($formData['additional_info'] ?? '')) . "\n" . trim((string)($item['remarks'] ?? '')),
        'maintenance_due' => null,
        'last_seen' => date('Y-m-d H:i:s'),
    ];
}

function findExistingAssetForSync(PDO $pdo, array $assetData): ?array {
    $candidates = array_values(array_filter([
        $assetData['asset_id'] ?? '',
        $assetData['asset_tag'] ?? '',
        $assetData['serial'] ?? '',
    ], fn($value) => trim((string)$value) !== ''));

    if ($candidates === []) {
        return null;
    }

    $clauses = [];
    $params = [];
    foreach ($candidates as $index => $candidate) {
        $placeholder = ':candidate' . $index;
        $clauses[] = '(asset_id = ' . $placeholder . ' OR asset_tag = ' . $placeholder . ' OR serial = ' . $placeholder . ')';
        $params[$placeholder] = $candidate;
    }

    $sql = 'SELECT * FROM assets WHERE ' . implode(' OR ', $clauses) . ' LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}
?>
