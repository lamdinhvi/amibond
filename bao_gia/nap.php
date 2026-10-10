<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: nap.php (nap_cong_no_excel.php)
 * PHÂN HỆ: Quản Lý Công Nợ - Nạp File Excel & Đồng Bộ 4 Bảng CSDL AMIBOND (V8.0 - Fix Column Name Balance Table)
 */

if (file_exists('../config.php')) {
    require '../config.php';
} elseif (file_exists('config.php')) {
    require 'config.php';
}

if (session_status() === PHP_SESSION_NONE) session_start();

set_time_limit(300);
ini_set('memory_limit', '512M');

$result = null;

// ----------------------------------------------------------------------
// 0. KHỞI TẠO & TỰ ĐỘNG NÂNG CẤP BỔ SUNG CỘT CSDL NẾU CHƯA CÓ
// ----------------------------------------------------------------------
try {
    // 1. Thêm tk_doi_ung cho so_chi_tiet_cong_no nếu thiếu
    $check_col = $pdo->query("SHOW COLUMNS FROM so_chi_tiet_cong_no LIKE 'tk_doi_ung'")->fetch();
    if (!$check_col) {
        $pdo->exec("ALTER TABLE so_chi_tiet_cong_no ADD COLUMN tk_doi_ung VARCHAR(20) NULL AFTER tk_cong_no");
    }

    // 2. Thêm tk_cong_no cho so_du_cong_no nếu thiếu
    $check_col2 = $pdo->query("SHOW COLUMNS FROM so_du_cong_no LIKE 'tk_cong_no'")->fetch();
    if (!$check_col2) {
        $pdo->exec("ALTER TABLE so_du_cong_no ADD COLUMN tk_cong_no VARCHAR(20) DEFAULT '131' AFTER loai_doi_tuong");
    }

    // 3. Thêm ma_doi_tuong cho so_nhat_ky_ngan_hang_chi_tiet nếu thiếu
    $check_col3 = $pdo->query("SHOW COLUMNS FROM so_nhat_ky_ngan_hang_chi_tiet LIKE 'ma_doi_tuong'")->fetch();
    if (!$check_col3) {
        $pdo->exec("ALTER TABLE so_nhat_ky_ngan_hang_chi_tiet ADD COLUMN ma_doi_tuong VARCHAR(50) NULL AFTER so_tien");
    }
} catch (Exception $e) {
    // Bỏ qua nếu cột đã tồn tại hoặc không có quyền ALTER
}

// ----------------------------------------------------------------------
// HÀM TRỢ GIÚP: TÌM MÃ KH SẴN CÓ HOẶC TỰ TẠO MỚI NẾU CHƯA TỒN TẠI
// ----------------------------------------------------------------------
function getMaKhachHang($pdo, $ten_kh) {
    static $kh_cache = [];

    $ten_kh_clean = trim($ten_kh);
    if (empty($ten_kh_clean)) return 'KH_MAC_DINH';

    if (isset($kh_cache[$ten_kh_clean])) {
        return $kh_cache[$ten_kh_clean];
    }

    // 1. Kiểm tra xem Tên KH đã tồn tại trong CSDL chưa
    $stmt = $pdo->prepare("SELECT ma_kh FROM danh_muc_khach_hang WHERE TRIM(LOWER(ten_khach_hang)) = TRIM(LOWER(?)) LIMIT 1");
    $stmt->execute([$ten_kh_clean]);
    $found_ma_kh = $stmt->fetchColumn();

    if ($found_ma_kh) {
        $kh_cache[$ten_kh_clean] = $found_ma_kh;
        return $found_ma_kh;
    }

    // 2. Nếu CHƯA CÓ -> Tự sinh Mã KH chuẩn dạng KH0001, KH0002...
    $stmt_count = $pdo->query("SELECT COUNT(*) FROM danh_muc_khach_hang");
    $next_id = (int)$stmt_count->fetchColumn() + 1;
    $new_ma_kh = 'KH' . str_pad($next_id, 4, '0', STR_PAD_LEFT);

    // 3. Cập nhật Khách hàng mới vào danh mục
    $stmt_ins = $pdo->prepare("INSERT INTO danh_muc_khach_hang (ma_kh, ten_khach_hang, is_khach_hang) VALUES (?, ?, 1)");
    $stmt_ins->execute([$new_ma_kh, $ten_kh_clean]);

    $kh_cache[$ten_kh_clean] = $new_ma_kh;
    return $new_ma_kh;
}

