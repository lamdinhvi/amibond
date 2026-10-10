<?php
/**
 * AMIBOND ERP - TRẠM NẠP CHI TIẾT CÔNG NỢ & CẤT SỔ CÔNG NỢ 131 TỪ EXCEL
 * File: import_cong_no.php
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

$current_page = basename(__FILE__);

// Kiểm tra cột so_chung_tu_goc cho ngân hàng chi tiết
try {
    $chkCol = $pdo->query("SHOW COLUMNS FROM so_nhat_ky_ngan_hang_chi_tiet LIKE 'so_chung_tu_goc'");
    if ($chkCol->rowCount() == 0) {
        $pdo->exec("ALTER TABLE so_nhat_ky_ngan_hang_chi_tiet ADD COLUMN so_chung_tu_goc VARCHAR(50) NULL AFTER khoan_muc_cp");
    }
} catch (Exception $ex) {}

function cleanNumber($val) {
    if ($val === null || $val === '') return 0.0;
    if (is_numeric($val)) return (float)$val;
    $val = str_replace([' ', ','], '', trim((string)$val));
    return (float)$val;
}

function cleanCustomerKey($name) {
    $name = mb_strtoupper(trim((string)$name), 'UTF-8');
    $name = preg_replace('/\s*\(\d+\s*\)$/', '', $name);
    return preg_replace('/\s+/', ' ', $name);
}

function parseExcelDate($val) {
    if (empty($val)) return date('Y-m-d');
    if (is_numeric($val) && $val > 20000) {
        $unixTimestamp = ($val - 25569) * 86400;
        return date('Y-m-d', $unixTimestamp);
    }
    $val = trim((string)$val);
    if (strpos($val, '/') !== false) {
        $parts = explode('/', $val);
        if (count($parts) >= 2) {
            $day   = str_pad(trim($parts[0]), 2, '0', STR_PAD_LEFT);
            $month = str_pad(trim($parts[1]), 2, '0', STR_PAD_LEFT);
            $year  = isset($parts[2]) ? trim($parts[2]) : date('Y');
            if (strlen($year) == 2) $year = '20' . $year;
            return "$year-$month-$day";
        }
    }
    $time = strtotime($val);
    return ($time !== false) ? date('Y-m-d', $time) : date('Y-m-d');
}

function parseDienGiaiThuTien($dienGiai) {
    $res = [
        'loai_thu'     => 'TONG_CONG_NO',
        'so_hoa_don'   => '',
        'list_hd'      => [],
        'list_bh'      => [],
        'list_ngay'    => [],
        'ngay_hoa_don' => null
    ];
    
    if (preg_match_all('/BH[A-Za-z0-9\.-]+/i', $dienGiai, $mBH)) {
        $res['loai_thu'] = 'THEO_HOA_DON';
        $res['list_bh']  = array_unique(array_map('strtoupper', $mBH[0]));
    }

    if (preg_match('/theo\s+(?:hóa\s+đơn(?:\s+số)?|HĐ|chứng\s+từ)\s+([0-9A-Za-z\s,\.\-\/]+)(?:\s+tháng|\s+ngày|\(|$)/ui', $dienGiai, $mRawHD)) {
        if (preg_match_all('/\b\d{3,8}\b/', $mRawHD[1], $mHDNumbers)) {
            $res['loai_thu'] = 'THEO_HOA_DON';
            foreach ($mHDNumbers[0] as $hd) {
                $res['list_hd'][] = $hd;
                $res['list_hd'][] = ltrim($hd, '0');
            }
        }
    }

    if (preg_match_all('/(?:HD\s*|HD\.\s*)(\d+)/ui', $dienGiai, $mHD2)) {
        $res['loai_thu'] = 'THEO_HOA_DON';
        foreach ($mHD2[1] as $hd) {
            $res['list_hd'][] = $hd;
        }
    }

    $res['list_hd'] = array_values(array_unique(array_filter($res['list_hd'])));
    if (!empty($res['list_hd'])) {
        $res['so_hoa_don'] = implode(', ', $res['list_hd']);
    }

    if (preg_match_all('/(\d{1,2}\/\d{1,2}(?:\/\d{2,4})?)/', $dienGiai, $mNgay)) {
        if (empty($res['list_bh']) && empty($res['list_hd'])) {
            $res['loai_thu'] = 'THEO_NGAY_BAN';
        }
        foreach ($mNgay[1] as $rawDate) {
            $res['list_ngay'][] = parseExcelDate($rawDate);
        }
        $res['list_ngay'] = array_unique($res['list_ngay']);
    }

    return $res;
}

// ENDPOINT: XÓA SẠCH DỮ LIỆU CÔNG NỢ CŨ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_clean'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
        $pdo->exec("TRUNCATE TABLE so_chi_tiet_cong_no;");
        $pdo->exec("TRUNCATE TABLE so_nhat_ky_ngan_hang_chi_tiet;");
        $pdo->exec("TRUNCATE TABLE so_nhat_ky_ngan_hang;");
        $pdo->exec("TRUNCATE TABLE so_du_cong_no;");
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
        echo json_encode(['status' => 'success', 'msg' => 'Đã xóa sạch dữ liệu Sổ công nợ và Nhật ký ngân hàng thành công!'], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ENDPOINT: NẠP CHI TIẾT CÔNG NỢ & CẤT SỔ 131
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_import'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    try {
        if (!class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
            if (file_exists('vendor/autoload.php')) {
                require_once 'vendor/autoload.php';
            } elseif (file_exists('../vendor/autoload.php')) {
                require_once '../vendor/autoload.php';
            } else {
                throw new Exception("Chưa cài đặt thư viện PhpOffice\\PhpSpreadsheet!");
            }
        }

        if (empty($_FILES['file_cong_no']['tmp_name'])) {
            throw new Exception("Vui lòng chọn file Chi tiết công nợ!");
        }

        $pdo->beginTransaction();
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

        // Lấy danh sách hóa đơn bán hàng đã có từ bảng nhat_ky_xuat_kho để phục vụ cấn trừ chuẩn xác
        $mapHeaderBH = [];
        $stmtEx = $pdo->query("SELECT ma_phieu, ngay_xuat, khach_hang, so_hoa_don, SUM(thanh_tien) AS doanh_so, SUM(tien_thue_vat) AS tien_vat, SUM(tong_tien_co_vat) AS tong_tien, MAX(vat_percent) AS vat_percent FROM nhat_ky_xuat_kho GROUP BY ma_phieu");
        while ($rowEx = $stmtEx->fetch(PDO::FETCH_ASSOC)) {
            $mapHeaderBH[$rowEx['ma_phieu']] = [
                'ngay_hach_toan'  => $rowEx['ngay_xuat'],
                'ngay_hoa_don'    => $rowEx['ngay_xuat'],
                'khach_hang'      => $rowEx['khach_hang'],
                'so_hoa_don'      => $rowEx['so_hoa_don'],
                'tong_doanh_so'   => (float)$rowEx['doanh_so'],
                'tong_tien_vat'   => (float)$rowEx['tien_vat'],
                'tong_thanh_toan' => (float)$rowEx['tong_tien'],
                'vat_percent'     => (float)$rowEx['vat_percent']
            ];
        }

        $sqlCTCN = "INSERT INTO so_chi_tiet_cong_no 
            (ngay_hach_toan, ngay_chung_tu, so_chung_tu, so_hoa_don, ngay_hoa_don, ma_doi_tuong, ten_doi_tuong, dien_giai, tk_cong_no, tk_doi_ung, ps_no, ps_co, loai_doi_tuong, trang_thai, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, '131', ?, ?, ?, 'KH', 1, NOW())";
        $stmtCTCN = $pdo->prepare($sqlCTCN);

        $sqlNKNH = "INSERT INTO so_nhat_ky_ngan_hang 
            (ngay_hach_toan, ngay_chung_tu, so_chung_tu, tk_ngan_hang, loai_chung_tu, ma_kh, ten_doi_tuong, ly_do_thu_chi, tong_tien, tien_thue_vat, vat_percent, tong_tien_sau_thue, mau_so_hd, ky_hieu_hd, so_hoa_don, ngay_hoa_don, trang_thai, ngay_tao)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '1', 'BH', ?, ?, 1, NOW())";
        $stmtNKNH = $pdo->prepare($sqlNKNH);

        $sqlNKNH_CT = "INSERT INTO so_nhat_ky_ngan_hang_chi_tiet 
            (chung_tu_id, dien_giai, ma_sp, tk_no, tk_co, so_tien, khoan_muc_cp, so_chung_tu_goc)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmtNKNH_CT = $pdo->prepare($sqlNKNH_CT);

        $spreadsheetCN = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['file_cong_no']['tmp_name']);
        $sheetCN = $spreadsheetCN->getActiveSheet()->toArray();

        $currentCustomer = '';
        $groupedVouchers = [];

        foreach ($sheetCN as $row) {
            $col0 = trim($row[0] ?? '');
            
            // Xử lý dòng tiêu đề gom nhóm khách hàng chứa định dạng: "Tên khách hàng : ANH ĐỨC QUÂN (6 )"
            if (stripos($col0, 'Tên khách hàng :') !== false) {
                // Tách chuỗi lấy phần tên và loại bỏ triệt để định dạng số lượng dòng trong ngoặc ở cuối
                $rawName = str_ireplace('Tên khách hàng :', '', $col0);
                $cleanName = preg_replace('/\s*\(\s*\d+\s*\)\s*$/u', '', $rawName);
                $currentCustomer = trim($cleanName);
                continue;
            }

            // Lấy tên khách hàng tại Cột B ($row[1]). Nếu trống, kế thừa từ dòng tiêu đề nhóm hiện tại ($currentCustomer)
            $tenKhach = trim($row[1] ?? '');
            if (empty($tenKhach)) {
                $tenKhach = $currentCustomer;
            } else {
                $currentCustomer = $tenKhach;
            }

            // Lấy số chứng từ tại Cột E ($row[4])
            $soChungTu = trim($row[4] ?? '');
            if (empty($soChungTu) || $soChungTu === 'Số chứng từ' || stripos($soChungTu, 'Tài khoản') !== false) {
                continue;
            }

            if (!isset($groupedVouchers[$soChungTu])) {
                $groupedVouchers[$soChungTu] = [
                    'so_chung_tu'    => $soChungTu,
                    'ten_khach'      => $tenKhach,
                    'ngay_hach_toan' => parseExcelDate($row[2] ?? ''), // Cột C: Ngày hạch toán
                    'ngay_chung_tu'  => parseExcelDate($row[3] ?? ''), // Cột D: Ngày chứng từ
                    'so_hoa_don'     => trim($row[5] ?? ''),           // Cột F: Số hóa đơn
                    'dien_giai'      => trim($row[6] ?? ''),           // Cột G: Diễn giải
                    'tk_doi_ung'     => trim($row[8] ?? ''),           // Cột I: TK đối ứng
                    'rows'           => []
                ];
            }

            // Khớp chuẩn xác theo cấu trúc file Excel: Cột L ($row[11]) là Phát sinh Nợ, Cột M ($row[12]) là Phát sinh Có
            $groupedVouchers[$soChungTu]['rows'][] = [
                'dien_giai'  => trim($row[6] ?? ''),
                'tk_doi_ung' => trim($row[8] ?? ''),
                'ps_no'      => cleanNumber($row[11] ?? 0),
                'ps_co'      => cleanNumber($row[12] ?? 0)
            ];
        }

        $countCongNo = 0;
        $countThuTien = 0;
        $customerInvoices = [];

        foreach ($groupedVouchers as $soChungTu => $v) {
            $tenKhach     = $v['ten_khach'];
            $custKey      = cleanCustomerKey($tenKhach);
            $maDoiTuong   = $tenKhach;
            $ngayHachToan = $v['ngay_hach_toan'];
            $ngayChungTu  = $v['ngay_chung_tu'];
            $soHoaDon     = $v['so_hoa_don'];
            $dienGiai     = $v['dien_giai'];
            $tkDoiUng     = $v['tk_doi_ung'];

            $totPsNo = 0;
            $totPsCo = 0;
            foreach ($v['rows'] as $r) {
                $totPsNo += $r['ps_no'];
                $totPsCo += $r['ps_co'];
            }

            // A. PHÁT SINH NỢ
            if ($totPsNo > 0 || strpos($soChungTu, 'BH') === 0) {
                $hInfo = $mapHeaderBH[$soChungTu] ?? null;
                $psNo_SauThue = $hInfo ? $hInfo['tong_thanh_toan'] : $totPsNo;
                $finalSoHoaDon = ($hInfo && !empty($hInfo['so_hoa_don'])) ? $hInfo['so_hoa_don'] : $soHoaDon;
                $ngayHD = $hInfo ? $hInfo['ngay_hoa_don'] : $ngayChungTu;

                $stmtCTCN->execute([
                    $ngayHachToan, $ngayChungTu, $soChungTu, $finalSoHoaDon, $ngayHD,
                    $maDoiTuong, $tenKhach, $dienGiai, $tkDoiUng, $psNo_SauThue, 0
                ]);
                $countCongNo++;

                if (!isset($customerInvoices[$custKey])) $customerInvoices[$custKey] = [];
                $customerInvoices[$custKey][] = [
                    'so_chung_tu' => $soChungTu,
                    'so_hoa_don'  => $finalSoHoaDon,
                    'ngay_ct'     => $ngayChungTu,
                    'tong_tien'   => $psNo_SauThue,
                    'du_no'       => $psNo_SauThue
                ];

                $doanhSo    = $hInfo ? $hInfo['tong_doanh_so'] : $totPsNo;
                $tienVat    = $hInfo ? $hInfo['tong_tien_vat'] : 0;
                $vatPercent = $hInfo ? $hInfo['vat_percent'] : 0;

                $stmtNKNH->execute([
                    $ngayHachToan, $ngayChungTu, $soChungTu, '131', 'BAN_HANG',
                    $maDoiTuong, $tenKhach, "Xuất kho bán hàng cho " . $tenKhach,
                    $doanhSo, $tienVat, $vatPercent, $psNo_SauThue, $finalSoHoaDon, $ngayHD
                ]);
                $nk_id = $pdo->lastInsertId();

                if ($nk_id > 0) {
                    $stmtNKNH_CT->execute([$nk_id, $dienGiai, '', '131', '5111', $doanhSo, 'Doanh thu bán hàng', NULL]);
                    if ($tienVat > 0) {
                        $stmtNKNH_CT->execute([$nk_id, "Thuế GTGT đầu ra - " . $soChungTu, '', '131', '33311', $tienVat, 'Thuế GTGT đầu ra', NULL]);
                    }
                }
            }

            // B. PHÁT SINH CÓ (THU TIỀN / CẤT SỔ CẤN TRỪ FIFO)
            elseif ($totPsCo > 0 || in_array($tkDoiUng, ['1111', '1121', '5212'])) {
                $parseTT = parseDienGiaiThuTien($dienGiai);
                $finalSoHDThu   = !empty($soHoaDon) ? $soHoaDon : $parseTT['so_hoa_don'];
                $finalNgayHDThu = !empty($parseTT['ngay_hoa_don']) ? $parseTT['ngay_hoa_don'] : $ngayChungTu;

                $stmtCTCN->execute([
                    $ngayHachToan, $ngayChungTu, $soChungTu, $finalSoHDThu, $finalNgayHDThu,
                    $maDoiTuong, $tenKhach, $dienGiai, $tkDoiUng, 0, $totPsCo
                ]);
                $countCongNo++;

                $tkNganHang = ($tkDoiUng === '1111') ? '1111' : '1121';
                $stmtNKNH->execute([
                    $ngayHachToan, $ngayChungTu, $soChungTu, $tkNganHang, 'THU_TIEN',
                    $maDoiTuong, $tenKhach, $dienGiai, $totPsCo, 0, 0, $totPsCo, $finalSoHDThu, $finalNgayHDThu
                ]);
                $nk_id = $pdo->lastInsertId();

                if ($nk_id > 0) {
                    $remMoney = $totPsCo;
                    if ($remMoney > 0 && !empty($customerInvoices[$custKey])) {
                        foreach ($customerInvoices[$custKey] as &$inv) {
                            if ($remMoney <= 0) break;
                            if ($inv['du_no'] <= 0) continue;

                            $deduct = min($remMoney, $inv['du_no']);
                            $inv['du_no'] -= $deduct;
                            $remMoney    -= $deduct;

                            $stmtNKNH_CT->execute([
                                $nk_id, 
                                "Cấn trừ nợ đơn " . $inv['so_chung_tu'] . " (" . $dienGiai . ")", 
                                '', $tkNganHang, '131', $deduct, 
                                'Thu tiền tổng công nợ (Cấn trừ FIFO)', 
                                $inv['so_chung_tu']
                            ]);
                        }
                        unset($inv);
                    }
                    if ($remMoney > 0) {
                        $stmtNKNH_CT->execute([
                            $nk_id, $dienGiai . " (Tiền dư chưa cấn trừ)", 
                            '', $tkNganHang, '131', $remMoney, 
                            'Thu tiền tổng công nợ', ''
                        ]);
                    }
                }
                $countThuTien++;
            }
        }

        // TỔNG HỢP VÀO SỔ DƯ CÔNG NỢ
        $sqlTongHopCongNo = "INSERT INTO so_du_cong_no (ma_doi_tuong, ten_doi_tuong, loai_doi_tuong, tk_cong_no, tong_phat_sinh_no, tong_phat_sinh_co, so_du_cuoi_ky, ngay_cap_nhat)
            SELECT 
                ma_doi_tuong, ten_doi_tuong, 'KH' AS loai_doi_tuong, '131' AS tk_cong_no, 
                SUM(ps_no) AS tong_phat_sinh_no, SUM(ps_co) AS tong_phat_sinh_co,
                (SUM(ps_no) - SUM(ps_co)) AS so_du_cuoi_ky, NOW()
            FROM so_chi_tiet_cong_no
            WHERE loai_doi_tuong = 'KH'
            GROUP BY ma_doi_tuong, ten_doi_tuong
            ON DUPLICATE KEY UPDATE 
                tong_phat_sinh_no = VALUES(tong_phat_sinh_no),
                tong_phat_sinh_co = VALUES(tong_phat_sinh_co),
                so_du_cuoi_ky     = VALUES(so_du_cuoi_ky),
                ngay_cap_nhat     = NOW()";
        $pdo->exec($sqlTongHopCongNo);

        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
        $pdo->commit();

        echo json_encode([
            'status' => 'success', 
            'msg' => "Nạp công nợ & Cấn trừ FIFO thành công 100%!\n- Chứng từ sổ công nợ 131: {$countCongNo} chứng từ\n- Phiếu thu tiền cấn trừ: {$countThuTien} phiếu"
        ], JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
            $pdo->rollBack();
        }
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AMIBOND | Nạp Chi Tiết Công Nợ & Cất Sổ 131</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .card-import { border: 1px solid #cbd5e1; border-radius: 12px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.03); }
        .header-import { background: linear-gradient(135deg, #10b981, #059669); color: white; padding: 20px 25px; border-radius: 12px 12px 0 0; }
        .drop-zone { border: 2px dashed #10b981; background: #ecfdf5; border-radius: 10px; padding: 35px; text-align: center; cursor: pointer; transition: all 0.2s; }
        .drop-zone:hover { background: #d1fae5; border-color: #047857; }
        .misa-label { font-size: 11px; font-weight: 800; color: #475569; text-transform: uppercase; margin-bottom: 6px; display: block; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php if(file_exists('../top_subnav.php')) include_once '../top_subnav.php'; ?>

        <div class="card-import mb-4">
            <div class="header-import d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="fw-bold text-white mb-1"><i class="bi bi-file-earmark-spreadsheet-fill me-2"></i>TRẠM NẠP CHI TIẾT CÔNG NỢ & CẤT SỔ 131</h4>
                    <small class="opacity-75">Nạp phát sinh Nợ/Có, phiếu thu tiền và tự động cấn trừ công nợ FIFO</small>
                </div>
                <span class="badge bg-white text-success fw-bold px-3 py-2">ERP AMIBOND</span>
            </div>

            <form id="formImportCongNo" class="p-4 p-md-5" enctype="multipart/form-data">
                <input type="hidden" name="action_import" value="1">

                <div class="mb-4">
                    <label class="misa-label text-success">Chọn File Chi Tiết Công Nợ Phải Thu (.xlsx, .xls)</label>
                    <div class="drop-zone" onclick="document.getElementById('file_cong_no').click()">
                        <i class="bi bi-cloud-arrow-up-fill text-success display-4 mb-2 d-block"></i>
                        <div class="fw-bold text-dark fs-5" id="txt_file_2">Click để chọn file CHI_TIET_CONG_NO...xlsx</div>
                        <small class="text-muted">Chứa Phát sinh Nợ/Có, Sổ chi tiết 131, Phiếu thu tiền của khách hàng</small>
                        <input type="file" name="file_cong_no" id="file_cong_no" class="d-none" accept=".xlsx, .xls" onchange="updateFileName(this, 'txt_file_2')">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4">
                    <button type="button" onclick="cleanData()" class="btn btn-outline-danger fw-bold px-4 py-2 rounded-3">
                        <i class="bi bi-trash3-fill me-1"></i> XÓA BẢNG CÔNG NỢ CŨ
                    </button>
                    <button type="button" onclick="submitImport()" class="btn btn-success px-5 py-3 rounded-3 fw-bold shadow-sm" style="background: linear-gradient(135deg, #10b981, #059669); border: none;">
                        <i class="bi bi-rocket-takeoff-fill me-2"></i> NẠP CÔNG NỢ & CẤT SỔ
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    function updateFileName(input, targetId) {
        if (input.files && input.files[0]) {
            document.getElementById(targetId).innerText = "📄 " + input.files[0].name;
            document.getElementById(targetId).classList.add('text-success');
        }
    }

    function cleanData() {
        Swal.fire({
            title: 'XÁC NHẬN XÓA DỮ LIỆU CÔNG NỢ?',
            text: "Thao tác này sẽ làm sạch toàn bộ Sổ chi tiết công nợ và Sổ nhật ký ngân hàng hiện tại!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Xóa ngay',
            cancelButtonText: 'Hủy'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({ title: 'Đang xóa...', allowOutsideClick: false, didOpen: () => { Swal.showLoading(); } });
                let formData = new FormData();
                formData.append('action_clean', '1');
                fetch('', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => { Swal.fire(data.status === 'success' ? 'Thành công!' : 'Lỗi', data.msg, data.status); })
                .catch(err => { Swal.fire('Lỗi', 'Không thể kết nối máy chủ!', 'error'); });
            }
        });
    }

    function submitImport() {
        const file = document.getElementById('file_cong_no').files[0];
        if (!file) {
            Swal.fire('Cảnh báo', 'Vui lòng chọn file Chi tiết công nợ!', 'warning');
            return;
        }

        Swal.fire({
            title: 'Xác nhận nạp công nợ?',
            text: "Hệ thống sẽ nạp dữ liệu công nợ và tự động cấn trừ FIFO.",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#10b981',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Đồng ý nạp',
            cancelButtonText: 'Hủy'
        }).then((res) => {
            if (res.isConfirmed) {
                Swal.fire({ title: 'Đang nạp file công nợ & cấn trừ...', allowOutsideClick: false, didOpen: () => { Swal.showLoading(); } });
                const formData = new FormData(document.getElementById('formImportCongNo'));
                fetch('', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => { Swal.fire(data.status === 'success' ? 'Thành công!' : 'Lỗi nạp', data.msg, data.status); })
                .catch(err => { Swal.fire('Lỗi', 'Không thể xử lý dữ liệu!', 'error'); });
            }
        });
    }
    </script>
</body>
</html>