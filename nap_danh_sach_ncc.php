<?php
/**
 * AMIBOND ERP - Công cụ Import Danh sách Nhà Cung Cấp từ File CSV / Excel
 */
require_once 'config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$message = '';
$status_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_excel'])) {
    $file = $_FILES['file_excel'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $message = "Lỗi khi tải file lên máy chủ!";
        $status_type = "danger";
    } else {
        $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if ($file_ext !== 'csv') {
            $message = "Vui lòng chuyển file Excel sang định dạng .CSV (UTF-8) trước khi tải lên!";
            $status_type = "warning";
        } else {
            $handle = fopen($file['tmp_name'], "r");
            
            // Đọc dòng đầu tiên (Header) để bỏ qua tiêu đề
            fgetcsv($handle, 10000, ",");

            $imported_count = 0;
            $updated_count  = 0;

            try {
                $pdo->beginTransaction();

                $sql = "INSERT INTO danh_muc_khach_hang 
                        (ma_kh, ten_khach_hang, dia_chi_dkkd, ma_so_thue, so_dien_thoai, is_nha_cung_cap, is_khach_hang, loai_kh) 
                        VALUES (?, ?, ?, ?, ?, 1, 0, 'CHINH_THUC')
                        ON DUPLICATE KEY UPDATE 
                            ten_khach_hang  = VALUES(ten_khach_hang),
                            dia_chi_dkkd    = VALUES(dia_chi_dkkd),
                            ma_so_thue      = VALUES(ma_so_thue),
                            so_dien_thoai   = VALUES(so_dien_thoai),
                            is_nha_cung_cap = 1";

                $stmt = $pdo->prepare($sql);

                while (($data = fgetcsv($handle, 10000, ",")) !== FALSE) {
                    // Cột trong file Excel/CSV:
                    // $data[0]: Mã nhà cung cấp
                    // $data[1]: Tên nhà cung cấp
                    // $data[2]: Địa chỉ
                    // $data[4]: Mã số thuế
                    // $data[5]: Điện thoại / Người liên hệ

                    $ma_kh    = trim($data[0] ?? '');
                    $ten_kh   = trim($data[1] ?? '');
                    $dia_chi  = trim($data[2] ?? '');
                    $mst      = trim($data[4] ?? '');
                    $phone    = trim($data[5] ?? '');

                    if (!empty($ma_kh) && !empty($ten_kh)) {
                        $stmt->execute([
                            $ma_kh,
                            $ten_kh,
                            empty($dia_chi) ? NULL : $dia_chi,
                            empty($mst) ? NULL : $mst,
                            empty($phone) ? NULL : $phone
                        ]);
                        $imported_count++;
                    }
                }

                fclose($handle);
                $pdo->commit();

                $message = "Đã xử lý nạp thành công {$imported_count} Nhà cung cấp vào hệ thống!";
                $status_type = "success";

            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $message = "Lỗi ghi CSDL: " . $e->getMessage();
                $status_type = "danger";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Import Danh sách Nhà Cung Cấp - AMIBOND ERP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f8fafc; font-family: 'Segoe UI', Tahoma, sans-serif; font-size: 14px; }
        .card-import { max-width: 650px; margin: 50px auto; border-radius: 10px; border: 1px solid #cbd5e1; box-shadow: 0 10px 25px rgba(0,0,0,0.05); }
        .card-header { background: #1e293b; color: white; border-top-left-radius: 9px !important; border-top-right-radius: 9px !important; }
    </style>
</head>
<body>

<div class="container py-4">
    <div class="card card-import">
        <div class="card-header p-3">
            <h5 class="mb-0 fw-bold"><i class="fa-solid fa-file-import me-2"></i> IMPORT DANH SÁCH NHÀ CUNG CẤP</h5>
        </div>
        <div class="card-body p-4">

            <?php if (!empty($message)): ?>
                <div class="alert alert-<?= $status_type ?> alert-dismissible fade show" role="alert">
                    <?= $message ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="alert alert-info border-info mb-4" style="font-size: 13px;">
                <h6 class="fw-bold"><i class="fa-solid fa-circle-info me-1"></i> Hướng dẫn lưu File từ Excel:</h6>
                1. Mở file Excel danh sách Nhà Cung Cấp.<br>
                2. Bấm <b>File</b> &rarr; <b>Save As</b>.<br>
                3. Chọn định dạng: <b>CSV UTF-8 (Comma delimited) (*.csv)</b>.<br>
                4. Tải file vừa lưu lên đây và bấm <b>Nạp Dữ Liệu</b>.
            </div>

            <form method="POST" enctype="multipart/form-data">
                <div class="mb-3">
                    <label class="form-label fw-bold">Chọn File CSV Danh sách NCC:</label>
                    <input type="file" name="file_excel" class="form-control" accept=".csv" required>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4">
                    <a href="danh_sach_ncc.php" class="btn btn-outline-secondary btn-sm">
                        <i class="fa-solid fa-arrow-left me-1"></i> Quay lại
                    </a>
                    <button type="submit" class="btn btn-success fw-bold px-4">
                        <i class="fa-solid fa-upload me-1"></i> NẠP DỮ LIỆU CSDL
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>