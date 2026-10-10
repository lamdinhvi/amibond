<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Quản Lý Lịch Sử Sản Xuất & Lưu Trữ Hồ Sơ Lô (ERP Standard)
 * Cập nhật: Mở rộng hiển thị tất cả các trạng thái đã sản xuất xong (DA_NAU_XONG, DA_XAC_NHAN, DA_HOAN_THANH)
 */
require 'config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// 1. NHẬN DỮ LIỆU TÌM KIẾM
$search_keyword = trim($_GET['keyword'] ?? '');
$search_date = $_GET['date'] ?? '';
$status_msg = $_GET['status'] ?? ''; 

// 2. TRUY VẤN DỮ LIỆU LIÊN THÔNG ĐA TRƯỜNG
// 🌟 ĐÃ CẬP NHẬT: Fix lỗi toán tử || và mở rộng cấu trúc IN lấy toàn bộ các lô đã sản xuất xong
$sql = "SELECT * FROM lenh_san_xuat_log WHERE trang_thai IN ('DA_NAU_XONG', 'DA_XAC_NHAN', 'DA_HOAN_THANH')";
$params = [];

if ($search_keyword !== '') {
    // Tìm kiếm thông minh: Khớp mã lô, mã sản phẩm hoặc tên gọi sản phẩm
    $sql .= " AND (ma_lo LIKE ? OR ma_sp LIKE ? OR ten_sp LIKE ?)";
    $like_param = "%$search_keyword%";
    $params[] = $like_param;
    $params[] = $like_param;
    $params[] = $like_param;
}

if ($search_date) {
    $sql .= " AND (DATE(ngay_san_xuat) = ? OR DATE(ngay_tao) = ?)";
    $params[] = $search_date;
    $params[] = $search_date;
}

