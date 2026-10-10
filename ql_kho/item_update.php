<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Xử lý Backend Cập Nhật Thay Đổi Hàng Hóa & Quy Cách - V7.3 (ERP Enterprise Flat Structure)
 * Tối ưu: Bổ sung cập nhật đồng bộ định mức trần Tồn kho tối đa (Max Stock Limit) phòng ngừa ứ đọng vốn và không gian bãi bồn.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_update'])) {
    // 1. Tiếp nhận và làm sạch dữ liệu từ Form chỉnh sửa gửi lên
    $id           = $_POST['id'];
    $ma_hang      = strtoupper(trim($_POST['ma_hang']));
    $ten_hang     = trim($_POST['ten_hang']);
    $is_child     = trim($_POST['is_child'] ?? '0'); // '0': Mẹ (BTP), '1': Con (TP)
    $parent_id    = ($is_child === '1' && !empty($_POST['parent_id'])) ? $_POST['parent_id'] : null;
    $don_vi_tinh  = trim($_POST['don_vi_tinh']);
    $trong_luong  = (float)$_POST['trong_luong'];
    $ma_bb        = ($is_child === '1' && !empty($_POST['ma_bb'])) ? $_POST['ma_bb'] : null; // Chỉ quy cách con mới liên kết vỏ
    
    // [NÂNG CẤP V7.3]: Tiếp nhận bộ đôi tham số định mức Trần - Sàn mới
    $dinh_muc_min = (float)$_POST['dinh_muc_ton_kho'];
    $dinh_muc_max = (float)$_POST['ton_kho_toi_da'];

    // Tự động tính toán lại tính chất để tránh lỗi cấu hình chéo
    $tinh_chat    = ($parent_id === null) ? 'BTP' : 'Thành phẩm';

    try {
        // 2. Thực thi câu lệnh UPDATE toàn diện [Bổ sung thêm trường ton_kho_toi_da]
        $sql = "UPDATE danh_muc_thanh_pham SET 
                ma_hang = ?, 
                ten_hang = ?, 
                parent_id = ?, 
                don_vi_tinh = ?, 
                trong_luong = ?, 
                ma_bb = ?, 
                dinh_muc_ton_kho = ?,
                ton_kho_toi_da = ?,
                tinh_chat = ?
                WHERE id = ?";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $ma_hang, 
            $ten_hang, 
            $parent_id, 
            $don_vi_tinh, 
            $trong_luong, 
            $ma_bb, 
            $dinh_muc_min, 
            $dinh_muc_max, // Nạp định mức trần an toàn vào câu lệnh đồng bộ
            $tinh_chat,
            $id
        ]);

        // 3. Khớp chuẩn URL Parameter với trang hiển thị item_list.php để kích hoạt Toaster Alert
        header("Location: item_list.php?update=success&code=" . urlencode($ma_hang));
        exit;
    } catch (Exception $e) {
        // Trả lỗi hệ thống chi tiết trong trường hợp vi phạm ràng buộc khóa ngoại dữ liệu
        die("<div class='alert alert-danger m-3 fw-bold'>Lỗi đồng bộ dữ liệu cập nhật danh mục: " . $e->getMessage() . "</div>");
    }
} else {
    // Chặn đứng các truy cập trái phép cố tình gọi file trực tiếp
    header("Location: item_list.php");
    exit;
}