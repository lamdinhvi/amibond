<?php
/**
 * FUNCTIONS: Quản lý khách hàng AMIBOND chuyên sâu
 * Hệ thống: ERP v3.1
 */

/**
 * Lấy danh sách khách hàng kèm thông tin Nhóm và Hệ số lợi nhuận
 * @param PDO $pdo
 * @param string $type ('CHINH_THUC' hoặc 'TIEM_NANG')
 * @return array
 */
function getCustomers($pdo, $type = 'CHINH_THUC') {
    // SQL nâng cao: 
    // 1. Join với bảng danh_muc_nhom_khach để lấy tên nhóm và hệ số lãi
    // 2. Sử dụng COALESCE để gán hệ số mặc định 1.20 nếu khách chưa có nhóm
    $sql = "SELECT 
                k.*, 
                n.ten_nhom, 
                COALESCE(n.he_so_loi_nhuan, 1.20) as he_so_loi_nhuan
            FROM danh_muc_khach_hang k
            LEFT JOIN danh_muc_nhom_khach n ON k.id_nhom_kh = n.id
            WHERE k.loai_kh = ? 
            ORDER BY k.ten_khach_hang ASC";
            
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$type]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Lấy thông tin chi tiết 1 khách hàng (dùng cho trang báo giá hoặc chỉnh sửa)
 */
function getCustomerDetail($pdo, $ma_kh) {
    $sql = "SELECT k.*, n.ten_nhom, n.he_so_loi_nhuan 
            FROM danh_muc_khach_hang k
            LEFT JOIN danh_muc_nhom_khach n ON k.id_nhom_kh = n.id
            WHERE k.ma_kh = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ma_kh]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Lấy danh sách người liên hệ của khách hàng
 */
function getCustomerContacts($pdo, $ma_kh) {
    $sql = "SELECT * FROM khach_hang_lien_he WHERE ma_kh = ? ORDER BY id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ma_kh]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Lấy danh sách tất cả các nhóm khách hàng (dùng cho Dropdown)
 */
function getAllCustomerGroups($pdo) {
    $sql = "SELECT * FROM danh_muc_nhom_khach ORDER BY he_so_loi_nhuan ASC";
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}
?>