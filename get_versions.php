<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: get_versions.php
 * PHÂN HỆ: Lập Lịch Sản Xuất - API Lấy Danh Sách Phiên Bản (V3.2)
 * Cập nhật: Thay đổi cờ nhận diện thành is_default theo cấu trúc bảng thực tế.
 */
require 'config.php';

// Thiết lập phản hồi dưới dạng JSON chuẩn UTF-8
header('Content-Type: application/json; charset=utf-8');

// Lấy mã sản phẩm từ GET
$ma_sp = isset($_GET['ma_sp']) ? trim($_GET['ma_sp']) : '';

if (!empty($ma_sp)) {
    try {
        /**
         * SQL CẬP NHẬT (V3.2):
         * Bốc trường MAX(is_default) để truyền trạng thái phiên bản chính (1) hay phụ (0) sang Frontend.
         */
        $sql = "SELECT 
                    phien_ban, 
                    MAX(ten_phien_ban) as ten_v, 
                    MAX(ham_luong_ran_muc_tieu) as solids,
                    MAX(is_default) as is_default, 
                    SUM(khoi_luong_kg) as tong_kl_cong_thuc 
                FROM cong_thuc_san_pham 
                WHERE ma_sp = ? AND phien_ban IS NOT NULL
                GROUP BY phien_ban 
                ORDER BY CAST(phien_ban AS UNSIGNED) DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ma_sp]);
        $versions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Ép kiểu dữ liệu về số để cấu trúc JSON đồng nhất và Frontend dễ xử lý
        foreach ($versions as &$v) {
            $v['tong_kl_cong_thuc'] = (float)$v['tong_kl_cong_thuc'];
            $v['is_default'] = isset($v['is_default']) ? (int)$v['is_default'] : 0;
        }

        echo json_encode($versions ? $versions : []);

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false, 
            'message' => "Lỗi Database: " . $e->getMessage()
        ]);
    }
} else {
    echo json_encode([]);
}
exit;