<?php
/**
 * AMIBOND ERP - API Quản lý Nhóm Khách Hàng
 * Cập nhật: Tối ưu hóa bảo mật và xử lý phản hồi chuẩn HTTP
 */

require '../config.php';

// Ngăn chặn việc hiển thị lỗi HTML làm hỏng cấu trúc JSON
ini_set('display_errors', 0);
error_reporting(0);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    echo json_encode(['success' => false, 'message' => 'Phương thức không hợp lệ.']);
    exit;
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data || !isset($data['action'])) {
    http_response_code(400); // Bad Request
    echo json_encode(['success' => false, 'message' => 'Dữ liệu đầu vào không hợp lệ.']);
    exit;
}

$action = $data['action'];

try {
    switch ($action) {
        
        case 'add':
            $ten = isset($data['ten']) ? trim($data['ten']) : '';
            $margin = isset($data['margin']) ? floatval($data['margin']) : 0;

            if (empty($ten) || $margin <= 0) {
                throw new Exception("Tên nhóm và hệ số lãi phải hợp lệ (hệ số > 0).");
            }

            // Kiểm tra trùng tên (Chống Double-submit)
            $check = $pdo->prepare("SELECT id FROM danh_muc_nhom_khach WHERE LOWER(ten_nhom) = LOWER(?)");
            $check->execute([$ten]);
            if ($check->fetch()) {
                throw new Exception("Tên nhóm '{$ten}' đã tồn tại.");
            }

            $stmt = $pdo->prepare("INSERT INTO danh_muc_nhom_khach (ten_nhom, he_so_loi_nhuan) VALUES (?, ?)");
            $stmt->execute([$ten, $margin]);

            echo json_encode(['success' => true, 'message' => 'Đã thêm nhóm mới thành công!']);
            break;

        case 'delete':
            $id = isset($data['id']) ? intval($data['id']) : 0;

            if ($id <= 0) {
                throw new Exception("ID nhóm không hợp lệ.");
            }

            // Bảo vệ nhóm mặc định (Nếu Vũ có quy định ID 1 hoặc 2 là nhóm không được xóa)
            // if ($id == 1) throw new Exception("Không thể xóa nhóm mặc định của hệ thống.");

            $checkKH = $pdo->prepare("SELECT COUNT(*) FROM danh_muc_khach_hang WHERE id_nhom_kh = ?");
            $checkKH->execute([$id]);
            $count = $checkKH->fetchColumn();

            if ($count > 0) {
                throw new Exception("Hiện có $count đối tác thuộc nhóm này. Hãy chuyển nhóm cho họ trước khi xóa.");
            }

            $stmt = $pdo->prepare("DELETE FROM danh_muc_nhom_khach WHERE id = ?");
            $stmt->execute([$id]);

            echo json_encode(['success' => true, 'message' => 'Đã xóa nhóm thành công.']);
            break;

        case 'edit_margin':
            $id = isset($data['id']) ? intval($data['id']) : 0;
            $new_margin = isset($data['margin']) ? floatval($data['margin']) : 0;

            if ($id <= 0 || $new_margin <= 0) {
                throw new Exception("Dữ liệu cập nhật không hợp lệ.");
            }

            $stmt = $pdo->prepare("UPDATE danh_muc_nhom_khach SET he_so_loi_nhuan = ? WHERE id = ?");
            $stmt->execute([$new_margin, $id]);

            echo json_encode(['success' => true, 'message' => 'Cập nhật hệ số lãi thành công.']);
            break;

        default:
            throw new Exception("Hành động '{$action}' chưa được định nghĩa.");
    }

} catch (Exception $e) {
    // Không dùng http_response_code lỗi ở đây để Frontend vẫn nhận được JSON message
    echo json_encode([
        'success' => false, 
        'message' => $e->getMessage()
    ]);
}
?>