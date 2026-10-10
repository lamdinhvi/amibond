<?php
/**
 * AMIBOND ERP - TRẠM NẠP DỮ LIỆU MUA HÀNG TỪ 2 FILE EXCEL (LIÊN THÔNG DANH MỤC NCC)
 * File: import_excel_mua_hang_to_database.php
 * Cập nhật: Tra cứu bảng danh mục khách hàng/NCC điều kiện is_nha_cung_cap = 1 để lấy ma_kh làm ma_ncc.
 */

require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename(__FILE__);

// Tự động kiểm tra và bổ sung cấu trúc bảng & các cột mới nếu thiếu
try {
    $pdo->exec("ALTER TABLE nhat_ky_mua_hang_ncc_chi_tiet ADD COLUMN IF NOT EXISTS chiet_khau DECIMAL(15,2) DEFAULT 0.00");
    $pdo->exec("ALTER TABLE nhat_ky_mua_hang_ncc_chi_tiet ADD COLUMN IF NOT EXISTS so_luong_tra_lai DECIMAL(10,2) DEFAULT 0.00");
    $pdo->exec("ALTER TABLE nhat_ky_mua_hang_ncc_chi_tiet ADD COLUMN IF NOT EXISTS gia_tri_tra_lai DECIMAL(15,2) DEFAULT 0.00");
} catch (Exception $ex) {
    // Bỏ qua nếu đã tồn tại
}

// Hàm chuẩn hóa số từ Excel
function cleanNumber($val) {
    if ($val === null || $val === '') return 0.0;
    if (is_numeric($val)) return (float)$val;
    $val = str_replace([' ', ','], '', trim((string)$val));
    return (float)$val;
}

// Hàm chuẩn hóa ngày tháng (dd/mm/yyyy hoặc Excel serial)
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

// --- [HÀM HỖ TRỢ]: DÒ TÌM MÃ NCC TỪ BẢNG DANH MỤC KHÁCH HÀNG ---
function getSupplierCodeByName($pdo, $rawNccName) {
    if (empty($rawNccName)) return ['ma_ncc' => 'NCC_KHAC', 'ten_ncc' => 'NCC Khác'];

    // Tách tên sạch và mã gợi ý nếu file Excel có định dạng dạng "Tên (Mã)"
    $cleanName = trim($rawNccName);
    if (preg_match('/^(.*?)\s*\((.*?)\)$/', $rawNccName, $matches)) {
        $cleanName = trim($matches[1]);
    }

    // 1. Tìm chính xác theo tên (ten_khach_hang) với điều kiện is_nha_cung_cap = 1
    $stmt = $pdo->prepare("SELECT ma_kh, ten_khach_hang FROM danh_muc_khach_hang WHERE is_nha_cung_cap = 1 AND (ten_khach_hang = ? OR ten_khach_hang LIKE ?) LIMIT 1");
    $stmt->execute([$cleanName, "%" . $cleanName . "%"]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        return [
            'ma_ncc'  => $row['ma_kh'],
            'ten_ncc' => $row['ten_khach_hang']
        ];
    }

    // 2. Nếu không tìm thấy, trả về mã tạm sinh theo tên gốc
    return [
        'ma_ncc'  => 'NCC_' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $cleanName), 0, 15)),
        'ten_ncc' => $cleanName
    ];
}

