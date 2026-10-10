<?php
require 'config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    // Truy vấn kết hợp: Lấy thông tin chung của lô sản xuất và chi tiết nguyên liệu thực dùng
    $sql = "SELECT 
                l.ma_lo,
                l.ma_sp,
                l.ten_sp,
                l.phien_ban,
                l.tong_kl,
                l.visco_thuc_te,
                l.solids_thuc_te,
                n.ma_nl,
                nl.ten_nl,
                nl.ma_nhom,
                n.so_luong AS kl_nguyen_lieu_thuc_dung,
                l.ngay_tao AS thoi_gian_san_xuat,
                l.ghi_chu_hu_hai
            FROM lenh_san_xuat_log l
            JOIN nhat_ky_kho n ON n.ghi_chu LIKE CONCAT('%', l.ma_lo, '%')
            JOIN nguyen_lieu nl ON n.ma_nl = nl.ma_nl
            WHERE n.loai_giao_dich = 'XUAT'
            ORDER BY l.ngay_tao DESC, n.ma_nl ASC";

    $stmt = $pdo->query($sql);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode($data);

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}