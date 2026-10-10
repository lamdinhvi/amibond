<?php
/**
 * AMIBOND ERP - API XỬ LÝ GHI SỔ THU TIỀN CÔNG NỢ KHÁCH HÀNG
 * File: api_luu_phieu_thu.php
 * Cập nhật: Đồng bộ chính xác so_chung_tu_goc vào so_nhat_ky_ngan_hang_chi_tiet
 */
require_once '../config.php';
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Hết phiên đăng nhập! Vui lòng tải lại trang.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw_input = file_get_contents('php://input');
$data = json_decode($raw_input, true);

if (!$data || empty($data['chi_tiet'])) {
    echo json_encode(['success' => false, 'message' => 'Dữ liệu hạch toán không hợp lệ hoặc rỗng!'], JSON_UNESCAPED_UNICODE);
    exit;
}

$ma_kh                = trim($data['ma_kh'] ?? '');
$so_ct_custom         = trim($data['so_chung_tu'] ?? '');
$ngay_thu             = trim($data['ngay_thu'] ?? date('Y-m-d'));
$ly_do_thu            = trim($data['ly_do_thu'] ?? '');
$tk_ngan_hang_doi_tac = !empty($data['tk_ngan_hang_doi_tac']) ? trim($data['tk_ngan_hang_doi_tac']) : null;
$tk_ngan_hang_nop_vao = !empty($data['tk_ngan_hang_nop_vao']) ? trim($data['tk_ngan_hang_nop_vao']) : '1121';
$chi_tiet             = $data['chi_tiet'] ?? [];