// --- [ENDPOINT 1]: XỬ LÝ XÓA SẠCH DỮ LIỆU CŨ (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_clean_data'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
        $pdo->exec("TRUNCATE TABLE nhat_ky_mua_hang_ncc;");
        $pdo->exec("TRUNCATE TABLE nhat_ky_mua_hang_ncc_chi_tiet;");
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");

        echo json_encode(['status' => 'success', 'msg' => 'Đã xóa sạch dữ liệu cũ ở bảng nhật ký mua hàng & chi tiết thành công!'], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- [ENDPOINT 2]: XỬ LÝ UPLOAD VÀ NẠP DỮ LIỆU 2 FILE EXCEL (POST) ---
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

        if (empty($_FILES['file_chi_tiet_mh']['tmp_name']) || empty($_FILES['file_tong_hop_mh']['tmp_name'])) {
            throw new Exception("Vui lòng chọn đầy đủ cả 2 file Excel mua hàng!");
        }

        $pdo->beginTransaction();
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

        // =========================================================================
        // BƯỚC 1: ĐỌC FILE MUA HÀNG HÓA, DỊCH VỤ (Lọc lấy mã bắt đầu bằng "NK")
        // =========================================================================
        $spreadsheetHD = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['file_tong_hop_mh']['tmp_name']);
        $sheetHD = $spreadsheetHD->getActiveSheet()->toArray();

        $mapHeaderInfo = [];
        foreach ($sheetHD as $idx => $row) {
            if ($idx < 2) continue; // Bỏ qua tiêu đề
            $soChungTu = trim($row[2] ?? '');
            if (empty($soChungTu)) continue;

            // CHỈ LỌC LẤY CHỨNG TỪ BẮT ĐẦU BẰNG "NK"
            if (strncasecmp($soChungTu, 'NK', 2) !== 0) continue;

            // Tra cứu mã nhà cung cấp từ bảng danh_muc_khach_hang (is_nha_cung_cap = 1)
            $rawNcc = trim($row[4] ?? '');
            $nccInfo = getSupplierCodeByName($pdo, $rawNcc);

            $mapHeaderInfo[$soChungTu] = [
                'ngay_hach_toan'       => parseExcelDate($row[0] ?? ''),
                'ngay_chung_tu'        => parseExcelDate($row[1] ?? ''),
                'so_hoa_don'           => trim($row[3] ?? ''),
                'ma_ncc'               => $nccInfo['ma_ncc'],
                'ten_ncc'              => $nccInfo['ten_ncc'],
                'dien_giai'            => trim($row[5] ?? "Mua hàng theo chứng từ $soChungTu"),
                'tong_tien_hang'       => cleanNumber($row[6] ?? 0),
                'tien_chiết_khấu'      => cleanNumber($row[7] ?? 0),
                'tien_thue_vat'        => cleanNumber($row[8] ?? 0),
                'tong_tien_thanh_toan' => cleanNumber($row[9] ?? 0)
            ];
        }

        // =========================================================================
        // BƯỚC 2: ĐỌC FILE SỔ CHI TIẾT MUA HÀNG (Chỉ lấy mã bắt đầu bằng "NK")
        // =========================================================================
        $spreadsheetMH = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['file_chi_tiet_mh']['tmp_name']);
        $sheetMH = $spreadsheetMH->getActiveSheet()->toArray();

        $mapVoucherMH = []; 
        foreach ($sheetMH as $idx => $row) {
            if ($idx < 2) continue; // Bỏ qua tiêu đề

            $soChungTu = trim($row[2] ?? ''); // Cột 2: Số chứng từ
            if (empty($soChungTu) || $soChungTu === 'Số chứng từ' || strpos($soChungTu, 'Cộng') !== false) continue;

            // CHỈ LỌC LẤY CHỨNG TỪ BẮT ĐẦU BẰNG "NK"
            if (strncasecmp($soChungTu, 'NK', 2) !== 0) continue;

            $ngayHachToan  = parseExcelDate($row[0] ?? '');
            $ngayChungTu   = parseExcelDate($row[1] ?? '');
            $ngayHoaDon    = parseExcelDate($row[3] ?? '');
            $soHoaDon      = trim($row[4] ?? '');
            $maHang        = trim($row[5] ?? 'NVL_CHUNG');
            $tenHang       = trim($row[6] ?? 'Mua hàng hóa');
            $dvt           = trim($row[7] ?? '');
            $soLuong       = cleanNumber($row[8] ?? 1);
            $donGia        = cleanNumber($row[9] ?? 0);
            $thanhTien     = cleanNumber($row[10] ?? 0);
            $chietKhau     = cleanNumber($row[11] ?? 0);
            $soLuongTra    = cleanNumber($row[12] ?? 0);
            $giaTriTra     = cleanNumber($row[13] ?? 0);

            if ($thanhTien == 0 && $donGia > 0) {
                $thanhTien = $soLuong * $donGia;
            }

            // Đồng bộ thông tin từ bảng Tổng hợp nếu có sẵn
            $infoHD = $mapHeaderInfo[$soChungTu] ?? null;
            $maNcc  = $infoHD ? $infoHD['ma_ncc'] : 'NCC_KHAC';
            $tenNcc = $infoHD ? $infoHD['ten_ncc'] : 'NCC Khác';
            $soHD   = $infoHD && !empty($infoHD['so_hoa_don']) ? $infoHD['so_hoa_don'] : $soHoaDon;
            $ngayHD = $infoHD ? $infoHD['ngay_hach_toan'] : $ngayHachToan;
            $dienGiai = $infoHD ? $infoHD['dien_giai'] : "Mua hàng theo chứng từ $soChungTu";

            $keyPhieu = $soChungTu . '|' . $soHD;
            if (!isset($mapVoucherMH[$keyPhieu])) {
                $mapVoucherMH[$keyPhieu] = [
                    'so_chung_tu'    => $soChungTu,
                    'ngay_hach_toan' => $ngayHachToan,
                    'ngay_chung_tu'  => $ngayChungTu,
                    'ngay_hoa_don'   => $ngayHD,
                    'so_hoa_don'     => $soHD,
                    'dien_giai'      => $dienGiai,
                    'ma_ncc'         => $maNcc,
                    'ten_ncc'        => $tenNcc,
                    'items'          => []
                ];
            }

            $tkNo = (stripos($tenHang, 'Thuế') !== false || $maHang === 'THUE_GTGT') ? '1331' : '152';

            $mapVoucherMH[$keyPhieu]['items'][] = [
                'ma_hang'          => $maHang ?: 'NVL_CHUNG',
                'ten_hang'         => $tenHang ?: 'Mua hàng',
                'dvt'              => $dvt ?: '',
                'so_luong'         => $soLuong,
                'don_gia'          => $donGia,
                'thanh_tien'       => $thanhTien,
                'chiet_khau'       => $chietKhau,
                'so_luong_tra_lai' => $soLuongTra,
                'gia_tri_tra_lai'  => $giaTriTra,
                'vat_percent'      => 10.00,
                'tien_vat'         => 0,
                'tk_no'            => $tkNo,
                'tk_co'            => '331'
            ];
        }

        // =========================================================================
        // BƯỚC 3: INSERT VÀO DATABASE (NHẬT KÝ MUA HÀNG & CHI TIẾT)
        // =========================================================================
        $sqlHeader = "INSERT INTO nhat_ky_mua_hang_ncc 
            (ma_phieu, ma_ncc, ten_ncc, dien_giai, tong_tien_truoc_thue, tien_thue_vat, tong_tien_thanh_toan, so_hoa_don, ngay_hoa_don, ngay_hach_toan, trang_thai, nguoi_lap, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 'System_Import', NOW())";
        $stmtHeader = $pdo->prepare($sqlHeader);

        $sqlDetail = "INSERT INTO nhat_ky_mua_hang_ncc_chi_tiet 
            (phieu_id, ma_phieu, ma_hang_hoa, ten_hang_hoa, dvt, so_luong, don_gia, thanh_tien, chiet_khau, so_luong_tra_lai, gia_tri_tra_lai, vat_percent, tien_thue_vat, tk_no, tk_co)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmtDetail = $pdo->prepare($sqlDetail);

        $countPhieu = 0;
        $countChiTiet = 0;

        foreach ($mapVoucherMH as $hData) {
            $tongTruocThue = 0;
            $tienVatHD = 0;

            $infoHD = $mapHeaderInfo[$hData['so_chung_tu']] ?? null;
            if ($infoHD && $infoHD['tong_tien_hang'] > 0) {
                $tongTruocThue = $infoHD['tong_tien_hang'] - $infoHD['tien_chiết_khấu'];
                $tienVatHD = $infoHD['tien_thue_vat'];
                $tongThanhToan = $infoHD['tong_tien_thanh_toan'];
            } else {
                foreach ($hData['items'] as $it) {
                    if ($it['tk_no'] === '1331') {
                        $tienVatHD += $it['thanh_tien'];
                    } else {
                        $tongTruocThue += ($it['thanh_tien'] - $it['chiet_khau'] - $it['gia_tri_tra_lai']);
                    }
                }
                $tongThanhToan = $tongTruocThue + $tienVatHD;
            }

            $stmtHeader->execute([
                $hData['so_chung_tu'],
                $hData['ma_ncc'],
                $hData['ten_ncc'],
                $hData['dien_giai'],
                round($tongTruocThue, 2),
                round($tienVatHD, 2),
                round($tongThanhToan, 2),
                $hData['so_hoa_don'],
                $hData['ngay_hoa_don'],
                $hData['ngay_hach_toan']
            ]);
            $phieuId = $pdo->lastInsertId();
            $countPhieu++;

            foreach ($hData['items'] as $it) {
                $stmtDetail->execute([
                    $phieuId,
                    $hData['so_chung_tu'],
                    $it['ma_hang'],
                    $it['ten_hang'],
                    $it['dvt'],
                    $it['so_luong'],
                    $it['don_gia'],
                    $it['thanh_tien'],
                    $it['chiet_khau'],
                    $it['so_luong_tra_lai'],
                    $it['gia_tri_tra_lai'],
                    $it['vat_percent'],
                    $it['tien_vat'],
                    $it['tk_no'],
                    $it['tk_co']
                ]);
                $countChiTiet++;
            }
        }

        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
        $pdo->commit();

        echo json_encode([
            'status' => 'success', 
            'msg' => "Nạp dữ liệu 2 file mua hàng (Lọc mã NK & Liên thông NCC) thành công!\n- Sổ mua hàng: {$countPhieu} phiếu\n- Chi tiết mặt hàng: {$countChiTiet} dòng"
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
    <title>AMIBOND | Trạm Nạp Dữ Liệu Mua Hàng (2 File - Lọc NK & Liên Thông NCC)</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    
    <style>
        body { background: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .card-import { border: 1px solid #cbd5e1; border-radius: 12px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.03); }
        .header-import { background: linear-gradient(135deg, #059669, #0284c7); color: white; padding: 20px 25px; border-radius: 12px 12px 0 0; }
        .drop-zone { border: 2px dashed #059669; background: #ecfdf5; border-radius: 10px; padding: 20px; text-align: center; cursor: pointer; transition: all 0.2s; height: 100%; }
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
                    <h4 class="fw-bold text-white mb-1"><i class="bi bi-cart-check-fill me-2"></i>TRẠM NẠP DỮ LIỆU MUA HÀNG (2 FILE - LỌC "NK" & LIÊN THÔNG NCC)</h4>
                    <small class="opacity-75">Tra cứu danh mục khách hàng điều kiện is_nha_cung_cap = 1 để lấy mã NCC chuẩn xác</small>
                </div>
                <span class="badge bg-white text-success fw-bold px-3 py-2">ERP AMIBOND 2026</span>
            </div>

            <form id="formImportMuaHang" class="p-4 p-md-5" enctype="multipart/form-data">
                <input type="hidden" name="action_import" value="1">

                <div class="row g-4 justify-content-center">
                    <!-- File 1: Sổ chi tiết mua hàng -->
                    <div class="col-md-6">
                        <label class="misa-label text-success">1. Sổ Chi Tiết Mua Hàng</label>
                        <div class="drop-zone" onclick="document.getElementById('file_chi_tiet_mh').click()">
                            <i class="bi bi-file-earmark-excel-fill text-success display-6 mb-2 d-block"></i>
                            <div class="fw-bold text-dark small" id="txt_file_ct">Click chọn SO_CHI_TIET_MUA_HANG.xlsx</div>
                            <small class="text-muted d-block mt-1" style="font-size: 11px;">Chi tiết mặt hàng, số lượng, đơn giá, chiết khấu</small>
                            <input type="file" name="file_chi_tiet_mh" id="file_chi_tiet_mh" class="d-none" accept=".xlsx, .xls" onchange="updateFileName(this, 'txt_file_ct')">
                        </div>
                    </div>

                    <!-- File 2: Danh sách mua hàng hóa dịch vụ -->
                    <div class="col-md-6">
                        <label class="misa-label" style="color: #0284c7;">2. Danh Sách Mua Hàng Hóa, Dịch Vụ</label>
                        <div class="drop-zone" onclick="document.getElementById('file_tong_hop_mh').click()" style="border-color: #0284c7; background: #f0f9ff;">
                            <i class="bi bi-file-earmark-spreadsheet-fill text-primary display-6 mb-2 d-block"></i>
                            <div class="fw-bold text-dark small" id="txt_file_th">Click chọn Mua_hang_hoa__dich_vu.xlsx</div>
                            <small class="text-muted d-block mt-1" style="font-size: 11px;">Tên nhà cung cấp, hóa đơn, tổng tiền</small>
                            <input type="file" name="file_tong_hop_mh" id="file_tong_hop_mh" class="d-none" accept=".xlsx, .xls" onchange="updateFileName(this, 'txt_file_th')">
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-5">
                    <button type="button" onclick="cleanOldData()" class="btn btn-outline-danger fw-bold px-4 py-2 rounded-3">
                        <i class="bi bi-trash3-fill me-1"></i> XÓA SẠCH DỮ LIỆU CŨ MUA HÀNG
                    </button>
                    <button type="button" onclick="submitImport()" class="btn btn-success px-5 py-3 rounded-3 fw-bold shadow-sm" style="background: linear-gradient(135deg, #059669, #0284c7); border: none;">
                        <i class="bi bi-cloud-arrow-up-fill me-2"></i> TIẾN HÀNH NẠP DATA (LIÊN THÔNG NCC)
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
            title: 'XÁC NHẬN XÓA SẠCH DỮ LIỆU?',
            text: "Xóa toàn bộ dữ liệu nhật ký mua hàng và chi tiết mặt hàng!",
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
        const file1 = document.getElementById('file_chi_tiet_mh').files[0];
        const file2 = document.getElementById('file_tong_hop_mh').files[0];
        if (!file1 || !file2) {
            Swal.fire('Cảnh báo', 'Vui lòng chọn đầy đủ cả 2 file Excel mua hàng!', 'warning');
            return;
        }

        Swal.fire({
            title: 'Tiến hành nạp dữ liệu mua hàng?',
            text: "Hệ thống sẽ lọc chứng từ NK, liên thông bảng danh_muc_khach_hang với điều kiện is_nha_cung_cap = 1 để lấy mã NCC.",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#059669',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Đồng ý nạp',
            cancelButtonText: 'Hủy'
        }).then((res) => {
            if (res.isConfirmed) {
                Swal.fire({ title: 'Đang nạp dữ liệu...', allowOutsideClick: false, didOpen: () => { Swal.showLoading(); } });
                const formData = new FormData(document.getElementById('formImportMuaHang'));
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