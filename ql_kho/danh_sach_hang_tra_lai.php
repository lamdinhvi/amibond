<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Xem Lịch Sử & Thống Kê Hàng Bán Bị Trả Lại
 * File: danh_sach_hang_tra_lai.php
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename(__FILE__);

// --- [ENDPOINT AJAX]: LẤY CHI TIẾT SẢN PHẨM TRẢ VỀ THEO MÃ PHIẾU (POPUP MODAL) ---
if (isset($_GET['get_detail_phieu_tra'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_phieu = trim($_GET['get_detail_phieu_tra']);
    try {
        $sql = "SELECT ht.*, tp.ten_hang
                FROM nhat_ky_hang_tra_lai ht
                LEFT JOIN danh_muc_thanh_pham tp ON 
                    CASE WHEN TRIM(ht.ma_sp) LIKE 'A%' THEN SUBSTRING(TRIM(ht.ma_sp), 2) ELSE TRIM(ht.ma_sp) END = 
                    CASE WHEN TRIM(tp.ma_hang) LIKE 'A%' THEN SUBSTRING(TRIM(tp.ma_hang), 2) ELSE TRIM(tp.ma_hang) END
                WHERE ht.ma_phieu_tra = ?
                ORDER BY ht.id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ma_phieu]);
        $details = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode($details, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- BỘ LỌC TÌM KIẾM ---
$from_date = $_GET['from_date'] ?? date('Y-m-01'); // Đầu tháng
$to_date   = $_GET['to_date'] ?? date('Y-m-d');    // Hôm nay
$phan_loai = $_GET['phan_loai_kho'] ?? 'all';

$where = ["1=1"];
$params = [];

if ($from_date) {
    $where[] = "ngay_tra >= ?";
    $params[] = $from_date;
}
if ($to_date) {
    $where[] = "ngay_tra <= ?";
    $params[] = $to_date;
}
if ($phan_loai !== 'all' && $phan_loai !== '') {
    $where[] = "phan_loai_kho_nhap = ?";
    $params[] = $phan_loai;
}

$where_clause = implode(" AND ", $where);

// --- 1. LẤY THỐNG KÊ KPIs ---
$sql_kpi = "SELECT 
                COUNT(DISTINCT ma_phieu_tra) as tong_phieu_tra,
                SUM(khoi_luong_kg_tra) as tong_kg_tra,
                SUM(tong_tien_hoan) as tong_tien_hoan
            FROM nhat_ky_hang_tra_lai 
            WHERE $where_clause";
$stmt_kpi = $pdo->prepare($sql_kpi);
$stmt_kpi->execute($params);
$kpi_data = $stmt_kpi->fetch(PDO::FETCH_ASSOC);

// --- 2. TRUY VẤN DANH SÁCH PHIẾU HÀNG TRẢ LẠI (GOM THEO MÃ PHIẾU TRẢ) ---
$sql_list = "SELECT 
                ma_phieu_tra,
                ma_phieu_xuat_goc,
                ngay_tra,
                ma_kh,
                ten_khach_hang,
                ly_do_tra,
                nguoi_lap_phieu,
                SUM(so_kien_tra) as tong_so_kien,
                SUM(khoi_luong_kg_tra) as tong_kg_phieu,
                SUM(tong_tien_hoan) as tong_giatri_hoan,
                GROUP_CONCAT(DISTINCT ma_sp SEPARATOR ', ') as danh_sach_ma_sp,
                GROUP_CONCAT(DISTINCT phan_loai_kho_nhap SEPARATOR ', ') as danh_sach_kho_nhap
            FROM nhat_ky_hang_tra_lai
            WHERE $where_clause
            GROUP BY ma_phieu_tra, ma_phieu_xuat_goc, ngay_tra, ma_kh, ten_khach_hang, ly_do_tra, nguoi_lap_phieu
            ORDER BY ngay_tra DESC, ma_phieu_tra DESC";
$stmt_list = $pdo->prepare($sql_list);
$stmt_list->execute($params);
$list_phieu = $stmt_list->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Lịch Sử & Thống Kê Hàng Trả Lại</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- CSS DataTables Bootstrap 5 Integration -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    
    <style>
        :root { --ami-navy: #1e293b; --ami-red: #dc2626; --ami-orange: #d97706; --ami-green: #059669; }
        body { background: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        
        .card-kpi { border: none; border-radius: 12px; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.04); transition: transform 0.2s; }
        .card-kpi:hover { transform: translateY(-2px); }
        
        .filter-box { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 20px; }
        
        .table-custom th { background: #f1f5f9; color: #475569; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #e2e8f0; }
        .table-custom td { vertical-align: middle; font-size: 13.5px; }

        .badge-kho-thanh-pham { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; font-weight: 700; font-size: 11px; padding: 3px 6px; border-radius: 4px; }
        .badge-kho-tai-che { background: #fef3c7; color: #d97706; border: 1px solid #fde68a; font-weight: 700; font-size: 11px; padding: 3px 6px; border-radius: 4px; }
        .badge-kho-phe-lieu { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; font-weight: 700; font-size: 11px; padding: 3px 6px; border-radius: 4px; }

        /* Ô tìm kiếm nhanh trên từng cột */
        .column-search-input {
            width: 100%;
            padding: 4px 8px;
            font-size: 11px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            outline: none;
            font-weight: 500;
        }
        .column-search-input:focus {
            border-color: var(--ami-red);
            box-shadow: 0 0 0 2px rgba(220, 38, 38, 0.15);
        }
        div.dataTables_wrapper div.dataTables_filter { display: none; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>
        <!-- HEADER TRANG -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h3 class="fw-bold text-dark mb-1">🔄 LỊCH SỬ HÀNG BÁN BỊ TRẢ LẠI</h3>
                <p class="text-muted small mb-0">Theo dõi nhật ký trả hàng, thống kê sản lượng thu hồi và quản lý phân loại kho điều chỉnh</p>
            </div>
            <div>
                <a href="lap_phieu_nhap_tra_hang.php" class="btn btn-danger fw-bold px-3 py-2 rounded-3 shadow-sm">
                    ➕ Lập phiếu nhập trả mới
                </a>
            </div>
        </div>

        <!-- 1. THỐNG KÊ KPIs -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card card-kpi p-3 border-start border-4 border-danger">
                    <div class="text-muted small fw-bold text-uppercase">Tổng số đơn hàng trả lại</div>
                    <div class="fs-3 fw-bold text-dark mt-1"><?= number_format($kpi_data['tong_phieu_tra'] ?? 0) ?> <small class="fs-6 text-muted">phiếu</small></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card card-kpi p-3 border-start border-4 border-warning">
                    <div class="text-muted small fw-bold text-uppercase">Tổng khối lượng keo thu hồi</div>
                    <div class="fs-3 fw-bold text-warning mt-1"><?= number_format($kpi_data['tong_kg_tra'] ?? 0, 1) ?> <small class="fs-6 text-muted">KG</small></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card card-kpi p-3 border-start border-4 border-primary">
                    <div class="text-muted small fw-bold text-uppercase">Tổng giá trị giảm trừ công nợ</div>
                    <div class="fs-3 fw-bold text-danger mt-1"><?= number_format($kpi_data['tong_tien_hoan'] ?? 0) ?> <small class="fs-6 text-muted">VND</small></div>
                </div>
            </div>
        </div>

        <!-- 2. BỘ LỌC THỜI GIAN KHOẢNG -->
        <div class="filter-box mb-4">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold small text-muted">Từ ngày nhập trả</label>
                    <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($from_date) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small text-muted">Đến ngày nhập trả</label>
                    <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($to_date) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small text-muted">Phân loại kho nhập</label>
                    <select name="phan_loai_kho" class="form-select fw-semibold">
                        <option value="all" <?= $phan_loai === 'all' ? 'selected' : '' ?>>-- Tất cả các kho --</option>
                        <option value="KHO_TAI_CHE" <?= $phan_loai === 'KHO_TAI_CHE' ? 'selected' : '' ?>>🟡 Kho Tái Chế / Chờ Xử Lý</option>
                        <option value="KHO_THANH_PHAM" <?= $phan_loai === 'KHO_THANH_PHAM' ? 'selected' : '' ?>>🟢 Kho Thành Phẩm (Bán tiếp)</option>
                        <option value="KHO_PHE_LIEU" <?= $phan_loai === 'KHO_PHE_LIEU' ? 'selected' : '' ?>>🔴 Kho Phế Liệu (Hủy)</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-dark w-100 fw-semibold">📅 Lọc dữ liệu</button>
                    <a href="danh_sach_hang_tra_lai.php" class="btn btn-outline-secondary" title="Đặt lại bộ lọc">🔄</a>
                </div>
            </form>
        </div>

        <!-- 3. BẢNG DỮ LIỆU VỚI TÌM KIẾM THEO TỪNG CỘT -->
        <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
            <div class="card-body p-3">
                <div class="table-responsive">
                    <table class="table table-hover table-custom align-middle mb-0" id="tableHangTra">
                        <thead>
                            <!-- HÀNG 1: TIÊU ĐỀ -->
                            <tr>
                                <th class="text-center" style="width: 4%;">STT</th>
                                <th style="width: 11%;">Mã Phiếu Trả</th>
                                <th style="width: 10%;">Mã Xuất Gốc</th>
                                <th style="width: 9%;">Ngày Trả</th>
                                <th style="width: 22%;">Khách Hàng Trả</th>
                                <th style="width: 12%;">Mã Keo Trả</th>
                                <th class="text-end" style="width: 9%;">Tổng KG Trả</th>
                                <th class="text-end" style="width: 11%;">Tổng Tiền Hoàn</th>
                                <th style="width: 8%;">Thao Tác</th>
                            </tr>
                            <!-- HÀNG 2: LỌC TỪNG CỘT -->
                            <tr class="bg-light filter-row">
                                <th></th>
                                <th><input type="text" class="column-search-input" placeholder="🔍 Mã trả..."></th>
                                <th><input type="text" class="column-search-input" placeholder="🔍 Mã BH..."></th>
                                <th><input type="text" class="column-search-input" placeholder="🔍 Ngày..."></th>
                                <th><input type="text" class="column-search-input" placeholder="🔍 Tên khách..."></th>
                                <th><input type="text" class="column-search-input" placeholder="🔍 Mã keo..."></th>
                                <th><input type="text" class="column-search-input text-end" placeholder="🔍 Số KG..."></th>
                                <th><input type="text" class="column-search-input text-end" placeholder="🔍 Giá trị..."></th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($list_phieu as $stt => $row): ?>
                                <tr>
                                    <td class="text-center fw-bold text-muted"><?= $stt + 1 ?></td>
                                    <td>
                                        <span class="fw-bold text-danger"><?= htmlspecialchars($row['ma_phieu_tra']) ?></span>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-primary font-monospace"><?= htmlspecialchars($row['ma_phieu_xuat_goc'] ?: '-') ?></span>
                                    </td>
                                    <td><?= date('d/m/Y', strtotime($row['ngay_tra'])) ?></td>
                                    <td>
                                        <strong class="text-dark"><?= htmlspecialchars($row['ten_khach_hang']) ?></strong>
                                        <?php if ($row['ly_do_tra']): ?>
                                            <div class="small text-muted text-truncate" style="max-width: 260px;" title="<?= htmlspecialchars($row['ly_do_tra']) ?>">📝 <?= htmlspecialchars($row['ly_do_tra']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($row['danh_sach_ma_sp']) ?></span>
                                    </td>
                                    <td class="text-end fw-bold text-warning"><?= number_format($row['tong_kg_phieu'], 1) ?></td>
                                    <td class="text-end fw-bold text-danger"><?= number_format($row['tong_giatri_hoan']) ?> đ</td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-outline-primary btn-sm rounded-circle shadow-sm" onclick="viewDetailTra('<?= htmlspecialchars($row['ma_phieu_tra']) ?>')" title="Xem chi tiết hàng trả">
                                            👁️
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>

    <!-- MODAL POPUP XEM CHI TIẾT SẢN PHẨM PHIẾU TRẢ -->
    <div class="modal fade" id="modalDetailTra" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-header-title fw-bold mb-0" id="modalDetailTitle">🔄 CHI TIẾT MẶT HÀNG NHẬP TRẢ</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped align-middle mb-0">
                            <thead class="table-light">
                                <tr class="text-center small fw-bold">
                                    <th>STT</th>
                                    <th>Mã Keo</th>
                                    <th>Tên Keo</th>
                                    <th>Số Lô</th>
                                    <th>Số Kiện</th>
                                    <th>Số KG Trả</th>
                                    <th>Đơn Giá Bán</th>
                                    <th>Số Tiền Hoàn</th>
                                    <th>Kho Nhập Điều Chỉnh</th>
                                </tr>
                            </thead>
                            <tbody id="modalDetailBody">
                                <!-- JS Render dữ liệu -->
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary px-4 fw-semibold" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <!-- SCRIPT DATATABLES VÀ JQUERY -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
    $(document).ready(function() {
        // Khởi tạo DataTables
        var table = $('#tableHangTra').DataTable({
            "language": {
                "sProcessing":   "Đang xử lý...",
                "sLengthMenu":   "Hiển thị _MENU_ dòng",
                "sZeroRecords":  "Không tìm thấy phiếu trả phù hợp",
                "sInfo":         "Hiển thị từ _START_ đến _END_ trong tổng số _TOTAL_ phiếu",
                "sInfoEmpty":    "Hiển thị từ 0 đến 0 trong tổng số 0 phiếu",
                "sInfoFiltered": "(được lọc từ tổng số _MAX_ phiếu)",
                "oPaginate": {
                    "sFirst":    "Đầu",
                    "sPrevious": "Trước",
                    "sNext":     "Tiếp",
                    "sLast":     "Cuối"
                }
            },
            "pageLength": 15,
            "order": [],
            "ordering": true,
            "columnDefs": [
                { "orderable": false, "targets": [0, 8] }
            ]
        });

        // Xử lý sự kiện gõ ô tìm kiếm riêng cho từng cột
        $('.column-search-input').on('keyup change clear', function() {
            var colIndex = $(this).closest('th').index();
            if (table.column(colIndex).search() !== this.value) {
                table.column(colIndex).search(this.value).draw();
            }
        });
    });

    const modalDetailTra = new bootstrap.Modal(document.getElementById('modalDetailTra'));

    // HÀM XEM CHI TIẾT
    function viewDetailTra(maPhieu) {
        document.getElementById('modalDetailTitle').innerText = `🔄 CHI TIẾT PHIẾU NHẬP HÀNG TRẢ LẠI: ${maPhieu}`;
        const tbody = document.getElementById('modalDetailBody');
        tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3">Đang tải chi tiết mặt hàng...</td></tr>';
        
        modalDetailTra.show();

        fetch(`?get_detail_phieu_tra=${encodeURIComponent(maPhieu)}`)
            .then(r => r.json())
            .then(data => {
                tbody.innerHTML = '';
                if (data && data.length > 0) {
                    let tongKg = 0;
                    let tongTien = 0;

                    data.forEach((item, index) => {
                        let kg = parseFloat(item.khoi_luong_kg_tra) || 0;
                        let donGia = parseFloat(item.don_gia_xuat) || 0;
                        let thànhTien = parseFloat(item.tong_tien_hoan) || (kg * donGia);

                        tongKg += kg;
                        tongTien += thànhTien;

                        let badgeKho = '';
                        if (item.phan_loai_kho_nhap === 'KHO_THANH_PHAM') {
                            badgeKho = '<span class="badge-kho-thanh-pham">🟢 Kho Thành Phẩm</span>';
                        } else if (item.phan_loai_kho_nhap === 'KHO_PHE_LIEU') {
                            badgeKho = '<span class="badge-kho-phe-lieu">🔴 Kho Phế Liệu</span>';
                        } else {
                            badgeKho = '<span class="badge-kho-tai-che">🟡 Kho Tái Chế</span>';
                        }

                        let tr = document.createElement('tr');
                        tr.innerHTML = `
                            <td class="text-center">${index + 1}</td>
                            <td class="fw-bold text-primary">${item.ma_sp}</td>
                            <td>${item.ten_hang || 'Keo AMIBOND'}</td>
                            <td class="text-center font-monospace fw-bold text-danger">${item.ma_lo || '-'}</td>
                            <td class="text-center fw-bold">${parseFloat(item.so_kien_tra || 0).toFixed(0)}</td>
                            <td class="text-end fw-bold text-dark">${kg.toFixed(1)} KG</td>
                            <td class="text-end font-monospace">${donGia.toLocaleString('vi-VN')} đ</td>
                            <td class="text-end fw-bold text-danger">${thànhTien.toLocaleString('vi-VN')} đ</td>
                            <td class="text-center">${badgeKho}</td>
                        `;
                        tbody.appendChild(tr);
                    });

                    // Dòng tổng cộng
                    let trTotal = document.createElement('tr');
                    trTotal.className = 'table-warning fw-bold';
                    trTotal.innerHTML = `
                        <td colspan="5" class="text-uppercase text-end">Tổng cộng toàn phiếu:</td>
                        <td class="text-end text-dark">${tongKg.toFixed(1)} KG</td>
                        <td></td>
                        <td class="text-end text-danger fs-6">${tongTien.toLocaleString('vi-VN')} đ</td>
                        <td></td>
                    `;
                    tbody.appendChild(trTotal);
                } else {
                    tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted">Không tìm thấy chi tiết mặt hàng nào.</td></tr>';
                }
            })
            .catch(err => {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center text-danger">Lỗi khi tải chi tiết phiếu!</td></tr>';
            });
    }
    </script>
</body>
</html>