<?php
require 'config.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. Tiếp nhận và làm sạch dữ liệu
    $ma_nl = trim($_POST['ma_nl']);
    $loai = $_POST['loai_giao_dich']; // 'NHAP' hoặc 'XUAT'
    $so_luong = floatval($_POST['so_luong']);

    // Kiểm tra dữ liệu đầu vào cơ bản
    if (empty($ma_nl) || $so_luong <= 0) {
        header("Location: stock_manager.php?msg=error_data");
        exit();
    }

    try {
        // BẮT ĐẦU GIAO DỊCH (Transaction)
        // Đảm bảo: Hoặc cả 2 bảng đều cập nhật, hoặc không bảng nào cả nếu có lỗi
        $pdo->beginTransaction();

        // 2. GHI NHẬT KÝ KHO (Bảng nhat_ky_kho)
        $sql_log = "INSERT INTO nhat_ky_kho (ma_nl, loai_giao_dich, so_luong) VALUES (?, ?, ?)";
        $stmt_log = $pdo->prepare($sql_log);
        $stmt_log->execute([$ma_nl, $loai, $so_luong]);

        // 3. CẬP NHẬT SỐ DƯ TỒN KHO (Bảng nguyen_lieu)
        if ($loai == 'NHAP') {
            // Trường hợp Nhập kho: Cộng thêm vào so_luong_ton
            $sql_update = "UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton + ? WHERE ma_nl = ?";
        } else {
            // Trường hợp Xuất kho: Cần kiểm tra tồn kho trước khi trừ
            $sql_check = "SELECT so_luong_ton FROM nguyen_lieu WHERE ma_nl = ? LIMIT 1";
            $stmt_check = $pdo->prepare($sql_check);
            $stmt_check->execute([$ma_nl]);
            $current_stock = $stmt_check->fetchColumn();

            if ($current_stock < $so_luong) {
                // Nếu không đủ hàng, hủy bỏ toàn bộ quá trình (Rollback)
                throw new Exception("Không đủ hàng tồn kho! (Hiện có: $current_stock)");
            }

            $sql_update = "UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton - ? WHERE ma_nl = ?";
        }

        $stmt_up = $pdo->prepare($sql_update);
        $stmt_up->execute([$so_luong, $ma_nl]);

        // HOÀN TẤT GIAO DỊCH
        $pdo->commit();
        
        // Chuyển hướng về trang quản lý với thông báo thành công
        header("Location: stock_manager.php?msg=success");
        exit();

    } catch (Exception $e) {
        // Nếu có bất kỳ lỗi nào, hủy bỏ mọi thay đổi đã thực hiện trong try{}
        $pdo->rollBack();
        
        // Trả về trang quản lý kèm thông báo lỗi cụ thể
        $error_msg = urlencode($e->getMessage());
        header("Location: stock_manager.php?msg=error&detail=$error_msg");
        exit();
    }
} else {
    // Nếu truy cập trực tiếp file không qua POST
    header("Location: stock_manager.php");
    exit();
}
?>