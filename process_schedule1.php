<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Lập Lịch & Điều Phối Sản Xuất - V3.5 (Fix đồng bộ tên sản phẩm thủ công)
 */
require 'config.php'; 

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. NHẬN TRẠNG THÁI CHẾ ĐỘ
    $is_manual = isset($_POST['is_manual']) && $_POST['is_manual'] == '1';
    
    // 2. GÁN GIÁ TRỊ CỐT LÕI
    if ($is_manual) {
        // CHẾ ĐỘ THỦ CÔNG
        $ma_sp = 'THU_CONG';
        // Đảm bảo lấy đúng giá trị từ input tên sản phẩm thủ công
        $ten_sp = !empty($_POST['ten_sp_thu_cong']) ? trim($_POST['ten_sp_thu_cong']) : 'Trộn keo tồn (Thủ công)';
        $phien_ban = 'THU_CONG';
    } else {
        // CHẾ ĐỘ CHỌN TỪ DANH MỤC
        $ma_sp = trim($_POST['ma_sp'] ?? '');
        $phien_ban = trim($_POST['phien_ban'] ?? '');
        
        // Lấy tên sản phẩm chuẩn từ DB
        $stmt_info = $pdo->prepare("SELECT ten_sp FROM danh_muc_san_pham_moi WHERE ma_sp = ? LIMIT 1");
        $stmt_info->execute([$ma_sp]);
        $product_name = $stmt_info->fetchColumn();
        $ten_sp = $product_name ? $product_name : 'Sản phẩm mã ' . $ma_sp;
    }

    // 3. CÁC THÔNG SỐ KHÁC
    $tong_kl = (float)($_POST['tong_kl'] ?? 0);
    $ngay_san_xuat = $_POST['ngay_san_xuat'] ?? date('Y-m-d'); 
    $ngay_hoan_thanh = $_POST['ngay_hoan_thanh'] ?? date('Y-m-d'); 
    $uu_tien = (int)($_POST['uu_tien'] ?? 1);
    $ca_sx = $_POST['ca_sx'] ?? 'Ca 1';
    $trang_thai = 'CHO_NAU'; 
    $ghi_chu = trim($_POST['ghi_chu'] ?? ''); 

    // Xử lý mục đích sản xuất
    $muc_dich = $_POST['muc_dich'] ?? 'Xuất bán';
    if ($muc_dich === 'Khác' && !empty($_POST['muc_dich_khac'])) {
        $muc_dich = trim($_POST['muc_dich_khac']);
    }

    try {
        $pdo->beginTransaction();

        // --- 1. TẠO MÃ LÔ (Logic YYMM XXXX) ---
        $time_ref = strtotime($ngay_san_xuat);
        $yymm_prefix = date('ym', $time_ref);
        $yy_year_prefix = date('y', $time_ref);

        $stmt_max = $pdo->prepare("
            SELECT ma_lo 
            FROM lenh_san_xuat_log 
            WHERE ma_lo LIKE ? 
            ORDER BY CAST(SUBSTRING_INDEX(ma_lo, ' ', -1) AS UNSIGNED) DESC 
            LIMIT 1
        ");
        $stmt_max->execute([$yy_year_prefix . '%']);
        $last_ma_lo = $stmt_max->fetchColumn();
        
        $next_stt = ($last_ma_lo) ? (int)explode(' ', $last_ma_lo)[1] + 1 : 1;
        $stt_xxxx = str_pad($next_stt, 4, '0', STR_PAD_LEFT);
        $ma_lo = $yymm_prefix . " " . $stt_xxxx;

        // --- 2. LƯU LỆNH SẢN XUẤT ---
        $sql_log = "INSERT INTO lenh_san_xuat_log 
                    (ma_lo, ma_sp, ten_sp, phien_ban, tong_kl, ngay_tao, ngay_san_xuat, ngay_hoan_thanh, trang_thai, ghi_chu, uu_tien, ca_sx, muc_dich) 
                    VALUES (?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt_log = $pdo->prepare($sql_log);
        $stmt_log->execute([
            $ma_lo, $ma_sp, $ten_sp, $phien_ban, $tong_kl, 
            $ngay_san_xuat, $ngay_hoan_thanh, 
            $trang_thai, $ghi_chu, $uu_tien, $ca_sx, $muc_dich
        ]);

        $pdo->commit();
        
        // Phản hồi thành công
        header("Location: production_scheduling1.php?msg=success&ma_lo=" . urlencode($ma_lo));
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        die("Lỗi hệ thống điều phối AMIBOND: " . $e->getMessage());
    }
} else {
    // Nếu truy cập trực tiếp file không qua POST
    header("Location: production_scheduling1.php");
    exit();
}
?>