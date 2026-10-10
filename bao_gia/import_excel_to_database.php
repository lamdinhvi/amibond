<?php
/**
 * AMIBOND ERP - TRẠM NẠP DỮ LIỆU BÁN HÀNG CHI TIẾT & SỔ CÔNG NỢ 131 TỪ EXCEL
 * File: import_excel_to_database.php
 * Cập nhật: 
 *  - Bổ sung kiểm tra và lưu tên sản phẩm (ten_sp) vào bảng nhat_ky_xuat_kho.
 *  - Cập nhật chuẩn hóa tên cột % thuế GTGT thành vat_percent ở cả 2 bảng nhat_ky_xuat_kho & so_nhat_ky_ngan_hang.
 *  - Bổ sung ghi nhận cột Thành tiền (Doanh số bán) & % Thuế GTGT (= Thuế / Doanh số * 100).
 *  - Tự động nhận diện chứng từ, cấn trừ nợ FIFO & Thu tiền theo Hóa đơn/Ngày xuất hàng.
 *  - Không tự động tạo mã lô (để trống nếu Excel không có).
 */

require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename(__FILE__);

// Tự động kiểm tra và bổ sung cột so_chung_tu_goc, vat_percent, thanh_tien, ten_sp nếu Database chưa có
try {
    // 1. Kiểm tra bảng chi tiết nhật ký ngân hàng
    $chkCol = $pdo->query("SHOW COLUMNS FROM so_nhat_ky_ngan_hang_chi_tiet LIKE 'so_chung_tu_goc'");
    if ($chkCol->rowCount() == 0) {
        $pdo->exec("ALTER TABLE so_nhat_ky_ngan_hang_chi_tiet ADD COLUMN so_chung_tu_goc VARCHAR(50) NULL AFTER khoan_muc_cp");
    }
    
    // 2. Kiểm tra & thêm/chuẩn hóa cột vat_percent, thanh_tien, ten_sp cho bảng nhat_ky_xuat_kho
    $chkColXK = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'vat_percent'");
    if ($chkColXK->rowCount() == 0) {
        $chkOldCol = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'pt_thue_vat'");
        if ($chkOldCol->rowCount() > 0) {
            $pdo->exec("ALTER TABLE nhat_ky_xuat_kho CHANGE COLUMN pt_thue_vat vat_percent DECIMAL(5,2) DEFAULT 0");
        } else {
            $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN vat_percent DECIMAL(5,2) DEFAULT 0 AFTER tien_thue_vat");
        }
    }

    $chkColXK2 = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'thanh_tien'");
    if ($chkColXK2->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN thanh_tien DECIMAL(15,2) DEFAULT 0 AFTER don_gia");
    }

    // Bổ sung kiểm tra & thêm cột ten_sp cho bảng nhat_ky_xuat_kho
    $chkColXK3 = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'ten_sp'");
    if ($chkColXK3->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN ten_sp VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER ma_sp");
    }

    // 3. Kiểm tra & thêm cột vat_percent cho bảng so_nhat_ky_ngan_hang
    $chkColNKNH = $pdo->query("SHOW COLUMNS FROM so_nhat_ky_ngan_hang LIKE 'vat_percent'");
    if ($chkColNKNH->rowCount() == 0) {
        $pdo->exec("ALTER TABLE so_nhat_ky_ngan_hang ADD COLUMN vat_percent DECIMAL(5,2) DEFAULT 0 AFTER tien_thue_vat");
    }
} catch (Exception $ex) {
    // Bỏ qua nếu có lỗi cấu trúc đã tồn tại
}

// Hàm chuẩn hóa số từ Excel
function cleanNumber($val) {
    if ($val === null || $val === '') return 0.0;
    if (is_numeric($val)) return (float)$val;
    $val = str_replace([' ', ','], '', trim((string)$val));
    return (float)$val;
}

