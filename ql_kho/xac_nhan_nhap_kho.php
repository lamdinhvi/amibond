<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Màn hình: Thủ Kho Xác Nhận Nhập Kho Từ Đơn Mua Hàng
 * File: warehouse_confirm.php
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$current_page = basename(__FILE__);
$user_id    = $_SESSION['user_id'] ?? 0;
$user_name = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? 'Thủ kho';

// ==========================================
// 1. ENDPOINT AJAX: LẤY CHI TIẾT PHIẾU ĐỂ THỦ KHO KIỂM ĐẾM
// ==========================================
if (isset($_GET['get_detail_phieu'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_phieu = trim($_GET['get_detail_phieu']);
    try {
        $sql_header = "SELECT * FROM nhat_ky_mua_hang_ncc WHERE ma_phieu = ?";
        $stmt_h = $pdo->prepare($sql_header);
        $stmt_h->execute([$ma_phieu]);
        $header = $stmt_h->fetch(PDO::FETCH_ASSOC) ?: [];

        $sql_detail = "SELECT * FROM nhat_ky_mua_hang_ncc_chi_tiet WHERE ma_phieu = ? ORDER BY id ASC";
        $stmt_d = $pdo->prepare($sql_detail);
        $stmt_d->execute([$ma_phieu]);
        $details = $stmt_d->fetchAll(PDO::FETCH_ASSOC) ?: [];

        echo json_encode(['header' => $header, 'details' => $details], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 2. XỬ LÝ THỦ KHO XÁC NHẬN NHẬP KHO THỰC TẾ
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_confirm_import'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();
        
        $ma_phieu = trim($_POST['ma_phieu'] ?? '');
        if (empty($ma_phieu)) throw new Exception("Không tìm thấy mã phiếu xác nhận!");

        // Kiểm tra phiếu đã xác nhận chưa
        $stmt_chk = $pdo->prepare("SELECT trang_thai_nhap_kho FROM nhat_ky_mua_hang_ncc WHERE ma_phieu = ?");
        $stmt_chk->execute([$ma_phieu]);
        $trang_thai_nk = (int)$stmt_chk->fetchColumn();
        if ($trang_thai_nk === 1) {
            throw new Exception("Phiếu này đã được xác nhận nhập kho trước đó rồi!");
        }

        if (empty($_POST['items']) || !is_array($_POST['items'])) {
            throw new Exception("Không có dữ liệu chi tiết vật tư nhập kho!");
        }

        foreach ($_POST['items'] as $row) {
            $ma_hang = trim($row['ma_hang'] ?? '');
            $kho = trim($row['kho'] ?? 'KNVL');
            $so_luong_thuc_te = (float)($row['so_luong_thuc_te'] ?? 0);

            if (empty($ma_hang) ||$so_luong_thuc_te <= 0) continue;

            // Cập nhật tồn kho thực tế tương ứng với từng kho
            if ($kho === 'KBB') {
                // Kho bao bì: cập nhật tồn kho bảng kho_bao_bi_vattu
                $sql_up = "UPDATE kho_bao_bi_vattu SET ton_kho = COALESCE(ton_kho, 0) + ? WHERE ma_bb = ?";
                $pdo->prepare($sql_up)->execute([$so_luong_thuc_te,$ma_hang]);
            } elseif ($kho === 'KRD') {
                // Kho R&D
                $sql_up = "UPDATE nhat_ky_kho_thi_nghiem SET so_luong = COALESCE(so_luong, 0) + ? WHERE id_nl_thu_nghiem = ?";
                $pdo->prepare($sql_up)->execute([$so_luong_thuc_te,$ma_hang]);
            } else {
                // Mặc định Kho nguyên liệu (KNVL)
                $sql_up = "UPDATE nguyen_lieu SET ton_kho = COALESCE(ton_kho, 0) + ? WHERE ma_nl = ?";
                $pdo->prepare($sql_up)->execute([$so_luong_thuc_te,$ma_hang]);
            }
        }

        // Cập nhật trạng thái phiếu mua hàng thành đã nhập kho (trang_thai_nhap_kho = 1)
        $sql_up_master = "UPDATE nhat_ky_mua_hang_ncc SET trang_thai_nhap_kho = 1 WHERE ma_phieu = ?";
        $pdo->prepare($sql_up_master)->execute([$ma_phieu]);

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Xác nhận nhập kho thành công cho phiếu [$ma_phieu]! Tồn kho đã được cập nhật."], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        if ($pdo->inTransaction())$pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 3. TRUY VẤN DANH SÁCH PHIẾU CHỜ XÁC NHẬN NHẬP KHO
// ==========================================
$from_date =$_GET['from_date'] ?? date('Y-m-01');
$to_date   =$_GET['to_date'] ?? date('Y-m-d');
$status_filter = isset($_GET['status']) ? (int)$_GET['status'] : 0; // Mặc định hiển thị phiếu chờ xác nhận

$where = ["1=1"];
$params = [];
if ($from_date) {$where[] = "ngay_hach_toan >= ?"; $params[] =$from_date; }
if ($to_date)   {$where[] = "ngay_hach_toan <= ?"; $params[] =$to_date; }
if ($status_filter !== -1) {$where[] = "trang_thai_nhap_kho = ?";
    $params[] =$status_filter;
}
$where_clause = implode(" AND ", $where);

$sql_list = "SELECT * FROM nhat_ky_mua_hang_ncc WHERE $where_clause ORDER BY ngay_hach_toan DESC, id DESC";
$stmt_list = $pdo->prepare($sql_list); 
$stmt_list->execute($params); 
$list_phieu =$stmt_list->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Xác Nhận Nhập Kho Từ Mua Hàng</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Segoe+UI:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    
    <style>
        body { background: #f8fafc; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .main-content { margin-left: 260px; padding: 15px; }
        .table-custom th { background: #f1f5f9; color: #475569; font-size: 11px; font-weight: 800; text-transform: uppercase; border-bottom: 2px solid #e2e8f0; white-space: nowrap; }
        .table-custom td { vertical-align: middle; font-size: 12px; white-space: nowrap; }
        .table-custom tr.selected-row { background-color: #fef08a !important; }
        .table-custom tbody tr { cursor: pointer; }
        .column-search-input { width: 100%; min-width: 60px; padding: 2px 4px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none; }
        div.dataTables_wrapper div.dataTables_filter { display: none; }
        .font-mono { font-family: 'Consolas', monospace; }

        .misa-window { border: 1px solid #003366; background: #c2d9f3; box-shadow: 0 4px 10px rgba(0,0,0,0.15); border-radius: 3px; overflow: hidden; }
        .misa-titlebar { background: linear-gradient(to bottom, #2b5895, #123362); color: #fff; padding: 3px 8px; font-weight: bold; font-size: 12px; display: flex; justify-content: space-between; }
        .misa-toolbar { background: linear-gradient(to bottom, #f2f7fe, #d8e5f6); border-bottom: 1px solid #99bbe8; padding: 3px 6px; display: flex; gap: 2px; align-items: center; }
        .misa-btn { background: transparent; border: 1px solid transparent; padding: 2px 7px; border-radius: 2px; cursor: pointer; font-size: 11px; display: flex; flex-direction: column; align-items: center; color: #000; text-decoration: none; }
        .misa-btn:hover:not(:disabled) { background: #ffe8a6; border-color: #e6a100; }
        .misa-btn i { font-size: 14px; margin-bottom: 2px; color: #004080; }
        .misa-form-header { padding: 8px 12px; background: #eef4fb; border-bottom: 1px solid #b5cde8; font-size: 12px; font-weight: 600; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>
        
        <!-- HEADER TRANG -->
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <h4 class="fw-bold text-dark mb-0"><i class="fa-solid fa-warehouse text-primary me-2"></i>XÁC NHẬN NHẬP KHO TỪ ĐƠN MUA HÀNG</h4>
                <p class="text-muted small mb-0">Thủ kho kiểm đếm thực tế hàng hóa và bấm xác nhận để ghi tăng tồn kho vào hệ thống</p>
            </div>
        </div>

        <!-- BỘ LỌC -->
        <div class="bg-white p-2 border rounded mb-2 shadow-sm">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Từ ngày</label>
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?= htmlspecialchars($from_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Đến ngày</label>
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?= htmlspecialchars($to_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Trạng thái nhập kho</label>
                    <select name="status" class="form-select form-select-sm fw-bold">
                        <option value="0" <?= $status_filter === 0 ? 'selected' : '' ?>>⏳ Chưa xác nhận (Chờ nhập kho)</option>
                        <option value="1" <?= $status_filter === 1 ? 'selected' : '' ?>>✅ Đã xác nhận nhập kho</option>
                        <option value="-1" <?= $status_filter === -1 ? 'selected' : '' ?>>📁 Tất cả chứng từ</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold"><i class="fa-solid fa-filter me-1"></i> Lọc dữ liệu</button>
                    <a href="warehouse_confirm.php" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-rotate-left"></i></a>
                </div>
            </form>
        </div>

        <!-- MASTER GRID -->
        <div class="card border rounded shadow-sm overflow-hidden mb-3">
            <div class="card-body p-2">
                <table class="table table-hover table-custom align-middle mb-0" id="tableChoNhapKho" style="width:100%;">
                    <thead>
                        <tr>
                            <th class="text-center">STT</th>
                            <th>Mã Phiếu</th>
                            <th>Trạng Thái Nhập Kho</th>
                            <th>Ngày Hạch Toán</th>
                            <th>Mã NCC</th>
                            <th>Tên Nhà Cung Cấp</th>
                            <th>Số Hóa Đơn</th>
                            <th class="text-end">Tổng Thanh Toán</th>
                            <th>Diễn Giải</th>
                            <th>Người Lập</th>
                            <th class="text-center">Thao Tác</th>
                        </tr>
                        <tr class="bg-light filter-row">
                            <th></th>
                            <th><input type="text" class="column-search-input" placeholder="Mã phiếu..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Trạng thái..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Ngày..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Mã NCC..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Tên NCC..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Số HĐ..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="Tổng tiền..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Diễn giải..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Người lập..."></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($list_phieu as $stt =>$row): ?>
                            <tr data-ma-phieu="<?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?>">
                                <td class="text-center fw-bold text-muted"><?= $stt + 1 ?></td>
                                <td class="fw-bold text-success font-mono"><?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <?php if ((int)($row['trang_thai_nhap_kho'] ?? 0) === 1): ?>
                                        <span class="badge bg-success"><i class="fa-solid fa-check me-1"></i>Đã nhập kho</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark fw-bold"><i class="fa-solid fa-clock me-1"></i>Chờ thủ kho xác nhận</span>
                                    <?php endif; ?>
                                </td>
                                <td class="font-mono"><?= date('d/m/Y', strtotime($row['ngay_hach_toan'])) ?></td>
                                <td class="font-mono text-danger"><?= htmlspecialchars($row['ma_ncc'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($row['ten_ncc'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-mono"><?= htmlspecialchars($row['so_hoa_don'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-end fw-bold text-success font-mono"><?= number_format($row['tong_tien_thanh_toan']) ?> đ</td>
                                <td><?= htmlspecialchars($row['dien_giai'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($row['nguoi_lap'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center">
                                    <?php if ((int)($row['trang_thai_nhap_kho'] ?? 0) === 0): ?>
                                        <button type="button" class="btn btn-success btn-sm fw-bold px-2 py-1 shadow-sm" onclick="moModalXacNhan('<?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?>')">
                                            <i class="fa-solid fa-check-to-slot me-1"></i> Xác nhận kho
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-outline-primary btn-sm px-2 py-1" onclick="moModalXacNhan('<?= htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8') ?>', true)">
                                            <i class="fa-solid fa-eye me-1"></i> Xem chi tiết
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL XÁC NHẬN NHẬP KHO -->
    <div class="modal fade" id="modalWarehouseConfirm" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl p-2">
            <div class="modal-content border-0 bg-transparent">
                <div class="misa-window">
                    <div class="misa-titlebar">
                        <span id="modalTitle">Thủ Kho Kiểm Đếm & Xác Nhận Nhập Kho - AMIBOND</span>
                        <div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    </div>

                    <div class="misa-toolbar">
                        <button type="button" class="misa-btn" id="btnSaveConfirm" onclick="submitWarehouseConfirm()"><i class="fa-solid fa-check text-success"></i>Xác nhận nhập kho</button>
                        <button type="button" class="misa-btn" data-bs-dismiss="modal"><i class="fa-solid fa-power-off text-danger"></i>Đóng</button>
                    </div>

                    <div class="misa-form-header">
                        <div class="row">
                            <div class="col-md-4">Mã phiếu: <strong id="lblMaPhieu" class="text-primary font-mono">---</strong></div>
                            <div class="col-md-4">Nhà cung cấp: <strong id="lblTenNcc" class="text-dark">---</strong></div>
                            <div class="col-md-4">Ngày hạch toán: <strong id="lblNgay" class="font-mono">---</strong></div>
                        </div>
                    </div>

                    <div class="p-3 bg-white">
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped align-middle mb-0" style="font-size: 11.5px;">
                                <thead class="table-dark text-center">
                                    <tr>
                                        <th style="width: 40px;">STT</th>
                                        <th>Mã Hàng Hóa</th>
                                        <th>Tên Hàng Hóa</th>
                                        <th>ĐVT</th>
                                        <th>Kho Nhập</th>
                                        <th style="width: 120px;">Số lượng chứng từ</th>
                                        <th style="width: 150px;" class="text-success">Số lượng thực tế kiểm đếm</th>
                                    </tr>
                                </thead>
                                <tbody id="tblConfirmBody">
                                    <!-- Dữ liệu chi tiết nạp qua AJAX -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
    const fmt = new Intl.NumberFormat('vi-VN');
    let currentConfirmMaPhieu = '';
    const modalObj = new bootstrap.Modal(document.getElementById('modalWarehouseConfirm'));

    $(document).ready(function() {
        var table = $('#tableChoNhapKho').DataTable({
            "scrollX": true, "scrollCollapse": true, "autoWidth": false,
            "language": {
                "sProcessing": "Đang xử lý...", "sLengthMenu": "Hiển thị _MENU_ dòng",
                "sZeroRecords": "Không tìm thấy dữ liệu phù hợp", "sInfo": "Hiển thị từ _START_ đến _END_ trong tổng số _TOTAL_ dòng",
                "sSearch": "Tìm kiếm:", "oPaginate": { "sFirst": "Đầu", "sPrevious": "Trước", "sNext": "Tiếp", "sLast": "Cuối" }
            },
            "pageLength": 15, "order": [], "columnDefs": [{ "orderable": false, "targets": [0, 10] }]
        });

        $('.column-search-input').on('keyup change clear', function() {
            var colIndex = $(this).closest('th').index();
            if (table.column(colIndex).search() !== this.value) {
                table.column(colIndex).search(this.value).draw();
            }
        });
    });

    function moModalXacNhan(maPhieu, isView = false) {
        currentConfirmMaPhieu = maPhieu;
        document.getElementById('lblMaPhieu').innerText = maPhieu;
        
        let btnSave = document.getElementById('btnSaveConfirm');
        if (isView) {
            btnSave.style.display = 'none';
            document.getElementById('modalTitle').innerText = `Xem chi tiết nhập kho: ${maPhieu} - AMIBOND`;
        } else {
            btnSave.style.display = 'inline-flex';
            document.getElementById('modalTitle').innerText = `Thủ Kho Kiểm Đếm & Xác Nhận Nhập Kho: ${maPhieu} - AMIBOND`;
        }

        fetch(`?get_detail_phieu=${encodeURIComponent(maPhieu)}`)
            .then(r => r.json())
            .then(res => {
                let h = res.header || {};
                let details = res.details || [];

                document.getElementById('lblTenNcc').innerText = h.ten_ncc || '---';
                document.getElementById('lblNgay').innerText = h.ngay_hach_toan || '---';

                const tbody = document.getElementById('tblConfirmBody');
                tbody.innerHTML = '';

                details.forEach((item, idx) => {
                    let khoName = item.kho === 'KBB' ? 'Kho bao bì' : (item.kho === 'KRD' ? 'Kho R&D' : 'Kho nguyên liệu');
                    let disabledAttr = isView ? 'readonly disabled' : '';

                    tbody.innerHTML += `
                        <tr data-ma-hang="${escapeHtml(item.ma_hang_hoa)}" data-kho="${escapeHtml(item.kho)}">
                            <td class="text-center">${idx + 1}</td>
                            <td class="fw-bold text-success font-mono">${escapeHtml(item.ma_hang_hoa)}</td>
                            <td>${escapeHtml(item.ten_hang_hoa)}</td>
                            <td class="text-center">${escapeHtml(item.dvt)}</td>
                            <td class="text-center"><span class="badge bg-secondary">${khoName}</span></td>
                            <td class="text-center font-mono fw-bold">${fmt.format(item.so_luong)}</td>
                            <td>
                                <input type="number" step="0.01" class="form-control form-control-sm text-center fw-bold text-success font-mono qty-thuc-te" value="${item.so_luong}" ${disabledAttr}>
                            </td>
                        </tr>`;
                });

                modalObj.show();
            });
    }

    function escapeHtml(text) {
        if (!text) return '';
        return String(text).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }

    function submitWarehouseConfirm() {
        let formData = new FormData();
        formData.append('action_confirm_import', '1');
        formData.append('ma_phieu', currentConfirmMaPhieu);

        let rows = document.querySelectorAll('#tblConfirmBody tr');
        if (rows.length === 0) {
            Swal.fire('Lỗi', 'Không có dữ liệu vật tư để xác nhận!', 'warning');
            return;
        }

        rows.forEach((tr, idx) => {
            let maHang = tr.dataset.maHang;
            let kho = tr.dataset.kho;
            let qtyThucTe = tr.querySelector('.qty-thuc-te').value;

            formData.append(`items[${idx}][ma_hang]`, maHang);
            formData.append(`items[${idx}][kho]`, kho);
            formData.append(`items[${idx}][so_luong_thuc_te]`, qtyThucTe);
        });

        Swal.fire({
            title: 'Xác nhận nhập kho thực tế?',
            text: `Hệ thống sẽ cập nhật tăng tồn kho chính thức vào các kho tương ứng cho phiếu [${currentConfirmMaPhieu}]!`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#16a34a',
            confirmButtonText: 'Đồng ý xác nhận'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch('', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'success') {
                        Swal.fire({ title: 'Thành công!', text: data.msg, icon: 'success', timer: 1500, showConfirmButton: false });
                        setTimeout(() => { location.reload(); }, 1200);
                    } else {
                        Swal.fire('Lỗi', data.msg, 'error');
                    }
                }).catch(() => {
                    Swal.fire('Lỗi kết nối', 'Không thể gửi dữ liệu lên server!', 'error');
                });
            }
        });
    }
    </script>
</body>
</html>