<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Màn hình: Quản Lý Mua Hàng & Lịch Sử Nhập Kho
 * File: purchase_import.php
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = basename(__FILE__);
$user_id    = $_SESSION['user_id'] ?? 0;
$user_name = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? 'Kế toán mua hàng';

// ==========================================
// 0. KIỂM TRA & TỰ ĐỘNG BỔ SUNG CỘT CẦN THIẾT
// ==========================================
try {
    $pdo->exec("ALTER TABLE nhat_ky_mua_hang_ncc ADD COLUMN IF NOT EXISTS nguoi_giao_hang VARCHAR(150) NULL");
    $pdo->exec("ALTER TABLE nhat_ky_mua_hang_ncc ADD COLUMN IF NOT EXISTS nv_mua_hang VARCHAR(150) NULL");
    $pdo->exec("ALTER TABLE nhat_ky_mua_hang_ncc ADD COLUMN IF NOT EXISTS kem_theo VARCHAR(255) NULL");
    $pdo->exec("ALTER TABLE nhat_ky_mua_hang_ncc ADD COLUMN IF NOT EXISTS dieu_khoan_tt VARCHAR(100) NULL");
    $pdo->exec("ALTER TABLE nhat_ky_mua_hang_ncc ADD COLUMN IF NOT EXISTS so_ngay_no INT DEFAULT 0");
    $pdo->exec("ALTER TABLE nhat_ky_mua_hang_ncc ADD COLUMN IF NOT EXISTS trang_thai_nhap_kho INT DEFAULT 0"); 
} catch (Exception $ex) {}

