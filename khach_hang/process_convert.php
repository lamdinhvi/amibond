<?php

/**
 * FILE: process_convert.php
 * LOGIC: Chuyển Lead -> Chính thức và đồng bộ hồ sơ giá
 * Cập nhật: Tách riêng cột Hoa hồng và Chi phí khác theo cấu trúc mới
 */
require '../config.php';

$ma_kh = $_GET['ma_kh'] ?? '';

if (empty($ma_kh)) {
    die("Thiếu mã khách hàng.");
}

try {
    $pdo->beginTransaction();

    // 1. Cập nhật trạng thái khách hàng sang CHINH_THUC
    $stmt1 = $pdo->prepare("UPDATE danh_muc_khach_hang SET loai_kh = 'CHINH_THUC' WHERE ma_kh = ?");
    $stmt1->execute([$ma_kh]);

    // 2. Tìm bản báo giá (ID) gần nhất dựa trên ngay_lap (Theo amibond_db (10).sql)
    $stmt2 = $pdo->prepare("SELECT id FROM lich_su_bao_gia WHERE ma_kh = ? ORDER BY ngay_lap DESC LIMIT 1");
    $stmt2->execute([$ma_kh]);
    $id_bao_gia = $stmt2->fetchColumn();

    if ($id_bao_gia) {
        /**
         * 3. ĐỒNG BỘ DỮ LIỆU GIÁ:
         * Ánh xạ các cột từ lich_su_bao_gia_chi_tiet sang khach_hang_san_pham
         */
        $sql_sync = "INSERT INTO khach_hang_san_pham 
                     (ma_kh, ma_sp, ma_ban, gia_goc, gia_ban_cu, gia_bao_bi_cu, gia_van_chuyen_cu, chi_phi_khac_cu, hoa_hong, gia_chenh_lech_cu, ngay_cap_nhat)
                     SELECT 
                        ?, 
                        ma_sp, 
                        ma_ban, 
                        gia_von_luc_bao,    -- Giá vốn nguyên liệu
                        gia_moi_cuoi_cung,  -- Giá bán cuối cùng
                        bao_bi_moi,         -- Phí bao bì
                        van_chuyen_moi,     -- Phí vận chuyển
                        khac_moi,           -- Chi phí khác (khac_moi)
                        hoa_hong_moi,       -- Cột hoa hồng mới Vũ vừa thêm
                        chenh_lech_moi,     -- Mức lợi nhuận cộng thêm
                        NOW()
                     FROM lich_su_bao_gia_chi_tiet 
                     WHERE id_bao_gia = ?
                     ON DUPLICATE KEY UPDATE 
                        gia_goc = VALUES(gia_goc),
                        gia_ban_cu = VALUES(gia_ban_cu),
                        gia_bao_bi_cu = VALUES(gia_bao_bi_cu),
                        gia_van_chuyen_cu = VALUES(gia_van_chuyen_cu),
                        chi_phi_khac_cu = VALUES(chi_phi_khac_cu),
                        hoa_hong = VALUES(hoa_hong),
                        gia_chenh_lech_cu = VALUES(gia_chenh_lech_cu),
                        ma_ban = VALUES(ma_ban),
                        ngay_cap_nhat = NOW()";
        
        $stmt3 = $pdo->prepare($sql_sync);
        $stmt3->execute([$ma_kh, $id_bao_gia]);
    }

    $pdo->commit();
    
    // Điều hướng về trang khách hàng tiềm năng kèm thông báo thành công
    header("Location: potential_customers.php?convert_success=" . $ma_kh);
    exit;

} catch (Exception $e) {
    if($pdo->inTransaction()) $pdo->rollBack();
    die("Lỗi hệ thống AMIBOND: " . $e->getMessage());
}