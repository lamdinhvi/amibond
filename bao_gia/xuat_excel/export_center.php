<?php 
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Trung tâm điều hành báo cáo & Xuất Excel dữ liệu phẳng (V3.0.5)
 * Cập nhật: Tích hợp module xuất danh mục thông tin sản phẩm.
 */
require '../../config.php'; 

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
    <title>Trung Tâm Xuất Dữ Liệu - AMIBOND</title>
    <?php include '../../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .export-card { transition: all 0.3s ease; border-radius: 12px; border: none; height: 100%; border: 1px solid #e2e8f0; }
        .export-card:hover { transform: translateY(-4px); box-shadow: 0 10px 20px rgba(0,0,0,0.05); }
        .icon-box { width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; border-radius: 10px; }
        .list-group-item { border: none; padding: 14px 0; border-bottom: 1px solid #f1f5f9; background: transparent; }
        .list-group-item:last-child { border-bottom: none; }
        .btn-download { border-radius: 6px; padding: 6px 14px; transition: 0.2s; min-width: 42px; font-weight: 600; }
        .btn-download:hover { background-color: #166534 !important; color: white !important; border-color: #166534 !important; }
        .section-title { letter-spacing: 0.5px; font-size: 0.85rem; font-weight: 800; }
        .cursor-pointer { cursor: pointer; }
    </style>
</head>
<body>
<?php include '../../sidebar.php'; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-0 text-uppercase">📊 Trung tâm báo cáo & Xuất Excel</h4>
            <small class="text-muted">Hệ thống hạch toán hằng ngày nhà máy AMIBOND v3.0.5</small>
        </div>
        <div class="text-end">
            <span class="badge bg-white text-dark shadow-sm px-3 py-2 border font-monospace">Hôm nay: <?= date('d/m/Y') ?></span>
        </div>
    </div>

    <div class="row g-4">
        <!-- Phân hệ Kinh doanh -->
        <div class="col-md-4">
            <div class="card export-card shadow-sm">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center mb-3">
                        <div class="icon-box bg-primary-subtle text-primary me-3">
                            <i class="bi bi-briefcase-fill fs-4"></i>
                        </div>
                        <h5 class="mb-0 text-primary section-title text-uppercase">Phân hệ Kinh doanh</h5>
                    </div>
                    <ul class="list-group">
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold text-dark fs-6">Bảng giá chi tiết sản phẩm</div>
                                <small class="text-muted">Xuất theo trạng thái sẵn bán</small>
                            </div>
                            <button class="btn btn-sm btn-outline-success btn-download" data-bs-toggle="modal" data-bs-target="#modalExportPriceDetail">
                                <i class="bi bi-funnel-fill"></i>
                            </button>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold text-dark fs-6">Giá & Chi phí theo Khách hàng</div>
                                <small class="text-muted">Đối soát chi phí phụ nhân viên BH</small>
                            </div>
                            <button class="btn btn-sm btn-outline-success btn-download" data-bs-toggle="modal" data-bs-target="#modalFilterNVBH">
                                <i class="bi bi-person-badge"></i>
                            </button>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold text-dark fs-6">Bảng mẫu báo giá khách hàng</div>
                                <small class="text-muted">Xuất barem form chuẩn công ty</small>
                            </div>
                            <button class="btn btn-sm btn-outline-success btn-download" data-bs-toggle="modal" data-bs-target="#modalExportPriceDetail1">
                                <i class="bi bi-file-earmark-spreadsheet"></i>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Phân hệ Sản xuất & Giá vốn -->
        <div class="col-md-4">
            <div class="card export-card shadow-sm">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center mb-3">
                        <div class="icon-box bg-success-subtle text-success me-3">
                            <i class="bi bi-gear-wide-connected fs-4"></i>
                        </div>
                        <h5 class="mb-0 text-success section-title text-uppercase">Sản xuất & Giá vốn</h5>
                    </div>
                    <ul class="list-group">
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold text-dark fs-6">Danh mục thông tin sản phẩm</div>
                                <small class="text-muted">Xuất hồ sơ mã hàng, ứng dụng, kỹ thuật</small>
                            </div>
                            <button class="btn btn-sm btn-outline-success btn-download" data-bs-toggle="modal" data-bs-target="#modalExportSanPham">
                                <i class="bi bi-file-earmark-excel"></i>
                            </button>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold text-dark fs-6">Báo cáo biến động giá thành sản phẩm</div>
                                <small class="text-muted">So sánh chênh lệch giá thành theo ngày</small>
                            </div>
                            <a href="compare_bom_price_report.php" class="btn btn-sm btn-outline-success btn-download d-flex align-items-center justify-content-center">
                                <i class="bi bi-arrow-left-right"></i>
                            </a>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold text-dark fs-6">Nhật ký bồn nấu hóa chất</div>
                                <small class="text-muted">Xuất theo khoảng ngày báo cáo</small>
                            </div>
                            <button class="btn btn-sm btn-outline-success btn-download" data-bs-toggle="modal" data-bs-target="#modalFilterDate" onclick="setExportPath('exports/export_production_log.php')">
                                <i class="bi bi-calendar3"></i>
                            </button>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold text-dark fs-6">Báo cáo chênh lệch giá nguyên liệu</div>
                                <small class="text-muted">So sánh giá nguyên liệu hiện tại và quá khứ</small>
                            </div>
                            <a href="compare_price_report.php" class="btn btn-sm btn-outline-success btn-download d-flex align-items-center justify-content-center">
                                <i class="bi bi-arrow-left-right"></i>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Phân hệ Kho & Bao bì -->
        <div class="col-md-4">
            <div class="card export-card shadow-sm">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center mb-3">
                        <div class="icon-box bg-warning-subtle text-warning me-3">
                            <i class="bi bi-box-seam-fill fs-4"></i>
                        </div>
                        <h5 class="mb-0 text-warning section-title text-uppercase">Kho & Bao bì</h5>
                    </div>
                    <ul class="list-group">
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold text-dark fs-6">Tồn kho bao bì pallet</div>
                                <small class="text-muted">Báo cáo số dư thời gian thực</small>
                            </div>
                            <a href="exports/export_packaging_stock.php" class="btn btn-sm btn-outline-success btn-download d-flex align-items-center justify-content-center">
                                <i class="bi bi-file-earmark-excel"></i>
                            </a>
                        </li>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold text-dark fs-6">Phiếu chiết rót & Đóng gói</div>
                                <small class="text-muted">Lịch sử dữ liệu xuất kho vỏ</small>
                            </div>
                            <button class="btn btn-sm btn-outline-success btn-download" data-bs-toggle="modal" data-bs-target="#modalFilterDate" onclick="setExportPath('exports/export_packaging_orders.php')">
                                <i class="bi bi-calendar3"></i>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Lọc khoảng ngày chung -->
<div class="modal fade" id="modalFilterDate" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formExport" method="GET" action="" class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white border-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-calendar-check me-2"></i>Chọn thời gian xuất file</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted">TỪ NGÀY</label>
                        <input type="date" name="from_date" class="form-control border-primary fw-bold" value="<?= date('Y-m-01') ?>" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted">ĐẾN NGÀY</label>
                        <input type="date" name="to_date" class="form-control border-primary fw-bold" value="<?= date('Y-m-d') ?>" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-link text-decoration-none text-muted" data-bs-dismiss="modal">Hủy bỏ</button>
                <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">XUẤT EXCEL</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Xuất bảng giá chi tiết -->
<div class="modal fade" id="modalExportPriceDetail" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="export_product_prices.php" method="GET" class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white border-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-calculator me-2"></i>Xuất bảng giá chi tiết</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="text-muted mb-4">Vui lòng chọn phạm vi sản phẩm muốn xuất file</p>
                <div class="d-grid gap-3">
                    <div class="form-check text-start p-3 border rounded-3 bg-light transition">
                        <input class="form-check-input" type="radio" name="filter_status" id="radioSanBan" value="1" checked>
                        <label class="form-check-label fw-bold cursor-pointer" for="radioSanBan">
                            Chỉ hàng sẵn bán (Yes)
                            <div class="fw-normal small text-muted">Các sản phẩm phân phối thương mại sẵn sàng báo giá.</div>
                        </label>
                    </div>
                    <div class="form-check text-start p-3 border rounded-3 transition">
                        <input class="form-check-input" type="radio" name="filter_status" id="radioTatCa" value="all">
                        <label class="form-check-label fw-bold cursor-pointer" for="radioTatCa">
                            Xuất tất cả danh mục
                            <div class="fw-normal small text-muted">Bao gồm hàng sẵn bán, hàng đặt riêng (R&D Lab) và hàng mới.</div>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-link text-decoration-none text-muted" data-bs-dismiss="modal">Đóng</button>
                <button type="submit" class="btn btn-success px-4 fw-bold shadow-sm">TẢI FILE EXCEL</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Xuất thông tin sản phẩm (MỚI THÊM) -->
<div class="modal fade" id="modalExportSanPham" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="export_san_pham.php" method="GET" class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white border-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-file-earmark-excel me-2"></i>Xuất danh mục thông tin sản phẩm</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="text-muted mb-4">Vui lòng chọn phạm vi danh mục sản phẩm muốn xuất</p>
                <div class="d-grid gap-3">
                    <div class="form-check text-start p-3 border rounded-3 bg-light transition">
                        <input class="form-check-input" type="radio" name="filter_status" id="radioSP_SanBan" value="1" checked>
                        <label class="form-check-label fw-bold cursor-pointer" for="radioSP_SanBan">
                            Chỉ danh mục sẵn bán (Yes)
                            <div class="fw-normal small text-muted">Xuất danh sách các sản phẩm đang sẵn bán.</div>
                        </label>
                    </div>
                    <div class="form-check text-start p-3 border rounded-3 transition">
                        <input class="form-check-input" type="radio" name="filter_status" id="radioSP_TatCa" value="all">
                        <label class="form-check-label fw-bold cursor-pointer" for="radioSP_TatCa">
                            Xuất tất cả danh mục
                            <div class="fw-normal small text-muted">Bao gồm toàn bộ mã sản phẩm trong hệ thống.</div>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-link text-decoration-none text-muted" data-bs-dismiss="modal">Đóng</button>
                <button type="submit" class="btn btn-success px-4 fw-bold shadow-sm">TẢI FILE EXCEL</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Xuất barem form báo giá -->
<div class="modal fade" id="modalExportPriceDetail1" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="export_bao_gia_sp.php" method="GET" class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white border-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-file-earmark-spreadsheet me-2"></i>Xuất barem form báo giá</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="text-muted mb-4">Vui lòng chọn phạm vi danh mục xuất barem khách hàng</p>
                <div class="d-grid gap-3">
                    <div class="form-check text-start p-3 border rounded-3 bg-light transition">
                        <input class="form-check-input" type="radio" name="filter_status" id="radioBaremSanBan" value="1" checked>
                        <label class="form-check-label fw-bold cursor-pointer" for="radioBaremSanBan">
                            Chỉ danh mục sẵn bán (Yes)
                            <div class="fw-normal small text-muted">Đổ dữ liệu barem các nhóm sản phẩm thương mại chính thức.</div>
                        </label>
                    </div>
                    <div class="form-check text-start p-3 border rounded-3 transition">
                        <input class="form-check-input" type="radio" name="filter_status" id="radioBaremTatCa" value="all">
                        <label class="form-check-label fw-bold cursor-pointer" for="radioBaremTatCa">
                            Xuất tất cả danh mục phẳng
                            <div class="fw-normal small text-muted">Bao gồm toàn bộ mã hàng đối ứng của hệ thống.</div>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-link text-decoration-none text-muted" data-bs-dismiss="modal">Đóng</button>
                <button type="submit" class="btn btn-success px-4 fw-bold shadow-sm">TẢI FILE BAREM</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Tùy chọn xuất đối soát chi phí NVBH -->
<div class="modal fade" id="modalFilterNVBH" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="export_bao_gia.php" method="GET" class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white border-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-person-check me-2"></i>Tùy chọn xuất đối soát chi phí</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <label class="form-label fw-bold small text-muted">CHỌN NHÂN VIÊN BÁN HÀNG:</label>
                <select name="nvbh" class="form-select form-select-lg border-2 border-primary fw-bold text-primary shadow-none">
                    <option value="all">-- Tất cả nhân viên --</option>
                    <?php
                    $stmtNV = $pdo->query("SELECT DISTINCT nvbh FROM danh_muc_khach_hang WHERE nvbh IS NOT NULL AND nvbh <> '' ORDER BY nvbh");
                    while($rowNV = $stmtNV->fetch()) {
                        echo '<option value="'.htmlspecialchars($rowNV['nvbh']).'">'.htmlspecialchars($rowNV['nvbh']).'</option>';
                    }
                    ?>
                </select>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-secondary btn-sm px-3 rounded" data-bs-dismiss="modal">Đóng</button>
                <button type="submit" class="btn btn-primary px-4 fw-bold shadow-sm">TẢI FILE ĐỐI SOÁT</button>
            </div>
        </form>
    </div>
</div>

<script>
function setExportPath(path) {
    document.getElementById('formExport').action = path;
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>