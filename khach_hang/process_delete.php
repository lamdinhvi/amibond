<?php
/**
 * HỆ THỐNG AMIBOND ERP - XỬ LÝ CHUYỂN KHÁCH HÀNG VỀ TIỀM NĂNG (SOFT DELETE V2.0)
 * Khắc phục lỗi: Bổ sung khởi tạo session_start() để hệ thống nhận diện đúng quyền Admin/Kế toán.
 * Đồng bộ: Chuyển phân khúc loai_kh an toàn tại danh_muc_khach_hang và bảo toàn hồ sơ phẳng khach_hang_san_pham.
 */
require '../config.php';

// VÁ LỖI CỐT LÕI: Kích hoạt Session để đọc quyền hạn tài khoản đăng nhập
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Kiểm tra nghiêm ngặt quyền hạn tác nghiệp nội bộ AMIBOND
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'ke_toan'])) {
    die("❌ Lỗi phân quyền: Bạn không có quyền thực hiện thao tác hạ cấp phân khúc đối tác này.");
}

$ma_kh = isset($_GET['id']) ? trim($_GET['id']) : '';

if (empty($ma_kh)) {
    header("Location: customers.php?status=error&message=missing_id");
    exit;
}

try {
    // Sử dụng Transaction để đảm bảo tính toàn vẹn dữ liệu tuyệt đối khi chuyển đổi trạng thái
    $pdo->beginTransaction();

    // 1. Cập nhật phân khúc loai_kh thành 'TIEM_NANG' (Cơ chế Soft Delete an toàn)
    $sql_update_kh = "UPDATE danh_muc_khach_hang 
                      SET loai_kh = 'TIEM_NANG' 
                      WHERE ma_kh = ?";
    $stmt_kh = $pdo->prepare($sql_update_kh);
    $stmt_kh->execute([$ma_kh]);

    // 2. ĐỒNG BỘ NÂNG CẤP: Cập nhật hậu tố ghi chú vào tên khách hàng tại hồ sơ phẳng (nếu cần)
    // Việc này giúp Giám đốc khi xem trang 'product_distribution.php' biết ngay khách hàng này đã bị tạm dừng/hạ cấp
    $sql_update_profile = "UPDATE khach_hang_san_pham 
                           SET ten_khach_hang = CONCAT(ten_khach_hang, ' (TIỀM NĂNG)'),
                               ngay_cap_nhat = NOW() 
                           WHERE ma_kh = ? AND ten_khach_hang NOT LIKE '%(TIỀM NĂNG)%'";
    $stmt_profile = $pdo->prepare($sql_update_profile);
    $stmt_profile->execute([$ma_kh]);

    // Hoàn tất chuỗi hạch toán liên thông an toàn
    $pdo->commit();

    // Trả về kèm ID để Javascript bên customers.php highlight dòng vừa xử lý trực quan
    header("Location: customers.php?status=success&id=" . urlencode($ma_kh));
    exit;

} catch (PDOException $e) {
    // Thu hồi lệnh nếu lỗi hệ thống database xảy ra
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    
    // Hiển thị chi tiết lỗi kỹ thuật phục vụ Vũ cấu hình gỡ lỗi hệ trị mạng
    die("❌ Lỗi Database phát sinh khi Soft Delete: " . $e->getMessage());
}