<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Đăng Ký Nguyên Liệu Hệ Thống (V3.2 - Phân Luồng Danh Mục Gốc)
 * Tối ưu: Bổ sung cấu hình thuộc tính nghiệp vụ (Sản xuất, Thương mại, Kép) để kích hoạt liên thông tự động
 */
require 'config.php'; 

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Lấy thông tin người dùng từ Session
$user_fullname = $_SESSION['fullname'] ?? 'Quản trị viên';
$user_role = $_SESSION['role'] ?? '';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Thêm Nguyên Liệu - AMIBOND</title>
    <?php include 'head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .card-form { border: none; border-radius: 12px; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; }
        .form-label { font-size: 12px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px; }
        .form-control-misa { border: 1px solid #cbd5e1; border-radius: 6px; padding: 11px 14px; transition: 0.2s; font-size: 14px; }
        .form-control-misa:focus { border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.1); outline: none; }
        .select-nature { font-weight: 600; }
        .nature-sx { color: #0369a1; background-color: #f0f9ff; }
        .nature-kep { color: #b45309; background-color: #fffbeb; }
        .nature-tm { color: #166534; background-color: #f0fdf4; }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="container-fluid" style="max-width: 850px;">
        <div class="mb-4">
            <a href="material_management.php" class="text-decoration-none small fw-bold text-secondary">
                <i class="bi bi-arrow-left"></i> QUAY LẠI DANH SÁCH
            </a>
            <h3 class="fw-bold mt-2 text-dark">📦 Đăng Ký Vật Tư & Phân Phối Cấu Hình Kho</h3>
        </div>

        <div class="card card-form">
            <div class="card-body p-4 p-md-5">
                <form action="process.php" method="POST" id="formAddMaterial">
                    <div class="row g-4">
                        
                        <div class="col-md-6">
                            <label class="form-label text-primary"><i class="bi bi-tags-fill me-1"></i> Tính Chất Nghiệp Vụ Kho (*)</label>
                            <select name="danh_muc_nl" id="danh_muc_nl" class="form-select form-control-misa select-nature border-primary" onchange="updateSelectColor(this)" required>
                                <option value="" class="text-secondary">-- Chọn loại hình điều tiết vật tư --</option>
                                <option value="SX_THUAN" class="nature-sx">🏭 PHỤC VỤ SẢN XUẤT THUẦN (Chỉ nằm ở kho thô)</option>
                                <option value="SX_THUONG_MAI" class="nature-kep">🔄 ĐỊNH MỨC KÉP (Vừa Sản Xuất + Vừa Thương Mại Gương Soi)</option>
                                <option value="THUONG_MAI_THUAN" class="nature-tm">🛒 HÀNG THƯƠNG MẠI THUẦN (Xuất dịch chuyển dứt điểm)</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Mã Nguyên Liệu / Hóa Chất (*)</label>
                            <input type="text" name="ma_nl" class="form-control form-control-misa fw-bold font-monospace" placeholder="Ví dụ: PVA-1788" required style="text-transform: uppercase;">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Thuộc Mã Nhóm</label>
                            <input type="text" name="ma_nhom" class="form-control form-control-misa" placeholder="Ví dụ: NHOM-NHUA" style="text-transform: uppercase;">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Diễn giải tên nhóm vật tư</label>
                            <input type="text" name="ghi_chu_nhom" class="form-control form-control-misa" placeholder="Ví dụ: Nhựa polyvinyl alcohol gốc nước">
                        </div>
                        
                        <div class="col-12">
                            <label class="form-label">Tên Nguyên Liệu (Hạch toán kế toán / Trên hóa đơn) (*)</label>
                            <input type="text" name="ten_nl" class="form-control form-control-misa fw-semibold" placeholder="Ví dụ: Nhựa PVA 1788 - Dạng bột bao 25kg" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Tên Sản Xuất (Tên gọi kỹ thuật / Gọi tên tại xưởng)</label>
                            <input type="text" name="ten_nl_sx" class="form-control form-control-misa" placeholder="Ví dụ: Nhựa nấu keo PVA 1788">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label text-danger">Giá Nhập Cơ Sở (VNĐ / kg)</label>
                            <input type="number" name="gia_nl" class="form-control form-control-misa border-danger text-danger fw-bold fs-5" placeholder="0" min="0">
                        </div>
                        
                        <div class="col-md-4">
                            <label class="form-label">Ngày Khóa Áp Dụng Giá</label>
                            <input type="date" name="ngay_ap_dung" class="form-control form-control-misa fw-medium" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Đơn Vị Tính Mặc Định</label>
                            <input type="text" name="don_vi_tinh" class="form-control form-control-misa text-center font-monospace fw-bold" value="kg" required>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Thông Số Kỹ Thuật & Hướng Dẫn Lưu Kho</label>
                            <textarea name="mo_ta" class="form-control form-control-misa" rows="4" placeholder="Nhập chỉ số pH tiêu chuẩn, độ nhớt thực tế, hạn sử dụng, hoặc cảnh báo an toàn hóa chất hóa học..."></textarea>
                        </div>

                        <div class="col-12 mt-4">
                            <button type="submit" name="add_new_material" class="btn btn-primary btn-lg w-100 fw-bold rounded-3 py-3 shadow-sm text-uppercase">
                                <i class="bi bi-cloud-arrow-up-fill me-2"></i> Xác nhận thêm nguyên liệu
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    // Hàm thay đổi màu nền ô Select động theo phong cách ERP để thủ kho tránh chọn nhầm luồng hàng
    function updateSelectColor(selectElement) {
        const value = selectElement.value;
        selectElement.classList.remove('border-primary', 'text-primary', 'nature-sx', 'nature-kep', 'nature-tm');
        
        if (value === 'SX_THUAN') {
            selectElement.classList.add('nature-sx');
        } else if (value === 'SX_THUONG_MAI') {
            selectElement.classList.add('nature-kep');
        } else if (value === 'THUONG_MAI_THUAN') {
            selectElement.classList.add('nature-tm');
        } else {
            selectElement.classList.add('border-primary', 'text-primary');
        }
    }
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>