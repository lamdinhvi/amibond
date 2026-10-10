<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Tên tệp: manage_inventory.php (V12.5 - Đồng bộ danh mục bao bì PE phụ giống trang BTP)
 * Phân hệ: Quản Lý Kho Pallet Thành Phẩm Thương Mại
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$current_page = basename(__FILE__);

// --- 1. AJAX: LẤY CHI TIẾT SẢN PHẨM CON & DANH MỤC BAO BÌ PE PHỤ ĐỂ ĐỔI VỎ ---
if (isset($_GET['get_tp_detail'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    $ma_sp = $_GET['get_tp_detail'];
    
    $stmt = $pdo->prepare("
        SELECT d.*, p.ma_hang as ma_btp_me, p.ten_hang as ten_btp_me
        FROM danh_muc_thanh_pham d
        LEFT JOIN danh_muc_thanh_pham p ON d.parent_id = p.id
        WHERE d.ma_hang = ?
    ");
    $stmt->execute([$ma_sp]);
    $current = $stmt->fetch(PDO::FETCH_ASSOC);

    $quy_cach_khac = [];
    if ($current && !empty($current['parent_id'])) {
        $stmt_list = $pdo->prepare("SELECT ma_hang, ten_hang, don_vi_tinh, trong_luong, ma_bb FROM danh_muc_thanh_pham WHERE parent_id = ? AND ma_hang != ?");
        $stmt_list->execute([$current['parent_id'], $ma_sp]);
        $quy_cach_khac = $stmt_list->fetchAll(PDO::FETCH_ASSOC);
    }

    // Lọc danh mục bao bì PE giống hệt trang BTP
    $stmt_pe = $pdo->query("SELECT ma_bb, ten_bb, so_luong_ton FROM kho_bao_bi_vattu WHERE ma_bb LIKE '%PE%' OR ten_bb LIKE '%PE%' ORDER BY ma_bb ASC");
    $danh_muc_pe = $stmt_pe->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['current' => $current, 'available_dest' => $quy_cach_khac, 'danh_muc_pe' => $danh_muc_pe]);
    exit;
}

// --- 2. AJAX: TIẾP NHẬN HẠCH TOÁN NHẬP KHO THÀNH PHẨM THEO TỔNG SỐ KG THỰC TẾ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_direct_receipt_tp'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();

        $ma_sp         = trim($_POST['direct_ma_sp']);
        $ma_lo         = trim($_POST['direct_ma_lo']);
        $kg_thuc_nhap  = (float)$_POST['direct_tong_kg']; 
        $ghi_chu       = trim($_POST['direct_ghi_chu'] ?? '');
        $nguoi_ky      = $_SESSION['fullname'] ?? $_SESSION['user_fullname'] ?? 'Thủ kho AMIBOND';
        $ma_phieu      = "PNKTP-" . date('ymdHis');

        if (empty($ma_sp) || empty($ma_lo) || $kg_thuc_nhap <= 0) {
            throw new Exception("Thông tin phiếu nhập kho không đầy đủ hoặc khối lượng nhập không hợp lệ!");
        }

        $stmt_dm = $pdo->prepare("SELECT ten_hang, trong_luong, don_vi_tinh, ma_bb FROM danh_muc_thanh_pham WHERE ma_hang = ?");
        $stmt_dm->execute([$ma_sp]);
        $dm = $stmt_dm->fetch(PDO::FETCH_ASSOC);
        if (!$dm) throw new Exception("Không tìm thấy mã quy cách thành phẩm [{$ma_sp}] trong hệ thống danh mục!");

        $trong_luong_danh_muc = (float)$dm['trong_luong'];
        if ($trong_luong_danh_muc <= 0) $trong_luong_danh_muc = 1.00;

        $so_kien = round($kg_thuc_nhap / $trong_luong_danh_muc, 2);
        $dvt_danh_muc = !empty($dm['don_vi_tinh']) ? $dm['don_vi_tinh'] : 'Can';
        $ma_vobb_lien_ket = !empty($dm['ma_bb']) ? trim($dm['ma_bb']) : '';

        if (!empty($ma_vobb_lien_ket)) {
            $stmt_bb = $pdo->prepare("SELECT so_luong_ton FROM kho_bao_bi_vattu WHERE ma_bb = ? FOR UPDATE");
            $stmt_bb->execute([$ma_vobb_lien_ket]);
            $ton_vo_hien_tai = $stmt_bb->fetchColumn();

            if ($ton_vo_hien_tai === false) {
                throw new Exception("Lỗi hệ thống vật tư: Mã vỏ bao bì [{$ma_vobb_lien_ket}] chưa được khởi tạo tồn kho!");
            }
            if ((float)$ton_vo_hien_tai < $so_kien) {
                throw new Exception("Lỗi hụt vật tư: Kho không đủ vỏ rỗng [{$ma_vobb_lien_ket}] để đóng gói mẻ này! (Tồn hiện tại: {$ton_vo_hien_tai} vỏ, Yêu cầu khấu trừ: {$so_kien} vỏ).");
            }

            $pdo->prepare("UPDATE kho_bao_bi_vattu SET so_luong_ton = so_luong_ton - ? WHERE ma_bb = ?")
                ->execute([$so_kien, $ma_vobb_lien_ket]);

            $pdo->prepare("INSERT INTO nhat_ky_bao_bi_vattu (ma_phieu, ma_bb, loai_giao_dich, so_luong, ma_tham_chieu, ghi_chu) VALUES (?, ?, 'XUAT_SAN_XUAT', ?, ?, ?)")
                ->execute([$ma_phieu, $ma_vobb_lien_ket, $so_kien, $ma_lo, "Tự động khấu trừ vỏ trống theo lượng thực nhập {$kg_thuc_nhap} kg của lô " . $ma_lo]);
        }

        $pdo->prepare("INSERT INTO ton_kho_hien_tai (ma_hang, so_luong_ton, gia_tri_ton) VALUES (?, ?, 0.00) ON DUPLICATE KEY UPDATE so_luong_ton = so_luong_ton + ?")
            ->execute([$ma_sp, $so_kien, $so_kien]);

        $pdo->prepare("INSERT INTO kho_thanh_pham_chi_tiet (ma_sp, ma_lo, quy_cach, so_kien, ngay_cap_nhat) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE so_kien = so_kien + ?, ngay_cap_nhat = NOW()")
            ->execute([$ma_sp, $ma_lo, $dvt_danh_muc, $so_kien, $so_kien]);

        $stmt_raw = $pdo->prepare("SELECT ma_nl FROM nguyen_lieu WHERE ma_nl = ? AND danh_muc_nl = 'SX_THUONG_MAI' FOR UPDATE");
        $stmt_raw->execute([$ma_sp]);
        if ($stmt_raw->fetch()) {
            $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton + ? WHERE ma_nl = ?")
                ->execute([$kg_thuc_nhap, $ma_sp]);
        }

        $pdo->prepare("INSERT INTO nhat_ky_thanh_pham (ma_phieu, ma_sp, ma_lo, loai_giao_dich, so_luong, ghi_chu) VALUES (?, ?, ?, 'NHAP_TRUCTIEP_SANXUAT', ?, ?)")
            ->execute([$ma_phieu, $ma_sp, $ma_lo, $so_kien, "Nhập kho tổng cân thực tế: " . $kg_thuc_nhap . " kg (~" . $so_kien . " " . $dvt_danh_muc . "). Thực hiện: " . $nguoi_ky . ". " . $ghi_chu]);

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Chứng từ {$ma_phieu} đã hạch toán ghi sổ thành công! Đã tăng {$kg_thuc_nhap} kg vào bãi Pallet."]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}

// --- 3. AJAX: XỬ LÝ LƯU PHIẾU CHUYỂN ĐỔI BAO BÌ CHÉO NỘI BỘ (CÓ KHẤU TRỪ PE PHỤ - KHÔNG CỘNG LẠI) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_transfer_packaging'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();

        $ma_tp_nguon   = $_POST['ma_tp_nguon'];
        $ma_lo_nguon   = $_POST['ma_lo_nguon'];
        $sl_xuat_nguon = (float)$_POST['sl_xuat_nguon']; 
        $ma_tp_dich    = $_POST['ma_tp_dich'];
        $ma_lo_dich    = trim($_POST['ma_lo_dich'] ?? '');
        $sl_tp_dich_yeu_cau = (float)($_POST['sl_tp_dich_yeu_cau'] ?? 0);
        $ma_bb_phu_pe  = trim($_POST['ma_bb_phu_pe'] ?? ''); 
        $sl_bb_phu_pe  = (float)($_POST['sl_bb_phu_pe'] ?? 0); 
        $ma_phieu      = "DC-" . date('ymdHis');

        if(empty($ma_lo_dich)) throw new Exception("Bắt buộc phải gõ Số lô mới cho quy cách thành phẩm đích!");
        if($sl_tp_dich_yeu_cau <= 0) throw new Exception("Số lượng đóng gói quy cách đích phải lớn hơn 0!");

        $stmt_src = $pdo->prepare("
            SELECT d.trong_luong, d.ma_bb, d.parent_id, ct.so_kien, d.don_vi_tinh,
                   (SELECT ma_hang FROM danh_muc_thanh_pham WHERE id = d.parent_id) as ma_btp_me
            FROM danh_muc_thanh_pham d 
            JOIN kho_thanh_pham_chi_tiet ct ON d.ma_hang = ct.ma_sp 
            WHERE d.ma_hang = ? AND ct.ma_lo = ? FOR UPDATE
        ");
        $stmt_src->execute([$ma_tp_nguon, $ma_lo_nguon]);
        $src_info = $stmt_src->fetch();

        if (!$src_info || $src_info['so_kien'] < $sl_xuat_nguon) throw new Exception("Sản lượng bãi nguồn không đủ để sang chiết!");

        $tong_kg_nguon = round($sl_xuat_nguon * (float)$src_info['trong_luong'], 2);

        $stmt_dst = $pdo->prepare("SELECT trong_luong, ma_bb, don_vi_tinh FROM danh_muc_thanh_pham WHERE ma_hang = ?");
        $stmt_dst->execute([$ma_tp_dich]);
        $dst_info = $stmt_dst->fetch();
        if (!$dst_info) throw new Exception("Không tìm thấy cấu hình sản phẩm đích!");

        $tong_kg_dong_dich = round($sl_tp_dich_yeu_cau * (float)$dst_info['trong_luong'], 2);

        if ($tong_kg_dong_dich > $tong_kg_nguon) {
            throw new Exception("Lỗi định mức: Khối lượng đóng gói đích ({$tong_kg_dong_dich} kg) vượt quá tổng khối lượng bồn nguồn cấp ({$tong_kg_nguon} kg)!");
        }

        $kg_du_thua = round($tong_kg_nguon - $tong_kg_dong_dich, 2);

        // Trừ kho thành phẩm nguồn
        $pdo->prepare("UPDATE kho_thanh_pham_chi_tiet SET so_kien = so_kien - ? WHERE ma_sp = ? AND ma_lo = ?")->execute([$sl_xuat_nguon, $ma_tp_nguon, $ma_lo_nguon]);
        $pdo->prepare("UPDATE ton_kho_hien_tai SET so_luong_ton = CASE WHEN (so_luong_ton - ?) < 0 THEN 0.00 ELSE (so_luong_ton - ?) END WHERE ma_hang = ?")->execute([$sl_xuat_nguon, $sl_xuat_nguon, $ma_tp_nguon]);

        // Hoàn nguyên vỏ chính nguồn về kho bao bì
        if(!empty($src_info['ma_bb'])) {
            $pdo->prepare("UPDATE kho_bao_bi_vattu SET so_luong_ton = so_luong_ton + ? WHERE ma_bb = ?")->execute([$sl_xuat_nguon, $src_info['ma_bb']]);
            $pdo->prepare("INSERT INTO nhat_ky_bao_bi_vattu (ma_phieu, ma_bb, loai_giao_dich, so_luong, ma_tham_chieu, ghi_chu) VALUES (?, ?, 'NHAP_THU_HOI', ?, ?, ?)")
                ->execute([$ma_phieu, $src_info['ma_bb'], $sl_xuat_nguon, $ma_lo_nguon, "Thu hồi vỏ chính từ lệnh xả chiết chéo mã $ma_tp_nguon"]);
        }

        // Khấu trừ vỏ chính của thành phẩm đích
        if(!empty($dst_info['ma_bb'])) {
            $stmt_vo = $pdo->prepare("SELECT so_luong_ton FROM kho_bao_bi_vattu WHERE ma_bb = ? FOR UPDATE");
            $stmt_vo->execute([$dst_info['ma_bb']]);
            $ton_vo = $stmt_vo->fetchColumn() ?: 0;
            if($ton_vo < $sl_tp_dich_yeu_cau) throw new Exception("Kho bao bì hụt vỏ chính đích [{$dst_info['ma_bb']}].");
            
            $pdo->prepare("UPDATE kho_bao_bi_vattu SET so_luong_ton = so_luong_ton - ? WHERE ma_bb = ?")->execute([$sl_tp_dich_yeu_cau, $dst_info['ma_bb']]);
            $pdo->prepare("INSERT INTO nhat_ky_bao_bi_vattu (ma_phieu, ma_bb, loai_giao_dich, so_luong, ma_tham_chieu, ghi_chu) VALUES (?, ?, 'XUAT_SAN_XUAT', ?, ?, ?)")
                ->execute([$ma_phieu, $dst_info['ma_bb'], $sl_tp_dich_yeu_cau, $ma_lo_dich, "Khấu trừ vỏ chính đích cho lệnh đổi vỏ chéo"]);
        }

        // KHẤU TRỪ BAO BÌ PHỤ PE (DÙNG 1 LẦN - CHỈ TRỪ, KHÔNG CỘNG LẠI KHI HOÀN NGUYÊN)
        if (!empty($ma_bb_phu_pe) && $sl_bb_phu_pe > 0) {
            $stmt_pe_check = $pdo->prepare("SELECT so_luong_ton FROM kho_bao_bi_vattu WHERE ma_bb = ? FOR UPDATE");
            $stmt_pe_check->execute([$ma_bb_phu_pe]);
            $ton_pe = $stmt_pe_check->fetchColumn();
            if ($ton_pe === false) throw new Exception("Mã bao bì phụ PE [{$ma_bb_phu_pe}] không tồn tại trong kho!");
            if ((float)$ton_pe < $sl_bb_phu_pe) throw new Exception("Kho không đủ tồn bao bì phụ PE [{$ma_bb_phu_pe}]! (Tồn: {$ton_pe}, Yêu cầu: {$sl_bb_phu_pe}).");

            $pdo->prepare("UPDATE kho_bao_bi_vattu SET so_luong_ton = so_luong_ton - ? WHERE ma_bb = ?")->execute([$sl_bb_phu_pe, $ma_bb_phu_pe]);
            $pdo->prepare("INSERT INTO nhat_ky_bao_bi_vattu (ma_phieu, ma_bb, loai_giao_dich, so_luong, ma_tham_chieu, ghi_chu) VALUES (?, ?, 'XUAT_SAN_XUAT', ?, ?, ?)")
                ->execute([$ma_phieu, $ma_bb_phu_pe, $sl_bb_phu_pe, $ma_lo_dich, "Khấu trừ bao bì phụ PE dùng 1 lần cho lệnh đổi vỏ chéo"]);
        }

        // Tăng kho thành phẩm đích
        $pdo->prepare("INSERT INTO ton_kho_hien_tai (ma_hang, so_luong_ton, gia_tri_ton) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE so_luong_ton = so_luong_ton + ?")
            ->execute([$ma_tp_dich, $sl_tp_dich_yeu_cau, $sl_tp_dich_yeu_cau]);
            
        $pdo->prepare("INSERT INTO kho_thanh_pham_chi_tiet (ma_sp, ma_lo, quy_cach, so_kien) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE so_kien = so_kien + ?")
            ->execute([$ma_tp_dich, $ma_lo_dich, $dst_info['don_vi_tinh'], $sl_tp_dich_yeu_cau, $sl_tp_dich_yeu_cau]);

        // Hoàn nguyên keo lẻ dư về bồn BTP Mẹ
        if ($kg_du_thua > 0) {
            $ma_btp_me = $src_info['ma_btp_me'];
            if(!empty($ma_btp_me)) {
                $pdo->prepare("INSERT INTO ton_kho_btp (ma_btp, so_luong_ton) VALUES (?, ?) ON DUPLICATE KEY UPDATE so_luong_ton = so_luong_ton + ?")->execute([$ma_btp_me, $kg_du_thua, $kg_du_thua]);
                $pdo->prepare("INSERT INTO nhat_ky_btp (ma_phieu, ma_btp, ma_lo, loai_gd, so_luong, ghi_chu) VALUES (?, ?, ?, 'HOAN_NGUYEN', ?, ?)")
                    ->execute([$ma_phieu, $ma_btp_me, $ma_lo_nguon, $kg_du_thua, "Nhận lại {$kg_du_thua} kg keo lẻ dư từ lệnh sang chiết chéo"]);
            }
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Lập lịch sang chiết chéo và khấu trừ bao bì phụ PE thành công!"]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}

// --- 4. AJAX: HOÀN NGUYÊN ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_hoan_nguyen'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();
        $ma_tp_con  = trim($_POST['ma_sp']);
        $ma_lo_tp   = trim($_POST['ma_lo']);
        $sl_xa_kien = (float)$_POST['so_luong']; 

        $stmt_check = $pdo->prepare("
            SELECT d.trong_luong, d.ma_bb, d.parent_id, ct.so_kien,
                   (SELECT ma_hang FROM danh_muc_thanh_pham WHERE id = d.parent_id) as ma_btp_me
            FROM danh_muc_thanh_pham d
            JOIN kho_thanh_pham_chi_tiet ct ON d.ma_hang = ct.ma_sp
            WHERE d.ma_hang = ? AND ct.ma_lo = ? FOR UPDATE
        ");
        $stmt_check->execute([$ma_tp_con, $ma_lo_tp]);
        $tp_info = $stmt_check->fetch();

        if (!$tp_info || $tp_info['so_kien'] < $sl_xa_kien) throw new Exception("Số dư tồn bãi hiện tại không đủ!");

        $ma_btp_me = $tp_info['ma_btp_me'];
        $kg_long_quy_doi = round($sl_xa_kien * (float)$tp_info['trong_luong'], 2);
        $ma_vobb = $tp_info['ma_bb'];

        $pdo->prepare("UPDATE kho_thanh_pham_chi_tiet SET so_kien = so_kien - ? WHERE ma_sp = ? AND ma_lo = ?")->execute([$sl_xa_kien, $ma_tp_con, $ma_lo_tp]);
        $pdo->prepare("UPDATE ton_kho_hien_tai SET so_luong_ton = CASE WHEN (so_luong_ton - ?) < 0 THEN 0.00 ELSE (so_luong_ton - ?) END WHERE ma_hang = ?")->execute([$sl_xa_kien, $sl_xa_kien, $ma_tp_con]);
        
        if(!empty($ma_btp_me)) {
            $pdo->prepare("INSERT INTO ton_kho_btp (ma_btp, so_luong_ton) VALUES (?, ?) ON DUPLICATE KEY UPDATE so_luong_ton = so_luong_ton + ?")->execute([$ma_btp_me, $kg_long_quy_doi, $kg_long_quy_doi]);
        }

        if (!empty($ma_vobb)) {
            $pdo->prepare("UPDATE kho_bao_bi_vattu SET so_luong_ton = so_luong_ton + ? WHERE ma_bb = ?")->execute([$sl_xa_kien, $ma_vobb]);
        }
        
        $pdo->query("DELETE FROM kho_thanh_pham_chi_tiet WHERE so_kien <= 0");
        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Thực thi hoàn nguyên thành công!"]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}

// --- 5. AJAX HẠ BÃI KHO LỖI ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_move_to_error_warehouse'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();
        
        $ma_sp_loi = trim($_POST['ma_sp']); 
        $ma_lo_loi = trim($_POST['ma_lo']);
        $qty_loi   = (float)$_POST['so_luong'];
        $type_loi  = trim($_POST['loai_loi']);
        $note_loi  = trim($_POST['ghi_chu']);
        $dvt_loi   = trim($_POST['don_vi_tinh']);
        
        if($qty_loi <= 0 || empty($type_loi)) throw new Exception("Vui lòng cấu hình sản lượng và phân loại lỗi cụ thể!");
        
        $stmt_check = $pdo->prepare("SELECT ct.so_kien, d.trong_luong FROM kho_thanh_pham_chi_tiet ct 
                                   JOIN danh_muc_thanh_pham d ON ct.ma_sp = d.ma_hang
                                   WHERE ct.ma_sp = ? AND ct.ma_lo = ? FOR UPDATE");
        $stmt_check->execute([$ma_sp_loi, $ma_lo_loi]);
        $tp = $stmt_check->fetch();
        
        if(!$tp || (float)$tp['so_kien'] < $qty_loi) throw new Exception("Tồn bãi thành phẩm hiện không đủ để hạ bãi lỗi!");
        
        $kg_loi_quy_doi = round($qty_loi * (float)$tp['trong_luong'], 2);
        
        $pdo->prepare("UPDATE kho_thanh_pham_chi_tiet SET so_kien = so_kien - ? WHERE ma_sp = ? AND ma_lo = ?")->execute([$qty_loi, $ma_sp_loi, $ma_lo_loi]);
        $pdo->prepare("UPDATE ton_kho_hien_tai SET so_luong_ton = CASE WHEN (so_luong_ton - ?) < 0 THEN 0.00 ELSE (so_luong_ton - ?) END WHERE ma_hang = ?")->execute([$qty_loi, $qty_loi, $ma_sp_loi]);
        
        $stmt_raw = $pdo->prepare("SELECT ma_nl FROM nguyen_lieu WHERE ma_nl = ? AND danh_muc_nl = 'SX_THUONG_MAI' FOR UPDATE");
        $stmt_raw->execute([$ma_sp_loi]);
        if($stmt_raw->fetch()) {
            $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = CASE WHEN (so_luong_ton - ?) < 0 THEN 0.00 ELSE (so_luong_ton - ?) END WHERE ma_nl = ?")
                ->execute([$kg_loi_quy_doi, $kg_loi_quy_doi, $ma_sp_loi]);
        }

        $pdo->query("SET FOREIGN_KEY_CHECKS = 0");
        $sql_insert_loi = "INSERT INTO kho_can_xu_ly (ma_sp, ma_lo, so_kien, don_vi_tinh, loai_loi, nguon_goc, ghi_chu) 
                           VALUES (?, ?, ?, ?, ?, ?, ?)";
        $pdo->prepare($sql_insert_loi)->execute([$ma_sp_loi, $ma_lo_loi, $qty_loi, $dvt_loi, $type_loi, "Trích hạ bãi từ kho thương mại (Đồng bộ Kho Chung)", $note_loi]);
        $pdo->query("SET FOREIGN_KEY_CHECKS = 1");
        
        $pdo->query("DELETE FROM kho_thanh_pham_chi_tiet WHERE so_kien <= 0");
        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Đã trích hạ bãi lô [$ma_lo_loi] sang phân hệ kho lỗi và đồng bộ kho nguyên liệu gốc!"]);
    } catch (Exception $e) {
        $pdo->query("SET FOREIGN_KEY_CHECKS = 1");
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}

// --- 6. AJAX XỬ LÝ XUẤT BÁN ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_export_sale_shared'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();

        $ma_sp_xuat  = trim($_POST['ma_sp']);
        $ma_lo_xuat  = trim($_POST['ma_lo']);
        $qty_xuat    = (float)$_POST['so_luong'];
        $ma_hoa_don  = trim($_POST['ma_hoa_don'] ?? ('HD-' . date('ymdHis')));

        if($qty_xuat <= 0) throw new Exception("Số lượng xuất bán phải lớn hơn 0!");

        $stmt_check = $pdo->prepare("SELECT ct.so_kien, d.trong_luong FROM kho_thanh_pham_chi_tiet ct 
                                   JOIN danh_muc_thanh_pham d ON ct.ma_sp = d.ma_hang
                                   WHERE ct.ma_sp = ? AND ct.ma_lo = ? FOR UPDATE");
        $stmt_check->execute([$ma_sp_xuat, $ma_lo_xuat]);
        $tp = $stmt_check->fetch();

        if(!$tp || (float)$tp['so_kien'] < $qty_xuat) throw new Exception("Tồn kho pallet thương mại không đủ để xuất hàng!");

        $kg_xuat_quy_doi = round($qty_xuat * (float)$tp['trong_luong'], 2);

        $pdo->prepare("UPDATE kho_thanh_pham_chi_tiet SET so_kien = so_kien - ? WHERE ma_sp = ? AND ma_lo = ?")->execute([$qty_xuat, $ma_sp_xuat, $ma_lo_xuat]);
        $pdo->prepare("UPDATE ton_kho_hien_tai SET so_luong_ton = CASE WHEN (so_luong_ton - ?) < 0 THEN 0.00 ELSE (so_luong_ton - ?) END WHERE ma_hang = ?")->execute([$qty_xuat, $qty_xuat, $ma_sp_xuat]);

        $stmt_raw = $pdo->prepare("SELECT ma_nl FROM nguyen_lieu WHERE ma_nl = ? AND danh_muc_nl = 'SX_THUONG_MAI' FOR UPDATE");
        $stmt_raw->execute([$ma_sp_xuat]);
        if($stmt_raw->fetch()) {
            $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = CASE WHEN (so_luong_ton - ?) < 0 THEN 0.00 ELSE (so_luong_ton - ?) END WHERE ma_nl = ?")
                ->execute([$kg_xuat_quy_doi, $kg_xuat_quy_doi, $ma_sp_xuat]);
        }

        $pdo->prepare("INSERT INTO nhat_ky_thanh_pham (ma_phieu, ma_sp, ma_lo, loai_giao_dich, so_luong, ghi_chu) VALUES (?, ?, ?, 'XUAT_BAN_HANG', ?, ?)")
            ->execute([$ma_hoa_don, $ma_sp_xuat, $ma_lo_xuat, $qty_xuat, "Xuất bán thương mại - ERP Tự động cấu trừ đồng bộ kho Nguyên liệu đầu vào"]);

        $pdo->query("DELETE FROM kho_thanh_pham_chi_tiet WHERE so_kien <= 0");
        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Xuất bán lô hàng [$ma_lo_xuat] thành công! Kho nguyên liệu hóa chất tương ứng đã được đồng bộ."]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}

// =========================================================================
// TRUY VẤN DỮ LIỆU KHO THÀNH PHẨM
// =========================================================================
$inventory = $pdo->query("
    SELECT ct.ma_sp, ct.ma_lo, d.ten_hang, d.don_vi_tinh, d.trong_luong, d.tinh_chat,
           COALESCE(d.dinh_muc_ton_kho, 0.00) as dinh_muc_ton_kho,
           COALESCE(d.ton_kho_toi_da, 0.00) as ton_kho_toi_da,
           CASE WHEN n.ma_nl IS NOT NULL AND n.danh_muc_nl = 'SX_THUONG_MAI' THEN 1 ELSE 0 END as la_kho_chung,
           ROUND(ct.so_kien * d.trong_luong, 2) as tong_ton_kg,
           ct.so_kien as so_kien
    FROM kho_thanh_pham_chi_tiet ct
    JOIN danh_muc_thanh_pham d ON ct.ma_sp = d.ma_hang
    LEFT JOIN nguyen_lieu n ON d.ma_hang = n.ma_nl
    WHERE ct.so_kien > 0
    ORDER BY ct.ma_lo DESC, d.trong_luong DESC
")->fetchAll(PDO::FETCH_ASSOC);

$danh_muc_tp_select = $pdo->query("SELECT ma_hang, ten_hang, don_vi_tinh, trong_luong, tinh_chat FROM danh_muc_thanh_pham ORDER BY ma_hang ASC")->fetchAll(PDO::FETCH_ASSOC);

$count_stats = [
    'total_lots' => count($inventory),
    'shared_lots' => 0,
    'local_lots' => 0,
    'under_lots' => 0, 
    'overmax_lots' => 0 
];

foreach($inventory as $row) {
    if($row['la_kho_chung'] == 1) { $count_stats['shared_lots']++; } else { $count_stats['local_lots']++; }
    $min_limit = (float)$row['dinh_muc_ton_kho'];
    $max_limit = (float)$row['ton_kho_toi_da'];
    $current_stock_kg = (float)$row['tong_ton_kg'];
    
    if($current_stock_kg <= $min_limit) { $count_stats['under_lots']++; }
    if($max_limit > 0 && $current_stock_kg > $max_limit) { $count_stats['overmax_lots']++; }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Kho Lưu Trữ Thành Phẩm</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .stat-box { border: 1px solid #e2e8f0; border-radius: 12px; padding: 15px 20px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); transition: 0.2s; border-left: 5px solid transparent; cursor: pointer; }
        .stat-box:hover { transform: translateY(-2px); box-shadow: 0 10px 15px -3px rgba(0,0,0,0.04); }
        .stat-box.primary { border-left-color: #0284c7; }
        .stat-box.warning { border-left-color: #eab308; }
        .stat-box.success { border-left-color: #10b981; }
        .stat-box.overmax { border-left-color: #8b5cf6; } 
        .stat-number { font-size: 1.6rem; font-weight: 800; line-height: 1; margin-top: 5px; }
        .misa-card { border: none; border-radius: 12px; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; overflow: hidden; }
        .misa-header { background: #1e293b; color: white; padding: 15px 25px; font-weight: 700; font-size: 14px; }
        .input-misa { border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px; width: 100%; font-size: 14px; color: #1e293b; }
        .input-misa:focus { border-color: #0284c7; outline: none; }
        .batch-mono { font-family: 'JetBrains Mono', monospace; background: #f1f5f9; padding: 2px 6px; border-radius: 4px; font-size: 12px; font-weight: 600; color:#0f172a; border: 1px solid #e2e8f0; }
        .misa-label { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 5px; display: block; }
        .btn-filter-misa.active { background: #1e293b !important; color: #fff !important; border-color: #1e293b !important; }
        .badge-overmax-row { background-color: #f5f3ff !important; color: #6d28d9 !important; border-left: 4px solid #7c3aed !important; }
        .blink-alert { animation: blinker 1.2s linear infinite; font-weight: 800; background-color: #fef2f2; color: #ef4444; border: 1px solid #fca5a5; }
        @keyframes blinker { 50% { opacity: 0.3; } }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <div class="row g-2 mb-4">
            <div class="col">
                <div class="stat-box primary d-flex align-items-center justify-content-between" onclick="filterTpMode('ALL')">
                    <div><span class="text-muted small fw-bold text-uppercase d-block" style="font-size:11px;">Tổng mã Thành Phẩm</span><h3 class="stat-number text-primary mb-0"><?= $count_stats['total_lots'] ?> <small class="fs-6 text-muted">mã</small></h3></div>
                </div>
            </div>
            <div class="col">
                <div class="stat-box warning d-flex align-items-center justify-content-between" onclick="filterTpMode('UNDER_LIMIT')">
                    <div><span class="text-muted small fw-bold text-uppercase d-block" style="font-size:11px; color:#eab308 !important;">⚠️ Dưới định mức (cần nhập kho gấp)</span><h3 class="stat-number mb-0" style="color:#d97706;"><?= $count_stats['under_lots'] ?> <small class="fs-6 text-muted">mã</small></h3></div>
                </div>
            </div>
            <div class="col">
                <div class="stat-box overmax d-flex align-items-center justify-content-between" onclick="filterTpMode('OVERMAX')">
                    <div><span class="text-muted small fw-bold text-uppercase d-block" style="font-size:11px;">📈 Tồn vượt định mức</span><h3 class="stat-number mb-0" style="color: #8b5cf6;"><?= $count_stats['overmax_lots'] ?> <small class="fs-6 text-muted">mã</small></h3></div>
                </div>
            </div>
            <div class="col">
                <div class="stat-box d-flex align-items-center justify-content-between" style="border-left-color:#64748b;" onclick="filterTpMode('SHARED')">
                    <div><span class="text-muted small fw-bold text-uppercase d-block" style="font-size:11px;">Hàng SX và TM</span><h3 class="stat-number text-secondary mb-0"><?= $count_stats['shared_lots'] ?> <small class="fs-6 text-muted">mã</small></h3></div>
                </div>
            </div>
            <div class="col">
                <div class="stat-box success d-flex align-items-center justify-content-between" onclick="filterTpMode('LOCAL')">
                    <div><span class="text-muted small fw-bold text-uppercase d-block" style="font-size:11px;">Hàng Thành Phẩm</span><h3 class="stat-number text-success mb-0"><?= $count_stats['local_lots'] ?> <small class="fs-6 text-muted">mã</small></h3></div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-dark mb-1">📦 KHO THÀNH PHẨM THƯƠNG MẠI</h4>
                <small class="text-muted fw-semibold">Phân hệ hạch toán Pallet thành phẩm liên thông thực tế</small>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-success fw-bold rounded-3 px-3 py-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalDirectReceipt">
                    <i class="bi bi-file-earmark-arrow-down-fill me-1.5"></i> NHẬP KHO TỪ PHIẾU GIẤY (XƯỞNG)
                </button>
                <a href="../hang_xu_ly/quanly_canxuly.php" class="btn btn-outline-danger fw-bold rounded-3 px-3 py-2"><i class="bi bi-shield-exclamation me-1"></i> Kho bãi lỗi cách ly</a>
            </div>
        </div>

        <div class="bg-white p-3 rounded-3 border mb-3 shadow-sm d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex gap-1 align-items-center">
                <div style="width: 220px;">
                    <input type="text" id="tpSearch" onkeyup="searchTp()" class="form-control input-misa" placeholder="Tìm nhanh">
                </div>
                <button class="btn btn-outline-secondary btn-filter-misa active px-2 rounded-2" id="btn-filter-all" onclick="filterTpMode('ALL')">Tất cả</button>
                <button class="btn btn-sm btn-outline-danger btn-filter-misa px-2 rounded-2" id="btn-filter-under" onclick="filterTpMode('UNDER_LIMIT')" style="color:#dc2626; border-color:#fca5a5;">⚠️ Dưới định mức (cần nhập kho) (<?= $count_stats['under_lots'] ?>)</button>
                <button class="btn btn-sm btn-outline-info btn-filter-misa px-2 rounded-2" id="btn-filter-overmax" onclick="filterTpMode('OVERMAX')" style="color:#7c3aed; border-color:#cbd5e1;">📈 Vượt Trần (<?= $count_stats['overmax_lots'] ?>)</button>
                <button class="btn btn-sm btn-outline-warning btn-filter-misa px-2 rounded-2" id="btn-filter-shared" onclick="filterTpMode('SHARED')">Hàng SX và TM</button>
                <button class="btn btn-sm btn-outline-success btn-filter-misa px-2 rounded-2" id="btn-filter-local" onclick="filterTpMode('LOCAL')">Hàng Thành Phẩm</button>
            </div>
            <span class="text-muted small fw-semibold">Hiển thị: <b id="visible_count" class="text-primary"><?= count($inventory) ?></b> / <?= count($inventory) ?> mã thành phẩm</span>
        </div>

        <div class="misa-card">
            <div class="misa-header"><i class="bi bi-stack me-2"></i> Danh sách chi tiết bãi hàng thành phẩm đạt chuẩn thương mại</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 text-center" id="tpTable">
                    <thead class="table-light">
                        <tr>
                            <th>Mã Quy Cách</th>
                            <th class="text-start" style="width:23%;">Tên Thành Phẩm</th>
                            <th>Số Lô (Batch No)</th>
                            <th class="text-end" width="18%">Tồn Khả Dụng</th>
                            <th class="text-end">Định Mức Trần Max</th>
                            <th>Tác Vụ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($inventory as $row): 
                            $display_kien = (float)$row['so_kien'];
                            $calculated_kg = (float)$row['tong_ton_kg'];
                            $min_limit = (float)$row['dinh_muc_ton_kho'];
                            $max_limit = (float)$row['ton_kho_toi_da'];
                            
                            $share_flag = ($row['la_kho_chung'] == 1) ? 'SHARED' : 'LOCAL';
                            $is_overmax = ($max_limit > 0 && $calculated_kg > $max_limit);
                            $is_underlimit = ($calculated_kg <= $min_limit);
                        ?>
                        <tr class="tp-row <?= $is_overmax ? 'badge-overmax-row' : '' ?>" 
                            data-shared="<?= $share_flag ?>" 
                            data-overmax="<?= $is_overmax ? 'YES' : 'NO' ?>"
                            data-underlimit="<?= $is_underlimit ? 'YES' : 'NO' ?>">
                            
                            <td class="fw-bold text-primary platform-code">
                                <?= $row['ma_sp'] ?>
                                <?php if($row['la_kho_chung'] == 1): ?>
                                    <span class="badge bg-warning text-dark d-block mt-1 small" style="font-size:9px;"><i class="bi bi-arrow-repeat"></i> Hàng SX & TM</span>
                                <?php endif; ?>
                                <?php if($is_overmax): ?>
                                    <span class="badge d-block mt-1 small text-white" style="font-size:9px; background-color:#7c3aed;"><i class="bi bi-graph-up-arrow"></i> VƯỢT TRẦN</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-start fw-semibold text-dark tp-name"><?= htmlspecialchars($row['ten_hang']) ?></td>
                            <td><span class="batch-mono tp-batch"><?= $row['ma_lo'] ?></span></td>
                            <td class="text-end font-monospace">
                                <div class="d-flex align-items-center justify-content-end gap-1">
                                    <?php if($is_underlimit): ?>
                                        <span class="badge blink-alert px-2 py-1 small rounded-2" style="font-size:10px;"><i class="bi bi-bell-fill"></i> NHẬP GẤP</span>
                                    <?php endif; ?>
                                    <span class="fs-6 text-dark fw-bold"><?= number_format($calculated_kg, 1) ?> Kg</span>
                                </div>
                                <div class="text-muted small fw-normal font-monospace" style="font-size: 11px;">~ <?= number_format($display_kien, 1) ?> <?= $row['don_vi_tinh'] ?></div>
                            </td>
                            <td class="text-end text-secondary font-monospace">
                                <?= $max_limit > 0 ? number_format($max_limit, 2) . ' kg' : '---' ?>
                            </td>
                            <td>
                                <div class="btn-group shadow-sm rounded-pill overflow-hidden">
                                    <button type="button" class="btn btn-sm btn-light text-success fw-bold border-end" onclick="executeSale('<?= $row['ma_sp'] ?>', '<?= $row['ma_lo'] ?>', <?= $display_kien ?>, '<?= $row['don_vi_tinh'] ?>')">
                                        <i class="bi bi-cart-plus-fill me-1"></i> Xuất Bán
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light text-primary fw-bold border-end" onclick="openTransfer('<?= $row['ma_sp'] ?>', '<?= $row['ma_lo'] ?>', <?= $display_kien ?>, '<?= $row['don_vi_tinh'] ?>')"><i class="bi bi-arrow-left-right me-1"></i> Đổi vỏ</button>
                                    <button type="button" class="btn btn-sm btn-light text-dark border-end fw-bold" onclick="openReportErrorModal('<?= $row['ma_sp'] ?>', '<?= $row['ma_lo'] ?>', <?= $display_kien ?>, '<?= $row['don_vi_tinh'] ?>')"><i class="bi bi-exclamation-triangle-fill text-warning me-1"></i> Hạ Bãi Lỗi</button>
                                    <button type="button" class="btn btn-sm btn-light text-danger fw-bold" onclick="executeHoanNguyen('<?= $row['ma_sp'] ?>', '<?= $row['ma_lo'] ?>', <?= $display_kien ?>, '<?= $row['don_vi_tinh'] ?>')"><i class="bi bi-trash3-fill me-1"></i> Hoàn BTP</button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <tr id="emptyRow" class="d-none">
                            <td colspan="6" class="p-5 text-muted fw-semibold">
                                <i class="bi bi-inbox fs-3 d-block mb-2 text-secondary"></i>
                                Không tìm thấy lô hàng pallet đạt chuẩn nào thỏa mãn điều kiện lọc hiện tại!
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL NHẬP KHO TRỰC TIẾP -->
    <div class="modal fade" id="modalDirectReceipt" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius: 14px; border:none; box-shadow: 0 10px 30px rgba(0,0,0,0.15);">
                <div class="modal-header bg-success text-white">
                    <h6 class="modal-title fw-bold"><i class="bi bi-file-earmark-arrow-down-fill me-2 text-warning"></i> Hạch toán Nhập kho Thành phẩm sau nấu (Từ Phiếu giấy)</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formDirectReceipt">
                    <input type="hidden" name="action_direct_receipt_tp" value="1">
                    <div class="modal-body p-4">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="misa-label fw-bold text-success">1. Chọn quy cách mã thành phẩm thực nhập</label>
                                <select name="direct_ma_sp" id="direct_ma_sp" class="form-select input-misa fw-bold border-success" onchange="updateLiveConversion()" required>
                                    <option value="">-- Chọn mã thành phẩm / quy cách đóng gói --</option>
                                    <optgroup label="📦 DANH SÁCH THÀNH PHẨM ĐẠT CHUẨN THƯƠNG MẠI">
                                        <?php foreach($danh_muc_tp_select as $tp_item): ?>
                                            <?php if (mb_strtolower($tp_item['tinh_chat'] ?? '') === 'thành phẩm'): ?>
                                                <option value="<?= $tp_item['ma_hang'] ?>" 
                                                        data-weight="<?= $tp_item['trong_luong'] ?>" 
                                                        data-dvt="<?= $tp_item['don_vi_tinh'] ?>">
                                                    <?= $tp_item['ma_hang'] ?> - <?= htmlspecialchars($tp_item['ten_hang']) ?> (<?= number_format($tp_item['trong_luong'], 1) ?> kg/<?= $tp_item['don_vi_tinh'] ?>)
                                                </option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </optgroup>
                                </select>
                            </div>

                            <div class="col-12">
                                <label class="misa-label fw-bold">2. Số lô sản xuất thực tế (Batch Number từ phiếu giấy)</label>
                                <input type="text" name="direct_ma_lo" class="form-control input-misa fw-bold text-primary font-monospace" placeholder="Ví dụ: LOT-2606A, BTP-KEOMU..." required>
                            </div>

                            <div class="col-12">
                                <label class="misa-label fw-bold text-danger">3. Tổng khối lượng thực tế cân nhập bãi (Khối lượng tịnh KG)</label>
                                <input type="number" step="0.01" name="direct_tong_kg" id="direct_tong_kg" class="form-control input-misa fw-bold text-center text-danger fs-4" placeholder="0.00" min="0.01" oninput="updateLiveConversion()" required>
                            </div>

                            <div class="col-12 text-center py-2 bg-light rounded-3 border d-none" id="liveConversionBox">
                                <span class="small text-muted d-block fw-semibold">ƯỚC TÍNH SỐ BAO BÌ KHẤU TRỪ</span>
                                <h4 class="mb-0 fw-bold text-dark font-monospace" id="liveConversionText">0 Can</h4>
                            </div>

                            <div class="col-12">
                                <label class="misa-label text-secondary">4. Diễn giải chứng từ / Số lệnh sản xuất tham chiếu</label>
                                <textarea name="direct_ghi_chu" class="form-control text-muted text-xs" placeholder="Ghi chú lệnh nấu xưởng, ca trực sản xuất hoặc tình trạng mẻ hàng..." rows="2"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light p-2 px-4 border-top">
                        <button type="button" class="btn btn-secondary btn-sm px-3 rounded-pill" data-bs-dismiss="modal">Hủy lệnh</button>
                        <button type="button" onclick="submitDirectReceipt()" class="btn btn-success btn-sm px-4 rounded-pill fw-bold shadow-sm">Ghi sổ nhập kho thành phẩm</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL ĐỔI VỎ (SANG CHIẾT) - CHỌN BAO BÌ PE ĐỒNG BỘ TRANG BTP -->
    <div class="modal fade" id="modalTransfer" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content" style="border-radius: 12px; border: none;">
                <div class="modal-header bg-light">
                    <h6 class="modal-title fw-bold text-dark"><i class="bi bi-shuffle me-2"></i> Lập lệnh sang chiết & thay đổi vỏ bao bì chéo</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="formTransfer">
                    <input type="hidden" name="action_transfer_packaging" value="1">
                    <input type="hidden" name="ma_tp_nguon" id="ma_tp_nguon">
                    <input type="hidden" name="ma_lo_nguon" id="ma_lo_nguon">

                    <div class="modal-body p-4">
                        <div class="alert alert-info border-0 mb-3 small fw-bold" id="src_txt" style="background:#f0f9ff; color:#0369a1;">Quy cách nguồn:</div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="misa-label text-danger">Số lượng nguồn cần xả</label>
                                <input type="number" step="0.1" name="sl_xuat_nguon" id="sl_xuat_nguon" class="input-misa text-center fw-bold text-danger fs-5" value="1" oninput="calcExchange()">
                            </div>
                            <div class="col-md-4">
                                <label class="misa-label text-success">Số lượng đóng gói</label>
                                <input type="number" step="0.1" name="sl_tp_dich_yeu_cau" id="sl_tp_dich_yeu_cau" class="input-misa text-center fw-bold text-success fs-5" value="0" oninput="calcExchange()">
                            </div>
                            <div class="col-md-4">
                                <label class="misa-label">Tổng khối lượng nguồn cấp</label>
                                <div class="input-group">
                                    <input type="text" id="kg_transfer" class="form-control input-misa bg-light text-center fw-bold text-muted fs-5" readonly value="0">
                                    <span class="input-group-text bg-light fw-bold text-secondary">KG</span>
                                </div>
                            </div>
                            
                            <hr class="my-2">
                            <div class="col-md-6">
                                <label class="misa-label">Chọn quy cách mới (Đích)</label>
                                <select name="ma_tp_dich" id="ma_tp_dich" class="form-select input-misa fw-bold text-success" onchange="calcExchange()" required></select>
                            </div>
                            <div class="col-md-6">
                                <label class="misa-label">Nhập Số Lô đóng gói mới</label>
                                <input type="text" name="ma_lo_dich" id="ma_lo_dich" class="input-misa fw-bold" placeholder="Gõ ký hiệu số lô mới...">
                            </div>

                            <!-- CHỌN BAO BÌ PE PHỤ (ĐỒNG BỘ TRANG BTP) -->
                            <div class="col-md-6">
                                <label class="misa-label text-warning font-monospace">📦 Chọn bao bì PE phụ (Dùng 1 lần)</label>
                                <select name="ma_bb_phu_pe" id="ma_bb_phu_pe" class="form-select input-misa fw-bold">
                                    <option value="">-- Không dùng bao PE phụ --</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="misa-label text-warning font-monospace">Số lượng bao PE phụ khấu trừ</label>
                                <input type="number" step="1" name="sl_bb_phu_pe" id="sl_bb_phu_pe" class="input-misa text-center fw-bold text-dark" value="0" placeholder="Nhập số lượng vỏ PE...">
                                <small class="text-muted d-block mt-1" style="font-size:10px;">* Bao PE phụ chỉ trừ kho, không cộng lại khi hoàn nguyên.</small>
                            </div>

                            <div class="col-12 text-center fw-bold d-none mt-2" id="predictBox" style="padding:12px; border-radius:8px;">
                                <div id="predict_text" class="small"></div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm px-4 rounded-pill" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="button" onclick="submitTransfer()" class="btn btn-primary btn-sm px-4 rounded-pill fw-bold">Xác nhận thực thi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL HẠ BÃI LỖI -->
    <div class="modal fade" id="modalReportError" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:14px; overflow:hidden;">
                <div class="modal-header bg-dark text-white">
                    <h6 class="modal-title fw-bold"><i class="bi bi-shield-exclamation text-warning me-2"></i>Khai báo hạ bãi - Chuyển kho lỗi</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="formReportError">
                    <input type="hidden" name="action_move_to_error_warehouse" value="1">
                    <input type="hidden" name="ma_sp" id="err_ma_sp">
                    <input type="hidden" name="ma_lo" id="err_ma_lo">
                    <input type="hidden" name="don_vi_tinh" id="err_dvt">
                    
                    <div class="modal-body p-4">
                        <div class="alert alert-warning border-0 small fw-bold mb-3" id="err_summary_lbl"></div>
                        <div class="mb-3">
                            <label class="misa-label text-danger">Số lượng kiện trích xuất sang kho lỗi</label>
                            <input type="number" step="0.1" name="so_luong" id="err_qty_input" class="form-control input-misa fw-bold text-center text-danger fs-4" required>
                        </div>
                        <div class="mb-3">
                            <label class="misa-label">Lý do phân loại lỗi tác nghiệp</label>
                            <select name="loai_loi" class="form-select input-misa fw-bold" required>
                                <option value="">-- Chọn nhóm nguyên nhân --</option>
                                <option value="Hàng khách trả về">📦 Hàng đối tác/khách hàng trả về bãi</option>
                                <option value="Hết hạn sử dụng (Expired)">📅 Hết hạn sử dụng cần tái thử nghiệm</option>
                                <option value="Lỗi chỉ số vật lý (QC Failed)">⚠️ QC kiểm tra lệch độ nhớt/pH</option>
                                <option value="Bao bì móp méo, rò rỉ">💧 Vỏ phuy/can rách hỏng cơ học</option>
                            </select>
                        </div>
                        <div class="mb-0">
                            <label class="misa-label">Diễn giải nội bộ chi tiết</label>
                            <textarea name="ghi_chu" class="form-control text-muted" placeholder="Nhập diễn giải cho hội đồng QC..." rows="2"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm px-3 rounded-pill" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="button" onclick="submitReportError()" class="btn btn-danger btn-sm px-4 rounded-pill fw-bold">Xác nhận hạ bãi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        let errorModalObj;
        let directReceiptModalObj;

        function updateLiveConversion() {
            const selectEl = document.getElementById('direct_ma_sp');
            const kgInput = document.getElementById('direct_tong_kg').value;
            const boxEl = document.getElementById('liveConversionBox');
            const textEl = document.getElementById('liveConversionText');

            const selectedOpt = selectEl.selectedOptions[0];
            if (!selectedOpt || !selectedOpt.value || !kgInput || kgInput <= 0) {
                boxEl.classList.add('d-none');
                return;
            }

            const weightUnit = parseFloat(selectedOpt.dataset.weight) || 1.00;
            const dvtName = selectedOpt.dataset.dvt || 'Can';
            const totalKg = parseFloat(kgInput);
            const calculatedKien = (totalKg / weightUnit).toFixed(1);

            boxEl.classList.remove('d-none');
            textEl.innerHTML = `~ <span class="text-danger">${calculatedKien}</span> ${dvtName}`;
        }

        function submitDirectReceipt() {
            const form = document.getElementById('formDirectReceipt');
            if(!form.checkValidity()) { form.reportValidity(); return; }

            Swal.fire({
                title: 'Ghi sổ phiếu nhập kho thành phẩm?',
                text: "ERP sẽ sử dụng số lượng KG thực tế này làm gốc, tự động quy đổi khấu trừ vỏ bao bì vật tư và phân rã lô hàng liên thông!",
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#198754',
                confirmButtonText: 'Xác nhận nhập kho',
                cancelButtonText: 'Hủy lệnh'
            }).then((res) => {
                if(res.isConfirmed) {
                    fetch('<?= $current_page ?>', { method: 'POST', body: new FormData(form) })
                    .then(r => r.json()).then(data => {
                        if(data.status === 'success') {
                            if(!directReceiptModalObj) { directReceiptModalObj = bootstrap.Modal.getInstance(document.getElementById('modalDirectReceipt')); }
                            if(directReceiptModalObj) directReceiptModalObj.hide();
                            Swal.fire('Thành công!', data.msg, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Thất bại vật tư', data.msg, 'error');
                        }
                    }).catch(() => Swal.fire('Lỗi hệ thống', 'Không thể kết nối đến máy chủ ERP AMIBOND!', 'error'));
                }
            });
        }

        function filterTpMode(mode) {
            document.querySelectorAll('.btn-filter-misa').forEach(btn => btn.classList.remove('active'));
            if(mode === 'ALL') document.getElementById('btn-filter-all').classList.add('active');
            if(mode === 'SHARED') document.getElementById('btn-filter-shared').classList.add('active');
            if(mode === 'LOCAL') document.getElementById('btn-filter-local').classList.add('active');
            if(mode === 'OVERMAX') document.getElementById('btn-filter-overmax').classList.add('active');
            if(mode === 'UNDER_LIMIT') document.getElementById('btn-filter-under').classList.add('active');

            let rows = document.querySelectorAll('#tpTable tbody .tp-row');
            let emptyRow = document.getElementById('emptyRow');
            let visibleCount = 0;
            let q = document.getElementById('tpSearch').value.toLowerCase().trim();

            rows.forEach(row => {
                let text = row.querySelector('.platform-code').innerText.toLowerCase() + row.querySelector('.tp-name').innerText.toLowerCase() + row.querySelector('.tp-batch').innerText.toLowerCase();
                let shareType = row.dataset.shared;
                let overmaxStatus = row.dataset.overmax;
                let underlimitStatus = row.dataset.underlimit;

                let matchSearch = text.includes(q);
                let matchMode = false;
                
                if (mode === 'ALL') matchMode = true;
                else if (mode === 'SHARED') matchMode = (shareType === 'SHARED');
                else if (mode === 'LOCAL') matchMode = (shareType === 'LOCAL');
                else if (mode === 'OVERMAX') matchMode = (overmaxStatus === 'YES');
                else if (mode === 'UNDER_LIMIT') matchMode = (underlimitStatus === 'YES');

                if(matchSearch && matchMode) {
                    row.style.display = "";
                    visibleCount++;
                } else {
                    row.style.display = "none";
                }
            });

            document.getElementById('visible_count').innerText = visibleCount;
            if(visibleCount === 0) emptyRow.classList.remove('d-none');
            else emptyRow.classList.add('d-none');
        }

        function searchTp() {
            let activeFilter = 'ALL';
            if(document.getElementById('btn-filter-shared').classList.contains('active')) activeFilter = 'SHARED';
            if(document.getElementById('btn-filter-local').classList.contains('active')) activeFilter = 'LOCAL';
            if(document.getElementById('btn-filter-overmax').classList.contains('active')) activeFilter = 'OVERMAX';
            if(document.getElementById('btn-filter-under').classList.contains('active')) activeFilter = 'UNDER_LIMIT';
            filterTpMode(activeFilter);
        }

        function openTransfer(maSp, maLo, maxQty, dvt) {
            document.getElementById('ma_tp_nguon').value = maSp;
            document.getElementById('ma_lo_nguon').value = maLo;
            document.getElementById('sl_xuat_nguon').max = maxQty;
            document.getElementById('sl_xuat_nguon').value = maxQty; 
            document.getElementById('src_txt').innerText = `QUY CÁCH NGUỒN XẢ: ${maSp} (Lô: ${maLo}) - Tồn thực tế: ${maxQty} ${dvt}`;

            fetch('<?= $current_page ?>?get_tp_detail=' + encodeURIComponent(maSp))
            .then(r => r.json()).then(data => {
                window.srcWeight = parseFloat(data.current.trong_luong) || 0;
                
                const sel = document.getElementById('ma_tp_dich');
                sel.innerHTML = '<option value="">-- Chọn mã quy cách đích cần san chiết --</option>';
                data.available_dest.forEach(d => {
                    sel.innerHTML += `<option value="${d.ma_hang}" data-weight="${d.trong_luong}">${d.ma_hang} - ${d.ten_hang} (${d.trong_luong} kg)</option>`;
                });
                
                // Nạp danh sách bao bì PE phụ từ database tương tự trang BTP
                const selPe = document.getElementById('ma_bb_phu_pe');
                selPe.innerHTML = '<option value="">-- Không dùng bao PE phụ --</option>';
                if(data.danh_muc_pe) {
                    data.danh_muc_pe.forEach(pe => {
                        selPe.innerHTML += `<option value="${pe.ma_bb}">[${pe.ma_bb}] ${pe.ten_bb} (Tồn: ${pe.so_luong_ton})</option>`;
                    });
                }

                document.getElementById('sl_tp_dich_yeu_cau').value = 0;
                document.getElementById('sl_bb_phu_pe').value = 0;
                calcExchange();
                new bootstrap.Modal(document.getElementById('modalTransfer')).show();
            });
        }

        function calcExchange() {
            const qtySrc = parseFloat(document.getElementById('sl_xuat_nguon').value) || 0;
            const totalKgSrc = qtySrc * window.srcWeight;
            document.getElementById('kg_transfer').value = totalKgSrc.toFixed(2);

            const sel = document.getElementById('ma_tp_dich');
            const opt = sel.selectedOptions[0];
            const box = document.getElementById('predictBox');
            
            if(!opt || !opt.value || totalKgSrc <= 0) { 
                box.classList.add('d-none'); 
                return; 
            }

            const wDest = parseFloat(opt.dataset.weight) || 0;
            const theoreticalDestQty = totalKgSrc / wDest;
            
            let inputDich = document.getElementById('sl_tp_dich_yeu_cau');
            if(inputDich.value === "0" || inputDich.value === "") {
                inputDich.value = Math.floor(theoreticalDestQty);
                document.getElementById('sl_bb_phu_pe').value = Math.floor(theoreticalDestQty);
            }

            const qtyDst = parseFloat(inputDich.value) || 0;
            const totalKgDst = qtyDst * wDest;
            const surplusKg = roundNum(totalKgSrc - totalKgDst, 2);

            box.classList.remove('d-none');
            const textEl = document.getElementById('predict_text');

            if (surplusKg < 0) {
                box.className = "col-12 text-center fw-bold mt-2 bg-danger-subtle text-danger p-2 rounded";
                textEl.innerHTML = `<i class="bi bi-x-circle-fill me-1"></i> LỖI ĐỊNH MỨC: Yêu cầu đóng gói (${totalKgDst.toFixed(1)} kg) vượt quá tổng khối lượng nguồn hiện có (${totalKgSrc.toFixed(1)} kg)!`;
            } else {
                box.className = "col-12 text-center fw-bold mt-2 bg-success-subtle text-success p-2 rounded";
                let msg = `➔ Kế hoạch phân rã: Đóng gói thành công <span class="text-dark">${qtyDst}</span> đơn vị đích (~ ${totalKgDst.toFixed(1)} kg).`;
                if (surplusKg > 0) {
                    msg += `<br><span class="text-primary"><i class="bi bi-arrow-return-left me-1"></i> Phát hiện hàng lẻ dư: <b>${surplusKg.toFixed(2)} KG</b> chất lỏng sẽ tự động hoàn nguyên về bồn BTP Mẹ!</span>`;
                } else {
                    msg += `<br><span>Keo lỏng vừa vặn 100%, không phát hiện hàng lẻ dư thừa.</span>`;
                }
                textEl.innerHTML = msg;
            }
        }

        function roundNum(num, scale) {
            if(!(num + "").includes("e")) { return +(Math.round(num + "e+" + scale)  + "e-" + scale); } 
            else {
                var arr = (num + "").split("e"); var sig = "";
                if(+arr[1] + scale > 0) { sig = "+"; }
                return +(Math.round(+arr[0] + "e" + sig + (+arr[1] + scale)) + "e-" + scale);
            }
        }

        function submitTransfer() {
            const form = document.getElementById('formTransfer');
            if(!form.checkValidity()) { form.reportValidity(); return; }

            const box = document.getElementById('predictBox');
            if(box.classList.contains('bg-danger-subtle')) {
                Swal.fire('Lỗi định mức', 'Không thể thực thi lệnh kho khi khối lượng vượt định mức!', 'error');
                return;
            }

            var fData = new FormData(form);
            Swal.fire({
                title: 'Thực thi lệnh sang chiết chéo?',
                text: "Hệ thống tự động thu hồi vỏ chính nguồn, khấu trừ vỏ PE phụ (không cộng lại) và hoàn nguyên keo lẻ dư!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#0284c7',
                confirmButtonText: 'Đồng ý tác nghiệp'
            }).then((res) => {
                if(res.isConfirmed) {
                    fetch('<?= $current_page ?>', { method: 'POST', body: fData })
                    .then(r => r.json()).then(data => {
                        if(data.status === 'success') {
                            Swal.fire('Thành công', data.msg, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Lỗi tác nghiệp', data.msg, 'error');
                        }
                    });
                }
            });
        }

        function executeSale(maSp, maLo, maxQty, dvt) {
            Swal.fire({
                title: 'XÁC NHẬN XUẤT BÁN THƯƠNG MẠI',
                html: `<div class="text-start small p-1">
                        <p class="text-success fw-bold"><i class="bi bi-info-circle me-1"></i> Cơ chế liên thông Kho Chung:</p>
                        <p class="text-muted">Hệ thống sẽ tự động trừ trực tiếp số KG bán ra tại bảng <b>nguyen_lieu</b> nếu mã hàng này là Nguyên liệu Kép.</p>
                        <label class="form-label fw-bold mb-1">Nhập số lượng xuất bán (${dvt}) (Tối đa: ${maxQty}):</label>
                       </div>`,
                input: 'number',
                inputAttributes: { min: 0.1, max: maxQty, step: 0.1 },
                inputValue: maxQty,
                showCancelButton: true,
                confirmButtonColor: '#198754',
                confirmButtonText: 'Xác nhận xuất bán',
                cancelButtonText: 'Hủy bỏ',
                inputValidator: (value) => {
                    if (!value || value <= 0 || value > maxQty) { return 'Số lượng nhập xuất bán không hợp lệ!'; }
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    let fData = new FormData();
                    fData.append('action_export_sale_shared', '1');
                    fData.append('ma_sp', maSp);
                    fData.append('ma_lo', maLo);
                    fData.append('so_luong', result.value);

                    fetch('<?= $current_page ?>', { method: 'POST', body: fData })
                    .then(r => r.json()).then(data => {
                        if (data.status === 'success') {
                            Swal.fire('Thành công!', data.msg, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Lỗi hạch toán', data.msg, 'error');
                        }
                    });
                }
            });
        }

        function executeHoanNguyen(maSp, maLo, maxQty, dvt) {
            Swal.fire({
                title: 'LỆNH XUẤT XẢ BỒN HOÀN NGUYÊN',
                html: `<div class="text-start small p-1">
                        <p class="text-danger fw-bold"><i class="bi bi-shield-exclamation me-1"></i> Quy trình tự động hóa ERP:</p>
                        <ol class="mb-3 text-muted" style="font-size:12px; padding-left:15px;">
                            <li>Khấu trừ số lượng khối lượng khỏi bãi pallet.</li>
                            <li>Tự động trả lại lượng lỏng nguyên vẹn về bồn chứa BTP mẹ.</li>
                            <li>Tự động cộng trả lại vỏ bao bì rỗng về kho bao bì độc lập.</li>
                        </ol>
                        <label class="form-label fw-bold mb-1">Nhập số lượng xuất xả (${dvt}) (Tối đa: ${maxQty}):</label>
                       </div>`,
                input: 'number',
                inputAttributes: { min: 0.1, max: maxQty, step: 0.1 },
                inputValue: maxQty,
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                confirmButtonText: 'Xác nhận xả bồn',
                cancelButtonText: 'Hủy lệnh',
                inputValidator: (value) => {
                    if (!value || value <= 0 || value > maxQty) { return 'Xác thực lượng nhập không hợp lệ!'; }
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    fetch('<?= $current_page ?>', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: `action_hoan_nguyen=1&ma_sp=${encodeURIComponent(maSp)}&ma_lo=${encodeURIComponent(maLo)}&so_luong=${result.value}`
                    })
                    .then(r => r.json()).then(data => {
                        if (data.status === 'success') {
                            Swal.fire('Thành công!', 'Đã hoàn nguyên về bồn chứa thành công.', 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Lỗi hạch toán', data.msg, 'error');
                        }
                    });
                }
            });
        }

        function openReportErrorModal(maSp, maLo, maxQty, dvt) {
            document.getElementById('err_ma_sp').value = maSp;
            document.getElementById('err_ma_lo').value = maLo;
            document.getElementById('err_dvt').value = dvt;
            document.getElementById('err_summary_lbl').innerHTML = `<i class="bi bi-exclamation-octagon-fill me-1"></i> CẢNH BÁO: Trích chuyển quy cách [${maSp}] sang kho lỗi và đồng bộ kho nguyên liệu chéo!`;
            
            const qtyInput = document.getElementById('err_qty_input');
            qtyInput.value = maxQty;
            qtyInput.max = maxQty;
            
            if(!errorModalObj) { errorModalObj = new bootstrap.Modal(document.getElementById('modalReportError')); }
            errorModalObj.show();
        }

        function submitReportError() {
            const form = document.getElementById('formReportError');
            if(!form.checkValidity()) { form.reportValidity(); return; }
            
            Swal.fire({
                title: 'Xác nhận hạ bãi cách ly hàng lỗi?',
                text: "ERP sẽ khấu trừ đồng bộ bãi hàng thương mại lẫn kho nguyên liệu gốc tương ứng!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#e11d48',
                confirmButtonText: 'Đồng ý cách ly'
            }).then((res) => {
                if(res.isConfirmed) {
                    fetch('<?= $current_page ?>', { method: 'POST', body: new FormData(form) })
                    .then(r => r.json()).then(data => {
                        if(data.status === 'success') {
                            errorModalObj.hide();
                            Swal.fire('Đã cách ly hàng!', data.msg, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Lỗi tác nghiệp', data.msg, 'error');
                        }
                    });
                }
            });
        }
    </script>
</body>
</html>