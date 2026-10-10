<?php
/**
 * AMIBOND ERP - Danh sách hóa đơn / chứng từ phải thu khách hàng
 * Trang: danh_sach_no.php
 * Cập nhật: Tối ưu bộ quét dữ liệu công nợ linh hoạt & Bộ lọc không dấu thông minh
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

$current_page = basename(__FILE__);

// ==========================================
// API AJAX NỘI BỘ: LẤY LỊCH SỬ CÁC ĐỢT THU TIỀN CỦA HÓA ĐƠN
// ==========================================
if (isset($_GET['action']) && $_GET['action'] === 'get_payment_history') {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $so_chung_tu = trim($_GET['so_chung_tu'] ?? '');
    $so_hoa_don  = trim($_GET['so_hoa_don'] ?? '');
    $ma_kh       = trim($_GET['ma_kh'] ?? '');

    $searchTarget = (!empty($so_hoa_don) && $so_hoa_don !== '-') ? $so_hoa_don : $so_chung_tu;

    if (empty($searchTarget) && empty($so_chung_tu)) {
        echo json_encode(['history' => [], 'tong_da_thu' => 0], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        $cleanKey   = ltrim($searchTarget, '0');
        if (empty($cleanKey)) $cleanKey = $searchTarget;
        $likeSearch = "%" . $searchTarget . "%";

        $sql1 = "SELECT DISTINCT
                    CONCAT('NK_', ct.id) AS unique_key,
                    nk.ngay_hach_toan,
                    nk.so_chung_tu AS so_phieu_thu,
                    nk.so_hoa_don,
                    ct.dien_giai,
                    ct.so_tien AS so_tien_thu,
                    COALESCE(nk.tk_ngan_hang, '1121') AS tk_ngan_hang,
                    ct.so_chung_tu_goc
                FROM so_nhat_ky_ngan_hang_chi_tiet ct
                INNER JOIN so_nhat_ky_ngan_hang nk ON ct.chung_tu_id = nk.id
                WHERE 
                    ct.tk_co = '131'
                    AND (
                        CONVERT(TRIM(LOWER(ct.so_chung_tu_goc)) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(LOWER(:key1) USING utf8mb4) COLLATE utf8mb4_general_ci
                        OR CONVERT(TRIM(LOWER(ct.so_chung_tu_goc)) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(LOWER(:cleanKey1) USING utf8mb4) COLLATE utf8mb4_general_ci
                        OR (
                            (ct.so_chung_tu_goc IS NULL OR ct.so_chung_tu_goc = '' OR ct.so_chung_tu_goc = '-')
                            AND (
                                CONVERT(TRIM(LOWER(nk.so_hoa_don)) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(LOWER(:key2) USING utf8mb4) COLLATE utf8mb4_general_ci
                                OR CONVERT(TRIM(LOWER(nk.so_hoa_don)) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(LOWER(:cleanKey2) USING utf8mb4) COLLATE utf8mb4_general_ci
                                OR CONVERT(TRIM(LOWER(nk.so_chung_tu)) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(LOWER(:key3) USING utf8mb4) COLLATE utf8mb4_general_ci
                            )
                        )
                    )";

        $stmt1 = $pdo->prepare($sql1);
        $stmt1->execute([
            ':key1'      => $searchTarget,
            ':cleanKey1' => $cleanKey,
            ':key2'      => $searchTarget,
            ':cleanKey2' => $cleanKey,
            ':key3'      => $searchTarget
        ]);
        $rows1 = $stmt1->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $sql2 = "SELECT 
                    CONCAT('CN_', ct.id) AS unique_key,
                    ct.ngay_hach_toan,
                    ct.so_chung_tu AS so_phieu_thu,
                    ct.so_hoa_don,
                    ct.dien_giai,
                    ct.ps_co AS so_tien_thu,
                    COALESCE(nk.tk_ngan_hang, ct.tk_doi_ung, '1121') AS tk_ngan_hang,
                    ct.so_hoa_don AS so_chung_tu_goc
                FROM so_chi_tiet_cong_no ct
                LEFT JOIN (
                    SELECT so_chung_tu, tk_ngan_hang
                    FROM so_nhat_ky_ngan_hang
                    GROUP BY so_chung_tu
                ) nk ON ct.so_chung_tu = nk.so_chung_tu
                WHERE ct.ps_co > 0 
                  AND ct.loai_doi_tuong = 'KH'
                  AND (
                      :makh = '' 
                      OR CONVERT(TRIM(ct.ma_doi_tuong) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(TRIM(:makh2) USING utf8mb4) COLLATE utf8mb4_general_ci
                  )
                  AND (
                      CONVERT(TRIM(LOWER(ct.so_hoa_don)) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(LOWER(:key1) USING utf8mb4) COLLATE utf8mb4_general_ci
                      OR CONVERT(TRIM(LOWER(ct.so_hoa_don)) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(LOWER(:cleanKey1) USING utf8mb4) COLLATE utf8mb4_general_ci
                      OR CONVERT(TRIM(LOWER(ct.so_chung_tu)) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(LOWER(:key2) USING utf8mb4) COLLATE utf8mb4_general_ci
                      OR (ct.dien_giai LIKE :likeSearch AND :likeSearch2 != '%%')
                  )";

        $stmt2 = $pdo->prepare($sql2);
        $stmt2->execute([
            ':makh'        => $ma_kh,
            ':makh2'       => $ma_kh,
            ':key1'        => $searchTarget,
            ':cleanKey1'   => $cleanKey,
            ':key2'        => $searchTarget,
            ':likeSearch'  => $likeSearch,
            ':likeSearch2' => $likeSearch
        ]);
        $rows2 = $stmt2->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $mergedMap = [];
        $allRows = array_merge($rows1, $rows2);

        foreach ($allRows as $r) {
            $dedupKey = trim($r['so_phieu_thu']) . '_' . (float)$r['so_tien_thu'] . '_' . date('Y-m-d', strtotime($r['ngay_hach_toan']));
            if (!isset($mergedMap[$dedupKey])) {
                $mergedMap[$dedupKey] = $r;
            }
        }

        $history = array_values($mergedMap);
        usort($history, function($a, $b) {
            return strtotime($a['ngay_hach_toan']) <=> strtotime($b['ngay_hach_toan']);
        });

        $tong_da_thu = 0.0;
        foreach ($history as &$row) {
            $soTien = (float)$row['so_tien_thu'];
            $row['so_tien_thu'] = $soTien;
            $row['ngay_hach_toan'] = date('d/m/Y', strtotime($row['ngay_hach_toan']));
            $tong_da_thu += $soTien;
        }
        unset($row);

        echo json_encode([
            'history'     => $history,
            'tong_da_thu' => round($tong_da_thu, 2)
        ], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// 1. LẤY DANH SÁCH KHÁCH HÀNG VÀ TÍNH SỐ DƯ NỢ TRỰC TIẾP TỪ SỔ CHI TIẾT CÔNG NỢ 131
try {
    $cols = $pdo->query("SHOW COLUMNS FROM danh_muc_khach_hang")->fetchAll(PDO::FETCH_COLUMN);
    $hasDiaChi = in_array('dia_chi', $cols);
    $hasMaSoThue = in_array('ma_so_thue', $cols);
    if(!$hasMaSoThue) $hasMaSoThue = in_array('ma_so_thuế', $cols);
    $hasDienThoai = in_array('dien_thoai', $cols);

    $selDiaChi = $hasDiaChi ? "COALESCE(kh.dia_chi, '') AS dia_chi" : "'' AS dia_chi";
    $selMst = $hasMaSoThue ? (in_array('ma_so_thue', $cols) ? "COALESCE(kh.ma_so_thue, '') AS ma_so_thue" : "COALESCE(kh.ma_so_thuế, '') AS ma_so_thue") : "'' AS ma_so_thue";
    $selDt = $hasDienThoai ? "COALESCE(kh.dien_thoai, '') AS dien_thoai" : "'' AS dien_thoai";

    $sql_kh = "SELECT 
                kh.ma_kh, 
                kh.ten_khach_hang, 
                {$selDiaChi},
                {$selMst},
                {$selDt},
                COALESCE(kh.loai_dieu_khoan, 'THEO_NGAY') AS loai_dieu_khoan,
                COALESCE(kh.so_ngay_no, 0) AS so_ngay_no, 
                COALESCE(kh.ngay_chot_so, 25) AS ngay_chot_so,
                COALESCE(kh.so_ngay_gia_han, 0) AS so_ngay_gia_han,
                COALESCE(kh.no_toi_da, 0) AS no_toi_da,
                (
                    COALESCE((SELECT SUM(cn.ps_no - cn.ps_co) FROM so_chi_tiet_cong_no cn WHERE (CONVERT(TRIM(cn.ma_doi_tuong) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(TRIM(kh.ma_kh) USING utf8mb4) COLLATE utf8mb4_general_ci OR CONVERT(TRIM(cn.ma_doi_tuong) USING utf8mb4) COLLATE utf8mb4_general_ci = CONVERT(TRIM(kh.ten_khach_hang) USING utf8mb4) COLLATE utf8mb4_general_ci) AND cn.loai_doi_tuong = 'KH'), 0)
                ) AS so_du_cuoi_ky
               FROM danh_muc_khach_hang kh
               WHERE (kh.is_khach_hang = 1 OR kh.is_khach_hang IS NULL)
                 AND kh.ma_kh NOT LIKE 'NCC%'
               HAVING so_du_cuoi_ky != 0
               ORDER BY so_du_cuoi_ky DESC, kh.ten_khach_hang ASC";
    
    $khach_hangs = $pdo->query($sql_kh)->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {
    $khach_hangs = [];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thu Tiền Khách Hàng | AMIBOND ERP - Chuẩn MISA</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Segoe+UI:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root { --misa-bg: #f0f4f8; --misa-border: #acc0e9; --misa-header: linear-gradient(to bottom, #d8e5f6, #c2d9f3); }
        body { background: #eef2f7; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color: #111; font-size: 11.5px; }
        .main-content { margin-left: 260px; padding: 10px; }

        .misa-subnav { background: #f4f7fc; border-bottom: 1px solid #b5cde8; padding: 4px 10px; display: flex; gap: 15px; align-items: center; font-size: 11.5px; font-weight: 600; color: #003366; }
        .misa-subnav a { text-decoration: none; color: #003366; padding: 3px 6px; border-radius: 2px; }
        .misa-subnav a:hover, .misa-subnav a.active { background: #d0e1f9; border: 1px solid #99bbe8; }

        .misa-toolbar-top { background: #e6effa; border: 1px solid #b5cde8; padding: 4px 8px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 6px; border-radius: 2px; }
        .misa-tool-btn { background: #fff; border: 1px solid #99bbe8; padding: 3px 8px; border-radius: 2px; cursor: pointer; font-size: 11px; display: flex; align-items: center; gap: 4px; color: #000; text-decoration: none; font-weight: 500; }
        .misa-tool-btn:hover { background: #fff9e6; border-color: #f0ad4e; }
        .misa-sep { width: 1px; background: #acc0e9; height: 22px; margin: 0 2px; }

        .misa-grid-box { background: #fff; border: 1px solid #99bbe8; border-radius: 2px; overflow: hidden; margin-bottom: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .misa-grid-header { background: linear-gradient(to bottom, #eef4fb, #d5e4f7); padding: 5px 10px; font-weight: bold; color: #00264d; border-bottom: 1px solid #99bbe8; display: flex; justify-content: space-between; align-items: center; font-size: 11.5px; }
        
        .table-container { max-height: 28vh; overflow-y: auto; overflow-x: auto; background: #fff; }
        .table-container-detail { max-height: 26vh; overflow-y: auto; overflow-x: auto; background: #fff; }

        table.misa-grid-table { width: 100%; border-collapse: collapse; white-space: nowrap; }
        table.misa-grid-table thead th { 
            position: sticky; top: 0; 
            background: linear-gradient(to bottom, #f0f5fc, #d5e4f7); 
            border: 1px solid #b5cde8; 
            padding: 4px 6px; 
            text-align: left; 
            font-size: 11px; 
            font-weight: 700; 
            color: #00264d; 
            z-index: 5;
        }
        .misa-col-search {
            width: 100%;
            height: 20px;
            padding: 0 4px;
            font-size: 10.5px;
            border: 1px solid #99bbe8;
            border-radius: 2px;
            outline: none;
            background: #fff;
        }
        .misa-col-search:focus {
            border-color: #3b82f6;
            background: #fef08a;
        }

        table.misa-grid-table tbody td { 
            padding: 3px 6px; 
            border: 1px solid #e1eaf5; 
            font-size: 11.5px; 
            vertical-align: middle; 
        }
        
        .table-kh tbody tr { cursor: pointer; }
        .table-kh tbody tr:hover { background-color: #eef6ff !important; }
        .table-kh tbody tr.selected-row { background-color: #fef08a !important; font-weight: bold; }

        .font-mono { font-family: 'Consolas', monospace; }
        .row-overdue { background-color: #fef2f2 !important; }
        
        .misa-footer-total { background: #f0f5fc; border-top: 1px solid #99bbe8; padding: 4px 10px; font-weight: bold; font-size: 11.5px; display: flex; justify-content: space-between; align-items: center; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>

        <div class="misa-subnav">
            <a href="#"><i class="fa-solid fa-house me-1"></i> Tổng công nợ</a>
            <a href="#"><i class="fa-solid fa-file-signature me-1"></i> Xác nhận nợ</a>
            <a href="#" class="active"><i class="fa-solid fa-hand-holding-dollar me-1"></i> Thu tiền</a>
            <a href="so_du_cong_no.php"><i class="fa-solid fa-book me-1"></i> Sổ dư công nợ</a>
        </div>

        <div class="misa-toolbar-top mt-2">
            <div class="d-flex align-items-center gap-1">
                <label class="fw-bold mb-0 text-nowrap">Đến ngày:</label>
                <input type="date" id="denNgay" class="form-control form-control-sm py-0 px-1" style="width: 115px; height: 23px; font-size: 11.5px;" value="<?= date('Y-m-d') ?>" onchange="taiLaiChiTietNeuCo()">
            </div>
            <div class="misa-sep"></div>
            <div class="d-flex align-items-center gap-1">
                <label class="fw-bold mb-0 text-nowrap">Tài khoản:</label>
                <select class="form-select form-select-sm py-0 px-1" style="width: 130px; height: 23px; font-size: 11.5px;" id="chonTaiKhoan">
                    <option value="131">131 - Phải thu KH</option>
                </select>
            </div>
            <div class="misa-sep"></div>
            <button type="button" class="misa-tool-btn text-success fw-bold" onclick="chonTatCaVaChuyenSangThanhToan()"><i class="fa-solid fa-bolt text-warning"></i> Thu nợ FIFO</button>
            <button type="button" class="misa-tool-btn text-primary fw-bold" onclick="chuyenSangThanhToan()"><i class="fa-solid fa-file-invoice-dollar text-success"></i> Lập chứng từ thu</button>
            <div class="misa-sep"></div>
            <button type="button" class="misa-tool-btn" onclick="location.reload()"><i class="fa-solid fa-rotate-right text-primary"></i> Lấy dữ liệu</button>
        </div>

        <!-- 1. MASTER GRID: DANH SÁCH KHÁCH HÀNG NỢ -->
        <div class="misa-grid-box">
            <div class="misa-grid-header">
                <span><i class="fa-solid fa-users me-1 text-primary"></i> Danh sách Khách hàng phát sinh công nợ phải thu</span>
                <span class="font-monospace text-dark fw-bold" id="tongSoKhachHang">Tổng số khách hàng: <?= count($khach_hangs) ?></span>
            </div>
            <div class="table-container">
                <table class="misa-grid-table table-kh" id="tableMaster">
                    <thead>
                        <tr>
                            <th width="3%" class="text-center">STT</th>
                            <th width="11%">Mã Khách Hàng</th>
                            <th width="22%">Tên Khách Hàng / Đơn Vị</th>
                            <th width="12%" class="text-end">Số còn phải thu</th>
                            <th width="12%" class="text-end">Số thu trước / Khác</th>
                            <th width="12%" class="text-end">Tổng Dư Nợ</th>
                            <th width="20%">Địa chỉ</th>
                            <th width="10%">Mã số thuế</th>
                        </tr>
                        <tr class="filter-row">
                            <th class="text-center p-1"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc mã..." onkeyup="filterMasterTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc tên..." onkeyup="filterMasterTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc số..." onkeyup="filterMasterTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc..." onkeyup="filterMasterTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc nợ..." onkeyup="filterMasterTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc địa chỉ..." onkeyup="filterMasterTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc MST..." onkeyup="filterMasterTable()"></th>
                        </tr>
                    </thead>
                    <tbody id="dsKhachHangNco">
                        <?php if(empty($khach_hangs)): ?>
                            <tr><td colspan="8" class="text-center py-4 text-muted">Hiện tại không có khách hàng nào phát sinh số dư nợ.</td></tr>
                        <?php else: ?>
                            <?php foreach($khach_hangs as $idx => $kh): ?>
                                <tr onclick="chonKhachHang('<?= htmlspecialchars($kh['ma_kh']) ?>', '<?= htmlspecialchars($kh['ten_khach_hang']) ?>', this)"
                                    data-makh="<?= htmlspecialchars($kh['ma_kh']) ?>"
                                    data-tenkh="<?= htmlspecialchars($kh['ten_khach_hang']) ?>">
                                    <td class="text-center text-muted row-stt"><?= $idx + 1 ?></td>
                                    <td class="font-mono fw-bold text-primary"><?= htmlspecialchars($kh['ma_kh']) ?></td>
                                    <td class="fw-bold text-dark"><?= htmlspecialchars($kh['ten_khach_hang']) ?></td>
                                    <td class="text-end font-mono fw-bold text-danger"><?= number_format($kh['so_du_cuoi_ky'], 0, ',', '.') ?></td>
                                    <td class="text-end font-mono">0</td>
                                    <td class="text-end font-mono fw-bold text-danger"><?= number_format($kh['so_du_cuoi_ky'], 0, ',', '.') ?></td>
                                    <td class="text-muted"><?= htmlspecialchars($kh['dia_chi']) ?></td>
                                    <td class="font-mono"><?= htmlspecialchars($kh['ma_so_thue']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="misa-footer-total">
                <span id="labelMasterSoDong">Số dòng = <?= count($khach_hangs) ?></span>
                <span class="font-mono text-danger" id="footerTongNoMaster">0 đ</span>
            </div>
        </div>

        <!-- 2. DETAIL GRID: CHI TIẾT CHỨNG TỪ NỢ -->
        <div class="misa-grid-box">
            <div class="misa-grid-header" style="background: linear-gradient(to bottom, #d2e3fc, #adcbf7);">
                <span><i class="fa-solid fa-file-invoice me-1 text-secondary"></i> Chi tiết hóa đơn / chứng từ công nợ của khách hàng: <strong class="text-danger" id="tenKhachHangChon" style="font-size: 11.5px;">(Chưa chọn khách hàng)</strong></span>
                <div class="d-flex gap-2 align-items-center">
                    <select id="filterStatus" class="form-select form-select-sm py-0 px-1 text-dark fw-bold" style="height: 22px; font-size: 11px;" onchange="hienThiBangHoaDon()">
                        <option value="ALL">Tất cả chứng từ</option>
                        <option value="OVERDUE">⚠️ Chỉ nợ quá hạn</option>
                        <option value="IN_TERM">✅ Trong hạn</option>
                    </select>
                </div>
            </div>
            <div class="table-container-detail">
                <table class="misa-grid-table" id="tableDetail">
                    <thead>
                        <tr>
                            <th width="3%" class="text-center"><input type="checkbox" id="chkSelectAll" onclick="checkAll(this)"></th>
                            <th width="10%">Ngày hạch toán</th>
                            <th width="10%">Ngày chứng từ</th>
                            <th width="11%">Số chứng từ</th>
                            <th width="11%">Số hóa đơn VAT</th>
                            <th width="10%">Hạn thanh toán</th>
                            <th width="12%" class="text-end">Phải thu theo HĐ</th>
                            <th width="12%" class="text-end">Đã thu / Giảm trừ</th>
                            <th width="12%" class="text-end">Còn phải thu</th>
                            <th width="12%" class="text-center">Trạng thái</th>
                            <th width="8%" class="text-center">Lịch sử</th>
                        </tr>
                        <tr class="filter-row">
                            <th class="text-center p-1"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc..." onkeyup="filterDetailTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc..." onkeyup="filterDetailTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc số CT..." onkeyup="filterDetailTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc HĐ..." onkeyup="filterDetailTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc hạn..." onkeyup="filterDetailTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc tiền..." onkeyup="filterDetailTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc đã thu..." onkeyup="filterDetailTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc còn nợ..." onkeyup="filterDetailTable()"></th>
                            <th class="p-1"><input type="text" class="misa-col-search" placeholder="🔍 Lọc TT..." onkeyup="filterDetailTable()"></th>
                            <th class="p-1"></th>
                        </tr>
                    </thead>
                    <tbody id="dsHoaDon">
                        <tr><td colspan="11" class="text-center text-muted py-4">Vui lòng nhấp chọn một Khách hàng ở bảng phía trên để xem chi tiết chứng từ nợ.</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="misa-footer-total">
                <span id="labelDetailSoDong">Số dòng = 0</span>
                <div>
                    <span class="me-3">Đã chọn thu: <strong id="soDongChon" class="text-primary font-mono">0</strong> chứng từ</span>
                    <span class="text-danger font-mono fs-6" id="tongTienChon">0 đ</span>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL XEM CHI TIẾT LỊCH SỬ THU TIỀN -->
    <div class="modal fade" id="modalLichSuThu" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 3px; overflow: hidden;">
                <div class="modal-header bg-dark text-white py-2">
                    <h6 class="modal-title fw-bold" id="modalTitleLichSu" style="font-size: 12px;"><i class="fa-solid fa-receipt me-2 text-warning"></i>LỊCH SỬ THANH TOÁN CHỨNG TỪ</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="row g-2 p-2 mb-2 rounded bg-light border" style="font-size: 11.5px;">
                        <div class="col-md-4">
                            <span class="text-muted d-block fw-bold text-uppercase" style="font-size: 10px;">Giá trị ban đầu</span>
                            <span class="fs-6 fw-bold font-mono text-dark" id="modalGiaTriGoc">0 đ</span>
                        </div>
                        <div class="col-md-4">
                            <span class="text-muted d-block fw-bold text-uppercase" style="font-size: 10px;">Đã thanh toán lũy kế</span>
                            <span class="fs-6 fw-bold font-mono text-success" id="modalDaThanhToan">0 đ</span>
                        </div>
                        <div class="col-md-4">
                            <span class="text-muted d-block fw-bold text-uppercase" style="font-size: 10px;">Dư nợ hiện tại</span>
                            <span class="fs-6 fw-bold font-mono text-danger" id="modalConNo">0 đ</span>
                        </div>
                    </div>

                    <div class="table-responsive border rounded" style="max-height: 280px; overflow-y: auto;">
                        <table class="table table-hover table-striped align-middle text-center mb-0" style="font-size: 11.5px;">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 7%;">Lần</th>
                                    <th style="width: 15%;">Ngày thu</th>
                                    <th style="width: 16%;">Số phiếu thu / UNC</th>
                                    <th style="width: 14%;">Hình thức</th>
                                    <th class="text-start">Diễn giải / Ghi chú</th>
                                    <th style="width: 18%;" class="text-end">Số tiền thu</th>
                                    <th style="width: 18%;" class="text-end">Dư nợ sau thu</th>
                                </tr>
                            </thead>
                            <tbody id="modalHistoryBody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light py-1">
                    <button type="button" class="btn btn-secondary btn-sm fw-bold px-3" data-bs-dismiss="modal" style="font-size: 11px;">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <!-- JS Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        const fmt = new Intl.NumberFormat('vi-VN');
        let currentData = [];
        let selectedMaKh = '';
        let selectedTenKh = '';
        let selectedTrEl = null;

        document.addEventListener("DOMContentLoaded", function() {
            let tongNoMaster = 0;
            document.querySelectorAll(".table-kh tbody tr").forEach(tr => {
                let cell = tr.querySelector("td:nth-child(6)");
                if (cell) {
                    let val = parseFloat(cell.innerText.replace(/\./g, '').replace(' đ', '')) || 0;
                    tongNoMaster += val;
                }
            });
            document.getElementById("footerTongNoMaster").innerText = fmt.format(tongNoMaster) + " đ";
        });

        // 🌟 HÀM CHUẨN HÓA TIẾNG VIỆT (LOẠI BỎ DẤU, CHUYỂN THÀNH CHỮ THƯỜNG)
        function removeVietnameseTones(str) {
            if (!str) return "";
            str = str.toLowerCase();
            str = str.replace(/à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ/g, "a");
            str = str.replace(/è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ/g, "e");
            str = str.replace(/ì|í|ị|ỉ|ĩ/g, "i");
            str = str.replace(/ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ/g, "o");
            str = str.replace(/ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ/g, "u");
            str = str.replace(/ỳ|ý|ỵ|ỷ|ỹ/g, "y");
            str = str.replace(/đ/g, "d");
            str = str.replace(/[\u0300-\u036f]/g, "");
            return str;
        }

        // 🌟 LỌC MASTER TABLE MẠNH MẼ (KHÔNG DẤU & ĐA TỪ KHÓA LỘN XỘN)
        function filterMasterTable() {
            const filterRow = document.querySelector("#tableMaster thead .filter-row");
            const inputs = filterRow.querySelectorAll("input");
            const trs = document.querySelectorAll("#dsKhachHangNco tr");
            let visibleCount = 0;

            trs.forEach(tr => {
                let show = true;
                const tds = tr.querySelectorAll("td");
                if (tds.length <= 1) return;

                inputs.forEach((input, index) => {
                    const rawQuery = input.value.trim();
                    if (rawQuery !== "" && tds[index]) {
                        const keywords = removeVietnameseTones(rawQuery).split(/\s+/);
                        const cellText = removeVietnameseTones(tds[index].innerText);

                        for (let kw of keywords) {
                            if (!cellText.includes(kw)) {
                                show = false;
                                break;
                            }
                        }
                    }
                });

                if (show) {
                    tr.style.display = "";
                    visibleCount++;
                } else {
                    tr.style.display = "none";
                }
            });

            document.getElementById("labelMasterSoDong").innerText = `Số dòng = ${visibleCount}`;
        }

        // 🌟 LỌC DETAIL TABLE MẠNH MẼ (KHÔNG DẤU & ĐA TỪ KHÓA LỘN XỘN)
        function filterDetailTable() {
            const filterRow = document.querySelector("#tableDetail thead .filter-row");
            const inputs = filterRow.querySelectorAll("input");
            const trs = document.querySelectorAll("#dsHoaDon tr");
            let visibleCount = 0;

            trs.forEach(tr => {
                let show = true;
                const tds = tr.querySelectorAll("td");
                if (tds.length <= 1) return;

                inputs.forEach((input, index) => {
                    const rawQuery = input.value.trim();
                    if (rawQuery !== "" && tds[index]) {
                        const keywords = removeVietnameseTones(rawQuery).split(/\s+/);
                        const cellText = removeVietnameseTones(tds[index].innerText);

                        for (let kw of keywords) {
                            if (!cellText.includes(kw)) {
                                show = false;
                                break;
                            }
                        }
                    }
                });

                if (show) {
                    tr.style.display = "";
                    visibleCount++;
                } else {
                    tr.style.display = "none";
                }
            });

            document.getElementById("labelDetailSoDong").innerText = `Số dòng = ${visibleCount}`;
        }

        function chonKhachHang(maKh, tenKh, trEl) {
            selectedMaKh = maKh;
            selectedTenKh = tenKh;
            selectedTrEl = trEl;

            document.querySelectorAll('.table-kh tbody tr').forEach(tr => tr.classList.remove('selected-row'));
            if(trEl) trEl.classList.add('selected-row');

            document.getElementById('tenKhachHangChon').innerText = `[${maKh}] - ${tenKh}`;
            taiLaiChiTietNeuCo();
        }

        function taiLaiChiTietNeuCo() {
            if(!selectedMaKh) return;

            const denNgay = document.getElementById('denNgay').value;
            const tbody = document.getElementById('dsHoaDon');
            tbody.innerHTML = '<tr><td colspan="11" class="text-center py-4 text-primary"><i class="fa-solid fa-spinner fa-spin me-2"></i> Đang tải dữ liệu chứng từ nợ (từ quá khứ đến ngày ' + denNgay + ')...</td></tr>';

            fetch(`api_lay_hoa_don.php?ma_kh=${encodeURIComponent(selectedMaKh)}&den_ngay=${encodeURIComponent(denNgay)}`)
                .then(r => r.json())
                .then(data => {
                    if (data.error) {
                        tbody.innerHTML = `<tr><td colspan="11" class="text-center text-danger py-3">Lỗi server: ${data.message}</td></tr>`;
                        return;
                    }

                    currentData = (data || []).map((item, idx) => {
                        item.row_key = 'hd_' + (item.id !== undefined && item.id !== null ? item.id : idx) + '_' + idx;
                        item.con_no = parseFloat(item.con_no || 0);
                        item.so_tien_phai_thu = parseFloat(item.so_tien_phai_thu || 0);
                        item.so_tien_da_thu = parseFloat(item.so_tien_da_thu || 0);
                        item.ngay_qua_han = parseInt(item.ngay_qua_han || 0);
                        item.is_overdue = (item.con_no > 1.0 && item.ngay_qua_han > 0);
                        return item;
                    });

                    hienThiBangHoaDon();
                })
                .catch(err => {
                    console.error('Lỗi fetch API:', err);
                    tbody.innerHTML = '<tr><td colspan="11" class="text-center text-danger py-3">Không thể tải dữ liệu! Vui lòng kiểm tra lại kết nối mạng.</td></tr>';
                });
        }

        function hienThiBangHoaDon() {
            const tbody = document.getElementById('dsHoaDon');
            const filter = document.getElementById('filterStatus').value;
            tbody.innerHTML = '';

            document.querySelectorAll("#tableDetail .misa-col-search").forEach(input => input.value = '');

            if(!currentData || currentData.length === 0) {
                tbody.innerHTML = '<tr><td colspan="11" class="text-center text-muted py-4">Khách hàng này hiện không có chứng từ nợ nào trong khoảng thời gian này.</td></tr>';
                document.getElementById('labelDetailSoDong').innerText = 'Số dòng = 0';
                capNhatHachToan();
                return;
            }

            let listRender = currentData.filter(item => {
                if (filter === 'OVERDUE') return item.is_overdue;
                if (filter === 'IN_TERM') return !item.is_overdue && item.con_no > 1.0;
                return true;
            });

            document.getElementById('labelDetailSoDong').innerText = `Số dòng = ${listRender.length}`;

            if(listRender.length === 0) {
                tbody.innerHTML = '<tr><td colspan="11" class="text-center text-success fw-bold py-4">🎉 Không tìm thấy chứng từ nợ nào phù hợp theo bộ lọc!</td></tr>';
                capNhatHachToan();
                return;
            }
            
            listRender.forEach(hd => {
                let isWarn = hd.is_overdue;
                let ngayOverdue = hd.ngay_qua_han || 0;
                let badgeStatus = isWarn 
                    ? `<span class="badge bg-danger px-2 py-0" style="font-size: 10px;"><i class="fa-solid fa-clock-rotate-left me-1"></i> Quá hạn ${ngayOverdue} ngày</span>`
                    : `<span class="badge bg-success-subtle text-success px-2 py-0" style="font-size: 10px;"><i class="fa-solid fa-check me-1"></i> Bình thường</span>`;

                tbody.innerHTML += `
                    <tr class="${isWarn ? 'row-overdue' : ''}">
                        <td class="text-center"><input type="checkbox" class="hd-check" value="${hd.row_key}" onchange="capNhatHachToan()"></td>
                        <td class="font-mono text-muted">${hd.ngay_hach_toan || '-'}</td>
                        <td class="font-mono text-muted">${hd.ngay_chung_tu || '-'}</td>
                        <td class="fw-bold text-primary font-mono">${hd.so_chung_tu || '-'}</td>
                        <td class="fw-bold text-dark font-mono">${hd.so_hoa_don || '-'}</td>
                        <td class="font-mono text-secondary">${hd.han_thanh_toan || '-'}</td>
                        <td class="text-end font-mono">${fmt.format(hd.so_tien_phai_thu)}</td>
                        <td class="text-end font-mono text-success">${fmt.format(hd.so_tien_da_thu)}</td>
                        <td class="text-end font-mono fw-bold ${isWarn ? 'text-danger' : 'text-dark'}">${fmt.format(hd.con_no)}</td>
                        <td class="text-center">${badgeStatus}</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-info py-0 px-2 fw-bold" 
                                    title="Xem chi tiết các đợt đã thanh toán" 
                                    onclick="xemLichSuThanhToan('${hd.so_chung_tu}', '${hd.so_hoa_don}', ${hd.so_tien_phai_thu}, ${hd.con_no})"
                                    style="font-size: 10.5px;">
                                <i class="fa-solid fa-clock-rotate-left me-1"></i> Chi tiết
                            </button>
                        </td>
                    </tr>`;
            });

            capNhatHachToan();
        }

        function capNhatHachToan() {
            let selectedHds = [];
            let tongTien = 0;

            document.querySelectorAll('.hd-check:checked').forEach(cb => {
                const hd = currentData.find(x => x.row_key === cb.value);
                if(hd) {
                    selectedHds.push(hd);
                    tongTien += hd.con_no;
                }
            });

            document.getElementById('soDongChon').innerText = selectedHds.length;
            document.getElementById('tongTienChon').innerText = fmt.format(tongTien) + ' đ';
        }

        function checkAll(source) {
            document.querySelectorAll('.hd-check').forEach(cb => cb.checked = source.checked);
            capNhatHachToan();
        }

        function chuyenSangThanhToan() {
            if(!selectedMaKh) return alert('Vui lòng chọn một khách hàng ở bảng trên trước khi lập chứng từ thu tiền!');
            
            let selectedHds = [];
            document.querySelectorAll('.hd-check:checked').forEach(cb => {
                const hd = currentData.find(x => x.row_key === cb.value);
                if(hd) selectedHds.push(hd.id);
            });

            if(selectedHds.length === 0) return alert('Vui lòng chọn ít nhất một chứng từ cần thu tiền!');

            const denNgay = document.getElementById('denNgay').value;
            window.location.href = `thanh_toan.php?ma_kh=${encodeURIComponent(selectedMaKh)}&ngay=${denNgay}&ids=${selectedHds.join(',')}`;
        }

        function chonTatCaVaChuyenSangThanhToan() {
            if(!selectedMaKh) return alert('Vui lòng chọn một khách hàng ở bảng trên!');
            if(!currentData || currentData.length === 0) {
                return alert('Khách hàng này hiện không có chứng từ nợ nào!');
            }

            let listIds = currentData.filter(x => x.con_no > 1.0).map(x => x.id);
            if(listIds.length === 0) return alert('Khách hàng này đã thanh toán hết các hóa đơn!');

            const denNgay = document.getElementById('denNgay').value;
            window.location.href = `thanh_toan.php?ma_kh=${encodeURIComponent(selectedMaKh)}&ngay=${denNgay}&ids=${listIds.join(',')}`;
        }

        function xemLichSuThanhToan(soChungTu, soHoaDon, giaTriGoc, conNoBanDau) {
            document.getElementById('modalTitleLichSu').innerHTML = `<i class="fa-solid fa-receipt me-2 text-warning"></i> LỊCH SỬ THU TIỀN CHỨNG TỪ: ${soHoaDon && soHoaDon !== '-' ? 'HĐ ' + soHoaDon : 'CT ' + soChungTu}`;
            document.getElementById('modalGiaTriGoc').innerText = fmt.format(giaTriGoc) + ' đ';
            
            document.getElementById('modalDaThanhToan').innerText = 'Đang tính...';
            document.getElementById('modalConNo').innerText = 'Đang tính...';

            const tbody = document.getElementById('modalHistoryBody');
            tbody.innerHTML = '<tr><td colspan="7" class="py-3 text-center text-primary"><i class="fa-solid fa-spinner fa-spin me-2"></i> Đang tải chi tiết các đợt thu tiền...</td></tr>';

            let myModal = new bootstrap.Modal(document.getElementById('modalLichSuThu'));
            myModal.show();

            fetch(`?action=get_payment_history&so_chung_tu=${encodeURIComponent(soChungTu)}&so_hoa_don=${encodeURIComponent(soHoaDon)}&ma_kh=${encodeURIComponent(selectedMaKh)}`)
                .then(r => r.json())
                .then(res => {
                    tbody.innerHTML = '';
                    const data = res.history || [];
                    const daThanhToan = res.tong_da_thu || 0;
                    const conNoThucTe = Math.max(0, giaTriGoc - daThanhToan);

                    document.getElementById('modalDaThanhToan').innerText = fmt.format(daThanhToan) + ' đ';
                    document.getElementById('modalConNo').innerText = fmt.format(conNoThucTe) + ' đ';

                    if (!Array.isArray(data) || data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="7" class="py-3 text-muted">Chưa có giao dịch thu tiền nào cho chứng từ này.</td></tr>';
                        return;
                    }

                    let duNoLuyKe = giaTriGoc;
                    let lanThu = 1;

                    data.forEach(item => {
                        let soTienThu = parseFloat(item.so_tien_thu) || 0;
                        duNoLuyKe -= soTienThu;
                        if (duNoLuyKe < 0) duNoLuyKe = 0;

                        let hinhThucBadges = (item.tk_ngan_hang === '1121') 
                            ? '<span class="badge bg-primary-subtle text-primary">🏦 Chuyển khoản</span>' 
                            : '<span class="badge bg-success-subtle text-success">💵 Tiền mặt</span>';

                        tbody.innerHTML += `
                            <tr>
                                <td class="fw-bold text-muted">${lanThu++}</td>
                                <td class="font-mono text-muted">${item.ngay_hach_toan}</td>
                                <td class="fw-bold font-mono text-primary">${item.so_phieu_thu}</td>
                                <td>${hinhThucBadges}</td>
                                <td class="text-start">${item.dien_giai || 'Thu tiền khách hàng'}</td>
                                <td class="text-end font-mono fw-bold text-success">+${fmt.format(soTienThu)} đ</td>
                                <td class="text-end font-mono fw-bold text-danger">${fmt.format(duNoLuyKe)} đ</td>
                            </tr>
                        `;
                    });
                })
                .catch(err => {
                    tbody.innerHTML = '<tr><td colspan="7" class="py-3 text-danger">Không thể tải dữ liệu lịch sử thanh toán!</td></tr>';
                });
        }
    </script>
</body>
</html>