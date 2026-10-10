<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND ERP
 * API: Đồng bộ chuỗi giá bán thành phẩm (WIP) & cập nhật danh mục sản phẩm (Bản V3.1)
 * Khắc phục: Giữ nguyên cấu trúc SQL thuần V3.0, bổ sung đồng bộ trực tiếp cột gia_nl ở bảng nguyen_lieu tại Bước 2.
 */
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

try {
    $pdo->beginTransaction();

    /**
     * BƯỚC 1: Cập nhật giá thành dự kiến vào danh mục sản phẩm.
     * Thuật toán bốc trực tiếp gia_nl áp dụng hiện tại (ngay_ap_dung <= CURDATE) nhân ti_le_phan_tram.
     * Hệ thức: ROUND( (Tổng tiền nguyên liệu tính động theo ngày thực tế) + (Tổng tiền NL * % Chi phí sản xuất), 0 )
     */
    $sql1 = "UPDATE danh_muc_san_pham_moi d
             SET d.gia_thanh_du_kien = (
                SELECT ROUND(
                    COALESCE(SUM(
                        (SELECT g2.gia_nl FROM gia_nguyen_lieu g2 
                         WHERE g2.ma_nl = t1.ma_nl AND g2.ngay_ap_dung <= CURDATE() 
                         ORDER BY g2.ngay_ap_dung DESC, g2.id DESC LIMIT 1) * t1.ti_le_phan_tram / 100
                    ), 0) + 
                    (
                        COALESCE(SUM(
                            (SELECT g3.gia_nl FROM gia_nguyen_lieu g3 
                             WHERE g3.ma_nl = t1.ma_nl AND g3.ngay_ap_dung <= CURDATE() 
                             ORDER BY g3.ngay_ap_dung DESC, g3.id DESC LIMIT 1) * t1.ti_le_phan_tram / 100
                        ), 0) * (d.chi_phi_sx_percent / 100)
                    ), 
                0)
                FROM cong_thuc_san_pham t1
                WHERE t1.ma_sp = d.ma_sp 
                AND t1.is_default = 1
             )
             WHERE d.ma_sp IN (SELECT DISTINCT ma_sp FROM cong_thuc_san_pham WHERE is_default = 1)";
    $pdo->exec($sql1);

    /**
     * BƯỚC 2: Thông chuỗi giá - Đẩy giá thành dự kiến từ danh mục SP
     * vào bảng lịch sử giá (gia_nguyen_lieu) ĐỒNG THỜI cập nhật cột gia_nl ở danh mục gốc (nguyen_lieu)
     */
    // Lệnh A: Cập nhật bảng lịch sử giá_nguyen_lieu (Giữ nguyên của bạn)
    $sql2_history = "UPDATE gia_nguyen_lieu g
                     JOIN nguyen_lieu n ON g.ma_nl = n.ma_nl
                     JOIN danh_muc_san_pham_moi d ON n.ma_sp_lien_ket = d.ma_sp
                     SET g.gia_nl = d.gia_thanh_du_kien
                     WHERE n.ma_nhom = 'BAN_THANH_PHAM' OR n.ma_nl LIKE 'WIP%'";
    $pdo->exec($sql2_history);

    // Lệnh B: ✅ CẬP NHẬT ĐỒNG BỘ CỘT gia_nl TRONG BẢNG nguyen_lieu THEO Ý BẠN
    $sql2_main = "UPDATE nguyen_lieu n
                  JOIN danh_muc_san_pham_moi d ON n.ma_sp_lien_ket = d.ma_sp
                  SET n.gia_nl = d.gia_thanh_du_kien
                  WHERE n.ma_nhom = 'BAN_THANH_PHAM' OR n.ma_nl LIKE 'WIP%'";
    $pdo->exec($sql2_main);

    /**
     * BƯỚC 3: Cập nhật và làm mới lại toàn bộ cột thanh_tien cho các dòng sử dụng Bán thành phẩm (WIP) trong bảng công thức.
     */
    $sql3 = "UPDATE cong_thuc_san_pham ct
             JOIN gia_nguyen_lieu g ON ct.ma_nl = g.ma_nl
             JOIN (
                SELECT ma_nl, MAX(id) as max_id 
                FROM gia_nguyen_lieu 
                WHERE ngay_ap_dung <= CURDATE()
                GROUP BY ma_nl
             ) g2 ON g.id = g2.max_id
             SET ct.thanh_tien = ROUND(g.gia_nl * ct.ti_le_phan_tram / 100, 0)
             WHERE ct.ma_nl LIKE 'WIP%'";
    $pdo->exec($sql3);

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Chuỗi giá phẳng, lịch sử giá và bảng Nguyên liệu AMIBOND đã được cập nhật đồng bộ 100%!']);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => 'Lỗi đồng bộ chuỗi giá: ' . $e->getMessage()]);
}