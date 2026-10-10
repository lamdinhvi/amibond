<?php
require 'config.php';
header('Content-Type: application/json');

// Đọc dữ liệu từ phía Client
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!empty($data['items']) && !empty($data['ten_ban_nhap'])) {
    try {
        $items_to_save = [];
        $tong_ti_le = 0;

        foreach ($data['items'] as $item) {
            // Loại bỏ các dòng trống hoặc mã nguyên liệu không hợp lệ
            if (empty($item['ma_nl']) || $item['ma_nl'] == "0") continue;

            $ti_le = (float)$item['ti_le'];
            $tong_ti_le += $ti_le;

            $items_to_save[] = [
                'ma_nl'  => $item['ma_nl'],
                'ten_nl' => $item['ten_nl'] ?? '', 
                'gia'    => (float)$item['gia_tai_thoi_diem'], // Giá đóng băng
                'ti_le'  => $ti_le
            ];
        }

        // Kiểm tra nếu danh sách sau khi lọc bị trống
        if (empty($items_to_save)) {
            echo json_encode(['success' => false, 'message' => 'Danh sách nguyên liệu không hợp lệ.']);
            exit;
        }

        // Lưu vào Database
        // Lưu ý: Cột ngay_tao nếu bạn để kiểu CURRENT_TIMESTAMP trong DB thì không cần thêm vào SQL này
        $stmt = $pdo->prepare("INSERT INTO cong_thuc_sandbox (ten_ban_nhap, du_lieu_json, gia_du_toan, ngay_tao) VALUES (?, ?, ?, NOW())");
        
        $stmt->execute([
            $data['ten_ban_nhap'],
            json_encode($items_to_save, JSON_UNESCAPED_UNICODE),
            (float)$data['gia_du_toan']
        ]);

        echo json_encode([
            'success' => true, 
            'message' => 'Đã đóng băng giá và lưu bản nháp thành công!',
            'tong_ti_le' => $tong_ti_le
        ]);

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Lỗi hệ thống: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Vui lòng nhập tên bản nháp và chọn ít nhất một nguyên liệu.']);
}