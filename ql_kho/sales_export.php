<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Màn hình: Quản Lý Bán Hàng & Lịch Sử Xuất Kho (Chuẩn Giao Diện MISA 3 Tab Chứng Từ + 5 Tab Grid)
 * File: sales_export.php
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = basename(__FILE__);
$user_id    = $_SESSION['user_id'] ?? 0;
$user_name = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? 'Kế toán kho';

// Tự động kiểm tra và bổ sung các cột cần thiết cho bảng nhat_ky_xuat_kho nếu DB chưa có
try {
    $chkCol = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'ten_sp'");
    if ($chkCol->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN ten_sp VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER ma_sp");
    }
    
    $chkSoCt = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'so_chung_tu'");
    if ($chkSoCt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN so_chung_tu VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER ma_phieu");
    }
    
    $chkKemTheo = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'kem_theo'");
    if ($chkKemTheo->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN kem_theo VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER ghi_chu");
    }

    $chkLyDo = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'ly_do_xuat'");
    if ($chkLyDo->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN ly_do_xuat VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER ghi_chu");
    }

    $chkPh = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'ph'");
    if ($chkPh->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN ph VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER s_v");
    }

    $chkTkNo = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'tk_no'");
    if ($chkTkNo->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN tk_no VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT '131' AFTER ph");
    }

    $chkTkCo = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'tk_co'");
    if ($chkTkCo->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN tk_co VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT '5111' AFTER tk_no");
    }

    $chkTrangThai = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'trang_thai'");
    if ($chkTrangThai->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN trang_thai TINYINT(1) DEFAULT 0 AFTER ngay_xuat");
    }
} catch (Exception $e) {}

