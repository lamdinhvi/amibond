<?php
require 'config.php';
header('Content-Type: application/json');

// Lấy dữ liệu từ Form gửi lên (Đã bổ sung ung_dung)
$old_ma_sp      = $_POST['old_ma_sp'] ?? '';      // Mã hiện tại trong Database
$new_ma_sp      = $_POST['ma_sp'] ?? '';          // Mã nội bộ mới
$ma_thuong_mai  = $_POST['ma_thuong_mai'] ?? '';  // Mã thương mại
$hang_san_ban   = $_POST['hang_san_ban'] ?? 1;    // Trạng thái kinh doanh
$ten_sp         = $_POST['ten_sp'] ?? '';
$ung_dung       = $_POST['ung_dung'] ?? '';       // <--- Bổ sung nhận dữ liệu ứng dụng
$ghi_chu        = $_POST['ghi_chu'] ?? '';

if (empty($old_ma_sp) || empty($new_ma_sp)) {
    echo json_encode(['success' => false, 'message' => 'Thiếu thông tin mã sản phẩm.']);
    exit;
}

try {
    // Sử dụng Transaction để đảm bảo an toàn dữ liệu
    $pdo->beginTransaction();

    // 1. Cập nhật bảng Danh mục sản phẩm (Bổ sung ung_dung vào câu lệnh UPDATE)
    $sql1 = "UPDATE danh_muc_san_pham_moi 
             SET ma_sp = ?, ma_thuong_mai = ?, hang_san_ban = ?, ten_sp = ?, ung_dung = ?, ghi_chu = ? 
             WHERE ma_sp = ?";
    $stmt1 = $pdo->prepare($sql1);
    $stmt1->execute([$new_ma_sp, $ma_thuong_mai, $hang_san_ban, $ten_sp, $ung_dung, $ghi_chu, $old_ma_sp]);

    // 2. Cập nhật bảng Công thức sản phẩm (Nếu có thay đổi mã SP nội bộ)
    if ($old_ma_sp !== $new_ma_sp) {
        $sql2 = "UPDATE cong_thuc_san_pham SET ma_sp = ? WHERE ma_sp = ?";
        $stmt2 = $pdo->prepare($sql2);
        $stmt2->execute([$new_ma_sp, $old_ma_sp]);
        
        // Cập nhật mã SP ở bảng nhật ký sản xuất log nếu có
        $sql3 = "UPDATE lenh_san_xuat_log SET ma_sp = ? WHERE ma_sp = ?";
        $pdo->prepare($sql3)->execute([$new_ma_sp, $old_ma_sp]);
    }

    // Xác nhận hoàn tất các thay đổi
    $pdo->commit();
    
    echo json_encode(['success' => true]);

} catch (Exception $e) {
    // Nếu có lỗi, hủy bỏ mọi thay đổi trong Transaction
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    
    echo json_encode(['success' => false, 'message' => 'Lỗi hệ thống: ' . $e->getMessage()]);
}