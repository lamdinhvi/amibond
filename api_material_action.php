<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ backend: api_material_action.php (Bản V12.4 - Tối giản hóa luồng lưu cấu hình)
 * Tính năng: Xử lý Thêm/Sửa/Xóa nguyên liệu liên thông luồng điều tiết vật tư ERP
 * Vận hành: KHÔNG tự động cập nhật đổi mã sang các bảng phụ để tránh lỗi khóa ngoại 1452.
 *           Chỉ cập nhật thuần túy thông tin cấu hình và cột danh_muc_nl của nguyên liệu thô.
 */
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

// Kiểm tra phiên làm việc bảo mật
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Hết phiên đăng nhập, vui lòng tải lại trang!']);
    exit;
}

$action = $_POST['action'] ?? '';
$ma_nl = strtoupper(trim($_POST['ma_nl'] ?? '')); 
$old_ma_nl = strtoupper(trim($_POST['old_ma_nl'] ?? '')); 

if (empty($ma_nl) && ($action === 'add' || $action === 'edit' || $action === 'delete')) {
    echo json_encode(['success' => false, 'message' => 'Mã nguyên liệu không được để trống']);
    exit;
}

try {
    $pdo->beginTransaction();

    if ($action === 'add' || $action === 'edit') {
        $ten_nl = $_POST['ten_nl'] ?? '';
        $ten_nl_sx = $_POST['ten_nl_sx'] ?? '';
        $mo_ta = $_POST['mo_ta'] ?? '';
        $ma_nhom = $_POST['ma_nhom'] ?? '';
        $ghi_chu_nhom = $_POST['ghi_chu_nhom'] ?? '';
        $gia_nl = (float)($_POST['gia_nl'] ?? 0);
        $don_vi_tinh = $_POST['don_vi_tinh'] ?? 'kg';
        $danh_muc_nl = $_POST['danh_muc_nl'] ?? ''; // Nhận giá trị phân luồng nghiệp vụ mới ('SX_THUONG_MAI')

        if ($action === 'add') {
            // 1. Kiểm tra trùng mã khi thêm mới
            $check = $pdo->prepare("SELECT COUNT(*) FROM nguyen_lieu WHERE ma_nl = ?");
            $check->execute([$ma_nl]);
            if ($check->fetchColumn() > 0) {
                $pdo->rollBack();
                echo json_encode(['success' => false, 'message' => 'Lỗi: Mã nguyên liệu này đã tồn tại!']);
                exit;
            }

            // Thêm mới nguyên liệu kèm tính chất điều tiết
            $sql = "INSERT INTO nguyen_lieu (ma_nl, ten_nl, ten_nl_sx, mo_ta, ma_nhom, ghi_chu_nhom, gia_nl, don_vi_tinh, ngay_ap_dung, danh_muc_nl, so_luong_ton) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), ?, 0.00)";
            $pdo->prepare($sql)->execute([$ma_nl, $ten_nl, $ten_nl_sx, $mo_ta, $ma_nhom, $ghi_chu_nhom, $gia_nl, $don_vi_tinh, $danh_muc_nl]);
        
        } else {
            // 2. Chỉnh sửa (Edit) - CHỈ cập nhật thông tin cấu hình trên bảng nguyên liệu gốc
            // Tuyệt đối không tự động đổi mã liên thông hay đồng bộ sang ton_kho_btp hay danh_muc_thanh_pham
            $sql = "UPDATE nguyen_lieu SET 
                        ma_nl = ?, ten_nl = ?, ten_nl_sx = ?, mo_ta = ?, 
                        ma_nhom = ?, ghi_chu_nhom = ?, gia_nl = ?, don_vi_tinh = ?,
                        danh_muc_nl = ?
                    WHERE ma_nl = ?";
            $pdo->prepare($sql)->execute([$ma_nl, $ten_nl, $ten_nl_sx, $mo_ta, $ma_nhom, $ghi_chu_nhom, $gia_nl, $don_vi_tinh, $danh_muc_nl, $old_ma_nl]);
        }

        // 3. CẬP NHẬT NHẬT KÝ LỊCH SỬ GIÁ
        $stmt_last = $pdo->prepare("SELECT gia_nl FROM gia_nguyen_lieu WHERE ma_nl = ? ORDER BY id DESC LIMIT 1");
        $stmt_last->execute([$ma_nl]);
        $last_price = $stmt_last->fetchColumn();

        if ($last_price === false || (float)$last_price !== $gia_nl) {
            $sql_gia = "INSERT INTO gia_nguyen_lieu (ma_nl, gia_nl, ngay_ap_dung, ghi_chu, ngay_tao) VALUES (?, ?, CURDATE(), ?, NOW())";
            $pdo->prepare($sql_gia)->execute([$ma_nl, $gia_nl, 'Cập nhật từ Danh mục']);
        }

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Cập nhật thành công']);
        exit;

    } elseif ($action === 'delete') {
        // Chặn xóa an toàn nếu nguyên liệu đang nằm trong kết cấu công thức
        $check = $pdo->prepare("SELECT COUNT(*) FROM cong_thuc_san_pham WHERE ma_nl = ?");
        $check->execute([$ma_nl]);
        
        if ($check->fetchColumn() > 0) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Không thể xóa! Nguyên liệu đang được dùng trong công thức sản xuất.']);
            exit;
        }

        // Xóa bảng con trước để tránh dính ngoại khóa
        $pdo->prepare("DELETE FROM gia_nguyen_lieu WHERE ma_nl = ?")->execute([$ma_nl]);
        
        // Xóa bảng cha
        $pdo->prepare("DELETE FROM nguyen_lieu WHERE ma_nl = ?")->execute([$ma_nl]);
        
        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Xóa nguyên liệu thành công!']);
        exit;
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Lỗi Database: ' . $e->getMessage()]);
    exit;
}