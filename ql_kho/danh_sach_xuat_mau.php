<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Xem Lịch Sử Xuất Kho Keo Mẫu & Quản Lý Phản Hồi Test
 * File: danh_sach_xuat_mau.php
 * Cập nhật: Thêm tính năng tìm kiếm nhanh trực tiếp trên từng cột (DataTables Column Filtering)
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename(__FILE__);

// --- [ENDPOINT 1 AJAX]: LẤY CHI TIẾT PHIẾU MẪU THEO MÃ PHIẾU (POPUP MODAL) ---
if (isset($_GET['get_detail_phieu_mau'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_phieu = trim($_GET['get_detail_phieu_mau']);
    try {
        $sql = "SELECT * FROM nhat_ky_xuat_mau WHERE ma_phieu_mau = ? ORDER BY id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ma_phieu]);
        $details = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode($details, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- [ENDPOINT 2 AJAX]: CẬP NHẬT KẾT QUẢ TEST & TRẠNG THÁI MẪU ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_update_feedback'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $ma_phieu_mau  = trim($_POST['ma_phieu_mau'] ?? '');
        $trang_thai    = (int)($_POST['trang_thai'] ?? 0);
        $ket_qua_test  = trim($_POST['ket_qua_test'] ?? '');

        if (empty($ma_phieu_mau)) throw new Exception("Thiếu mã phiếu mẫu cần cập nhật!");

        $sql = "UPDATE nhat_ky_xuat_mau 
                SET trang_thai = ?, ket_qua_test = ? 
                WHERE ma_phieu_mau = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$trang_thai, $ket_qua_test, $ma_phieu_mau]);

        echo json_encode(['status' => 'success', 'msg' => 'Cập nhật kết quả test mẫu thành công!'], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- BỘ LỌC TÌM KIẾM THEO KHOẢNG THỜI GIAN ---
$from_date  = $_GET['from_date'] ?? date('Y-m-01'); // Đầu tháng
$to_date    = $_GET['to_date'] ?? date('Y-m-d');    // Hôm nay
$trang_thai = $_GET['trang_thai'] ?? 'all';

$where = ["1=1"];
$params = [];

if ($from_date) {
    $where[] = "ngay_xuat >= ?";
    $params[] = $from_date;
}
if ($to_date) {
    $where[] = "ngay_xuat <= ?";
    $params[] = $to_date;
}
if ($trang_thai !== 'all' && $trang_thai !== '') {
    $where[] = "trang_thai = ?";
    $params[] = (int)$trang_thai;
}

$where_clause = implode(" AND ", $where);

// --- 1. LẤY THỐNG KÊ KPIs ---
$sql_kpi = "SELECT 
                COUNT(DISTINCT ma_phieu_mau) as tong_phieu,
                SUM(so_luong_mau) as tong_kg_mau,
                SUM(CASE WHEN trang_thai = 0 THEN 1 ELSE 0 END) as phieu_cho_test
            FROM nhat_ky_xuat_mau 
            WHERE $where_clause";
$stmt_kpi = $pdo->prepare($sql_kpi);
$stmt_kpi->execute($params);
$kpi_data = $stmt_kpi->fetch(PDO::FETCH_ASSOC);

// --- 2. TRUY VẤN DANH SÁCH PHIẾU GỬI MẪU (GOM THEO MÃ PHIẾU) ---
$sql_list = "SELECT 
                ma_phieu_mau,
                ngay_xuat,
                ma_kh,
                ten_khach_hang,
                nguoi_nhan,
                sdt_lien_he,
                dia_chi_giao,
                nguoi_lap_phieu,
                trang_thai,
                ket_qua_test,
                SUM(so_luong_mau) as tong_kg_phieu,
                GROUP_CONCAT(DISTINCT ma_sp SEPARATOR ', ') as danh_sach_ma_keo,
                COUNT(id) as so_loai_keo
            FROM nhat_ky_xuat_mau
            WHERE $where_clause
            GROUP BY ma_phieu_mau, ngay_xuat, ma_kh, ten_khach_hang, nguoi_nhan, sdt_lien_he, dia_chi_giao, nguoi_lap_phieu, trang_thai, ket_qua_test
            ORDER BY ngay_xuat DESC, ma_phieu_mau DESC";
$stmt_list = $pdo->prepare($sql_list);
$stmt_list->execute($params);
$list_phieu = $stmt_list->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Lịch Sử Xuất Keo Mẫu & Phản Hồi Test</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- CSS DataTables & Integration với Bootstrap 5 -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    
    <style>
        :root { --ami-navy: #1e293b; --ami-purple: #6d28d9; --ami-green: #059669; --ami-orange: #d97706; }
        body { background: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        
        .card-kpi { border: none; border-radius: 12px; background: #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.04); transition: transform 0.2s; }
        .card-kpi:hover { transform: translateY(-2px); }
        
        .filter-box { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 20px; }
        
        .table-custom th { background: #f1f5f9; color: #475569; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #e2e8f0; }
        .table-custom td { vertical-align: middle; font-size: 13.5px; }
        
        .badge-status-0 { background: #fef3c7; color: #d97706; border: 1px solid #fde68a; font-weight: 700; font-size: 11px; padding: 4px 8px; border-radius: 6px; }
        .badge-status-1 { background: #e0e7ff; color: #3730a3; border: 1px solid #c7d2fe; font-weight: 700; font-size: 11px; padding: 4px 8px; border-radius: 6px; }
        .badge-status-2 { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; font-weight: 700; font-size: 11px; padding: 4px 8px; border-radius: 6px; }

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
            border-color: var(--ami-purple);
            box-shadow: 0 0 0 2px rgba(109, 40, 217, 0.15);
        }
        div.dataTables_wrapper div.dataTables_filter { display: none; } /* Ẩn ô search mặc định của DataTables */
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>
        <!-- HEADER TRANG -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h3 class="fw-bold text-dark mb-1">🧪 LỊCH SỬ GỬI KEO MẪU & QUẢN LÝ TEST</h3>
                <p class="text-muted small mb-0">Theo dõi thông số kỹ thuật keo mẫu đã gửi & Nhật ký phản hồi từ khách hàng</p>
            </div>
            <div>
                <a href="lap_phieu_xuat_mau.php" class="btn text-white fw-bold px-3 py-2 rounded-3 shadow-sm" style="background-color: var(--ami-purple);">
                    ➕ Lập phiếu gửi mẫu mới
                </a>
            </div>
        </div>

        <!-- 1. THỐNG KÊ KPIs -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card card-kpi p-3 border-start border-4" style="border-color: var(--ami-purple) !important;">
                    <div class="text-muted small fw-bold text-uppercase">Tổng số phiếu gửi mẫu</div>
                    <div class="fs-3 fw-bold text-dark mt-1"><?= number_format($kpi_data['tong_phieu'] ?? 0) ?> <small class="fs-6 text-muted">phiếu</small></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card card-kpi p-3 border-start border-4 border-success">
                    <div class="text-muted small fw-bold text-uppercase">Tổng lượng keo mẫu đã xuất</div>
                    <div class="fs-3 fw-bold text-success mt-1"><?= number_format($kpi_data['tong_kg_mau'] ?? 0, 1) ?> <small class="fs-6 text-muted">KG</small></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card card-kpi p-3 border-start border-4 border-warning">
                    <div class="text-muted small fw-bold text-uppercase">Mẫu đang chờ phản hồi test</div>
                    <div class="fs-3 fw-bold text-warning mt-1"><?= number_format($kpi_data['phieu_cho_test'] ?? 0) ?> <small class="fs-6 text-muted">phiếu</small></div>
                </div>
            </div>
        </div>

        <!-- 2. BỘ LỌC TÌM KIẾM KHOẢNG THỜI GIAN -->
        <div class="filter-box mb-4">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold small text-muted">Từ ngày gửi</label>
                    <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($from_date) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small text-muted">Đến ngày gửi</label>
                    <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($to_date) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small text-muted">Trạng thái phản hồi</label>
                    <select name="trang_thai" class="form-select fw-semibold">
                        <option value="all" <?= $trang_thai === 'all' ? 'selected' : '' ?>>-- Tất cả trạng thái --</option>
                        <option value="0" <?= $trang_thai === '0' ? 'selected' : '' ?>>⏳ Mới gửi (Chờ test)</option>
                        <option value="1" <?= $trang_thai === '1' ? 'selected' : '' ?>>🚚 Đã giao tới khách</option>
                        <option value="2" <?= $trang_thai === '2' ? 'selected' : '' ?>>✅ Đã có kết quả test</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-dark w-100 fw-semibold">📅 Lọc dữ liệu</button>
                    <a href="danh_sach_xuat_mau.php" class="btn btn-outline-secondary" title="Đặt lại bộ lọc">🔄</a>
                </div>
            </form>
        </div>

        <!-- 3. BẢNG DỮ LIỆU PHIẾU XUẤT MẪU (LỌC TRỰC TIẾP TỪNG CỘT) -->
        <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
            <div class="card-body p-3">
                <div class="table-responsive">
                    <table class="table table-hover table-custom align-middle mb-0" id="tableXuatMau">
                        <thead>
                            <!-- HÀNG 1: TIÊU ĐỀ BẢNG -->
                            <tr>
                                <th class="text-center" style="width: 4%;">STT</th>
                                <th style="width: 11%;">Mã Phiếu Mẫu</th>
                                <th style="width: 9%;">Ngày Gửi</th>
                                <th style="width: 23%;">Khách Hàng / Đối Tác Test</th>
                                <th style="width: 14%;">Mã Keo Gửi Mẫu</th>
                                <th class="text-center" style="width: 8%;">Lượng (KG)</th>
                                <th style="width: 12%;">Trạng Thái</th>
                                <th style="width: 13%;">Ghi Chú / Kết Quả Test</th>
                                <th class="text-center" style="width: 6%;">Thao Tác</th>
                            </tr>
                            <!-- HÀNG 2: BỘ LỌC TÌM KIẾM THEO CỘT -->
                            <tr class="bg-light filter-row">
                                <th></th>
                                <th><input type="text" class="column-search-input" placeholder="🔍 Mã phiếu..."></th>
                                <th><input type="text" class="column-search-input" placeholder="🔍 Ngày..."></th>
                                <th><input type="text" class="column-search-input" placeholder="🔍 Khách hàng..."></th>
                                <th><input type="text" class="column-search-input" placeholder="🔍 Mã keo..."></th>
                                <th><input type="text" class="column-search-input text-center" placeholder="🔍 KG..."></th>
                                <th><input type="text" class="column-search-input" placeholder="🔍 Trạng thái..."></th>
                                <th><input type="text" class="column-search-input" placeholder="🔍 Kết quả test..."></th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($list_phieu as $stt => $row): ?>
                                <tr>
                                    <td class="text-center fw-bold text-muted"><?= $stt + 1 ?></td>
                                    <td>
                                        <span class="fw-bold" style="color: var(--ami-purple);"><?= htmlspecialchars($row['ma_phieu_mau']) ?></span>
                                    </td>
                                    <td><?= date('d/m/Y', strtotime($row['ngay_xuat'])) ?></td>
                                    <td>
                                        <strong class="text-dark"><?= htmlspecialchars($row['ten_khach_hang']) ?></strong>
                                        <?php if ($row['nguoi_nhan'] || $row['sdt_lien_he']): ?>
                                            <div class="small text-muted">👤 <?= htmlspecialchars($row['nguoi_nhan']) ?> - <?= htmlspecialchars($row['sdt_lien_he']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-primary border font-monospace"><?= htmlspecialchars($row['danh_sach_ma_keo']) ?></span>
                                    </td>
                                    <td class="text-center fw-bold text-success"><?= number_format($row['tong_kg_phieu'], 1) ?></td>
                                    <td>
                                        <?php if ($row['trang_thai'] == 0): ?>
                                            <span class="badge-status-0">⏳ Chờ kết quả test</span>
                                        <?php elseif ($row['trang_thai'] == 1): ?>
                                            <span class="badge-status-1">🚚 Đã giao mẫu</span>
                                        <?php else: ?>
                                            <span class="badge-status-2">✅ Đã có kết quả</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($row['ket_qua_test']): ?>
                                            <small class="text-dark fw-medium d-inline-block text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($row['ket_qua_test']) ?>">
                                                📝 <?= htmlspecialchars($row['ket_qua_test']) ?>
                                            </small>
                                        <?php else: ?>
                                            <small class="text-muted italic">Chưa có ghi chú</small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-outline-primary btn-sm rounded-circle shadow-sm" onclick="viewDetailMau('<?= htmlspecialchars($row['ma_phieu_mau']) ?>')" title="Xem chi tiết các loại keo gửi">
                                            👁️
                                        </button>
                                        <button type="button" class="btn btn-outline-warning btn-sm rounded-circle shadow-sm" onclick="openFeedbackModal('<?= htmlspecialchars($row['ma_phieu_mau']) ?>', <?= $row['trang_thai'] ?>, '<?= htmlspecialchars(addslashes($row['ket_qua_test'] ?? '')) ?>')" title="Cập nhật kết quả test mẫu">
                                            ✏️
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

    <!-- MODAL POPUP 1: XEM CHI TIẾT KEO MẪU VÀ THÔNG SỐ -->
    <div class="modal fade" id="modalDetailMau" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header text-white" style="background-color: var(--ami-purple);">
                    <h5 class="modal-header-title fw-bold mb-0" id="modalDetailTitle">🧪 CHI TIẾT THÔNG SỐ KEO MẪU</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped align-middle mb-0">
                            <thead class="table-light">
                                <tr class="text-center small fw-bold">
                                    <th>STT</th>
                                    <th>Mã Keo (danh_muc_san_pham_moi)</th>
                                    <th>Số Lô</th>
                                    <th>Quy Cách Mẫu</th>
                                    <th>Độ Nhớt (mPa.s)</th>
                                    <th>Độ pH</th>
                                    <th>Hàm Lượng %</th>
                                    <th>Số Lượng (KG)</th>
                                    <th>Mục Đích / Yêu Cầu Test</th>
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

    <!-- MODAL POPUP 2: CẬP NHẬT PHẢN HỒI TEST CỦA KHÁCH -->
    <div class="modal fade" id="modalFeedback" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-dark text-white">
                    <h5 class="fw-bold mb-0">✏️ CẬP NHẬT KẾT QUẢ TEST MẪU</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="formUpdateFeedback">
                    <input type="hidden" name="action_update_feedback" value="1">
                    <input type="hidden" name="ma_phieu_mau" id="fb_ma_phieu">

                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Mã phiếu mẫu</label>
                            <input type="text" id="fb_ma_phieu_display" class="form-control fw-bold" style="color: var(--ami-purple);" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Trạng thái xử lý mẫu</label>
                            <select name="trang_thai" id="fb_trang_thai" class="form-select fw-semibold">
                                <option value="0">⏳ Mới phát lệnh (Chờ gửi mẫu)</option>
                                <option value="1">🚚 Đã giao mẫu cho khách</option>
                                <option value="2">✅ Đã có kết quả phản hồi test</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-muted">Nội dung phản hồi / Kết quả test từ khách</label>
                            <textarea name="ket_qua_test" id="fb_ket_qua_test" class="form-control" rows="4" placeholder="VD: Khách test dính tốt trên giấy Kraft, yêu cầu chỉnh độ nhớt tăng thêm 500 mPa.s cho đơn chạy tới..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary fw-semibold" data-bs-dismiss="modal">Hủy</button>
                        <button type="button" onclick="submitUpdateFeedback()" class="btn btn-success fw-bold px-4" style="background-color: var(--ami-purple); border: none;">💾 Lưu kết quả</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- THƯ VIỆN JQUERY, BOOTSTRAP VÀ DATATABLES -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
    $(document).ready(function() {
        // Khởi tạo DataTables cho bảng xuất mẫu
        var table = $('#tableXuatMau').DataTable({
            "language": {
                "sProcessing":   "Đang xử lý...",
                "sLengthMenu":   "Hiển thị _MENU_ dòng",
                "sZeroRecords":  "Không tìm thấy mẫu phù hợp",
                "sInfo":         "Hiển thị từ _START_ đến _END_ trong tổng số _TOTAL_ mẫu",
                "sInfoEmpty":    "Hiển thị từ 0 đến 0 trong tổng số 0 mẫu",
                "sInfoFiltered": "(được lọc từ tổng số _MAX_ mẫu)",
                "oPaginate": {
                    "sFirst":    "Đầu",
                    "sPrevious": "Trước",
                    "sNext":     "Tiếp",
                    "sLast":     "Cuối"
                }
            },
            "pageLength": 15,
            "order": [], // Giữ thứ tự sắp xếp mặc định theo SQL
            "ordering": true,
            "columnDefs": [
                { "orderable": false, "targets": [0, 8] } // Khóa chức năng sắp xếp ở cột STT và Thao Tác
            ]
        });

        // Kích hoạt tính năng tìm kiếm riêng theo từng cột khi gõ chữ
        $('.column-search-input').on('keyup change clear', function() {
            var colIndex = $(this).closest('th').index();
            if (table.column(colIndex).search() !== this.value) {
                table.column(colIndex).search(this.value).draw();
            }
        });
    });

    const modalDetailMau = new bootstrap.Modal(document.getElementById('modalDetailMau'));
    const modalFeedback  = new bootstrap.Modal(document.getElementById('modalFeedback'));

    // XEM CHI TIẾT PHIẾU MẪU (POPUP MODAL)
    function viewDetailMau(maPhieu) {
        document.getElementById('modalDetailTitle').innerText = `🧪 CHI TIẾT THÔNG SỐ KEO MẪU PHIẾU: ${maPhieu}`;
        const tbody = document.getElementById('modalDetailBody');
        tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3">Đang tải thông số kỹ thuật...</td></tr>';
        
        modalDetailMau.show();

        fetch(`?get_detail_phieu_mau=${encodeURIComponent(maPhieu)}`)
            .then(r => r.json())
            .then(data => {
                tbody.innerHTML = '';
                if (data && data.length > 0) {
                    let tongKg = 0;

                    data.forEach((item, index) => {
                        let kg = parseFloat(item.so_luong_mau) || 0;
                        tongKg += kg;

                        let tr = document.createElement('tr');
                        tr.innerHTML = `
                            <td class="text-center">${index + 1}</td>
                            <td class="fw-bold text-primary">${item.ma_sp}</td>
                            <td class="text-center font-monospace">${item.ma_lo || '-'}</td>
                            <td class="text-center"><span class="badge bg-light text-dark border">${item.quy_cach_mau || 'Hũ 1 KG'}</span></td>
                            <td class="text-center font-monospace fw-bold">${item.do_nhot || '-'}</td>
                            <td class="text-center font-monospace">${item.do_ph || '-'}</td>
                            <td class="text-center font-monospace">${item.ham_luong_ran || '-'}</td>
                            <td class="text-center fw-bold text-success">${kg.toFixed(1)}</td>
                            <td>${item.muc_dich_test || 'Test kỹ thuật'}</td>
                        `;
                        tbody.appendChild(tr);
                    });

                    // Dòng tổng số lượng
                    let trTotal = document.createElement('tr');
                    trTotal.className = 'table-warning fw-bold';
                    trTotal.innerHTML = `
                        <td colspan="7" class="text-uppercase text-end">Tổng lượng keo mẫu xuất:</td>
                        <td class="text-center text-success fs-6">${tongKg.toFixed(1)} KG</td>
                        <td></td>
                    `;
                    tbody.appendChild(trTotal);
                } else {
                    tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted">Không tìm thấy chi tiết keo mẫu nào.</td></tr>';
                }
            })
            .catch(err => {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center text-danger">Lỗi kết nối khi tải chi tiết phiếu!</td></tr>';
            });
    }

    // MỞ MODAL CẬP NHẬT KẾT QUẢ TEST
    function openFeedbackModal(maPhieu, trangThai, ketQua) {
        document.getElementById('fb_ma_phieu').value = maPhieu;
        document.getElementById('fb_ma_phieu_display').value = maPhieu;
        document.getElementById('fb_trang_thai').value = trangThai;
        document.getElementById('fb_ket_qua_test').value = ketQua || '';
        modalFeedback.show();
    }

    // LƯU KẾT QUẢ TEST
    function submitUpdateFeedback() {
        const form = document.getElementById('formUpdateFeedback');
        fetch("", { method: 'POST', body: new FormData(form) })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success') {
                    modalFeedback.hide();
                    Swal.fire('Thành công!', data.msg, 'success').then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire('Lỗi', data.msg, 'error');
                }
            })
            .catch(err => Swal.fire('Lỗi', 'Không thể kết nối máy chủ', 'error'));
    }
    </script>
</body>
</html>