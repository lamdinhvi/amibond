<?php
require 'config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ma_sp = $_POST['ma_sp'] ?? '';
    $phien_ban = $_POST['phien_ban'] ?? '';

    if (empty($ma_sp) || empty($phien_ban)) {
        echo json_encode(['success' => false, 'message' => 'Thiếu dữ liệu đầu vào!']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Bước 1: Đưa tất cả phiên bản của mã hàng này về 0
        $sql_reset = "UPDATE cong_thuc_san_pham SET is_default = 0 WHERE ma_sp = ?";
        $pdo->prepare($sql_reset)->execute([$ma_sp]);

        // Bước 2: Thiết lập phiên bản được chọn làm bản chính (1)
        $sql_set = "UPDATE cong_thuc_san_pham SET is_default = 1 WHERE ma_sp = ? AND phien_ban = ?";
        $pdo->prepare($sql_set)->execute([$ma_sp, $phien_ban]);

        /**
         * BƯỚC 3 (NÂNG CẤP): TỰ ĐỘNG CẬP NHẬT GIÁ VỐN MỚI VÀO BẢNG QUẢN LÝ GIÁ THÀNH
         * Điều này giúp trang "Quản lý giá thành" và "Check giá nhanh" luôn lấy số mới nhất của bản chính.
         */
        // A. Tính tổng giá vốn của phiên bản vừa chọn làm chính
        $sql_get_price = "SELECT SUM(thanh_tien) FROM cong_thuc_san_pham WHERE ma_sp = ? AND phien_ban = ?";
        $stmt_price = $pdo->prepare($sql_get_price);
        $stmt_price->execute([$ma_sp, $phien_ban]);
        $new_von_nl = $stmt_price->fetchColumn() ?: 0;

        // B. Cập nhật vào bảng quan_ly_gia_thanh (Trường gia_von_sandbox hoặc gia_von_sandbox_luc_chot tùy logic của Vũ)
        // Ở đây tôi cập nhật vào gia_von_sandbox để Vũ có thể kiểm tra lại trước khi chốt tổng
        $sql_update_base = "UPDATE quan_ly_gia_thanh 
                            SET gia_von_sandbox = ?, ngay_cap_nhat = NOW() 
                            WHERE ma_sp = ?";
        $pdo->prepare($sql_update_base)->execute([$new_von_nl, $ma_sp]);

        $pdo->commit();
        echo json_encode([
            'success' => true, 
            'message' => "✅ Đã thiết lập v.{$phien_ban} làm bản chính.\n💰 Giá vốn mới: " . number_format($new_von_nl, 0, ',', '.') . "đ"
        ]);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()]);
    }
}