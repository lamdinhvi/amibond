<?php
/**
 * HỆ THỐNG AMIBOND - API LIÊN THÔNG KIỂM TRA ĐƠN GIÁ THÀNH PHẨM V2.5
 * Trang: api_get_versions_check_price.php
 * Cập nhật: Đồng bộ 100% trục dữ liệu, bốc thêm trường gia_thanh_tong và gia_thanh_tong_da_chot từ bảng quan_ly_gia_thanh.
 * Khắc phục: Xử lý lỗi lặp nhân bản số liệu khi SUM công thức (Group trước, JOIN sau) để giá không bao giờ bị lệch.
 */
require '../config.php';
header('Content-Type: application/json; charset=utf-8');

// Kiểm tra quyền đăng nhập ngầm để đảm bảo an toàn dữ liệu nội bộ
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    echo json_encode([]);
    exit;
}

$ma_sp = isset($_GET['ma_sp']) ? trim($_GET['ma_sp']) : '';

if (empty($ma_sp)) {
    echo json_encode([]);
    exit;
}

try {
    /**
          * LUỒNG TỐI ƯU SQL ENTERPRISE: 
     * Bước 1: Gom nhóm tính tổng giá vốn nguyên liệu thô (gia_von_nl) theo từng phiên bản trong bảng công thức trước.
     * Bước 2: LEFT JOIN kết quả phẳng đó sang bảng quan_ly_gia_thanh để bốc chuẩn xác chi phí và giá thành đã chốt.
     * Hiệu quả: Loại bỏ triệt để 100% lỗi nhân bản dòng (Data Duplication) trong câu lệnh SQL cũ.
     */
    $sql = "SELECT 
                sub_bom.phien_ban, 
                sub_bom.gia_von_nl,
                IFNULL(q.chi_phi_co_dinh, 0) as chi_phi_co_dinh,
                IFNULL(q.chi_phi_canh_tranh, 0) as chi_phi_canh_tranh,
                IFNULL(q.gia_thanh_tong, 0) as gia_thanh_tong,
                IFNULL(q.gia_thanh_tong_da_chot, 0) as gia_thanh_tong_da_chot
            FROM (
                SELECT phien_ban, ma_sp, SUM(IFNULL(thanh_tien, 0)) as gia_von_nl
                FROM cong_thuc_san_pham
                WHERE ma_sp = ?
                GROUP BY phien_ban
            ) sub_bom
            LEFT JOIN quan_ly_gia_thanh q ON sub_bom.ma_sp = q.ma_sp
            ORDER BY sub_bom.phien_ban DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ma_sp]);
    $versions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Trả kết quả JSON sạch, định dạng số chuẩn xác về cho Front-end check_price.php nhận diện
    echo json_encode($versions, JSON_NUMERIC_CHECK | JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    // Trường hợp lỗi kết nối hoặc phân đoạn database, trả mảng rỗng để không crash ứng dụng
    echo json_encode([]);
    exit;
}