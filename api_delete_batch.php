<?php
require 'config.php';
header('Content-Type: application/json');

$ma_lo = $_GET['ma_lo'] ?? '';

if (empty($ma_lo)) {
    echo json_encode(['success' => false, 'message' => 'Không nhận được mã lô để xóa']);
    exit;
}

try {
    $pdo->beginTransaction();

    // Kiểm tra xem lô có đang sản xuất không (nếu đang nấu thì không cho xóa)
    $stmt_check = $pdo->prepare("SELECT trang_thai FROM lenh_san_xuat_log WHERE ma_lo = ?");
    $stmt_check->execute([$ma_lo]);
    $trang_thai = $stmt_check->fetchColumn();

    if ($trang_thai === 'DANG_NAU') {
        throw new Exception("Lô hàng đang trong quá trình sản xuất, không thể xóa!");
    }

    // 1. Xóa toàn bộ dữ liệu chi tiết nạp liệu / rework liên quan đến mã lô này trước
    $stmt_detail = $pdo->prepare("DELETE FROM lenh_san_xuat_nguyen_lieu_chi_tiet WHERE ma_lo = ?");
    $stmt_detail->execute([$ma_lo]);

    // 2. Thực hiện xóa lệnh sản xuất chính trong bảng log
    $stmt = $pdo->prepare("DELETE FROM lenh_san_xuat_log WHERE ma_lo = ?");
    $stmt->execute([$ma_lo]);

    $pdo->commit();
    echo json_encode(['success' => true]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()]);
}