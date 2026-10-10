<?php
/**
 * AMIBOND - Hệ thống Quản trị Nội bộ
 * API: Xóa sản phẩm khỏi hồ sơ đơn giá của khách hàng (Xử lý theo khóa chính ID)
 * Phương thức: POST
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Phương thức request không được hỗ trợ.']);
    exit;
}

require_once '../config.php'; 

try {
    // Tiếp nhận ID duy nhất của dòng cần xóa
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;

    if ($id <= 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Mã định danh bản ghi (ID) không hợp lệ.'
        ]);
        exit;
    }

    if (!isset($pdo)) {
        throw new Exception("Không tìm thấy cấu hình kết nối database (\$pdo).");
    }

    // Câu lệnh SQL xóa trực tiếp dựa theo khóa chính ID của bảng khach_hang_san_pham
    $sql = "DELETE FROM khach_hang_san_pham WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id]);

    if ($stmt->rowCount() > 0) {
        echo json_encode([
            'success' => true,
            'message' => 'Đã xóa sản phẩm thành công khỏi hồ sơ khách hàng.'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Không tìm thấy dữ liệu hoặc bản ghi này đã được xử lý xóa trước đó.'
        ]);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Lỗi kết nối hệ thống CSDL: ' . $e->getMessage()
    ]);
}