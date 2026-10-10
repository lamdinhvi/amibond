<?php
/**
 * HỆ THỐNG QUẢN TRỊ AMIBOND ERP - CONFIG CENTER
 * Cập nhật: Tích hợp bộ đệm Output Buffering và Quản lý Session tập trung
 */

// --- 1. CHỐNG LỖI HEADERS ALREADY SENT ---
ob_start(); // LUÔN LUÔN Ở DÒNG ĐẦU TIÊN

// --- 2. QUẢN LÝ SESSION TẬP TRUNG ---
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- 3. CẤU HÌNH ĐƯỜNG DẪN HỆ THỐNG ---
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
$host = $_SERVER['HTTP_HOST'];

// Tự động nhận diện thư mục dự án
$project_folder = "/quanly_amibond/"; 
$base_url = $protocol . "://" . $host . $project_folder;

if (!defined('BASE_URL')) {
    define('BASE_URL', $base_url);
}

if (!defined('PATH_ROOT')) {
    define('PATH_ROOT', dirname(__FILE__) . DIRECTORY_SEPARATOR);
}


// --- 4. CẤU HÌNH DATABASE ---
$db_host = 'localhost';
$db_name = 'amibond_db';
$db_user = 'root';
$db_pass = ''; 
$charset = 'utf8mb4';

$dsn = "mysql:host=$db_host;dbname=$db_name;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_general_ci"
];

try {
     $pdo = new PDO($dsn, $db_user, $db_pass, $options);
} catch (\PDOException $e) {
     die("Lỗi kết nối Database AMIBOND: " . $e->getMessage());
}

/**
 * LƯU Ý DÀNH CHO VŨ:
 * Kể từ bây giờ, anh hãy XÓA tất cả dòng 'session_start()' ở:
 * 1. Sidebar.php
 * 2. Login.php (Chỉ giữ lại ở file login nếu cần xử lý đặc biệt)
 * 3. Các trang nghiệp vụ khác (Index, Production, Packaging...)
 * Mọi thứ sẽ được điều khiển từ file Config này.
 */
?>