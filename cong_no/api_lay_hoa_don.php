<?php
/**
 * AMIBOND ERP - API LẤY DANH SÁCH HÓA ĐƠN / CHỨNG TỪ CÔNG NỢ KHÁCH HÀNG
 * File: api_lay_hoa_don.php
 * Đồng bộ chuẩn 100% với Trạm Điều Phối Xuất Bãi, File Nạp Excel & Sổ chi tiết công nợ 131
 */

// Tắt mọi Output dư thừa trước khi trả về JSON để tránh lỗi SyntaxError JSON
while (ob_get_level()) { ob_end_clean(); }
header('Content-Type: application/json; charset=utf-8');

if (file_exists('../config.php')) {
    require_once '../config.php';
} elseif (file_exists('config.php')) {
    require_once 'config.php';
}

$ma_kh_raw    = trim($_GET['ma_kh'] ?? '');
$include_paid = isset($_GET['include_paid']) || isset($_GET['all']); // Truyền ?include_paid=1 nếu muốn lấy cả đơn đã thanh toán xong (con_no = 0)

try {
    if ($ma_kh_raw === '') {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!isset($pdo)) {
        throw new Exception("Lỗi kết nối Cơ sở dữ liệu.");
    }

    // 1. CHUẨN HÓA THÔNG TIN KHÁCH HÀNG & ĐIỀU KHOẢN CÔNG NỢ
    $sql_kh = "SELECT ma_kh, ten_khach_hang, 
                      COALESCE(loai_dieu_khoan, 'THEO_NGAY') AS loai_dieu_khoan,
                      COALESCE(so_ngay_no, 0) AS so_ngay_no,
                      COALESCE(ngay_chot_so, 25) AS ngay_chot_so,
                      COALESCE(so_ngay_gia_han, 0) AS so_ngay_gia_han
               FROM danh_muc_khach_hang 
               WHERE CONVERT(TRIM(ma_kh) USING utf8mb4) = CONVERT(TRIM(:kh1) USING utf8mb4)
                  OR CONVERT(TRIM(ten_khach_hang) USING utf8mb4) = CONVERT(TRIM(:kh2) USING utf8mb4)
               LIMIT 1";
               
    $stmt_kh = $pdo->prepare($sql_kh);
    $stmt_kh->execute([':kh1' => $ma_kh_raw, ':kh2' => $ma_kh_raw]);
    $info_kh = $stmt_kh->fetch(PDO::FETCH_ASSOC);

    $ma_kh  = $info_kh['ma_kh'] ?? $ma_kh_raw;
    $ten_kh = $info_kh['ten_khach_hang'] ?? $ma_kh_raw;

    $loai_dk         = $info_kh['loai_dieu_khoan'] ?? 'THEO_NGAY';
    $so_ngay_no      = (int)($info_kh['so_ngay_no'] ?? 0);
    $ngay_chot_so    = (int)($info_kh['ngay_chot_so'] ?? 25);
    $so_ngay_gia_han = (int)($info_kh['so_ngay_gia_han'] ?? 0);

    $today = new DateTime(date('Y-m-d'));
    $invoices = [];

    // 2. LẤY SỐ DƯ NỢ ĐẦU KỲ (NẾU CÓ)
    $sql_sd = "SELECT COALESCE(SUM(so_du_dau_ky), 0) AS no_dau_ky 
               FROM so_du_cong_no 
               WHERE (CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(:kh1) USING utf8mb4)
                      OR CONVERT(TRIM(ten_doi_tuong) USING utf8mb4) = CONVERT(TRIM(:kh2) USING utf8mb4))
                 AND loai_doi_tuong = 'KH'";
    $stmt_sd = $pdo->prepare($sql_sd);
    $stmt_sd->execute([':kh1' => $ma_kh, ':kh2' => $ten_kh]);
    $no_dau_ky = (float)($stmt_sd->fetchColumn() ?: 0);

    if ($no_dau_ky > 0) {
        $dt_dau_ky = new DateTime('2000-01-01');
        $invoices[] = [
            'id'               => 0,
            'ngay_hach_toan'   => '2000-01-01',
            'ngay_chung_tu'    => '2000-01-01',
            'so_chung_tu'      => 'DƯ NỢ ĐẦU KỲ',
            'so_hoa_don'       => '-',
            'ten_khach_hang'   => $ten_kh,
            'dien_giai'        => 'Số dư công nợ đầu kỳ',
            'han_tt_obj'       => $dt_dau_ky,
            'so_tien_phai_thu' => $no_dau_ky,
            'so_tien_da_thu'   => 0.0,
            'con_no'           => $no_dau_ky
        ];
    }

    // 3. LẤY DANH SÁCH CÁC PHIẾU XUẤT KHO / CHỨNG TỪ PHÁT SINH NỢ (ps_no > 0)
    $sql_no = "SELECT 
                MIN(id) AS id,
                so_chung_tu,
                COALESCE(NULLIF(TRIM(so_hoa_don), ''), '-') AS so_hoa_don,
                MIN(COALESCE(ngay_hach_toan, ngay_chung_tu, CURRENT_DATE)) AS ngay_phat_sinh,
                MIN(COALESCE(ngay_chung_tu, ngay_hach_toan, CURRENT_DATE)) AS ngay_chung_tu,
                MAX(ten_doi_tuong) AS ten_doi_tuong,
                MAX(COALESCE(NULLIF(TRIM(dien_giai), ''), 'Xuất hàng bán thương mại')) AS dien_giai,
                SUM(ps_no) AS ps_no
               FROM so_chi_tiet_cong_no 
               WHERE (CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(:kh1) USING utf8mb4)
                      OR CONVERT(TRIM(ten_doi_tuong) USING utf8mb4) = CONVERT(TRIM(:kh2) USING utf8mb4))
                 AND ps_no > 0
                 AND loai_doi_tuong = 'KH'
               GROUP BY so_chung_tu, COALESCE(NULLIF(TRIM(so_hoa_don), ''), '-')
               ORDER BY ngay_phat_sinh ASC, id ASC";

    $stmt_no = $pdo->prepare($sql_no);
    $stmt_no->execute([':kh1' => $ma_kh, ':kh2' => $ten_kh]);
    $rows_no = $stmt_no->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($rows_no as $r) {
        $p_no = (float)$r['ps_no'];
        $ngay_ps_str = date('Y-m-d', strtotime($r['ngay_phat_sinh']));
        $ngay_ct_str = date('Y-m-d', strtotime($r['ngay_chung_tu']));
        
        $dt = new DateTime($ngay_ps_str);

        // TÍNH HẠN THANH TOÁN THEO ĐIỀU KHOẢN KHÁCH HÀNG
        if ($loai_dk === 'THEO_NGAY') {
            $dt->modify("+{$so_ngay_no} days");
        } elseif ($loai_dk === 'CHOT_CUOI_THANG') {
            $dt->modify('last day of this month');
            $dt->modify("+{$so_ngay_gia_han} days");
        } elseif ($loai_dk === 'CHOT_NGAY_CO_DINH') {
            $day_ps = (int)$dt->format('d');
            $chot_so_min = min($ngay_chot_so, 28);
            if ($day_ps <= $ngay_chot_so) {
                $dt->setDate((int)$dt->format('Y'), (int)$dt->format('m'), $chot_so_min);
            } else {
                $dt->modify('first day of next month');
                $dt->setDate((int)$dt->format('Y'), (int)$dt->format('m'), $chot_so_min);
            }
            $dt->modify("+{$so_ngay_gia_han} days");
        } elseif ($loai_dk === 'THANH_TOAN_NGAY') {
            $dt->modify("+{$so_ngay_gia_han} days");
        }

        $invoices[] = [
            'id'               => $r['id'],
            'ngay_hach_toan'   => $ngay_ps_str,
            'ngay_chung_tu'    => $ngay_ct_str,
            'so_chung_tu'      => $r['so_chung_tu'] ?? '-',
            'so_hoa_don'       => $r['so_hoa_don'],
            'ten_khach_hang'   => $r['ten_doi_tuong'] ?: $ten_kh,
            'dien_giai'        => $r['dien_giai'],
            'han_tt_obj'       => $dt,
            'so_tien_phai_thu' => $p_no,
            'so_tien_da_thu'   => 0.0,
            'con_no'           => $p_no
        ];
    }

    // 4. LẤY CHI TIẾT CÁC KHOẢN THANH TOÁN (ps_co > 0) BAO GỒM CẢ CẤN TRỪ TỪ BẢNG CHI TIẾT
    $sql_co = "SELECT 
                    ct.id, 
                    ct.so_chung_tu, 
                    ct.so_hoa_don, 
                    ct.dien_giai, 
                    ct.ps_co,
                    ct_nk.so_chung_tu_goc
               FROM so_chi_tiet_cong_no ct
               LEFT JOIN so_nhat_ky_ngan_hang nk ON ct.so_chung_tu = nk.so_chung_tu
               LEFT JOIN so_nhat_ky_ngan_hang_chi_tiet ct_nk ON nk.id = ct_nk.chung_tu_id
               WHERE (CONVERT(TRIM(ct.ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(:kh1) USING utf8mb4)
                      OR CONVERT(TRIM(ct.ten_doi_tuong) USING utf8mb4) = CONVERT(TRIM(:kh2) USING utf8mb4))
                 AND ct.ps_co > 0
                 AND ct.loai_doi_tuong = 'KH'
               ORDER BY ct.ngay_hach_toan ASC, ct.id ASC";

    $stmt_co = $pdo->prepare($sql_co);
    $stmt_co->execute([':kh1' => $ma_kh, ':kh2' => $ten_kh]);
    $rows_co = $stmt_co->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $unassigned_co = 0.0;
    $processed_ids = [];

    // 4a. ƯU TIÊN 1: CẤN TRỪ TRỰC TIẾP CHO CÁC CHỨNG TỪ CÓ CHỈ ĐỊNH ĐÍCH DANH (Hoặc qua so_chung_tu_goc)
    foreach ($rows_co as $co) {
        $amount = (float)$co['ps_co'];
        if ($amount <= 0) continue;

        // Tránh tính trùng tiền thu nếu LEFT JOIN sinh ra nhiều dòng chi tiết
        $unique_key = $co['id'];
        if (isset($processed_ids[$unique_key])) continue;
        $processed_ids[$unique_key] = true;

        $target_hd   = trim($co['so_hoa_don'] ?? '');
        $target_ct   = trim($co['so_chung_tu'] ?? '');
        $target_goc  = trim($co['so_chung_tu_goc'] ?? '');
        $dien_giai   = trim($co['dien_giai'] ?? '');

        // Chuẩn hóa ltrim để so sánh số hóa đơn không lo thừa số 0
        $clean_target_hd  = ltrim($target_hd, '0');
        $clean_target_goc = ltrim($target_goc, '0');

        foreach ($invoices as &$inv) {
            if ($inv['con_no'] <= 0) continue;

            $inv_hd_clean = ltrim($inv['so_hoa_don'], '0');

            // 1. Khớp theo Mã chứng từ gốc (BHxxxx)
            $is_match_goc  = ($target_goc !== '' && ($inv['so_chung_tu'] === $target_goc || strpos($inv['so_chung_tu'], $target_goc) !== false));
            
            // 2. Khớp theo Số Hóa đơn GTGT (Xử lý cả dạng 00000102 và 102)
            $is_match_hd   = ($target_hd !== '' && $target_hd !== '-' && ($inv['so_hoa_don'] === $target_hd || ($inv_hd_clean !== '' && $inv_hd_clean === $clean_target_hd)));
            
            // 3. Khớp theo Số chứng từ
            $is_match_ct   = ($target_ct !== '' && $target_ct !== '-' && $inv['so_chung_tu'] === $target_ct);
            
            // 4. Khớp theo chuỗi Diễn giải
            $is_match_text = ($inv['so_hoa_don'] !== '-' && strpos($dien_giai, $inv['so_hoa_don']) !== false) 
                          || ($inv['so_chung_tu'] !== '-' && strpos($dien_giai, $inv['so_chung_tu']) !== false);

            if ($is_match_goc || $is_match_hd || $is_match_ct || $is_match_text) {
                $deduct = min($amount, $inv['con_no']);
                $inv['so_tien_da_thu'] += $deduct;
                $inv['con_no']          -= $deduct;
                $amount                 -= $deduct;
                if ($amount <= 0) break;
            }
        }
        unset($inv);

        if ($amount > 0) {
            $unassigned_co += $amount;
        }
    }

    // 4b. ƯU TIÊN 2: CẤN TRỪ FIFO CHO DƯ LƯỢNG TIỀN THU CHUNG (Từ chứng từ cũ đến mới)
    if ($unassigned_co > 0) {
        foreach ($invoices as &$inv) {
            if ($unassigned_co <= 0) break;
            if ($inv['con_no'] <= 0) continue;

            $deduct = min($unassigned_co, $inv['con_no']);
            $inv['so_tien_da_thu'] += $deduct;
            $inv['con_no']          -= $deduct;
            $unassigned_co          -= $deduct;
        }
        unset($inv);
    }

    // 5. BÁO CÁO KẾT QUẢ DANH SÁCH CHỨNG TỪ
    $result = [];
    foreach ($invoices as $inv) {
        // Lọc theo điều kiện: Lấy cả đơn đã trả xong (nếu include_paid = true) hoặc chỉ lấy đơn CÒN NỢ (> 1,000 VNĐ)
        if ($include_paid || $inv['con_no'] > 1000) {
            $han_tt_str = $inv['han_tt_obj']->format('Y-m-d');
            
            $diff_days = 0;
            if ($inv['han_tt_obj'] < $today && $inv['con_no'] > 1000) {
                $diff = $today->diff($inv['han_tt_obj']);
                $diff_days = (int)$diff->days;
            }

            $result[] = [
                'id'                   => $inv['id'],
                'ngay_hach_toan'       => $inv['ngay_hach_toan'],
                'ngay_chung_tu'        => $inv['ngay_chung_tu'],
                'so_chung_tu'          => $inv['so_chung_tu'],
                'so_hoa_don'           => $inv['so_hoa_don'],
                'ten_khach_hang'       => $inv['ten_khach_hang'],
                'dien_giai'            => $inv['dien_giai'],
                'han_thanh_toan'       => $han_tt_str,
                'so_tien_phai_thu'     => round($inv['so_tien_phai_thu'], 2),
                'so_tien_da_thu'       => round($inv['so_tien_da_thu'], 2),
                'con_no'               => round($inv['con_no'], 2),
                'trang_thai_thanh_toan' => $inv['con_no'] <= 1000 ? 'DA_THANH_TOAN' : 'CON_NO',
                'ngay_qua_han'         => $diff_days,
                'trang_thai_canh_bao'  => $diff_days > 0 ? 'warning' : 'normal'
            ];
        }
    }

    echo json_encode($result, JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error'   => true, 
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
exit;