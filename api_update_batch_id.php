<?php
require 'config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $old_ma_lo = $_POST['old_ma_lo'] ?? '';
    $new_ma_lo = trim($_POST['new_ma_lo'] ?? '');

    try {
        // Kiểm tra xem mã mới đã tồn tại chưa
        $check = $pdo->prepare("SELECT COUNT(*) FROM lenh_san_xuat_log WHERE ma_lo = ?");
        $check->execute([$new_ma_lo]);
        if ($check->fetchColumn() > 0) {
            echo json_encode(['success' => false, 'message' => 'Mã lô mới đã tồn tại trên hệ thống!']);
            exit;
        }

        // Thực hiện cập nhật khóa chính
        $sql = "UPDATE lenh_san_xuat_log SET ma_lo = ? WHERE ma_lo = ? AND trang_thai = 'CHO_NAU'";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$new_ma_lo, $old_ma_lo]);

        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Lỗi DB: ' . $e->getMessage()]);
    }
}