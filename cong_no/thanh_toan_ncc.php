<?php
/**
 * AMIBOND ERP - Phân hệ Kế toán Công nợ Phải Trả
 * File: thanh_toan_ncc.php
 * Chức năng: Trả tiền nhà cung cấp chuẩn MISA & Đồng bộ chuẩn lịch sử thanh toán, công nợ
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
$user_name = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? 'Kế toán thanh toán';

// ==========================================
// 1. ENDPOINT AJAX TÌM KIẾM NHÀ CUNG CẤP (NCC)
// ==========================================
if (isset($_GET['search_ncc_ajax'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $search_raw = trim($_GET['search_ncc_ajax']);
    $key = "%" . $search_raw . "%";

    try {
        $sql_ncc = "SELECT ma_kh AS ma_ncc, ten_khach_hang AS ten_ncc, dia_chi_dkkd AS dia_chi, ma_so_thue 
                    FROM danh_muc_khach_hang 
                    WHERE (ten_khach_hang LIKE ? OR ma_kh LIKE ? OR ma_so_thue LIKE ?)
                      AND (is_nha_cung_cap = 1 OR ma_kh LIKE 'NCC%')
                    ORDER BY ma_kh DESC LIMIT 20";
        $stmt = $pdo->prepare($sql_ncc);
        $stmt->execute([$key, $key, $key]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 2. ENDPOINT AJAX LẤY HÓA ĐƠN VÀ ĐỐI TRỪ LỊCH SỬ THANH TOÁN CHUẨN XÁC
// ==========================================
if (isset($_GET['get_invoices_for_ncc'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $ma_ncc = trim($_GET['get_invoices_for_ncc']);
    try {
        // Lấy tất cả các chứng từ phát sinh tăng nợ (mua hàng, ps_co > 0)
        $sql_mua = "SELECT 
                        so_chung_tu, 
                        ngay_chung_tu, 
                        ngay_hoa_don, 
                        so_hoa_don, 
                        dien_giai, 
                        ps_co AS tong_no
                    FROM so_chi_tiet_cong_no 
                    WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) 
                      AND loai_doi_tuong = 'NCC'
                      AND ps_co > 0
                    ORDER BY ngay_hach_toan ASC, id ASC";
        
        $stmt = $pdo->prepare($sql_mua);
        $stmt->execute([$ma_ncc]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $data = [];
        foreach ($rows as $r) {
            $so_ct = trim($r['so_chung_tu']);
            $so_hd = trim($r['so_hoa_don'] ?? '');
            $tong_no = (float)$r['tong_no'];

            // Tính tổng số tiền đã thanh toán (ps_no) cấn trừ cho chứng từ này hoặc số hóa đơn này
            $sql_tra = "SELECT COALESCE(SUM(ps_no), 0) FROM so_chi_tiet_cong_no 
                        WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) 
                          AND loai_doi_tuong = 'NCC'
                          AND ps_no > 0
                          AND (
                              dien_giai LIKE CONCAT('%', ?, '%') 
                              OR dien_giai LIKE CONCAT('%', ?, '%')
                          )";
            $stmt_t = $pdo->prepare($sql_tra);
            $stmt_t->execute([$ma_ncc, $so_ct, (!empty($so_hd) ? $so_hd : $so_ct)]);
            $da_tra = (float)$stmt_t->fetchColumn();

            $con_no = $tong_no - $da_tra;

            // Chỉ hiển thị các hóa đơn còn nợ nhiều hơn 1,000đ
            if ($con_no > 1000) {
                $data[] = [
                    'ngay_chung_tu' => $r['ngay_chung_tu'] ? date('d/m/Y', strtotime($r['ngay_chung_tu'])) : '',
                    'so_chung_tu' => $so_ct,
                    'ngay_hoa_don' => $r['ngay_hoa_don'] ? date('d/m/Y', strtotime($r['ngay_hoa_don'])) : '',
                    'so_hoa_don' => !empty($so_hd) ? $so_hd : $so_ct,
                    'dien_giai' => $r['dien_giai'] ?? 'Thanh toán mua hàng',
                    'han_thanh_toan' => $r['ngay_chung_tu'] ? date('d/m/Y', strtotime($r['ngay_chung_tu'] . ' +30 days')) : '',
                    'tong_no' => $tong_no,
                    'da_thanh_toan' => $da_tra,
                    'so_con_no' => $con_no,
                    'so_tra' => 0,
                    'tk_phai_tra' => '331',
                    'dieu_khoan_tt' => 'Công nợ 30 ngày'
                ];
            }
        }

        $stmt_ncc_info = $pdo->prepare("SELECT ten_khach_hang AS ten_ncc, dia_chi_dkkd AS dia_chi, ma_so_thue FROM danh_muc_khach_hang WHERE ma_kh = ?");
        $stmt_ncc_info->execute([$ma_ncc]);
        $ncc_info = $stmt_ncc_info->fetch(PDO::FETCH_ASSOC) ?: ['ten_ncc' => $ma_ncc, 'dia_chi' => '', 'ma_so_thue' => ''];

        echo json_encode(['invoices' => $data, 'ncc_info' => $ncc_info], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 3. ENDPOINT AJAX XEM CHI TIẾT PHIẾU MUA HÀNG
// ==========================================
if (isset($_GET['get_phieu_mua_detail'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    $so_ct = trim($_GET['get_phieu_mua_detail']);
    try {
        $stmt = $pdo->prepare("SELECT * FROM so_chi_tiet_cong_no WHERE so_chung_tu = ? AND loai_doi_tuong = 'NCC'");
        $stmt->execute([$so_ct]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode($rows, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 4. SINH SỐ CHỨNG TỪ TỰ ĐỘNG
// ==========================================
$prefix = "UNC" . date('y');
$stmt_p = $pdo->prepare("SELECT so_chung_tu FROM so_nhat_ky_ngan_hang WHERE so_chung_tu LIKE ? ORDER BY id DESC LIMIT 1");
$stmt_p->execute([$prefix . '%']);
$last_p = $stmt_p->fetchColumn();
$next_num = $last_p ? ((int)substr($last_p, -5) + 1) : 1;
$so_chung_tu_default = $prefix . str_pad($next_num, 5, '0', STR_PAD_LEFT);

// ==========================================
// 5. XỬ LÝ LƯU CHỨNG TỪ QUA JSON PAYLOAD
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER["CONTENT_TYPE"]) && strpos($_SERVER["CONTENT_TYPE"], "application/json") !== false) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $raw_input = file_get_contents('php://input');
    $data = json_decode($raw_input, true);

    if (!$data || empty($data['chi_tiet'])) {
        echo json_encode(['success' => false, 'message' => 'Dữ liệu hạch toán không hợp lệ hoặc rỗng!'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        $pdo->beginTransaction();

        $phuong_thuc      = trim($data['phuong_thuc'] ?? 'CK'); 
        $ma_ncc           = trim($data['ma_ncc'] ?? '');
        $ten_ncc          = trim($data['ten_ncc'] ?? '');
        $ngay_hach_toan   = trim($data['ngay_hach_toan'] ?? date('Y-m-d'));
        $ngay_chung_tu    = trim($data['ngay_chung_tu'] ?? date('Y-m-d'));
        $so_chung_tu      = trim($data['so_chung_tu'] ?? $so_chung_tu_default);
        $noi_dung_tt      = trim($data['noi_dung_tt'] ?? "Trả tiền nhà cung cấp {$ten_ncc}");
        $tham_chiieu      = trim($data['tham_chiieu'] ?? '');
        $tong_tien_chi    = (float)($data['tong_tien_chi'] ?? 0);
        $chi_tiet_dong    = $data['chi_tiet'] ?? [];

        if (empty($ma_ncc)) throw new Exception("Vui lòng chọn Nhà cung cấp!");
        if ($tong_tien_chi <= 0) throw new Exception("Tổng số tiền chi trả phải lớn hơn 0!");
        if (empty($chi_tiet_dong) || !is_array($chi_tiet_dong)) throw new Exception("Chưa chọn hóa đơn thanh toán!");

        $tk_co = ($phuong_thuc === 'TM') ? '1111' : '1121';

        // A. Ghi sổ Master Ngân hàng / Quỹ
        $sql_master = "INSERT INTO so_nhat_ky_ngan_hang 
                       (ngay_hach_toan, ngay_chung_tu, so_chung_tu, tk_ngan_hang, loai_chung_tu, ma_kh, ten_doi_tuong, ly_do_thu_chi, tong_tien, trang_thai, ngay_tao) 
                       VALUES (?, ?, ?, ?, 'CHI_TIEN', ?, ?, ?, ?, 1, NOW())";
        $pdo->prepare($sql_master)->execute([
            $ngay_hach_toan, $ngay_chung_tu, $so_chung_tu, $tk_co, $ma_ncc, $ten_ncc, "$noi_dung_tt [Tham chiếu: $tham_chiieu]", $tong_tien_chi
        ]);
        $master_id = $pdo->lastInsertId();

        // B. Ghi bảng chi tiết
        $sql_detail = "INSERT INTO so_nhat_ky_ngan_hang_chi_tiet 
                       (chung_tu_id, dien_giai, tk_no, tk_co, so_tien, khoan_muc_cp, so_chung_tu_goc) 
                       VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt_d = $pdo->prepare($sql_detail);

        $sql_ctcn = "INSERT INTO so_chi_tiet_cong_no 
                     (ngay_hach_toan, ngay_chung_tu, so_chung_tu, so_hoa_don, ma_doi_tuong, ten_doi_tuong, dien_giai, ps_no, ps_co, loai_doi_tuong, trang_thai, created_at) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0.00, 'NCC', 1, NOW())";
        $stmt_ctcn = $pdo->prepare($sql_ctcn);

        foreach ($chi_tiet_dong as $item) {
            $so_ct_mua = trim($item['so_chung_tu'] ?? '');
            $so_hoa_don = trim($item['so_hoa_don'] ?? '');
            $so_tra = (float)($item['so_tra'] ?? 0);
            if ($so_tra <= 0) continue;

            $hd_link = (!empty($so_hoa_don) && $so_hoa_don !== '-') ? $so_hoa_don : $so_ct_mua;

            $stmt_d->execute([$master_id, "$noi_dung_tt (Phiếu mua: $so_ct_mua)", '331', $tk_co, $so_tra, "Trả tiền NCC", $hd_link]);
            $stmt_ctcn->execute([$ngay_hach_toan, $ngay_chung_tu, $so_chung_tu, $hd_link, $ma_ncc, $ten_ncc, "$noi_dung_tt [Phiếu mua: $so_ct_mua]", $so_tra]);
        }

        // C. Cập nhật đồng bộ bảng tổng hợp công nợ so_du_cong_no
        if (!empty($ma_ncc)) {
            $stmt_sum = $pdo->prepare("SELECT 
                                        COALESCE(SUM(ps_no), 0) AS tong_no,
                                        COALESCE(SUM(ps_co), 0) AS tong_co
                                       FROM so_chi_tiet_cong_no 
                                       WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) 
                                         AND loai_doi_tuong = 'NCC'");
            $stmt_sum->execute([$ma_ncc]);
            $sum = $stmt_sum->fetch(PDO::FETCH_ASSOC);

            $tong_ps_no = (float)($sum['tong_no'] ?? 0);
            $tong_ps_co = (float)($sum['tong_co'] ?? 0);

            $stmt_check = $pdo->prepare("SELECT id, COALESCE(so_du_dau_ky, 0) AS so_du_dau_ky 
                                         FROM so_du_cong_no 
                                         WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) 
                                           AND loai_doi_tuong = 'NCC' LIMIT 1");
            $stmt_check->execute([$ma_ncc]);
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
                             AND loai_doi_tuong = 'NCC'";
                $pdo->prepare($sql_sd)->execute([$tong_ps_no, $tong_ps_co, $sd_cuoi_ky, $ma_ncc]);
            } else {
                $sd_cuoi_ky = $tong_ps_no - $tong_ps_co;
                $sql_ins_sd = "INSERT INTO so_du_cong_no 
                               (ma_doi_tuong, ten_doi_tuong, loai_doi_tuong, so_du_dau_ky, tong_phat_sinh_no, tong_phat_sinh_co, so_du_cuoi_ky, ngay_cap_nhat) 
                               VALUES (?, ?, 'NCC', 0.00, ?, ?, ?, NOW())";
                $pdo->prepare($sql_ins_sd)->execute([$ma_ncc, $ten_ncc, $tong_ps_no, $tong_ps_co, $sd_cuoi_ky]);
            }
        }

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => "Lập chứng từ [$so_chung_tu] và hạch toán trả tiền thành công!", 'so_ct' => $so_chung_tu, 'tong_tien' => $tong_tien_chi], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Lỗi CSDL: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$init_ma_ncc = trim($_GET['ma_ncc'] ?? '');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Trả tiền nhà cung cấp (MISA Desktop Style)</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Segoe+UI:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #dceafb; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 11.5px; margin: 0; color: #000; padding: 4px; height: 100vh; box-sizing: border-box; overflow: hidden; }
        .container-fluid { height: 100%; display: flex; flex-direction: column; padding: 0 !important; }
        
        .misa-window { border: 1px solid #003366; background: #c2d9f3; box-shadow: 0 4px 15px rgba(0,0,0,0.2); border-radius: 3px; display: flex; flex-direction: column; flex: 1; overflow: hidden; }
        
        .misa-toolbar { background: linear-gradient(to bottom, #f2f7fe, #d8e5f6); border-bottom: 1px solid #99bbe8; padding: 4px 8px; display: flex; gap: 4px; align-items: center; flex-shrink: 0; }
        .misa-btn { background: #eef4fb; border: 1px solid #99bbe8; padding: 3px 10px; border-radius: 3px; cursor: pointer; font-size: 11.5px; font-weight: 600; color: #003366; display: flex; align-items: center; gap: 5px; }
        .misa-btn:hover { background: #ffe8a6; border-color: #e6a100; }
        .misa-btn-success { background: #16a34a; color: #fff; border-color: #15803d; }
        .misa-btn-success:hover { background: #15803d; color: #fff; }

        .misa-form-header { padding: 6px 12px; background: #eef4fb; border-bottom: 1px solid #b5cde8; flex-shrink: 0; }
        .misa-field { display: flex; align-items: center; margin-bottom: 4px; }
        .misa-field label { width: 110px; font-size: 11.5px; color: #000; flex-shrink: 0; font-weight: 500; }
        .misa-input { border: 1px solid #99bbe8; height: 22px; padding: 1px 5px; font-size: 11.5px; width: 100%; box-sizing: border-box; background: #fff; border-radius: 2px; }
        .misa-input:focus { border-color: #000; outline: none; background: #ffffd9; }

        .misa-tabs { display: flex; background: #c2d9f3; border-bottom: 1px solid #99bbe8; padding-left: 6px; margin-top: 4px; flex-shrink: 0; }
        .misa-tab { padding: 3px 12px; border: 1px solid #99bbe8; border-bottom: none; background: #dceafb; cursor: pointer; border-top-left-radius: 3px; border-top-right-radius: 3px; font-weight: bold; color: #003366; font-size: 11.5px; }
        .misa-tab.active { background: #fff; border-top: 2px solid #2563eb; color: #000; border-bottom: 1px solid #fff; }

        .grid-wrapper { background: #fff; border: 1px solid #99bbe8; flex: 1; overflow-y: auto; overflow-x: auto; min-height: 150px; }
        .misa-table { width: 100%; border-collapse: collapse; min-width: 1400px; white-space: nowrap; }
        .misa-table th { background: linear-gradient(to bottom, #f0f5fc, #d5e4f7); border: 1px solid #99bbe8; padding: 4px 6px; font-weight: bold; text-align: center; font-size: 11px; color: #00264d; position: sticky; top: 0; z-index: 2; }
        .misa-table td { border: 1px solid #d0d0d0; padding: 2px 4px; vertical-align: middle; font-size: 11.5px; }
        .misa-table tr:hover { background: #eef6ff; }
        
        .misa-grid-summary { background: #e6f2ff; border: 1px solid #99bbe8; border-top: 2px solid #005c99; display: flex; justify-content: space-between; padding: 4px 12px; font-weight: bold; font-size: 11.5px; flex-shrink: 0; }
        .font-mono { font-family: 'Consolas', monospace; }
        .search-results { position: absolute; top: 100%; left: 0; right: 0; z-index: 9999; background: #fff; border: 1px solid #005c99; max-height: 220px; overflow-y: auto; box-shadow: 0 4px 8px rgba(0,0,0,0.2); }
        .search-item { padding: 4px 8px; cursor: pointer; border-bottom: 1px solid #eee; font-size: 11.5px; }
        .search-item:hover { background: #3399ff; color: #fff; }

        .misa-modal-backdrop { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.4); z-index: 1050; display: none; align-items: center; justify-content: center; }
        .misa-modal-dialog { width: 1050px; max-width: 95vw; height: 700px; max-height: 95vh; background: #c2d9f3; border: 1px solid #003366; border-radius: 4px; box-shadow: 0 5px 25px rgba(0,0,0,0.4); display: flex; flex-direction: column; resize: both; overflow: hidden; }
        .modal-body-scroll { flex: 1; overflow-y: auto; padding: 12px; background: #f0f4fc; }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="misa-window">
            <div class="misa-toolbar">
                <button type="button" class="misa-btn misa-btn-success" onclick="moModalThanhToan()"><i class="fa-solid fa-circle-check"></i> Trả tiền (Xem chứng từ)</button>
                <button type="button" class="misa-btn" onclick="location.reload()"><i class="fa-solid fa-rotate-left"></i> Hoãn / Tải lại</button>
            </div>

            <form id="formPaymentMain" class="d-flex flex-column flex-grow-1 m-0">
                <input type="hidden" name="ma_ncc" id="ma_ncc" value="<?= htmlspecialchars($init_ma_ncc) ?>">
                <input type="hidden" name="ten_ncc" id="ten_ncc_hidden" value="">
                <input type="hidden" name="dia_chi_ncc" id="dia_chi_ncc_hidden" value="">

                <div class="misa-form-header">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="misa-field">
                                <label>Phương thức TT</label>
                                <select name="phuong_thuc" id="phuong_thuc" class="misa-input fw-bold text-primary" onchange="syncPhuongThuc()">
                                    <option value="CK" selected>Ủy nhiệm chi / Chuyển khoản</option>
                                    <option value="TM">Tiền mặt</option>
                                </select>
                            </div>
                            <div class="misa-field position-relative">
                                <label>Nhà cung cấp <span class="text-danger">*</span></label>
                                <div class="d-flex gap-1 w-100">
                                    <input type="text" id="ncc_search" class="misa-input fw-bold text-success font-mono" placeholder="Gõ tìm mã hoặc tên NCC..." autocomplete="off">
                                    <div id="ncc_results" class="search-results d-none"></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="misa-field">
                                <label>Ngày trả tiền</label>
                                <input type="date" name="ngay_tra_tien" id="ngay_tra_tien" class="misa-input" value="<?= date('Y-m-d') ?>">
                            </div>
                            <div class="misa-field">
                                <label>NV mua hàng</label>
                                <input type="text" name="nv_mua_hang" class="misa-input" value="<?= htmlspecialchars($user_name) ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="misa-field">
                                <label>Tổng tiền trả <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" id="tong_tien_chi" name="tong_tien_chi" class="misa-input fw-bold text-danger font-mono text-end fs-6" value="0" oninput="phanBoTienTuDong()">
                            </div>
                            <div class="d-flex align-items-center justify-content-end mt-2">
                                <button type="button" class="misa-btn py-1 px-3" onclick="layDuLieuCongNo()"><i class="fa-solid fa-magnifying-glass text-primary"></i> Lấy dữ liệu công nợ</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB CHỨNG TỪ CÔNG NỢ -->
                <div class="misa-tabs">
                    <div class="misa-tab active"><u>1</u>. Chứng từ công nợ</div>
                </div>

                <div class="grid-wrapper">
                    <table class="misa-table" id="tableInvoices">
                        <thead>
                            <tr>
                                <th style="width: 35px;"><input type="checkbox" id="chkAll" onclick="chonTatCaDong(this)"></th>
                                <th style="width: 90px;">Ngày chứng từ</th>
                                <th style="width: 110px;">Số chứng từ</th>
                                <th style="width: 90px;">Ngày hóa đơn</th>
                                <th style="width: 105px;">Số hóa đơn</th>
                                <th style="width: 250px; text-align: left;">Diễn giải</th>
                                <th style="width: 95px;">Hạn thanh toán</th>
                                <th style="width: 110px; text-align: right;">Tổng nợ</th>
                                <th style="width: 110px; text-align: right;">Đã thanh toán</th>
                                <th style="width: 110px; text-align: right;">Số còn nợ</th>
                                <th style="width: 110px; text-align: right;">Số trả</th>
                                <th style="width: 80px;">TK phải trả</th>
                                <th style="width: 120px;">Điều khoản TT</th>
                            </tr>
                        </thead>
                        <tbody id="invoiceListBody">
                            <tr><td colspan="13" class="text-center text-muted py-4">Vui lòng chọn Nhà cung cấp và nhấn "Lấy dữ liệu" để hiển thị công nợ.</td></tr>
                        </tbody>
                    </table>
                </div>

                <div class="misa-grid-summary">
                    <div>Số dòng = <span id="lbl_so_dong">0</span></div>
                    <div class="d-flex gap-4">
                        <span>Tổng còn nợ: <span id="lbl_tong_con_no">0</span> đ</span>
                        <span>Tổng số trả: <span id="lbl_tong_so_tra" class="text-danger">0</span> đ</span>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: CỬA SỔ XEM TRƯỚC ỦY NHIỆM CHI / PHIẾU CHI CHI TIẾT -->
    <div id="misaModal" class="misa-modal-backdrop">
        <div class="misa-modal-dialog">
            <div class="misa-titlebar">
                <span id="modalTitleBar"><i class="fa-solid fa-file-invoice me-1"></i> Ủy nhiệm chi trả tiền nhà cung cấp - CÔNG TY TNHH AMIBOND</span>
                <button type="button" class="btn-close btn-close-white btn-sm" onclick="dongModalThanhToan()"></button>
            </div>
            <div class="misa-toolbar">
                <button type="button" class="misa-btn misa-btn-success" onclick="submitThucHieuThanhToan()"><i class="fa-solid fa-floppy-disk"></i> Cất & Ghi sổ</button>
                <button type="button" class="misa-btn" onclick="dongModalThanhToan()"><i class="fa-solid fa-xmark text-danger"></i> Hủy bỏ</button>
            </div>
            <div class="modal-body-scroll">
                <form id="formPaymentExecute">
                    <input type="hidden" name="ma_ncc" id="m_ma_ncc">
                    <input type="hidden" name="ten_ncc" id="m_ten_ncc">
                    <input type="hidden" name="phuong_thuc" id="m_phuong_thuc">
                    <input type="hidden" name="tong_tien_chi" id="m_tong_tien_chi">

                    <div class="row g-2 mb-3 border-bottom pb-3 bg-white p-3 rounded-2 shadow-sm">
                        <div class="col-md-6">
                            <div class="misa-field mb-2">
                                <label style="width: 110px;">Tài khoản chi</label>
                                <input type="text" id="m_tk_chi" class="misa-input fw-bold font-mono" value="1121 - Ngân hàng..." readonly style="background: #f1f5f9;">
                            </div>
                            <div class="misa-field mb-2">
                                <label style="width: 110px;">Nhà cung cấp</label>
                                <input type="text" id="m_ten_ncc_display" class="misa-input fw-bold text-success" readonly style="background: #f1f5f9;">
                            </div>
                            <div class="misa-field mb-2">
                                <label style="width: 110px;">Địa chỉ</label>
                                <input type="text" id="m_dia_chi" class="misa-input" readonly style="background: #f1f5f9;">
                            </div>
                            <div class="misa-field mb-2">
                                <label style="width: 110px;">Nội dung TT</label>
                                <input type="text" name="noi_dung_tt" id="m_noi_dung_tt" class="misa-input fw-semibold">
                            </div>
                            <div class="misa-field mb-2">
                                <label style="width: 110px;">Tham chiếu</label>
                                <input type="text" name="tham_chiieu" id="m_tham_chiieu" class="misa-input font-mono fw-bold text-secondary" placeholder="Số chứng từ gốc liên quan...">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="misa-field mb-2">
                                <label style="width: 120px;">Ngày hạch toán <span class="text-danger">*</span></label>
                                <input type="date" name="ngay_hach_toan" id="m_ngay_hach_toan" class="misa-input">
                            </div>
                            <div class="misa-field mb-2">
                                <label style="width: 120px;">Ngày chứng từ <span class="text-danger">*</span></label>
                                <input type="date" name="ngay_chung_tu" id="m_ngay_chung_tu" class="misa-input">
                            </div>
                            <div class="misa-field mb-2">
                                <label style="width: 120px;">Số chứng từ <span class="text-danger">*</span></label>
                                <input type="text" name="so_chung_tu" id="m_so_chung_tu" class="misa-input font-mono fw-bold text-primary" value="<?= htmlspecialchars($so_chung_tu_default) ?>">
                            </div>
                            <div class="misa-field mb-2">
                                <label style="width: 120px;">Tổng tiền thanh toán</label>
                                <input type="text" id="m_tong_tien_display" class="misa-input fw-bold text-danger font-mono text-end fs-6" readonly style="background: #f1f5f9;">
                            </div>
                        </div>
                    </div>

                    <div class="misa-tabs">
                        <div class="misa-tab active"><u>1</u>. Hạch toán chi tiết công nợ</div>
                    </div>
                    <div class="table-responsive border bg-white rounded-bottom" style="max-height: 220px; overflow-y: auto;">
                        <table class="table table-bordered table-sm align-middle mb-0 font-mono" style="font-size: 11.5px;">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 35%;">Diễn giải</th>
                                    <th style="width: 12%;">TK Nợ</th>
                                    <th style="width: 12%;">TK Có</th>
                                    <th style="width: 18%; text-align: right;">Số tiền (VND)</th>
                                    <th style="width: 23%; text-align: center;">Tham chiếu (Phiếu mua hàng)</th>
                                </tr>
                            </thead>
                            <tbody id="modalHachToanBody"></tbody>
                        </table>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- SUB-MODAL: XEM NHANH CHI TIẾT PHIẾU MUA HÀNG KHI CLICK LINK -->
    <div id="phieuMuaModal" class="misa-modal-backdrop" style="z-index: 1100;">
        <div class="misa-modal-dialog" style="width: 750px; height: 450px;">
            <div class="misa-titlebar">
                <span><i class="fa-solid fa-eye me-1"></i> Xem chi tiết phiếu mua hàng / chứng từ gốc</span>
                <button type="button" class="btn-close btn-close-white btn-sm" onclick="dongPhieuMuaModal()"></button>
            </div>
            <div class="modal-body-scroll bg-white p-3">
                <h6 class="fw-bold text-primary mb-3" id="pmTitle">Chi tiết chứng từ: ...</h6>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm font-mono" style="font-size: 11px;">
                        <thead class="table-light">
                            <tr>
                                <th>Ngày hạch toán</th>
                                <th>Số chứng từ</th>
                                <th>Diễn giải</th>
                                <th class="text-end">Phát sinh Có (Mua)</th>
                                <th class="text-end">Phát sinh Nợ (Trả)</th>
                            </tr>
                        </thead>
                        <tbody id="pmDetailBody">
                            <tr><td colspan="5" class="text-center text-muted">Đang tải dữ liệu...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    const fmt = new Intl.NumberFormat('vi-VN');
    let invoiceDataList = [];
    let currentNccInfo = {};

    // Live search NCC
    document.getElementById('ncc_search').addEventListener('input', function() {
        let val = this.value.trim();
        let res = document.getElementById('ncc_results');
        if (val.length < 1) { res.classList.add('d-none'); res.innerHTML = ''; return; }
        
        fetch("?search_ncc_ajax=" + encodeURIComponent(val))
        .then(r => r.json())
        .then(data => {
            res.innerHTML = '';
            if (Array.isArray(data) && data.length > 0) {
                res.classList.remove('d-none');
                data.forEach(ncc => {
                    let div = document.createElement('div');
                    div.className = 'search-item';
                    div.innerHTML = `<strong>[${ncc.ma_ncc}]</strong> - ${ncc.ten_ncc} <span class="text-muted float-end">${ncc.ma_so_thue || ''}</span>`;
                    div.onclick = () => {
                        document.getElementById('ncc_search').value = `[${ncc.ma_ncc}] ${ncc.ten_ncc}`;
                        document.getElementById('ma_ncc').value = ncc.ma_ncc;
                        res.classList.add('d-none');
                        layDuLieuCongNo();
                    };
                    res.appendChild(div);
                });
            } else {
                res.classList.remove('d-none');
                res.innerHTML = '<div class="p-2 text-muted small">Không tìm thấy nhà cung cấp</div>';
            }
        });
    });

    function layDuLieuCongNo() {
        let maNcc = document.getElementById('ma_ncc').value.trim();
        if (!maNcc) {
            Swal.fire('Cảnh báo', 'Vui lòng chọn Nhà cung cấp trước khi lấy dữ liệu!', 'warning');
            return;
        }

        fetch(`?get_invoices_for_ncc=${encodeURIComponent(maNcc)}`)
        .then(r => r.json())
        .then(data => {
            invoiceDataList = Array.isArray(data.invoices) ? data.invoices : [];
            currentNccInfo = data.ncc_info || {};
            
            document.getElementById('ten_ncc_hidden').value = currentNccInfo.ten_ncc || maNcc;
            document.getElementById('dia_chi_ncc_hidden').value = currentNccInfo.dia_chi || '';
            renderInvoiceTable();
        });
    }

    function renderInvoiceTable() {
        const tbody = document.getElementById('invoiceListBody');
        tbody.innerHTML = '';
        let totalConNo = 0;

        if (invoiceDataList.length === 0) {
            tbody.innerHTML = '<tr><td colspan="13" class="text-center text-muted py-4">Nhà cung cấp này không có chứng từ công nợ tồn đọng.</td></tr>';
            document.getElementById('lbl_so_dong').innerText = 0;
            document.getElementById('lbl_tong_con_no').innerText = '0';
            document.getElementById('lbl_tong_so_tra').innerText = '0';
            return;
        }

        invoiceDataList.forEach((inv, idx) => {
            totalConNo += inv.so_con_no;
            tbody.innerHTML += `
                <tr id="row_${idx}">
                    <td class="text-center bg-light"><input type="checkbox" class="row-checkbox" checked onclick="tinhTongTienTra()"></td>
                    <td class="text-center font-mono">${inv.ngay_chung_tu}</td>
                    <td class="font-mono fw-bold text-primary">${inv.so_chung_tu}</td>
                    <td class="text-center font-mono">${inv.ngay_hoa_don}</td>
                    <td class="font-mono">${inv.so_hoa_don}</td>
                    <td>${inv.dien_giai}</td>
                    <td class="text-center font-mono">${inv.han_thanh_toan}</td>
                    <td class="text-end font-mono">${fmt.format(inv.tong_no)}</td>
                    <td class="text-end font-mono text-success">${fmt.format(inv.da_thanh_toan)}</td>
                    <td class="text-end font-mono fw-bold text-danger">${fmt.format(inv.so_con_no)}</td>
                    <td class="text-end font-mono">
                        <input type="number" step="0.01" class="misa-input text-end fw-bold text-success font-mono row-sotra" value="${inv.so_tra}" oninput="updateSoTra(${idx}, this.value)">
                    </td>
                    <td class="text-center font-mono">${inv.tk_phai_tra}</td>
                    <td>${inv.dieu_khoan_tt}</td>
                </tr>
            `;
        });

        document.getElementById('lbl_so_dong').innerText = invoiceDataList.length;
        document.getElementById('lbl_tong_con_no').innerText = fmt.format(totalConNo);
        
        let tongTienChi = parseFloat(document.getElementById('tong_tien_chi').value) || 0;
        if (tongTienChi === 0) {
            document.getElementById('tong_tien_chi').value = totalConNo;
        }
        phanBoTienTuDong();
    }

    function updateSoTra(idx, val) {
        invoiceDataList[idx].so_tra = parseFloat(val) || 0;
        tinhTongTienTra();
    }

    function phanBoTienTuDong() {
        let remaining = parseFloat(document.getElementById('tong_tien_chi').value) || 0;
        
        invoiceDataList.forEach((inv, idx) => {
            let tr = document.getElementById(`row_${idx}`);
            if (!tr) return;
            let chk = tr.querySelector('.row-checkbox').checked;
            
            if (chk && remaining > 0) {
                if (remaining >= inv.so_con_no) {
                    inv.so_tra = inv.so_con_no;
                    remaining -= inv.so_con_no;
                } else {
                    inv.so_tra = remaining;
                    remaining = 0;
                }
            } else if (!chk) {
                inv.so_tra = 0;
            } else {
                inv.so_tra = 0;
            }
            let inputSoTra = tr.querySelector('.row-sotra');
            if (inputSoTra) inputSoTra.value = inv.so_tra;
        });
        tinhTongTienTra();
    }

    function tinhTongTienTra() {
        let totalSoTra = 0;
        invoiceDataList.forEach((inv, idx) => {
            let tr = document.getElementById(`row_${idx}`);
            if (!tr) return;
            let chk = tr.querySelector('.row-checkbox').checked;
            if (chk) {
                let val = parseFloat(tr.querySelector('.row-sotra').value) || 0;
                inv.so_tra = val;
                totalSoTra += val;
            } else {
                inv.so_tra = 0;
            }
        });
        document.getElementById('lbl_tong_so_tra').innerText = fmt.format(totalSoTra);
    }

    function chonTatCaDong(masterChk) {
        document.querySelectorAll('.row-checkbox').forEach(chk => {
            chk.checked = masterChk.checked;
        });
        phanBoTienTuDong();
    }

    function syncPhuongThuc() {
        let pt = document.getElementById('phuong_thuc').value;
        let titleEl = document.getElementById('modalTitleBar');
        if (pt === 'TM') {
            titleEl.innerHTML = `<i class="fa-solid fa-file-invoice me-1"></i> Phiếu chi trả tiền nhà cung cấp - CÔNG TY TNHH AMIBOND`;
            document.getElementById('m_tk_chi').value = "1111 - Tiền mặt tại quỹ";
        } else {
            titleEl.innerHTML = `<i class="fa-solid fa-file-invoice me-1"></i> Ủy nhiệm chi trả tiền nhà cung cấp - CÔNG TY TNHH AMIBOND`;
            document.getElementById('m_tk_chi').value = "1121 - Ngân hàng TMCP...";
        }
    }

    function moModalThanhToan() {
        let maNcc = document.getElementById('ma_ncc').value.trim();
        let tongTienChi = parseFloat(document.getElementById('tong_tien_chi').value) || 0;

        if (!maNcc) {
            Swal.fire('Cảnh báo', 'Vui lòng chọn Nhà cung cấp!', 'warning');
            return;
        }
        if (tongTienChi <= 0) {
            Swal.fire('Cảnh báo', 'Vui lòng nhập số tiền chi trả lớn hơn 0!', 'warning');
            return;
        }

        let pt = document.getElementById('phuong_thuc').value;
        let tenNcc = currentNccInfo.ten_ncc || maNcc;
        let ngayTraTien = document.getElementById('ngay_tra_tien').value;

        let selectedInvoices = [];
        invoiceDataList.forEach((inv, idx) => {
            let tr = document.getElementById(`row_${idx}`);
            let isChecked = tr ? tr.querySelector('.row-checkbox').checked : false;
            if (isChecked && inv.so_tra > 0) {
                selectedInvoices.push(inv.so_hoa_don || inv.so_chung_tu);
            }
        });
        let strHoaDon = selectedInvoices.join(', ');

        document.getElementById('m_ma_ncc').value = maNcc;
        document.getElementById('m_ten_ncc').value = tenNcc;
        document.getElementById('m_phuong_thuc').value = pt;
        document.getElementById('m_ngay_hach_toan').value = ngayTraTien;
        document.getElementById('m_ngay_chung_tu').value = ngayTraTien;
        document.getElementById('m_tong_tien_chi').value = tongTienChi;

        document.getElementById('m_ten_ncc_display').value = `[${maNcc}] ${tenNcc}`;
        document.getElementById('m_dia_chi').value = currentNccInfo.dia_chi || '';
        document.getElementById('m_noi_dung_tt').value = `Trả tiền cho ${tenNcc} theo hóa đơn số ${strHoaDon}`;
        document.getElementById('m_tham_chiieu').value = strHoaDon;
        document.getElementById('m_tong_tien_display').value = fmt.format(tongTienChi) + " đ";
        
        syncPhuongThuc();

        let hachToanBody = document.getElementById('modalHachToanBody');
        hachToanBody.innerHTML = '';
        let tkCo = (pt === 'TM') ? '1111' : '1121';

        invoiceDataList.forEach((inv, idx) => {
            let tr = document.getElementById(`row_${idx}`);
            let isChecked = tr ? tr.querySelector('.row-checkbox').checked : false;
            if (isChecked && inv.so_tra > 0) {
                hachToanBody.innerHTML += `
                    <tr>
                        <td>Thanh toán hóa đơn số ${inv.so_hoa_don || inv.so_chung_tu}</td>
                        <td class="text-center fw-bold text-primary">331</td>
                        <td class="text-center fw-bold text-success">${tkCo}</td>
                        <td class="text-end fw-bold">${fmt.format(inv.so_tra)}</td>
                        <td class="text-center">
                            <a href="javascript:void(0);" onclick="moChiTietPhieuMua('${inv.so_chung_tu}')" class="fw-bold text-decoration-underline text-primary font-mono">
                                <i class="fa-solid fa-link me-1"></i>${inv.so_chung_tu}
                            </a>
                        </td>
                    </tr>
                `;
            }
        });

        document.getElementById('misaModal').style.display = 'flex';
    }

    function dongModalThanhToan() {
        document.getElementById('misaModal').style.display = 'none';
    }

    function moChiTietPhieuMua(soChungTu) {
        document.getElementById('pmTitle').innerText = `Chi tiết chứng từ gốc: [${soChungTu}]`;
        document.getElementById('pmDetailBody').innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3"><div class="spinner-border spinner-border-sm me-2"></div> Đang tải dữ liệu...</td></tr>';
        document.getElementById('phieuMuaModal').style.display = 'flex';

        fetch(`?get_phieu_mua_detail=${encodeURIComponent(soChungTu)}`)
        .then(r => r.json())
        .then(data => {
            let tbody = document.getElementById('pmDetailBody');
            tbody.innerHTML = '';
            if (!Array.isArray(data) || data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">Không tìm thấy thông tin chi tiết chứng từ.</td></tr>';
                return;
            }
            data.forEach(item => {
                tbody.innerHTML += `
                    <tr>
                        <td class="text-center">${item.ngay_hach_toan}</td>
                        <td class="fw-bold text-primary">${item.so_chung_tu}</td>
                        <td>${item.dien_giai}</td>
                        <td class="text-end text-danger">${parseFloat(item.ps_co) > 0 ? fmt.format(item.ps_co) : ''}</td>
                        <td class="text-end text-success">${parseFloat(item.ps_no) > 0 ? fmt.format(item.ps_no) : ''}</td>
                    </tr>
                `;
            });
        }).catch(() => {
            document.getElementById('pmDetailBody').innerHTML = '<tr><td colspan="5" class="text-center text-danger py-3">Lỗi tải dữ liệu máy chủ!</td></tr>';
        });
    }

    function dongPhieuMuaModal() {
        document.getElementById('phieuMuaModal').style.display = 'none';
    }

    function submitThucHieuThanhToan() {
        let payload = {
            ma_ncc: document.getElementById('m_ma_ncc').value,
            ten_ncc: document.getElementById('m_ten_ncc').value,
            phuong_thuc: document.getElementById('m_phuong_thuc').value,
            ngay_hach_toan: document.getElementById('m_ngay_hach_toan').value,
            ngay_chung_tu: document.getElementById('m_ngay_chung_tu').value,
            so_chung_tu: document.getElementById('m_so_chung_tu').value,
            noi_dung_tt: document.getElementById('m_noi_dung_tt').value,
            tham_chiieu: document.getElementById('m_tham_chiieu').value,
            tong_tien_chi: parseFloat(document.getElementById('m_tong_tien_chi').value) || 0,
            chi_tiet: []
        };

        invoiceDataList.forEach((inv, idx) => {
            let tr = document.getElementById(`row_${idx}`);
            let isChecked = tr ? tr.querySelector('.row-checkbox').checked : false;
            if (isChecked && inv.so_tra > 0) {
                payload.chi_tiet.push({
                    so_chung_tu: inv.so_chung_tu,
                    so_hoa_don: inv.so_hoa_don,
                    dien_giai: "Thanh toán hóa đơn số " + (inv.so_hoa_don || inv.so_chung_tu),
                    so_tra: inv.so_tra,
                    tk_no: '331',
                    tk_co: payload.phuong_thuc === 'TM' ? '1111' : '1121',
                    khoan_muc_cp: 'Trả tiền NCC'
                });
            }
        });

        Swal.fire({
            title: 'Xác nhận ghi sổ?',
            text: `Hệ thống sẽ tiến hành hạch toán phát sinh giảm nợ TK 331 kèm thông tin tham chiếu. Bạn có chắc chắn muốn cất chứng từ?`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#16a34a',
            confirmButtonText: 'Đồng ý cất & ghi sổ'
        }).then((res) => {
            if (res.isConfirmed) {
                fetch("", {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json; charset=utf-8' },
                    body: JSON.stringify(payload)
                })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire({ title: 'Thành công!', text: data.message, icon: 'success', timer: 1500, showConfirmButton: false });
                        setTimeout(() => {
                            if (window.parent && typeof window.parent.dongCuaSoThanhToanGlobal === 'function') {
                                window.parent.dongCuaSoThanhToanGlobal();
                            } else {
                                window.location.href = "danh_sach_no_ncc.php";
                            }
                        }, 1200);
                    } else {
                        Swal.fire('Lỗi', data.message, 'error');
                    }
                }).catch(() => {
                    Swal.fire('Lỗi kết nối', 'Không thể lưu chứng từ lên server!', 'error');
                });
            }
        });
    }

    <?php if (!empty($init_ma_ncc)): ?>
        window.addEventListener('DOMContentLoaded', () => {
            fetch("?search_ncc_ajax=" + encodeURIComponent("<?= $init_ma_ncc ?>"))
            .then(r => r.json()).then(data => {
                if (data && data.length > 0) {
                    document.getElementById('ncc_search').value = `[${data[0].ma_ncc}] ${data[0].ten_ncc}`;
                    document.getElementById('ma_ncc').value = data[0].ma_ncc;
                    layDuLieuCongNo();
                }
            });
        });
    <?php endif; ?>
    </script>
</body>
</html>