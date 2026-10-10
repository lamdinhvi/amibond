<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: api_rd_convert.php
 * PHÂN HỆ: R&D - Quy đổi vật tư phòng Lab sang danh mục sản xuất chính thức
 * CẬP NHẬT: Tự động hạch toán Tính chất danh mục kho (SX_THUAN, SX_THUONG_MAI, THUONG_MAI_THUAN) khi liên thông mã nhà máy
 */
require '../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die('Phương thức truy cập không hợp lệ.');
}

try {
    // 1. Thu thập và làm sạch dữ liệu từ Form chuyển đổi
    $id_thu_nghiem       = (int)($_POST['id_thu_nghiem'] ?? 0);
    $ma_nl_moi           = strtoupper(trim($_POST['ma_nl_moi'] ?? ''));
    $danh_muc_nl         = trim($_POST['danh_muc_nl'] ?? 'SX_THUAN'); // Bổ sung thuộc tính danh mục phân luồng kho
    $ten_nl_chinh_thuc   = trim($_POST['ten_nl_chinh_thuc'] ?? '');
    $so_luong_chuyen     = (float)($_POST['so_luong_chuyen'] ?? 0);
    $ton_kho_toi_thieu   = (float)($_POST['ton_kho_toi_thieu'] ?? 0);
    $ton_kho_toi_da      = (float)($_POST['ton_kho_toi_da'] ?? 0);

    if (empty($ma_nl_moi) || empty($ten_nl_chinh_thuc) || $so_luong_chuyen <= 0) {
        throw new Exception("Vui lòng kiểm tra lại! Yêu cầu điền đầy đủ Mã mới, Phân loại, Tên chính thức và Số lượng cần điều chuyển.");
    }

    // Kiểm tra tính hợp lệ của giá trị danh mục
    if (!in_array($danh_muc_nl, ['SX_THUAN', 'SX_THUONG_MAI', 'THUONG_MAI_THUAN'])) {
        throw new Exception("Tính chất danh mục kho không hợp lệ!");
    }

    $pdo->beginTransaction();

    // 2. Khóa dòng kiểm tra lượng tồn bãi thí nghiệm chống race-condition
    $stmt = $pdo->prepare("SELECT * FROM nguyen_lieu_thu_nghiem WHERE id = ? FOR UPDATE");
    $stmt->execute([$id_thu_nghiem]);
    $nl_test = $stmt->fetch();

    if (!$nl_test) {
        throw new Exception("Không tìm thấy dữ liệu nguyên liệu thử nghiệm này trên hệ thống!");
    }
    if ((float)$nl_test['so_luong_ton'] < $so_luong_chuyen) {
        throw new Exception("Lỗi định lượng: Lượng tồn bãi Lab hiện tại (" . $nl_test['so_luong_ton'] . ") không đủ để bốc đi " . $so_luong_chuyen);
    }

    // 3. XỬ LÝ BOM SỐ LIỆU SANG DANH MỤC SẢN XUẤT CHÍNH (BẢNG nguyen_lieu)
    $stmt_check_main = $pdo->prepare("SELECT ma_nl FROM nguyen_lieu WHERE ma_nl = ?");
    $stmt_check_main->execute([$ma_nl_moi]);
    
    if ($stmt_check_main->fetch()) {
        // Nếu mã kỹ thuật này đã có sẵn ở xưởng, thực hiện cộng dồn trọng tải và đồng bộ lại tính chất nếu có thay đổi
        $sql_main = "UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton + ?, danh_muc_nl = ? WHERE ma_nl = ?";
        $pdo->prepare($sql_main)->execute([$so_luong_chuyen, $danh_muc_nl, $ma_nl_moi]);
    } else {
        // Nếu là hóa chất mới hoàn toàn, INSERT bản ghi mới chuẩn MISA ERP (Bổ sung cột danh_muc_nl)
        $sql_main = "INSERT INTO nguyen_lieu (ma_nl, ten_nl, danh_muc_nl, so_luong_ton, don_vi_tinh, ton_kho_toi_thieu, ton_kho_toi_da) 
                     VALUES (?, ?, ?, ?, ?, ?, ?)";
        $pdo->prepare($sql_main)->execute([
            $ma_nl_moi,
            $ten_nl_chinh_thuc,
            $danh_muc_nl,
            $so_luong_chuyen,
            $nl_test['don_vi_tinh'],
            $ton_kho_toi_thieu,
            $ton_kho_toi_da
        ]);
    }

    // 4. GHI VẾT LỊCH SỬ GIAO DỊCH KHO THÍ NGHIỆM (R&D LOG)
    $ma_phieu_cd = "CD-" . date('ymdHis');
    $ghi_chu_log = "Chuyển đổi nâng cấp sang kho sản xuất chính thức phân loại [{$danh_muc_nl}]. Quy cách gốc R&D: " . ($nl_test['quy_cach'] ?? 'Mẫu lẻ');
    
    $stmt_log_rd = $pdo->prepare("INSERT INTO nhat_ky_kho_thi_nghiem (id_nl_thu_nghiem, ma_phieu, loai_giao_dich, so_luong, ngay_giao_dich, nguoi_thuc_hien, ghi_chu) VALUES (?, ?, 'CHUYEN_DOI_SX', ?, NOW(), ?, ?)");
    $stmt_log_rd->execute([$id_thu_nghiem, $ma_phieu_cd, $so_luong_chuyen, 'Hệ thống tự động', $ghi_chu_log]);

    // 5. GHI THẺ KHO NGUYÊN LIỆU CHÍNH THỨC (MAIN STOCK LEDGER)
    $sql_log_main = "INSERT INTO nhat_ky_nguyen_lieu (ma_nl, ma_giao_dich, loai_giao_dich, so_luong, ngay_giao_dich, nguoi_thuc_hien, ghi_chu) VALUES (?, ?, 'NHAP_CHUYEN_DOI_RD', ?, NOW(), ?, ?)";
    $stmt_log_main = $pdo->prepare($sql_log_main);
    $stmt_log_main->execute([
        $ma_nl_moi,
        $ma_phieu_cd,
        $so_luong_chuyen,
        'Hệ thống tự động',
        "Nhận điều chuyển nâng cấp mã từ kho thí nghiệm R&D. Loại danh mục: {$danh_muc_nl}. Tên gốc mẫu: " . $nl_test['ten_nl_thu_nghiem']
    ]);

    // 6. CORE LOGIC: KHẤU TRỪ KHO LAB VÀ TỰ ĐỘNG XÓA DANH MỤC NẾU HẾT HÀNG
    $luong_ton_moi = (float)$nl_test['so_luong_ton'] - $so_luong_chuyen;

    if ($luong_ton_moi <= 0) {
        // Bốc hết hàng mẫu -> Xóa sổ danh mục khỏi phòng thí nghiệm R&D cho sạch bãi
        $pdo->prepare("DELETE FROM nguyen_lieu_thu_nghiem WHERE id = ?")->execute([$id_thu_nghiem]);
    } else {
        // Trường hợp trích xuất một phần -> Cập nhật giảm số dư tồn kho Lab
        $pdo->prepare("UPDATE nguyen_lieu_thu_nghiem SET so_luong_ton = ? WHERE id = ?")->execute([$luong_ton_moi, $id_thu_nghiem]);
    }

    $pdo->commit();
    
    // Điều hướng an toàn quay trở lại giao diện bãi mẫu
    header("Location: dashboard_rd.php?success_convert=" . urlencode($ma_nl_moi));
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    die("<div style='padding:20px; color:#991b1b; background:#fee2e2; border:1px solid #fca5a5; font-family:sans-serif; border-radius:8px;'>
            <strong>❌ [LỖI TRANSACTION QUY ĐỔI KHO AMIBOND]:</strong><br>" . htmlspecialchars($e->getMessage()) . "
            <br><br><a href='dashboard_rd.php' style='color:#0284c7; font-weight:bold; text-decoration:none;'>➔ Quay lại kho thí nghiệm</a>
         </div>");
}