// ==========================================
// 0. LẤY DANH SÁCH TÀI KHOẢN KẾ TOÁN (CHO DROPDOWN)
// ==========================================
$list_tk = [];
try {
    $stmt_tk = $pdo->query("SELECT so_hieu_tk, ten_tai_khoan FROM danh_muc_tai_khoan WHERE la_tai_khoan_chi_tiet = 1 ORDER BY so_hieu_tk ASC");
    $list_tk = $stmt_tk->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {
    $list_tk = [];
}

// ==========================================
// 1. ENDPOINT AJAX: LẤY CHI TIẾT SẢN PHẨM / ĐƠN HÀNG THEO MÃ PHIẾU
// ==========================================
if (isset($_GET['get_detail_phieu'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_phieu = trim($_GET['get_detail_phieu']);
    try {
        $sql = "SELECT nk.id, nk.ma_phieu, nk.so_chung_tu, nk.khach_hang, nk.dia_chi, nk.ma_sp, nk.ten_sp, nk.ma_lo, 
                       nk.so_kien, nk.khoi_luong_kg, nk.don_gia, nk.thanh_tien, nk.vat_percent, nk.tien_thue_vat, 
                       nk.tong_tien_co_vat, nk.ngay_xuat, nk.trang_thai, nk.tong_tien_phieu, nk.so_hoa_don, 
                       nk.nguoi_lap, nk.nvbh, nk.tem_lot_nsx, nk.lot_nsx_thuc, nk.ghi_chu, nk.ly_do_xuat, nk.kem_theo, 
                       nk.nv_giao_hang, nk.coa, nk.s_v, nk.ph, nk.tk_no, nk.tk_co,
                       COALESCE(NULLIF(TRIM(nk.ten_sp), ''), MAX(tp.ten_hang), 'Keo AMIBOND') AS ten_hang,
                       MAX(kh.ma_kh) AS ma_kh, 
                       MAX(kh.ten_khach_hang) AS ten_khach_hang_goc,
                       MAX(kh.ma_so_thue) AS ma_so_thue, 
                       MAX(kh.so_ngay_no) AS so_ngay_no, 
                       MAX(kh.no_toi_da) AS no_toi_da,
                       COALESCE(nk.so_chung_tu, nk.ma_phieu) AS so_chung_tu_thuc_te
                FROM nhat_ky_xuat_kho nk
                LEFT JOIN danh_muc_thanh_pham tp ON 
                    (CASE WHEN TRIM(nk.ma_sp) LIKE 'A%' THEN SUBSTRING(TRIM(nk.ma_sp), 2) ELSE TRIM(nk.ma_sp) END) COLLATE utf8mb4_unicode_ci = 
                    (CASE WHEN TRIM(tp.ma_hang) LIKE 'A%' THEN SUBSTRING(TRIM(tp.ma_hang), 2) ELSE TRIM(tp.ma_hang) END) COLLATE utf8mb4_unicode_ci
                LEFT JOIN danh_muc_khach_hang kh ON 
                    (TRIM(nk.khach_hang) COLLATE utf8mb4_unicode_ci = TRIM(kh.ten_khach_hang) COLLATE utf8mb4_unicode_ci
                     OR TRIM(nk.khach_hang) COLLATE utf8mb4_unicode_ci = TRIM(kh.ma_kh) COLLATE utf8mb4_unicode_ci)
                    AND kh.is_khach_hang = 1
                WHERE CONVERT(nk.ma_phieu USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci
                   OR CONVERT(nk.so_chung_tu USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci
                GROUP BY nk.id
                ORDER BY nk.id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ma_phieu, $ma_phieu]);
        $details = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode($details, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 2. ENDPOINT AJAX LIVE SEARCH KHÁCH HÀNG & TÍNH NỢ QUÁ HẠN (FIFO)
// ==========================================
if (isset($_GET['search_kh'])) {
    while (ob_get_level()) { ob_end_clean(); } 
    header('Content-Type: application/json; charset=utf-8');
    
    $search_raw = trim($_GET['search_kh']);
    if ($search_raw === '') {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $key = "%" . $search_raw . "%";

    try {
        $sql_kh = "SELECT 
                    kh.ma_kh, 
                    kh.ten_khach_hang, 
                    COALESCE(kh.ma_so_thue, '') AS ma_so_thue,
                    COALESCE(kh.nvbh, '') AS nvbh,
                    COALESCE(kh.loai_dieu_khoan, 'THEO_NGAY') AS loai_dieu_khoan,
                    COALESCE(kh.so_ngay_no, 0) AS so_ngay_no,
                    COALESCE(kh.ngay_chot_so, 30) AS ngay_chot_so,
                    COALESCE(kh.so_ngay_gia_han, 0) AS so_ngay_gia_han,
                    CASE 
                        WHEN kh.loai_dieu_khoan = 'THEO_NGAY' THEN COALESCE(kh.so_ngay_no, 0)
                        ELSE COALESCE(kh.so_ngay_gia_han, 0)
                    END AS so_ngay_duoc_no,
                    COALESCE(kh.no_toi_da, 0) AS han_muc_toi_da,
                    COALESCE(
                        (SELECT dc.dia_chi_chi_tiet 
                         FROM khach_hang_dia_chi dc 
                         WHERE CONVERT(TRIM(dc.ma_kh) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(kh.ma_kh) USING utf8mb4) COLLATE utf8mb4_unicode_ci 
                         ORDER BY dc.is_default DESC, dc.id DESC LIMIT 1),
                        kh.dia_chi_dkkd, ''
                    ) AS dia_chi_chi_tiet
                FROM danh_muc_khach_hang kh
                WHERE (kh.ten_khach_hang LIKE ? OR kh.ma_kh LIKE ?)
                  AND kh.is_khach_hang = 1
                  AND kh.ma_kh NOT LIKE 'NCC%'
                ORDER BY kh.ma_kh DESC 
                LIMIT 15";

        $stmt_kh = $pdo->prepare($sql_kh);
        $stmt_kh->execute([$key, $key]);
        $customers = $stmt_kh->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $today = new DateTime(date('Y-m-d'));

        foreach ($customers as &$kh) {
            $ma_kh = $kh['ma_kh'];
            $loai_dk = $kh['loai_dieu_khoan'];
            $so_ngay_no = (int)$kh['so_ngay_no'];
            $ngay_chot_so = (int)$kh['ngay_chot_so'];
            $so_ngay_gia_han = (int)$kh['so_ngay_gia_han'];

            $invoices = [];

            $sql_sd = "SELECT COALESCE(SUM(so_du_dau_ky), 0) AS no_dau_ky 
                       FROM so_du_cong_no 
                       WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(?) USING utf8mb4) COLLATE utf8mb4_unicode_ci
                         AND loai_doi_tuong = 'KH'";
            $stmt_sd = $pdo->prepare($sql_sd);
            $stmt_sd->execute([$ma_kh]);
            $no_dau_ky_bang_sodu = (float)($stmt_sd->fetchColumn() ?: 0);

            if ($no_dau_ky_bang_sodu > 0) {
                $dt_dau_ky = new DateTime('2000-01-01');
                $invoices[] = [
                    'so_chung_tu' => 'DƯ NỢ ĐẦU KỲ',
                    'ngay_ps' => '2000-01-01',
                    'han_tt_obj' => $dt_dau_ky,
                    'tien_no' => $no_dau_ky_bang_sodu,
                    'con_no' => $no_dau_ky_bang_sodu
                ];
            }

            $sql_no = "SELECT 
                        so_chung_tu,
                        MIN(COALESCE(ngay_hach_toan, ngay_chung_tu)) AS ngay_phat_sinh,
                        SUM(ps_no) AS ps_no
                       FROM so_chi_tiet_cong_no 
                       WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(?) USING utf8mb4) COLLATE utf8mb4_unicode_ci
                         AND ps_no > 0
                       GROUP BY so_chung_tu
                       ORDER BY ngay_phat_sinh ASC, id ASC";
            
            $stmt_no = $pdo->prepare($sql_no);
            $stmt_no->execute([$ma_kh]);
            $rows_no = $stmt_no->fetchAll(PDO::FETCH_ASSOC) ?: [];

            foreach ($rows_no as $r) {
                $p_no = (float)$r['ps_no'];
                $ngay_ps_str = $r['ngay_phat_sinh'] ?: date('Y-m-d');
                $dt = new DateTime($ngay_ps_str);
                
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
                    'so_chung_tu' => $r['so_chung_tu'],
                    'ngay_ps' => $ngay_ps_str,
                    'han_tt_obj' => $dt,
                    'tien_no' => $p_no,
                    'con_no' => $p_no
                ];
            }

            $sql_co = "SELECT SUM(ps_co) AS tong_ps_co FROM so_chi_tiet_cong_no WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(?) USING utf8mb4) COLLATE utf8mb4_unicode_ci";
            $stmt_co = $pdo->prepare($sql_co);
            $stmt_co->execute([$ma_kh]);
            $tong_ps_co = (float)($stmt_co->fetchColumn() ?: 0);

            $co_remains = $tong_ps_co;
            foreach ($invoices as &$inv) {
                if ($co_remains <= 0) break;
                if ($co_remains >= $inv['con_no']) {
                    $co_remains -= $inv['con_no'];
                    $inv['con_no'] = 0;
                } else {
                    $inv['con_no'] -= $co_remains;
                    $co_remains = 0;
                }
            }
            unset($inv);

            $tong_no_qua_han = 0;
            $so_don_qua_han = 0;
            $tong_du_no_thuc_te = 0;

            foreach ($invoices as $inv) {
                if ($inv['con_no'] > 1000) {
                    $tong_du_no_thuc_te += $inv['con_no'];
                    if ($inv['han_tt_obj'] < $today) {
                        $tong_no_qua_han += $inv['con_no'];
                        $so_don_qua_han++;
                    }
                }
            }

            $kh['tong_du_no_hien_tai'] = round($tong_du_no_thuc_te, 2);
            $kh['tong_no_qua_han'] = round($tong_no_qua_han, 2);
            $kh['so_don_qua_han'] = $so_don_qua_han;
        }
        unset($kh);

        echo json_encode($customers, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 3. ENDPOINT AJAX TẢI SẢN PHẨM & LÔ BÃI
// ==========================================
if (isset($_GET['get_products_by_kh'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_kh = trim($_GET['get_products_by_kh']);
    try {
        $sql_quoted = "SELECT tp.ma_hang AS ma_hang, tp.ten_hang AS ten_hang, COALESCE(tp.trong_luong, 0) AS trong_luong, COALESCE(tp.don_vi_tinh, 'kg') AS don_vi_tinh,
                            kh_sp.ma_sp AS ma_sp_goc, 1 AS is_quoted, 
                            COALESCE(kh_sp.gia_ban_cu, 0) AS gia_ban_cu, 
                            COALESCE(kh_sp.gia_bao_bi_cu, 0) AS gia_bao_bi_cu, 
                            COALESCE(kh_sp.gia_van_chuyen_cu, 0) AS phi_van_chuyen, 
                            COALESCE(kh_sp.chi_phi_khac, 0) AS phi_cot_loi, 
                            COALESCE(kh_sp.hoa_hong, 0) AS phi_hoa_hong
                       FROM khach_hang_san_pham kh_sp
                       JOIN danh_muc_thanh_pham tp ON 
                            CONVERT(TRIM(tp.ma_hang) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(kh_sp.ma_sp) USING utf8mb4) COLLATE utf8mb4_unicode_ci
                            OR CONVERT(TRIM(tp.ma_hang) USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE CONCAT('%', CONVERT(TRIM(kh_sp.ma_sp) USING utf8mb4) COLLATE utf8mb4_unicode_ci, '%')
                       WHERE CONVERT(TRIM(kh_sp.ma_kh) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(?) USING utf8mb4) COLLATE utf8mb4_unicode_ci";
        $stmt_q = $pdo->prepare($sql_quoted);
        $stmt_q->execute([$ma_kh]);
        $quoted_list = $stmt_q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        
        foreach ($quoted_list as &$item) {
            $item['phi_bao_bi'] = round((float)$item['gia_bao_bi_cu'], 2);
            $item['don_gia_co_ban'] = round((float)$item['gia_ban_cu'], 2);
        }
        unset($item);

        $sql_all = "SELECT DISTINCT tp.ma_hang AS ma_hang, tp.ten_hang, COALESCE(tp.trong_luong, 0) AS trong_luong, COALESCE(tp.don_vi_tinh, 'kg') AS don_vi_tinh, tp.ma_hang AS ma_sp_goc, 0 as is_quoted,
                            0.00 as don_gia_co_ban, 0.00 as phi_van_chuyen, 0.00 as phi_bao_bi, 0.00 as phi_cot_loi, 0.00 as phi_hoa_hong
                    FROM danh_muc_thanh_pham tp";
        $all_products = $pdo->query($sql_all)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        
        $final_list = array_merge($quoted_list, $all_products);
        $unique_list = [];
        $seen_codes = [];
        foreach ($final_list as $item) {
            $code = trim($item['ma_hang'] ?? '');
            if ($code !== '' && !in_array($code, $seen_codes)) {
                $seen_codes[] = $code;
                $unique_list[] = $item;
            }
        }
        echo json_encode($unique_list, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (isset($_GET['get_batches'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_sp_param = trim($_GET['get_batches']); 
    try {
        $sql = "SELECT ct.ma_sp, d.ten_hang, ct.ma_lo, ct.so_kien, d.don_vi_tinh, COALESCE(d.trong_luong, 0) AS trong_luong
                FROM kho_thanh_pham_chi_tiet ct
                LEFT JOIN danh_muc_thanh_pham d ON CONVERT(TRIM(ct.ma_sp) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(d.ma_hang) USING utf8mb4) COLLATE utf8mb4_unicode_ci
                WHERE CONVERT(TRIM(ct.ma_sp) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(?) USING utf8mb4) COLLATE utf8mb4_unicode_ci
                  AND ct.so_kien > 0
                ORDER BY ct.ma_lo ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ma_sp_param]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode([]);
    }
    exit;
}

// ==========================================
// ENDPOINT AJAX: LẤY SỐ LỚN NHẤT TRONG DATA ĐỂ TĂNG DẦN CHUẨN XÁC
// ==========================================
if (isset($_GET['generate_new_codes'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $year_prefix = "BH" . date('y'); // Ví dụ: BH26
    
    $max_phieu_num = 0;
    try {
        $stmt_all_p = $pdo->prepare("SELECT ma_phieu FROM nhat_ky_xuat_kho WHERE ma_phieu LIKE ?");
        $stmt_all_p->execute([$year_prefix . '%']);
        $all_phieu = $stmt_all_p->fetchAll(PDO::FETCH_COLUMN) ?: [];
        
        foreach ($all_phieu as $p) {
            $suffix = substr(trim($p), strlen($year_prefix));
            if (is_numeric($suffix)) {
                $num = (int)$suffix;
                if ($num > $max_phieu_num) {
                    $max_phieu_num = $num;
                }
            }
        }
    } catch (Exception $e) {}
    
    $next_phieu_num = $max_phieu_num + 1;
    $ma_phieu_moi = $year_prefix . str_pad($next_phieu_num, 5, '0', STR_PAD_LEFT); 

    $ky_hieu_hd_mac_dinh = "1C" . date('y') . "TAM";
    $max_hd_num = 0;

    try {
        $stmt_max_hd1 = $pdo->query("SELECT MAX(CAST(TRIM(so_hoa_don) AS UNSIGNED)) FROM nhat_ky_xuat_kho WHERE so_hoa_don IS NOT NULL AND TRIM(so_hoa_don) != '' AND TRIM(so_hoa_don) REGEXP '^[0-9]+$'");
        $max_hd1 = (int)$stmt_max_hd1->fetchColumn();
        if ($max_hd1 > $max_hd_num) {
            $max_hd_num = $max_hd1;
        }
    } catch (Exception $e) {}

    try {
        $stmt_max_hd2 = $pdo->query("SELECT MAX(CAST(TRIM(so_hoa_don) AS UNSIGNED)) FROM so_nhat_ky_ngan_hang WHERE so_hoa_don IS NOT NULL AND TRIM(so_hoa_don) != '' AND TRIM(so_hoa_don) REGEXP '^[0-9]+$'");
        $max_hd2 = (int)$stmt_max_hd2->fetchColumn();
        if ($max_hd2 > $max_hd_num) {
            $max_hd_num = $max_hd2;
        }
    } catch (Exception $e) {}

    $next_hd_num = $max_hd_num + 1;
    $so_hoa_don_mac_dinh = str_pad($next_hd_num, 8, '0', STR_PAD_LEFT);

    echo json_encode([
        'ma_phieu' => $ma_phieu_moi,
        'ky_hieu_hd' => $ky_hieu_hd_mac_dinh,
        'so_hoa_don' => $so_hoa_don_mac_dinh
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ==========================================
// 4B. ENDPOINT AJAX: XÓA PHIẾU BÁN HÀNG
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_delete'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();
        $ma_phieu = trim($_POST['ma_phieu'] ?? '');
        if (empty($ma_phieu)) throw new Exception("Không tìm thấy mã phiếu cần xóa!");

        $pdo->prepare("DELETE FROM nhat_ky_xuat_kho WHERE ma_phieu = ? OR so_chung_tu = ?")->execute([$ma_phieu, $ma_phieu]);
        $pdo->prepare("DELETE FROM nhat_ky_gia_xuat_ban WHERE ma_phieu = ?")->execute([$ma_phieu]);
        $pdo->prepare("DELETE FROM so_chi_tiet_cong_no WHERE so_chung_tu = ?")->execute([$ma_phieu]);
        
        $stmt_m_id = $pdo->prepare("SELECT id FROM so_nhat_ky_ngan_hang WHERE so_chung_tu = ? OR ma_sp = ?");
        $stmt_m_id->execute([$ma_phieu, $ma_phieu]);
        $m_ids = $stmt_m_id->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($m_ids)) {
            $in_clause = implode(',', array_fill(0, count($m_ids), '?'));
            $pdo->prepare("DELETE FROM so_nhat_ky_ngan_hang_chi_tiet WHERE chung_tu_id IN ($in_clause)")->execute($m_ids);
            $pdo->prepare("DELETE FROM so_nhat_ky_ngan_hang WHERE id IN ($in_clause)")->execute($m_ids);
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Đã xóa thành công phiếu bán hàng [$ma_phieu]!"], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 4. LƯU LỆNH ĐIỀU XUẤT XUẤT KHO & GHI SỔ CÔNG NỢ (TẠO MỚI HOẶC CẬP NHẬT)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['action_export']) || isset($_POST['action_edit']))) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();
        
        $is_edit = isset($_POST['action_edit']);
        
        // LẤY TRỰC TIẾP GIÁ TRỊ TỪ Ô TEXTBOX 'so_chung_tu' LÀM MA_PHIEU DUY NHẤT
        $so_chung_tu = trim($_POST['so_chung_tu'] ?? '');
        if (empty($so_chung_tu)) throw new Exception("Vui lòng nhập số chứng từ / mã phiếu!");
        $ma_phieu = $so_chung_tu;

        $trang_thai_luu = isset($_POST['trang_thai']) ? (int)$_POST['trang_thai'] : 1; 

        $ma_kh_hidden    = trim($_POST['ma_kh_hidden'] ?? '');
        $ngay_hach_toan = trim($_POST['ngay_hach_toan'] ?? date('Y-m-d'));
        $ngay_chung_tu   = trim($_POST['ngay_chung_tu'] ?? date('Y-m-d'));
        
        $nguoi_lap_phieu = trim($_POST['nguoi_lap_phieu'] ?? $user_name);
        $nvbh            = trim($_POST['nvbh'] ?? '');
        $tk_no_chung     = trim($_POST['tk_no'] ?? '131');
        $tk_co_chung     = trim($_POST['tk_co'] ?? '5111');

        $lap_kem_hd = isset($_POST['lap_kem_hd']) ? 1 : 0;
        $mau_so_hd  = $lap_kem_hd ? trim($_POST['mau_so_hd'] ?? '') : '';
        $ky_hieu_hd = $lap_kem_hd ? trim($_POST['ky_hieu_hd'] ?? '1C' . date('y') . 'TAM') : '';
        $so_hoa_don = $lap_kem_hd ? trim($_POST['so_hoa_don'] ?? '') : '';
        $ngay_hoa_don = $lap_kem_hd ? trim($_POST['ngay_hoa_don'] ?? date('Y-m-d')) : null;
        
        $so_ct_goc_kem_theo = trim($_POST['so_ct_goc_kem_theo'] ?? '2');

        if ($lap_kem_hd && !empty($so_hoa_don) && is_numeric($so_hoa_don)) {
            $so_hoa_don = str_pad($so_hoa_don, 8, '0', STR_PAD_LEFT);
        }

        $khach_hang_ten = trim($_POST['khach_hang_ten_input'] ?? $_POST['khach_hang_ten'] ?? $_POST['khach_hang'] ?? '');
        $dia_chi_giao   = trim($_POST['dia_chi'] ?? '');
        $ly_do_thu_chi  = trim($_POST['ly_do_thu_chi'] ?? ($is_edit ? 'Cập nhật xuất kho bán hàng thương mại' : 'Xuất kho bán hàng thương mại theo hợp đồng'));

        $ly_do_xuat_phieu = trim($_POST['ly_do_xuat_phieu'] ?? $ly_do_thu_chi);

        if (!empty($ma_kh_hidden)) {
            $stmt_find_kh = $pdo->prepare("SELECT ma_kh, ten_khach_hang FROM danh_muc_khach_hang WHERE ma_kh = ? AND is_khach_hang = 1 LIMIT 1");
            $stmt_find_kh->execute([$ma_kh_hidden]);
            $kh_info = $stmt_find_kh->fetch(PDO::FETCH_ASSOC);
            if ($kh_info) {
                $ma_kh_hidden = $kh_info['ma_kh'];
                if (empty($khach_hang_ten)) {
                    $khach_hang_ten = $kh_info['ten_khach_hang'];
                }
            }
        } else if (!empty($khach_hang_ten)) {
            $stmt_find_kh = $pdo->prepare("SELECT ma_kh, ten_khach_hang FROM danh_muc_khach_hang WHERE (ten_khach_hang = ? OR ma_kh = ?) AND is_khach_hang = 1 LIMIT 1");
            $stmt_find_kh->execute([$khach_hang_ten, $khach_hang_ten]);
            $kh_info = $stmt_find_kh->fetch(PDO::FETCH_ASSOC);
            if ($kh_info) {
                $ma_kh_hidden = $kh_info['ma_kh'];
            } else {
                $ma_kh_hidden = 'KH_RETAIL';
            }
        }

        if (empty($ma_kh_hidden)) throw new Exception("Vui lòng chọn đối tác khách hàng!");
        
        if (empty($_POST['items']) || !is_array($_POST['items'])) throw new Exception("Vui lòng nhập ít nhất một dòng sản phẩm!");

        $has_valid_item = false;
        foreach ($_POST['items'] as $row) {
            if (!empty(trim($row['ma_hang'] ?? ''))) {
                $has_valid_item = true;
                break;
            }
        }
        if (!$has_valid_item) {
            throw new Exception("Danh sách sản phẩm chưa có mã hàng hợp lệ để xuất kho!");
        }

        // Xóa dữ liệu cũ theo mã phiếu (hoặc số chứng từ) nếu đang cập nhật
        $pdo->prepare("DELETE FROM nhat_ky_xuat_kho WHERE ma_phieu = ? OR so_chung_tu = ?")->execute([$ma_phieu, $ma_phieu]);
        $pdo->prepare("DELETE FROM nhat_ky_gia_xuat_ban WHERE ma_phieu = ?")->execute([$ma_phieu]);
        $pdo->prepare("DELETE FROM so_chi_tiet_cong_no WHERE so_chung_tu = ?")->execute([$ma_phieu]);
        
        $stmt_m_id = $pdo->prepare("SELECT id FROM so_nhat_ky_ngan_hang WHERE so_chung_tu = ? OR ma_sp = ?");
        $stmt_m_id->execute([$ma_phieu, $ma_phieu]);
        $m_ids = $stmt_m_id->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($m_ids)) {
            $in_clause = implode(',', array_fill(0, count($m_ids), '?'));
            $pdo->prepare("DELETE FROM so_nhat_ky_ngan_hang_chi_tiet WHERE chung_tu_id IN ($in_clause)")->execute($m_ids);
            $pdo->prepare("DELETE FROM so_nhat_ky_ngan_hang WHERE id IN ($in_clause)")->execute($m_ids);
        }

        $tong_tien_hang_chua_vat = 0;
        $tong_tien_thue_vat_phieu = 0;
        $details_log = []; 
        $first_ma_sp = ''; 

        foreach ($_POST['items'] as $index => $row) {
            $ma_hang = trim($row['ma_hang'] ?? '');
            $ten_hang_custom = trim($row['ten_hang_custom'] ?? '');
            $ma_lo = trim($row['ma_lo'] ?? '');
            $so_luong_kien = (float)($row['so_luong'] ?? 0);
            $don_gia = (float)($row['don_gia'] ?? 0); 
            $vat_rate_dong = isset($row['vat_rate']) ? (float)$row['vat_rate'] : 10;
            
            $tem_lot_nsx = trim($row['tem_lot_nsx'] ?? '');
            $lot_nsx_thuc = trim($row['lot_nsx_thuc'] ?? '');
            $ghi_chu_dong = trim($row['ghi_chu_dong'] ?? '');
            
            $ly_do_xuat_dong = !empty(trim($row['ly_do_xuat'] ?? '')) ? trim($row['ly_do_xuat']) : $ly_do_xuat_phieu;
            
            $nv_giao_hang = trim($row['nv_giao_hang'] ?? '');
            $coa_status   = trim($row['coa_status'] ?? '');
            $s_and_v        = trim($row['s_and_v'] ?? '');
            $ph_val        = trim($row['ph'] ?? '');
            $tk_no_dong   = trim($row['tk_no'] ?? $tk_no_chung);
            $tk_co_dong   = trim($row['tk_co'] ?? $tk_co_chung);

            if (empty($ma_hang)) continue;

            if (empty($first_ma_sp)) $first_ma_sp = $ma_hang;

            $tong_kg_xuat = isset($row['khoi_luong_kg']) ? (float)$row['khoi_luong_kg'] : 0;
            
            if ($tong_kg_xuat <= 0) {
                $stmt = $pdo->prepare("SELECT COALESCE(d.trong_luong, 0) AS trong_luong, d.ten_hang 
                                       FROM danh_muc_thanh_pham d 
                                       WHERE CONVERT(TRIM(d.ma_hang) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(?) USING utf8mb4) COLLATE utf8mb4_unicode_ci");
                $stmt->execute([$ma_hang]);
                $item_tp = $stmt->fetch();
                $trong_luong_dv = (float)($item_tp['trong_luong'] ?? 0);
                $tong_kg_xuat = round($so_luong_kien * $trong_luong_dv, 2);
            }

            $ten_sp_final = !empty($ten_hang_custom) ? $ten_hang_custom : 'Keo AMIBOND';

            $chi_phi_vc    = (float)($row['chi_phi_vc'] ?? 0);
            $chi_phi_bb    = (float)($row['chi_phi_bb'] ?? 0);
            $chi_phi_cl    = (float)($row['chi_phi_cl'] ?? 0);
            $chi_phi_hh    = (float)($row['chi_phi_hh'] ?? 0);
            
            $tong_tien_dong = isset($row['thanh_tien']) ? (float)$row['thanh_tien'] : round($tong_kg_xuat * $don_gia, 2);
            $tien_thue_vat_dong = isset($row['tien_thue_vat']) ? (float)$row['tien_thue_vat'] : round($tong_tien_dong * ($vat_rate_dong / 100), 2);
            $tong_tien_co_vat_dong = $tong_tien_dong + $tien_thue_vat_dong;

            $tong_tien_hang_chua_vat += $tong_tien_dong;
            $tong_tien_thue_vat_phieu += $tien_thue_vat_dong;

            $details_log[] = [
                'ma_sp' => $ma_hang, 
                'dien_giai' => "Xuất bán mã hàng " . $ma_hang . " - Lô " . $ma_lo . " (SL: " . $so_luong_kien . " Kiện = " . $tong_kg_xuat . " KG)",
                'so_tien' => $tong_tien_dong,
                'tk_no' => $tk_no_dong,
                'tk_co' => $tk_co_dong
            ];

            $sql_log = "INSERT INTO nhat_ky_xuat_kho (ma_phieu, so_chung_tu, khach_hang, dia_chi, ma_sp, ten_sp, ma_lo, so_kien, khoi_luong_kg, don_gia, thanh_tien, vat_percent, tien_thue_vat, tong_tien_co_vat, ngay_xuat, trang_thai, tong_tien_phieu, so_hoa_don, nguoi_lap, nvbh, tem_lot_nsx, lot_nsx_thuc, ghi_chu, ly_do_xuat, kem_theo, nv_giao_hang, coa, s_v, ph, tk_no, tk_co) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $pdo->prepare($sql_log)->execute([
                $ma_phieu, $so_chung_tu, $khach_hang_ten, $dia_chi_giao, 
                $ma_hang, $ten_sp_final, $ma_lo, $so_luong_kien, $tong_kg_xuat,
                $don_gia, $tong_tien_dong, $vat_rate_dong, $tien_thue_vat_dong, $tong_tien_co_vat_dong, $ngay_chung_tu, $trang_thai_luu, $tong_tien_dong, $so_hoa_don,
                $nguoi_lap_phieu, $nvbh, $tem_lot_nsx, $lot_nsx_thuc, $ghi_chu_dong, $ly_do_xuat_dong, $so_ct_goc_kem_theo, $nv_giao_hang, $coa_status, $s_and_v, $ph_val, $tk_no_dong, $tk_co_dong
            ]);

            $sql_gia_log = "INSERT INTO nhat_ky_gia_xuat_ban (ma_phieu, ngay_xuat, ma_kh, ma_sp, ten_khach_hang, ma_sp_goc, ma_thanh_pham, ma_lo, khoi_luong_kg, so_luong_xuat, don_gia_ban, chi_phi_van_chuyen, chi_phi_bao_bi, hoa_hong, chi_phi_khac, trang_thai) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)";
            $pdo->prepare($sql_gia_log)->execute([
                $ma_phieu, $ngay_hach_toan, $ma_kh_hidden, $ma_hang, $khach_hang_ten, $ma_hang, $ma_hang, $ma_lo, 
                $tong_kg_xuat, $tong_kg_xuat, $don_gia, $chi_phi_vc, $chi_phi_bb, $chi_phi_hh, $chi_phi_cl
            ]);
        }

        $tong_tien_toan_phieu_sau_thue = $tong_tien_hang_chua_vat + $tong_tien_thue_vat_phieu;

        if ($trang_thai_luu === 1) {
            $sql_misa_master = "INSERT INTO so_nhat_ky_ngan_hang (ngay_hach_toan, ngay_chung_tu, so_chung_tu, tk_ngan_hang, loai_chung_tu, ma_kh, ma_sp, ten_doi_tuong, ly_do_thu_chi, tong_tien, vat_percent, tien_thue_vat, tong_tien_sau_thue, trang_thai, mau_so_hd, ky_hieu_hd, so_hoa_don, ngay_hoa_don) 
                                VALUES (?, ?, ?, ?, 'BAN_HANG', ?, ?, ?, ?, ?, 10, ?, ?, 0, ?, ?, ?, ?)";
            $stmt_misa_m = $pdo->prepare($sql_misa_master);
            $stmt_misa_m->execute([
                $ngay_hach_toan, $ngay_chung_tu, $so_chung_tu, $tk_no_chung, $ma_kh_hidden, 
                $first_ma_sp, $khach_hang_ten, $ly_do_thu_chi, $tong_tien_hang_chua_vat, 
                $tong_tien_thue_vat_phieu, $tong_tien_toan_phieu_sau_thue, $mau_so_hd, $ky_hieu_hd, $so_hoa_don, $ngay_hoa_don
            ]);
            $master_id = $pdo->lastInsertId();

            $sql_misa_detail = "INSERT INTO so_nhat_ky_ngan_hang_chi_tiet (chung_tu_id, dien_giai, ma_sp, tk_no, tk_co, so_tien, khoan_muc_cp) 
                                VALUES (?, ?, ?, ?, ?, ?, 'Doanh thu bán hàng thương mại')";
            $stmt_misa_d = $pdo->prepare($sql_misa_detail);
            foreach ($details_log as $detail) {
                $stmt_misa_d->execute([$master_id, $detail['dien_giai'], $detail['ma_sp'], $detail['tk_no'], $detail['tk_co'], $detail['so_tien']]);
            }

            if ($tong_tien_thue_vat_phieu > 0) {
                $stmt_misa_d->execute([$master_id, "Thuế GTGT đầu ra - " . $so_chung_tu, $first_ma_sp, $tk_no_chung, '33311', $tong_tien_thue_vat_phieu]);
            }

            $sql_cong_no = "INSERT INTO so_chi_tiet_cong_no (so_chung_tu, ngay_hach_toan, ngay_chung_tu, ma_doi_tuong, ten_doi_tuong, loai_doi_tuong, dien_giai, tk_cong_no, ps_no, ps_co, so_hoa_don, ngay_hoa_don)
                            VALUES (?, ?, ?, ?, ?, 'KH', ?, ?, ?, 0, ?, ?)";
            $stmt_cn = $pdo->prepare($sql_cong_no);
            $stmt_cn->execute([
                $so_chung_tu, $ngay_hach_toan, $ngay_chung_tu, $ma_kh_hidden, $khach_hang_ten,
                ($is_edit ? "Cập nhật công nợ xuất bán hàng theo chứng từ " : "Ghi nhận công nợ xuất bán hàng theo chứng từ ") . $so_chung_tu . " (Đã bao gồm VAT)",
                $tk_no_chung, $tong_tien_toan_phieu_sau_thue, $so_hoa_don, $ngay_hoa_don
            ]);
        }

        $pdo->commit();
        $msg_str = $is_edit 
            ? "Cập nhật chứng từ [".$so_chung_tu."] thành công!" 
            : ($trang_thai_luu === 1 ? "Lập lệnh xuất kho & ghi nhận công nợ SAU THUẾ [".number_format($tong_tien_toan_phieu_sau_thue)." VNĐ] - Số CT: [".$so_chung_tu."]." : "Đã cất (Lưu chờ xuất kho) thành công chứng từ [".$so_chung_tu."].");
            
        echo json_encode(['status' => 'success', 'msg' => $msg_str, 'ma_phieu' => $ma_phieu], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 5. TRUY VẤN DỮ LIỆU BẢNG MASTER GRID BAN ĐẦU
// ==========================================
$from_date = $_GET['from_date'] ?? date('Y-m-01');
$to_date   = $_GET['to_date'] ?? date('Y-m-d');

$where = ["1=1"];
$params = [];
if ($from_date) { $where[] = "nk.ngay_xuat >= ?"; $params[] = $from_date; }
if ($to_date)   { $where[] = "nk.ngay_xuat <= ?"; $params[] = $to_date; }
$where_clause = implode(" AND ", $where);

$sql_kpi = "SELECT COUNT(DISTINCT nk.ma_phieu) as tong_so_phieu, SUM(nk.khoi_luong_kg) as tong_kg_xuat,SUM(nk.tien_thue_vat) as tong_tien_thue, SUM(nk.thanh_tien) as tong_doanh_thu, SUM(COALESCE(nk.tong_tien_co_vat, nk.tong_tien_phieu)) as tong_doanh_thu_sau_thue FROM nhat_ky_xuat_kho nk WHERE $where_clause";
$stmt_kpi = $pdo->prepare($sql_kpi); $stmt_kpi->execute($params); $kpi_data = $stmt_kpi->fetch(PDO::FETCH_ASSOC);

$sql_list = "SELECT nk.ma_phieu, nk.so_chung_tu, nk.ngay_xuat, nk.khach_hang, nk.dia_chi, nk.so_hoa_don, nk.nguoi_lap, nk.nvbh, nk.kem_theo, nk.trang_thai,
                GROUP_CONCAT(DISTINCT nk.nv_giao_hang SEPARATOR ', ') as nv_giao_hang_list,
                GROUP_CONCAT(DISTINCT nk.coa SEPARATOR ', ') as coa_list,
                GROUP_CONCAT(DISTINCT nk.s_v SEPARATOR ', ') as sv_list,
                GROUP_CONCAT(DISTINCT nk.ph SEPARATOR ', ') as ph_list,
                GROUP_CONCAT(DISTINCT nk.ghi_chu SEPARATOR ' | ') as ghi_chu_list,
                GROUP_CONCAT(DISTINCT nk.ly_do_xuat SEPARATOR ' | ') as ly_do_xuat_list,
                SUM(nk.so_kien) as tong_so_kien, SUM(nk.khoi_luong_kg) as tong_kg_phieu,
                SUM(nk.thanh_tien) as tong_giatri_truoc_thue, SUM(COALESCE(nk.tien_thue_vat, 0)) as tong_tien_thue_phieu,
                SUM(COALESCE(nk.tong_tien_co_vat, nk.thanh_tien)) as tong_giatri_sau_thue,
                GROUP_CONCAT(DISTINCT nk.ma_sp SEPARATOR ', ') as danh_sach_ma_sp,
                GROUP_CONCAT(DISTINCT nk.ma_lo SEPARATOR ', ') as danh_sach_ma_lo,
                COALESCE(nk.so_chung_tu, nk.ma_phieu) AS so_chung_tu_thuc_te
            FROM nhat_ky_xuat_kho nk WHERE $where_clause
            GROUP BY nk.ma_phieu, nk.so_chung_tu, nk.ngay_xuat, nk.khach_hang, nk.dia_chi, nk.so_hoa_don, nk.nguoi_lap, nk.nvbh, nk.kem_theo, nk.trang_thai
            ORDER BY nk.ngay_xuat DESC, nk.ma_phieu DESC";
$stmt_list = $pdo->prepare($sql_list); $stmt_list->execute($params); $list_phieu = $stmt_list->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Quản Lý Bán Hàng & Xuất Kho Thương Mại Chuẩn MISA</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Segoe+UI:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    
    <style>
        :root { --ami-navy: #1e293b; --ami-blue: #2563eb; }
        body { background: #f8fafc; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .main-content { margin-left: 260px; padding: 15px; }
        .card-kpi { border: none; border-radius: 8px; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.04); }
        
        .misa-toolbar-grid { background: #e2e8f0; padding: 6px 12px; border: 1px solid #cbd5e1; border-radius: 6px 6px 0 0; display: flex; gap: 8px; align-items: center; }
        .btn-misa-grid { background: #fff; border: 1px solid #94a3b8; padding: 4px 12px; font-weight: 700; font-size: 12px; border-radius: 4px; cursor: pointer; }
        .btn-misa-grid:hover { background: #e0e7ff; border-color: #6366f1; color: #4338ca; }

        .table-custom th { background: #f1f5f9; color: #475569; font-size: 11px; font-weight: 800; text-transform: uppercase; border-bottom: 2px solid #e2e8f0; white-space: nowrap; }
        .table-custom td { vertical-align: middle; font-size: 12px; white-space: nowrap; }
        .table-custom tr.selected-row { background-color: #fef08a !important; }
        .table-custom tbody tr { cursor: pointer; }
        
        .column-search-input { width: 100%; min-width: 60px; padding: 2px 4px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none; }
        .column-search-input:focus { border-color: #2563eb; }
        div.dataTables_wrapper div.dataTables_filter { display: none; }

        .detail-pane-header { background: #1e293b; color: #fff; padding: 6px 12px; font-weight: 700; font-size: 12px; border-radius: 6px 6px 0 0; }
        .detail-pane-body { background: #fff; border: 1px solid #cbd5e1; border-top: none; max-height: 220px; overflow-y: auto; border-radius: 0 0 6px 6px; }

        /* MISA POPUP STYLING CHUẨN */
        .misa-window { border: 1px solid #003366; background: #c2d9f3; box-shadow: 0 4px 10px rgba(0,0,0,0.15); border-radius: 3px; overflow: hidden; }
        .misa-titlebar { background: linear-gradient(to bottom, #2b5895, #123362); color: #fff; padding: 3px 8px; font-weight: bold; font-size: 12px; display: flex; justify-content: space-between; }
        
        .misa-toolbar { background: linear-gradient(to bottom, #f2f7fe, #d8e5f6); border-bottom: 1px solid #99bbe8; padding: 3px 6px; display: flex; gap: 2px; flex-wrap: wrap; align-items: center; }
        .misa-btn { background: transparent; border: 1px solid transparent; padding: 2px 7px; border-radius: 2px; cursor: pointer; font-size: 11px; display: flex; flex-direction: column; align-items: center; color: #000; text-decoration: none; }
        .misa-btn:hover:not(:disabled) { background: #ffe8a6; border-color: #e6a100; }
        .misa-btn i { font-size: 14px; margin-bottom: 2px; color: #004080; }
        .misa-btn-sep { width: 1px; background: #a0b8d7; margin: 2px 4px; height: 28px; }

        .misa-btn:disabled, .misa-btn[disabled] { opacity: 0.45; cursor: not-allowed !important; background: transparent !important; border-color: transparent !important; color: #64748b !important; }
        .misa-btn:disabled i, .misa-btn[disabled] i { color: #64748b !important; }

        .misa-form-header { padding: 6px 10px; background: #eef4fb; border-bottom: 1px solid #b5cde8; }
        .misa-doc-type-bar { display: flex; align-items: center; gap: 12px; margin-bottom: 6px; font-weight: 600; font-size: 12px; }
        
        .misa-box { border: 1px solid #a3bad9; background: #fff; padding: 6px; border-radius: 3px; position: relative; }
        .misa-box-title { position: absolute; top: -8px; left: 8px; background: #fff; padding: 0 4px; font-size: 10.5px; font-weight: bold; color: #003366; }
        
        .misa-field { display: flex; align-items: center; margin-bottom: 3px; }
        .misa-field label { width: 95px; font-size: 11px; color: #000; flex-shrink: 0; }
        .misa-input { border: 1px solid #99bbe8; height: 21px; padding: 1px 4px; font-size: 11.5px; width: 100%; box-sizing: border-box; background: #fff; }
        .misa-input:focus { border-color: #000; outline: none; background: #ffffd9; }
        .misa-input[readonly] { background: #f0f0f0; }

        /* MISA SUB TABS */
        .misa-sub-tabs { display: flex; background: #c2d9f3; border-bottom: 1px solid #99bbe8; padding-left: 2px; margin-bottom: 4px; }
        .misa-sub-tab { padding: 2px 10px; border: 1px solid #99bbe8; border-bottom: none; background: #dceafb; cursor: pointer; border-top-left-radius: 3px; border-top-right-radius: 3px; margin-right: 2px; font-weight: 600; font-size: 11px; color: #003366; }
        .misa-sub-tab.active { background: #fff; border-top: 2px solid #2563eb; color: #000; border-bottom: 1px solid #fff; }

        /* MISA MAIN TABS */
        .misa-tabs { display: flex; background: #c2d9f3; border-bottom: 1px solid #99bbe8; padding-left: 6px; margin-top: 4px; }
        .misa-tab { padding: 3px 12px; border: 1px solid #99bbe8; border-bottom: none; background: #dceafb; cursor: pointer; border-top-left-radius: 3px; border-top-right-radius: 3px; margin-right: 2px; font-weight: 600; color: #003366; font-size: 11.5px; }
        .misa-tab.active { background: #fff; border-top: 2px solid #e68a00; color: #000; border-bottom: 1px solid #fff; }

        .grid-wrapper { background: #fff; border: 1px solid #99bbe8; max-height: 240px; min-height: 160px; overflow-y: auto; overflow-x: auto; position: relative; }
        .misa-table { width: 100%; border-collapse: collapse; min-width: 1950px; }
        .misa-table th { background: linear-gradient(to bottom, #f0f5fc, #d5e4f7); border: 1px solid #99bbe8; padding: 3px 5px; font-weight: bold; text-align: center; font-size: 11px; color: #00264d; white-space: nowrap; position: sticky; top: 0; z-index: 2; }
        .misa-table td { border: 1px solid #d0d0d0; padding: 1px 2px; vertical-align: middle; }
        .misa-table tr:hover { background: #eef6ff; }
        .misa-table tr.selected-grid-row { background: #fef3c7 !important; }
        
        .misa-grid-summary { background: #e6f2ff; border: 1px solid #99bbe8; border-top: 2px solid #005c99; display: flex; justify-content: space-between; padding: 3px 10px; font-weight: bold; font-size: 11.5px; }

        .misa-bottom-panel { background: #eef4fb; border-top: 1px solid #a3bad9; padding: 6px 12px; display: flex; justify-content: space-between; align-items: flex-end; }
        .total-val-box { font-size: 12px; font-weight: bold; text-align: right; }
        .total-grand { font-size: 14px; color: #cc0000 !important; }

        .search-results { position: absolute; top: 100%; left: 0; right: 0; z-index: 9999; background: #fff; border: 1px solid #005c99; max-height: 220px; overflow-y: auto; box-shadow: 0 4px 8px rgba(0,0,0,0.2); }
        .search-item { padding: 4px 8px; cursor: pointer; border-bottom: 1px solid #eee; font-size: 11.5px; }
        .search-item:hover { background: #3399ff; color: #fff; }
        .font-mono { font-family: 'Consolas', monospace; }
        .bg-credit-exceeded { background-color: #fef2f2 !important; border-color: #ef4444 !important; color: #dc2626 !important; }

        .misa-stamp-badge { position: absolute; right: 15px; top: 10px; border: 2px solid #dc2626; color: #dc2626; font-weight: 900; padding: 2px 8px; border-radius: 3px; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>
        <!-- HEADER TRANG -->
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <h4 class="fw-bold text-dark mb-0"><i class="fa-solid fa-cart-flatbed text-primary me-2"></i>QUẢN LÝ BÁN HÀNG & LỊCH SỬ XUẤT KHO</h4>
                <p class="text-muted small mb-0">Hệ thống chứng từ bán hàng chuẩn MISA - Nhấp đúp chuột vào đơn hàng để xem chi tiết chứng từ</p>
            </div>
            <div>
                <button onclick="moModalBanHangMoi()" class="btn btn-sm btn-success fw-bold px-3"><i class="fa-solid fa-plus me-1"></i> + Thêm phiếu mới (F2)</button>
            </div>
        </div>

        <!-- KPIs -->
        <div class="row g-2 mb-2">
            <div class="col-md-2">
                <div class="card card-kpi p-2 border-start border-4 border-primary">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Tổng số phiếu</div>
                    <div class="fs-6 fw-bold text-dark"><?= number_format($kpi_data['tong_so_phieu'] ?? 0) ?> <small class="text-muted">phiếu</small></div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card card-kpi p-2 border-start border-4 border-success">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Tổng sản lượng</div>
                    <div class="fs-6 fw-bold text-success"><?= number_format($kpi_data['tong_kg_xuat'] ?? 0, 2) ?> <small class="text-muted">KG</small></div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card card-kpi p-2 border-start border-4 border-info">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Doanh thu trước thuế</div>
                    <div class="fs-6 fw-bold text-primary"><?= number_format($kpi_data['tong_doanh_thu'] ?? 0) ?> <small class="text-muted">đ</small></div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card card-kpi p-2 border-start border-4 border-info">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Tổng tiền thuế</div>
                    <div class="fs-6 fw-bold text-primary"><?= number_format($kpi_data['tong_tien_thue'] ?? 0) ?> <small class="text-muted">đ</small></div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card card-kpi p-2 border-start border-4 border-warning">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Tổng thanh toán (+VAT)</div>
                    <div class="fs-6 fw-bold text-danger"><?= number_format($kpi_data['tong_doanh_thu_sau_thue'] ?? 0) ?> <small class="text-muted">đ</small></div>
                </div>
            </div>
        </div>

        <!-- BỘ LỌC THỜI GIAN -->
        <div class="bg-white p-2 border rounded mb-2">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Từ ngày xuất</label>
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?= htmlspecialchars($from_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Đến ngày xuất</label>
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?= htmlspecialchars($to_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-dark btn-sm w-100 fw-semibold"><i class="fa-solid fa-filter me-1"></i> Lọc dữ liệu</button>
                    <a href="sales_export.php" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-rotate-left"></i></a>
                </div>
            </form>
        </div>

        <!-- TOOLBAR MASTER -->
        <div class="misa-toolbar-grid">
            <button class="btn-misa-grid text-success" onclick="moModalBanHangMoi()" title="Thêm phiếu mới (F2)"><i class="fa-solid fa-plus me-1"></i> Thêm mới (F2)</button>
            <button class="btn-misa-grid text-warning" onclick="suaPhieuHienTai()"><i class="fa-solid fa-pen-to-square me-1"></i> Sửa nhanh</button>
            <button class="btn-misa-grid text-info" onclick="nhanBanPhieuHienTai()"><i class="fa-solid fa-copy me-1"></i> Nhân bản đơn</button>
            <button class="btn-misa-grid text-primary" onclick="moModalXemDonHangHienTai()"><i class="fa-solid fa-folder-open me-1"></i> Xem chứng từ (Đúp chuột)</button>
            <button class="btn-misa-grid text-dark" onclick="inPhieuHienTai()"><i class="fa-solid fa-print me-1"></i> In phiếu xuất</button>
            <button class="btn-misa-grid text-secondary" onclick="location.reload()"><i class="fa-solid fa-rotate me-1"></i> Nạp lại</button>
        </div>

        <!-- 1. MASTER GRID (Đã loại bỏ cột mã phiếu, chỉ hiển thị số chứng từ) -->
        <div class="card border border-top-0 rounded-0 rounded-bottom shadow-sm overflow-hidden mb-3">
            <div class="card-body p-2">
                <table class="table table-hover table-custom align-middle mb-0" id="tableXuatKho" style="width:100%;">
                    <thead>
                        <tr>
                            <th class="text-center">STT</th>
                            <th>Số Chứng Từ</th>
                            <th>Trạng Thái</th>
                            <th>Số Hóa Đơn</th>
                            <th>Ngày Xuất</th>
                            <th>Khách Hàng</th>
                            <th>Địa Chỉ Giao Hàng</th>
                            <th>Mã Sản Phẩm</th>
                            <th>Số Lô Bãi</th>
                            <th>Người Lập</th>
                            <th>NV Bán Hàng</th>
                            <th>NV Giao Hàng</th>
                            <th class="text-center">COA</th>
                            <th class="text-center">S & V</th>
                            <th class="text-center">PH</th>
                            <th class="text-center">Số Kiện</th>
                            <th class="text-end">Tổng KG</th>
                            <th class="text-end">Tiền Trước Thuế</th>
                            <th class="text-end">Thuế GTGT</th>
                            <th class="text-end">Tổng Thanh Toán</th>
                            <th>Lý Do Xuất</th>
                            <th>Ghi Chú</th>
                            <th class="text-center">Thao Tác</th>
                        </tr>
                        <tr class="bg-light filter-row">
                            <th></th>
                            <th><input type="text" class="column-search-input" placeholder="Số CT..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Trạng thái..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Số HĐ..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Ngày..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Khách..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Địa chỉ..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Mã SP..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Số lô..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Người lập..."></th>
                            <th><input type="text" class="column-search-input" placeholder="NVBH..."></th>
                            <th><input type="text" class="column-search-input" placeholder="NV Giao..."></th>
                            <th><input type="text" class="column-search-input text-center" placeholder="COA..."></th>
                            <th><input type="text" class="column-search-input text-center" placeholder="S&V..."></th>
                            <th><input type="text" class="column-search-input text-center" placeholder="PH..."></th>
                            <th><input type="text" class="column-search-input text-center" placeholder="Kiện..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="KG..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="Tiền..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="Thuế..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="Tổng..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Lý do xuất..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Ghi chú..."></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($list_phieu as $stt => $row): ?>
                            <tr data-ma-phieu="<?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?>">
                                <td class="text-center fw-bold text-muted"><?= $stt + 1 ?></td>
                                <td class="fw-bold text-danger font-mono"><?= htmlspecialchars($row['so_chung_tu_thuc_te'] ?: $row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <?php if ((int)$row['trang_thai'] === 1): ?>
                                        <span class="badge bg-success">Đã xuất kho & ghi nợ</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Chờ xuất kho</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($row['so_hoa_don'])): ?>
                                        <span class="text-success fw-semibold font-mono"><i class="fa-solid fa-receipt"></i> <?= htmlspecialchars($row['so_hoa_don'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">---</span>
                                    <?php endif; ?>
                                </td>
                                <td class="font-mono"><?= date('d/m/Y', strtotime($row['ngay_xuat'])) ?></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($row['khach_hang'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($row['dia_chi'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="badge bg-light text-dark border font-mono"><?= htmlspecialchars($row['danh_sach_ma_sp'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><span class="badge bg-light text-danger border font-mono">Lô: <?= htmlspecialchars($row['danh_sach_ma_lo'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td><?= htmlspecialchars($row['nguoi_lap'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($row['nvbh'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($row['nv_giao_hang_list'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center fw-bold"><?= htmlspecialchars($row['coa_list'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center fw-bold"><?= htmlspecialchars($row['sv_list'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center fw-bold text-success"><?= htmlspecialchars($row['ph_list'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center fw-bold font-mono"><?= number_format($row['tong_so_kien']) ?></td>
                                <td class="text-end fw-bold font-mono"><?= number_format($row['tong_kg_phieu'], 2) ?></td>
                                <td class="text-end fw-bold text-primary font-mono"><?= number_format($row['tong_giatri_truoc_thue']) ?> đ</td>
                                <td class="text-end font-mono text-muted"><?= number_format($row['tong_tien_thue_phieu']) ?> đ</td>
                                <td class="text-end fw-bold text-danger font-mono"><?= number_format($row['tong_giatri_sau_thue']) ?> đ</td>
                                <td><?= htmlspecialchars($row['ly_do_xuat_list'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($row['ghi_chu_list'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-outline-warning btn-sm rounded-circle p-1 px-2 shadow-sm me-1" onclick="editDetailModal('<?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?>')" title="Sửa nhanh chứng từ">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-info btn-sm rounded-circle p-1 px-2 shadow-sm me-1" onclick="nhanBanPhieu('<?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?>')" title="Nhân bản đơn hàng này">
                                        <i class="fa-solid fa-copy"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-primary btn-sm rounded-circle p-1 px-2 shadow-sm me-1" onclick="viewDetailModal('<?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?>')" title="Xem chứng từ">
                                        <i class="fa-solid fa-eye"></i>
                                    </button>
                                    <a href="print_export.php?ma_phieu=<?= urlencode($row['ma_phieu']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm rounded-circle p-1 px-2 shadow-sm" title="In phiếu">
                                        <i class="fa-solid fa-print"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 2. DETAIL GRID BÊN DƯỚI -->
        <div class="detail-pane-header d-flex justify-content-between align-items-center">
            <span><i class="fa-solid fa-list-check me-2 text-warning"></i>CHI TIẾT MẶT HÀNG PHIẾU ĐANG CHỌN: <strong id="lblActivePhieu" class="text-warning font-mono">---</strong></span>
            <small class="text-light">Hiển thị các dòng sản phẩm chi tiết của phiếu xuất kho đang chọn</small>
        </div>
        <div class="detail-pane-body p-2">
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle mb-0" style="font-size: 11.5px; white-space: nowrap;">
                    <thead class="table-dark text-center">
                        <tr>
                            <th style="width: 30px;">STT</th>
                            <th>Mã Sản Phẩm</th>
                            <th>Tên Sản Phẩm</th>
                            <th>TK Nợ</th>
                            <th>TK Có</th>
                            <th>Số Lô</th>
                            <th>COA</th>
                            <th>S & V</th>
                            <th>PH</th>
                            <th>Số Kiện</th>
                            <th>Tịnh (KG)</th>
                            <th>Đơn Giá</th>
                            <th>Thành Tiền</th>
                            <th>% Thuế</th>
                            <th>Tiền Thuế</th>
                            <th>Tổng Thanh Toán (+VAT)</th>
                            <th>Lý Do Xuất</th>
                            <th>Ghi Chú</th>
                            <th>Vận Hành Giao Hàng</th>
                        </tr>
                    </thead>
                    <tbody id="tblDetailGridBody">
                        <tr><td colspan="19" class="text-center text-muted py-3">Click chọn dòng đơn hàng phía trên để xem chi tiết</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- MODAL POPUP CHỨNG TỪ BÁN HÀNG MISA -->
    <div class="modal fade" id="modalMisaDocument" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-fullscreen p-2">
            <div class="modal-content border-0 bg-transparent">
                <div class="misa-window">
                    
                    <!-- TITLE BAR -->
                    <div class="misa-titlebar">
                        <span id="modalMisaTitle">Bán hàng hóa, dịch vụ trong nước chưa thu tiền - CÔNG TY TNHH AMIBOND</span>
                        <div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    </div>

                    <!-- ACTION TOOLBAR MODAL MISA -->
                    <div class="misa-toolbar">
                        <button type="button" class="misa-btn" onclick="navigationMove('prev')" title="Trước"><i class="fa-solid fa-arrow-left"></i>Trước</button>
                        <button type="button" class="misa-btn" onclick="navigationMove('next')" title="Sau"><i class="fa-solid fa-arrow-right"></i>Sau</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn" onclick="moModalBanHangMoi()" title="Thêm mới (F2)"><i class="fa-solid fa-file-circle-plus"></i>Thêm</button>
                        <button type="button" class="misa-btn" id="btnModalEdit" onclick="chuyenSangCheDoSua()"><i class="fa-solid fa-pen-to-square"></i>Sửa</button>
                        <button type="button" class="misa-btn" onclick="chuyenSangCheDoSua()"><i class="fa-solid fa-bolt"></i>Sửa nhanh</button>
                        
                        <!-- NÚT CẤT CHÍNH THỨC (Ghi sổ & Xuất kho) -->
                        <button type="button" class="misa-btn" id="btnModalSave" onclick="submitExport(1)" disabled><i class="fa-solid fa-floppy-disk text-primary"></i>Cất</button>

                        <!-- NÚT CẤT (Chờ xuất kho) -->
                        <button type="button" class="misa-btn" id="btnModalSaveDraft" onclick="submitExport(0)" disabled><i class="fa-solid fa-clock text-warning"></i>Cất (Chờ xuất kho)</button>

                        <!-- NÚT XÓA PHIẾU -->
                        <button type="button" class="misa-btn text-danger" id="btnModalDelete" onclick="xoaPhieuHienTai()"><i class="fa-solid fa-trash-can text-danger"></i>Xóa</button>

                        <button type="button" class="misa-btn" onclick="location.reload()"><i class="fa-solid fa-rotate-left"></i>Hoàn</button>
                        <button type="button" class="misa-btn"><i class="fa-solid fa-ban"></i>Bỏ ghi</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn" id="btnModalAddRow" onclick="addNewRow()"><i class="fa-solid fa-plus text-success"></i>Thêm dòng</button>
                        <div class="misa-btn-sep" id="sepModalAddRow"></div>
                        <button type="button" class="misa-btn"><i class="fa-solid fa-file-invoice"></i>Lập HĐ</button>
                        <button type="button" class="misa-btn"><i class="fa-solid fa-boxes-packing"></i>Lập phiếu xuất</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn" onclick="location.reload()"><i class="fa-solid fa-arrows-rotate"></i>Nạp</button>
                        <button type="button" class="misa-btn"><i class="fa-solid fa-screwdriver-wrench"></i>Tiện ích</button>
                        <button type="button" class="misa-btn"><i class="fa-solid fa-sliders"></i>Mẫu</button>
                        <button type="button" class="misa-btn" onclick="exportWordDoc()"><i class="fa-solid fa-print"></i>In</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn"><i class="fa-solid fa-paper-plane"></i>Gửi email, Zalo</button>
                        <button type="button" class="misa-btn"><i class="fa-circle-question fa-regular"></i>Giúp</button>
                        <button type="button" class="misa-btn" data-bs-dismiss="modal"><i class="fa-solid fa-power-off text-danger"></i>Đóng</button>
                    </div>

                    <form id="formExport">
                        <input type="hidden" name="action_export" value="1">
                        <input type="hidden" name="ma_kh_hidden" id="ma_kh_hidden">
                        <input type="hidden" name="khach_hang_ten" id="khach_hang_ten_hidden">

                        <!-- TOP FORM HEADER -->
                        <div class="misa-form-header position-relative">
                            
                            <div class="misa-stamp-badge"><i class="fa-solid fa-check-double me-1"></i>ĐÃ LẬP HÓA ĐƠN</div>

                            <div class="misa-doc-type-bar">
                                <span style="font-size: 15px; color: #003366; font-weight: bold;">Chứng từ bán hàng</span>
                                <div class="misa-field mb-0 ms-2" style="width: 180px;">
                                    <input type="text" class="misa-input" placeholder="Nhập số báo giá...">
                                </div>
                                <label class="ms-2 mb-0"><input type="radio" name="loai_bh" checked> 1. Bán hàng hóa, dịch vụ trong nước</label>
                                <label class="mb-0 ms-2"><input type="checkbox" name="kiem_xuat_kho" checked> Kiêm phiếu xuất kho</label>
                                <label class="mb-0 ms-2"><input type="checkbox" name="lap_kem_hd" id="chkLapKemHD" onchange="toggleLapKemHD(this.checked)"> Lập kèm hóa đơn</label>
                            </div>

                            <div class="d-flex align-items-center gap-3 mt-1">
                                <label class="mb-0"><input type="radio" name="payment_type" value="chua_thu" checked> Chưa thu tiền</label>
                                <label class="mb-0"><input type="radio" name="payment_type" value="thu_ngay"> Thu tiền ngay</label>
                                <select class="misa-input" style="width: 100px;" disabled><option>Tiền mặt</option></select>
                            </div>

                            <!-- SUB TABS MISA -->
                            <div class="misa-sub-tabs mt-2">
                                <div class="misa-sub-tab active" id="subTab1" onclick="switchHeaderTab(1)">Chứng từ ghi nợ</div>
                                <div class="misa-sub-tab" id="subTab2" onclick="switchHeaderTab(2)">Phiếu xuất</div>
                                <div class="misa-sub-tab d-none" id="subTab3" onclick="switchHeaderTab(3)">Hóa đơn</div>
                            </div>

                            <!-- TAB CONTENT 1: CHỨNG TỪ GHI NỢ -->
                            <div id="subTabContent1" class="sub-tab-panel">
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Thông tin chung</span>
                                            <div class="row g-1 mt-1">
                                                <div class="col-md-4">
                                                    <div class="misa-field position-relative">
                                                        <label style="width: 80px;">Mã KH <span class="text-danger">*</span></label>
                                                        <input type="text" id="kh_search" name="khach_hang" class="misa-input fw-bold text-primary font-mono" placeholder="Mã KH..." autocomplete="off">
                                                        <div id="kh_results" class="search-results d-none"></div>
                                                    </div>
                                                </div>
                                                <div class="col-md-8">
                                                    <div class="misa-field">
                                                        <label style="width: 60px;">Tên KH</label>
                                                        <input type="text" id="ten_khach_hang_display" name="khach_hang_ten_input" class="misa-input fw-bold" placeholder="Tên khách hàng đầy đủ..." oninput="syncCustomerNameToTabs(this.value)">
                                                    </div>
                                                </div>
                                                <div class="col-md-5">
                                                    <div class="misa-field">
                                                        <label style="width: 80px;">Mã số thuế</label>
                                                        <input type="text" id="ma_so_thue" class="misa-input" readonly>
                                                    </div>
                                                </div>
                                                <div class="col-md-7">
                                                    <div class="misa-field">
                                                        <label style="width:75px;">Người liên hệ</label>
                                                        <input type="text" id="nguoi_lien_he" class="misa-input">
                                                    </div>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field">
                                                        <label style="width: 80px;">Địa chỉ</label>
                                                        <input type="text" id="dia_chi" name="dia_chi" class="misa-input">
                                                    </div>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field">
                                                        <label style="width: 80px;">Diễn giải</label>
                                                        <input type="text" id="ly_do_thu_chi" name="ly_do_thu_chi" class="misa-input" value="Xuất kho bán hàng thương mại">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="misa-field">
                                                        <label style="width: 80px;">NV bán hàng</label>
                                                        <input type="text" name="nvbh" id="nvbh" class="misa-input">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="misa-field">
                                                        <label style="width:75px;"><input type="checkbox" checked disabled> Đã lập HĐ</label>
                                                        <span class="small text-muted me-1">Tham chiếu:</span>
                                                        <a href="#" class="text-primary fw-bold font-mono text-decoration-underline" style="font-size:11px;" id="ref_code_link">---</a>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-4">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Chứng từ</span>
                                            <div class="misa-field mt-1">
                                                <label style="width: 90px;">Ngày hạch toán</label>
                                                <input type="date" name="ngay_hach_toan" id="ngay_hach_toan" class="misa-input" value="<?= date('Y-m-d') ?>" onchange="syncAllDates(this.value, 'hach_toan')">
                                            </div>
                                            <div class="misa-field">
                                                <label style="width: 90px;">Ngày chứng từ</label>
                                                <input type="date" name="ngay_chung_tu" id="ngay_chung_tu" class="misa-input" value="<?= date('Y-m-d') ?>" onchange="syncAllDates(this.value, 'chung_tu')">
                                            </div>
                                            <div class="misa-field">
                                                <label style="width: 90px;">Số chứng từ <span class="text-danger">*</span></label>
                                                <input type="text" name="so_chung_tu" id="so_chung_tu" class="misa-input fw-bold text-danger font-mono" value="" placeholder="Nhập số chứng từ..." oninput="syncSoChungTuToPhieuXuat(this.value)">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- TAB CONTENT 2: PHIẾU XUẤT -->
                            <div id="subTabContent2" class="sub-tab-panel d-none">
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Thông tin chung phiếu xuất</span>
                                            <div class="row g-1 mt-1">
                                                <div class="col-md-5">
                                                    <div class="misa-field"><label>Mã KH</label><input type="text" id="px_kh" class="misa-input fw-bold font-mono" readonly></div>
                                                </div>
                                                <div class="col-md-7">
                                                    <input type="text" id="px_ten_kh" class="misa-input fw-bold" readonly>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field"><label>Người nhận</label><input type="text" id="px_nguoi_nhan" class="misa-input" placeholder="Tên người nhận hàng..."></div>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field"><label>Địa chỉ</label><input type="text" id="px_dia_chi" class="misa-input" readonly></div>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field">
                                                        <label>Lý do xuất</label>
                                                        <input type="text" id="px_ly_do" name="ly_do_xuat_phieu" class="misa-input" value="Xuất kho bán hàng" oninput="syncLyDoXuatToGrid(this.value)">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="misa-field"><label>NV bán hàng</label><input type="text" id="px_nvbh" class="misa-input"></div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="misa-field">
                                                        <label style="width:70px;">Kèm theo</label>
                                                        <input type="text" name="so_ct_goc_kem_theo" id="px_kem_theo" class="misa-input text-center fw-bold" style="width: 290px;" value="2"> 
                                                        <span class="ms-1">chứng từ gốc</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Chứng từ xuất kho</span>
                                            <div class="misa-field mt-1"><label style="width: 90px;">Ngày hạch toán</label><input type="date" id="px_ngay_ht" class="misa-input" value="<?= date('Y-m-d') ?>"></div>
                                            <div class="misa-field"><label style="width: 90px;">Ngày chứng từ</label><input type="date" id="px_ngay_ct" class="misa-input" value="<?= date('Y-m-d') ?>"></div>
                                            <div class="misa-field"><label style="width: 90px;">Số phiếu xuất</label><input type="text" id="px_so_phieu" class="misa-input fw-bold text-danger font-mono" readonly></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- TAB CONTENT 3: HÓA ĐƠN -->
                            <div id="subTabContent3" class="sub-tab-panel d-none">
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Thông tin hóa đơn GTGT</span>
                                            <div class="row g-1 mt-1">
                                                <div class="col-md-12">
                                                    <div class="misa-field"><label>Tên khách hàng</label><input type="text" id="hd_kh" class="misa-input" placeholder="Khách hàng xuất hóa đơn..."></div>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field"><label>Địa chỉ</label><input type="text" id="hd_dia_chi" class="misa-input"></div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="misa-field"><label>Mã số thuế</label><input type="text" id="hd_mst" class="misa-input"></div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="misa-field"><label style="width:110px;">Mã số ĐVCQHNS</label><input type="text" class="misa-input"></div>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field"><label>Diễn giải</label><input type="text" id="hd_dien_giai" class="misa-input" value="Bán hàng theo hóa đơn"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Hóa đơn</span>
                                            <div class="misa-field mt-1"><label style="width: 80px;">Mẫu số HĐ</label><input type="text" name="mau_so_hd" class="misa-input"></div>
                                            <div class="misa-field"><label style="width: 80px;">Ký hiệu HĐ</label><input type="text" name="ky_hieu_hd" id="ky_hieu_hd" class="misa-input fw-bold" value=""></div>
                                            <div class="misa-field"><label style="width: 80px;">Số hóa đơn</label><input type="text" name="so_hoa_don" id="so_hoa_don" maxlength="8" class="misa-input fw-bold text-primary font-mono" value=""></div>
                                            <div class="misa-field"><label style="width: 80px;">Ngày HĐ</label><input type="date" name="ngay_hoa_don" id="ngay_hoa_don" class="misa-input" value="<?= date('Y-m-d') ?>"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- THÔNG TIN ĐIỀU KHOẢN CÔNG NỢ -->
                            <div class="d-flex align-items-center justify-content-between mt-2 p-1" style="background: #dbe8f7; border: 1px solid #a3bad9;">
                                <div class="d-flex align-items-center gap-2">
                                    <span>Điều khoản TT:</span>
                                    <input type="text" class="misa-input" style="width: 100px;">
                                    <span class="ms-2">Số ngày được nợ:</span>
                                    <input type="text" id="so_ngay_duoc_no" class="misa-input text-center fw-bold text-danger" style="width: 60px;" value="0 ngày" readonly>
                                    <span class="ms-2">Hạn thanh toán:</span>
                                    <input type="date" class="misa-input" style="width: 120px;" value="<?= date('Y-m-d') ?>">
                                </div>
                                <div>
                                    <span class="ms-2">Hạn mức nợ:</span>
                                    <input type="text" id="han_muc_toi_da" class="misa-input text-end fw-bold" style="width: 100px;" value="0 đ" readonly>
                                    <span class="ms-2">Tổng dư nợ:</span>
                                    <input type="text" id="tong_du_no" class="misa-input text-end fw-bold" style="width: 100px;" value="0 đ" readonly>
                                    <span class="ms-2">Nợ quá hạn:</span>
                                    <input type="text" id="tong_no_qua_han_display" class="misa-input text-end fw-bold text-danger" style="width: 100px;" value="0 đ" readonly>
                                    <button type="button" class="btn btn-sm btn-light border py-0 px-2 fw-bold ms-1" style="font-size: 11px;" onclick="checkCongNo()"><i class="fa-solid fa-wallet text-warning me-1"></i>Xem công nợ</button>
                                </div>
                            </div>
                        </div>

                        <!-- MAIN TABS MISA GRID -->
                        <div class="misa-tabs">
                            <div class="misa-tab active" onclick="switchTab(1, this)"><u>1</u>. Hàng tiền</div>
                            <div class="misa-tab" onclick="switchTab(2, this)"><u>2</u>. Thuế</div>
                            <div class="misa-tab" onclick="switchTab(3, this)"><u>3</u>. Giá vốn</div>
                            <div class="misa-tab" onclick="switchTab(4, this)"><u>4</u>. Thống kê</div>
                            <div class="misa-tab" onclick="switchTab(5, this)"><u>5</u>. Khác</div>
                        </div>

                        <!-- BẢNG GRID DỮ LIỆU ĐA TAB -->
                        <div class="grid-wrapper">
                            <table class="misa-table" id="gridProducts">
                                <thead>
                                    <tr id="gridHeaderRow">
                                        <!-- JS Render Headers -->
                                    </tr>
                                </thead>
                                <tbody id="gridBody"></tbody>
                            </table>
                        </div>

                        <!-- DÒNG TỔNG CỐ ĐỊNH CHÂN BẢNG GRID -->
                        <div class="misa-grid-summary">
                            <div>Số dòng = <span id="lbl_so_dong">0</span></div>
                            <div class="d-flex gap-4" id="summaryTabDetails">
                                <span>Tổng SL Kiện: <span id="lbl_tong_kien">0</span></span>
                                <span>Tổng Tịnh (KG): <span id="lbl_tong_kg">0.00</span></span>
                                <span>Tiền hàng trước thuế: <span id="lbl_tong_tien">0</span> đ</span>
                            </div>
                        </div>

                        <!-- BOTTOM PANEL FOOTER MISA -->
                        <div class="misa-bottom-panel">
                            <div class="d-flex align-items-center gap-3">
                                <button type="button" class="btn btn-sm btn-light border fw-bold" style="font-size: 11px;">Phân bổ chiết khấu...</button>
                                <button type="button" class="btn btn-sm btn-light border fw-bold" style="font-size: 11px;" onclick="checkCongNo()"><i class="fa-solid fa-wallet text-warning me-1"></i>Xem công nợ</button>

                                <div class="print-type-box ms-3">
                                    <span class="fw-bold text-primary me-2"><i class="fa-solid fa-file-word"></i> Mẫu in Word:</span>
                                    <label class="me-2 mb-0"><input type="radio" name="loai_in_word" value="ban_hang" checked> Có giá</label>
                                    <label class="mb-0"><input type="radio" name="loai_in_word" value="xuat_kho"> Không giá</label>
                                </div>
                            </div>

                            <div class="total-val-box">
                                <div>Tổng tiền hàng: <span id="total_money_before_vat">0</span> đ</div>
                                <div>Tiền chiết khấu: <span>0</span> đ</div>
                                <div>Tiền thuế GTGT: <span id="total_vat_display" class="text-primary">0</span> đ</div>
                                <div class="total-grand mt-1">Tổng tiền thanh toán: <span id="total_money_display" class="total-grand">0</span> VNĐ</div>
                            </div>
                        </div>
                    </form>

                </div>
            </div>
        </div>
    </div>

    <!-- PHP pass account list to JS dropdown options -->
    <script>
        const globalAccountList = <?= json_encode($list_tk, JSON_UNESCAPED_UNICODE) ?: '[]' ?>;
    </script>

    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
const fmt = new Intl.NumberFormat('vi-VN');
let activeSelectedMaPhieu = '';
let customerProducts = [];
let rowIndex = 0;
let currentCustomerOverdue = 0;
let currentCustomerCreditLimit = 0;
let currentCustomerCurrentDebt = 0;
let currentActiveTab = 1;
let isViewOnly = false;
let selectedGridRowIndex = null;
const modalMisaObj = new bootstrap.Modal(document.getElementById('modalMisaDocument'));

function escapeHtml(text) {
    if (!text) return '';
    return String(text)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function syncCustomerNameToTabs(val) {
    document.getElementById('khach_hang_ten_hidden').value = val;
    document.getElementById('px_ten_kh').value = val;
    document.getElementById('px_nguoi_nhan').value = val;
    document.getElementById('hd_kh').value = val;
}

function syncSoChungTuToPhieuXuat(val) {
    document.getElementById('px_so_phieu').value = val;
    document.getElementById('ref_code_link').innerText = val;
}

// Đồng bộ hóa ngày tháng giữa các tab chứng từ
function syncAllDates(val, source) {
    if (!val) return;
    if (source === 'hach_toan') {
        document.getElementById('ngay_chung_tu').value = val;
    } else if (source === 'chung_tu') {
        document.getElementById('ngay_hach_toan').value = val;
    }
    document.getElementById('px_ngay_ht').value = val;
    document.getElementById('px_ngay_ct').value = val;
    document.getElementById('ngay_hoa_don').value = val;
}

function syncLyDoXuatToGrid(val) {
    document.querySelectorAll('#gridBody tr').forEach(tr => {
        tr.dataset.lyDoXuat = val;
        let inpLyDo = tr.querySelector('input[name*="[ly_do_xuat]"]');
        if (inpLyDo) inpLyDo.value = val;
    });
}

function toggleLapKemHD(isChecked) {
    const tab3 = document.getElementById('subTab3');
    if (isChecked) {
        tab3.classList.remove('d-none');
    } else {
        tab3.classList.add('d-none');
        if (currentHeaderTab === 3) {
            switchHeaderTab(1);
        }
    }
}

let currentHeaderTab = 1;
function switchHeaderTab(tabIdx) {
    if (tabIdx === 3 && document.getElementById('subTab3').classList.contains('d-none')) {
        return;
    }
    currentHeaderTab = tabIdx;
    document.querySelectorAll('.misa-sub-tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.sub-tab-panel').forEach(p => p.classList.add('d-none'));
    
    document.getElementById(`subTab${tabIdx}`).classList.add('active');
    document.getElementById(`subTabContent${tabIdx}`).classList.remove('d-none');
}

$(document).ready(function() {
    var table = $('#tableXuatKho').DataTable({
        "scrollX": true,
        "scrollCollapse": true,
        "autoWidth": false,
        "language": {
            "sProcessing":   "Đang xử lý...",
            "sLengthMenu":   "Hiển thị _MENU_ dòng",
            "sZeroRecords":  "Không tìm thấy dữ liệu phù hợp",
            "sInfo":         "Hiển thị từ _START_ đến _END_ trong tổng số _TOTAL_ dòng",
            "sInfoEmpty":    "Hiển thị từ 0 đến 0 trong tổng số 0 dòng",
            "sSearch":       "Tìm kiếm:",
            "oPaginate": { "sFirst": "Đầu", "sPrevious": "Trước", "sNext": "Tiếp", "sLast": "Cuối" }
        },
        "pageLength": 15,
        "order": [],
        "columnDefs": [ { "orderable": false, "targets": [0, 22] } ]
    });

    var clickTimer = null;

    $('#tableXuatKho').on('click', 'tbody tr', function (e) {
        if ($(e.target).closest('button, a, i, input').length) return;

        var trElement = this;

        if (clickTimer) {
            clearTimeout(clickTimer);
            clickTimer = null;

            var maPhieu = $(trElement).attr('data-ma-phieu') || $(trElement).find('td:eq(1)').text().trim();

            if (maPhieu && maPhieu !== '---') {
                viewDetailModal(maPhieu);
            }
        } else {
            clickTimer = setTimeout(function () {
                clickTimer = null;
                chonDongMaster(trElement);
            }, 250);
        }
    });

    $('.column-search-input').on('keyup change clear', function() {
        var colIndex = $(this).closest('th').index();
        if (table.column(colIndex).search() !== this.value) {
            table.column(colIndex).search(this.value).draw();
        }
    });

    const firstRow = document.querySelector('#tableXuatKho tbody tr');
    if (firstRow) {
        chonDongMaster(firstRow);
    }

    renderGridHeader(1);

    $(document).on('click', function(e) {
        if (!$(e.target).closest('.search-results, #kh_search, .input-prod-search').length) {
            $('.search-results').addClass('d-none');
        }
    });

    $(document).on('keydown', function(e) {
        const isModalOpen = $('#modalMisaDocument').hasClass('show');

        if (e.key === 'F2') {
            e.preventDefault();
            moModalBanHangMoi();
        } else if (isModalOpen) {
            if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) {
                e.preventDefault();
                if (!isViewOnly) submitExport(1);
            } else if (e.key === 'F4' || e.key === 'Insert') {
                e.preventDefault();
                if (!isViewOnly) addNewRow();
            } else if (e.key === 'Delete' && selectedGridRowIndex !== null) {
                if (!$(e.target).is('input, select, textarea')) {
                    e.preventDefault();
                    if (!isViewOnly) removeRow(selectedGridRowIndex);
                }
            } else if (e.key === 'Escape') {
                modalMisaObj.hide();
            }
        }
    });
});

function chonDongMaster(tr) {
    document.querySelectorAll('#tableXuatKho tbody tr').forEach(r => r.classList.remove('selected-row'));
    tr.classList.add('selected-row');
    
    activeSelectedMaPhieu = tr.getAttribute('data-ma-phieu');
    document.getElementById('lblActivePhieu').innerText = activeSelectedMaPhieu;

    fetch(`?get_detail_phieu=${encodeURIComponent(activeSelectedMaPhieu)}`)
        .then(r => r.json())
        .then(data => {
            const tbody = document.getElementById('tblDetailGridBody');
            tbody.innerHTML = '';
            if (!data || data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="19" class="text-center text-muted py-3">Không có dòng sản phẩm nào.</td></tr>';
                return;
            }

            data.forEach((item, idx) => {
                let vh = [];
                if (item.nv_giao_hang) vh.push(`🚚 Giao: ${escapeHtml(item.nv_giao_hang)}`);
                if (item.tem_lot_nsx) vh.push(`🏷️ Lot tem: ${escapeHtml(item.tem_lot_nsx)}`);
                if (item.lot_nsx_thuc) vh.push(`📦 Lot thực: ${escapeHtml(item.lot_nsx_thuc)}`);

                tbody.innerHTML += `
                    <tr>
                        <td class="text-center">${idx + 1}</td>
                        <td class="fw-bold text-primary font-mono">${escapeHtml(item.ma_sp)}</td>
                        <td>${escapeHtml(item.ten_sp || item.ten_hang || 'Keo AMIBOND')}</td>
                        <td class="text-center font-mono fw-bold">${escapeHtml(item.tk_no || '131')}</td>
                        <td class="text-center font-mono fw-bold">${escapeHtml(item.tk_co || '5111')}</td>
                        <td class="text-center fw-bold text-danger font-mono">${escapeHtml(item.ma_lo)}</td>
                        <td class="text-center fw-bold">${escapeHtml(item.coa || '---')}</td>
                        <td class="text-center fw-bold">${escapeHtml(item.s_v || '---')}</td>
                        <td class="text-center fw-bold text-success">${escapeHtml(item.ph || '---')}</td>
                        <td class="text-center font-mono">${fmt.format(item.so_kien)}</td>
                        <td class="text-end font-mono fw-bold">${fmt.format(item.khoi_luong_kg)} KG</td>
                        <td class="text-end font-mono">${fmt.format(item.don_gia)} đ</td>
                        <td class="text-end font-mono fw-bold text-primary">${fmt.format(item.thanh_tien || item.tong_tien_phieu)} đ</td>
                        <td class="text-center font-mono">${item.vat_percent || 0}%</td>
                        <td class="text-end font-mono text-muted">${fmt.format(item.tien_thue_vat || 0)} đ</td>
                        <td class="text-end font-mono fw-bold text-danger">${fmt.format(item.tong_tien_co_vat || item.tong_tien_phieu)} đ</td>
                        <td>${escapeHtml(item.ly_do_xuat || '---')}</td>
                        <td>${escapeHtml(item.ghi_chu || '---')}</td>
                        <td class="small text-muted">${vh.length > 0 ? vh.join(' | ') : '---'}</td>
                    </tr>`;
            });
        });
}

function moModalXemDonHangHienTai() {
    if (!activeSelectedMaPhieu) {
        Swal.fire('Thông báo', 'Vui lòng chọn một dòng chứng từ trên danh sách!', 'info');
        return;
    }
    viewDetailModal(activeSelectedMaPhieu);
}

function suaPhieuHienTai() {
    if (!activeSelectedMaPhieu) {
        Swal.fire('Thông báo', 'Vui lòng chọn một dòng chứng từ trên danh sách!', 'info');
        return;
    }
    editDetailModal(activeSelectedMaPhieu);
}

function inPhieuHienTai() {
    if (!activeSelectedMaPhieu) {
        Swal.fire('Thông báo', 'Vui lòng chọn một dòng chứng từ để in!', 'info');
        return;
    }
    exportWordDoc(activeSelectedMaPhieu);
}

function syncHeaderTabFields(first) {
    let maKh = first.ma_kh || first.khach_hang || '';
    let tenKh = first.khach_hang || first.ten_khach_hang_goc || '';

    document.getElementById('px_kh').value = maKh;
    document.getElementById('px_ten_kh').value = tenKh;
    document.getElementById('px_nguoi_nhan').value = tenKh;
    document.getElementById('px_dia_chi').value = first.dia_chi || '';
    document.getElementById('px_so_phieu').value = first.so_chung_tu_thuc_te || first.ma_phieu || '';
    document.getElementById('px_kem_theo').value = first.kem_theo || '2';
    
    document.getElementById('px_ly_do').value = first.ly_do_xuat || 'Xuất kho bán hàng';

    document.getElementById('hd_kh').value = tenKh;
    document.getElementById('hd_dia_chi').value = first.dia_chi || '';
    document.getElementById('hd_mst').value = first.ma_so_thue || '';
    document.getElementById('ref_code_link').innerText = first.so_chung_tu_thuc_te || first.ma_phieu || '';
}

let oldViewDetailModal = function(maPhieu) {
    isViewOnly = true; 
    document.getElementById('modalMisaTitle').innerText = `Chứng từ bán hàng chi tiết (Chỉ xem): ${maPhieu} - CÔNG TY TNHH AMIBOND`;
    
    const btnSave = document.getElementById('btnModalSave');
    const btnSaveDraft = document.getElementById('btnModalSaveDraft');
    const btnEdit = document.getElementById('btnModalEdit');
    const btnAddRow = document.getElementById('btnModalAddRow');

    btnSave.disabled = true;
    if (btnSaveDraft) btnSaveDraft.disabled = true;
    btnEdit.disabled = false;
    btnAddRow.style.display = 'none';

    setFormInputsReadOnly(true);

    fetch(`?get_detail_phieu=${encodeURIComponent(maPhieu)}`)
        .then(r => r.json())
        .then(data => {
            if (data && data.error) {
                Swal.fire('Lỗi Server', data.error, 'error');
                return;
            }

            if (!Array.isArray(data) || data.length === 0) {
                Swal.fire('Thông báo', 'Không tìm thấy dữ liệu chi tiết cho mã phiếu này!', 'warning');
                return;
            }

            let first = data[0];
            let maKhFix = first.ma_kh || first.khach_hang || '';
            let tenKhFix = first.khach_hang || first.ten_khach_hang_goc || '';
            let soCtVal = first.so_chung_tu_thuc_te || first.so_chung_tu || first.ma_phieu || '';

            document.getElementById('so_chung_tu').value = soCtVal;
            document.getElementById('px_so_phieu').value = soCtVal;
            document.getElementById('ref_code_link').innerText = soCtVal;
            
            document.getElementById('kh_search').value = maKhFix;
            document.getElementById('ten_khach_hang_display').value = tenKhFix;
            document.getElementById('ma_kh_hidden').value = maKhFix;
            document.getElementById('khach_hang_ten_hidden').value = tenKhFix;
            
            document.getElementById('dia_chi').value = first.dia_chi || '';
            document.getElementById('ma_so_thue').value = first.ma_so_thue || '';
            document.getElementById('nvbh').value = first.nvbh || '';
            
            let hasHoaDon = first.so_hoa_don && first.so_hoa_don.trim() !== '';
            document.getElementById('chkLapKemHD').checked = hasHoaDon;
            toggleLapKemHD(hasHoaDon);
            
            document.getElementById('so_hoa_don').value = first.so_hoa_don || '';
            let dateClean = first.ngay_xuat ? first.ngay_xuat.split(' ')[0] : '<?= date("Y-m-d") ?>';
            document.getElementById('ngay_hach_toan').value = dateClean;
            document.getElementById('ngay_chung_tu').value = dateClean;
            document.getElementById('px_ngay_ht').value = dateClean;
            document.getElementById('px_ngay_ct').value = dateClean;
            document.getElementById('ngay_hoa_don').value = dateClean;

            syncHeaderTabFields(first);

            if (maKhFix) {
                fetch("?get_products_by_kh=" + encodeURIComponent(maKhFix))
                    .then(r => r.json())
                    .then(prods => { customerProducts = Array.isArray(prods) ? prods : []; });

                fetch("?search_kh=" + encodeURIComponent(maKhFix))
                    .then(r => r.json())
                    .then(khList => {
                        if (Array.isArray(khList) && khList.length > 0) {
                            let kh = khList[0];
                            let overdueVal = parseFloat(kh.tong_no_qua_han) || 0;
                            let creditLimit = parseFloat(kh.han_muc_toi_da) || 0;
                            let currentDebt = parseFloat(kh.tong_du_no_hien_tai) || 0;

                            document.getElementById('so_ngay_duoc_no').value = (kh.so_ngay_duoc_no || 0) + " ngày";
                            document.getElementById('han_muc_toi_da').value = creditLimit.toLocaleString('vi-VN') + " đ";
                            document.getElementById('tong_du_no').value = currentDebt.toLocaleString('vi-VN') + " đ";
                            document.getElementById('tong_no_qua_han_display').value = overdueVal.toLocaleString('vi-VN') + " đ";
                            
                            currentCustomerOverdue = overdueVal;
                            currentCustomerCreditLimit = creditLimit;
                            currentCustomerCurrentDebt = currentDebt;
                        }
                    });
            }

            const gridBody = document.getElementById('gridBody');
            gridBody.innerHTML = '';
            rowIndex = 0;

            data.forEach((item) => {
                const tr = document.createElement('tr');
                tr.id = `row_${rowIndex}`;
                gridBody.appendChild(tr);

                let kienVal = parseFloat(item.so_kien) || 0;
                let kgVal = parseFloat(item.khoi_luong_kg) || 0;
                let donGiaVal = parseFloat(item.don_gia) || 0;
                
                let thanhTienVal = parseFloat(item.thanh_tien || item.tong_tien_phieu || 0);
                if (thanhTienVal === 0 && kgVal > 0 && donGiaVal > 0) {
                    thanhTienVal = kgVal * donGiaVal;
                }

                let vatRateVal = (item.vat_percent !== undefined && item.vat_percent !== null) ? parseFloat(item.vat_percent) : 10;

                tr.dataset.maHang = item.ma_sp || '';
                tr.dataset.tenHang = item.ten_sp || item.ten_hang || 'Keo AMIBOND';
                tr.dataset.maLo = item.ma_lo || '';
                tr.dataset.tkNo = item.tk_no || '131';
                tr.dataset.tkCo = item.tk_co || '5111';
                tr.dataset.soLuong = kienVal;
                tr.dataset.fixedKg = kgVal; 
                tr.dataset.fixedThanhTien = thanhTienVal; 
                tr.dataset.weight = (kienVal > 0) ? (kgVal / kienVal) : kgVal;
                tr.dataset.donGia = donGiaVal;
                tr.dataset.vatRate = vatRateVal;
                tr.dataset.vatVal = parseFloat(item.tien_thue_vat) || (thanhTienVal * (vatRateVal / 100));
                tr.dataset.dienGiaiThue = "Thuế GTGT - " + tr.dataset.tenHang;
                tr.dataset.tkVat = '33311';
                tr.dataset.temLot = item.tem_lot_nsx || '';
                tr.dataset.lotThuc = item.lot_nsx_thuc || '';
                tr.dataset.ghiChu = item.ghi_chu || '';
                tr.dataset.lyDoXuat = item.ly_do_xuat || 'Xuất kho bán hàng';
                tr.dataset.nvGiao = item.nv_giao_hang || '';
                tr.dataset.coa = item.coa || '';
                tr.dataset.sv = item.s_v || '';
                tr.dataset.ph = item.ph || '';
                tr.dataset.phiVc = 0; tr.dataset.phiBb = 0; tr.dataset.phiCl = 0; tr.dataset.phiHh = 0;

                renderRowContent(rowIndex);
                rowIndex++;
            });

            calculateGrandTotal();
            switchHeaderTab(1);
            modalMisaObj.show();
        })
        .catch(err => {
            console.error(err);
            Swal.fire('Lỗi kết nối', 'Không thể nạp dữ liệu chi tiết chứng từ!', 'error');
        });
};

function viewDetailModal(maPhieu) {
    let form = document.getElementById('formExport');
    let hiddenAction = form ? form.querySelector('input[name="action_edit"]') : null;
    if (hiddenAction) {
        hiddenAction.name = "action_export";
    }
    oldViewDetailModal(maPhieu);
}

function editDetailModal(maPhieu) {
    viewDetailModal(maPhieu);
    setTimeout(() => {
        chuyenSangCheDoSua();
    }, 300);
}

function chuyenSangCheDoSua() {
    isViewOnly = false;
    let soCtVal = document.getElementById('so_chung_tu').value;
    
    document.getElementById('modalMisaTitle').innerText = `Sửa chứng từ bán hàng: ${soCtVal} - CÔNG TY TNHH AMIBOND`;
    document.getElementById('btnModalEdit').disabled = true;
    document.getElementById('btnModalSave').disabled = false;
    let btnSaveDraft = document.getElementById('btnModalSaveDraft');
    if (btnSaveDraft) btnSaveDraft.disabled = false;
    document.getElementById('btnModalAddRow').style.display = 'inline-flex';

    setFormInputsReadOnly(false);
    document.getElementById('kh_search').readOnly = true;
    document.getElementById('so_chung_tu').readOnly = false;
    
    let form = document.getElementById('formExport');
    let hiddenAction = form ? form.querySelector('input[name="action_export"]') : null;
    if (hiddenAction) {
        hiddenAction.name = "action_edit";
    }

    renderGridHeader(currentActiveTab);
}

function moModalBanHangMoi() {
    isViewOnly = false;
    let form = document.getElementById('formExport');
    let hiddenAction = form ? form.querySelector('input[name="action_edit"]') : null;
    if (hiddenAction) {
        hiddenAction.name = "action_export";
    }

    document.getElementById('modalMisaTitle').innerText = 'Bán hàng hóa, dịch vụ trong nước chưa thu tiền - LẬP CHỨNG TỪ MỚI';
    document.getElementById('btnModalSave').disabled = false;
    let btnSaveDraft = document.getElementById('btnModalSaveDraft');
    if (btnSaveDraft) btnSaveDraft.disabled = false;
    document.getElementById('btnModalEdit').disabled = true;
    document.getElementById('btnModalAddRow').style.display = 'inline-flex';

    setFormInputsReadOnly(false);

    document.getElementById('formExport').reset();
    
    document.getElementById('chkLapKemHD').checked = false;
    toggleLapKemHD(false);

    let todayStr = '<?= date("Y-m-d") ?>';
    document.getElementById('ngay_hach_toan').value = todayStr;
    document.getElementById('ngay_chung_tu').value = todayStr;
    document.getElementById('px_ngay_ht').value = todayStr;
    document.getElementById('px_ngay_ct').value = todayStr;
    document.getElementById('ngay_hoa_don').value = todayStr;

    document.getElementById('ma_kh_hidden').value = '';
    document.getElementById('khach_hang_ten_hidden').value = '';
    document.getElementById('kh_search').value = '';
    document.getElementById('ten_khach_hang_display').value = '';
    document.getElementById('ma_so_thue').value = '';
    document.getElementById('dia_chi').value = '';
    document.getElementById('nvbh').value = '';
    document.getElementById('px_kem_theo').value = '2';
    document.getElementById('px_ly_do').value = 'Xuất kho bán hàng';
    document.getElementById('so_ngay_duoc_no').value = '0 ngày';
    document.getElementById('han_muc_toi_da').value = '0 đ';
    document.getElementById('tong_du_no').value = '0 đ';
    document.getElementById('tong_no_qua_han_display').value = '0 đ';
    
    document.getElementById('gridBody').innerHTML = '';
    rowIndex = 0;
    customerProducts = [];
    currentCustomerOverdue = 0;
    currentCustomerCreditLimit = 0;
    currentCustomerCurrentDebt = 0;

    fetch('?generate_new_codes=1')
        .then(r => r.json())
        .then(data => {
            document.getElementById('so_chung_tu').value = data.ma_phieu;
            document.getElementById('ky_hieu_hd').value = data.ky_hieu_hd;
            document.getElementById('so_hoa_don').value = data.so_hoa_don;
            
            document.getElementById('px_so_phieu').value = data.ma_phieu;
            document.getElementById('ref_code_link').innerText = data.ma_phieu;

            calculateGrandTotal();
            switchHeaderTab(1);
            modalMisaObj.show();

            setTimeout(() => {
                document.getElementById('kh_search').focus();
            }, 300);
        });
}

function nhanBanPhieu(maPhieu) {
    nhanBanPhieuHienTai(maPhieu);
}

function nhanBanPhieuHienTai(maPhieuTarget) {
    let targetCode = maPhieuTarget || activeSelectedMaPhieu;
    if (!targetCode) {
        Swal.fire('Thông báo', 'Vui lòng chọn chứng từ cần nhân bản!', 'info');
        return;
    }

    viewDetailModal(targetCode);

    setTimeout(() => {
        fetch('?generate_new_codes=1')
            .then(r => r.json())
            .then(data => {
                isViewOnly = false;
                document.getElementById('modalMisaTitle').innerText = `Nhân bản chứng từ mới từ [${targetCode}] - AMIBOND ERP`;
                
                document.getElementById('so_chung_tu').value = data.ma_phieu;
                document.getElementById('so_hoa_don').value = data.so_hoa_don;
                document.getElementById('px_so_phieu').value = data.ma_phieu;
                document.getElementById('ref_code_link').innerText = data.ma_phieu;
                
                let todayStr = '<?= date("Y-m-d") ?>';
                document.getElementById('ngay_hach_toan').value = todayStr;
                document.getElementById('ngay_chung_tu').value = todayStr;
                document.getElementById('px_ngay_ht').value = todayStr;
                document.getElementById('px_ngay_ct').value = todayStr;
                document.getElementById('ngay_hoa_don').value = todayStr;

                let form = document.getElementById('formExport');
                let hiddenAction = form ? form.querySelector('input[name="action_edit"]') : null;
                if (hiddenAction) hiddenAction.name = "action_export";

                document.getElementById('btnModalEdit').disabled = true;
                document.getElementById('btnModalSave').disabled = false;
                let btnSaveDraft = document.getElementById('btnModalSaveDraft');
                if (btnSaveDraft) btnSaveDraft.disabled = false;
                document.getElementById('btnModalAddRow').style.display = 'inline-flex';

                setFormInputsReadOnly(false);
                document.getElementById('so_chung_tu').readOnly = false;
                renderGridHeader(currentActiveTab);
            });
    }, 400);
}

function setFormInputsReadOnly(readonly) {
    document.getElementById('kh_search').readOnly = readonly;
    document.getElementById('ten_khach_hang_display').readOnly = readonly;
    document.getElementById('dia_chi').readOnly = readonly;
    document.getElementById('ly_do_thu_chi').readOnly = readonly;
    document.getElementById('px_ly_do').readOnly = readonly;
    document.getElementById('nvbh').readOnly = readonly;
    document.getElementById('px_kem_theo').readOnly = readonly;
    document.getElementById('ngay_hach_toan').readOnly = readonly;
    document.getElementById('ngay_chung_tu').readOnly = readonly;
    document.getElementById('so_chung_tu').readOnly = readonly;
    document.getElementById('ky_hieu_hd').readOnly = readonly;
    document.getElementById('so_hoa_don').readOnly = readonly;
    document.getElementById('ngay_hoa_don').readOnly = readonly;
    
    document.querySelectorAll('input[name="loai_bh"], input[name="kiem_xuat_kho"], input[name="lap_kem_hd"], input[name="payment_type"]').forEach(i => i.disabled = readonly);
}

function getAccountOptionsHtml(selectedVal) {
    let html = '';
    globalAccountList.forEach(acc => {
        let sel = (acc.so_hieu_tk === selectedVal) ? 'selected' : '';
        html += `<option value="${escapeHtml(acc.so_hieu_tk)}" ${sel}>${escapeHtml(acc.so_hieu_tk)} - ${escapeHtml(acc.ten_tai_khoan)}</option>`;
    });
    return html;
}

function renderGridHeader(tabNum) {
    const headerTr = document.getElementById('gridHeaderRow');
    currentActiveTab = tabNum;

    if (tabNum === 1) { 
        headerTr.innerHTML = `
            <th style="width: 30px;">#</th>
            <th style="width: 130px;">Mã hàng</th>
            <th style="width: 200px;">Tên hàng</th>
            <th style="width: 95px;">TK Nợ</th>
            <th style="width: 95px;">TK Có</th>
            <th style="width: 50px;">ĐVT</th>
            <th style="width: 65px;">Số lượng</th>
            <th style="width: 85px;">Khối lượng (kg)</th>
            <th style="width: 85px;">Đơn giá</th>
            <th style="width: 100px;">Thành tiền</th>
            <th style="width: 110px;">Lô bãi dự kiến</th>
            <th style="width: 130px;">Lý do xuất</th>
            <th style="width: 90px;">Tem Lot-NSX</th>
            <th style="width: 90px;">Lot thực tế</th>
            <th style="width: 100px;">Ghi chú</th>
            <th style="width: 90px;">NV giao hàng</th>
            <th style="width: 55px;">COA</th>
            <th style="width: 55px;">S & V</th>
            <th style="width: 65px;">PH</th>
            <th style="width: 65px;">${isViewOnly ? '' : 'Thao tác'}</th>`;
    } else if (tabNum === 2) { 
        headerTr.innerHTML = `
            <th style="width: 30px;">#</th>
            <th style="width: 140px;">Mã hàng</th>
            <th style="width: 240px;">Tên hàng</th>
            <th style="width: 280px;">Diễn giải thuế</th>
            <th style="width: 90px;">% thuế GTGT</th>
            <th style="width: 120px;">Tiền thuế GTGT</th>
            <th style="width: 110px;">TK thuế GTGT</th>
            <th style="width: 65px;">${isViewOnly ? '' : 'Thao tác'}</th>`;
    } else if (tabNum === 3) { 
        headerTr.innerHTML = `
            <th style="width: 30px;">#</th>
            <th style="width: 140px;">Mã hàng</th>
            <th style="width: 240px;">Tên hàng</th>
            <th style="width: 90px;">Mã kho</th>
            <th style="width: 100px;">TK giá vốn</th>
            <th style="width: 100px;">TK kho</th>
            <th style="width: 120px;">Đơn giá vốn</th>
            <th style="width: 130px;">Tiền giá vốn</th>
            <th style="width: 65px;">${isViewOnly ? '' : 'Thao tác'}</th>`;
    } else if (tabNum === 4) { 
        headerTr.innerHTML = `
            <th style="width: 30px;">#</th>
            <th style="width: 140px;">Mã hàng</th>
            <th style="width: 240px;">Tên hàng</th>
            <th style="width: 150px;">Khoản mục CP</th>
            <th style="width: 150px;">Đơn vị bán hàng</th>
            <th style="width: 65px;">${isViewOnly ? '' : 'Thao tác'}</th>`;
    } else { 
        headerTr.innerHTML = `
            <th style="width: 30px;">#</th>
            <th style="width: 140px;">Mã hàng</th>
            <th style="width: 240px;">Tên hàng</th>
            <th style="width: 120px;">Phí VC (/KG)</th>
            <th style="width: 120px;">Phí BB (/KG)</th>
            <th style="width: 120px;">Phí Cốt lõi</th>
            <th style="width: 120px;">Hoa hồng</th>
            <th style="width: 65px;">${isViewOnly ? '' : 'Thao tác'}</th>`;
    }

    renderGridRowsForCurrentTab();
}

function switchTab(tabNum, el) {
    document.querySelectorAll('.misa-tab').forEach(t => t.classList.remove('active'));
    if (el) el.classList.add('active');
    renderGridHeader(tabNum);
}

document.getElementById('kh_search').addEventListener('input', function() {
    if (isViewOnly) return;
    let val = this.value.trim();
    let res = document.getElementById('kh_results');
    if (val.length < 1) { res.classList.add('d-none'); res.innerHTML = ''; return; }
    
    fetch("?search_kh=" + encodeURIComponent(val))
    .then(r => r.json()).then(data => {
        res.innerHTML = '';
        if (Array.isArray(data) && data.length > 0) {
            res.classList.remove('d-none');
            data.forEach(kh => {
                let div = document.createElement('div');
                div.className = 'search-item';
                let overdueVal = parseFloat(kh.tong_no_qua_han) || 0;
                let overdueCount = parseInt(kh.so_don_qua_han) || 0;
                let overdueText = overdueVal > 0 ? ` <span class='text-danger fw-bold'>[⚠️Quá hạn ${overdueCount} HĐ]</span>` : '';

                div.innerHTML = `<strong>${escapeHtml(kh.ma_kh)}</strong> - ${escapeHtml(kh.ten_khach_hang)}${overdueText}`;
                div.onclick = (e) => {
                    e.preventDefault();
                    document.getElementById('kh_search').value = kh.ma_kh;
                    document.getElementById('ten_khach_hang_display').value = kh.ten_khach_hang;
                    document.getElementById('ma_kh_hidden').value = kh.ma_kh;
                    document.getElementById('khach_hang_ten_hidden').value = kh.ten_khach_hang;
                    
                    document.getElementById('dia_chi').value = kh.dia_chi_chi_tiet || '';
                    document.getElementById('ma_so_thue').value = kh.ma_so_thue || '';
                    document.getElementById('nvbh').value = kh.nvbh || '';
                    
                    syncCustomerNameToTabs(kh.ten_khach_hang);
                    document.getElementById('px_kh').value = kh.ma_kh;
                    document.getElementById('px_dia_chi').value = kh.dia_chi_chi_tiet || '';
                    document.getElementById('hd_dia_chi').value = kh.dia_chi_chi_tiet || '';
                    document.getElementById('hd_mst').value = kh.ma_so_thue || '';

                    let creditLimit = parseFloat(kh.han_muc_toi_da) || 0;
                    let currentDebt = parseFloat(kh.tong_du_no_hien_tai) || 0;

                    document.getElementById('so_ngay_duoc_no').value = kh.so_ngay_duoc_no + " ngày";
                    document.getElementById('han_muc_toi_da').value = creditLimit.toLocaleString('vi-VN') + " đ";
                    document.getElementById('tong_du_no').value = currentDebt.toLocaleString('vi-VN') + " đ";
                    document.getElementById('tong_no_qua_han_display').value = overdueVal.toLocaleString('vi-VN') + " đ";
                    document.getElementById('ly_do_thu_chi').value = "Xuất kho bán hàng cho " + kh.ten_khach_hang;

                    currentCustomerOverdue = overdueVal;
                    currentCustomerCreditLimit = creditLimit;
                    currentCustomerCurrentDebt = currentDebt;

                    res.classList.add('d-none');
                    document.getElementById('gridBody').innerHTML = ''; 
                    rowIndex = 0;
                    loadCustomerSpecificProducts(kh.ma_kh);
                };
                res.appendChild(div);
            });
        } else {
            res.classList.remove('d-none');
            res.innerHTML = '<div class="p-2 text-muted small">Không tìm thấy khách hàng</div>';
        }
    });
});

function loadCustomerSpecificProducts(ma_kh) {
    fetch("?get_products_by_kh=" + encodeURIComponent(ma_kh))
    .then(r => r.json()).then(data => {
        customerProducts = data || [];
        if(Array.isArray(data) && data.length > 0 && !isViewOnly) {
            addNewRow(); 
        }
    });
}

function addNewRow(afterIdx) {
    if (isViewOnly) return;
    const tbody = document.getElementById('gridBody');
    const tr = document.createElement('tr');
    tr.id = `row_${rowIndex}`;
    
    tr.onclick = function() { highlightGridRow(rowIndex); };

    if (afterIdx !== undefined && afterIdx !== null) {
        const targetRow = document.getElementById(`row_${afterIdx}`);
        if (targetRow && targetRow.nextSibling) {
            tbody.insertBefore(tr, targetRow.nextSibling);
        } else {
            tbody.appendChild(tr);
        }
    } else {
        tbody.appendChild(tr);
    }
    
    tr.dataset.maHang = '';
    tr.dataset.tenHang = '';
    tr.dataset.maLo = '';
    tr.dataset.tkNo = '131';
    tr.dataset.tkCo = '5111';
    tr.dataset.soLuong = 1;
    tr.dataset.weight = 0; 
    tr.dataset.donGia = 0; 
    tr.dataset.vatRate = 10;
    tr.dataset.vatVal = 0;
    tr.dataset.dienGiaiThue = '';
    tr.dataset.tkVat = '33311';
    tr.dataset.temLot = '';
    tr.dataset.lotThuc = '';
    tr.dataset.ghiChu = '';
    tr.dataset.lyDoXuat = document.getElementById('px_ly_do').value || document.getElementById('ly_do_thu_chi').value || '';
    tr.dataset.nvGiao = '';
    tr.dataset.coa = '';
    tr.dataset.sv = '';
    tr.dataset.ph = '';
    tr.dataset.phiVc = 0; tr.dataset.phiBb = 0; tr.dataset.phiCl = 0; tr.dataset.phiHh = 0;

    renderRowContent(rowIndex);
    
    let curIdx = rowIndex;
    rowIndex++;
    updateSummaryRow();

    setTimeout(() => {
        let inpSearch = tr.querySelector('.input-prod-search');
        if (inpSearch) inpSearch.focus();
    }, 100);

    return curIdx;
}

function duplicateRow(idx) {
    if (isViewOnly) return;
    const sourceRow = document.getElementById(`row_${idx}`);
    if (!sourceRow) return;

    let newIdx = addNewRow(idx);
    const targetRow = document.getElementById(`row_${newIdx}`);
    if (!targetRow) return;

    targetRow.dataset.maHang = sourceRow.dataset.maHang || '';
    targetRow.dataset.tenHang = sourceRow.dataset.tenHang || '';
    targetRow.dataset.maLo = sourceRow.dataset.maLo || '';
    targetRow.dataset.tkNo = sourceRow.dataset.tkNo || '131';
    targetRow.dataset.tkCo = sourceRow.dataset.tkCo || '5111';
    targetRow.dataset.soLuong = sourceRow.dataset.soLuong || 1;
    if (sourceRow.dataset.fixedKg !== undefined) targetRow.dataset.fixedKg = sourceRow.dataset.fixedKg;
    targetRow.dataset.weight = sourceRow.dataset.weight || 0;
    targetRow.dataset.donGia = sourceRow.dataset.donGia || 0;
    targetRow.dataset.vatRate = sourceRow.dataset.vatRate || 10;
    targetRow.dataset.vatVal = sourceRow.dataset.vatVal || 0;
    targetRow.dataset.dienGiaiThue = sourceRow.dataset.dienGiaiThue || '';
    targetRow.dataset.tkVat = sourceRow.dataset.tkVat || '33311';
    targetRow.dataset.temLot = sourceRow.dataset.temLot || '';
    targetRow.dataset.lotThuc = sourceRow.dataset.lotThuc || '';
    targetRow.dataset.ghiChu = sourceRow.dataset.ghiChu || '';
    targetRow.dataset.lyDoXuat = sourceRow.dataset.lyDoXuat || document.getElementById('px_ly_do').value || '';
    targetRow.dataset.nvGiao = sourceRow.dataset.nvGiao || '';
    targetRow.dataset.coa = sourceRow.dataset.coa || '';
    targetRow.dataset.sv = sourceRow.dataset.sv || '';
    targetRow.dataset.ph = sourceRow.dataset.ph || '';
    targetRow.dataset.phiVc = sourceRow.dataset.phiVc || 0;
    targetRow.dataset.phiBb = sourceRow.dataset.phiBb || 0;
    targetRow.dataset.phiCl = sourceRow.dataset.phiCl || 0;
    targetRow.dataset.phiHh = sourceRow.dataset.phiHh || 0;

    renderRowContent(newIdx);
    calculateGrandTotal();
}

function highlightGridRow(idx) {
    selectedGridRowIndex = idx;
    document.querySelectorAll('#gridBody tr').forEach(r => r.classList.remove('selected-grid-row'));
    let target = document.getElementById(`row_${idx}`);
    if (target) target.classList.add('selected-grid-row');
}

function renderRowContent(idx) {
    const tr = document.getElementById(`row_${idx}`);
    if (!tr) return;

    let dis = isViewOnly ? 'readonly disabled' : '';
    let actionButtons = isViewOnly ? '' : `
        <div class="d-flex align-items-center justify-content-center gap-1">
            <button type="button" class="btn btn-sm btn-link text-primary p-0" onclick="addNewRow(${idx})" title="Chèn dòng"><i class="fa-solid fa-plus"></i></button>
            <button type="button" class="btn btn-sm btn-link text-info p-0" onclick="duplicateRow(${idx})" title="Nhân bản"><i class="fa-solid fa-copy"></i></button>
            <button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="removeRow(${idx})" title="Xóa"><i class="fa-solid fa-xmark"></i></button>
        </div>`;

    let currentKgVal = tr.dataset.calculatedKg || tr.dataset.fixedKg || 0;

    let hiddenFields = `
        <input type="hidden" name="items[${idx}][khoi_luong_kg]" class="input-kg-hidden" value="${currentKgVal}">
        <input type="hidden" name="items[${idx}][thanh_tien]" class="input-thanhtien-hidden" value="${tr.dataset.calculatedTotal || tr.dataset.fixedThanhTien || 0}">
        <input type="hidden" name="items[${idx}][tien_thue_vat]" class="input-thue-hidden" value="${tr.dataset.calculatedVat || tr.dataset.vatVal || 0}">
        <input type="hidden" name="items[${idx}][vat_rate]" class="input-vatrate-hidden" value="${tr.dataset.vatRate || 10}">
    `;

    let html = '';
    if (currentActiveTab === 1) { 
        html = `
            <td class="text-center bg-light">${idx + 1}</td>
            <td class="position-relative">
                ${hiddenFields}
                <input type="hidden" name="items[${idx}][ma_hang]" class="input-ma-hang-hidden" value="${escapeHtml(tr.dataset.maHang)}">
                <input type="text" class="misa-input input-prod-search fw-bold" value="${escapeHtml(tr.dataset.maHang)}" placeholder="Gõ mã/tên..." ${dis} onkeyup="filterProductList(${idx}, this.value)" onfocus="filterProductList(${idx}, this.value)">
                <div class="search-results d-none" id="prod_res_${idx}"></div>
            </td>
            <td><input type="text" name="items[${idx}][ten_hang_custom]" class="misa-input input-ten-hang fw-semibold" value="${escapeHtml(tr.dataset.tenHang)}" ${dis} placeholder="Sửa tên hàng..." oninput="tr.dataset.tenHang=this.value; updateDienGiaiThue(${idx});"></td>
            <td>
                <select name="items[${idx}][tk_no]" class="misa-input text-center fw-bold font-mono" ${dis} onchange="tr.dataset.tkNo=this.value">
                    ${getAccountOptionsHtml(tr.dataset.tkNo || '131')}
                </select>
            </td>
            <td>
                <select name="items[${idx}][tk_co]" class="misa-input text-center fw-bold font-mono" ${dis} onchange="tr.dataset.tkCo=this.value">
                    ${getAccountOptionsHtml(tr.dataset.tkCo || '5111')}
                </select>
            </td>
            <td><input type="text" class="misa-input text-center" value="kg" readonly></td>
            <td><input type="number" name="items[${idx}][so_luong]" class="misa-input text-center input-qty fw-bold text-success" value="${escapeHtml(tr.dataset.soLuong)}" ${dis} min="0" oninput="updateQty(${idx}, this.value)"></td>
            <td><input type="number" step="0.01" class="misa-input text-end input-kg fw-bold text-primary" value="${escapeHtml(currentKgVal)}" ${dis} oninput="updateKg(${idx}, this.value)"></td>
            <td><input type="number" step="0.01" name="items[${idx}][don_gia]" class="misa-input text-end input-price fw-bold" value="${escapeHtml(tr.dataset.donGia)}" ${dis} oninput="updatePrice(${idx}, this.value)"></td>
            <td><input type="text" class="misa-input text-end row-total-display bg-light text-primary fw-bold" readonly value="0"></td>
            <td>
                <select name="items[${idx}][ma_lo]" class="misa-input select-lo fw-bold text-danger" ${dis} onchange="onSelectBatch(${idx}, this)">
                    <option value="${escapeHtml(tr.dataset.maLo)}">${tr.dataset.maLo ? 'Lô: ' + escapeHtml(tr.dataset.maLo) : 'Chọn TP trước...'}</option>
                </select>
            </td>
            <td><input type="text" name="items[${idx}][ly_do_xuat]" class="misa-input" value="${escapeHtml(tr.dataset.lyDoXuat)}" ${dis} placeholder="Lý do xuất..." oninput="tr.dataset.lyDoXuat=this.value"></td>
            <td><input type="text" name="items[${idx}][tem_lot_nsx]" class="misa-input" value="${escapeHtml(tr.dataset.temLot)}" ${dis} placeholder="Tem Lot" oninput="tr.dataset.temLot=this.value"></td>
            <td><input type="text" name="items[${idx}][lot_nsx_thuc]" class="misa-input" value="${escapeHtml(tr.dataset.lotThuc)}" ${dis} placeholder="Lot thực" oninput="tr.dataset.lotThuc=this.value"></td>
            <td><input type="text" name="items[${idx}][ghi_chu_dong]" class="misa-input" value="${escapeHtml(tr.dataset.ghiChu)}" ${dis} placeholder="Ghi chú" oninput="tr.dataset.ghiChu=this.value"></td>
            <td><input type="text" name="items[${idx}][nv_giao_hang]" class="misa-input" value="${escapeHtml(tr.dataset.nvGiao)}" ${dis} placeholder="NV giao" oninput="tr.dataset.nvGiao=this.value"></td>
            <td><input type="text" name="items[${idx}][coa_status]" class="misa-input text-center fw-bold" value="${escapeHtml(tr.dataset.coa)}" ${dis} placeholder="COA" oninput="tr.dataset.coa=this.value"></td>
            <td><input type="text" name="items[${idx}][s_and_v]" class="misa-input text-center fw-bold" value="${escapeHtml(tr.dataset.sv)}" ${dis} placeholder="S&V" oninput="tr.dataset.sv=this.value"></td>
            <td><input type="text" name="items[${idx}][ph]" class="misa-input text-center fw-bold text-success" value="${escapeHtml(tr.dataset.ph)}" ${dis} placeholder="PH" oninput="tr.dataset.ph=this.value"></td>
            <td class="text-center">${actionButtons}</td>
        `;
    } else if (currentActiveTab === 2) { 
        html = `
            <td class="text-center bg-light">${idx + 1}</td>
            <td>
                ${hiddenFields}
                <input type="text" class="misa-input bg-light fw-bold" value="${escapeHtml(tr.dataset.maHang)}" readonly>
            </td>
            <td><input type="text" class="misa-input bg-light fw-semibold" value="${escapeHtml(tr.dataset.tenHang)}" readonly></td>
            <td><input type="text" class="misa-input" value="${escapeHtml(tr.dataset.dienGiaiThue)}" ${dis} oninput="tr.dataset.dienGiaiThue=this.value"></td>
            <td>
                <select class="misa-input text-center fw-bold text-danger select-vat-rate" ${dis} onchange="updateVatRate(${idx}, this.value)">
                    <option value="0" ${tr.dataset.vatRate == 0 ? 'selected' : ''}>0%</option>
                    <option value="8" ${tr.dataset.vatRate == 8 ? 'selected' : ''}>8%</option>
                    <option value="10" ${tr.dataset.vatRate == 10 ? 'selected' : ''}>10%</option>
                </select>
            </td>
            <td><input type="text" class="misa-input text-end bg-light fw-bold text-primary input-vat-val" value="${Math.round(tr.dataset.vatVal || 0).toLocaleString('vi-VN')}" readonly></td>
            <td><input type="text" class="misa-input text-center fw-bold" value="${escapeHtml(tr.dataset.tkVat)}" ${dis} oninput="tr.dataset.tkVat=this.value"></td>
            <td class="text-center">${actionButtons}</td>
        `;
    } else if (currentActiveTab === 3) { 
        html = `
            <td class="text-center bg-light">${idx + 1}</td>
            <td>${hiddenFields}<input type="text" class="misa-input bg-light fw-bold" value="${escapeHtml(tr.dataset.maHang)}" readonly></td>
            <td><input type="text" class="misa-input bg-light fw-semibold" value="${escapeHtml(tr.dataset.tenHang)}" readonly></td>
            <td><input type="text" class="misa-input text-center" value="KHO_TP" readonly></td>
            <td><input type="text" class="misa-input text-center" value="632" readonly></td>
            <td><input type="text" class="misa-input text-center" value="155" readonly></td>
            <td><input type="text" class="misa-input text-end" value="0" ${dis}></td>
            <td><input type="text" class="misa-input text-end" value="0" readonly></td>
            <td class="text-center">${actionButtons}</td>
        `;
    } else if (currentActiveTab === 4) { 
        html = `
            <td class="text-center bg-light">${idx + 1}</td>
            <td>${hiddenFields}<input type="text" class="misa-input bg-light fw-bold" value="${escapeHtml(tr.dataset.maHang)}" readonly></td>
            <td><input type="text" class="misa-input bg-light fw-semibold" value="${escapeHtml(tr.dataset.tenHang)}" readonly></td>
            <td><input type="text" class="misa-input" value="Doanh thu bán hàng" ${dis}></td>
            <td><input type="text" class="misa-input" value="Khối kinh doanh" ${dis}></td>
            <td class="text-center">${actionButtons}</td>
        `;
    } else { 
        html = `
            <td class="text-center bg-light">${idx + 1}</td>
            <td>${hiddenFields}<input type="text" class="misa-input bg-light fw-bold" value="${escapeHtml(tr.dataset.maHang)}" readonly></td>
            <td><input type="text" class="misa-input bg-light fw-semibold" value="${escapeHtml(tr.dataset.tenHang)}" readonly></td>
            <td><input type="number" step="0.01" name="items[${idx}][chi_phi_vc]" class="misa-input text-end" value="${escapeHtml(tr.dataset.phiVc)}" ${dis} oninput="tr.dataset.phiVc=this.value"></td>
            <td><input type="number" step="0.01" name="items[${idx}][chi_phi_bb]" class="misa-input text-end" value="${escapeHtml(tr.dataset.phiBb)}" ${dis} oninput="tr.dataset.phiBb=this.value"></td>
            <td><input type="number" step="0.01" name="items[${idx}][chi_phi_cl]" class="misa-input text-end" value="${escapeHtml(tr.dataset.phiCl)}" ${dis} oninput="tr.dataset.phiCl=this.value"></td>
            <td><input type="number" step="0.01" name="items[${idx}][chi_phi_hh]" class="misa-input text-end" value="${escapeHtml(tr.dataset.phiHh)}" ${dis} oninput="tr.dataset.phiHh=this.value"></td>
            <td class="text-center">${actionButtons}</td>
        `;
    }

    tr.innerHTML = html;

    if (currentActiveTab === 1 && tr.dataset.maHang) {
        loadBatchOptionsForRow(idx, tr.dataset.maHang);
    }

    calculateRow(idx);
}

function updateQty(idx, val) {
    const tr = document.getElementById(`row_${idx}`);
    if (!tr) return;
    tr.dataset.soLuong = parseFloat(val) || 0;
    delete tr.dataset.fixedKg;
    delete tr.dataset.fixedThanhTien;
    calculateRow(idx);
}

function updateKg(idx, val) {
    const tr = document.getElementById(`row_${idx}`);
    if (!tr) return;
    tr.dataset.fixedKg = parseFloat(val) || 0;
    delete tr.dataset.fixedThanhTien;
    calculateRow(idx);
}

function updatePrice(idx, val) {
    const tr = document.getElementById(`row_${idx}`);
    if (!tr) return;
    tr.dataset.donGia = parseFloat(val) || 0;
    delete tr.dataset.fixedThanhTien;
    calculateRow(idx);
}

function updateVatRate(idx, val) {
    const tr = document.getElementById(`row_${idx}`);
    if (!tr) return;
    tr.dataset.vatRate = parseFloat(val) || 0;
    let inputVatRateHidden = tr.querySelector('.input-vatrate-hidden');
    if (inputVatRateHidden) inputVatRateHidden.value = tr.dataset.vatRate;
    calculateRow(idx);
}

function renderGridRowsForCurrentTab() {
    document.querySelectorAll('#gridBody tr').forEach(tr => {
        let idParts = tr.id.split('_');
        if (idParts.length === 2) {
            renderRowContent(parseInt(idParts[1]));
        }
    });
}

function updateDienGiaiThue(idx) {
    const tr = document.getElementById(`row_${idx}`);
    if(tr) tr.dataset.dienGiaiThue = "Thuế GTGT - " + tr.dataset.tenHang;
}

function filterProductList(idx, keyword) {
    if (isViewOnly) return;
    const resBox = document.getElementById(`prod_res_${idx}`);
    if (!resBox) return;
    const key = keyword.toLowerCase().trim();
    resBox.innerHTML = '';

    const filtered = customerProducts.filter(p => {
        const ma = String(p.ma_hang || '').toLowerCase();
        const ten = String(p.ten_hang || '').toLowerCase();
        return ma.includes(key) || ten.includes(key);
    });

    if (filtered.length === 0) {
        resBox.innerHTML = '<div class="p-2 text-muted small">Không tìm thấy thành phẩm</div>';
    } else {
        filtered.forEach(p => {
            const div = document.createElement('div');
            div.className = 'search-item d-flex justify-content-between align-items-center';
            let tagBadge = p.is_quoted == 1 ? '⭐[HĐ]' : '📦[DM]';
            
            div.innerHTML = `<div><small class="text-primary">${tagBadge}</small> <strong>${escapeHtml(String(p.ma_hang).trim())}</strong> - ${escapeHtml(p.ten_hang || '')}</div>`;
            div.onclick = () => {
                selectProductItem(idx, p);
                resBox.classList.add('d-none');
            };
            resBox.appendChild(div);
        });
    }
    resBox.classList.remove('d-none');
}

function selectProductItem(idx, prodMeta) {
    const tr = document.getElementById(`row_${idx}`);
    if (!tr) return;

    const codeClean = String(prodMeta.ma_hang).trim();
    tr.dataset.maHang = codeClean;
    tr.dataset.tenHang = prodMeta.ten_hang || '';
    tr.dataset.weight = prodMeta.trong_luong || 0;
    delete tr.dataset.fixedKg;
    delete tr.dataset.fixedThanhTien;
    tr.dataset.dienGiaiThue = "Thuế GTGT - " + (prodMeta.ten_hang || '');
    tr.dataset.donGia = prodMeta.don_gia_co_ban || 0;
    tr.dataset.phiVc = prodMeta.phi_van_chuyen || 0;
    tr.dataset.phiBb = prodMeta.phi_bao_bi || 0;
    tr.dataset.phiCl = prodMeta.phi_cot_loi || 0;
    tr.dataset.phiHh = prodMeta.phi_hoa_hong || 0;

    renderRowContent(idx);
}

function loadBatchOptionsForRow(idx, codeClean) {
    const trCurrent = document.getElementById(`row_${idx}`);
    const selLo = trCurrent ? trCurrent.querySelector('.select-lo') : null;
    if (!selLo) return;

    let savedBatch = trCurrent.dataset.maLo || '';

    if (isViewOnly) {
        if (savedBatch) {
            selLo.innerHTML = `<option value="${escapeHtml(savedBatch)}" selected>Lô: ${escapeHtml(savedBatch)}</option>`;
        } else {
            selLo.innerHTML = `<option value="">---</option>`;
        }
        selLo.disabled = true;
        return;
    }

    fetch("?get_batches=" + encodeURIComponent(codeClean))
    .then(r => r.json()).then(data => {
        selLo.innerHTML = '<option value="">-- Chọn lô --</option>';
        let batchFound = false;
        
        if (Array.isArray(data) && data.length > 0) {
            data.forEach(i => {
                let selected = (savedBatch === i.ma_lo) ? 'selected' : '';
                if (savedBatch === i.ma_lo) batchFound = true;
                selLo.innerHTML += `<option value="${escapeHtml(i.ma_lo)}" data-stock="${i.so_kien}" data-weight="${i.trong_luong}" ${selected}>Lô: ${escapeHtml(i.ma_lo)} (Tồn: ${parseFloat(i.so_kien).toFixed(0)})</option>`;
            });

            if (savedBatch && !batchFound) {
                selLo.innerHTML += `<option value="${escapeHtml(savedBatch)}" selected>Lô: ${escapeHtml(savedBatch)}</option>`;
            }

            selLo.disabled = false;
            
            if (!savedBatch && selLo.options.length > 1) {
                selLo.selectedIndex = 1;
                onSelectBatch(idx, selLo);
            }
        } else {
            if (savedBatch) {
                selLo.innerHTML = `<option value="${escapeHtml(savedBatch)}" selected>Lô: ${escapeHtml(savedBatch)}</option>`;
                selLo.disabled = false;
            } else {
                selLo.innerHTML = '<option value="">HẾT HÀNG</option>';
                selLo.disabled = false;
            }
        }
    })
    .catch(() => {
        if (savedBatch) {
            selLo.innerHTML = `<option value="${escapeHtml(savedBatch)}" selected>Lô: ${escapeHtml(savedBatch)}</option>`;
        }
    });
}

function onSelectBatch(idx, sel) {
    const tr = document.getElementById(`row_${idx}`);
    if (!tr) return;
    tr.dataset.maLo = sel.value;
    const opt = sel.selectedOptions[0];
    if (opt && opt.value) {
        tr.dataset.stock = opt.dataset.stock || 0;
        if (parseFloat(opt.dataset.weight) > 0) {
            tr.dataset.weight = opt.dataset.weight;
        }
    }
    calculateRow(idx);
}

function calculateRow(idx) {
    const tr = document.getElementById(`row_${idx}`);
    if(!tr) return;

    let rowKg = 0;
    let rowTotal = 0;

    if (tr.dataset.fixedKg !== undefined) {
        rowKg = parseFloat(tr.dataset.fixedKg) || 0;
    } else {
        let qtyKien = parseFloat(tr.dataset.soLuong) || 0;
        let wUnit = parseFloat(tr.dataset.weight) || 0;
        rowKg = qtyKien * wUnit;
    }

    if (tr.dataset.fixedThanhTien !== undefined) {
        rowTotal = parseFloat(tr.dataset.fixedThanhTien) || 0;
    } else {
        let giaBanPerKg = parseFloat(tr.dataset.donGia) || 0;
        rowTotal = rowKg * giaBanPerKg;
    }

    let vatRate = parseFloat(tr.dataset.vatRate) || 0;
    let vatVal = rowTotal * (vatRate / 100);
        
    tr.dataset.calculatedKg = rowKg;
    tr.dataset.calculatedTotal = rowTotal;
    tr.dataset.calculatedVat = vatVal;

    let inpKgHidden = tr.querySelector('.input-kg-hidden');
    if (inpKgHidden) inpKgHidden.value = rowKg;

    let inpTotalHidden = tr.querySelector('.input-thanhtien-hidden');
    if (inpTotalHidden) inpTotalHidden.value = rowTotal;

    let inpVatHidden = tr.querySelector('.input-thue-hidden');
    if (inpVatHidden) inpVatHidden.value = vatVal;

    let inputTotalDisp = tr.querySelector('.row-total-display');
    if (inputTotalDisp) inputTotalDisp.value = Math.round(rowTotal).toLocaleString('vi-VN');

    let inputVatDisp = tr.querySelector('.input-vat-val');
    if (inputVatDisp) inputVatDisp.value = Math.round(vatVal).toLocaleString('vi-VN');

    calculateGrandTotal();
}

function calculateGrandTotal() {
    let totalKien = 0;
    let totalKg = 0;
    let totalMoneyBeforeVat = 0;
    let totalVat = 0;

    document.querySelectorAll('#gridBody tr').forEach(tr => {
        let qtyKien = parseFloat(tr.dataset.soLuong) || 0;
        let kg = parseFloat(tr.dataset.calculatedKg) || parseFloat(tr.dataset.fixedKg) || 0;
        let money = parseFloat(tr.dataset.calculatedTotal) || parseFloat(tr.dataset.fixedThanhTien) || 0;
        let vatVal = parseFloat(tr.dataset.calculatedVat) || parseFloat(tr.dataset.vatVal) || 0;

        totalKien += qtyKien;
        totalKg += kg;
        totalMoneyBeforeVat += money;
        totalVat += vatVal;
    });

    let grandTotalMoney = totalMoneyBeforeVat + totalVat;

    document.getElementById('lbl_tong_kien').innerText = totalKien;
    document.getElementById('lbl_tong_kg').innerText = totalKg.toFixed(2);
    document.getElementById('lbl_tong_tien').innerText = Math.round(totalMoneyBeforeVat).toLocaleString('vi-VN');

    document.getElementById('total_money_before_vat').innerText = Math.round(totalMoneyBeforeVat).toLocaleString('vi-VN');
    document.getElementById('total_vat_display').innerText = Math.round(totalVat).toLocaleString('vi-VN');
    document.getElementById('total_money_display').innerText = Math.round(grandTotalMoney).toLocaleString('vi-VN');
    
    let inputHanMuc = document.getElementById('han_muc_toi_da');
    if (currentCustomerCreditLimit > 0) {
        let expectedTotalDebt = currentCustomerCurrentDebt + grandTotalMoney;
        if (expectedTotalDebt > currentCustomerCreditLimit) {
            inputHanMuc.classList.add('bg-credit-exceeded');
            inputHanMuc.title = `CẢNH BÁO VƯỢT HẠN MỨC! Dự kiến tổng nợ: ${expectedTotalDebt.toLocaleString('vi-VN')} VNĐ / Hạn mức: ${currentCustomerCreditLimit.toLocaleString('vi-VN')} VNĐ`;
        } else {
            inputHanMuc.classList.remove('bg-credit-exceeded');
            inputHanMuc.title = '';
        }
    } else {
        inputHanMuc.classList.remove('bg-credit-exceeded');
        inputHanMuc.title = '';
    }

    updateSummaryRow();
}

function updateSummaryRow() {
    document.getElementById('lbl_so_dong').innerText = document.querySelectorAll('#gridBody tr').length;
}

function removeRow(idx) {
    if (isViewOnly) return;
    const row = document.getElementById(`row_${idx}`);
    if(row) {
        row.remove();
        if (selectedGridRowIndex === idx) selectedGridRowIndex = null;
        calculateGrandTotal();
    }
}

function checkCongNo() {
    let khName = document.getElementById('ten_khach_hang_display').value || document.getElementById('kh_search').value;
    if (!khName) { Swal.fire('Thông báo', 'Vui lòng chọn khách hàng trước!', 'info'); return; }
    let duNo = document.getElementById('tong_du_no').value;
    let quaHan = document.getElementById('tong_no_qua_han_display').value;
    let hanMuc = document.getElementById('han_muc_toi_da').value;
    
    Swal.fire({
        title: `Công nợ khách hàng: ${escapeHtml(khName)}`,
        html: `<div class="text-start">
            - Hạn mức nợ cho phép: <b>${escapeHtml(hanMuc)}</b><br>
            - Tổng dư nợ hiện tại: <b>${escapeHtml(duNo)}</b><br>
            - Nợ quá hạn quy định: <b class="text-danger">${escapeHtml(quaHan)}</b>
        </div>`,
        icon: currentCustomerOverdue > 0 ? 'warning' : 'info'
    });
}

function exportWordDoc(maPhieuParam) {
    const maPhieu = maPhieuParam || document.getElementById('so_chung_tu').value || activeSelectedMaPhieu;
    if(!maPhieu) { alert('Vui lòng chọn hoặc lập một phiếu bán hàng!'); return; }
    const printType = document.querySelector('input[name="loai_in_word"]:checked') ? 
                        document.querySelector('input[name="loai_in_word"]:checked').value : 'ban_hang';
    window.open(`print_export.php?ma_phieu=${encodeURIComponent(maPhieu)}&type=${encodeURIComponent(printType)}`, '_blank');
}

function submitExport(trangThai) {
    if (isViewOnly) return;
    const form = document.getElementById('formExport');

    if (currentActiveTab !== 1) {
        switchTab(1, document.querySelectorAll('.misa-tab')[0]);
    }
    
    const rows = document.querySelectorAll('#gridBody tr');
    if(rows.length === 0) {
        Swal.fire('Lỗi trống', 'Vui lòng thêm ít nhất một dòng sản phẩm!', 'error');
        return;
    }

    const maKhCheck = document.getElementById('ma_kh_hidden').value.trim();
    if (!maKhCheck) {
        Swal.fire('Thiếu thông tin', 'Vui lòng chọn đối tác Khách hàng!', 'warning');
        document.getElementById('kh_search').focus();
        return;
    }

    const soChungTuVal = document.getElementById('so_chung_tu').value.trim();
    if (!soChungTuVal) {
        Swal.fire('Thiếu thông tin', 'Vui lòng nhập số chứng từ!', 'warning');
        document.getElementById('so_chung_tu').focus();
        return;
    }

    const isEditMode = form.querySelector('input[name="action_edit"]') !== null;
    let formData = new FormData(form);
    formData.append('trang_thai', trangThai); // 1: Ghi sổ & Xuất kho, 0: Chờ xuất kho

    let actionName = trangThai === 1 ? 'Cất (Ghi sổ & Xuất kho)' : 'Cất (Chờ xuất kho)';
    let alertTitle = isEditMode ? `Xác nhận cập nhật và ${actionName}?` : `Xác nhận ${actionName}?`;
    let alertText = trangThai === 1 
        ? 'Hệ thống sẽ thực hiện ghi nhận xuất kho chính thức, cập nhật sổ cái Misa và ghi nhận sổ công nợ.' 
        : 'Hệ thống sẽ lưu lại chứng từ ở trạng thái chờ xuất kho.';

    Swal.fire({
        title: alertTitle,
        text: alertText,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#2563eb',
        confirmButtonText: 'Đồng ý'
    }).then((res) => {
        if(res.isConfirmed) {
            fetch("", { method: 'POST', body: formData })
            .then(r => r.json()).then(data => {
                if(data.status === 'success') {
                    Swal.fire({
                        title: 'Thành công!',
                        text: data.msg,
                        icon: 'success',
                        timer: 2000,
                        showConfirmButton: false
                    });
                    
                    let formEl = document.getElementById('formExport');
                    let actionInput = formEl.querySelector('input[name="action_export"]');
                    if (actionInput) actionInput.name = "action_edit";
                    
                    document.getElementById('btnModalEdit').disabled = false;
                    document.getElementById('btnModalSave').disabled = false;
                    let btnSaveDraft = document.getElementById('btnModalSaveDraft');
                    if (btnSaveDraft) btnSaveDraft.disabled = false;

                    if (typeof table !== 'undefined' && table.ajax) {
                        table.ajax.reload(null, false);
                    } else {
                        setTimeout(() => { location.reload(); }, 1200);
                    }
                } else {
                    Swal.fire('Lỗi nghiệp vụ', data.msg, 'error');
                }
            })
            .catch(() => {
                Swal.fire('Lỗi kết nối', 'Không thể kết nối đến máy chủ!', 'error');
            });
        }
    });
}

function xoaPhieuHienTai() {
    let maPhieu = document.getElementById('so_chung_tu').value || activeSelectedMaPhieu;
    if (!maPhieu) {
        Swal.fire('Thông báo', 'Không xác định được mã phiếu để xóa!', 'warning');
        return;
    }

    Swal.fire({
        title: 'Xác nhận xóa phiếu bán hàng này?',
        text: `Bạn có chắc chắn muốn xóa vĩnh viễn phiếu [${maPhieu}] khỏi hệ thống không? Hành động này không thể hoàn tác!`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        confirmButtonText: 'Đồng ý xóa',
        cancelButtonText: 'Hủy bỏ'
    }).then((result) => {
        if (result.isConfirmed) {
            let formData = new FormData();
            formData.append('action_delete', '1');
            formData.append('ma_phieu', maPhieu);

            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    Swal.fire({
                        title: 'Đã xóa!',
                        text: data.msg,
                        icon: 'success',
                        timer: 1500,
                        showConfirmButton: false
                    });
                    modalMisaObj.hide();
                    setTimeout(() => { location.reload(); }, 1200);
                } else {
                    Swal.fire('Lỗi', data.msg, 'error');
                }
            })
            .catch(() => {
                Swal.fire('Lỗi kết nối', 'Không thể kết nối đến máy chủ để xóa!', 'error');
            });
        }
    });
}
</script>
</body>
</html>