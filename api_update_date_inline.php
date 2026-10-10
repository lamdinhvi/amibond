<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Tệp API: Cập nhật nhanh thông tin điều phối Lệnh sản xuất (Inline Update Engine)
 * Xử lý: Nhận lệnh hiệu chỉnh trực tiếp từ lưới danh sách và cập nhật thời gian thực vào bảng lenh_san_xuat_log.
 */
error_reporting(0);
ini_set('display_errors', 0);

require 'config.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Phương thức truy vấn không hợp lệ.']);
    exit;
}

// 1. Tiếp nhận dữ liệu đồng bộ từ biểu mẫu gửi lên
$ma_lo = isset($_POST['ma_lo']) ? trim($_POST['ma_lo']) : '';
$field = isset($_POST['field']) ? trim($_POST['field']) : ''; 
$value = isset($_POST['value']) ? trim($_POST['value']) : '';

// 2. DANH SÁCH MỞ RỘNG: Các cột nghiệp vụ hợp lệ cho phép sửa đổi nhanh trên lưới
$allowed_fields = ['ngay_san_xuat', 'ngay_hoan_thanh', 'uu_tien', 'muc_dich', 'ca_sx'];

if (!empty($ma_lo) && in_array($field, $allowed_fields)) {
    try {
        // 3. ÉP KIỂU SỐ NGUYÊN: Nếu điều chỉnh độ ưu tiên thì đưa về định dạng INT để bảo vệ toàn vẹn DB
        if ($field === 'uu_tien') {
            $value = (int)$value;
            if ($value < 1) $value = 1; // Độ ưu tiên tối thiểu luôn là 1
        }

        // 4. THỰC THI GHI SỔ: Cập nhật động trường dữ liệu tương ứng của số lô chỉ định
        $stmt = $pdo->prepare("UPDATE lenh_san_xuat_log SET $field = ? WHERE ma_lo = ?");
        $stmt->execute([$value, $ma_lo]);
        
        echo json_encode(['success' => true]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => "Lỗi đồng bộ dữ liệu hạ tầng: " . $e->getMessage()]);
        exit;
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Cột dữ liệu không nằm trong danh mục cấp phép hoặc thiếu mã định danh lô.']);
    exit;
}