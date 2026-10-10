<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Màn hình: Quản Lý Hàng Bán Bị Trả Lại (Chuẩn MISA - Đồng bộ Ngày hạch toán & Ngày chứng từ)
 * File: hang_tra_lai.php
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = basename(__FILE__);
$user_id   = $_SESSION['user_id'] ?? 0;
$user_name = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? 'Kế toán kho';

// Tự động kiểm tra và bổ sung các cột còn thiếu vào bảng nhat_ky_hang_tra_lai
try {
    $chkCol = $pdo->query("SHOW COLUMNS FROM nhat_ky_hang_tra_lai LIKE 'ten_sp'");
    if ($chkCol->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_hang_tra_lai ADD COLUMN ten_sp VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER ma_sp");
    }
    $chkTax = $pdo->query("SHOW COLUMNS FROM nhat_ky_hang_tra_lai LIKE 'ty_le_thue'");
    if ($chkTax->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_hang_tra_lai ADD COLUMN ty_le_thue DECIMAL(5,2) DEFAULT 0.00 AFTER don_gia_xuat, ADD COLUMN tien_thue DECIMAL(15,2) DEFAULT 0.00 AFTER ty_le_thue");
    }
    $chkHd = $pdo->query("SHOW COLUMNS FROM nhat_ky_hang_tra_lai LIKE 'mau_so_hd'");
    if ($chkHd->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_hang_tra_lai ADD COLUMN mau_so_hd VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER so_hoa_don, ADD COLUMN ky_hieu_hd VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER mau_so_hd, ADD COLUMN ngay_hoa_don DATE NULL AFTER ky_hieu_hd");
    }
    $chkTkTra = $pdo->query("SHOW COLUMNS FROM nhat_ky_hang_tra_lai LIKE 'tk_tra_lai'");
    if ($chkTkTra->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_hang_tra_lai ADD COLUMN tk_tra_lai VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT '5212' AFTER tong_tien_hoan");
    }
    $chkTkCn = $pdo->query("SHOW COLUMNS FROM nhat_ky_hang_tra_lai LIKE 'tk_cong_no'");
    if ($chkTkCn->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_hang_tra_lai ADD COLUMN tk_cong_no VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT '131' AFTER tk_tra_lai");
    }
    $chkNgayCt = $pdo->query("SHOW COLUMNS FROM nhat_ky_hang_tra_lai LIKE 'ngay_chung_tu'");
    if ($chkNgayCt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_hang_tra_lai ADD COLUMN ngay_chung_tu DATE NULL AFTER ngay_tra");
    }
} catch (Exception $e) {}

