<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: api_xu_ly_hang_loi.php (Backend Logic) - V2.5
 * Chức năng: Xử lý đa luồng hạch toán bãi lỗi (Ra lệnh xử lý / Nhập tay từ phiếu / Xuất tay phục hồi)
 * Tối ưu: Liên thông hệ phẳng danh_muc_thanh_pham, kho thành phẩm và kho lỏng BTP bồn Mẹ.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'msg' => 'Phương thức truy cập không hợp lệ!']);
    exit;
}

try {
    $pdo->beginTransaction();

    $action_type  = isset($_POST['action_type']) ? trim($_POST['action_type']) : 'REPROCESS_EXISTING';
    $ghi_chu_xl   = isset($_POST['ghi_chu_xl']) ? trim($_POST['ghi_chu_xl']) : '';
    $nguoi_xl     = $_SESSION['fullname'] ?? $_SESSION['user_fullname'] ?? 'Thủ kho AMIBOND';

    // Sinh mã chứng từ xử lý tự động hệ phẳng (Ví dụ: XL2606-001)
    $prefix = "XL" . date('ym');
    $stmt_code = $pdo->prepare("SELECT ma_phieu_xl FROM nhat_ky_xu_ly_hang_loi WHERE ma_phieu_xl LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt_code->execute([$prefix . '%']);
    $last_code = $stmt_code->fetchColumn();
    $num = ($last_code) ? (int)substr($last_code, -3) + 1 : 1;
    $ma_phieu_xl = $prefix . "-" . str_pad($num, 3, '0', STR_PAD_LEFT);

    // =========================================================================
    // LUỒNG 1: NHẬP THỦ CÔNG KHO LỖI (MANUAL_IMPORT - Hàng trả về / KCS loại)
    // =========================================================================
    if ($action_type === 'MANUAL_IMPORT') {
        $ma_sp    = isset($_POST['ma_sp']) ? trim($_POST['ma_sp']) : '';
        $ma_lo    = isset($_POST['ma_lo']) ? trim($_POST['ma_lo']) : '';
        $so_kien  = isset($_POST['so_kien']) ? (float)$_POST['so_kien'] : 0;
        $loai_loi = isset($_POST['loai_loi']) ? trim($_POST['loai_loi']) : 'LỖI SẢN XUẤT';

        if (empty($ma_sp) || empty($ma_lo) || $so_kien <= 0) {
            throw new Exception("Vui lòng nhập đầy đủ Mã sản phẩm, Số lô và Số lượng kiện nhập bãi!");
        }

        // Lấy thông tin đơn vị tính gốc từ danh mục thành phẩm
        $stmt_dm = $pdo->prepare("SELECT don_vi_tinh FROM danh_muc_thanh_pham WHERE ma_hang = ?");
        $stmt_dm->execute([$ma_sp]);
        $dvt = $stmt_dm->fetchColumn() ?: 'Can';

        // Ghi nhận trực tiếp tăng tồn bãi lỗi có sẵn bằng ON DUPLICATE KEY UPDATE
        $sql_import = "INSERT INTO kho_can_xu_ly (ma_sp, ma_lo, so_kien, don_vi_tinh, loai_loi, nguon_goc, ghi_chu, ngay_vao) 
                       VALUES (?, ?, ?, ?, ?, 'Nhập thủ công bằng phiếu giấy xưởng', ?, NOW()) 
                       ON DUPLICATE KEY UPDATE so_kien = so_kien + VALUES(so_kien), ngay_vao = NOW()";
        $pdo->prepare($sql_import)->execute([$ma_sp, $ma_lo, $so_kien, $dvt, $loai_loi, $ghi_chu_xl]);

        // Ghi sổ nhật ký phân hệ lỗi với phương án mặc định là NHẬP KHO
        $sql_log = "INSERT INTO nhat_ky_xu_ly_hang_loi (ma_phieu_xl, ma_sp, ma_lo, so_luong_xl, phuong_an_xl, nguoi_thuc_hien, ghi_chu, ngay_xu_ly) 
                    VALUES (?, ?, ?, ?, 'NHẬP THỦ CÔNG TỪ XƯỞNG', ?, ?, NOW())";
        $pdo->prepare($sql_log)->execute([$ma_phieu_xl, $ma_sp, $ma_lo, $so_kien, $nguoi_xl, $ghi_chu_xl]);

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Đã ghi sổ phiếu nhập bãi lỗi {$ma_phieu_xl} thành công! Tăng {$so_kien} {$dvt}."]);
        exit;
    }

    // =========================================================================
    // LUỒNG 2: XUẤT BÃI LỖI (REPROCESS_EXISTING: Ra lệnh tại dòng / MANUAL_EXPORT: Chọn lô xuất)
    // =========================================================================
    $id_loi       = isset($_POST['id_loi']) ? (int)$_POST['id_loi'] : 0;
    $so_luong_xl  = isset($_POST['so_luong_xl']) ? (float)$_POST['so_luong_xl'] : 0;
    $phuong_an_xl = isset($_POST['phuong_an_xl']) ? trim($_POST['phuong_an_xl']) : '';

    if ($id_loi <= 0 || $so_luong_xl <= 0 || empty($phuong_an_xl)) {
        throw new Exception("Thông tin chứng từ thiếu hụt! Vui lòng kiểm tra lại số lượng xuất và phương án giải quyết.");
    }

    // Khóa dòng dữ liệu bãi lỗi hiện tại nhằm liên thông bốc trọng lượng vật lý từ danh mục phẳng
    $stmt = $pdo->prepare("SELECT cxl.*, d.trong_luong, d.parent_id, p.ma_hang as ma_bon_me 
                           FROM kho_can_xu_ly cxl
                           JOIN danh_muc_thanh_pham d ON cxl.ma_sp = d.ma_hang
                           LEFT JOIN danh_muc_thanh_pham p ON d.parent_id = p.id
                           WHERE cxl.id = ? FOR UPDATE");
    $stmt->execute([$id_loi]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$item || (float)$item['so_kien'] < $so_luong_xl) {
        throw new Exception("Thao tác thất bại: Số dư khả dụng thực tế tại vị trí bãi lỗi này không đủ để xuất!");
    }

    $ma_sp = $item['ma_sp'];
    $ma_lo = $item['ma_lo'];
    $dvt_goc = $item['don_vi_tinh'];
    $trong_luong_dv = (float)$item['trong_luong'];
    $tong_kg_loi_quy_doi = round($so_luong_xl * $trong_luong_dv, 2);

    // Rẽ nhánh xử lý nghiệp vụ theo phương án hạch toán đầu ra
    if ($phuong_an_xl === 'TÁI CHẾ (NẤU LẠI)') {
        if (empty($item['ma_bon_me'])) {
            throw new Exception("Lỗi cấu trúc: Sản phẩm quy cách [{$ma_sp}] là hàng phẳng độc lập, không tìm thấy bồn lỏng Mẹ liên kết để nhận lại keo tái chế!");
        }
        $ma_btp_target = $item['ma_bon_me'];

        // Cộng dồn trả lại số kg tịnh lỏng vào bồn bán thành phẩm (ton_kho_btp)
        $pdo->prepare("UPDATE ton_kho_btp SET so_luong_ton = so_luong_ton + ? WHERE ma_btp = ?")
            ->execute([$tong_kg_loi_quy_doi, $ma_btp_target]);

        // Tạo thẻ kho lịch sử cho phân hệ bồn lỏng BTP
        $ma_phieu_hn = "HN-" . date('ymdHis');
        $pdo->prepare("INSERT INTO nhat_ky_btp (ma_phieu, ma_btp, ma_lo, loai_gd, so_luong, ghi_chu) VALUES (?, ?, ?, 'HOAN_NGUYEN', ?, ?)")
            ->execute([$ma_phieu_hn, $ma_btp_target, $ma_lo, $tong_kg_loi_quy_doi, "Nhận lại $tong_kg_loi_quy_doi kg keo tái chế từ chứng từ xử lý bãi lỗi $ma_phieu_xl"]);

    } elseif ($phuong_an_xl === 'XUẤT PHỤC HỒI - VỀ KHO THÀNH PHẨM') {
        // NGHIỆP VỤ ĐẶC THÙ: Chuyển trả hàng về kho thương mại chính thức sau khi phòng thí nghiệm duyệt đạt chuẩn.
        
        // 1. Tăng kho phẳng tổng hợp (ton_kho_hien_tai)
        $pdo->prepare("INSERT INTO ton_kho_hien_tai (ma_hang, so_luong_ton, gia_tri_ton) VALUES (?, ?, 0.00) ON DUPLICATE KEY UPDATE so_luong_ton = so_luong_ton + ?")
            ->execute([$ma_sp, $tong_kg_loi_quy_doi, $tong_kg_loi_quy_doi]);

        // 2. Tăng số kiện chi tiết của Lô hàng gốc (kho_thanh_pham_chi_tiet)
        $pdo->prepare("INSERT INTO kho_thanh_pham_chi_tiet (ma_sp, ma_lo, quy_cach, so_kien, ngay_cap_nhat) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE so_kien = so_kien + ?, ngay_cap_nhat = NOW()")
            ->execute([$ma_sp, $ma_lo, $dvt_goc, $so_luong_xl, $so_luong_xl]);

        // 3. Liên thông cập nhật kho thô (nguyen_lieu) nếu hàng có thuộc tính Kép (SX_THUONG_MAI)
        $stmt_raw = $pdo->prepare("SELECT ma_nl FROM nguyen_lieu WHERE ma_nl = ? AND danh_muc_nl = 'SX_THUONG_MAI' FOR UPDATE");
        $stmt_raw->execute([$ma_sp]);
        if ($stmt_raw->fetch()) {
            $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton + ? WHERE ma_nl = ?")
                ->execute([$tong_kg_loi_quy_doi, $ma_sp]);
        }

        // 4. Lưu vết lịch sử thẻ kho cho tệp quản lý thương mại chính
        $pdo->prepare("INSERT INTO nhat_ky_thanh_pham (ma_phieu, ma_sp, ma_lo, loai_giao_dich, so_luong, ghi_chu) VALUES (?, ?, ?, 'NHAP_PHUC_HOI_LOI', ?, ?)")
            ->execute([$ma_phieu_xl, $ma_sp, $ma_lo, $so_luong_xl, "Nhập phục hồi đạt chuẩn từ phân hệ bãi lỗi, căn cứ chứng từ điều động số: " . $ma_phieu_xl]);

    } elseif ($phuong_an_xl === 'THANH LÝ GIÁ RẺ' || $phuong_an_xl === 'TIÊU HỦY HOÀN TOÀN') {
        // Các phương án xuất hủy hoặc thanh lý phế liệu bãi lỗi: Khấu trừ trực tiếp cơ học, không điều phối liên thông nội bộ nhà máy.
    } else {
        throw new Exception("Hệ thống từ chối hạch toán: Phương án giải quyết được chỉ định nằm ngoài danh mục quy định!");
    }

    // Khấu trừ trực tiếp sản lượng can/kiện tại bãi lỗi
    $pdo->prepare("UPDATE kho_can_xu_ly SET so_kien = so_kien - ? WHERE id = ?")
        ->execute([$so_luong_xl, $id_loi]);

    // Giải phóng, xóa dòng sạch sẽ nếu số lượng của lô đó đã được dọn dẹp triệt để về 0
    $pdo->query("DELETE FROM kho_can_xu_ly WHERE so_kien <= 0");

    // Ghi sổ nhật ký lịch sử bãi lỗi phục vụ xuất file báo cáo tổng hợp gửi Ban giám đốc
    $sql_log = "INSERT INTO nhat_ky_xu_ly_hang_loi (ma_phieu_xl, ma_sp, ma_lo, so_luong_xl, phuong_an_xl, nguoi_thuc_hien, ghi_chu, ngay_xu_ly) 
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
    $pdo->prepare($sql_log)->execute([$ma_phieu_xl, $ma_sp, $ma_lo, $so_luong_xl, $phuong_an_xl, $nguoi_xl, $ghi_chu_xl]);

    $pdo->commit();
    echo json_encode(['status' => 'success', 'msg' => "Hạch toán chứng từ điều chuyển {$ma_phieu_xl} thành công! Phương án đã áp dụng: {$phuong_an_xl}."]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
}
exit;