// ----------------------------------------------------------------------
// HÀM TRỢ GIÚP: CHUẨN HÓA NGÀY THÁNG TỪ EXCEL SANG YYYY-MM-DD
// ----------------------------------------------------------------------
function formatExcelDate($raw_date) {
    if (empty($raw_date)) return date('Y-m-d');
    $raw_date = trim((string)$raw_date);
    
    // Nếu là dạng số Excel Serial Date Number
    if (is_numeric($raw_date) && (float)$raw_date > 30000) {
        $unix_time = ($raw_date - 25569) * 86400;
        return date('Y-m-d', $unix_time);
    }

    // Định dạng d/m/Y hoặc d-m-Y
    if (preg_match('/^\d{1,2}[\/\-]\d{1,2}[\/\-]\d{4}$/', $raw_date)) {
        $parts = preg_split('/[\/\-]/', $raw_date);
        return sprintf('%04d-%02d-%02d', $parts[2], $parts[1], $parts[0]);
    }

    // Định dạng Y-m-d
    $date_obj = date_create($raw_date);
    return $date_obj ? $date_obj->format('Y-m-d') : date('Y-m-d');
}

// ----------------------------------------------------------------------
// 1. XỬ LÝ BACKEND: KHI NGƯỜI DÙNG SUBMIT UPLOAD FILE EXCEL
// ----------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['excel_file'])) {
    
    $autoload_path = file_exists(__DIR__ . '/vendor/autoload.php') 
        ? __DIR__ . '/vendor/autoload.php' 
        : (file_exists(__DIR__ . '/../vendor/autoload.php') ? __DIR__ . '/../vendor/autoload.php' : '');

    if (!empty($autoload_path) && file_exists($autoload_path)) {
        require_once $autoload_path;
    } else {
        $result = [
            'status' => 'error',
            'message' => 'Chưa tìm thấy thư viện PhpSpreadsheet (Thiếu vendor/autoload.php). Vui lòng chạy lệnh <b>composer require phpoffice/phpspreadsheet</b> trên Server!'
        ];
    }

    if (!$result) {
        try {
            $file = $_FILES['excel_file'];
            
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("Lỗi khi tải file lên máy chủ (Mã lỗi: " . $file['error'] . ")");
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['xlsx', 'xls'])) {
                throw new Exception("Chỉ hỗ trợ file Excel định dạng .xlsx hoặc .xls!");
            }

            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file['tmp_name']);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, true);

            $pdo->beginTransaction();

            // A. Dọn dẹp dữ liệu cũ phân hệ KH
            $pdo->exec("DELETE FROM so_chi_tiet_cong_no WHERE loai_doi_tuong = 'KH'");
            $pdo->exec("DELETE FROM so_du_cong_no WHERE loai_doi_tuong = 'KH'");
            
            // Xóa dữ liệu ngân hàng cũ an toàn với khóa ngoại
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
            $pdo->exec("DELETE FROM so_nhat_ky_ngan_hang_chi_tiet WHERE tk_co = '131'");
            $pdo->exec("DELETE FROM so_nhat_ky_ngan_hang WHERE loai_chung_tu = 'THU_TIEN'");
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

            // B. Chuẩn bị các câu lệnh SQL Prepare
            $stmt_ct_cn = $pdo->prepare("INSERT INTO so_chi_tiet_cong_no 
                (ngay_hach_toan, ngay_chung_tu, so_chung_tu, so_hoa_don, ma_doi_tuong, ten_doi_tuong, dien_giai, tk_cong_no, tk_doi_ung, ps_no, ps_co, loai_doi_tuong, trang_thai) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'KH', 1)");

            $stmt_find_bank_master = $pdo->prepare("SELECT id FROM so_nhat_ky_ngan_hang WHERE so_chung_tu = ? AND loai_chung_tu = 'THU_TIEN' LIMIT 1");
            $stmt_update_bank_sum = $pdo->prepare("UPDATE so_nhat_ky_ngan_hang SET tong_tien = tong_tien + ? WHERE id = ?");

            $stmt_bank_master = $pdo->prepare("INSERT INTO so_nhat_ky_ngan_hang 
                (ngay_hach_toan, ngay_chung_tu, so_chung_tu, tk_ngan_hang, loai_chung_tu, ma_kh, ten_doi_tuong, ly_do_thu_chi, tong_tien, trang_thai) 
                VALUES (?, ?, ?, ?, 'THU_TIEN', ?, ?, ?, ?, 1)");

            $stmt_bank_detail = $pdo->prepare("INSERT INTO so_nhat_ky_ngan_hang_chi_tiet 
                (chung_tu_id, dien_giai, tk_no, tk_co, so_tien, ma_doi_tuong) 
                VALUES (?, ?, ?, '131', ?, ?)");

            $count_cong_no = 0;
            $count_ngan_hang = 0;
            $current_customer = '';

            // C. Duyệt từng dòng dữ liệu Excel
            foreach ($rows as $index => $row) {
                if ($index <= 3) continue; // Bỏ qua 3 dòng tiêu đề đầu

                $col_A       = trim($row['A'] ?? '');
                $col_B       = trim($row['B'] ?? '');
                $ngay_ht_raw = trim($row['C'] ?? '');
                $ngay_ct_raw = trim($row['D'] ?? '');
                $so_ct       = trim($row['E'] ?? '');
                $so_hd       = trim($row['F'] ?? '');
                $dien_giai   = trim($row['G'] ?? '');
                $tk_cn       = trim($row['H'] ?? '131');
                $tk_du       = trim($row['I'] ?? '');
                $ps_no       = (float)str_replace(',', '', $row['L'] ?? 0);
                $ps_co       = (float)str_replace(',', '', $row['M'] ?? 0);

                // Bắt tên khách hàng dòng tiêu đề nhóm (vd: "Tên khách hàng : ANH ĐỨC QUÂN (7 )")
                if (strpos($col_A, 'Tên khách hàng :') !== false) {
                    $current_customer = trim(str_replace('Tên khách hàng :', '', $col_A));
                    $current_customer = preg_replace('/\s*\(\d+\s*\)$/', '', $current_customer); // Xóa (7) ở cuối
                    continue;
                }

                // Xử lý dòng chứng từ chi tiết
                if (!empty($col_B) || !empty($so_ct) || !empty($dien_giai)) {
                    $ten_kh = !empty($col_B) ? $col_B : $current_customer;
                    if (empty($ten_kh)) continue;

                    // 🟢 TÌM MÃ KHÁCH HÀNG THỰC TẾ TRONG DATA
                    $ma_kh = getMaKhachHang($pdo, $ten_kh);

                    // Chuẩn hóa định dạng ngày
                    $ngay_ht = formatExcelDate($ngay_ht_raw);
                    $ngay_ct = formatExcelDate($ngay_ct_raw);

                    if (empty($so_ct)) {
                        $so_ct = (strpos($dien_giai, 'Số dư đầu kỳ') !== false) ? 'SODU_2026' : 'PS_KHONG_SO';
                    }

                    // 1. Chèn vào sổ chi tiết công nợ
                    $stmt_ct_cn->execute([$ngay_ht, $ngay_ct, $so_ct, $so_hd, $ma_kh, $ten_kh, $dien_giai, $tk_cn, $tk_du, $ps_no, $ps_co]);
                    $count_cong_no++;

                    // 2. Chèn vào Sổ nhật ký thu tiền / Ngân hàng / Tiền mặt nếu có phát sinh CÓ
                    if ($ps_co > 0) {
                        $tk_thu = (!empty($tk_du) && in_array($tk_du, ['1111', '1121'])) ? $tk_du : '1121';

                        // Kiểm tra xem so_chung_tu đã tồn tại ở bảng Master chưa
                        $stmt_find_bank_master->execute([$so_ct]);
                        $existing_master_id = $stmt_find_bank_master->fetchColumn();

                        if ($existing_master_id) {
                            // Đã có Master -> Cập nhật cộng dồn tong_tien
                            $stmt_update_bank_sum->execute([$ps_co, $existing_master_id]);
                            $chung_tu_id = $existing_master_id;
                        } else {
                            // Chưa có Master -> Insert mới
                            $stmt_bank_master->execute([$ngay_ht, $ngay_ct, $so_ct, $tk_thu, $ma_kh, $ten_kh, $dien_giai, $ps_co]);
                            $chung_tu_id = $pdo->lastInsertId();
                            $count_ngan_hang++;
                        }

                        // Insert Chi tiết
                        $stmt_bank_detail->execute([$chung_tu_id, $dien_giai, $tk_thu, $ps_co, $ma_kh]);
                    }
                }
            }

            // D. Đồng bộ số dư sang bảng `so_du_cong_no` (Sửa chuẩn 100% cột so_du_dau_ky theo CSDL)
            $sql_sync_bal = "
                INSERT INTO so_du_cong_no 
                (ma_doi_tuong, ten_doi_tuong, loai_doi_tuong, tk_cong_no, so_du_dau_ky, tong_phat_sinh_no, tong_phat_sinh_co)
                SELECT 
                    ma_doi_tuong, 
                    ten_doi_tuong,
                    'KH' AS loai_doi_tuong,
                    '131' AS tk_cong_no,
                    SUM(CASE WHEN dien_giai LIKE '%Số dư đầu kỳ%' THEN (ps_no - ps_co) ELSE 0 END) AS so_du_dau_ky,
                    SUM(CASE WHEN dien_giai NOT LIKE '%Số dư đầu kỳ%' THEN ps_no ELSE 0 END) AS tong_phat_sinh_no,
                    SUM(CASE WHEN dien_giai NOT LIKE '%Số dư đầu kỳ%' THEN ps_co ELSE 0 END) AS tong_phat_sinh_co
                FROM so_chi_tiet_cong_no 
                WHERE loai_doi_tuong = 'KH'
                GROUP BY ma_doi_tuong, ten_doi_tuong";
            $pdo->exec($sql_sync_bal);

            $pdo->commit();

            $result = [
                'status' => 'success',
                'count_cong_no' => $count_cong_no,
                'count_ngan_hang' => $count_ngan_hang
            ];

        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $result = [
                'status' => 'error',
                'message' => $e->getMessage()
            ];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AMIBOND | Nạp File Excel Công Nợ Khách Hàng</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { background-color: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .upload-card { max-width: 680px; margin: 50px auto; border-radius: 16px; border: none; box-shadow: 0 10px 25px -5px rgba(0,0,0,0.05); }
        .drop-zone { border: 2px dashed #3b82f6; border-radius: 12px; background: #eff6ff; padding: 40px 20px; text-align: center; transition: all 0.3s ease; cursor: pointer; }
        .drop-zone:hover, .drop-zone.dragover { background: #dbeafe; border-color: #2563eb; transform: scale(1.01); }
        .drop-zone-icon { font-size: 48px; color: #3b82f6; }
        .file-info-box { display: none; background: #f1f5f9; border-radius: 8px; padding: 12px 16px; margin-top: 15px; }
    </style>
</head>
<body>

<div class="container">
    <div class="card upload-card p-4 bg-white">
        
        <?php if ($result && $result['status'] === 'success'): ?>
            <div class="text-center py-3">
                <div class="display-3 text-success mb-2"><i class="bi bi-check-circle-fill"></i></div>
                <h4 class="fw-bold text-dark">ĐỒNG BỘ DỮ LIỆU THÀNH CÔNG!</h4>
                <p class="text-muted small">Dữ liệu từ tập tin Excel đã được phân rã và nạp hoàn tất vào 4 bảng CSDL AMIBOND.</p>

                <div class="list-group my-4 text-start">
                    <div class="list-group-item d-flex justify-content-between align-items-center py-3">
                        <div>
                            <h6 class="mb-0 fw-bold"><i class="bi bi-journal-text me-2 text-primary"></i>Sổ Chi Tiết Công Nợ (`so_chi_tiet_cong_no`)</h6>
                            <small class="text-muted">Ghi nhận toàn bộ phát sinh Nợ/Có công nợ phải thu KH</small>
                        </div>
                        <span class="badge bg-primary rounded-pill fs-6 px-3"><?= number_format($result['count_cong_no']) ?> dòng</span>
                    </div>

                    <div class="list-group-item d-flex justify-content-between align-items-center py-3">
                        <div>
                            <h6 class="mb-0 fw-bold"><i class="bi bi-bank me-2 text-info"></i>Sổ Nhật Ký Thu Tiền / Ngân Hàng</h6>
                            <small class="text-muted">Bóc tách chứng từ phiếu thu tiền mặt (1111) & báo có (1121)</small>
                        </div>
                        <span class="badge bg-info text-dark rounded-pill fs-6 px-3"><?= number_format($result['count_ngan_hang']) ?> chứng từ</span>
                    </div>
                </div>

                <a href="nap.php" class="btn btn-outline-secondary rounded-pill px-4 me-2"><i class="bi bi-arrow-repeat me-1"></i> Nạp file khác</a>
                <a href="../danh_sach_no.php" class="btn btn-primary rounded-pill px-4 fw-bold"><i class="bi bi-table me-1"></i> Đến Trang Thu Tiền KH</a>
            </div>

        <?php else: ?>
            <div class="text-center mb-4">
                <div class="badge bg-primary-subtle text-primary fw-bold px-3 py-2 rounded-pill mb-2 fs-6">
                    <i class="bi bi-file-earmark-excel-fill me-1"></i> PHÂN HỆ KẾ TOÁN & KHO
                </div>
                <h4 class="fw-bold text-dark mb-1">NẠP FILE CÔNG NỢ KHÁCH HÀNG</h4>
                <p class="text-muted small mb-0">Tải lên file Excel Chi Tiết Công Nợ Phải Thu để đồng bộ CSDL hệ thống AMIBOND</p>
            </div>

            <?php if ($result && $result['status'] === 'error'): ?>
                <div class="alert alert-danger d-flex align-items-center gap-2 mb-4">
                    <i class="bi bi-exclamation-triangle-fill fs-4"></i>
                    <div><b>Lỗi đồng bộ:</b> <?= $result['message'] ?></div>
                </div>
            <?php endif; ?>

            <form action="" method="POST" enctype="multipart/form-data" id="uploadForm">
                <div class="drop-zone" id="dropZone" onclick="document.getElementById('fileInput').click()">
                    <div class="drop-zone-icon mb-2"><i class="bi bi-cloud-arrow-up-fill"></i></div>
                    <h6 class="fw-bold text-dark mb-1">Nhấp để chọn file hoặc kéo thả file vào đây</h6>
                    <p class="text-muted small mb-0">Hỗ trợ định dạng tập tin chuẩn Excel: <code>.xlsx</code>, <code>.xls</code></p>
                    <input type="file" id="fileInput" name="excel_file" accept=".xlsx, .xls" style="display: none;" onchange="handleFileSelect(this.files)">
                </div>

                <div class="file-info-box align-items-center justify-content-between" id="fileInfoBox">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-file-earmark-spreadsheet-fill text-success fs-4"></i>
                        <div>
                            <div class="fw-bold text-dark small" id="fileName">tentep.xlsx</div>
                            <small class="text-muted" id="fileSize">0 KB</small>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger rounded-circle border-0" onclick="removeSelectedFile(event)"><i class="bi bi-x-lg"></i></button>
                </div>

                <div class="alert alert-info mt-3 py-2 px-3 small d-flex align-items-center gap-2 border-0 bg-info-subtle text-info-emphasis rounded-3">
                    <i class="bi bi-info-circle-fill fs-5"></i>
                    <div>Dữ liệu sẽ được tự động phân rã và nạp đồng bộ vào <b>4 bảng CSDL</b> (`so_chi_tiet_cong_no`, `so_du_cong_no`, `so_nhat_ky_ngan_hang` Master & Detail).</div>
                </div>

                <div class="mt-4 text-center">
                    <button type="submit" id="btnSubmit" class="btn btn-primary fw-bold rounded-pill px-5 py-2.5 shadow" disabled>
                        <i class="bi bi-database-fill-add me-1.5"></i> BẮT ĐẦU ĐỒNG BỘ DỮ LIỆU
                    </button>
                </div>
            </form>
        <?php endif; ?>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    const dropZone = document.getElementById('dropZone');
    const fileInput = document.getElementById('fileInput');
    const fileInfoBox = document.getElementById('fileInfoBox');
    const btnSubmit = document.getElementById('btnSubmit');

    if (dropZone) {
        ['dragenter', 'dragover'].forEach(eventName => {
            dropZone.addEventListener(eventName, (e) => {
                e.preventDefault(); e.stopPropagation();
                dropZone.classList.add('dragover');
            }, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, (e) => {
                e.preventDefault(); e.stopPropagation();
                dropZone.classList.remove('dragover');
            }, false);
        });

        dropZone.addEventListener('drop', (e) => {
            const dt = e.dataTransfer;
            const files = dt.files;
            fileInput.files = files;
            handleFileSelect(files);
        });
    }

    function handleFileSelect(files) {
        if (files.length > 0) {
            const file = files[0];
            const ext = file.name.split('.').pop().toLowerCase();
            
            if (!['xlsx', 'xls'].includes(ext)) {
                Swal.fire('Định dạng không đúng', 'Vui lòng chỉ chọn tập tin Excel (.xlsx hoặc .xls)!', 'warning');
                removeSelectedFile();
                return;
            }

            document.getElementById('fileName').innerText = file.name;
            document.getElementById('fileSize').innerText = (file.size / 1024).toFixed(1) + ' KB';
            fileInfoBox.style.display = 'flex';
            btnSubmit.disabled = false;
        }
    }

    function removeSelectedFile(e) {
        if(e) e.stopPropagation();
        fileInput.value = '';
        fileInfoBox.style.display = 'none';
        btnSubmit.disabled = true;
    }

    const uploadForm = document.getElementById('uploadForm');
    if (uploadForm) {
        uploadForm.addEventListener('submit', function(e) {
            if (!fileInput.files.length) {
                e.preventDefault();
                Swal.fire('Thông báo', 'Vui lòng chọn file Excel trước khi bấm nạp!', 'info');
                return;
            }

            Swal.fire({
                title: 'Đang xử lý phân rã dữ liệu...',
                text: 'Hệ thống đang nạp và tính toán lại số dư công nợ. Vui lòng không đóng trình duyệt!',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading(); }
            });
        });
    }
</script>
</body>
</html>