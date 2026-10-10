<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: delete_customer.php (Phân hệ: Danh mục đối tác & Nhà cung cấp)
 * CẬP NHẬT: Hỗ trợ phân biệt xóa Khách hàng hoặc Nhà cung cấp (NCC), tự động dọn sạch bảng liên quan và công nợ.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA QUYỀN ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$id = isset($_GET['id']) ? trim($_GET['id']) : '';
$type = isset($_GET['type']) ? trim($_GET['type']) : 'TIEM_NANG'; // TIEM_NANG, CHINH_THUC, hoặc NCC

if ($id) {
    try {
        $pdo->beginTransaction();
        
        // 1. XÓA CÁC BẢNG DỮ LIỆU LIÊN QUAN TRƯỚC
        if ($type === 'NCC') {
            // Dọn sạch công nợ và dữ liệu liên quan đến Nhà cung cấp
            $pdo->prepare("DELETE FROM so_du_cong_no WHERE ma_doi_tuong = ? AND loai_doi_tuong = 'NCC'")->execute([$id]);
            $pdo->prepare("DELETE FROM so_chi_tiet_cong_no WHERE ma_doi_tuong = ?")->execute([$id]);
            
            // Xóa địa chỉ, liên hệ nếu có chung bảng
            $pdo->prepare("DELETE FROM khach_hang_dia_chi WHERE ma_kh = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM khach_hang_lien_he WHERE ma_kh = ?")->execute([$id]);
        } else {
            // Dọn sạch dữ liệu của Khách hàng
            $pdo->prepare("DELETE FROM khach_hang_dia_chi WHERE ma_kh = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM khach_hang_lien_he WHERE ma_kh = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM khach_hang_san_pham WHERE ma_kh = ?")->execute([$id]);
        }
        
        // 2. XÓA ĐỐI TƯỢNG GỐC TẠI MASTER DATA
        $pdo->prepare("DELETE FROM danh_muc_khach_hang WHERE ma_kh = ?")->execute([$id]);
        
        // Xác nhận hoàn tất chuỗi tác vụ
        $pdo->commit();
        
        // Điều hướng phản hồi giao diện thông minh theo phân khúc
        if ($type === 'NCC') {
            $redirect = 'supplier_list.php'; // Hoặc tên file quản lý nhà cung cấp của bạn
        } else {
            $redirect = ($type === 'TIEM_NANG') ? 'potential_customers.php' : 'customers.php';
        }
        
        header("Location: $redirect?delete_success=1");
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        die("❌ Hệ thống AMIBOND gặp lỗi tác nghiệp khi xóa đối tượng: " . $e->getMessage());
    }
} else {
    die("⚠️ Yêu cầu không hợp lệ: Thiếu mã định danh (id/ma_kh) để thực thi lệnh xóa!");
}