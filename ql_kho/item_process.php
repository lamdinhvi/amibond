<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Xử lý Backend Thêm Mới Hàng Hóa & Quy Cách - V7.3 (ERP Enterprise Flat Structure)
 * Tối ưu: Đồng bộ hạch toán định mức trần Tồn kho tối đa (Max Stock Limit) phòng ngừa ứ đọng vốn lưu động.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_save'])) {
    // 1. Tiếp nhận và làm sạch dữ liệu đầu vào từ Form chứng từ
    $ma_hang      = strtoupper(trim($_POST['ma_hang']));
    $ten_hang     = trim($_POST['ten_hang']);
    $is_child     = trim($_POST['is_child'] ?? '0'); // '0': Mẹ (BTP), '1': Con (TP)
    $parent_id    = ($is_child === '1' && !empty($_POST['parent_id'])) ? $_POST['parent_id'] : null;
    $don_vi_tinh  = trim($_POST['don_vi_tinh']);
    $trong_luong  = (float)$_POST['trong_luong'];
    $ma_bb        = ($is_child === '1' && !empty($_POST['ma_bb'])) ? $_POST['ma_bb'] : null; // Chỉ quy cách con mới có vỏ bao bì
    
    // [NÂNG CẤP V7.3]: Tiếp nhận định mức sàn (Min) và định mức trần (Max) an toàn chéo
    $dinh_muc_min = (float)$_POST['dinh_muc_ton_kho'];
    $dinh_muc_max = (float)$_POST['ton_kho_toi_da'];

    // Tự động phân loại tính chất dựa trên cấu trúc phân cấp Mẹ - Con
    $tinh_chat    = ($parent_id === null) ? 'BTP' : 'Thành phẩm';

    try {
        $pdo->beginTransaction();

        // 2. Kiểm tra trùng mã hàng trước khi chèn (Tránh lỗi vỡ hệ thống Duplicate Entry)
        $stmt_check = $pdo->prepare("SELECT id FROM danh_muc_thanh_pham WHERE ma_hang = ?");
        $stmt_check->execute([$ma_hang]);
        if ($stmt_check->fetch()) {
            throw new Exception("Mã hàng hóa [$ma_hang] đã tồn tại trên hệ thống danh mục!");
        }

        // 3. [CONNECTED TO ton_kho_toi_da]: Chèn dữ liệu đồng bộ bao gồm cả định mức Trần - Sàn
        $sql_item = "INSERT INTO danh_muc_thanh_pham (
                        ma_hang, 
                        ten_hang, 
                        parent_id, 
                        don_vi_tinh, 
                        trong_luong, 
                        ma_bb, 
                        dinh_muc_ton_kho, 
                        ton_kho_toi_da, 
                        tinh_chat,
                        trang_thai
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";
        
        $stmt = $pdo->prepare($sql_item);
        $stmt->execute([
            $ma_hang, 
            $ten_hang, 
            $parent_id, 
            $don_vi_tinh, 
            $trong_luong, 
            $ma_bb, 
            $dinh_muc_min,
            $dinh_muc_max, // Hạch toán trần tối đa vào database
            $tinh_chat
        ]);

        // 4. PHÂN NHÁNH THÔNG MINH KHO KÉP: Khởi tạo dòng số dư ban đầu bằng 0
        if ($tinh_chat === 'BTP') {
            // Nếu là Hàng lỏng BTP (Bồn chứa gốc Mẹ): Khởi tạo sổ kho vào bồn lỏng
            $sql_stock_btp = "INSERT INTO ton_kho_btp (ma_btp, so_luong_ton) VALUES (?, 0)
                              ON DUPLICATE KEY UPDATE ma_btp = ma_btp";
            $pdo->prepare($sql_stock_btp)->execute([$ma_hang]);
        } else {
            // Nếu là Quy cách đóng gói thương mại (Hàng Con): Khởi tạo sổ kho pallet bãi thành phẩm
            $sql_stock_tp = "INSERT INTO ton_kho_hien_tai (ma_hang, so_luong_ton, gia_tri_ton) VALUES (?, 0, 0)
                             ON DUPLICATE KEY UPDATE ma_hang = ma_hang";
            $pdo->prepare($sql_stock_tp)->execute([$ma_hang]);
        }

        $pdo->commit();
        
        // Chuyển hướng về trang tổng với hiệu ứng Toaster thông báo thành công
        header("Location: item_list.php?success=add&code=" . urlencode($ma_hang));
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        
        // Trả lỗi thân thiện về giao diện nhập liệu giúp Vũ kiểm soát bug dễ dàng
        header("Location: item_add.php?type=" . ($is_child === '1' ? 'child' : 'parent') . "&error=" . urlencode($e->getMessage()));
        exit;
    }
} else {
    // Chặn đứng các truy cập bất hợp pháp trái phép không qua nút bấm form
    header("Location: item_list.php");
    exit;
}