<?php
require 'config.php';
header('Content-Type: application/json');

// 1. Nhận dữ liệu
$ma_lo = $_POST['ma_lo'] ?? '';
$status = $_POST['status'] ?? '';

if (empty($ma_lo) || empty($status)) {
    echo json_encode(['success' => false, 'message' => 'Thiếu thông tin Mã lô hoặc Trạng thái']);
    exit;
}

try {
    // 2. Kiểm tra sự tồn tại của lô hàng
    $check = $pdo->prepare("SELECT ma_lo FROM lenh_san_xuat_log WHERE ma_lo = ?");
    $check->execute([$ma_lo]);
    if (!$check->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Mã lô không tồn tại']);
        exit;
    }

    // 3. Logic cập nhật thông minh theo từng trạng thái
    if ($status === 'DA_NAU_XONG') {
        /**
         * KHI HOÀN THÀNH:
         * - Chuyển trạng thái sang DA_NAU_XONG
         * - Reset uu_tien về 0 để đẩy lô hàng xuống cuối danh sách
         * - GIỮ NGUYÊN ngay_hoan_thanh (vì đây là Deadline của Vũ)
         */
        $sql = "UPDATE lenh_san_xuat_log 
                SET trang_thai = ?, 
                    uu_tien = 0 
                WHERE ma_lo = ?";
        $params = [$status, $ma_lo];

    } elseif ($status === 'DANG_NAU') {
        /**
         * KHI ĐANG SẢN XUẤT:
         * - Cập nhật trạng thái
         * - Ghi nhận thời gian bắt đầu nấu nếu chưa có
         */
        $sql = "UPDATE lenh_san_xuat_log 
                SET trang_thai = ?, 
                    ngay_san_xuat = IFNULL(ngay_san_xuat, NOW()) 
                WHERE ma_lo = ?";
        $params = [$status, $ma_lo];

    } else {
        /**
         * TRẠNG THÁI CHỜ SX HOẶC KHÁC:
         * - Chỉ cập nhật trạng thái đơn thuần
         */
        $sql = "UPDATE lenh_san_xuat_log SET trang_thai = ? WHERE ma_lo = ?";
        $params = [$status, $ma_lo];
    }

    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute($params);

    if ($result) {
        echo json_encode([
            'success' => true, 
            'message' => 'Đã cập nhật lô ' . $ma_lo . ' sang trạng thái ' . $status
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Lỗi thực thi lệnh cập nhật']);
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Lỗi hệ thống AMIBOND: ' . $e->getMessage()]);
}