// Hàm chuẩn hóa Key Khách hàng phục vụ matching chính xác
function cleanCustomerKey($name) {
    $name = mb_strtoupper(trim((string)$name), 'UTF-8');
    $name = preg_replace('/\s*\(\d+\s*\)$/', '', $name);
    return preg_replace('/\s+/', ' ', $name);
}

// HÀM CHUẨN HÓA NGÀY THÁNG - ƯU TIÊN ĐỊNH DẠNG VIỆT NAM (dd/mm/yyyy)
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

// Hàm bóc tách Quy cách đóng gói
function parseQuyCach($text) {
    $text = trim($text);
    $pattern = '/\((?:QC|Quy cách):\s*(.*?)\)/ui';
    if (preg_match($pattern, $text, $matches)) {
        return 'QC: ' . trim($matches[1]);
    }
    return '';
}

// HÀM BÓC TÁCH DIỄN GIẢI THU TIỀN ĐA NĂNG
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

// --- [ENDPOINT 1]: XỬ LÝ XÓA SẠCH DỮ LIỆU CỦ (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_clean_data'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
        $pdo->exec("TRUNCATE TABLE nhat_ky_xuat_kho;");
        $pdo->exec("TRUNCATE TABLE so_chi_tiet_cong_no;");
        $pdo->exec("TRUNCATE TABLE so_nhat_ky_ngan_hang_chi_tiet;");
        $pdo->exec("TRUNCATE TABLE so_nhat_ky_ngan_hang;");
        $pdo->exec("TRUNCATE TABLE so_du_cong_no;");
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");

        echo json_encode(['status' => 'success', 'msg' => 'Đã xóa sạch dữ liệu cũ ở tất cả các sổ thành công!'], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- [ENDPOINT 2]: XỬ LÝ UPLOAD VÀ NẠP DỮ LIỆU EXCEL (POST) ---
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

        if (empty($_FILES['file_ban_hang']['tmp_name']) || empty($_FILES['file_cong_no']['tmp_name'])) {
            throw new Exception("Vui lòng chọn đầy đủ cả 2 file Excel!");
        }

        $pdo->beginTransaction();
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

        // ==========================================
        // 1. ĐỌC FILE SO_CHI_TIET_BAN_HANG...XLSX
        // ==========================================
        $spreadsheetBH = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['file_ban_hang']['tmp_name']);
        $sheetBH = $spreadsheetBH->getActiveSheet()->toArray();

        $sqlXK = "INSERT INTO nhat_ky_xuat_kho 
            (ma_phieu, ngay_xuat, khach_hang, so_hoa_don, ma_sp, ten_sp, ma_lo, khoi_luong_kg, don_gia, thanh_tien, tien_thue_vat, vat_percent, tong_tien_co_vat, trang_thai, ghi_chu, nguoi_lap)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 'System_Import')";
        $stmtXK = $pdo->prepare($sqlXK);

        $mapHeaderBH = [];
        $countBietXuat = 0;

        for ($i = 2; $i < count($sheetBH); $i++) {
            $row = $sheetBH[$i];
            $soChungTu = trim($row[2] ?? '');
            if (empty($soChungTu) || strpos($soChungTu, 'BH') !== 0) continue;

            $ngayHachToan = parseExcelDate($row[0] ?? '');
            $ngayHoaDon   = parseExcelDate($row[3] ?? '');
            $soHoaDon     = trim($row[4] ?? '');
            $tenKhach     = trim($row[5] ?? '');
            $dienGiai     = trim($row[6] ?? '');
            $maHang       = trim($row[7] ?? '');
            $tenHang      = trim($row[8] ?? '');
            
            // Xử lý mã lô: Không tự tạo, nếu trống thì để NULL
            $maLoInput    = trim($row[9] ?? '');
            $maLo         = ($maLoInput !== '') ? $maLoInput : NULL;
            
            $soLuong      = cleanNumber($row[10] ?? 0);
            $donGia       = cleanNumber($row[11] ?? 0);
            
            $doanhSo      = cleanNumber($row[14] ?? 0);
            if ($doanhSo == 0 && $soLuong > 0 && $donGia > 0) {
                $doanhSo = round($soLuong * $donGia, 2);
            }
            $thanhTien = $doanhSo; // Thành tiền chưa thuế
            
            $tienVat       = cleanNumber($row[18] ?? 0);
            $tongThanhToan = cleanNumber($row[19] ?? ($thanhTien + $tienVat));

            $vatPercent = 0.0;
            if ($thanhTien > 0 && $tienVat > 0) {
                $vatPercent = round(($tienVat / $thanhTien) * 100, 2);
            }

            if (empty($maHang)) $maHang = $tenHang;
            $quyCach = parseQuyCach($tenHang);

            $stmtXK->execute([
                $soChungTu, $ngayHachToan, $tenKhach, $soHoaDon, $maHang, $tenHang, $maLo,
                $soLuong, $donGia, $thanhTien, $tienVat, $vatPercent, $tongThanhToan, $quyCach . ' | ' . $dienGiai
            ]);
            $countBietXuat++;

            if (!isset($mapHeaderBH[$soChungTu])) {
                $mapHeaderBH[$soChungTu] = [
                    'ngay_hach_toan'  => $ngayHachToan,
                    'ngay_hoa_don'    => $ngayHoaDon,
                    'khach_hang'      => $tenKhach,
                    'so_hoa_don'      => $soHoaDon,
                    'tong_doanh_so'   => 0,
                    'tong_tien_vat'   => 0,
                    'tong_thanh_toan' => 0,
                    'vat_percent'     => $vatPercent,
                    'items'           => []
                ];
            }
            $mapHeaderBH[$soChungTu]['tong_doanh_so']   += $thanhTien;
            $mapHeaderBH[$soChungTu]['tong_tien_vat']   += $tienVat;
            $mapHeaderBH[$soChungTu]['tong_thanh_toan'] += $tongThanhToan;
            $mapHeaderBH[$soChungTu]['items'][] = [
                'ma_hang'     => $maHang,
                'ten_hang'    => $tenHang,
                'so_luong'    => $soLuong,
                'doanh_so'    => $thanhTien,
                'vat_percent' => $vatPercent
            ];
        }

        // ==========================================
        // 2. PREPARE CÁC BẢNG CÔNG NỢ VÀ NGÂN HÀNG
        // ==========================================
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

        // ==========================================
        // 3. ĐỌC VÀ GOM NHÓM FILE CHI_TIET_CONG_NO
        // ==========================================
        $spreadsheetCN = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['file_cong_no']['tmp_name']);
        $sheetCN = $spreadsheetCN->getActiveSheet()->toArray();

        $currentCustomer = '';
        $groupedVouchers = [];

        foreach ($sheetCN as $row) {
            $col0 = trim($row[0] ?? '');
            if (strpos($col0, 'Tên khách hàng :') !== false) {
                $parts = explode(':', $col0);
                if (isset($parts[1])) {
                    $currentCustomer = trim(preg_replace('/\s*\(\d+\s*\)$/', '', $parts[1]));
                }
                continue;
            }

            $tenKhach = trim($row[1] ?? '');
            if (empty($tenKhach)) {
                $tenKhach = $currentCustomer;
            } else {
                $currentCustomer = $tenKhach;
            }

            $soChungTu = trim($row[4] ?? '');
            if (empty($soChungTu) || $soChungTu === 'Số chứng từ') continue;

            if (!isset($groupedVouchers[$soChungTu])) {
                $groupedVouchers[$soChungTu] = [
                    'so_chung_tu'    => $soChungTu,
                    'ten_khach'      => $tenKhach,
                    'ngay_hach_toan' => parseExcelDate($row[2] ?? ''),
                    'ngay_chung_tu'  => parseExcelDate($row[3] ?? ''),
                    'so_hoa_don'     => trim($row[5] ?? ''),
                    'dien_giai'      => trim($row[6] ?? ''),
                    'tk_doi_ung'     => trim($row[8] ?? ''),
                    'rows'           => []
                ];
            }
            $groupedVouchers[$soChungTu]['rows'][] = [
                'dien_giai'  => trim($row[6] ?? ''),
                'tk_doi_ung' => trim($row[8] ?? ''),
                'ps_no'      => cleanNumber($row[11] ?? 0),
                'ps_co'      => cleanNumber($row[12] ?? 0)
            ];
        }

        // ==========================================
        // 4. HẠCH TOÁN CHI TIẾT & CẤN TRỪ THU TIỀN
        // ==========================================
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

            // A. PHÁT SINH NỢ (GHI NHẬN BÁN HÀNG)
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
                    if ($hInfo && !empty($hInfo['items'])) {
                        foreach ($hInfo['items'] as $item) {
                            $stmtNKNH_CT->execute([$nk_id, "Xuất bán " . $item['ten_hang'], $item['ma_hang'], '131', '5111', $item['doanh_so'], 'Doanh thu bán hàng', NULL]);
                        }
                    } else {
                        $stmtNKNH_CT->execute([$nk_id, $dienGiai, '', '131', '5111', $doanhSo, 'Doanh thu bán hàng', NULL]);
                    }
                    if ($tienVat > 0) {
                        $stmtNKNH_CT->execute([$nk_id, "Thuế GTGT đầu ra - " . $soChungTu, '', '131', '33311', $tienVat, 'Thuế GTGT đầu ra', NULL]);
                    }
                }
            }

            // B. PHÁT SINH CÓ (THU TIỀN CÔNG NỢ / GIẢM TRỪ)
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

                    if ($parseTT['loai_thu'] === 'THEO_HOA_DON' && (!empty($parseTT['list_bh']) || !empty($parseTT['list_hd']))) {
                        if (!empty($customerInvoices[$custKey])) {
                            foreach ($customerInvoices[$custKey] as &$inv) {
                                if ($remMoney <= 0) break;
                                
                                $isMatch = false;
                                if (!empty($parseTT['list_bh'])) {
                                    foreach ($parseTT['list_bh'] as $tbh) {
                                        if (strpos($inv['so_chung_tu'], $tbh) !== false) { $isMatch = true; break; }
                                    }
                                }
                                if (!$isMatch && !empty($parseTT['list_hd'])) {
                                    foreach ($parseTT['list_hd'] as $thd) {
                                        if (strpos($inv['so_hoa_don'], $thd) !== false) { $isMatch = true; break; }
                                    }
                                }

                                if ($isMatch && $inv['du_no'] > 0) {
                                    $deduct = min($remMoney, $inv['du_no']);
                                    $inv['du_no'] -= $deduct;
                                    $remMoney    -= $deduct;

                                    $stmtNKNH_CT->execute([
                                        $nk_id, $dienGiai, '', $tkNganHang, '131', $deduct, 
                                        'Thu tiền theo hóa đơn/chứng từ cụ thể', $inv['so_chung_tu']
                                    ]);
                                }
                            }
                            unset($inv);
                        }
                    } 
                    elseif ($parseTT['loai_thu'] === 'THEO_NGAY_BAN' && !empty($parseTT['list_ngay'])) {
                        if (!empty($customerInvoices[$custKey])) {
                            foreach ($customerInvoices[$custKey] as &$inv) {
                                if ($remMoney <= 0) break;
                                if (in_array($inv['ngay_ct'], $parseTT['list_ngay']) && $inv['du_no'] > 0) {
                                    $deduct = min($remMoney, $inv['du_no']);
                                    $inv['du_no'] -= $deduct;
                                    $remMoney    -= $deduct;

                                    $stmtNKNH_CT->execute([
                                        $nk_id, 
                                        "Thu tiền đơn ngày " . date('d/m/Y', strtotime($inv['ngay_ct'])) . " (" . $dienGiai . ")", 
                                        '', $tkNganHang, '131', $deduct, 
                                        'Thu tiền theo ngày xuất hàng', 
                                        $inv['so_chung_tu']
                                    ]);
                                }
                            }
                            unset($inv);
                        }
                    }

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

        // ==========================================
        // 5. TỔNG HỢP DƯ NỢ VÀO BẢNG so_du_cong_no
        // ==========================================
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
            'msg' => "Nạp dữ liệu & Cấn trừ FIFO thành công 100%!\n- Xuất kho chi tiết: {$countBietXuat} dòng\n- Chứng từ sổ công nợ 131: {$countCongNo} chứng từ\n- Phiếu thu tiền cấn trừ: {$countThuTien} phiếu"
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
    <title>AMIBOND | Trạm Nạp Dữ Liệu Bán Hàng & Công Nợ</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <style>
        body { background: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .card-import { border: 1px solid #cbd5e1; border-radius: 12px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.03); }
        .header-import { background: linear-gradient(135deg, #0284c7, #2563eb); color: white; padding: 20px 25px; border-radius: 12px 12px 0 0; }
        .drop-zone { border: 2px dashed #0284c7; background: #f0f9ff; border-radius: 10px; padding: 25px; text-align: center; cursor: pointer; transition: all 0.2s; }
        .drop-zone:hover { background: #e0f2fe; border-color: #0369a1; }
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
                    <h4 class="fw-bold text-white mb-1"><i class="bi bi-cloud-arrow-up-fill me-2"></i>TRẠM NẠP DỮ LIỆU BÁN HÀNG CHI TIẾT & SỔ CÔNG NỢ</h4>
                    <small class="opacity-75">Tự động nhận diện Hóa đơn & Cấn trừ FIFO chuẩn xác 100%</small>
                </div>
                <span class="badge bg-white text-primary fw-bold px-3 py-2">ERP AMIBOND 2026</span>
            </div>

            <form id="formImportExcel" class="p-4 p-md-5" enctype="multipart/form-data">
                <input type="hidden" name="action_import" value="1">

                <div class="row g-4">
                    <div class="col-md-6">
                        <label class="misa-label text-primary">1. File Sổ Chi Tiết Bán Hàng (SO_CHI_TIET_BAN_HANG...xlsx)</label>
                        <div class="drop-zone" onclick="document.getElementById('file_ban_hang').click()">
                            <i class="bi bi-file-earmark-excel-fill text-success display-5 mb-2 d-block"></i>
                            <div class="fw-bold text-dark" id="txt_file_1">Click chọn SO_CHI_TIET_BAN_HANG...xlsx</div>
                            <small class="text-muted">Chứa Mã & Tên sản phẩm, Số lượng KG, Đơn giá, Thành tiền & % VAT</small>
                            <input type="file" name="file_ban_hang" id="file_ban_hang" class="d-none" accept=".xlsx, .xls" onchange="updateFileName(this, 'txt_file_1')">
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="misa-label text-primary">2. File Chi Tiết Công Nợ (CHI_TIET_CONG_NO...xlsx)</label>
                        <div class="drop-zone" onclick="document.getElementById('file_cong_no').click()">
                            <i class="bi bi-file-earmark-spreadsheet-fill text-primary display-5 mb-2 d-block"></i>
                            <div class="fw-bold text-dark" id="txt_file_2">Click chọn CHI_TIET_CONG_NO_PHAI_THU...xlsx</div>
                            <small class="text-muted">Chứa Phát sinh Nợ/Có, Sổ chi tiết 131, Phiếu thu tiền</small>
                            <input type="file" name="file_cong_no" id="file_cong_no" class="d-none" accept=".xlsx, .xls" onchange="updateFileName(this, 'txt_file_2')">
                        </div>
                    </div>
                </div>

                <div class="alert alert-info border-0 mt-4 mb-0 d-flex align-items-center gap-3">
                    <i class="bi bi-info-circle-fill fs-3 text-primary flex-shrink-0"></i>
                    <div class="small">
                        <strong>Quy trình cấn trừ & chuyển giao công nợ MISA:</strong><br>
                        • <strong>Mã & Tên sản phẩm</strong>: Tự động bổ sung và ghi nhận đầy đủ <code>ma_sp</code> và <code>ten_sp</code> cho nhật ký xuất kho.<br>
                        • <strong>Thành tiền & % Thuế GTGT</strong>: Tự động ghi nhận chính xác Doanh số bán (chưa thuế) và tính % thuế GTGT (cột <code>vat_percent</code>) cho từng dòng xuất kho.<br>
                        • <strong>Thu theo Hóa đơn / Ngày bán</strong>: Tự động nhận diện chuỗi Hóa đơn hoặc Ngày xuất hàng (dd/mm/yyyy) để gạch nợ chuẩn xác vào chứng từ gốc.<br>
                        • <strong>Thu Tổng Công Nợ</strong>: Tự động phân bổ dòng tiền cấn trừ vào các chứng từ nợ cũ trước, mới sau (FIFO).<br>
                        • <strong>Liên thông Pop-up</strong>: Lưu trường <code>so_chung_tu_goc</code> giúp bấm Pop-up tra cứu lịch sử thu tiền hiển thị chính xác.
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4">
                    <button type="button" onclick="cleanOldData()" class="btn btn-outline-danger fw-bold px-4 py-2 rounded-3">
                        <i class="bi bi-trash3-fill me-1"></i> XÓA SẠCH DỮ LIỆU CỦ
                    </button>
                    <button type="button" onclick="submitImport()" class="btn btn-primary px-5 py-3 rounded-3 fw-bold shadow-sm" style="background: linear-gradient(135deg, #0284c7, #2563eb); border: none;">
                        <i class="bi bi-rocket-takeoff-fill me-2"></i> TIẾN HÀNH NẠP DỮ LIỆU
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

    function cleanOldData() {
        Swal.fire({
            title: 'XÁC NHẬN XÓA SẠCH DỮ LIỆU CỦ?',
            text: "Hành động này sẽ xóa làm sạch toàn bộ dữ liệu cũ ở các bảng công nợ và sổ nhật ký!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Xóa ngay',
            cancelButtonText: 'Hủy'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({ title: 'Đang xóa dữ liệu...', allowOutsideClick: false, didOpen: () => { Swal.showLoading(); } });
                let formData = new FormData();
                formData.append('action_clean_data', '1');
                fetch('', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => { Swal.fire(data.status === 'success' ? 'Thành công!' : 'Lỗi', data.msg, data.status); })
                .catch(err => { Swal.fire('Lỗi', 'Không thể kết nối máy chủ!', 'error'); });
            }
        });
    }

    function submitImport() {
        const file1 = document.getElementById('file_ban_hang').files[0];
        const file2 = document.getElementById('file_cong_no').files[0];
        if (!file1 || !file2) {
            Swal.fire('Cảnh báo', 'Vui lòng chọn đầy đủ cả 2 file Excel!', 'warning');
            return;
        }

        Swal.fire({
            title: 'Tiến hành nạp dữ liệu?',
            text: "Xác nhận nạp dữ liệu với logic Tên sản phẩm, Thành tiền, % Thuế, cấn trừ FIFO & Ngày bán hàng chuẩn xác.",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#0284c7',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Đồng ý nạp',
            cancelButtonText: 'Hủy'
        }).then((res) => {
            if (res.isConfirmed) {
                Swal.fire({ title: 'Đang nạp dữ liệu...', allowOutsideClick: false, didOpen: () => { Swal.showLoading(); } });
                const formData = new FormData(document.getElementById('formImportExcel'));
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