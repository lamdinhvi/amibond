<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Kế Toán Quản Trị - Báo Cáo So Sánh Biến Động Giá Vật Tư
 */
require '../../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// Mặc định ngày đối chiếu quá khứ là đầu tháng trước hoặc cách đây 1 tháng
$default_past_date = date('Y-m-d', strtotime('-1 month'));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Báo Cáo Biến Động Giá</title>
    <?php include '../../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .misa-card { border: none; border-radius: 12px; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; }
        .misa-header { background: #1e293b; color: white; padding: 20px 25px; border-radius: 12px 12px 0 0; }
        .misa-label { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 8px; display: block; }
        .input-misa { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; width: 100%; font-size: 14px; }
        .btn-excel { background-color: #166534; color: white; font-weight: bold; border: none; padding: 12px 25px; border-radius: 6px; transition: 0.2s; }
        .btn-excel:hover { background-color: #14532d; color: white; }
    </style>
</head>
<body>

<?php include '../../sidebar.php'; ?>

<div class="main-content">
    <div class="mb-4">
        <h4 class="fw-bold text-dark text-uppercase mb-1">📊 HỆ THỐNG XUẤT BÁO CÁO GIÁ VẬT TƯ CHÊNH LỆCH</h4>
        <small class="text-muted fw-semibold">Đối chiếu biên độ giá hiện tại và quá khứ lũy tiến theo danh mục thô AMIBOND</small>
    </div>

    <div class="misa-card col-lg-6 mx-auto">
        <div class="misa-header">
            <h5 class="mb-0 fw-bold"><i class="bi bi-file-earmark-excel me-2 text-warning"></i>Cấu hình tham số xuất file Excel</h5>
        </div>
        <form action="export_compare_price.php" method="POST" class="p-4">
            <div class="mb-4">
                <label class="misa-label text-primary"><i class="bi bi-calendar-range me-1"></i> Bước 1: Chọn ngày trong quá khứ để đối chiếu</label>
                <input type="date" name="ngay_doi_chieu" class="form-control input-misa fw-bold border-primary text-primary" value="<?= $default_past_date ?>" max="<?= date('Y-m-d', strtotime('-1 day')) ?>" required>
                <div class="form-text text-muted mt-2 small">
                    <i class="bi bi-info-circle me-1"></i> Hệ thống sẽ bốc mức giá chốt cuối cùng của ngày này để so sánh với giá hiện hành hôm nay.
                </div>
            </div>

            <div class="mb-2">
                <label class="misa-label text-secondary"><i class="bi bi-shield-check me-1"></i> Bước 2: Xác nhận xuất dữ liệu phẳng</label>
                <div class="p-3 bg-light rounded-3 small text-secondary">
                    • Tự động quét toàn bộ danh mục tại bảng <b>nguyen_lieu</b>.<br>
                    • Tự động tính tỷ lệ chênh lệch VNĐ và % tăng/giảm.<br>
                    • Định dạng sẵn màu sắc hiển thị trực quan khi mở trên Microsoft Excel.
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                <button type="submit" class="btn btn-excel d-inline-flex align-items-center shadow">
                    <i class="bi bi-download me-2"></i> XUẤT FILE EXCEL BIẾN ĐỘNG
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>