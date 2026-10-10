<?php
require 'config.php';
header('Content-Type: application/json');

// Chỉ cho phép truy cập nếu là POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Phương thức không hợp lệ.']);
    exit;
}

$ma_sp = $_POST['ma_sp'] ?? '';
$version = (int)($_POST['version'] ?? 0);

try {
    if (empty($ma_sp) || $version <= 0) {
        throw new Exception("Thông tin sản phẩm hoặc phiên bản không hợp lệ.");
    }

    // --- CHỐT 1: KIỂM TRA BẢN CHÍNH THỨC ---
    $stmt = $pdo->prepare("SELECT is_default FROM cong_thuc_san_pham WHERE ma_sp = ? AND phien_ban = ? LIMIT 1");
    $stmt->execute([$ma_sp, $version]);
    $res = $stmt->fetch();

    if (!$res) throw new Exception("Không tìm thấy dữ liệu phiên bản v.$version.");
    if ($res['is_default'] == 1) {
        throw new Exception("Đây là bản CHÍNH THỨC của hệ thống. Vũ vui lòng đặt bản khác làm mặc định trước khi xóa bản này.");
    }

    // --- CHỐT 2: KIỂM TRA TRONG LỆNH SẢN XUẤT (lenh_san_xuat_log) ---
    // Kiểm tra xem phiên bản này đã từng được lên lệnh sản xuất chưa
    $stmt_check_log = $pdo->prepare("SELECT COUNT(*) FROM lenh_san_xuat_log WHERE ma_sp = ? AND phien_ban = ?");
    $stmt_check_log->execute([$ma_sp, $version]);
    
    if ($stmt_check_log->fetchColumn() > 0) {
        throw new Exception("Phiên bản v.$version đã tồn tại trong Lịch sử lệnh sản xuất. Không thể xóa");
    }

    // --- BƯỚC CUỐI: THỰC HIỆN XÓA ---
    $pdo->beginTransaction();

    $stmt_del = $pdo->prepare("DELETE FROM cong_thuc_san_pham WHERE ma_sp = ? AND phien_ban = ?");
    $stmt_del->execute([$ma_sp, $version]);

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => "Đã xóa sạch dữ liệu phiên bản v.$version thành công!"]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}