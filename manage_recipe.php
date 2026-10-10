<?php
require 'config.php'; // File này đã có session_start() và ob_start() như chúng ta đã sửa

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Lấy thông tin người dùng từ Session
$user_fullname = $_SESSION['fullname'] ?? 'Quản trị viên';
$user_role = $_SESSION['role'] ?? '';


// Lấy danh sách sản phẩm để chọn
$sql = "SELECT d.ma_sp, d.ten_sp, MAX(c.phien_ban) as phien_ban_moi
        FROM danh_muc_san_pham_moi d
        LEFT JOIN cong_thuc_san_pham c ON d.ma_sp = c.ma_sp
        GROUP BY d.ma_sp, d.ten_sp
        ORDER BY d.ma_sp ASC";
$products = $pdo->query($sql)->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Quản Lý Công Thức - AMIBOND ERP</title>
    <?php include 'head_assets.php'; ?>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        /* Dashboard Components */
        .stat-card { border: none; border-radius: 15px; transition: 0.3s; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .stat-card:hover { transform: translateY(-5px); }
        .icon-box { width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; }
        
        .activity-item { border-left: 2px solid #dee2e6; padding-left: 20px; position: relative; margin-bottom: 20px; }
        .activity-item::before { content: ""; position: absolute; left: -7px; top: 0; width: 12px; height: 12px; border-radius: 50%; background: var(--ami-blue); }

        /* Modal Custom */
        .modal-content { border-radius: 20px; border: none; }
        .btn-primary { background-color: var(--ami-blue); border: none; }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="container" style="max-width: 800px;">
        <div class="text-center mb-5">
            <h2 class="fw-bold text-dark">Quản Lý & Chỉnh Sửa Công Thức</h2>
            <p class="text-muted">Chọn sản phẩm bạn muốn thiết lập hoặc cập nhật công thức</p>
        </div>

        <div class="card card-selection p-5 bg-white">
            <form action="recipe_detail.php" method="GET">
                <div class="mb-4">
                    <label class="form-label fw-bold text-muted small text-uppercase">Tìm kiếm sản phẩm</label>
                    <select name="ma_sp" id="product_select" class="form-select" required>
                        <option value="">-- Gõ mã hoặc tên sản phẩm --</option>
                        <?php foreach($products as $p): ?>
                            <option value="<?= htmlspecialchars($p['ma_sp']) ?>">
                                <?= $p['ma_sp'] ?> - <?= htmlspecialchars($p['ten_sp']) ?> 
                                (Bản gần nhất: v<?= $p['phien_ban_moi'] ?? 'Chưa có' ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="d-grid gap-3">
                    <button type="submit" class="btn btn-primary btn-lg fw-bold rounded-pill py-3">
                        <i class="bi bi-pencil-square me-2"></i> CHUYỂN ĐẾN TRANG CÔNG THỨC
                    </button>
                    <a href="#" data-bs-toggle="modal" data-bs-target="#modalAddProduct" class="btn btn-outline-secondary btn-sm border-0 fw-bold">
                        Sản phẩm chưa có trong danh sách? Thêm mới ngay
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
$(document).ready(function() {
    $('#product_select').select2({
        placeholder: '-- Tìm theo mã hoặc tên sản phẩm --',
        width: '100%'
    });
});
</script>
<?php include 'modal_add_product.php'; ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>