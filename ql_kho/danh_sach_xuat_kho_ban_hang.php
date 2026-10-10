<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Xem Lịch Sử Xuất Kho Bán Hàng Thương Mại Chi Tiết & Báo Cáo Toàn Diện Đơn Hàng
 * File: danh_sach_xuat_kho_ban_hang.php
 * Cập nhật: Tách riêng các cột COA, S&V, Ghi chú thành từng cột riêng biệt
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename(__FILE__);

// --- [ENDPOINT AJAX]: LẤY CHI TIẾT SẢN PHẨM & THÔNG TIN VẬN HÀNH THEO MÃ PHIẾU (POPUP MODAL) ---
if (isset($_GET['get_detail_phieu'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_phieu = trim($_GET['get_detail_phieu']);
    try {
        $sql = "SELECT nk.*, tp.ten_hang,
                       nk.vat_percent, nk.tien_thue_vat, nk.tong_tien_co_vat,
                       nk.tem_lot_nsx, nk.lot_nsx_thuc, nk.ghi_chu, nk.nv_giao_hang, nk.coa, nk.s_v, nk.nguoi_lap, nk.nvbh, nk.so_hoa_don
                FROM nhat_ky_xuat_kho nk
                LEFT JOIN danh_muc_thanh_pham tp ON 
                    CASE WHEN TRIM(nk.ma_sp) LIKE 'A%' THEN SUBSTRING(TRIM(nk.ma_sp), 2) ELSE TRIM(nk.ma_sp) END = 
                    CASE WHEN TRIM(tp.ma_hang) LIKE 'A%' THEN SUBSTRING(TRIM(tp.ma_hang), 2) ELSE TRIM(tp.ma_hang) END
                WHERE nk.ma_phieu = ?
                ORDER BY nk.id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ma_phieu]);
        $details = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode($details, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- BỘ LỌC THỜI GIAN KHOẢNG ---
$from_date = $_GET['from_date'] ?? date('Y-m-01'); // Đầu tháng hiện tại
$to_date   = $_GET['to_date'] ?? date('Y-m-d');    // Hôm nay

$where = ["1=1"];
$params = [];

if ($from_date) {
    $where[] = "nk.ngay_xuat >= ?";
    $params[] = $from_date;
}
if ($to_date) {
    $where[] = "nk.ngay_xuat <= ?";
    $params[] = $to_date;
}

$where_clause = implode(" AND ", $where);

// --- 1. LẤY THỐNG KÊ TỔNG QUAN (KPIs) ---
$sql_kpi = "SELECT 
                COUNT(DISTINCT nk.ma_phieu) as tong_so_phieu,
                SUM(nk.khoi_luong_kg) as tong_kg_xuat,
                SUM(nk.tong_tien_phieu) as tong_doanh_thu,
                SUM(COALESCE(nk.tien_thue_vat, 0)) as tong_tien_thue,
                SUM(COALESCE(nk.tong_tien_co_vat, nk.tong_tien_phieu)) as tong_doanh_thu_sau_thue
            FROM nhat_ky_xuat_kho nk
            WHERE $where_clause";
$stmt_kpi = $pdo->prepare($sql_kpi);
$stmt_kpi->execute($params);
$kpi_data = $stmt_kpi->fetch(PDO::FETCH_ASSOC);

// --- 2. TRUY VẤN DANH SÁCH PHIẾU XUẤT (GOM NHÓM THEO MÃ PHIẾU VÀ LẤY ĐẦY ĐỦ CÁC CỘT) ---
$sql_list = "SELECT 
                nk.ma_phieu,
                nk.ngay_xuat,
                nk.khach_hang,
                nk.dia_chi,
                nk.trang_thai,
                nk.so_hoa_don,
                nk.nguoi_lap,
                nk.nvbh,
                GROUP_CONCAT(DISTINCT nk.nv_giao_hang SEPARATOR ', ') as nv_giao_hang_list,
                GROUP_CONCAT(DISTINCT nk.coa SEPARATOR ', ') as coa_list,
                GROUP_CONCAT(DISTINCT nk.s_v SEPARATOR ', ') as sv_list,
                GROUP_CONCAT(DISTINCT nk.ghi_chu SEPARATOR ' | ') as ghi_chu_list,
                SUM(nk.so_kien) as tong_so_kien,
                SUM(nk.khoi_luong_kg) as tong_kg_phieu,
                SUM(nk.tong_tien_phieu) as tong_giatri_truoc_thue,
                SUM(COALESCE(nk.tien_thue_vat, 0)) as tong_tien_thue_phieu,
                SUM(COALESCE(nk.tong_tien_co_vat, nk.tong_tien_phieu)) as tong_giatri_sau_thue,
                GROUP_CONCAT(DISTINCT nk.ma_sp SEPARATOR ', ') as danh_sach_ma_sp,
                GROUP_CONCAT(DISTINCT nk.ma_lo SEPARATOR ', ') as danh_sach_ma_lo
            FROM nhat_ky_xuat_kho nk
            WHERE $where_clause
            GROUP BY nk.ma_phieu, nk.ngay_xuat, nk.khach_hang, nk.dia_chi, nk.trang_thai, nk.so_hoa_don, nk.nguoi_lap, nk.nvbh
            ORDER BY nk.ngay_xuat DESC, nk.ma_phieu DESC";
$stmt_list = $pdo->prepare($sql_list);
$stmt_list->execute($params);
$list_phieu = $stmt_list->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Lịch Sử Xuất Kho Bán Hàng Chi Tiết & Toàn Diện</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- CSS DataTables & Bootstrap 5 Integration -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    
    <style>
        :root { --ami-navy: #1e293b; --ami-blue: #2563eb; --ami-green: #059669; }
        body { background: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 25px; }
        .card-kpi { border: none; border-radius: 12px; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.04); transition: transform 0.2s; }
        .card-kpi:hover { transform: translateY(-2px); }
        
        /* ĐỊNH DẠNG BẢNG VÀ NÚT CUỘN NGANG */
        .table-custom th { 
            background: #f1f5f9; 
            color: #475569; 
            font-size: 11px; 
            font-weight: 800; 
            text-transform: uppercase; 
            letter-spacing: 0.5px; 
            border-bottom: 2px solid #e2e8f0; 
            white-space: nowrap; 
        }
        .table-custom td { 
            vertical-align: middle; 
            font-size: 12.5px; 
            white-space: nowrap; /* Giữ dữ liệu trên 1 dòng để tạo thanh trượt ngang đẹp mắt */
        }
        
        /* Ô tìm kiếm nhanh trên từng cột */
        .column-search-input {
            width: 100%;
            min-width: 75px;
            padding: 4px 6px;
            font-size: 11px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            outline: none;
            font-weight: 500;
        }
        .column-search-input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
        }
        
        .filter-box { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 18px; }
        div.dataTables_wrapper div.dataTables_filter { display: none; }
        .badge-info-custom { background-color: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; font-weight: 600; }
        .badge-sub-detail { font-size: 11px; padding: 2px 6px; border-radius: 4px; }

        /* Tối ưu hóa thanh cuộn ngang DataTables */
        .dataTables_scrollBody {
            border-bottom: 1px solid #e2e8f0;
            border-radius: 0 0 8px 8px;
        }
        .dataTables_scrollBody::-webkit-scrollbar {
            height: 8px;
        }
        .dataTables_scrollBody::-webkit-scrollbar-thumb {
            background: #94a3b8;
            border-radius: 4px;
        }
        .dataTables_scrollBody::-webkit-scrollbar-track {
            background: #f1f5f9;
        }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>
        <!-- HEADER TRANG -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h3 class="fw-bold text-dark mb-1">📦 LỊCH SỬ XUẤT KHO & CHI TIẾT ĐƠN HÀNG</h3>
                <p class="text-muted small mb-0">Hệ thống theo dõi toàn bộ thông tin vận chuyển, sản phẩm, nhân sự và tài chính đơn hàng</p>
            </div>
            <div>
                <a href="lap_phieu_xuat_kho.php" class="btn btn-primary fw-bold px-3 py-2 rounded-3 shadow-sm">
                    ➕ Lập lệnh xuất kho mới
                </a>
            </div>
        </div>

        <!-- 1. THỐNG KÊ KPIs NHANH -->
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <div class="card card-kpi p-3 border-start border-4 border-primary">
                    <div class="text-muted small fw-bold text-uppercase">Tổng số phiếu xuất</div>
                    <div class="fs-4 fw-bold text-dark mt-1"><?= number_format($kpi_data['tong_so_phieu'] ?? 0) ?> <small class="fs-6 text-muted">phiếu</small></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-kpi p-3 border-start border-4 border-success">
                    <div class="text-muted small fw-bold text-uppercase">Tổng sản lượng xuất</div>
                    <div class="fs-4 fw-bold text-success mt-1"><?= number_format($kpi_data['tong_kg_xuat'] ?? 0, 2) ?> <small class="fs-6 text-muted">KG</small></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-kpi p-3 border-start border-4 border-info">
                    <div class="text-muted small fw-bold text-uppercase">Doanh thu trước thuế</div>
                    <div class="fs-4 fw-bold text-primary mt-1"><?= number_format($kpi_data['tong_doanh_thu'] ?? 0) ?> <small class="fs-6 text-muted">VND</small></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card card-kpi p-3 border-start border-4 border-warning">
                    <div class="text-muted small fw-bold text-uppercase">Tổng thanh toán (+VAT)</div>
                    <div class="fs-4 fw-bold text-danger mt-1"><?= number_format($kpi_data['tong_doanh_thu_sau_thue'] ?? 0) ?> <small class="fs-6 text-muted">VND</small></div>
                </div>
            </div>
        </div>

        <!-- 2. BỘ LỌC THỜI GIAN KHOẢNG -->
        <div class="filter-box mb-3">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label fw-bold small text-muted">Từ ngày xuất</label>
                    <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($from_date) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold small text-muted">Đến ngày xuất</label>
                    <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($to_date) ?>">
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-dark w-100 fw-semibold">📅 Lọc thời gian</button>
                    <a href="danh_sach_xuat_kho_ban_hang.php" class="btn btn-outline-secondary" title="Reset khoảng thời gian">🔄</a>
                </div>
            </form>
        </div>

        <!-- 3. BẢNG DỮ LIỆU ĐẦY ĐỦ CỘT COA, S&V, GHI CHÚ VÀ SCROLL X -->
        <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
            <div class="card-body p-3">
                <table class="table table-hover table-custom align-middle mb-0" id="tableXuatKho" style="width:100%;">
                    <thead>
                        <!-- HÀNG 1: TIÊU ĐỀ TỪNG CỘT RIÊNG BIỆT -->
                        <tr>
                            <th class="text-center">STT</th>
                            <th>Mã Phiếu</th>
                            <th>Số Hóa Đơn</th>
                            <th>Ngày Xuất</th>
                            <th>Khách Hàng</th>
                            <th>Địa Chỉ Giao Hàng</th>
                            <th>Mã Sản Phẩm</th>
                            <th>Số Lô Bãi</th>
                            <th>Người Lập</th>
                            <th>NV Bán Hàng</th>
                            <th>NV Giao Hàng</th>
                            <th class="text-center">COA</th>
                            <th class="text-center">S & V</th>
                            <th class="text-center">Số Kiện</th>
                            <th class="text-end">Tổng KG</th>
                            <th class="text-end">Tiền Trước Thuế</th>
                            <th class="text-end">Tài Chính Thuế</th>
                            <th class="text-end">Tổng Thanh Toán</th>
                            <th>Ghi Chú</th>
                            <th class="text-center">Thao Tác</th>
                        </tr>
                        <!-- HÀNG 2: BỘ LỌC NHANH TỪNG CỘT -->
                        <tr class="bg-light filter-row">
                            <th></th>
                            <th><input type="text" class="column-search-input" placeholder="Mã phiếu..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Số HĐ..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Ngày..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Khách hàng..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Địa chỉ..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Mã hàng..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Số lô..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Người lập..."></th>
                            <th><input type="text" class="column-search-input" placeholder="NVBH..."></th>
                            <th><input type="text" class="column-search-input" placeholder="NV Giao..."></th>
                            <th><input type="text" class="column-search-input text-center" placeholder="COA..."></th>
                            <th><input type="text" class="column-search-input text-center" placeholder="S&V..."></th>
                            <th><input type="text" class="column-search-input text-center" placeholder="Kiện..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="KG..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="Tiền hàng..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="Thuế..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="Sau thuế..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Ghi chú..."></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($list_phieu as $stt => $row): ?>
                            <tr>
                                <td class="text-center fw-bold text-muted"><?= $stt + 1 ?></td>
                                <td class="fw-bold text-primary"><?= htmlspecialchars($row['ma_phieu']) ?></td>
                                <td>
                                    <?php if (!empty($row['so_hoa_don'])): ?>
                                        <span class="text-success fw-semibold"><i class="fa-solid fa-receipt"></i> <?= htmlspecialchars($row['so_hoa_don']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">---</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= date('d/m/Y', strtotime($row['ngay_xuat'])) ?></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($row['khach_hang']) ?></td>
                                <td>
                                    <?php if (!empty($row['dia_chi'])): ?>
                                        <span title="<?= htmlspecialchars($row['dia_chi']) ?>">📍 <?= htmlspecialchars($row['dia_chi']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">---</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge badge-info-custom font-monospace"><?= htmlspecialchars($row['danh_sach_ma_sp']) ?></span></td>
                                <td>
                                    <?php if (!empty($row['danh_sach_ma_lo'])): ?>
                                        <span class="badge bg-light text-danger border font-monospace badge-sub-detail">Lô: <?= htmlspecialchars($row['danh_sach_ma_lo']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">---</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($row['nguoi_lap'] ?: '---') ?></td>
                                <td><?= htmlspecialchars($row['nvbh'] ?: '---') ?></td>
                                <td><?= htmlspecialchars($row['nv_giao_hang_list'] ?: '---') ?></td>
                                <td class="text-center fw-bold"><?= htmlspecialchars($row['coa_list'] ?: '---') ?></td>
                                <td class="text-center fw-bold"><?= htmlspecialchars($row['sv_list'] ?: '---') ?></td>
                                <td class="text-center fw-bold text-secondary"><?= number_format($row['tong_so_kien']) ?></td>
                                <td class="text-end fw-bold text-dark"><?= number_format($row['tong_kg_phieu'], 2) ?></td>
                                <td class="text-end fw-bold text-primary"><?= number_format($row['tong_giatri_truoc_thue']) ?> đ</td>
                                <td class="text-end font-monospace text-muted"><?= number_format($row['tong_tien_thue_phieu']) ?> đ</td>
                                <td class="text-end fw-bold text-danger"><?= number_format($row['tong_giatri_sau_thue']) ?> đ</td>
                                <td>
                                    <?php if (!empty($row['ghi_chu_list'])): ?>
                                        <span class="text-dark small" title="<?= htmlspecialchars($row['ghi_chu_list']) ?>">✏️ <?= htmlspecialchars($row['ghi_chu_list']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">---</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-outline-primary btn-sm rounded-circle shadow-sm me-1" onclick="viewDetail('<?= htmlspecialchars($row['ma_phieu']) ?>')" title="Xem chi tiết toàn bộ đơn hàng">
                                        👁️
                                    </button>
                                    <a href="print_export.php?ma_phieu=<?= urlencode($row['ma_phieu']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm rounded-circle shadow-sm" title="In phiếu xuất kho">
                                        🖨️
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- MODAL XEM CHI TIẾT TOÀN BỘ ĐƠN HÀNG -->
    <div class="modal fade" id="modalDetail" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-dark text-white py-2">
                    <h5 class="modal-header-title fw-bold mb-0" id="modalTitle">📄 CHI TIẾT TOÀN BỘ ĐƠN HÀNG</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3">
                    <!-- THÔNG TIN CHUNG CỦA PHIẾU -->
                    <div class="card mb-3 bg-light border-0">
                        <div class="card-body p-3">
                            <div class="row g-2" id="orderMetaHeader">
                                <!-- JS Render Meta Header -->
                            </div>
                        </div>
                    </div>

                    <!-- BẢNG DÒNG CHI TIẾT MẶT HÀNG VỚI CÁC CỘT COA, S&V, GHI CHÚ RIÊNG BIỆT -->
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped align-middle mb-0" style="font-size: 12px; white-space: nowrap;">
                            <thead class="table-dark text-center">
                                <tr>
                                    <th style="width: 30px;">STT</th>
                                    <th style="width: 100px;">Mã Sản Phẩm</th>
                                    <th>Tên Sản Phẩm</th>
                                    <th style="width: 80px;">Số Lô</th>
                                    <th style="width: 60px;">COA</th>
                                    <th style="width: 60px;">S & V</th>
                                    <th style="width: 60px;">Số Kiện</th>
                                    <th style="width: 80px;">Tịnh (KG)</th>
                                    <th style="width: 90px;">Đơn Giá</th>
                                    <th style="width: 100px;">Thành Tiền</th>
                                    <th style="width: 60px;">% Thuế</th>
                                    <th style="width: 90px;">Tiền Thuế</th>
                                    <th style="width: 100px;">Tổng Cột (+VAT)</th>
                                    <th>Ghi Chú Dòng</th>
                                    <th style="width: 120px;">Vận Hành KH</th>
                                </tr>
                            </thead>
                            <tbody id="modalTableBody">
                                <!-- JS Render Dữ Liệu -->
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary px-4 fw-semibold" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
    $(document).ready(function() {
        // Khởi tạo DataTables tích hợp thanh trượt ngang (scrollX)
        var table = $('#tableXuatKho').DataTable({
            "scrollX": true,             // Bật chế độ cuộn ngang tự động
            "scrollCollapse": true,
            "autoWidth": false,
            "language": {
                "sProcessing":   "Đang xử lý...",
                "sLengthMenu":   "Hiển thị _MENU_ dòng",
                "sZeroRecords":  "Không tìm thấy dữ liệu phù hợp",
                "sInfo":         "Hiển thị từ _START_ đến _END_ trong tổng số _TOTAL_ dòng",
                "sInfoEmpty":    "Hiển thị từ 0 đến 0 trong tổng số 0 dòng",
                "sInfoFiltered": "(được lọc từ tổng số _MAX_ dòng)",
                "sSearch":       "Tìm kiếm chung:",
                "oPaginate": {
                    "sFirst":    "Đầu",
                    "sPrevious": "Trước",
                    "sNext":     "Tiếp",
                    "sLast":     "Cuối"
                }
            },
            "pageLength": 15,
            "order": [], // Giữ nguyên thứ tự sắp xếp từ SQL
            "ordering": true,
            "columnDefs": [
                { "orderable": false, "targets": [0, 19] } // Không cho sắp xếp ở cột STT và Thao Tác
            ]
        });

        // Xử lý sự kiện tìm kiếm riêng từng cột
        $('.column-search-input').on('keyup change clear', function() {
            var colIndex = $(this).closest('th').index();
            if (table.column(colIndex).search() !== this.value) {
                table.column(colIndex).search(this.value).draw();
            }
        });
    });

    const modalDetail = new bootstrap.Modal(document.getElementById('modalDetail'));

    function viewDetail(maPhieu) {
        document.getElementById('modalTitle').innerText = `📄 TOÀN BỘ CHỈ SỐ VẬN HÀNH & TÀI CHÍNH ĐƠN HÀNG: ${maPhieu}`;
        const tbody = document.getElementById('modalTableBody');
        const metaHeader = document.getElementById('orderMetaHeader');
        
        tbody.innerHTML = '<tr><td colspan="15" class="text-center py-4"><i class="fa-solid fa-spinner fa-spin me-2"></i>Đang tải dữ liệu chi tiết đơn hàng...</td></tr>';
        metaHeader.innerHTML = '<div class="col-12 text-center text-muted">Đang tải thông tin chung...</div>';
        
        modalDetail.show();

        fetch(`?get_detail_phieu=${encodeURIComponent(maPhieu)}`)
            .then(r => r.json())
            .then(data => {
                tbody.innerHTML = '';
                if (data && data.length > 0) {
                    let first = data[0];
                    
                    // Render Meta Header Đơn Hàng
                    metaHeader.innerHTML = `
                        <div class="col-md-4">
                            <div><strong>Khách hàng:</strong> <span class="text-primary fw-bold">${first.khach_hang || '---'}</span></div>
                            <div class="small text-muted">📍 <strong>Địa chỉ:</strong> ${first.dia_chi || '---'}</div>
                        </div>
                        <div class="col-md-3">
                            <div><strong>Mã phiếu:</strong> <span class="text-danger fw-bold">${first.ma_phieu}</span></div>
                            <div><strong>Số hóa đơn:</strong> <span class="text-success fw-bold">${first.so_hoa_don || 'Chưa xuất HĐ'}</span></div>
                        </div>
                        <div class="col-md-3">
                            <div><strong>Người lập phiếu:</strong> ${first.nguoi_lap || '---'}</div>
                            <div><strong>Nhân viên bán hàng:</strong> ${first.nvbh || '---'}</div>
                        </div>
                        <div class="col-md-2 text-end">
                            <div><strong>Ngày xuất:</strong> ${first.ngay_xuat ? new Date(first.ngay_xuat).toLocaleDateString('vi-VN') : '---'}</div>
                            <div class="badge bg-success mt-1">Đã xuất kho</div>
                        </div>
                    `;

                    let tongKien = 0;
                    let tongKg = 0;
                    let tongTienTruocThue = 0;
                    let tongTienThue = 0;
                    let tongTienSauThue = 0;

                    data.forEach((item, index) => {
                        let kien = parseFloat(item.so_kien) || 0;
                        let rowKg = parseFloat(item.khoi_luong_kg) || 0;
                        let rowDonGia = parseFloat(item.don_gia) || 0;
                        let rowTienTruocThue = parseFloat(item.tong_tien_phieu) || 0;
                        let vatRate = parseFloat(item.vat_percent) || 0;
                        let rowTienThue = parseFloat(item.tien_thue_vat) || (rowTienTruocThue * (vatRate / 100));
                        let rowTienSauThue = parseFloat(item.tong_tien_co_vat) || (rowTienTruocThue + rowTienThue);

                        tongKien += kien;
                        tongKg += rowKg;
                        tongTienTruocThue += rowTienTruocThue;
                        tongTienThue += rowTienThue;
                        tongTienSauThue += rowTienSauThue;

                        // Gom thông tin Vận hành phụ
                        let vhInfo = [];
                        if (item.nv_giao_hang) vhInfo.push(`🚚 <b>Giao:</b> ${item.nv_giao_hang}`);
                        if (item.tem_lot_nsx) vhInfo.push(`🏷️ <b>Tem Lot:</b> ${item.tem_lot_nsx}`);
                        if (item.lot_nsx_thuc) vhInfo.push(`📦 <b>Lot thực:</b> ${item.lot_nsx_thuc}`);

                        let tr = document.createElement('tr');
                        tr.innerHTML = `
                            <td class="text-center">${index + 1}</td>
                            <td class="fw-bold text-primary">${item.ma_sp}</td>
                            <td>${item.ten_hang || 'Thành phẩm keo AMIBOND'}</td>
                            <td class="text-center fw-bold text-danger">${item.ma_lo}</td>
                            <td class="text-center fw-bold">${item.coa || '---'}</td>
                            <td class="text-center fw-bold">${item.s_v || '---'}</td>
                            <td class="text-center fw-bold">${kien.toFixed(0)}</td>
                            <td class="text-end fw-bold">${rowKg.toLocaleString('vi-VN')}</td>
                            <td class="text-end font-monospace">${rowDonGia.toLocaleString('vi-VN')} đ</td>
                            <td class="text-end fw-bold text-primary">${rowTienTruocThue.toLocaleString('vi-VN')} đ</td>
                            <td class="text-center fw-bold text-secondary">${vatRate}%</td>
                            <td class="text-end font-monospace text-muted">${rowTienThue.toLocaleString('vi-VN')} đ</td>
                            <td class="text-end fw-bold text-danger">${rowTienSauThue.toLocaleString('vi-VN')} đ</td>
                            <td>${item.ghi_chu || '<span class="text-muted">---</span>'}</td>
                            <td class="small" style="font-size:11px; line-height:1.3;">
                                ${vhInfo.length > 0 ? vhInfo.join(' | ') : '<span class="text-muted">---</span>'}
                            </td>
                        `;
                        tbody.appendChild(tr);
                    });

                    // Dòng tổng cộng
                    let trTotal = document.createElement('tr');
                    trTotal.className = 'table-warning fw-bold';
                    trTotal.innerHTML = `
                        <td colspan="6" class="text-uppercase text-end">TỔNG CỘNG ĐƠN HÀNG:</td>
                        <td class="text-center text-dark">${tongKien.toFixed(0)}</td>
                        <td class="text-end text-dark">${tongKg.toLocaleString('vi-VN')} KG</td>
                        <td></td>
                        <td class="text-end text-primary">${tongTienTruocThue.toLocaleString('vi-VN')} đ</td>
                        <td></td>
                        <td class="text-end text-muted">${tongTienThue.toLocaleString('vi-VN')} đ</td>
                        <td class="text-end text-danger fs-6">${tongTienSauThue.toLocaleString('vi-VN')} đ</td>
                        <td></td>
                        <td></td>
                    `;
                    tbody.appendChild(trTotal);
                } else {
                    tbody.innerHTML = '<tr><td colspan="15" class="text-center text-muted">Không tìm thấy dữ liệu dòng sản phẩm nào.</td></tr>';
                }
            })
            .catch(err => {
                tbody.innerHTML = '<tr><td colspan="15" class="text-center text-danger">Lỗi khi tải chi tiết đơn hàng!</td></tr>';
            });
    }
    </script>
</body>
</html>