try {
    if (!isset($pdo)) {
        throw new Exception("Lỗi kết nối Cơ sở dữ liệu.");
    }

    $pdo->beginTransaction();

    // 1. LẤY TÊN ĐỐI TƯỢNG KHÁCH HÀNG TỪ DANH MỤC
    $stmt_kh = $pdo->prepare("SELECT ten_khach_hang FROM danh_muc_khach_hang WHERE CONVERT(TRIM(ma_kh) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) LIMIT 1");
    $stmt_kh->execute([$ma_kh]);
    $ten_kh = $stmt_kh->fetchColumn() ?: 'Khách hàng';

    // Tạo số chứng từ Phiếu thu nếu chưa truyền lên
    $so_ct = !empty($so_ct_custom) ? $so_ct_custom : ('NTTK' . date('m', strtotime($ngay_thu)) . rand(100, 999) . '-' . date('y', strtotime($ngay_thu)));
    
    $tong_tien_phieu = 0;
    foreach ($chi_tiet as $c) { 
        $tong_tien_phieu += (float)($c['so_tien'] ?? 0); 
    }

    if ($tong_tien_phieu <= 0) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Số tiền hạch toán phải lớn hơn 0!'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $ly_do = !empty($ly_do_thu) ? $ly_do_thu : ("Thu tiền công nợ khách hàng " . $ten_kh);

    // 2. GHI BẢNG MASTER: so_nhat_ky_ngan_hang
    $sql_master = "INSERT INTO so_nhat_ky_ngan_hang 
                   (ngay_hach_toan, ngay_chung_tu, so_chung_tu, tk_ngan_hang, loai_chung_tu, ma_kh, tk_ngan_hang_doi_tac, ten_doi_tuong, ly_do_thu_chi, tong_tien, trang_thai, ngay_tao) 
                   VALUES (?, ?, ?, ?, 'THU_TIEN', ?, ?, ?, ?, ?, 1, NOW())";
    
    $stmt_m = $pdo->prepare($sql_master);
    $stmt_m->execute([$ngay_thu, $ngay_thu, $so_ct, $tk_ngan_hang_nop_vao, $ma_kh, $tk_ngan_hang_doi_tac, $ten_kh, $ly_do, $tong_tien_phieu]);
    $chung_tu_id = $pdo->lastInsertId();

    // 3. GHI BẢNG DETAIL: so_nhat_ky_ngan_hang_chi_tiet & BẢNG SỔ CHI TIẾT CÔNG NỢ: so_chi_tiet_cong_no
    $sql_detail = "INSERT INTO so_nhat_ky_ngan_hang_chi_tiet 
                   (chung_tu_id, dien_giai, tk_no, tk_co, so_tien, khoan_muc_cp, so_chung_tu_goc) 
                   VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt_d = $pdo->prepare($sql_detail);

    // SQL ghi Sổ Chi Tiết Công Nợ (Ghi nhận Phát Sinh Có ps_co để trừ nợ)
    $sql_ctcn = "INSERT INTO so_chi_tiet_cong_no 
                 (ngay_hach_toan, ngay_chung_tu, so_chung_tu, so_hoa_don, ma_doi_tuong, ten_doi_tuong, dien_giai, ps_no, ps_co, loai_doi_tuong, trang_thai, created_at) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, 0.00, ?, 'KH', 1, NOW())";
    $stmt_ctcn = $pdo->prepare($sql_ctcn);

    foreach ($chi_tiet as $item) {
        $so_ct_goc   = trim($item['so_chung_tu_goc'] ?? ''); 
        $so_hd_goc   = trim($item['so_hoa_don'] ?? ''); 
        $dien_giai   = trim($item['dien_giai'] ?? '');
        $so_tien     = (float)($item['so_tien'] ?? 0);
        $kmcp        = trim($item['khoan_muc_cp'] ?? '');
        $tk_no       = trim($item['tk_no'] ?? '1121');
        $tk_co       = trim($item['tk_co'] ?? '131');

        if ($so_tien <= 0) continue;

        // Xác định mã vết cấn trừ ưu tiên theo Chứng từ gốc / Số hóa đơn
        $hd_link = (!empty($so_hd_goc) && $so_hd_goc !== '-') ? $so_hd_goc : $so_ct_goc;

        // a. Lưu chi tiết nhật ký ngân hàng (Lưu so_chung_tu_goc để cấn trừ lịch sử thu)
        $stmt_d->execute([$chung_tu_id, $dien_giai, $tk_no, $tk_co, $so_tien, $kmcp, $hd_link]);

        // b. Ghi nhận Phát Sinh Có vào so_chi_tiet_cong_no
        $stmt_ctcn->execute([$ngay_thu, $ngay_thu, $so_ct, $hd_link, $ma_kh, $ten_kh, $dien_giai, $so_tien]);
    }

    // 4. CẬP NHẬT ĐỒNG BỘ BẢNG TỔNG HỢP CÔNG NỢ: so_du_cong_no
    if (!empty($ma_kh)) {
        // Lấy tổng phát sinh Nợ và Có thực tế từ so_chi_tiet_cong_no
        $stmt_sum = $pdo->prepare("SELECT 
                                    COALESCE(SUM(ps_no), 0) AS tong_no,
                                    COALESCE(SUM(ps_co), 0) AS tong_co
                                   FROM so_chi_tiet_cong_no 
                                   WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) 
                                     AND loai_doi_tuong = 'KH'");
        $stmt_sum->execute([$ma_kh]);
        $sum = $stmt_sum->fetch(PDO::FETCH_ASSOC);

        $tong_ps_no = (float)($sum['tong_no'] ?? 0);
        $tong_ps_co = (float)($sum['tong_co'] ?? 0);

        // Kiểm tra sự tồn tại trong so_du_cong_no
        $stmt_check = $pdo->prepare("SELECT id, COALESCE(so_du_dau_ky, 0) AS so_du_dau_ky 
                                     FROM so_du_cong_no 
                                     WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) 
                                       AND loai_doi_tuong = 'KH' LIMIT 1");
        $stmt_check->execute([$ma_kh]);
        $row_sd = $stmt_check->fetch(PDO::FETCH_ASSOC);

        if ($row_sd) {
            $sd_dau_ky = (float)$row_sd['so_du_dau_ky'];
            $sd_cuoi_ky = $sd_dau_ky + $tong_ps_no - $tong_ps_co;

            $sql_sd = "UPDATE so_du_cong_no 
                       SET tong_phat_sinh_no = ?,
                           tong_phat_sinh_co = ?,
                           so_du_cuoi_ky = ?,
                           ngay_cap_nhat = NOW() 
                       WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) 
                         AND loai_doi_tuong = 'KH'";
            $pdo->prepare($sql_sd)->execute([$tong_ps_no, $tong_ps_co, $sd_cuoi_ky, $ma_kh]);
        } else {
            $sd_cuoi_ky = $tong_ps_no - $tong_ps_co;
            $sql_ins_sd = "INSERT INTO so_du_cong_no 
                           (ma_doi_tuong, ten_doi_tuong, loai_doi_tuong, so_du_dau_ky, tong_phat_sinh_no, tong_phat_sinh_co, so_du_cuoi_ky, ngay_cap_nhat) 
                           VALUES (?, ?, 'KH', 0.00, ?, ?, ?, NOW())";
            $pdo->prepare($sql_ins_sd)->execute([$ma_kh, $ten_kh, $tong_ps_no, $tong_ps_co, $sd_cuoi_ky]);
        }
    }

    $pdo->commit();

    echo json_encode([
        'success'   => true, 
        'message'   => 'Ghi sổ thu tiền công nợ thành công!', 
        'so_ct'     => $so_ct,
        'tong_tien' => $tong_tien_phieu
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'success' => false, 
        'message' => 'Lỗi CSDL: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
exit;