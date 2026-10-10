<?php
/**
 * AMIBOND ERP - TRẠM NẠP DỮ LIỆU SỔ CHI TIẾT BÁN HÀNG TỪ EXCEL
 * File: import_ban_hang.php
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

$current_page = basename(__FILE__);

// Kiểm tra & bổ sung cấu trúc bảng nhat_ky_xuat_kho nếu thiếu
try {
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

    $chkColXK3 = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_kho LIKE 'ten_sp'");
    if ($chkColXK3->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_kho ADD COLUMN ten_sp VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER ma_sp");
    }
} catch (Exception $ex) {}

function cleanNumber($val) {
    if ($val === null || $val === '') return 0.0;
    if (is_numeric($val)) return (float)$val;
    $val = str_replace([' ', ','], '', trim((string)$val));
    return (float)$val;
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

function parseQuyCach($text) {
    $text = trim($text);
    $pattern = '/\((?:QC|Quy cách):\s*(.*?)\)/ui';
    if (preg_match($pattern, $text, $matches)) {
        return 'QC: ' . trim($matches[1]);
    }
    return '';
}

// ENDPOINT: XÓA SẠCH DỮ LIỆU BÁN HÀNG CŨ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_clean'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
        $pdo->exec("TRUNCATE TABLE nhat_ky_xuat_kho;");
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
        echo json_encode(['status' => 'success', 'msg' => 'Đã xóa sạch dữ liệu bảng Sổ chi tiết bán hàng thành công!'], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ENDPOINT: UPLOAD VÀ NẠP FILE BÁN HÀNG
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

        if (empty($_FILES['file_ban_hang']['tmp_name'])) {
            throw new Exception("Vui lòng chọn file Sổ chi tiết bán hàng!");
        }

        $pdo->beginTransaction();

        $spreadsheetBH = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['file_ban_hang']['tmp_name']);
        $sheetBH = $spreadsheetBH->getActiveSheet()->toArray();

        $sqlXK = "INSERT INTO nhat_ky_xuat_kho 
            (ma_phieu, ngay_xuat, khach_hang, so_hoa_don, ma_sp, ten_sp, ma_lo, khoi_luong_kg, don_gia, thanh_tien, tien_thue_vat, vat_percent, tong_tien_co_vat, trang_thai, ghi_chu, nguoi_lap)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 'System_Import')";
        $stmtXK = $pdo->prepare($sqlXK);

        $countBietXuat = 0;

        for ($i = 2; $i < count($sheetBH); $i++) {
            $row = $sheetBH[$i];
            $soChungTu = trim($row[2] ?? '');
            if (empty($soChungTu) || strpos($soChungTu, 'BH') !== 0) continue;

            $ngayHachToan = parseExcelDate($row[0] ?? '');
            $soHoaDon     = trim($row[4] ?? '');
            $tenKhach     = trim($row[5] ?? '');
            $dienGiai     = trim($row[6] ?? '');
            $maHang       = trim($row[7] ?? '');
            $tenHang      = trim($row[8] ?? '');
            
            $maLoInput    = trim($row[9] ?? '');
            $maLo         = ($maLoInput !== '') ? $maLoInput : NULL;
            
            $soLuong      = cleanNumber($row[10] ?? 0);
            $donGia       = cleanNumber($row[11] ?? 0);
            
            $doanhSo      = cleanNumber($row[14] ?? 0);
            if ($doanhSo == 0 && $soLuong > 0 && $donGia > 0) {
                $doanhSo = round($soLuong * $donGia, 2);
            }
            $thanhTien = $doanhSo;
            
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
        }

        $pdo->commit();

        echo json_encode([
            'status' => 'success', 
            'msg' => "Nạp Sổ Chi Tiết Bán Hàng thành công!\n- Đã ghi nhận: {$countBietXuat} dòng xuất kho."
        ], JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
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
    <title>AMIBOND | Nạp Sổ Chi Tiết Bán Hàng</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .card-import { border: 1px solid #cbd5e1; border-radius: 12px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.03); }
        .header-import { background: linear-gradient(135deg, #0284c7, #2563eb); color: white; padding: 20px 25px; border-radius: 12px 12px 0 0; }
        .drop-zone { border: 2px dashed #0284c7; background: #f0f9ff; border-radius: 10px; padding: 35px; text-align: center; cursor: pointer; transition: all 0.2s; }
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
                    <h4 class="fw-bold text-white mb-1"><i class="bi bi-file-earmark-excel-fill me-2"></i>TRẠM NẠP SỔ CHI TIẾT BÁN HÀNG</h4>
                    <small class="opacity-75">Nạp dữ liệu sản lượng, doanh thu và thuế GTGT đầu ra vào hệ thống</small>
                </div>
                <span class="badge bg-white text-primary fw-bold px-3 py-2">ERP AMIBOND</span>
            </div>

            <form id="formImportBanHang" class="p-4 p-md-5" enctype="multipart/form-data">
                <input type="hidden" name="action_import" value="1">

                <div class="mb-4">
                    <label class="misa-label text-primary">Chọn File Sổ Chi Tiết Bán Hàng (.xlsx, .xls)</label>
                    <div class="drop-zone" onclick="document.getElementById('file_ban_hang').click()">
                        <i class="bi bi-cloud-arrow-up-fill text-success display-4 mb-2 d-block"></i>
                        <div class="fw-bold text-dark fs-5" id="txt_file_1">Click để chọn file SO_CHI_TIET_BAN_HANG...xlsx</div>
                        <small class="text-muted">Chứa Mã & Tên sản phẩm, Số lượng KG, Đơn giá, Thành tiền & % VAT</small>
                        <input type="file" name="file_ban_hang" id="file_ban_hang" class="d-none" accept=".xlsx, .xls" onchange="updateFileName(this, 'txt_file_1')">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4">
                    <button type="button" onclick="cleanData()" class="btn btn-outline-danger fw-bold px-4 py-2 rounded-3">
                        <i class="bi bi-trash3-fill me-1"></i> XÓA BẢNG BÁN HÀNG CŨ
                    </button>
                    <button type="button" onclick="submitImport()" class="btn btn-primary px-5 py-3 rounded-3 fw-bold shadow-sm" style="background: linear-gradient(135deg, #0284c7, #2563eb); border: none;">
                        <i class="bi bi-rocket-takeoff-fill me-2"></i> NẠP DỮ LIỆU BÁN HÀNG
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
            title: 'XÁC NHẬN XÓA DỮ LIỆU BÁN HÀNG?',
            text: "Thao tác này sẽ làm sạch toàn bộ bảng Nhật ký xuất kho hiện tại!",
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
        const file = document.getElementById('file_ban_hang').files[0];
        if (!file) {
            Swal.fire('Cảnh báo', 'Vui lòng chọn file Sổ chi tiết bán hàng!', 'warning');
            return;
        }

        Swal.fire({
            title: 'Xác nhận nạp bán hàng?',
            text: "Hệ thống sẽ tiến hành phân tích và ghi nhận toàn bộ chứng từ bán hàng.",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#0284c7',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Đồng ý nạp',
            cancelButtonText: 'Hủy'
        }).then((res) => {
            if (res.isConfirmed) {
                Swal.fire({ title: 'Đang nạp file bán hàng...', allowOutsideClick: false, didOpen: () => { Swal.showLoading(); } });
                const formData = new FormData(document.getElementById('formImportBanHang'));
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