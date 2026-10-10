<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Kế Toán Quản Trị - Form Xuất Báo Cáo Biến Động Giá Vốn Thành Phẩm (V3.2.1 - Tự động hóa Chi phí)
 * Tối ưu: Loại bỏ hoàn toàn cấu hình nhập tay. Hệ thống tự động bốc dữ liệu chi phí cố định và % cạnh tranh từ cơ sở dữ liệu.
 */
require '../../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Mặc định chọn mốc đối chiếu lùi lại 1 tháng trước
$default_past_date = date('Y-m-d', strtotime('-1 month'));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Báo Cáo Biến Động Giá Vốn Thành Phẩm</title>
    <?php include '../../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .misa-card { border: none; border-radius: 12px; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; }
        .misa-header { background: #0f172a; color: white; padding: 20px 25px; border-radius: 12px 12px 0 0; }
        .misa-label { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 8px; display: block; }
        .input-misa { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; width: 100%; font-size: 14px; }
        .btn-excel { background-color: #15803d; color: white; font-weight: bold; border: none; padding: 12px 25px; border-radius: 6px; transition: 0.2s; }
        .btn-excel:hover { background-color: #166534; color: white; }
    </style>
</head>
<body>

<?php include '../../sidebar.php'; ?>

<div class="main-content">
    <div class="mb-4">
        <h4 class="fw-bold text-dark text-uppercase mb-1">📊 HỆ THỐNG PHÂN TÍCH BIẾN ĐỘNG GIÁ VỐN SẢN PHẨM</h4>
        <small class="text-muted fw-semibold">Đối chiếu biên độ giá thành phẩm dựa trên biến động giá nguyên liệu lũy tiến AMIBOND</small>
    </div>

    <div class="misa-card col-lg-6 mx-auto">
        <div class="misa-header">
            <h5 class="mb-0 fw-bold"><i class="bi bi-graph-up-arrow me-2 text-warning"></i>Cấu hình kỳ đối chiếu giá thành</h5>
        </div>
        <form action="export_compare_bom_price.php" method="POST" class="p-4">
            
            <div class="mb-4">
                <label class="misa-label text-primary"><i class="bi bi-calendar-event me-1"></i> Bước 1: Chọn ngày mốc trong quá khứ để so sánh</label>
                <input type="date" name="ngay_doi_chieu" class="form-control input-misa fw-bold border-primary text-primary" value="<?= $default_past_date ?>" max="<?= date('Y-m-d', strtotime('-1 day')) ?>" required>
                <div class="form-text text-muted mt-2 small">
                    <i class="bi bi-info-circle me-1"></i> Hệ thống sẽ tự động bốc mức giá nguyên liệu chốt cuối ngày này để đối chiếu với Giá Thành Tổng Đã Chốt hiện tại.
                </div>
            </div>

            <div class="mb-2">
                <label class="misa-label text-secondary"><i class="bi bi-patch-check me-1"></i> Bước 2: Cơ chế hạch toán liên thông dữ liệu phẳng</label>
                <div class="p-3 bg-light rounded-3 small text-secondary">
                    • Tự động quét toàn bộ danh mục tại bảng <b>danh_muc_san_pham_moi</b>.<br>
                    • Tự động truy vấn <b>Chi phí cố định</b> và <b>% Cạnh tranh</b> tương ứng của từng mã hàng từ bảng <b>quan_ly_gia_thanh</b>.<br>
                    • Áp dụng công thức chuẩn: <code>Giá vốn NL + Chi phí cố định + (Chi phí cạnh tranh % * Giá vốn NL)</code> cho mốc quá khứ.<br>
                    • Trực tiếp so sánh với <b>Giá Thành Tổng Đã Chốt</b> hôm nay và format màu sắc cảnh báo lên Excel.
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                <button type="submit" class="btn btn-excel d-inline-flex align-items-center shadow">
                    <i class="bi bi-file-earmark-excel me-2"></i> XUẤT FILE ĐỐI CHIẾU GIÁ VỐN
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>