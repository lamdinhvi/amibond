<?php
require 'config.php';
header('Content-Type: application/json');

try {
    $pdo->beginTransaction();

    // 1. Cập nhật giá cho NL thô trước
    $pdo->exec("UPDATE cong_thuc_san_pham ct
                JOIN (SELECT ma_nl, gia_nl FROM gia_nguyen_lieu g1 
                      WHERE id = (SELECT MAX(id) FROM gia_nguyen_lieu WHERE ma_nl = g1.ma_nl)) g 
                ON ct.ma_nl = g.ma_nl
                SET ct.thanh_tien = (g.gia_nl * ct.ti_le_phan_tram / 100)");

    // 2. Chạy vòng lặp 3 lần để đảm bảo BTP cấp thấp cập nhật xong mới đến BTP cấp cao
    for ($i = 0; $i < 3; $i++) {
        // Cập nhật giá vào danh mục sản phẩm
        $pdo->exec("UPDATE danh_muc_san_pham_moi d
                    SET gia_thanh_du_kien = (SELECT SUM(thanh_tien) FROM cong_thuc_san_pham 
                                             WHERE ma_sp = d.ma_sp AND phien_ban = 
                                             (SELECT MAX(phien_ban) FROM cong_thuc_san_pham WHERE ma_sp = d.ma_sp))");

        // Đẩy giá từ danh mục SP vào ngược lại bảng giá NL (dành cho các mã WIP)
        $pdo->exec("INSERT INTO gia_nguyen_lieu (ma_nl, gia_nl, ngay_ap_dung, ghi_chu)
                    SELECT n.ma_nl, d.gia_thanh_du_kien, CURDATE(), 'Đồng bộ hệ thống'
                    FROM nguyen_lieu n
                    JOIN danh_muc_san_pham_moi d ON n.ma_sp_lien_ket = d.ma_sp
                    ON DUPLICATE KEY UPDATE gia_nl = d.gia_thanh_du_kien");
        
        // Cập nhật lại thanh_tien trong công thức dựa trên giá WIP vừa update
        $pdo->exec("UPDATE cong_thuc_san_pham ct
                    JOIN gia_nguyen_lieu g ON ct.ma_nl = g.ma_nl
                    SET ct.thanh_tien = (g.gia_nl * ct.ti_le_phan_tram / 100)");
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Toàn bộ chuỗi giá đã được cập nhật!']);
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}