$sql .= " ORDER BY ngay_san_xuat DESC, ngay_tao DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC); // Thêm chuẩn mảng kết hợp FETCH_ASSOC
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Lịch Sử Sản Xuất - AMIBOND</title>
    <?php include 'head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .card-history { border-radius: 12px; border: none; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; background: #fff; }
        .file-link { color: #0284c7; text-decoration: none; font-weight: bold; font-size: 13px; }
        .file-link:hover { text-decoration: underline; color: #0369a1; }
        .table-history th { font-size: 11px; text-transform: uppercase; color: #475569; letter-spacing: 0.5px; font-weight: 700; }
        .bg-has-file { background-color: #f0fdf4 !important; } /* Highlight dịu nhẹ dòng đã lưu hồ sơ scan */
        .misa-label { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 5px; display: block; }
    </style>
</head>
<body>
<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-dark text-uppercase mb-1">📋 Lịch sử sản xuất nhà máy</h4>
            <small class="text-muted fw-semibold">Quản lý tra cứu hồ sơ lô và file scan lệnh nấu keo đã hoàn thành</small>
        </div>
        <span class="badge bg-white text-dark border p-2 px-3 rounded-pill fw-bold shadow-sm font-monospace">
            <i class="bi bi-archive text-primary me-1"></i> Kho lưu trữ: <?= count($history) ?> lô hàng
        </span>
    </div>

    <?php if ($status_msg === 'success'): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <strong>Ghi sổ thành công!</strong> Tập tin scan Batch Card đã được cập nhật lưu vết vào hệ thống.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card p-4 mb-4 card-history">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-5">
                <label class="misa-label"><i class="bi bi-search me-1"></i> Thông tin tìm kiếm:</label>
                <div class="input-group">
                    <span class="input-group-text bg-white text-muted"><i class="bi bi-keyboard"></i></span>
                    <input type="text" name="keyword" class="form-control ps-2" placeholder="Gõ số lô, mã thành phẩm hoặc tên hóa chất..." value="<?= htmlspecialchars($search_keyword) ?>">
                </div>
            </div>
            <div class="col-md-3">
                <label class="misa-label"><i class="bi bi-calendar3 me-1"></i> Ngày sản xuất thực tế:</label>
                <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($search_date) ?>">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100 fw-bold rounded-3 py-2 shadow-sm"><i class="bi bi-funnel-fill me-1"></i> TRA CỨU</button>
            </div>
            <div class="col-md-2">
                <a href="production_history.php" class="btn btn-outline-secondary w-100 fw-bold rounded-3 py-2">LÀM MỚI</a>
            </div>
        </form>
    </div>

    <div class="card card-history overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-history text-center">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4 text-start">Ngày Sản Xuất</th>
                        <th>Mã Lô Số</th>
                        <th class="text-start" style="width:25%;">Thông Tin Sản Phẩm</th>
                        <th>Tổng Khối Lượng</th>
                        <th>Trạng thái lô</th>
                        <th>Hồ Sơ Nhật Ký (Batch Card)</th>
                        <th class="text-end pe-4">Tác vụ bãi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($history)): ?>
                        <tr><td colspan="7" class="text-center py-5 text-muted fw-semibold"><i class="bi bi-search-heart fs-4 d-block mb-2 text-warning"></i>Không tìm thấy bất kỳ dữ liệu lịch sử sản xuất nào phù hợp!</td></tr>
                    <?php endif; ?>

                    <?php foreach($history as $row): 
                        $display_date = !empty($row['ngay_san_xuat']) ? $row['ngay_san_xuat'] : $row['ngay_tao'];
                    ?>
                    <tr class="<?= $row['file_scan'] ? 'bg-has-file' : '' ?>">
                        <td class="ps-4 text-start text-secondary font-monospace"><?= date('d/m/Y', strtotime($display_date)) ?></td>
                        <td class="fw-bold text-danger font-monospace"><?= $row['ma_lo'] ?></td>
                        <td class="text-start">
                            <div class="fw-bold text-dark font-monospace"><?= $row['ma_sp'] ?></div>
                            <div class="text-muted small">
                                <span class="badge bg-dark-subtle text-dark border me-1 font-monospace" style="font-size:10px;">v<?= $row['phien_ban'] ?></span> 
                                <?= htmlspecialchars($row['ten_sp'] ?? 'Sản phẩm nhà máy AMIBOND') ?>
                            </div>
                        </td>
                        <td class="fw-bold text-primary font-monospace"><?= number_format($row['tong_kl']) ?> kg</td>
                        
                        <td>
                            <?php if ($row['trang_thai'] === 'DA_NAU_XONG'): ?>
                                <span class="badge bg-warning text-dark border border-warning-subtle rounded-pill px-2">Đã nấu xong</span>
                            <?php elseif ($row['trang_thai'] === 'DA_XAC_NHAN'): ?>
                                <span class="badge bg-info text-dark border border-info-subtle rounded-pill px-2">Đã đối soát</span>
                            <?php elseif ($row['trang_thai'] === 'DA_HOAN_THANH'): ?>
                                <span class="badge bg-success text-white border border-success-subtle rounded-pill px-2">Đã trừ kho hoàn tất</span>
                            <?php else: ?>
                                <span class="badge bg-secondary text-white rounded-pill px-2"><?= $row['trang_thai'] ?></span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?php if($row['file_scan']): ?>
                                <a href="<?= htmlspecialchars($row['file_scan']) ?>" target="_blank" class="file-link d-inline-flex align-items-center">
                                    <div class="bg-success text-white rounded-circle p-1 me-2" style="width: 22px; height: 22px; display: flex; align-items: center; justify-content: center;">
                                        <i class="bi bi-file-earmark-check" style="font-size: 13px;"></i>
                                    </div>
                                    XEM BATCH CARD (SCAN)
                                </a>
                            <?php else: ?>
                                <span class="text-muted opacity-50 small font-monospace"><i class="bi bi-exclamation-circle me-1"></i>Chưa cấu hình file</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end pe-4">
                            <div class="btn-group shadow-sm rounded-3 overflow-hidden">
                                <button class="btn btn-sm btn-light border-end text-primary fw-bold px-3" 
                                        onclick="openUploadModal('<?= $row['ma_lo'] ?>')"
                                        title="Tải lên file scan hồ sơ bồn nấu">
                                    <i class="bi bi-cloud-arrow-up-fill me-1"></i> Tải scan
                                </button>
                                <a href="view_order.php?ma_lo=<?= urlencode($row['ma_lo']) ?>&ma_sp=<?= urlencode($row['ma_sp']) ?>&phien_ban=<?= urlencode($row['phien_ban']) ?>&tong_kl=<?= urlencode($row['tong_kl']) ?>" 
                                   class="btn btn-sm btn-white border px-3 text-secondary" title="Xem lệnh sản xuất gốc">
                                    <i class="bi bi-file-earmark-text"></i> Lệnh gốc
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="uploadModal" data-bs-backdrop="static" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form action="api_upload_scan.php" method="POST" enctype="multipart/form-data" class="modal-content shadow-lg border-0" style="border-radius:12px;">
            <div class="modal-header border-bottom-0 pt-4 px-4">
                <h5 class="modal-title fw-bold text-dark"><i class="bi bi-cloud-upload text-primary me-2"></i>Tải Lên Bản Scan Lệnh Sản Xuất</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4 pb-4">
                <input type="hidden" name="ma_lo" id="modal_ma_lo">
                <div class="p-3 rounded-3 mb-4 text-center border" style="background:#f8fafc;">
                    <small class="text-muted d-block text-uppercase fw-bold mb-1" style="font-size: 10px; letter-spacing: 0.5px;">Hệ thống hạch toán cho lô hàng</small>
                    <span class="h4 fw-bold text-danger font-monospace" id="display_ma_lo"></span>
                </div>
                <div class="mb-3">
                    <label class="misa-label text-dark">Chọn tập tin (Hình ảnh thực tế hoặc File PDF):</label>
                    <input type="file" name="scan_file" class="form-control" accept="image/*,.pdf" required>
                    <div class="form-text mt-2 small text-muted italic">
                        <i class="bi bi-info-circle me-1"></i> Giới hạn dung lượng tối đa cho phép: <b>20MB / file</b>.
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top-0 px-4 pb-4">
                <button type="button" class="btn btn-secondary btn-sm px-4 rounded-pill" data-bs-dismiss="modal">Hủy bỏ</button>
                <button type="submit" class="btn btn-primary btn-sm px-4 rounded-pill fw-bold shadow-sm">Xác nhận tải lên</button>
            </div>
        </form>
    </div>
</div>

<script>
function openUploadModal(maLo) {
    document.getElementById('modal_ma_lo').value = maLo;
    document.getElementById('display_ma_lo').innerText = maLo;
    new bootstrap.Modal(document.getElementById('uploadModal')).show();
}
</script>
<?php include 'modal_add_product.php'; ?>
    
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>