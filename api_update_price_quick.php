<?php
require 'config.php';

// Thiết lập header trả về JSON
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['ma_nl'])) {
    echo json_encode(['success' => false, 'message' => 'Dữ liệu không hợp lệ']);
    exit;
}

$ma_nl = $input['ma_nl'];
$gia_nl = (float)($input['gia_nl'] ?? 0);
$only_date = isset($input['only_date']) ? $input['only_date'] : false;

// LOGIC MỚI: Lấy ngày từ Vũ gửi sang, nếu không có thì lấy hôm nay
$ngay_nhap_custom = !empty($input['ngay_nhap']) ? $input['ngay_nhap'] : date('Y-m-d');

// Tạo timestamp đầy đủ để lưu vào cột ngay_tao (dùng để tính 30 ngày)
// Thêm giờ hiện tại vào để đảm bảo bản ghi mới luôn có thời gian lớn nhất nếu nhập nhiều lần trong ngày
$ngay_tao_db = $ngay_nhap_custom . " " . date('H:i:s');

try {
    $pdo->beginTransaction();

    // 1. Chèn lịch sử giá mới vào bảng gia_nguyen_lieu
    // Sử dụng $ngay_nhap_custom cho ngày áp dụng và $ngay_tao_db cho ngày tạo (bộ đếm 30 ngày)
    $sqlInsert = "INSERT INTO gia_nguyen_lieu (ma_nl, gia_nl, ngay_ap_dung, ngay_tao, ghi_chu) 
                  VALUES (?, ?, ?, ?, ?)";
    $stmt = $pdo->prepare($sqlInsert);
    
    $ghi_chu = $only_date ? "Gia hạn ngày (Chọn: $ngay_nhap_custom)" : "Cập nhật nhanh (Chọn: $ngay_nhap_custom)";
    
    $stmt->execute([
        $ma_nl, 
        $gia_nl, 
        $ngay_nhap_custom, // ngay_ap_dung
        $ngay_tao_db,      // ngay_tao (Cột Vũ dùng để tính 30 ngày cảnh báo)
        $ghi_chu
    ]);

    // 2. Cập nhật giá tĩnh ở bảng danh mục nguyên liệu để đồng bộ hiển thị nhanh
    $stmt2 = $pdo->prepare("UPDATE nguyen_lieu SET gia_nl = ? WHERE ma_nl = ?");
    $stmt2->execute([$gia_nl, $ma_nl]);

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Đã cập nhật dữ liệu ngày ' . date('d/m/Y', strtotime($ngay_nhap_custom))]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Lỗi hệ thống AMIBOND: ' . $e->getMessage()]);
}