// ==========================================
// 0.1. LẤY DANH SÁCH TÀI KHOẢN KẾ TOÁN (CHO DROPDOWN)
// ==========================================
$list_tk = [];
try {
    $stmt_tk = $pdo->query("SELECT so_hieu_tk, ten_tai_khoan FROM danh_muc_tai_khoan WHERE la_tai_khoan_chi_tiet = 1 ORDER BY so_hieu_tk ASC");
    $list_tk = $stmt_tk->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {
    $list_tk = [];
}

// ==========================================
// 1. ENDPOINT AJAX: LẤY CHI TIẾT ĐƠN MUA HÀNG THEO MÃ PHIẾU
// ==========================================
if (isset($_GET['get_detail_phieu'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_phieu = trim($_GET['get_detail_phieu']);
    try {
        $sql_header = "SELECT * FROM nhat_ky_mua_hang_ncc WHERE ma_phieu = ?";
        $stmt_h = $pdo->prepare($sql_header);
        $stmt_h->execute([$ma_phieu]);
        $header = $stmt_h->fetch(PDO::FETCH_ASSOC) ?: [];

        $sql_detail = "SELECT * FROM nhat_ky_mua_hang_ncc_chi_tiet WHERE ma_phieu = ? ORDER BY id ASC";
        $stmt_d = $pdo->prepare($sql_detail);
        $stmt_d->execute([$ma_phieu]);
        $details = $stmt_d->fetchAll(PDO::FETCH_ASSOC) ?: [];

        echo json_encode(['header' => $header, 'details' => $details], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 2. ENDPOINT AJAX LIVE SEARCH NHÀ CUNG CẤP & CÔNG NỢ
// ==========================================
if (isset($_GET['search_ncc'])) {
    while (ob_get_level()) { ob_end_clean(); } 
    header('Content-Type: application/json; charset=utf-8');
    
    $search_raw = trim($_GET['search_ncc']);
    if ($search_raw === '') {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $key = "%" . $search_raw . "%";

    try {
        $sql_ncc = "SELECT 
                    kh.ma_kh AS ma_ncc, 
                    kh.ten_khach_hang AS ten_nha_cung_cap, 
                    COALESCE(kh.ma_so_thue, '') AS ma_so_thue,
                    COALESCE(kh.so_ngay_no, 30) AS so_ngay_no,
                    COALESCE(
                        (SELECT dc.dia_chi_chi_tiet 
                         FROM khach_hang_dia_chi dc 
                         WHERE CONVERT(TRIM(dc.ma_kh) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(kh.ma_kh) USING utf8mb4) COLLATE utf8mb4_unicode_ci 
                         ORDER BY dc.is_default DESC, dc.id DESC LIMIT 1),
                        kh.dia_chi_dkkd, ''
                    ) AS dia_chi_chi_tiet
                FROM danh_muc_khach_hang kh
                WHERE (kh.ten_khach_hang LIKE ? OR kh.ma_kh LIKE ?)
                  AND (kh.ma_kh LIKE 'NCC%' OR kh.is_nha_cung_cap = 1)
                ORDER BY kh.ma_kh DESC 
                LIMIT 15";

        $stmt_ncc = $pdo->prepare($sql_ncc);
        $stmt_ncc->execute([$key, $key]);
        $suppliers = $stmt_ncc->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($suppliers as &$sup) {
            $ma_ncc = $sup['ma_ncc'];
            $sql_sd = "SELECT COALESCE(SUM(so_du_dau_ky), 0) AS no_dau_ky 
                       FROM so_du_cong_no 
                       WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(?) USING utf8mb4) COLLATE utf8mb4_unicode_ci
                         AND loai_doi_tuong = 'NCC'";
            $stmt_sd = $pdo->prepare($sql_sd);
            $stmt_sd->execute([$ma_ncc]);
            $no_dau_ky = (float)($stmt_sd->fetchColumn() ?: 0);

            $sql_ps = "SELECT SUM(ps_co - ps_no) AS du_no_hien_tai FROM so_chi_tiet_cong_no WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(?) USING utf8mb4) COLLATE utf8mb4_unicode_ci";
            $stmt_ps = $pdo->prepare($sql_ps);
            $stmt_ps->execute([$ma_ncc]);
            $du_no_hien_tai = $no_dau_ky + (float)($stmt_ps->fetchColumn() ?: 0);

            $sup['tong_du_no_hien_tai'] = round(abs($du_no_hien_tai), 2);
        }
        unset($sup);

        echo json_encode($suppliers, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 3. ENDPOINT AJAX TÌM KIẾM MÃ HÀNG TỪ 3 KHO
// ==========================================
if (isset($_GET['search_materials'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $term = trim($_GET['search_materials']);
    $like = "%" . $term . "%";

    try {
        $results = [];

        // Kho bao bì
        $stmt1 = $pdo->prepare("SELECT ma_bb AS ma_hang, ten_bb AS ten_hang, COALESCE(don_vi_tinh, 'Cái') AS don_vi_tinh, COALESCE(gia_nhap_bao_bi, 0) AS don_gia, 'KBB' AS kho, COALESCE(la_tui_pe, 0) AS la_tui_pe, COALESCE(so_cai_tren_kg, 0) AS so_cai_tren_kg FROM kho_bao_bi_vattu WHERE ma_bb LIKE ? OR ten_bb LIKE ? LIMIT 10");
        $stmt1->execute([$like, $like]);
        $results = array_merge($results, $stmt1->fetchAll(PDO::FETCH_ASSOC) ?: []);

        // Nguyên liệu
        $stmt2 = $pdo->prepare("SELECT ma_nl AS ma_hang, ten_nl AS ten_hang, COALESCE(don_vi_tinh, 'kg') AS don_vi_tinh, COALESCE(gia_nl, 0) AS don_gia, 'KNVL' AS kho, 0 AS la_tui_pe, 0 AS so_cai_tren_kg FROM nguyen_lieu WHERE ma_nl LIKE ? OR ten_nl LIKE ? LIMIT 10");
        $stmt2->execute([$like, $like]);
        $results = array_merge($results, $stmt2->fetchAll(PDO::FETCH_ASSOC) ?: []);

        // Kho R&D
        $stmt3 = $pdo->prepare("SELECT CAST(id_nl_thu_nghiem AS CHAR) AS ma_hang, CONCAT('Vật tư TN #', id_nl_thu_nghiem) AS ten_hang, 'g' AS don_vi_tinh, 0 AS don_gia, 'KRD' AS kho, 0 AS la_tui_pe, 0 AS so_cai_tren_kg FROM nhat_ky_kho_thi_nghiem WHERE CAST(id_nl_thu_nghiem AS CHAR) LIKE ? OR ma_phieu LIKE ? LIMIT 10");
        $stmt3->execute([$like, $like]);
        $results = array_merge($results, $stmt3->fetchAll(PDO::FETCH_ASSOC) ?: []);

        echo json_encode($results, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 4. ENDPOINT AJAX: SINH MÃ PHIẾU MUA HÀNG MỚI
// ==========================================
if (isset($_GET['generate_new_codes'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $max_num = 0;
    try {
        $stmt = $pdo->query("SELECT ma_phieu FROM nhat_ky_mua_hang_ncc");
        $all_p = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        foreach ($all_p as $p) {
            if (preg_match('/^NK(\d+)/i', trim($p), $matches)) {
                $num = (int)$matches[1];
                if ($num > $max_num) $max_num = $num;
            }
        }
    } catch (Exception $e) {}
    
    $next_num = $max_num + 1;
    $ma_phieu_moi = "NK" . str_pad($next_num, 5, '0', STR_PAD_LEFT) . "-" . date('y'); 

    echo json_encode([
        'ma_phieu' => $ma_phieu_moi,
        'mau_so_hd' => '1',
        'ky_hieu_hd' => '1C' . date('y') . 'MUA',
        'so_hoa_don' => '' // Để trống số hóa đơn đối với phiếu mới để không hiển thị dấu nhầm
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ==========================================
// 5. XÓA PHIẾU MUA HÀNG
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_delete'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();
        $ma_phieu = trim($_POST['ma_phieu'] ?? '');
        if (empty($ma_phieu)) throw new Exception("Không tìm thấy mã phiếu nhập kho cần xóa!");

        $stmt_chk = $pdo->prepare("SELECT trang_thai_nhap_kho FROM nhat_ky_mua_hang_ncc WHERE ma_phieu = ?");
        $stmt_chk->execute([$ma_phieu]);
        $trang_thai_nk = (int)$stmt_chk->fetchColumn();
        if ($trang_thai_nk === 1) {
            throw new Exception("Phiếu này đã được thủ kho xác nhận nhập kho, không thể xóa!");
        }

        $pdo->prepare("DELETE FROM nhat_ky_mua_hang_ncc WHERE ma_phieu = ?")->execute([$ma_phieu]);
        $pdo->prepare("DELETE FROM nhat_ky_mua_hang_ncc_chi_tiet WHERE ma_phieu = ?")->execute([$ma_phieu]);
        $pdo->prepare("DELETE FROM so_chi_tiet_cong_no WHERE so_chung_tu = ?")->execute([$ma_phieu]);

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Đã xóa thành công phiếu mua hàng [$ma_phieu]!"], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 6. LƯU LỆNH MUA HÀNG & GHI SỔ CÔNG NỢ NCC
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['action_import']) || isset($_POST['action_edit']))) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();
        
        $ma_phieu = trim($_POST['ma_phieu'] ?? '');
        if (empty($ma_phieu)) throw new Exception("Vui lòng nhập mã phiếu mua hàng!");

        $trang_thai = isset($_POST['trang_thai']) ? (int)$_POST['trang_thai'] : 1;
        $ma_ncc = trim($_POST['ma_ncc_hidden'] ?? '');
        $ten_ncc = trim($_POST['nha_cung_cap_ten_input'] ?? '');
        $dien_giai = trim($_POST['dien_giai'] ?? 'Mua vật tư nhập kho');
        
        $nguoi_giao_hang = trim($_POST['nguoi_giao_hang'] ?? '');
        $nv_mua_hang     = trim($_POST['nv_mua_hang'] ?? '');
        $kem_theo        = trim($_POST['kem_theo'] ?? '');
        $dieu_khoan_tt   = trim($_POST['dieu_khoan_tt'] ?? '');
        $so_ngay_no      = (int)($_POST['so_ngay_no'] ?? 0);

        $ngay_hach_toan = trim($_POST['ngay_hach_toan'] ?? date('Y-m-d'));
        $ngay_chung_tu  = trim($_POST['ngay_chung_tu'] ?? date('Y-m-d'));
        $ngay_hoa_don   = trim($_POST['ngay_hoa_don'] ?? date('Y-m-d'));
        $han_thanh_toan = trim($_POST['han_thanh_toan'] ?? date('Y-m-d'));

        $mau_so_hd  = trim($_POST['mau_so_hd'] ?? '1');
        $ky_hieu_hd = trim($_POST['ky_hieu_hd'] ?? '');
        $so_hoa_don = trim($_POST['so_hoa_don'] ?? '');
        $hinh_thuc_tt = trim($_POST['hinh_thuc_tt'] ?? 'CHUA_THANH_TOAN');
        $nguoi_lap  = trim($_POST['nguoi_lap'] ?? $user_name);

        if (empty($ma_ncc)) throw new Exception("Vui lòng chọn Nhà cung cấp!");
        if (empty($_POST['items']) || !is_array($_POST['items'])) throw new Exception("Vui lòng nhập ít nhất một dòng hàng mua!");

        $stmt_chk = $pdo->prepare("SELECT trang_thai_nhap_kho FROM nhat_ky_mua_hang_ncc WHERE ma_phieu = ?");
        $stmt_chk->execute([$ma_phieu]);
        $old_trang_thai_nk = $stmt_chk->fetchColumn();
        if ($old_trang_thai_nk !== false && (int)$old_trang_thai_nk === 1) {
            throw new Exception("Phiếu này đã được thủ kho xác nhận nhập kho, không thể chỉnh sửa!");
        }

        $pdo->prepare("DELETE FROM nhat_ky_mua_hang_ncc WHERE ma_phieu = ?")->execute([$ma_phieu]);
        $pdo->prepare("DELETE FROM nhat_ky_mua_hang_ncc_chi_tiet WHERE ma_phieu = ?")->execute([$ma_phieu]);
        $pdo->prepare("DELETE FROM so_chi_tiet_cong_no WHERE so_chung_tu = ?")->execute([$ma_phieu]);

        $tong_tien_truoc_thue = 0;
        $tong_tien_thue_vat = 0;

        $items_to_insert = [];
        foreach ($_POST['items'] as $row) {
            $ma_hang = trim($row['ma_hang'] ?? '');
            if (empty($ma_hang)) continue;

            $ten_hang = trim($row['ten_hang'] ?? '');
            $dvt = trim($row['dvt'] ?? 'kg');
            $so_luong = (float)($row['so_luong'] ?? 0); 
            $don_gia = (float)($row['don_gia'] ?? 0);
            $vat_percent = isset($row['vat_percent']) ? (float)$row['vat_percent'] : 0;
            
            $tk_no = trim($row['tk_no'] ?? '152');
            $tk_co = trim($row['tk_co'] ?? '331');
            $kho = trim($row['kho'] ?? 'KNVL');
            $tk_kho = trim($row['tk_kho'] ?? '152');

            $thanh_tien = (float)($row['thanh_tien'] ?? ($so_luong * $don_gia));
            $tien_thue_vat = round($thanh_tien * ($vat_percent / 100), 2);
            $gia_tri_nhap_kho = $thanh_tien;

            $tong_tien_truoc_thue += $thanh_tien;
            $tong_tien_thue_vat += $tien_thue_vat;

            $items_to_insert[] = [
                'ma_phieu' => $ma_phieu,
                'ma_hang_hoa' => $ma_hang,
                'ten_hang_hoa' => $ten_hang,
                'dvt' => $dvt,
                'so_luong' => $so_luong,
                'don_gia' => $don_gia,
                'thanh_tien' => $thanh_tien,
                'vat_percent' => $vat_percent,
                'tien_thue_vat' => $tien_thue_vat,
                'tk_no' => $tk_no,
                'tk_co' => $tk_co,
                'kho' => $kho,
                'tk_kho' => $tk_kho,
                'gia_tri_nhap_kho' => $gia_tri_nhap_kho
            ];
        }

        if (empty($items_to_insert)) throw new Exception("Danh sách hàng mua không hợp lệ!");

        $tong_tien_thanh_toan = $tong_tien_truoc_thue + $tong_tien_thue_vat;

        $sql_master = "INSERT INTO nhat_ky_mua_hang_ncc (ma_phieu, ma_ncc, ten_ncc, dien_giai, tong_tien_truoc_thue, tien_thue_vat, tong_tien_thanh_toan, mau_so_hd, ky_hieu_hd, so_hoa_don, ngay_hoa_don, ngay_hach_toan, han_thanh_toan, trang_thai, nguoi_lap, hinh_thuc_tt, nguoi_giao_hang, nv_mua_hang, kem_theo, dieu_khoan_tt, so_ngay_no, trang_thai_nhap_kho)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)";
        $stmt_m = $pdo->prepare($sql_master);
        $stmt_m->execute([
            $ma_phieu, $ma_ncc, $ten_ncc, $dien_giai, $tong_tien_truoc_thue, $tong_tien_thue_vat, $tong_tien_thanh_toan,
            $mau_so_hd, $ky_hieu_hd, $so_hoa_don, $ngay_hoa_don, $ngay_hach_toan, $han_thanh_toan, $trang_thai, $nguoi_lap, $hinh_thuc_tt,
            $nguoi_giao_hang, $nv_mua_hang, $kem_theo, $dieu_khoan_tt, $so_ngay_no
        ]);
        $phieu_id = $pdo->lastInsertId();

        $sql_detail = "INSERT INTO nhat_ky_mua_hang_ncc_chi_tiet (phieu_id, ma_phieu, ma_hang_hoa, ten_hang_hoa, dvt, so_luong, don_gia, thanh_tien, vat_percent, tien_thue_vat, tk_no, tk_co, kho, tk_kho, gia_tri_nhap_kho)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt_d = $pdo->prepare($sql_detail);
        foreach ($items_to_insert as $it) {
            $stmt_d->execute([
                $phieu_id, $it['ma_phieu'], $it['ma_hang_hoa'], $it['ten_hang_hoa'], $it['dvt'],
                $it['so_luong'], $it['don_gia'], $it['thanh_tien'], $it['vat_percent'], $it['tien_thue_vat'],
                $it['tk_no'], $it['tk_co'], $it['kho'], $it['tk_kho'], $it['gia_tri_nhap_kho']
            ]);
        }

        if ($trang_thai === 1) {
            $sql_cn = "INSERT INTO so_chi_tiet_cong_no (so_chung_tu, ngay_hach_toan, ngay_chung_tu, ma_doi_tuong, ten_doi_tuong, loai_doi_tuong, dien_giai, tk_cong_no, ps_no, ps_co, so_hoa_don, ngay_hoa_don)
                        VALUES (?, ?, ?, ?, ?, 'NCC', ?, '331', 0, ?, ?, ?)";
            $stmt_cn = $pdo->prepare($sql_cn);
            $stmt_cn->execute([
                $ma_phieu, $ngay_hach_toan, $ngay_chung_tu, $ma_ncc, $ten_ncc,
                "Mua hàng hóa đơn " . $so_hoa_don . " - " . $dien_giai,
                $tong_tien_thanh_toan, $so_hoa_don, $ngay_hoa_don
            ]);
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Lập chứng từ mua hàng thành công (Đã treo số lượng chờ thủ kho xác nhận) [Tổng thanh toán: " . number_format($tong_tien_thanh_toan) . " VNĐ].", 'ma_phieu' => $ma_phieu], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 7. TRUY VẤN DỮ LIỆU MASTER GRID BAN ĐẦU
// ==========================================
$from_date = $_GET['from_date'] ?? date('Y-m-01');
$to_date   = $_GET['to_date'] ?? date('Y-m-d');

$where = ["1=1"];
$params = [];
if ($from_date) { $where[] = "ngay_hach_toan >= ?"; $params[] = $from_date; }
if ($to_date)   { $where[] = "ngay_hach_toan <= ?"; $params[] = $to_date; }
$where_clause = implode(" AND ", $where);

$sql_kpi = "SELECT COUNT(id) as tong_so_phieu, SUM(tong_tien_truoc_thue) as tong_tien_hang, SUM(tien_thue_vat) as tong_thue, SUM(tong_tien_thanh_toan) as tong_thanh_toan FROM nhat_ky_mua_hang_ncc WHERE $where_clause";
$stmt_kpi = $pdo->prepare($sql_kpi); $stmt_kpi->execute($params); $kpi_data = $stmt_kpi->fetch(PDO::FETCH_ASSOC);

$sql_list = "SELECT * FROM nhat_ky_mua_hang_ncc WHERE $where_clause ORDER BY ngay_hach_toan DESC, id DESC";
$stmt_list = $pdo->prepare($sql_list); $stmt_list->execute($params); $list_phieu = $stmt_list->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Quản Lý Mua Hàng & Nhập Kho Chuẩn MISA</title>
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

        .misa-window { border: 1px solid #003366; background: #c2d9f3; box-shadow: 0 4px 10px rgba(0,0,0,0.15); border-radius: 3px; overflow: hidden; }
        .misa-titlebar { background: linear-gradient(to bottom, #2b5895, #123362); color: #fff; padding: 3px 8px; font-weight: bold; font-size: 12px; display: flex; justify-content: space-between; }
        
        .misa-toolbar { background: linear-gradient(to bottom, #f2f7fe, #d8e5f6); border-bottom: 1px solid #99bbe8; padding: 3px 6px; display: flex; gap: 2px; flex-wrap: wrap; align-items: center; }
        .misa-btn { background: transparent; border: 1px solid transparent; padding: 2px 7px; border-radius: 2px; cursor: pointer; font-size: 11px; display: flex; flex-direction: column; align-items: center; color: #000; text-decoration: none; }
        .misa-btn:hover:not(:disabled) { background: #ffe8a6; border-color: #e6a100; }
        .misa-btn i { font-size: 14px; margin-bottom: 2px; color: #004080; }
        .misa-btn-sep { width: 1px; background: #a0b8d7; margin: 2px 4px; height: 28px; }
        .misa-btn:disabled { opacity: 0.45; cursor: not-allowed !important; background: transparent !important; border-color: transparent !important; color: #64748b !important; }

        .misa-form-header { padding: 6px 10px; background: #eef4fb; border-bottom: 1px solid #b5cde8; }
        .misa-doc-type-bar { display: flex; align-items: center; gap: 12px; margin-bottom: 6px; font-weight: 600; font-size: 12px; }
        
        .misa-box { border: 1px solid #a3bad9; background: #fff; padding: 6px; border-radius: 3px; position: relative; }
        .misa-box-title { position: absolute; top: -8px; left: 8px; background: #fff; padding: 0 4px; font-size: 10.5px; font-weight: bold; color: #003366; }
        
        .misa-field { display: flex; align-items: center; margin-bottom: 3px; }
        .misa-field label { width: 105px; font-size: 11px; color: #000; flex-shrink: 0; }
        .misa-input { border: 1px solid #99bbe8; height: 21px; padding: 1px 4px; font-size: 11.5px; width: 100%; box-sizing: border-box; background: #fff; }
        .misa-input:focus { border-color: #000; outline: none; background: #ffffd9; }
        .misa-input[readonly] { background: #f0f0f0; }

        .misa-sub-tabs { display: flex; background: #c2d9f3; border-bottom: 1px solid #99bbe8; padding-left: 2px; margin-bottom: 4px; }
        .misa-sub-tab { padding: 2px 10px; border: 1px solid #99bbe8; border-bottom: none; background: #dceafb; cursor: pointer; border-top-left-radius: 3px; border-top-right-radius: 3px; margin-right: 2px; font-weight: 600; font-size: 11px; color: #003366; }
        .misa-sub-tab.active { background: #fff; border-top: 2px solid #2563eb; color: #000; border-bottom: 1px solid #fff; }

        .misa-tabs { display: flex; background: #c2d9f3; border-bottom: 1px solid #99bbe8; padding-left: 6px; margin-top: 4px; }
        .misa-tab { padding: 3px 12px; border: 1px solid #99bbe8; border-bottom: none; background: #dceafb; cursor: pointer; border-top-left-radius: 3px; border-top-right-radius: 3px; margin-right: 2px; font-weight: 600; color: #003366; font-size: 11.5px; }
        .misa-tab.active { background: #fff; border-top: 2px solid #16a34a; color: #000; border-bottom: 1px solid #fff; }

        .grid-wrapper { background: #fff; border: 1px solid #99bbe8; max-height: 240px; min-height: 160px; overflow-y: auto; overflow-x: auto; position: relative; }
        .misa-table { width: 100%; border-collapse: collapse; min-width: 1500px; }
        .misa-table th { background: linear-gradient(to bottom, #f0f5fc, #d5e4f7); border: 1px solid #99bbe8; padding: 3px 5px; font-weight: bold; text-align: center; font-size: 11px; color: #00264d; white-space: nowrap; position: sticky; top: 0; z-index: 2; }
        .misa-table td { border: 1px solid #d0d0d0; padding: 1px 2px; vertical-align: middle; }
        .misa-table tr:hover { background: #eef6ff; }
        
        .misa-grid-summary { background: #e6f2ff; border: 1px solid #99bbe8; border-top: 2px solid #005c99; display: flex; justify-content: space-between; padding: 3px 10px; font-weight: bold; font-size: 11.5px; }
        .misa-bottom-panel { background: #eef4fb; border-top: 1px solid #a3bad9; padding: 6px 12px; display: flex; justify-content: space-between; align-items: flex-end; }
        .total-val-box { font-size: 12px; font-weight: bold; text-align: right; }
        .total-grand { font-size: 14px; color: #16a34a !important; }

        .search-results { position: absolute; top: 100%; left: 0; right: 0; z-index: 9999; background: #fff; border: 1px solid #005c99; max-height: 220px; overflow-y: auto; box-shadow: 0 4px 8px rgba(0,0,0,0.2); }
        .search-item { padding: 4px 8px; cursor: pointer; border-bottom: 1px solid #eee; font-size: 11.5px; }
        .search-item:hover { background: #3399ff; color: #fff; }
        .font-mono { font-family: 'Consolas', monospace; }

        /* CON DẤU ĐÃ NHẬN HÓA ĐƠN */
        .misa-invoice-stamp {
            position: absolute;
            right: 15px;
            top: 10px;
            border: 2px solid #dc2626;
            color: #dc2626;
            font-weight: 900;
            padding: 2px 10px;
            border-radius: 3px;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            background: #fff;
            box-shadow: 0 2px 4px rgba(220, 38, 38, 0.1);
            display: none;
            z-index: 5;
        }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>
        
        <!-- HEADER TRANG -->
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <h4 class="fw-bold text-dark mb-0"><i class="fa-solid fa-cart-arrow-down text-success me-2"></i>QUẢN LÝ MUA HÀNG & CHỜ NHẬP KHO</h4>
                <p class="text-muted small mb-0">Hệ thống chứng từ mua hàng - Số lượng được treo chờ thủ kho kiểm đếm thực tế</p>
            </div>
            <div>
                <button onclick="moModalMuaHangMoi()" class="btn btn-sm btn-success fw-bold px-3"><i class="fa-solid fa-plus me-1"></i> + Lập chứng từ mua hàng (F2)</button>
            </div>
        </div>

        <!-- KPIS -->
        <div class="row g-2 mb-2">
            <div class="col-md-3">
                <div class="card card-kpi p-2 border-start border-4 border-success">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Tổng số chứng từ</div>
                    <div class="fs-6 fw-bold text-dark"><?= number_format($kpi_data['tong_so_phieu'] ?? 0) ?> <small class="text-muted">phiếu</small></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-kpi p-2 border-start border-4 border-primary">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Tổng tiền hàng</div>
                    <div class="fs-6 fw-bold text-primary"><?= number_format($kpi_data['tong_tien_hang'] ?? 0) ?> <small class="text-muted">đ</small></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-kpi p-2 border-start border-4 border-info">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Tổng tiền thuế GTGT</div>
                    <div class="fs-6 fw-bold text-info"><?= number_format($kpi_data['tong_thue'] ?? 0) ?> <small class="text-muted">đ</small></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-kpi p-2 border-start border-4 border-success">
                    <div class="text-muted small fw-bold text-uppercase" style="font-size:10px;">Tổng thanh toán (+VAT)</div>
                    <div class="fs-6 fw-bold text-success"><?= number_format($kpi_data['tong_thanh_toan'] ?? 0) ?> <small class="text-muted">đ</small></div>
                </div>
            </div>
        </div>

        <!-- BỘ LỌC THỜI GIAN -->
        <div class="bg-white p-2 border rounded mb-2">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Từ ngày hạch toán</label>
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?= htmlspecialchars($from_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Đến ngày hạch toán</label>
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?= htmlspecialchars($to_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-dark btn-sm w-100 fw-semibold"><i class="fa-solid fa-filter me-1"></i> Lọc dữ liệu</button>
                    <a href="purchase_import.php" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-rotate-left"></i></a>
                </div>
            </form>
        </div>

        <!-- TOOLBAR MASTER -->
        <div class="misa-toolbar-grid">
            <button class="btn-misa-grid text-success" onclick="moModalMuaHangMoi()"><i class="fa-solid fa-plus me-1"></i> Thêm mới (F2)</button>
            <button class="btn-misa-grid text-warning" onclick="suaPhieuHienTai()"><i class="fa-solid fa-pen-to-square me-1"></i> Sửa chứng từ</button>
            <button class="btn-misa-grid text-primary" onclick="xemPhieuHienTai()"><i class="fa-solid fa-folder-open me-1"></i> Xem chi tiết</button>
            <button class="btn-misa-grid text-secondary" onclick="location.reload()"><i class="fa-solid fa-rotate me-1"></i> Nạp lại</button>
        </div>

        <!-- MASTER GRID -->
        <div class="card border border-top-0 rounded-0 rounded-bottom shadow-sm overflow-hidden mb-3">
            <div class="card-body p-2">
                <table class="table table-hover table-custom align-middle mb-0" id="tableMuaHang" style="width:100%;">
                    <thead>
                        <tr>
                            <th class="text-center">STT</th>
                            <th>Mã Phiếu</th>
                            <th>Trạng Thái Nhập Kho</th>
                            <th>Ngày Hạch Toán</th>
                            <th>Mã NCC</th>
                            <th>Tên Nhà Cung Cấp</th>
                            <th>Số Hóa Đơn</th>
                            <th>Ngày HĐ</th>
                            <th class="text-end">Tiền Hàng</th>
                            <th class="text-end">Tiền Thuế GTGT</th>
                            <th class="text-end">Tổng Thanh Toán</th>
                            <th>Diễn Giải</th>
                            <th>Người Lập</th>
                            <th class="text-center">Thao Tác</th>
                        </tr>
                        <tr class="bg-light filter-row">
                            <th></th>
                            <th><input type="text" class="column-search-input" placeholder="Mã phiếu..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Trạng thái..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Ngày..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Mã NCC..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Tên NCC..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Số HĐ..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Ngày HĐ..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="Tiền hàng..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="Thuế..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="Tổng..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Diễn giải..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Người lập..."></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($list_phieu as $stt => $row): ?>
                            <tr data-ma-phieu="<?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?>">
                                <td class="text-center fw-bold text-muted"><?= $stt + 1 ?></td>
                                <td class="fw-bold text-success font-mono"><?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <?php if ((int)($row['trang_thai_nhap_kho'] ?? 0) === 1): ?>
                                        <span class="badge bg-success"><i class="fa-solid fa-check me-1"></i>Đã nhập kho</span>
                                    <?php else: ?>
                                        <span class="badge" style="color: #dc2626; font-weight: bold;"><i class="fa-solid fa-file-invoice-dollar me-1"></i>Đã nhận hóa đơn</span>
                                    <?php endif; ?>
                                </td>
                                <td class="font-mono"><?= date('d/m/Y', strtotime($row['ngay_hach_toan'])) ?></td>
                                <td class="font-mono text-danger"><?= htmlspecialchars($row['ma_ncc'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($row['ten_ncc'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-mono"><?= htmlspecialchars($row['so_hoa_don'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-mono"><?= $row['ngay_hoa_don'] ? date('d/m/Y', strtotime($row['ngay_hoa_don'])) : '---' ?></td>
                                <td class="text-end fw-bold text-primary font-mono"><?= number_format($row['tong_tien_truoc_thue']) ?> đ</td>
                                <td class="text-end font-mono text-muted"><?= number_format($row['tien_thue_vat']) ?> đ</td>
                                <td class="text-end fw-bold text-success font-mono"><?= number_format($row['tong_tien_thanh_toan']) ?> đ</td>
                                <td><?= htmlspecialchars($row['dien_giai'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($row['nguoi_lap'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-outline-warning btn-sm rounded-circle p-1 px-2 shadow-sm me-1" onclick="editDetailModal('<?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?>')" title="Sửa chứng từ">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-primary btn-sm rounded-circle p-1 px-2 shadow-sm me-1" onclick="viewDetailModal('<?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?>')" title="Xem chứng từ">
                                        <i class="fa-solid fa-eye"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- DETAIL GRID BÊN DƯỚI -->
        <div class="detail-pane-header d-flex justify-content-between align-items-center">
            <span><i class="fa-solid fa-list-check me-2 text-warning"></i>CHI TIẾT VẬT TƯ PHIẾU ĐANG CHỌN: <strong id="lblActivePhieu" class="text-warning font-mono">---</strong></span>
        </div>
        <div class="detail-pane-body p-2">
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle mb-0" style="font-size: 11.5px; white-space: nowrap;">
                    <thead class="table-dark text-center">
                        <tr>
                            <th style="width: 30px;">STT</th>
                            <th>Mã Hàng Hóa</th>
                            <th>Tên Hàng Hóa</th>
                            <th>ĐVT</th>
                            <th>Kho Nhập</th>
                            <th>TK Kho</th>
                            <th>TK Nợ</th>
                            <th>TK Có</th>
                            <th>Số Lượng</th>
                            <th>Đơn Giá (/kg)</th>
                            <th>Thành Tiền</th>
                            <th>% Thuế</th>
                            <th>Tiền Thuế</th>
                        </tr>
                    </thead>
                    <tbody id="tblDetailGridBody">
                        <tr><td colspan="13" class="text-center text-muted py-3">Click chọn dòng phiếu mua hàng ở trên để xem chi tiết</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL POPUP CHỨNG TỪ MUA HÀNG MISA -->
    <div class="modal fade" id="modalMisaDocument" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-fullscreen p-2">
            <div class="modal-content border-0 bg-transparent">
                <div class="misa-window">
                    <div class="misa-titlebar">
                        <span id="modalMisaTitle">Phiếu mua hàng & Chờ nhập kho - CÔNG TY TNHH AMIBOND</span>
                        <div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    </div>

                    <div class="misa-toolbar">
                        <button type="button" class="misa-btn" onclick="moModalMuaHangMoi()"><i class="fa-solid fa-file-circle-plus"></i>Thêm</button>
                        <button type="button" class="misa-btn" id="btnModalEdit" onclick="chuyenSangCheDoSua()"><i class="fa-solid fa-pen-to-square"></i>Sửa</button>
                        <button type="button" class="misa-btn" id="btnModalSave" onclick="submitImport(1)"><i class="fa-solid fa-floppy-disk text-success"></i>Cất</button>
                        <button type="button" class="misa-btn text-danger" id="btnModalDelete" onclick="xoaPhieuHienTai()"><i class="fa-solid fa-trash-can text-danger"></i>Xóa</button>
                        <button type="button" class="misa-btn" onclick="location.reload()"><i class="fa-solid fa-rotate-left"></i>Hoàn</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn" id="btnModalAddRow" onclick="addNewRow()"><i class="fa-solid fa-plus text-success"></i>Thêm dòng</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn" data-bs-dismiss="modal"><i class="fa-solid fa-power-off text-danger"></i>Đóng</button>
                    </div>

                    <form id="formImport">
                        <input type="hidden" name="action_import" value="1">
                        <input type="hidden" name="ma_ncc_hidden" id="ma_ncc_hidden">
                        <input type="hidden" name="nha_cung_cap_ten_input" id="nha_cung_cap_ten_hidden">

                        <div class="misa-form-header position-relative">
                            <!-- CON DẤU ĐÃ NHẬN HÓA ĐƠN -->
                            <div id="stampNhanHoaDon" class="misa-invoice-stamp"><i class="fa-solid fa-check-double me-1"></i>ĐÃ NHẬN HÓA ĐƠN</div>

                            <div class="misa-doc-type-bar">
                                <span style="font-size: 14px; color: #003366; font-weight: bold;"><i class="fa-solid fa-file-invoice me-1"></i> LẬP CHỨNG TỪ MUA HÀNG (Treo số lượng chờ thủ kho kiểm đếm thực tế)</span>
                            </div>

                            <!-- SUB TABS MISA -->
                            <div class="misa-sub-tabs mt-1">
                                <div class="misa-sub-tab active" id="subTab1" onclick="switchHeaderTab(1)">1. Thông tin chung & Thanh toán</div>
                                <div class="misa-sub-tab" id="subTab2" onclick="switchHeaderTab(2)">2. Hóa đơn GTGT</div>
                                <div class="misa-sub-tab" id="subTab3" onclick="switchHeaderTab(3)">3. Khác & Nhân sự</div>
                            </div>

                            <!-- SUB 1 -->
                            <div id="subTabContent1" class="sub-tab-panel">
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Thông tin chung</span>
                                            
                                            <!-- Nhà cung cấp -->
                                            <div class="misa-field mt-1">
                                                <label>Nhà cung cấp <span class="text-danger">*</span></label>
                                                <div class="d-flex gap-1 w-100 position-relative">
                                                    <input type="text" id="ncc_search" class="misa-input fw-bold text-success font-mono" style="width: 120px;" placeholder="Mã NCC..." autocomplete="off">
                                                    <input type="text" id="ten_ncc_display" class="misa-input fw-bold w-100" readonly placeholder="Tên nhà cung cấp tự động hiển thị...">
                                                    <div id="ncc_results" class="search-results d-none"></div>
                                                </div>
                                            </div>

                                            <!-- Người giao hàng -->
                                            <div class="misa-field">
                                                <label>Người giao hàng</label>
                                                <input type="text" name="nguoi_giao_hang" id="nguoi_giao_hang" class="misa-input" placeholder="Họ tên người giao hàng...">
                                            </div>

                                            <!-- Diễn giải -->
                                            <div class="misa-field">
                                                <label>Diễn giải</label>
                                                <input type="text" name="dien_giai" id="dien_giai" class="misa-input" value="Mua vật tư nhập kho từ nhà cung cấp">
                                            </div>

                                            <!-- NV mua hàng & Kèm theo -->
                                            <div class="row g-1 mt-1">
                                                <div class="col-md-6">
                                                    <div class="misa-field">
                                                        <label>NV mua hàng</label>
                                                        <input type="text" name="nv_mua_hang" id="nv_mua_hang" class="misa-input" value="<?= htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8') ?>" placeholder="Tên nhân viên mua hàng...">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="misa-field">
                                                        <label style="width: 75px;">Kèm theo</label>
                                                        <input type="text" name="kem_theo" id="kem_theo" class="misa-input" placeholder="Số chứng từ gốc...">
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Điều khoản thanh toán & Số ngày được nợ -->
                                            <div class="row g-1 mt-1 border-top pt-1">
                                                <div class="col-md-6">
                                                    <div class="misa-field">
                                                        <label>Điều khoản TT</label>
                                                        <select name="dieu_khoan_tt" id="dieu_khoan_tt" class="misa-input" onchange="tinhHanThanhToan()">
                                                            <option value="THANH_TOAN_NGAY">Thanh toán ngay</option>
                                                            <option value="CONG_NO_30" selected>Công nợ 30 ngày</option>
                                                            <option value="CONG_NO_60">Công nợ 60 ngày</option>
                                                            <option value="CONG_NO_90">Công nợ 90 ngày</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="misa-field">
                                                        <label style="width: 85px;">Số ngày được nợ</label>
                                                        <input type="number" name="so_ngay_no" id="so_ngay_no" class="misa-input text-center fw-bold font-mono" value="30" oninput="tinhHanThanhToan()">
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="misa-field">
                                                <label>Hạn thanh toán</label>
                                                <div class="d-flex gap-2 w-100 align-items-center">
                                                    <input type="date" name="han_thanh_toan" id="han_thanh_toan" class="misa-input" value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
                                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 font-mono text-nowrap" style="font-size: 11px;" onclick="Swal.fire('Nhắc việc', 'Đã thêm lịch nhắc thanh toán vào hệ thống!', 'success')"><i class="fa-solid fa-clock me-1"></i>Thêm nhắc việc...</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-4">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Chứng từ</span>
                                            <div class="misa-field mt-1"><label style="width: 95px;">Ngày hạch toán</label><input type="date" name="ngay_hach_toan" id="ngay_hach_toan" class="misa-input" value="<?= date('Y-m-d') ?>"></div>
                                            <div class="misa-field"><label style="width: 95px;">Ngày chứng từ</label><input type="date" name="ngay_chung_tu" id="ngay_chung_tu" class="misa-input" value="<?= date('Y-m-d') ?>"></div>
                                            <div class="misa-field"><label style="width: 95px;">Số phiếu <span class="text-danger">*</span></label><input type="text" name="ma_phieu" id="ma_phieu" class="misa-input fw-bold text-success font-mono" placeholder="Nhập mã phiếu..."></div>
                                            
                                            <div class="mt-3 p-2 bg-light border rounded small">
                                                <div class="fw-bold text-primary mb-1"><i class="fa-solid fa-circle-info me-1"></i> Quy trình kiểm soát:</div>
                                                - Sau khi cất phiếu, số lượng hàng hóa sẽ được **treo ở trạng thái chờ**.<br>
                                                - Tồn kho thực tế **chưa tăng** cho đến khi thủ kho tiến hành kiểm đếm và xác nhận nhập kho.
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- SUB 2 -->
                            <div id="subTabContent2" class="sub-tab-panel d-none">
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Thông tin thuế</span>
                                            <div class="misa-field mt-1"><label>Mã số thuế NCC</label><input type="text" id="ma_so_thue" class="misa-input font-mono" readonly></div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Hóa đơn GTGT</span>
                                            <div class="misa-field mt-1"><label style="width: 80px;">Mẫu số HĐ</label><input type="text" name="mau_so_hd" id="mau_so_hd" class="misa-input" value="1"></div>
                                            <div class="misa-field"><label style="width: 80px;">Ký hiệu HĐ</label><input type="text" name="ky_hieu_hd" id="ky_hieu_hd" class="misa-input fw-bold"></div>
                                            <div class="misa-field"><label style="width: 80px;">Số hóa đơn</label><input type="text" name="so_hoa_don" id="so_hoa_don" class="misa-input fw-bold text-success font-mono" placeholder="Nhập số hóa đơn..." oninput="checkInvoiceStampStatus()"></div>
                                            <div class="misa-field"><label style="width: 80px;">Ngày HĐ</label><input type="date" name="ngay_hoa_don" id="ngay_hoa_don" class="misa-input" value="<?= date('Y-m-d') ?>"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- SUB 3 -->
                            <div id="subTabContent3" class="sub-tab-panel d-none">
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Thanh toán khác</span>
                                            <div class="misa-field mt-1">
                                                <label>Hình thức TT</label>
                                                <select name="hinh_thuc_tt" id="hinh_thuc_tt" class="misa-input">
                                                    <option value="CHUA_THANH_TOAN">Chưa thanh toán (Ghi sổ công nợ 331)</option>
                                                    <option value="TIEN_MAT">Tiền mặt / Chuyển khoản ngay</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Nhân sự lập phiếu</span>
                                            <div class="misa-field mt-1"><label style="width: 90px;">Người lập</label><input type="text" name="nguoi_lap" class="misa-input" value="<?= htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8') ?>"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- MAIN TABS MISA GRID -->
                        <div class="misa-tabs">
                            <div class="misa-tab active" onclick="switchTab(1, this)"><u>1</u>. Hàng tiền</div>
                            <div class="misa-tab" onclick="switchTab(2, this)"><u>2</u>. Thuế</div>
                            <div class="misa-tab" onclick="switchTab(3, this)"><u>3</u>. Kho & Chọn Kho Nhập</div>
                        </div>

                        <div class="grid-wrapper">
                            <table class="misa-table" id="gridMaterials">
                                <thead>
                                    <tr id="gridHeaderRow"></tr>
                                </thead>
                                <tbody id="gridBody"></tbody>
                            </table>
                        </div>

                        <div class="misa-grid-summary">
                            <div>Số dòng = <span id="lbl_so_dong">0</span></div>
                            <div class="d-flex gap-4">
                                <span>Tiền hàng trước thuế: <span id="lbl_tong_tien">0</span> đ</span>
                            </div>
                        </div>

                        <div class="misa-bottom-panel">
                            <div></div>
                            <div class="total-val-box">
                                <div>Tổng tiền hàng: <span id="total_money_before_vat">0</span> đ</div>
                                <div>Tiền thuế GTGT: <span id="total_vat_display" class="text-success">0</span> đ</div>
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
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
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

    let currentHeaderTab = 1;
    function switchHeaderTab(tabIdx) {
        currentHeaderTab = tabIdx;
        document.querySelectorAll('.misa-sub-tab').forEach(t => t.classList.remove('active'));
        document.querySelectorAll('.sub-tab-panel').forEach(p => p.classList.add('d-none'));
        document.getElementById(`subTab${tabIdx}`).classList.add('active');
        document.getElementById(`subTabContent${tabIdx}`).classList.remove('d-none');
    }

    function tinhHanThanhToan() {
        let ngayHachToanVal = document.getElementById('ngay_hach_toan').value;
        let soNgayNo = parseInt(document.getElementById('so_ngay_no').value) || 0;
        if (!ngayHachToanVal) return;

        let d = new Date(ngayHachToanVal);
        d.setDate(d.getDate() + soNgayNo);
        let yyyy = d.getFullYear();
        let mm = String(d.getMonth() + 1).padStart(2, '0');
        let dd = String(d.getDate()).padStart(2, '0');
        document.getElementById('han_thanh_toan').value = `${yyyy}-${mm}-${dd}`;
    }

    document.getElementById('ngay_hach_toan').addEventListener('change', tinhHanThanhToan);

    function checkInvoiceStampStatus() {
        let soHoaDon = document.getElementById('so_hoa_don').value.trim();
        let stamp = document.getElementById('stampNhanHoaDon');
        if (soHoaDon !== '') {
            stamp.style.display = 'block';
        } else {
            stamp.style.display = 'none';
        }
    }

    $(document).ready(function() {
        var table = $('#tableMuaHang').DataTable({
            "scrollX": true, "scrollCollapse": true, "autoWidth": false,
            "language": {
                "sProcessing": "Đang xử lý...", "sLengthMenu": "Hiển thị _MENU_ dòng",
                "sZeroRecords": "Không tìm thấy dữ liệu phù hợp", "sInfo": "Hiển thị từ _START_ đến _END_ trong tổng số _TOTAL_ dòng",
                "sSearch": "Tìm kiếm:", "oPaginate": { "sFirst": "Đầu", "sPrevious": "Trước", "sNext": "Tiếp", "sLast": "Cuối" }
            },
            "pageLength": 15, "order": [], "columnDefs": [{ "orderable": false, "targets": [0, 13] }]
        });

        var clickTimer = null;
        $('#tableMuaHang').on('click', 'tbody tr', function (e) {
            if ($(e.target).closest('button, a, i, input').length) return;
            var trElement = this;
            if (clickTimer) {
                clearTimeout(clickTimer);
                clickTimer = null;
                var maPhieu = $(trElement).attr('data-ma-phieu');
                if (maPhieu) viewDetailModal(maPhieu);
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

        const firstRow = document.querySelector('#tableMuaHang tbody tr');
        if (firstRow) chonDongMaster(firstRow);
        renderGridHeader(1);
    });

    function chonDongMaster(tr) {
        document.querySelectorAll('#tableMuaHang tbody tr').forEach(r => r.classList.remove('selected-row'));
        tr.classList.add('selected-row');
        activeSelectedMaPhieu = tr.getAttribute('data-ma-phieu');
        document.getElementById('lblActivePhieu').innerText = activeSelectedMaPhieu;

        fetch(`?get_detail_phieu=${encodeURIComponent(activeSelectedMaPhieu)}`)
            .then(r => r.json())
            .then(res => {
                const tbody = document.getElementById('tblDetailGridBody');
                tbody.innerHTML = '';
                let details = res.details || [];
                if (details.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="13" class="text-center text-muted py-3">Không có dòng chi tiết hàng hóa nào.</td></tr>';
                    return;
                }
                details.forEach((item, idx) => {
                    tbody.innerHTML += `
                        <tr>
                            <td class="text-center">${idx + 1}</td>
                            <td class="fw-bold text-success font-mono">${escapeHtml(item.ma_hang_hoa)}</td>
                            <td>${escapeHtml(item.ten_hang_hoa)}</td>
                            <td class="text-center">${escapeHtml(item.dvt)}</td>
                            <td class="text-center">${escapeHtml(item.kho)}</td>
                            <td class="text-center font-mono">${escapeHtml(item.tk_kho)}</td>
                            <td class="text-center font-mono fw-bold">${escapeHtml(item.tk_no)}</td>
                            <td class="text-center font-mono fw-bold">${escapeHtml(item.tk_co)}</td>
                            <td class="text-center font-mono">${fmt.format(item.so_luong)}</td>
                            <td class="text-end font-mono">${fmt.format(item.don_gia)} đ</td>
                            <td class="text-end font-mono fw-bold text-primary">${fmt.format(item.thanh_tien)} đ</td>
                            <td class="text-center font-mono">${item.vat_percent || 0}%</td>
                            <td class="text-end font-mono text-muted">${fmt.format(item.tien_thue_vat || 0)} đ</td>
                        </tr>`;
                });
            });
    }

    function viewDetailModal(maPhieu) {
        isViewOnly = true;
        document.getElementById('modalMisaTitle').innerText = `Phiếu mua hàng chi tiết (Xem): ${maPhieu} - AMIBOND`;
        document.getElementById('btnModalSave').disabled = true;
        document.getElementById('btnModalEdit').disabled = false;
        document.getElementById('btnModalAddRow').style.display = 'none';

        fetch(`?get_detail_phieu=${encodeURIComponent(maPhieu)}`)
            .then(r => r.json())
            .then(res => {
                let h = res.header || {};
                let details = res.details || [];
                if (!h.ma_phieu) return;

                document.getElementById('ma_phieu').value = h.ma_phieu;
                document.getElementById('ncc_search').value = h.ma_ncc;
                document.getElementById('ten_ncc_display').value = h.ten_ncc;
                document.getElementById('ma_ncc_hidden').value = h.ma_ncc;
                document.getElementById('nha_cung_cap_ten_hidden').value = h.ten_ncc;
                document.getElementById('dien_giai').value = h.dien_giai || '';
                document.getElementById('nguoi_giao_hang').value = h.nguoi_giao_hang || '';
                document.getElementById('nv_mua_hang').value = h.nv_mua_hang || '';
                document.getElementById('kem_theo').value = h.kem_theo || '';
                document.getElementById('dieu_khoan_tt').value = h.dieu_khoan_tt || 'CONG_NO_30';
                document.getElementById('so_ngay_no').value = h.so_ngay_no || 30;

                document.getElementById('ngay_hach_toan').value = h.ngay_hach_toan || '';
                document.getElementById('ngay_chung_tu').value = h.ngay_hach_toan || '';
                document.getElementById('mau_so_hd').value = h.mau_so_hd || '1';
                document.getElementById('ky_hieu_hd').value = h.ky_hieu_hd || '';
                document.getElementById('so_hoa_don').value = h.so_hoa_don || '';
                document.getElementById('ngay_hoa_don').value = h.ngay_hoa_don || '';
                document.getElementById('hinh_thuc_tt').value = h.hinh_thuc_tt || 'CHUA_THANH_TOAN';
                document.getElementById('han_thanh_toan').value = h.han_thanh_toan || '';

                checkInvoiceStampStatus();

                const gridBody = document.getElementById('gridBody');
                gridBody.innerHTML = '';
                rowIndex = 0;

                details.forEach((item) => {
                    const tr = document.createElement('tr');
                    tr.id = `row_${rowIndex}`;
                    gridBody.appendChild(tr);

                    tr.dataset.maHang = item.ma_hang_hoa || '';
                    tr.dataset.tenHang = item.ten_hang_hoa || '';
                    tr.dataset.dvt = item.dvt || 'kg';
                    tr.dataset.kho = item.kho || 'KNVL';
                    tr.dataset.tkKho = item.tk_kho || '152';
                    tr.dataset.tkNo = item.tk_no || '152';
                    tr.dataset.tkCo = item.tk_co || '331';
                    tr.dataset.soLuong = parseFloat(item.so_luong) || 1;
                    tr.dataset.donGia = parseFloat(item.don_gia) || 0;
                    tr.dataset.vatRate = (item.vat_percent !== null && item.vat_percent !== undefined) ? parseFloat(item.vat_percent) : 0;
                    tr.dataset.laTuiPe = 0;
                    tr.dataset.soCaiTrenKg = 0;
                    tr.dataset.nhapTheo = 'KG';
                    tr.dataset.nhapSoLuongGoc = parseFloat(item.so_luong) || 1;
                    tr.dataset.thanhTienCustom = parseFloat(item.thanh_tien) || 0;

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
        document.getElementById('btnModalEdit').disabled = true;
        document.getElementById('btnModalSave').disabled = false;
        document.getElementById('btnModalAddRow').style.display = 'inline-flex';
        renderGridHeader(currentActiveTab);
    }

    function moModalMuaHangMoi() {
        isViewOnly = false;
        document.getElementById('modalMisaTitle').innerText = 'Phiếu mua hàng & Chờ nhập kho - LẬP CHỨNG TỪ MỚI';
        document.getElementById('btnModalSave').disabled = false;
        document.getElementById('btnModalEdit').disabled = true;
        document.getElementById('btnModalAddRow').style.display = 'inline-flex';
        document.getElementById('formImport').reset();

        let todayStr = '<?= date("Y-m-d") ?>';
        document.getElementById('ngay_hach_toan').value = todayStr;
        document.getElementById('ngay_chung_tu').value = todayStr;
        document.getElementById('ngay_hoa_don').value = todayStr;
        document.getElementById('so_ngay_no').value = 30;
        tinhHanThanhToan();

        document.getElementById('gridBody').innerHTML = '';
        rowIndex = 0;

        fetch('?generate_new_codes=1')
            .then(r => r.json())
            .then(data => {
                document.getElementById('ma_phieu').value = data.ma_phieu;
                document.getElementById('mau_so_hd').value = data.mau_so_hd;
                document.getElementById('ky_hieu_hd').value = data.ky_hieu_hd;
                document.getElementById('so_hoa_don').value = ''; // Để trống để không hiện nhầm con dấu
                
                checkInvoiceStampStatus();
                addNewRow();
                modalMisaObj.show();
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
                <th style="width: 150px;">Mã hàng hóa</th>
                <th style="width: 280px;">Tên hàng hóa & Quy cách</th>
                <th style="width: 70px;">ĐVT</th>
                <th style="width: 95px;">TK Nợ</th>
                <th style="width: 95px;">TK Có</th>
                <th style="width: 90px;">Số lượng</th>
                <th style="width: 110px;">Đơn giá (/kg)</th>
                <th style="width: 110px;">Thành tiền</th>
                <th style="width: 65px;">Thao tác</th>`;
        } else if (tabNum === 2) {
            headerTr.innerHTML = `
                <th style="width: 30px;">#</th>
                <th style="width: 150px;">Mã hàng hóa</th>
                <th style="width: 280px;">Tên hàng hóa</th>
                <th style="width: 90px;">% thuế GTGT</th>
                <th style="width: 120px;">Tiền thuế GTGT</th>
                <th style="width: 65px;">Thao tác</th>`;
        } else {
            headerTr.innerHTML = `
                <th style="width: 30px;">#</th>
                <th style="width: 150px;">Mã hàng hóa</th>
                <th style="width: 280px;">Tên hàng hóa</th>
                <th style="width: 160px;">Kho Nhập (Bao bì/NL/R&D)</th>
                <th style="width: 95px;">TK Kho</th>
                <th style="width: 65px;">Thao tác</th>`;
        }
        renderGridRowsForCurrentTab();
    }

    function switchTab(tabNum, el) {
        document.querySelectorAll('.misa-tab').forEach(t => t.classList.remove('active'));
        if (el) el.classList.add('active');
        renderGridHeader(tabNum);
    }

    // TÌM KIẾM NHÀ CUNG CẤP TRỰC TUYẾN
    document.getElementById('ncc_search').addEventListener('input', function() {
        if (isViewOnly) return;
        let val = this.value.trim();
        let res = document.getElementById('ncc_results');
        if (val.length < 1) { res.classList.add('d-none'); res.innerHTML = ''; return; }
        
        fetch("?search_ncc=" + encodeURIComponent(val))
        .then(r => r.json())
        .then(data => {
            res.innerHTML = '';
            if (Array.isArray(data) && data.length > 0) {
                res.classList.remove('d-none');
                data.forEach(ncc => {
                    let div = document.createElement('div');
                    div.className = 'search-item';
                    div.innerHTML = `<strong>${escapeHtml(ncc.ma_ncc)}</strong> - ${escapeHtml(ncc.ten_nha_cung_cap)}`;
                    div.onclick = () => {
                        document.getElementById('ncc_search').value = ncc.ma_ncc;
                        document.getElementById('ten_ncc_display').value = ncc.ten_nha_cung_cap;
                        document.getElementById('ma_ncc_hidden').value = ncc.ma_ncc;
                        document.getElementById('nha_cung_cap_ten_hidden').value = ncc.ten_nha_cung_cap;
                        document.getElementById('ma_so_thue').value = ncc.ma_so_thue || '';
                        if (ncc.so_ngay_no) {
                            document.getElementById('so_ngay_no').value = ncc.so_ngay_no;
                            tinhHanThanhToan();
                        }
                        res.classList.add('d-none');
                    };
                    res.appendChild(div);
                });
            } else {
                res.classList.remove('d-none');
                res.innerHTML = '<div class="p-2 text-muted small">Không tìm thấy nhà cung cấp</div>';
            }
        });
    });

    function addNewRow() {
        if (isViewOnly) return;
        const tbody = document.getElementById('gridBody');
        const tr = document.createElement('tr');
        tr.id = `row_${rowIndex}`;
        tbody.appendChild(tr);

        tr.dataset.maHang = '';
        tr.dataset.tenHang = '';
        tr.dataset.dvt = 'kg';
        tr.dataset.kho = 'KBB';
        tr.dataset.tkKho = '152';
        tr.dataset.tkNo = '152';
        tr.dataset.tkCo = '331';
        tr.dataset.soLuong = 1;
        tr.dataset.donGia = 0;
        tr.dataset.vatRate = 0;
        tr.dataset.laTuiPe = 0;
        tr.dataset.soCaiTrenKg = 0;
        tr.dataset.nhapTheo = 'KG';
        tr.dataset.nhapSoLuongGoc = 1;
        tr.dataset.thanhTienCustom = 0;

        renderRowContent(rowIndex);
        rowIndex++;
        calculateGrandTotal();
    }

    function renderRowContent(idx) {
        const tr = document.getElementById(`row_${idx}`);
        if (!tr) return;

        let dis = isViewOnly ? 'readonly disabled' : '';
        let actionButtons = isViewOnly ? '' : `<button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="removeRow(${idx})"><i class="fa-solid fa-xmark"></i></button>`;
        
        let isPe = parseInt(tr.dataset.laTuiPe || 0) === 1;
        let soCaiTrenKg = parseFloat(tr.dataset.soCaiTrenKg || 0);

        if (currentActiveTab === 1) {
            let peOptionHtml = '';
            if (isPe && soCaiTrenKg > 0) {
                let currentMode = tr.dataset.nhapTheo || 'KG';
                peOptionHtml = `
                    <div class="mt-1 d-flex gap-2 align-items-center bg-light p-1 rounded border border-success-subtle" style="font-size: 11px;">
                        <span class="text-success fw-bold"><i class="fa-solid fa-bag-shopping"></i> Túi PE (1kg = ${soCaiTrenKg} cái):</span>
                        <label class="mb-0"><input type="radio" name="nhap_theo_${idx}" value="KG" ${currentMode === 'KG' ? 'checked' : ''} onchange="toggleNhapTheo(${idx}, 'KG')"> Nhập theo KG</label>
                        <label class="mb-0"><input type="radio" name="nhap_theo_${idx}" value="CAI" ${currentMode === 'CAI' ? 'checked' : ''} onchange="toggleNhapTheo(${idx}, 'CAI')"> Nhập theo Cái</label>
                    </div>
                `;
            }

            tr.innerHTML = `
                <td class="text-center bg-light">${idx + 1}</td>
                <td class="position-relative">
                    <input type="text" class="misa-input input-prod-search fw-bold text-success font-mono" value="${escapeHtml(tr.dataset.maHang)}" placeholder="Gõ mã hàng..." ${dis} onkeyup="searchMaterialLive(${idx}, this.value)" onfocus="searchMaterialLive(${idx}, this.value)">
                    <div class="search-results d-none" id="mat_res_${idx}"></div>
                </td>
                <td>
                    <input type="text" class="misa-input fw-semibold bg-light" value="${escapeHtml(tr.dataset.tenHang)}" readonly placeholder="Tên hàng tự nhảy...">
                    ${peOptionHtml}
                </td>
                <td class="text-center"><input type="text" class="misa-input text-center bg-light" value="${escapeHtml(tr.dataset.dvt)}" readonly></td>
                <td><select class="misa-input text-center fw-bold font-mono" ${dis} onchange="tr.dataset.tkNo=this.value">${getAccountOptionsHtml(tr.dataset.tkNo)}</select></td>
                <td><select class="misa-input text-center fw-bold font-mono" ${dis} onchange="tr.dataset.tkCo=this.value">${getAccountOptionsHtml(tr.dataset.tkCo)}</select></td>
                <td><input type="number" step="0.01" class="misa-input text-center fw-bold text-success" value="${tr.dataset.nhapSoLuongGoc || tr.dataset.soLuong}" ${dis} oninput="updateQty(${idx}, this.value)"></td>
                <td><input type="number" step="0.01" class="misa-input text-end fw-bold" value="${tr.dataset.donGia}" ${dis} oninput="updatePrice(${idx}, this.value)"></td>
                <td><input type="text" class="misa-input text-end bg-light fw-bold text-primary row-total-display" readonly value="0"></td>
                <td class="text-center">${actionButtons}</td>
            `;
            calculateRow(idx);
        } else if (currentActiveTab === 2) {
            let thanhTien = parseFloat(tr.dataset.thanhTienCustom) || 0;
            let vatRate = parseFloat(tr.dataset.vatRate) || 0;
            let vatVal = thanhTien * (vatRate / 100);
            tr.innerHTML = `
                <td class="text-center bg-light">${idx + 1}</td>
                <td><input type="text" class="misa-input bg-light fw-bold font-mono" value="${escapeHtml(tr.dataset.maHang)}" readonly></td>
                <td><input type="text" class="misa-input bg-light" value="${escapeHtml(tr.dataset.tenHang)}" readonly></td>
                <td>
                    <select class="misa-input text-center fw-bold text-success" ${dis} onchange="updateVatRate(${idx}, this.value)">
                        <option value="10" ${vatRate === 10 ? 'selected' : ''}>10%</option>
                        <option value="8" ${vatRate === 8 ? 'selected' : ''}>8%</option>
                        <option value="0" ${vatRate === 0 ? 'selected' : ''}>0%</option>
                    </select>
                </td>
                <td><input type="text" class="misa-input text-end bg-light fw-bold text-success" value="${Math.round(vatVal).toLocaleString('vi-VN')}" readonly></td>
                <td class="text-center">${actionButtons}</td>
            `;
        } else {
            tr.innerHTML = `
                <td class="text-center bg-light">${idx + 1}</td>
                <td><input type="text" class="misa-input bg-light fw-bold font-mono" value="${escapeHtml(tr.dataset.maHang)}" readonly></td>
                <td><input type="text" class="misa-input bg-light" value="${escapeHtml(tr.dataset.tenHang)}" readonly></td>
                <td>
                    <select class="misa-input text-center fw-bold text-primary" ${dis} onchange="tr.dataset.kho=this.value">
                        <option value="KBB" ${tr.dataset.kho=='KBB'?'selected':''}>Kho bao bì</option>
                        <option value="KNVL" ${tr.dataset.kho=='KNVL'?'selected':''}>Kho nguyên liệu</option>
                        <option value="KRD" ${tr.dataset.kho=='KRD'?'selected':''}>Kho R&D</option>
                    </select>
                </td>
                <td><select class="misa-input text-center fw-bold font-mono" ${dis} onchange="tr.dataset.tkKho=this.value">${getAccountOptionsHtml(tr.dataset.tkKho)}</select></td>
                <td class="text-center">${actionButtons}</td>
            `;
        }
    }

    function searchMaterialLive(idx, keyword) {
        if (isViewOnly) return;
        const resBox = document.getElementById(`mat_res_${idx}`);
        if (!resBox) return;
        
        let term = keyword.trim();
        if (term.length < 1) {
            resBox.classList.add('d-none');
            resBox.innerHTML = '';
            return;
        }

        fetch(`?search_materials=${encodeURIComponent(term)}`)
        .then(r => r.json())
        .then(data => {
            resBox.innerHTML = '';
            if (Array.isArray(data) && data.length > 0) {
                resBox.classList.remove('d-none');
                data.forEach(m => {
                    let khoLabel = m.kho === 'KBB' ? 'Kho bao bì' : (m.kho === 'KRD' ? 'Kho R&D' : 'Kho nguyên liệu');
                    let peBadge = parseInt(m.la_tui_pe || 0) === 1 ? ' <span class="badge bg-success">Túi PE (Giá/KG)</span>' : '';
                    let div = document.createElement('div');
                    div.className = 'search-item';
                    div.innerHTML = `<strong>${escapeHtml(m.ma_hang)}</strong> - ${escapeHtml(m.ten_hang)} ${peBadge} <span class="text-muted float-end">[${khoLabel}]</span>`;
                    div.onclick = () => {
                        const tr = document.getElementById(`row_${idx}`);
                        tr.dataset.maHang = m.ma_hang;
                        tr.dataset.tenHang = m.ten_hang; 
                        tr.dataset.dvt = m.don_vi_tinh || 'kg'; 
                        tr.dataset.donGia = parseFloat(m.don_gia) || 0;
                        tr.dataset.kho = m.kho || 'KNVL';
                        tr.dataset.laTuiPe = m.la_tui_pe || 0;
                        tr.dataset.soCaiTrenKg = m.so_cai_tren_kg || 0;
                        tr.dataset.nhapTheo = 'KG';
                        tr.dataset.nhapSoLuongGoc = 1;
                        tr.dataset.soLuong = 1;

                        renderRowContent(idx);
                        resBox.classList.add('d-none');
                    };
                    resBox.appendChild(div);
                });
            } else {
                resBox.classList.remove('d-none');
                resBox.innerHTML = '<div class="p-2 text-muted small">Không tìm thấy mã hàng</div>';
            }
        });
    }

    function toggleNhapTheo(idx, mode) {
        const tr = document.getElementById(`row_${idx}`);
        if (!tr) return;
        tr.dataset.nhapTheo = mode;
        let rawVal = parseFloat(tr.dataset.nhapSoLuongGoc) || 0;
        updateQty(idx, rawVal);
    }

    function updateQty(idx, val) {
        const tr = document.getElementById(`row_${idx}`);
        if (!tr) return;
        let inputVal = parseFloat(val) || 0;
        tr.dataset.nhapSoLuongGoc = inputVal;

        let isPe = parseInt(tr.dataset.laTuiPe || 0) === 1;
        let mode = tr.dataset.nhapTheo || 'KG';
        let soCaiTrenKg = parseFloat(tr.dataset.soCaiTrenKg || 0);

        let finalQtyToStock = inputVal; 
        let totalKgForPrice = inputVal; 

        if (isPe && soCaiTrenKg > 0) {
            if (mode === 'CAI') {
                totalKgForPrice = inputVal / soCaiTrenKg;
                finalQtyToStock = Math.round(inputVal); 
            } else {
                totalKgForPrice = inputVal;
                finalQtyToStock = Math.round(inputVal * soCaiTrenKg);
            }
        }

        tr.dataset.soLuong = finalQtyToStock;
        tr.dataset.totalKg = totalKgForPrice;
        calculateRow(idx);
    }

    function updatePrice(idx, val) { 
        const tr = document.getElementById(`row_${idx}`); 
        if(tr) { 
            tr.dataset.donGia = parseFloat(val) || 0; 
            calculateRow(idx); 
        } 
    }
    
    function updateVatRate(idx, val) { 
        const tr = document.getElementById(`row_${idx}`); 
        if(tr) { 
            tr.dataset.vatRate = parseFloat(val) || 0; 
            calculateRow(idx);
            calculateGrandTotal();
        } 
    }

    function calculateRow(idx) {
        const tr = document.getElementById(`row_${idx}`);
        if (!tr) return;
        let isPe = parseInt(tr.dataset.laTuiPe || 0) === 1;
        let soCaiTrenKg = parseFloat(tr.dataset.soCaiTrenKg || 0);
        let inputVal = parseFloat(tr.dataset.nhapSoLuongGoc) || 1;
        let pricePerKg = parseFloat(tr.dataset.donGia) || 0;

        let totalMoney = 0;
        if (isPe && soCaiTrenKg > 0) {
            let mode = tr.dataset.nhapTheo || 'KG';
            if (mode === 'CAI') {
                let totalKg = inputVal / soCaiTrenKg;
                totalMoney = totalKg * pricePerKg;
            } else {
                totalMoney = inputVal * pricePerKg;
            }
        } else {
            let qty = parseFloat(tr.dataset.soLuong) || 0;
            totalMoney = qty * pricePerKg;
        }

        let vatRate = parseFloat(tr.dataset.vatRate) || 0;
        let vat = totalMoney * (vatRate / 100);

        tr.dataset.thanhTienCustom = totalMoney;
        tr.dataset.calculatedVat = vat;

        let totalDisp = tr.querySelector('.row-total-display');
        if (totalDisp) totalDisp.value = Math.round(totalMoney).toLocaleString('vi-VN');

        calculateGrandTotal();
    }

    function calculateGrandTotal() {
        let totalMoney = 0, totalVat = 0;
        document.querySelectorAll('#gridBody tr').forEach(tr => {
            let m = parseFloat(tr.dataset.thanhTienCustom) || 0;
            let vatRate = parseFloat(tr.dataset.vatRate) || 0;
            let v = m * (vatRate / 100);

            totalMoney += m;
            totalVat += v;
        });

        document.getElementById('lbl_tong_tien').innerText = Math.round(totalMoney).toLocaleString('vi-VN');
        document.getElementById('total_money_before_vat').innerText = Math.round(totalMoney).toLocaleString('vi-VN');
        document.getElementById('total_vat_display').innerText = Math.round(totalVat).toLocaleString('vi-VN');
        document.getElementById('total_money_display').innerText = Math.round(totalMoney + totalVat).toLocaleString('vi-VN');
        document.getElementById('lbl_so_dong').innerText = document.querySelectorAll('#gridBody tr').length;
    }

    function removeRow(idx) {
        if (isViewOnly) return;
        const row = document.getElementById(`row_${idx}`);
        if (row) { row.remove(); calculateGrandTotal(); }
    }

    function renderGridRowsForCurrentTab() {
        document.querySelectorAll('#gridBody tr').forEach(tr => {
            let idParts = tr.id.split('_');
            if (idParts.length === 2) renderRowContent(parseInt(idParts[1]));
        });
    }

    function submitImport(trangThai) {
        if (isViewOnly) return;

        let maPhieu = document.getElementById('ma_phieu').value.trim();
        let maNcc = document.getElementById('ma_ncc_hidden').value.trim();
        if (!maPhieu) {
            Swal.fire('Lỗi', 'Vui lòng nhập mã phiếu mua hàng!', 'warning');
            return;
        }
        if (!maNcc) {
            Swal.fire('Lỗi', 'Vui lòng chọn Nhà cung cấp!', 'warning');
            return;
        }

        const form = document.getElementById('formImport');
        let formData = new FormData(form);
        formData.append('trang_thai', trangThai);

        let rows = document.querySelectorAll('#gridBody tr');
        if (rows.length === 0) {
            Swal.fire('Lỗi', 'Vui lòng nhập ít nhất một dòng hàng mua!', 'warning');
            return;
        }

        let hasValidItem = false;
        rows.forEach((tr, idx) => {
            let maHang = tr.dataset.maHang || '';
            if (maHang) {
                hasValidItem = true;
                let vatRate = parseFloat(tr.dataset.vatRate) || 0;
                let thanhTien = parseFloat(tr.dataset.thanhTienCustom) || 0;

                formData.append(`items[${idx}][ma_hang]`, maHang);
                formData.append(`items[${idx}][ten_hang]`, tr.dataset.tenHang || '');
                formData.append(`items[${idx}][dvt]`, tr.dataset.dvt || 'kg');
                formData.append(`items[${idx}][so_luong]`, tr.dataset.soLuong || 1);
                formData.append(`items[${idx}][don_gia]`, tr.dataset.donGia || 0);
                formData.append(`items[${idx}][thanh_tien]`, thanhTien);
                formData.append(`items[${idx}][vat_percent]`, vatRate);
                formData.append(`items[${idx}][tk_no]`, tr.dataset.tkNo || '152');
                formData.append(`items[${idx}][tk_co]`, tr.dataset.tkCo || '331');
                formData.append(`items[${idx}][kho]`, tr.dataset.kho || 'KBB');
                formData.append(`items[${idx}][tk_kho]`, tr.dataset.tkKho || '152');
            }
        });

        if (!hasValidItem) {
            Swal.fire('Lỗi', 'Vui lòng chọn mã hàng hóa hợp lệ cho các dòng chi tiết!', 'warning');
            return;
        }

        Swal.fire({
            title: 'Xác nhận cất chứng từ mua hàng?',
            text: 'Hệ thống sẽ lưu chứng từ và treo số lượng để chờ thủ kho kiểm tra & xác nhận nhập kho thực tế.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#16a34a',
            confirmButtonText: 'Đồng ý'
        }).then((res) => {
            if (res.isConfirmed) {
                fetch("", { method: 'POST', body: formData })
                .then(r => r.json()).then(data => {
                    if (data.status === 'success') {
                        Swal.fire({ title: 'Thành công!', text: data.msg, icon: 'success', timer: 1500, showConfirmButton: false });
                        setTimeout(() => { location.reload(); }, 1200);
                    } else {
                        Swal.fire('Lỗi', data.msg, 'error');
                    }
                }).catch(() => {
                    Swal.fire('Lỗi kết nối', 'Không thể lưu chứng từ lên server!', 'error');
                });
            }
        });
    }

    function xoaPhieuHienTai() {
        let maPhieu = document.getElementById('ma_phieu').value || activeSelectedMaPhieu;
        if (!maPhieu) return;

        Swal.fire({
            title: 'Xác nhận xóa phiếu mua hàng này?',
            text: `Hành động này sẽ xóa phiếu [${maPhieu}] và các bút toán liên quan!`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            confirmButtonText: 'Đồng ý xóa'
        }).then((result) => {
            if (result.isConfirmed) {
                let formData = new FormData();
                formData.append('action_delete', '1');
                formData.append('ma_phieu', maPhieu);

                fetch('', { method: 'POST', body: formData })
                .then(r => r.json()).then(data => {
                    if (data.status === 'success') {
                        Swal.fire({ title: 'Đã xóa!', text: data.msg, icon: 'success', timer: 1200, showConfirmButton: false });
                        setTimeout(() => { location.reload(); }, 1000);
                    } else {
                        Swal.fire('Lỗi', data.msg, 'error');
                    }
                });
            }
        });
    }

    function xemPhieuHienTai() {
        if (activeSelectedMaPhieu) viewDetailModal(activeSelectedMaPhieu);
        else Swal.fire('Thông báo', 'Vui lòng chọn dòng phiếu trên lưới!', 'info');
    }

    function suaPhieuHienTai() {
        if (activeSelectedMaPhieu) editDetailModal(activeSelectedMaPhieu);
        else Swal.fire('Thông báo', 'Vui lòng chọn dòng phiếu trên lưới!', 'info');
    }
    </script>
</body>
</html>