// Lấy danh sách tài khoản kế toán
$list_tk = [];
try {
    $stmt_tk = $pdo->query("SELECT so_hieu_tk, ten_tai_khoan FROM danh_muc_tai_khoan WHERE la_tai_khoan_chi_tiet = 1 ORDER BY so_hieu_tk ASC");
    $list_tk = $stmt_tk->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {
    $list_tk = [];
}

// ==========================================
// 1. ENDPOINT AJAX: TÌM KIẾM KHÁCH HÀNG
// ==========================================
if (isset($_GET['search_khach_hang'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    $term = trim($_GET['search_khach_hang']);
    try {
        $stmt = $pdo->prepare("SELECT ma_kh, ten_khach_hang, dia_chi_dkkd, ma_so_thue FROM danh_muc_khach_hang WHERE ma_kh LIKE ? OR ten_khach_hang LIKE ? LIMIT 15");
        $stmt->execute(["%$term%", "%$term%"]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode($results, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 2. ENDPOINT AJAX: LẤY CHI TIẾT PHIẾU XUẤT GỐC (BH...)
// ==========================================
if (isset($_GET['get_phieu_xuat_info'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_phieu = trim($_GET['get_phieu_xuat_info']);
    try {
        $sql = "SELECT nk.*, COALESCE(NULLIF(TRIM(nk.ten_sp), ''), tp.ten_hang, 'Keo AMIBOND') AS ten_hang,
                    MAX(kh.ma_kh) AS ma_kh_chuan, MAX(kh.ma_so_thue) AS ma_so_thue, MAX(kh.dia_chi_dkkd) AS dia_chi_kh
                FROM nhat_ky_xuat_kho nk
                LEFT JOIN danh_muc_thanh_pham tp ON 
                    (CASE WHEN TRIM(nk.ma_sp) LIKE 'A%' THEN SUBSTRING(TRIM(nk.ma_sp), 2) ELSE TRIM(nk.ma_sp) END) COLLATE utf8mb4_unicode_ci = 
                    (CASE WHEN TRIM(tp.ma_hang) LIKE 'A%' THEN SUBSTRING(TRIM(tp.ma_hang), 2) ELSE TRIM(tp.ma_hang) END) COLLATE utf8mb4_unicode_ci
                LEFT JOIN danh_muc_khach_hang kh ON 
                    (TRIM(nk.khach_hang) COLLATE utf8mb4_unicode_ci = TRIM(kh.ten_khach_hang) COLLATE utf8mb4_unicode_ci
                     OR TRIM(nk.khach_hang) COLLATE utf8mb4_unicode_ci = TRIM(kh.ma_kh) COLLATE utf8mb4_unicode_ci)
                WHERE nk.ma_phieu = ?
                GROUP BY nk.id
                ORDER BY nk.id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ma_phieu]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode(['status' => 'success', 'data' => $rows], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 3. ENDPOINT AJAX: LẤY CHI TIẾT PHIẾU TRẢ HÀNG ĐỂ XEM / SỬA
// ==========================================
if (isset($_GET['get_detail_phieu_tra'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_phieu_tra = trim($_GET['get_detail_phieu_tra']);
    try {
        $sql = "SELECT th.*, COALESCE(NULLIF(TRIM(th.ten_sp), ''), tp.ten_hang, 'Keo AMIBOND') AS ten_hang_tp,
                    kh.ma_so_thue, kh.dia_chi_dkkd
                FROM nhat_ky_hang_tra_lai th
                LEFT JOIN danh_muc_thanh_pham tp ON CONVERT(TRIM(th.ma_sp) USING utf8mb4) = CONVERT(TRIM(tp.ma_hang) USING utf8mb4)
                LEFT JOIN danh_muc_khach_hang kh ON CONVERT(TRIM(th.ma_kh) USING utf8mb4) = CONVERT(TRIM(kh.ma_kh) USING utf8mb4)
                WHERE th.ma_phieu_tra = ?
                ORDER BY th.id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ma_phieu_tra]);
        $details = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode($details, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (isset($_GET['generate_new_codes'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $year_prefix = "BTL" . date('y'); 
    $stmt_phieu = $pdo->prepare("SELECT ma_phieu_tra FROM nhat_ky_hang_tra_lai WHERE ma_phieu_tra LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt_phieu->execute([$year_prefix . '%']);
    $last_phieu = $stmt_phieu->fetchColumn();

    $num = ($last_phieu) ? (int)substr($last_phieu, -5) + 1 : 1;
    $ma_phieu_moi = $year_prefix . '-' . str_pad($num, 5, '0', STR_PAD_LEFT); 

    echo json_encode(['ma_phieu_tra' => $ma_phieu_moi], JSON_UNESCAPED_UNICODE);
    exit;
}

// ==========================================
// 4. XỬ LÝ LƯU HOẶC CẬP NHẬT PHIẾU TRẢ HÀNG
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['action_save']) || isset($_POST['action_edit']))) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();
        
        $is_edit = isset($_POST['action_edit']);
        $old_ma_phieu_tra = trim($_POST['old_ma_phieu_tra'] ?? '');
        $ma_phieu_tra     = trim($_POST['ma_phieu_tra'] ?? ''); 
        if (empty($ma_phieu_tra)) throw new Exception("Vui lòng nhập số chứng từ / số phiếu trả hàng!");

        $ma_phieu_xuat_goc = trim($_POST['ma_phieu_xuat_goc'] ?? '');
        $ngay_tra          = trim($_POST['ngay_tra'] ?? date('Y-m-d'));
        $ngay_chung_tu     = trim($_POST['ngay_chung_tu'] ?? $ngay_tra);
        $ma_kh             = trim($_POST['ma_kh'] ?? '');
        $ten_khach_hang    = trim($_POST['ten_khach_hang'] ?? '');
        $ly_do_tra         = trim($_POST['ly_do_tra'] ?? '');
        $so_hoa_don        = trim($_POST['so_hoa_don'] ?? '');
        $mau_so_hd         = trim($_POST['mau_so_hd'] ?? '');
        $ky_hieu_hd        = trim($_POST['ky_hieu_hd'] ?? '');
        $ngay_hoa_don      = trim($_POST['ngay_hoa_don'] ?? $ngay_tra);
        $nguoi_lap_phieu   = trim($_POST['nguoi_lap_phieu'] ?? $user_name);
        $hinh_thuc_xu_ly   = trim($_POST['hinh_thuc_xu_ly'] ?? 'GIAM_TRU_CONG_NO');

        if (empty($ten_khach_hang) || empty($_POST['items'])) {
            throw new Exception("Vui lòng nhập đầy đủ thông tin khách hàng và sản phẩm trả lại!");
        }

        if ($is_edit) {
            $target_del = !empty($old_ma_phieu_tra) ? $old_ma_phieu_tra : $ma_phieu_tra;
            $pdo->prepare("DELETE FROM nhat_ky_hang_tra_lai WHERE ma_phieu_tra = ?")->execute([$target_del]);
            $pdo->prepare("DELETE FROM so_chi_tiet_cong_no WHERE so_chung_tu = ?")->execute([$target_del]);
        }

        $sql_insert = "INSERT INTO nhat_ky_hang_tra_lai 
            (ma_phieu_tra, ma_phieu_xuat_goc, so_hoa_don, mau_so_hd, ky_hieu_hd, ngay_hoa_don, ngay_tra, ngay_chung_tu, ma_kh, ten_khach_hang, ma_sp, ten_sp, ma_lo, so_kien_tra, khoi_luong_kg_tra, don_gia_xuat, ty_le_thue, tien_thue, tong_tien_hoan, tk_tra_lai, tk_cong_no, ly_do_tra, phan_loai_kho_nhap, nguoi_lap_phieu, trang_thai) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";
        $stmt_insert = $pdo->prepare($sql_insert);

        $tong_tien_hoan_phieu = 0;
        foreach ($_POST['items'] as $item) {
            $ma_sp          = trim($item['ma_sp'] ?? '');
            $ten_sp         = trim($item['ten_sp'] ?? '');
            $ma_lo          = trim($item['ma_lo'] ?? '');
            $so_kien        = (float)($item['so_kien_tra'] ?? 0);
            $kg_tra         = (float)($item['khoi_luong_kg_tra'] ?? 0);
            $don_gia        = (float)($item['don_gia_xuat'] ?? 0);
            $ty_le_thue     = (float)($item['ty_le_thue'] ?? 0);
            $tien_thue      = (float)($item['tien_thue'] ?? 0);
            $tong_tien_hoan = isset($item['tong_tien_hoan']) ? (float)$item['tong_tien_hoan'] : round(($kg_tra * $don_gia) + $tien_thue, 2);
            $tk_tra_lai     = trim($item['tk_tra_lai'] ?? '5212');
            $tk_cong_no     = trim($item['tk_cong_no'] ?? '131');
            $phan_loai_kho  = trim($item['phan_loai_kho_nhap'] ?? 'KHO_TAI_CHE');

            if (empty($ma_sp) || $kg_tra <= 0) continue;

            $tong_tien_hoan_phieu += $tong_tien_hoan;

            $stmt_insert->execute([
                $ma_phieu_tra, $ma_phieu_xuat_goc, $so_hoa_don, $mau_so_hd, $ky_hieu_hd, $ngay_hoa_don, $ngay_tra, $ngay_chung_tu, $ma_kh, $ten_khach_hang,
                $ma_sp, $ten_sp, $ma_lo, $so_kien, $kg_tra, $don_gia, $ty_le_thue, $tien_thue, $tong_tien_hoan,
                $tk_tra_lai, $tk_cong_no, $ly_do_tra, $phan_loai_kho, $nguoi_lap_phieu
            ]);
        }

        if ($tong_tien_hoan_phieu > 0 && $hinh_thuc_xu_ly === 'GIAM_TRU_CONG_NO') {
            $sql_cn = "INSERT INTO so_chi_tiet_cong_no (so_chung_tu, ngay_hach_toan, ngay_chung_tu, ma_doi_tuong, ten_doi_tuong, loai_doi_tuong, dien_giai, tk_cong_no, ps_no, ps_co, so_hoa_don, ngay_hoa_don)
                       VALUES (?, ?, ?, ?, ?, 'KH', ?, ?, 0, ?, ?, ?)";
            $stmt_cn = $pdo->prepare($sql_cn);
            $stmt_cn->execute([
                $ma_phieu_tra, $ngay_tra, $ngay_chung_tu, $ma_kh, $ten_khach_hang,
                "Giảm trừ công nợ do hàng bán bị trả lại theo chứng từ " . $ma_phieu_tra,
                '131', $tong_tien_hoan_phieu, $so_hoa_don, $ngay_tra
            ]);
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Lưu phiếu trả hàng [$ma_phieu_tra] thành công!", 'ma_phieu' => $ma_phieu_tra], JSON_UNESCAPED_UNICODE);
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
if ($from_date) { $where[] = "th.ngay_tra >= ?"; $params[] = $from_date; }
if ($to_date)   { $where[] = "th.ngay_tra <= ?"; $params[] = $to_date; }
$where_clause = implode(" AND ", $where);

$sql_kpi = "SELECT COUNT(DISTINCT th.ma_phieu_tra) as tong_so_phieu, SUM(th.khoi_luong_kg_tra) as tong_kg_tra, SUM(th.tong_tien_hoan) as tong_tien_hoan FROM nhat_ky_hang_tra_lai th WHERE $where_clause";
$stmt_kpi = $pdo->prepare($sql_kpi); $stmt_kpi->execute($params); $kpi_data = $stmt_kpi->fetch(PDO::FETCH_ASSOC);

$sql_list = "SELECT th.ma_phieu_tra, th.ngay_tra, th.ngay_chung_tu, th.ma_phieu_xuat_goc, th.so_hoa_don, th.mau_so_hd, th.ky_hieu_hd, th.ngay_hoa_don, th.ma_kh, th.ten_khach_hang, th.ly_do_tra, th.nguoi_lap_phieu,
                SUM(th.so_kien_tra) as tong_so_kien, SUM(th.khoi_luong_kg_tra) as tong_kg_phieu,
                SUM(th.tong_tien_hoan) as tong_tien_hoan_phieu,
                GROUP_CONCAT(DISTINCT th.ma_sp SEPARATOR ', ') as danh_sach_ma_sp,
                GROUP_CONCAT(DISTINCT th.ma_lo SEPARATOR ', ') as danh_sach_ma_lo
            FROM nhat_ky_hang_tra_lai th WHERE $where_clause
            GROUP BY th.ma_phieu_tra, th.ngay_tra, th.ngay_chung_tu, th.ma_phieu_xuat_goc, th.so_hoa_don, th.mau_so_hd, th.ky_hieu_hd, th.ngay_hoa_don, th.ma_kh, th.ten_khach_hang, th.ly_do_tra, th.nguoi_lap_phieu
            ORDER BY th.ngay_tra DESC, th.id DESC";
$stmt_list = $pdo->prepare($sql_list); $stmt_list->execute($params); $list_phieu = $stmt_list->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Quản Lý Hàng Bán Bị Trả Lại - Chuẩn MISA</title>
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

        .misa-form-header { padding: 6px 10px; background: #eef4fb; border-bottom: 1px solid #b5cde8; }
        .misa-doc-type-bar { display: flex; align-items: center; gap: 12px; margin-bottom: 6px; font-weight: 600; font-size: 12px; }
        
        .misa-box { border: 1px solid #a3bad9; background: #fff; padding: 6px; border-radius: 3px; position: relative; }
        .misa-box-title { position: absolute; top: -8px; left: 8px; background: #fff; padding: 0 4px; font-size: 10.5px; font-weight: bold; color: #003366; }
        
        .misa-field { display: flex; align-items: center; margin-bottom: 3px; position: relative; }
        .misa-field label { width: 95px; font-size: 11px; color: #000; flex-shrink: 0; }
        .misa-input { border: 1px solid #99bbe8; height: 21px; padding: 1px 4px; font-size: 11.5px; width: 100%; box-sizing: border-box; background: #fff; }
        .misa-input:focus { border-color: #000; outline: none; background: #ffffd9; }
        .misa-input[readonly] { background: #f0f0f0; }

        /* AUTOCOMPLETE DROPDOWN */
        .kh-suggestions { position: absolute; top: 23px; left: 95px; right: 0; background: #fff; border: 1px solid #003366; z-index: 9999; max-height: 180px; overflow-y: auto; display: none; box-shadow: 0 4px 8px rgba(0,0,0,0.2); }
        .kh-suggestion-item { padding: 4px 8px; font-size: 11px; cursor: pointer; border-bottom: 1px solid #f0f0f0; }
        .kh-suggestion-item:hover { background: #ffe8a6; font-weight: bold; }

        .misa-sub-tabs { display: flex; background: #c2d9f3; border-bottom: 1px solid #99bbe8; padding-left: 2px; margin-bottom: 4px; }
        .misa-sub-tab { padding: 2px 10px; border: 1px solid #99bbe8; border-bottom: none; background: #dceafb; cursor: pointer; border-top-left-radius: 3px; border-top-right-radius: 3px; margin-right: 2px; font-weight: 600; font-size: 11px; color: #003366; }
        .misa-sub-tab.active { background: #fff; border-top: 2px solid #2563eb; color: #000; border-bottom: 1px solid #fff; }

        .misa-tabs { display: flex; background: #c2d9f3; border-bottom: 1px solid #99bbe8; padding-left: 6px; margin-top: 4px; }
        .misa-tab { padding: 3px 12px; border: 1px solid #99bbe8; border-bottom: none; background: #dceafb; cursor: pointer; border-top-left-radius: 3px; border-top-right-radius: 3px; margin-right: 2px; font-weight: 600; color: #003366; font-size: 11.5px; }
        .misa-tab.active { background: #fff; border-top: 2px solid #e68a00; color: #000; border-bottom: 1px solid #fff; }

        .grid-wrapper { background: #fff; border: 1px solid #99bbe8; max-height: 240px; min-height: 160px; overflow-y: auto; overflow-x: auto; position: relative; }
        .misa-table { width: 100%; border-collapse: collapse; min-width: 1550px; }
        .misa-table th { background: linear-gradient(to bottom, #f0f5fc, #d5e4f7); border: 1px solid #99bbe8; padding: 3px 5px; font-weight: bold; text-align: center; font-size: 11px; color: #00264d; white-space: nowrap; position: sticky; top: 0; z-index: 2; }
        .misa-table td { border: 1px solid #d0d0d0; padding: 1px 2px; vertical-align: middle; }
        .misa-table tr:hover { background: #eef6ff; }
        
        .misa-grid-summary { background: #e6f2ff; border: 1px solid #99bbe8; border-top: 2px solid #005c99; display: flex; justify-content: space-between; padding: 3px 10px; font-weight: bold; font-size: 11.5px; }
        .misa-bottom-panel { background: #eef4fb; border-top: 1px solid #a3bad9; padding: 6px 12px; display: flex; justify-content: space-between; align-items: flex-end; }
        .total-val-box { font-size: 12px; font-weight: bold; text-align: right; }
        .total-grand { font-size: 14px; color: #cc0000 !important; }
        .font-mono { font-family: 'Consolas', monospace; }
        .misa-stamp-badge { position: absolute; right: 15px; top: 10px; border: 2px solid #dc2626; color: #dc2626; font-weight: 900; padding: 2px 8px; border-radius: 3px; font-size: 12px; text-transform: uppercase; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>
        
        <!-- HEADER TRANG -->
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <h4 class="fw-bold text-dark mb-0"><i class="fa-solid fa-rotate-left text-danger me-2"></i>QUẢN LÝ HÀNG BÁN BỊ TRẢ LẠI</h4>
                <p class="text-muted small mb-0">Hệ thống chứng từ hàng bán bị trả lại chuẩn MISA - Nhấp đúp chuột vào dòng để xem chi tiết</p>
            </div>
            <div>
                <button onclick="moModalTraHangMoi()" class="btn btn-sm btn-danger fw-bold px-3"><i class="fa-solid fa-plus me-1"></i> + Lập phiếu trả hàng (F2)</button>
            </div>
        </div>

        <!-- KPIs -->
        <div class="row g-2 mb-2">
            <div class="col-md-4">
                <div class="card card-kpi p-2 border-start border-4 border-danger">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Tổng số phiếu trả</div>
                    <div class="fs-6 fw-bold text-dark"><?= number_format($kpi_data['tong_so_phieu'] ?? 0) ?> <small class="text-muted">phiếu</small></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card card-kpi p-2 border-start border-4 border-warning">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Tổng khối lượng hoàn lại</div>
                    <div class="fs-6 fw-bold text-warning"><?= number_format($kpi_data['tong_kg_tra'] ?? 0, 2) ?> <small class="text-muted">KG</small></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card card-kpi p-2 border-start border-4 border-primary">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Tổng tiền hoàn trả khách</div>
                    <div class="fs-6 fw-bold text-danger"><?= number_format($kpi_data['tong_tien_hoan'] ?? 0) ?> <small class="text-muted">đ</small></div>
                </div>
            </div>
        </div>

        <!-- BỘ LỌC THỜI GIAN -->
        <div class="bg-white p-2 border rounded mb-2">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Từ ngày trả</label>
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?= htmlspecialchars($from_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Đến ngày trả</label>
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?= htmlspecialchars($to_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-dark btn-sm w-100 fw-semibold"><i class="fa-solid fa-filter me-1"></i> Lọc dữ liệu</button>
                    <a href="hang_tra_lai.php" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-rotate-left"></i></a>
                </div>
            </form>
        </div>

        <!-- TOOLBAR MASTER -->
        <div class="misa-toolbar-grid">
            <button class="btn-misa-grid text-danger" onclick="moModalTraHangMoi()"><i class="fa-solid fa-plus me-1"></i> Thêm mới (F2)</button>
            <button class="btn-misa-grid text-warning" onclick="suaPhieuHienTai()"><i class="fa-solid fa-pen-to-square me-1"></i> Sửa</button>
            <button class="btn-misa-grid text-primary" onclick="moModalXemDonHangHienTai()"><i class="fa-solid fa-folder-open me-1"></i> Xem chứng từ</button>
            <button class="btn-misa-grid text-secondary" onclick="location.reload()"><i class="fa-solid fa-rotate me-1"></i> Nạp lại</button>
        </div>

        <!-- 1. MASTER GRID -->
        <div class="card border border-top-0 rounded-0 rounded-bottom shadow-sm overflow-hidden mb-3">
            <div class="card-body p-2">
                <table class="table table-hover table-custom align-middle mb-0" id="tableHangTra" style="width:100%;">
                    <thead>
                        <tr>
                            <th class="text-center">STT</th>
                            <th>Ngày Trả</th>
                            <th>Ngày CT</th>
                            <th>Số Chứng Từ</th>
                            <th>Mã Phiếu Xuất Gốc</th>
                            <th>Số Hóa Đơn</th>
                            <th>Mã KH</th>
                            <th>Tên Khách Hàng</th>
                            <th class="text-center">Tổng Kiện</th>
                            <th class="text-end">Tổng KG Trả</th>
                            <th class="text-end">Tổng Tiền Hoàn Trả</th>
                            <th>Lý Do Trả</th>
                            <th>Người Lập</th>
                            <th class="text-center">Thao Tác</th>
                        </tr>
                        <tr class="bg-light">
                            <th></th>
                            <th><input type="text" class="column-search-input" placeholder="Ngày..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Ngày CT..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Số CT..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Phiếu gốc..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Số HĐ..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Mã KH..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Tên KH..."></th>
                            <th><input type="text" class="column-search-input text-center" placeholder="Kiện..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="KG..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="Tiền..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Lý do..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Người lập..."></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($list_phieu as $stt => $row): ?>
                            <tr data-ma-phieu="<?= htmlspecialchars($row['ma_phieu_tra'], ENT_QUOTES, 'UTF-8') ?>">
                                <td class="text-center fw-bold text-muted"><?= $stt + 1 ?></td>
                                <td class="font-mono"><?= date('d/m/Y', strtotime($row['ngay_tra'])) ?></td>
                                <td class="font-mono"><?= $row['ngay_chung_tu'] ? date('d/m/Y', strtotime($row['ngay_chung_tu'])) : '---' ?></td>
                                <td class="fw-bold text-danger font-mono"><?= htmlspecialchars($row['ma_phieu_tra'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fw-bold text-primary font-mono"><?= htmlspecialchars($row['ma_phieu_xuat_goc'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-mono text-success"><?= htmlspecialchars($row['so_hoa_don'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-mono"><?= htmlspecialchars($row['ma_kh'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($row['ten_khach_hang'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center font-mono"><?= number_format($row['tong_so_kien']) ?></td>
                                <td class="text-end fw-bold font-mono text-warning"><?= number_format($row['tong_kg_phieu'], 2) ?></td>
                                <td class="text-end fw-bold text-danger font-mono"><?= number_format($row['tong_tien_hoan_phieu']) ?> đ</td>
                                <td><?= htmlspecialchars($row['ly_do_tra'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($row['nguoi_lap_phieu'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-outline-warning btn-sm rounded-circle p-1 px-2 shadow-sm me-1" onclick="editDetailModal('<?= htmlspecialchars($row['ma_phieu_tra'], ENT_QUOTES, 'UTF-8') ?>')" title="Sửa"><i class="fa-solid fa-pen-to-square"></i></button>
                                    <button type="button" class="btn btn-outline-primary btn-sm rounded-circle p-1 px-2 shadow-sm" onclick="viewDetailModal('<?= htmlspecialchars($row['ma_phieu_tra'], ENT_QUOTES, 'UTF-8') ?>')" title="Xem"><i class="fa-solid fa-eye"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 2. DETAIL GRID BÊN DƯỚI -->
        <div class="detail-pane-header d-flex justify-content-between align-items-center">
            <span><i class="fa-solid fa-list-check me-2 text-warning"></i>CHI TIẾT HÀNG TRẢ LẠI: <strong id="lblActivePhieu" class="text-warning font-mono">---</strong></span>
            <small class="text-light">Danh sách mặt hàng hoàn trả của chứng từ đang chọn</small>
        </div>
        <div class="detail-pane-body p-2">
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle mb-0" style="font-size: 11.5px; white-space: nowrap;">
                    <thead class="table-dark text-center">
                        <tr>
                            <th style="width: 30px;">STT</th>
                            <th>Mã Hàng</th>
                            <th>Tên Hàng</th>
                            <th>TK Trả Lại</th>
                            <th>TK Công Nợ</th>
                            <th>ĐVT</th>
                            <th>Số Lượng (KG)</th>
                            <th>Đơn Giá</th>
                            <th>Thành Tiền Hoàn</th>
                            <th>Số CT Bán Hàng</th>
                            <th>Số Lô</th>
                            <th>Phân Loại Kho Nhập</th>
                        </tr>
                    </thead>
                    <tbody id="tblDetailGridBody">
                        <tr><td colspan="12" class="text-center text-muted py-3">Click chọn dòng chứng từ phía trên để xem chi tiết</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL POPUP MISA DOCUMENT -->
    <div class="modal fade" id="modalMisaDocument" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-fullscreen p-2">
            <div class="modal-content border-0 bg-transparent">
                <div class="misa-window">
                    
                    <!-- TITLE BAR -->
                    <div class="misa-titlebar">
                        <span id="modalMisaTitle">Hàng bán bị trả lại - Giảm trừ công nợ - CÔNG TY TNHH AMIBOND</span>
                        <div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    </div>

                    <!-- TOOLBAR -->
                    <div class="misa-toolbar">
                        <button type="button" class="misa-btn" onclick="moModalTraHangMoi()"><i class="fa-solid fa-file-circle-plus"></i>Thêm</button>
                        <button type="button" class="misa-btn" id="btnModalEdit" onclick="chuyenSangCheDoSua()"><i class="fa-solid fa-pen-to-square"></i>Sửa</button>
                        <button type="button" class="misa-btn" id="btnModalSave" onclick="submitReturnOrder()"><i class="fa-solid fa-floppy-disk"></i>Cất</button>
                        <button type="button" class="misa-btn" onclick="location.reload()"><i class="fa-solid fa-rotate-left"></i>Hoàn</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn" id="btnModalAddRow" onclick="addNewRow()"><i class="fa-solid fa-plus text-success"></i>Thêm dòng</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn" onclick="location.reload()"><i class="fa-solid fa-arrows-rotate"></i>Nạp</button>
                        <button type="button" class="misa-btn" data-bs-dismiss="modal"><i class="fa-solid fa-power-off text-danger"></i>Đóng</button>
                    </div>

                    <form id="formReturn">
                        <input type="hidden" name="action_save" value="1">
                        <input type="hidden" name="old_ma_phieu_tra" id="old_ma_phieu_tra" value="">

                        <!-- TOP FORM HEADER -->
                        <div class="misa-form-header position-relative">
                            <div class="misa-stamp-badge"><i class="fa-solid fa-rotate-left me-1"></i>HÀNG TRẢ LẠI</div>

                            <div class="misa-doc-type-bar">
                                <span style="font-size: 14px; color: #003366; font-weight: bold;">Hàng bán bị trả lại</span>
                                <div class="misa-field mb-0 ms-2" style="width: 220px;">
                                    <label style="width: 75px; font-weight: bold;">Phiếu gốc:</label>
                                    <input type="text" id="input_ma_phieu_goc" name="ma_phieu_xuat_goc" class="misa-input fw-bold text-primary font-mono" placeholder="Nhập mã BH..." onkeypress="if(event.key==='Enter'){event.preventDefault(); searchPhieuXuatGoc();}">
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1 ms-1" onclick="searchPhieuXuatGoc()" title="Lấy dữ liệu từ phiếu xuất gốc"><i class="fa-solid fa-magnifying-glass"></i></button>
                                </div>
                                <label class="mb-0 ms-2"><input type="radio" name="hinh_thuc_xu_ly" value="GIAM_TRU_CONG_NO" checked> Giảm trừ công nợ</label>
                                <label class="mb-0 ms-2"><input type="radio" name="hinh_thuc_xu_ly" value="TRA_TIEN_MAT"> Trả lại tiền mặt</label>
                                <label class="mb-0 ms-2"><input type="checkbox" checked disabled> Kiêm phiếu nhập kho</label>
                            </div>

                            <!-- SUB TABS MISA -->
                            <div class="misa-sub-tabs mt-2">
                                <div class="misa-sub-tab active" id="subTab1" onclick="switchHeaderTab(1)">Giảm trừ công nợ</div>
                                <div class="misa-sub-tab" id="subTab2" onclick="switchHeaderTab(2)">Phiếu nhập</div>
                                <div class="misa-sub-tab" id="subTab3" onclick="switchHeaderTab(3)">Hóa đơn</div>
                            </div>

                            <!-- TAB CONTENT 1: GIẢM TRỪ CÔNG NỢ -->
                            <div id="subTabContent1" class="sub-tab-panel">
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Thông tin chung</span>
                                            <div class="row g-1 mt-1">
                                                <div class="col-md-4">
                                                    <div class="misa-field">
                                                        <label style="width: 80px;">Mã KH</label>
                                                        <input type="text" id="ma_kh" name="ma_kh" class="misa-input fw-bold font-mono" placeholder="Nhập mã KH..." oninput="searchKhachHang(this.value, 'ma')">
                                                        <div id="suggest_ma_kh" class="kh-suggestions"></div>
                                                    </div>
                                                </div>
                                                <div class="col-md-8">
                                                    <div class="misa-field">
                                                        <label style="width: 60px;">Tên KH</label>
                                                        <input type="text" id="ten_khach_hang" name="ten_khach_hang" class="misa-input fw-bold" placeholder="Nhập hoặc chọn tên KH..." oninput="searchKhachHang(this.value, 'ten')" required>
                                                        <div id="suggest_ten_kh" class="kh-suggestions" style="left: 60px;"></div>
                                                    </div>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field">
                                                        <label style="width: 80px;">Diễn giải</label>
                                                        <input type="text" id="ly_do_tra" name="ly_do_tra" class="misa-input" value="Hàng bán bị trả lại - Giảm trừ công nợ">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="misa-field">
                                                        <label style="width: 80px;">NV bán hàng</label>
                                                        <input type="text" class="misa-input">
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
                                                <input type="date" name="ngay_tra" id="ngay_tra" class="misa-input" value="<?= date('Y-m-d') ?>" oninput="syncDates('ngay_tra', this.value)">
                                            </div>
                                            <div class="misa-field">
                                                <label style="width: 90px;">Ngày chứng từ</label>
                                                <input type="date" name="ngay_chung_tu" id="ngay_chung_tu" class="misa-input" value="<?= date('Y-m-d') ?>" oninput="syncDates('ngay_chung_tu', this.value)">
                                            </div>
                                            <div class="misa-field">
                                                <label style="width: 90px;">Số chứng từ</label>
                                                <input type="text" name="ma_phieu_tra" id="modal_ma_phieu_tra" class="misa-input fw-bold text-danger font-mono" placeholder="Nhập số chứng từ..." required oninput="document.getElementById('pn_so_phieu').value = this.value">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- TAB CONTENT 2: PHIẾU NHẬP KHO -->
                            <div id="subTabContent2" class="sub-tab-panel d-none">
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Thông tin chung</span>
                                            <div class="row g-1 mt-1">
                                                <div class="col-md-12">
                                                    <div class="misa-field">
                                                        <label style="width: 95px;">Khách hàng</label>
                                                        <input type="text" id="pn_kh_info" class="misa-input fw-bold" readonly placeholder="Mã & Tên khách hàng...">
                                                    </div>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field">
                                                        <label style="width: 95px;">Người giao hàng</label>
                                                        <input type="text" name="nguoi_giao_hang" class="misa-input" placeholder="Họ tên người giao hàng...">
                                                    </div>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field">
                                                        <label style="width: 95px;">Diễn giải</label>
                                                        <input type="text" id="pn_dien_giai" class="misa-input" value="Nhập kho hàng bán bị trả lại">
                                                    </div>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field">
                                                        <label style="width: 95px;">NV bán hàng</label>
                                                        <input type="text" class="misa-input">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-4">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Chứng từ kho</span>
                                            <div class="misa-field mt-1">
                                                <label style="width: 95px;">Ngày hạch toán</label>
                                                <input type="date" class="misa-input" id="pn_ngay_ht" value="<?= date('Y-m-d') ?>" oninput="syncDates('pn_ngay_ht', this.value)">
                                            </div>
                                            <div class="misa-field">
                                                <label style="width: 95px;">Ngày chứng từ</label>
                                                <input type="date" class="misa-input" id="pn_ngay_ct" value="<?= date('Y-m-d') ?>" oninput="syncDates('pn_ngay_ct', this.value)">
                                            </div>
                                            <div class="misa-field">
                                                <label style="width: 95px;">Số phiếu nhập</label>
                                                <input type="text" id="pn_so_phieu" class="misa-input fw-bold text-primary font-mono" placeholder="Nhập số phiếu nhập..." oninput="document.getElementById('modal_ma_phieu_tra').value = this.value">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- TAB CONTENT 3: HÓA ĐƠN -->
                            <div id="subTabContent3" class="sub-tab-panel d-none">
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Thông tin đối tác hóa đơn</span>
                                            <div class="row g-1 mt-1">
                                                <div class="col-md-12">
                                                    <div class="misa-field">
                                                        <label style="width: 80px;">Khách hàng</label>
                                                        <input type="text" id="hd_kh_info" class="misa-input fw-bold" readonly placeholder="Mã & Tên khách hàng...">
                                                    </div>
                                                </div>
                                                <div class="col-md-12">
                                                    <div class="misa-field">
                                                        <label style="width: 80px;">Địa chỉ</label>
                                                        <input type="text" name="hd_dia_chi" id="hd_dia_chi" class="misa-input" placeholder="Địa chỉ ĐKKD...">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="misa-field">
                                                        <label style="width: 80px;">Mã số thuế</label>
                                                        <input type="text" name="hd_mst" id="hd_mst" class="misa-input font-mono" placeholder="Mã số thuế...">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-4">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Hóa đơn GTGT</span>
                                            <div class="misa-field mt-1">
                                                <label style="width: 95px;">Mẫu số HĐ</label>
                                                <input type="text" name="mau_so_hd" id="mau_so_hd" class="misa-input font-mono" placeholder="VD: 1/001...">
                                            </div>
                                            <div class="misa-field">
                                                <label style="width: 95px;">Ký hiệu HĐ</label>
                                                <input type="text" name="ky_hieu_hd" id="ky_hieu_hd" class="misa-input font-mono" placeholder="VD: C26...">
                                            </div>
                                            <div class="misa-field">
                                                <label style="width: 95px;">Số hóa đơn</label>
                                                <input type="text" name="so_hoa_don" id="so_hoa_don" class="misa-input font-mono fw-bold text-success" placeholder="Số hóa đơn...">
                                            </div>
                                            <div class="misa-field">
                                                <label style="width: 95px;">Ngày hóa đơn</label>
                                                <input type="date" name="ngay_hoa_don" id="ngay_hoa_don" class="misa-input" value="<?= date('Y-m-d') ?>">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- MAIN TABS MISA GRID -->
                        <div class="misa-tabs">
                            <div class="misa-tab active" onclick="switchTab(1, this)"><u>1</u>. Hàng tiền</div>
                            <div class="misa-tab" onclick="switchTab(2, this)"><u>2</u>. Thuế</div>
                            <div class="misa-tab" onclick="switchTab(3, this)"><u>3</u>. Giá vốn</div>
                            <div class="misa-tab" onclick="switchTab(4, this)"><u>4</u>. Thống kê</div>
                        </div>

                        <!-- BẢNG GRID DỮ LIỆU ĐA TAB -->
                        <div class="grid-wrapper">
                            <table class="misa-table" id="gridProducts">
                                <thead>
                                    <tr id="gridHeaderRow"></tr>
                                </thead>
                                <tbody id="gridBody"></tbody>
                            </table>
                        </div>

                        <!-- DÒNG TỔNG CỐ ĐỊNH -->
                        <div class="misa-grid-summary">
                            <div>Số dòng = <span id="lbl_so_dong">0</span></div>
                            <div class="d-flex gap-4">
                                <span>Tổng KG Trả: <span id="lbl_tong_kg">0.00</span> KG</span>
                                <span>Tổng tiền hoàn: <span id="lbl_tong_tien">0</span> đ</span>
                            </div>
                        </div>

                        <!-- BOTTOM PANEL -->
                        <div class="misa-bottom-panel">
                            <div></div>
                            <div class="total-val-box">
                                <div>Tổng tiền hàng: <span id="total_money_before_vat">0</span> đ</div>
                                <div>Tiền thuế GTGT: <span id="total_tax_display">0</span> đ</div>
                                <div class="total-grand mt-1">Tổng tiền thanh toán: <span id="total_money_display" class="total-grand">0</span> VNĐ</div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        const globalAccountList = <?= json_encode($list_tk, JSON_UNESCAPED_UNICODE) ?: '[]' ?>;
    </script>

    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/datatables.net/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/datatables.net-bs5/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
    const fmt = new Intl.NumberFormat('vi-VN');
    let activeSelectedMaPhieu = '';
    let rowIndex = 0;
    let currentActiveTab = 1;
    let isViewOnly = false;
    const modalMisaObj = new bootstrap.Modal(document.getElementById('modalMisaDocument'));

    function escapeHtml(text) {
        if (!text) return '';
        return String(text).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }

    function switchHeaderTab(tabIdx) {
        document.querySelectorAll('.misa-sub-tab').forEach(t => t.classList.remove('active'));
        document.querySelectorAll('.sub-tab-panel').forEach(p => p.classList.add('d-none'));
        document.getElementById(`subTab${tabIdx}`).classList.add('active');
        document.getElementById(`subTabContent${tabIdx}`).classList.remove('d-none');
    }

    // Đồng bộ ngày hạch toán & ngày chứng từ giữa các tab
    function syncDates(sourceFieldId, val) {
        if (sourceFieldId === 'ngay_tra' || sourceFieldId === 'pn_ngay_ht') {
            document.getElementById('ngay_tra').value = val;
            document.getElementById('pn_ngay_ht').value = val;
        }
        if (sourceFieldId === 'ngay_chung_tu' || sourceFieldId === 'pn_ngay_ct') {
            document.getElementById('ngay_chung_tu').value = val;
            document.getElementById('pn_ngay_ct').value = val;
        }
    }

    $(document).ready(function() {
        var table = $('#tableHangTra').DataTable({
            "scrollX": true,
            "scrollCollapse": true,
            "language": {
                "sProcessing": "Đang xử lý...", "sLengthMenu": "Hiển thị _MENU_ dòng",
                "sZeroRecords": "Không tìm thấy dữ liệu", "sInfo": "Hiển thị _START_ đến _END_ trong tổng số _TOTAL_ dòng",
                "sSearch": "Tìm kiếm:", "oPaginate": { "sFirst": "Đầu", "sPrevious": "Trước", "sNext": "Tiếp", "sLast": "Cuối" }
            },
            "pageLength": 15, "order": []
        });

        var clickTimer = null;
        $('#tableHangTra').on('click', 'tbody tr', function(e) {
            if ($(e.target).closest('button, a, i, input').length) return;
            var tr = this;
            if (clickTimer) {
                clearTimeout(clickTimer);
                clickTimer = null;
                var maPhieu = $(tr).attr('data-ma-phieu');
                if (maPhieu) viewDetailModal(maPhieu);
            } else {
                clickTimer = setTimeout(() => {
                    clickTimer = null;
                    chonDongMaster(tr);
                }, 250);
            }
        });

        $('.column-search-input').on('keyup change clear', function() {
            var colIndex = $(this).closest('th').index();
            if (table.column(colIndex).search() !== this.value) {
                table.column(colIndex).search(this.value).draw();
            }
        });

        const firstRow = document.querySelector('#tableHangTra tbody tr');
        if (firstRow) chonDongMaster(firstRow);
        renderGridHeader(1);

        $(document).on('click', function(e) {
            if (!$(e.target).closest('#ma_kh, #ten_khach_hang, .kh-suggestions').length) {
                $('.kh-suggestions').hide();
            }
        });
    });

    function searchKhachHang(keyword, type) {
        if (!keyword || keyword.length < 1) {
            $(`#suggest_ma_kh, #suggest_ten_kh`).hide();
            return;
        }

        fetch(`?search_khach_hang=${encodeURIComponent(keyword)}`)
            .then(r => r.json())
            .then(data => {
                let boxId = (type === 'ma') ? '#suggest_ma_kh' : '#suggest_ten_kh';
                let $box = $(boxId);
                $box.empty();

                if (data && data.length > 0) {
                    data.forEach(kh => {
                        let itemHtml = `<div class="kh-suggestion-item" onclick="chonKhachHang('${escapeHtml(kh.ma_kh)}', '${escapeHtml(kh.ten_khach_hang)}', '${escapeHtml(kh.dia_chi_dkkd)}', '${escapeHtml(kh.ma_so_thue)}')">
                            <b>${escapeHtml(kh.ma_kh)}</b> - ${escapeHtml(kh.ten_khach_hang)}
                        </div>`;
                        $box.append(itemHtml);
                    });
                    $box.show();
                } else {
                    $box.hide();
                }
            });
    }

    function chonKhachHang(ma, ten, diachi, mst) {
        document.getElementById('ma_kh').value = ma;
        document.getElementById('ten_khach_hang').value = ten;
        document.getElementById('pn_kh_info').value = (ma ? ma + ' - ' : '') + ten;
        document.getElementById('hd_kh_info').value = (ma ? ma + ' - ' : '') + ten;
        document.getElementById('hd_dia_chi').value = diachi || '';
        document.getElementById('hd_mst').value = mst || '';
        $('.kh-suggestions').hide();
    }

    function chonDongMaster(tr) {
        document.querySelectorAll('#tableHangTra tbody tr').forEach(r => r.classList.remove('selected-row'));
        tr.classList.add('selected-row');
        activeSelectedMaPhieu = tr.getAttribute('data-ma-phieu');
        document.getElementById('lblActivePhieu').innerText = activeSelectedMaPhieu;

        fetch(`?get_detail_phieu_tra=${encodeURIComponent(activeSelectedMaPhieu)}`)
            .then(r => r.json())
            .then(data => {
                const tbody = document.getElementById('tblDetailGridBody');
                tbody.innerHTML = '';
                if (!data || data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="12" class="text-center text-muted py-3">Không có chi tiết.</td></tr>';
                    return;
                }
                data.forEach((item, idx) => {
                    tbody.innerHTML += `
                        <tr>
                            <td class="text-center">${idx + 1}</td>
                            <td class="fw-bold text-primary font-mono">${escapeHtml(item.ma_sp)}</td>
                            <td>${escapeHtml(item.ten_sp || item.ten_hang_tp || 'Keo AMIBOND')}</td>
                            <td class="text-center font-mono fw-bold">${escapeHtml(item.tk_tra_lai || '5212')}</td>
                            <td class="text-center font-mono fw-bold">${escapeHtml(item.tk_cong_no || '131')}</td>
                            <td class="text-center">kg</td>
                            <td class="text-end font-mono fw-bold text-warning">${fmt.format(item.khoi_luong_kg_tra)} KG</td>
                            <td class="text-end font-mono">${fmt.format(item.don_gia_xuat)} đ</td>
                            <td class="text-end font-mono fw-bold text-danger">${fmt.format(item.tong_tien_hoan)} đ</td>
                            <td class="text-center font-mono text-primary">${escapeHtml(item.ma_phieu_xuat_goc || '---')}</td>
                            <td class="text-center font-mono fw-bold text-danger">${escapeHtml(item.ma_lo || '---')}</td>
                            <td class="text-center"><span class="badge bg-secondary">${escapeHtml(item.phan_loai_kho_nhap)}</span></td>
                        </tr>`;
                });
            });
    }

    function viewDetailModal(maPhieu) {
        isViewOnly = true;
        document.getElementById('btnModalSave').disabled = true;
        document.getElementById('btnModalAddRow').style.display = 'none';
        document.getElementById('modal_ma_phieu_tra').readOnly = true;
        document.getElementById('pn_so_phieu').readOnly = true;

        fetch(`?get_detail_phieu_tra=${encodeURIComponent(maPhieu)}`)
            .then(r => r.json())
            .then(data => {
                if (!Array.isArray(data) || data.length === 0) return;
                let first = data[0];
                document.getElementById('old_ma_phieu_tra').value = first.ma_phieu_tra;
                document.getElementById('modal_ma_phieu_tra').value = first.ma_phieu_tra;
                document.getElementById('pn_so_phieu').value = first.ma_phieu_tra;
                document.getElementById('input_ma_phieu_goc').value = first.ma_phieu_xuat_goc || '';
                document.getElementById('ma_kh').value = first.ma_kh || '';
                document.getElementById('ten_khach_hang').value = first.ten_khach_hang || '';
                document.getElementById('pn_kh_info').value = (first.ma_kh ? first.ma_kh + ' - ' : '') + (first.ten_khach_hang || '');
                document.getElementById('hd_kh_info').value = (first.ma_kh ? first.ma_kh + ' - ' : '') + (first.ten_khach_hang || '');
                document.getElementById('hd_dia_chi').value = first.dia_chi_dkkd || '';
                document.getElementById('hd_mst').value = first.ma_so_thue || '';
                document.getElementById('ly_do_tra').value = first.ly_do_tra || '';
                document.getElementById('so_hoa_don').value = first.so_hoa_don || '';
                document.getElementById('mau_so_hd').value = first.mau_so_hd || '';
                document.getElementById('ky_hieu_hd').value = first.ky_hieu_hd || '';
                if(first.ngay_hoa_don) document.getElementById('ngay_hoa_don').value = first.ngay_hoa_don;
                if(first.ngay_tra) {
                    document.getElementById('ngay_tra').value = first.ngay_tra;
                    document.getElementById('pn_ngay_ht').value = first.ngay_tra;
                }
                if(first.ngay_chung_tu) {
                    document.getElementById('ngay_chung_tu').value = first.ngay_chung_tu;
                    document.getElementById('pn_ngay_ct').value = first.ngay_chung_tu;
                }

                const gridBody = document.getElementById('gridBody');
                gridBody.innerHTML = '';
                rowIndex = 0;

                data.forEach(item => {
                    const tr = document.createElement('tr');
                    tr.id = `row_${rowIndex}`;
                    gridBody.appendChild(tr);

                    tr.dataset.maHang = item.ma_sp || '';
                    tr.dataset.tenHang = item.ten_sp || item.ten_hang_tp || 'Keo AMIBOND';
                    tr.dataset.maLo = item.ma_lo || '';
                    tr.dataset.tkTraLai = item.tk_tra_lai || '5212';
                    tr.dataset.tkCn = item.tk_cong_no || '131';
                    tr.dataset.soKien = item.so_kien_tra || 1;
                    tr.dataset.kg = item.khoi_luong_kg_tra || 0;
                    tr.dataset.donGia = item.don_gia_xuat || 0;
                    tr.dataset.tyLeThue = item.ty_le_thue || 0;
                    tr.dataset.tienThue = item.tien_thue || 0;
                    tr.dataset.khoNhap = item.phan_loai_kho_nhap || 'KHO_TAI_CHE';

                    renderRowContent(rowIndex);
                    rowIndex++;
                });
                calculateGrandTotal();
                modalMisaObj.show();
            });
    }

    function editDetailModal(maPhieu) {
        viewDetailModal(maPhieu);
        setTimeout(() => { chuyenSangCheDoSua(); }, 300);
    }

    function chuyenSangCheDoSua() {
        isViewOnly = false;
        document.getElementById('btnModalSave').disabled = false;
        document.getElementById('btnModalAddRow').style.display = 'inline-flex';
        document.getElementById('modal_ma_phieu_tra').readOnly = false;
        document.getElementById('pn_so_phieu').readOnly = false;
        let form = document.getElementById('formReturn');
        let hiddenAction = form.querySelector('input[name="action_save"]');
        if (hiddenAction) hiddenAction.name = "action_edit";
        renderGridHeader(currentActiveTab);
    }

    function moModalTraHangMoi() {
        isViewOnly = false;
        let form = document.getElementById('formReturn');
        let hiddenAction = form.querySelector('input[name="action_edit"]');
        if (hiddenAction) hiddenAction.name = "action_save";

        document.getElementById('btnModalSave').disabled = false;
        document.getElementById('btnModalAddRow').style.display = 'inline-flex';
        document.getElementById('modal_ma_phieu_tra').readOnly = false;
        document.getElementById('pn_so_phieu').readOnly = false;
        form.reset();
        document.getElementById('old_ma_phieu_tra').value = '';
        document.getElementById('gridBody').innerHTML = '';
        rowIndex = 0;

        fetch('?generate_new_codes=1')
            .then(r => r.json())
            .then(data => {
                document.getElementById('modal_ma_phieu_tra').value = data.ma_phieu_tra;
                document.getElementById('pn_so_phieu').value = data.ma_phieu_tra;
                addNewRow();
                modalMisaObj.show();
            });
    }

    function searchPhieuXuatGoc() {
        let maPhieuGoc = document.getElementById('input_ma_phieu_goc').value.trim();
        if (!maPhieuGoc) { Swal.fire('Thông báo', 'Vui lòng nhập mã phiếu xuất gốc (BH...)!', 'warning'); return; }

        fetch(`?get_phieu_xuat_info=${encodeURIComponent(maPhieuGoc)}`)
            .then(r => r.json())
            .then(res => {
                if (res.status === 'success' && res.data.length > 0) {
                    let first = res.data[0];
                    let tenKh = first.khach_hang || '';
                    let maKh = first.ma_kh_chuan || first.ma_kh || '';
                    document.getElementById('ten_khach_hang').value = tenKh;
                    document.getElementById('ma_kh').value = maKh;
                    document.getElementById('pn_kh_info').value = (maKh ? maKh + ' - ' : '') + tenKh;
                    document.getElementById('hd_kh_info').value = (maKh ? maKh + ' - ' : '') + tenKh;
                    document.getElementById('hd_dia_chi').value = first.dia_chi_kh || '';
                    document.getElementById('hd_mst').value = first.ma_so_thue || '';
                    document.getElementById('ly_do_tra').value = `Hàng bán bị trả lại theo chứng từ gốc ${maPhieuGoc}`;
                    document.getElementById('pn_dien_giai').value = `Hàng bán bị trả lại theo chứng từ gốc ${maPhieuGoc}`;

                    const gridBody = document.getElementById('gridBody');
                    gridBody.innerHTML = '';
                    rowIndex = 0;

                    res.data.forEach(item => {
                        const tr = document.createElement('tr');
                        tr.id = `row_${rowIndex}`;
                        gridBody.appendChild(tr);

                        tr.dataset.maHang = item.ma_sp || '';
                        tr.dataset.tenHang = item.ten_hang || 'Keo AMIBOND';
                        tr.dataset.maLo = item.ma_lo || '';
                        tr.dataset.tkTraLai = '5212';
                        tr.dataset.tkCn = '131';
                        tr.dataset.soKien = item.so_kien || 1;
                        tr.dataset.kg = item.khoi_luong_kg || 0;
                        tr.dataset.donGia = item.don_gia || 0;
                        tr.dataset.tyLeThue = 0;
                        tr.dataset.tienThue = 0;
                        tr.dataset.khoNhap = 'KHO_TAI_CHE';

                        renderRowContent(rowIndex);
                        rowIndex++;
                    });
                    calculateGrandTotal();
                    Swal.fire('Thành công', `Đã tải ${res.data.length} sản phẩm từ phiếu xuất gốc ${maPhieuGoc}`, 'success');
                } else {
                    Swal.fire('Không tìm thấy', 'Không thấy mã phiếu xuất này trên hệ thống!', 'error');
                }
            });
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
                <th style="width: 100px;">TK trả lại</th>
                <th style="width: 100px;">TK công nợ</th>
                <th style="width: 50px;">ĐVT</th>
                <th style="width: 90px;">Số lượng (KG)</th>
                <th style="width: 100px;">Đơn giá</th>
                <th style="width: 110px;">Thành tiền hoàn</th>
                <th style="width: 110px;">Số lô</th>
                <th style="width: 180px;">Phân loại kho nhập</th>
                <th style="width: 65px;">Thao tác</th>`;
        } else if (tabNum === 2) {
            headerTr.innerHTML = `
                <th style="width: 30px;">#</th>
                <th style="width: 130px;">Mã hàng</th>
                <th style="width: 200px;">Tên hàng</th>
                <th style="width: 180px;">Diễn giải thuế</th>
                <th style="width: 90px;">% Thuế</th>
                <th style="width: 130px;">Tiền thuế GTGT</th>`;
        } else if (tabNum === 3) {
            headerTr.innerHTML = `<th>#</th><th>Mã hàng</th><th>Tên hàng</th><th>Khoản mục giá vốn</th>`;
        } else {
            headerTr.innerHTML = `<th>#</th><th>Mã hàng</th><th>Tên hàng</th><th>Khoản mục thống kê</th>`;
        }
        renderGridRowsForCurrentTab();
    }

    function switchTab(tabNum, el) {
        document.querySelectorAll('.misa-tab').forEach(t => t.classList.remove('active'));
        if (el) el.classList.add('active');
        renderGridHeader(tabNum);
    }

    function addNewRow() {
        if (isViewOnly) return;
        const tbody = document.getElementById('gridBody');
        const tr = document.createElement('tr');
        tr.id = `row_${rowIndex}`;
        tbody.appendChild(tr);

        tr.dataset.maHang = '';
        tr.dataset.tenHang = '';
        tr.dataset.maLo = '';
        tr.dataset.tkTraLai = '5212';
        tr.dataset.tkCn = '131';
        tr.dataset.soKien = 1;
        tr.dataset.kg = 0;
        tr.dataset.donGia = 0;
        tr.dataset.tyLeThue = 0;
        tr.dataset.tienThue = 0;
        tr.dataset.khoNhap = 'KHO_TAI_CHE';

        renderRowContent(rowIndex);
        rowIndex++;
        calculateGrandTotal();
    }

    function renderRowContent(idx) {
        const tr = document.getElementById(`row_${idx}`);
        if (!tr) return;
        let dis = isViewOnly ? 'readonly disabled' : '';
        let kg = parseFloat(tr.dataset.kg) || 0;
        let gia = parseFloat(tr.dataset.donGia) || 0;
        let thue = parseFloat(tr.dataset.tienThue) || 0;
        let calcTien = (kg * gia) + thue;

        if (currentActiveTab === 1) {
            tr.innerHTML = `
                <td class="text-center bg-light">${idx + 1}</td>
                <td>
                    <input type="hidden" name="items[${idx}][khoi_luong_kg_tra]" class="input-kg-hidden" value="${kg}">
                    <input type="hidden" name="items[${idx}][tong_tien_hoan]" class="input-thanhtien-hidden" value="${calcTien}">
                    <input type="hidden" name="items[${idx}][ma_sp]" value="${escapeHtml(tr.dataset.maHang)}">
                    <input type="text" class="misa-input fw-bold text-primary bg-light" value="${escapeHtml(tr.dataset.maHang)}" readonly tabindex="-1">
                </td>
                <td><input type="text" name="items[${idx}][ten_sp]" class="misa-input fw-semibold input-tensp" value="${escapeHtml(tr.dataset.tenHang)}" ${dis} placeholder="Tên hàng..." oninput="tr.dataset.tenHang=this.value"></td>
                <td>
                    <select name="items[${idx}][tk_tra_lai]" class="misa-input text-center fw-bold font-mono" ${dis}>
                        ${getAccountOptionsHtml(tr.dataset.tkTraLai || '5212')}
                    </select>
                </td>
                <td>
                    <select name="items[${idx}][tk_cong_no]" class="misa-input text-center fw-bold font-mono" ${dis}>
                        ${getAccountOptionsHtml(tr.dataset.tkCn || '131')}
                    </select>
                </td>
                <td class="text-center">kg</td>
                <td><input type="number" step="0.1" class="misa-input text-end fw-bold text-warning input-kg" value="${kg}" ${dis} oninput="updateRowCalc(${idx}, 'kg', this.value)"></td>
                <td><input type="number" step="100" name="items[${idx}][don_gia_xuat]" class="misa-input text-end font-mono input-price" value="${gia}" ${dis} oninput="updateRowCalc(${idx}, 'gia', this.value)"></td>
                <td><input type="text" class="misa-input text-end fw-bold text-danger bg-light row-tien-disp" value="${Math.round(calcTien).toLocaleString('vi-VN')}" readonly></td>
                <td><input type="text" name="items[${idx}][ma_lo]" class="misa-input text-center font-mono text-danger" value="${escapeHtml(tr.dataset.maLo)}" ${dis} placeholder="Mã lô" oninput="tr.dataset.maLo=this.value"></td>
                <td>
                    <select name="items[${idx}][phan_loai_kho_nhap]" class="misa-input fw-semibold" ${dis}>
                        <option value="KHO_TAI_CHE" ${tr.dataset.khoNhap === 'KHO_TAI_CHE' ? 'selected' : ''}>🟡 Kho Tái Chế / Chờ Xử Lý</option>
                        <option value="KHO_THANH_PHAM" ${tr.dataset.khoNhap === 'KHO_THANH_PHAM' ? 'selected' : ''}>🟢 Kho Thành Phẩm (Bán tiếp)</option>
                        <option value="KHO_PHE_LIEU" ${tr.dataset.khoNhap === 'KHO_PHE_LIEU' ? 'selected' : ''}>🔴 Kho Hủy / Phế Liệu</option>
                    </select>
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="removeRow(${idx})"><i class="fa-solid fa-xmark"></i></button>
                </td>`;
        } else if (currentActiveTab === 2) {
            tr.innerHTML = `
                <td class="text-center bg-light">${idx + 1}</td>
                <td>
                    <input type="hidden" name="items[${idx}][ma_sp]" value="${escapeHtml(tr.dataset.maHang)}">
                    <input type="text" class="misa-input fw-bold text-primary bg-light" value="${escapeHtml(tr.dataset.maHang)}" readonly tabindex="-1">
                </td>
                <td><input type="text" class="misa-input bg-light" value="${escapeHtml(tr.dataset.tenHang)}" readonly tabindex="-1"></td>
                <td><input type="text" class="misa-input" value="Thuế GTGT hàng bán bị trả lại" ${dis}></td>
                <td><input type="number" step="1" name="items[${idx}][ty_le_thue]" class="misa-input text-center fw-bold input-tyle-thue" value="${tr.dataset.tyLeThue || 0}" ${dis} oninput="updateRowTax(${idx}, this.value)"></td>
                <td><input type="number" step="100" name="items[${idx}][tien_thue]" class="misa-input text-end font-mono text-danger input-tienthue" value="${thue}" ${dis} oninput="updateTienThue(${idx}, this.value)"></td>`;
        } else {
            tr.innerHTML = `<td class="text-center">${idx + 1}</td><td>${escapeHtml(tr.dataset.maHang)}</td><td>${escapeHtml(tr.dataset.tenHang)}</td><td class="text-muted small">Thông tin bổ sung chuẩn MISA</td>`;
        }
    }

    function renderGridRowsForCurrentTab() {
        const rows = document.querySelectorAll('#gridBody tr');
        rows.forEach((tr) => {
            let idMatch = tr.id.match(/row_(\d+)/);
            if (idMatch) {
                renderRowContent(parseInt(idMatch[1]));
            }
        });
    }

    function updateRowCalc(idx, type, val) {
        const tr = document.getElementById(`row_${idx}`);
        if (!tr) return;
        if (type === 'kg') tr.dataset.kg = parseFloat(val) || 0;
        if (type === 'gia') tr.dataset.donGia = parseFloat(val) || 0;

        let kg = parseFloat(tr.dataset.kg) || 0;
        let gia = parseFloat(tr.dataset.donGia) || 0;
        let thue = parseFloat(tr.dataset.tienThue) || 0;
        let tien = (kg * gia) + thue;

        let hiddenKg = tr.querySelector('.input-kg-hidden');
        let hiddenTien = tr.querySelector('.input-thanhtien-hidden');
        let dispTien = tr.querySelector('.row-tien-disp');
        if(hiddenKg) hiddenKg.value = kg;
        if(hiddenTien) hiddenTien.value = tien;
        if(dispTien) dispTien.value = Math.round(tien).toLocaleString('vi-VN');
        calculateGrandTotal();
    }

    function updateRowTax(idx, rate) {
        const tr = document.getElementById(`row_${idx}`);
        if (!tr) return;
        tr.dataset.tyLeThue = parseFloat(rate) || 0;
        let kg = parseFloat(tr.dataset.kg) || 0;
        let gia = parseFloat(tr.dataset.donGia) || 0;
        let tienHang = kg * gia;
        let tienThue = Math.round(tienHang * (parseFloat(rate) || 0) / 100);
        tr.dataset.tienThue = tienThue;
        
        let inputTienThue = tr.querySelector('.input-tienthue');
        if(inputTienThue) inputTienThue.value = tienThue;
        updateRowCalc(idx, 'thue', tienThue);
    }

    function updateTienThue(idx, val) {
        const tr = document.getElementById(`row_${idx}`);
        if (!tr) return;
        tr.dataset.tienThue = parseFloat(val) || 0;
        updateRowCalc(idx, 'thue', val);
    }

    function calculateGrandTotal() {
        let totalKg = 0;
        let totalMoneyBeforeVat = 0;
        let totalTax = 0;
        let totalGrand = 0;

        document.querySelectorAll('#gridBody tr').forEach(tr => {
            let kg = parseFloat(tr.dataset.kg) || 0;
            let gia = parseFloat(tr.dataset.donGia) || 0;
            let thue = parseFloat(tr.dataset.tienThue) || 0;
            let tienHang = kg * gia;

            totalKg += kg;
            totalMoneyBeforeVat += tienHang;
            totalTax += thue;
            totalGrand += (tienHang + thue);

            let inputTensp = tr.querySelector('.input-tensp');
            if (inputTensp) tr.dataset.tenHang = inputTensp.value;
        });

        document.getElementById('lbl_so_dong').innerText = document.querySelectorAll('#gridBody tr').length;
        document.getElementById('lbl_tong_kg').innerText = totalKg.toFixed(2);
        document.getElementById('lbl_tong_tien').innerText = Math.round(totalGrand).toLocaleString('vi-VN');
        document.getElementById('total_money_before_vat').innerText = Math.round(totalMoneyBeforeVat).toLocaleString('vi-VN');
        document.getElementById('total_tax_display').innerText = Math.round(totalTax).toLocaleString('vi-VN');
        document.getElementById('total_money_display').innerText = Math.round(totalGrand).toLocaleString('vi-VN');
    }

    function removeRow(idx) {
        if (isViewOnly) return;
        const tr = document.getElementById(`row_${idx}`);
        if (tr) { tr.remove(); calculateGrandTotal(); }
    }

    function submitReturnOrder() {
        if (isViewOnly) return;
        const form = document.getElementById('formReturn');
        const rows = document.querySelectorAll('#gridBody tr');
        if (rows.length === 0) { Swal.fire('Lỗi', 'Vui lòng thêm ít nhất một sản phẩm trả lại!', 'error'); return; }

        Swal.fire({
            title: 'Xác nhận lưu phiếu trả hàng?',
            text: "Hệ thống sẽ cập nhật kho và hạch toán giảm trừ công nợ đối tác.",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            confirmButtonText: 'Đồng ý lưu'
        }).then(res => {
            if (res.isConfirmed) {
                fetch("", { method: 'POST', body: new FormData(form) })
                    .then(r => r.json())
                    .then(data => {
                        if (data.status === 'success') {
                            Swal.fire({ title: 'Thành công!', text: data.msg, icon: 'success', timer: 1500, showConfirmButton: false });
                            setTimeout(() => { location.reload(); }, 1500);
                        } else {
                            Swal.fire('Lỗi', data.msg, 'error');
                        }
                    });
            }
        });
    }
    </script>
</body>
</html>