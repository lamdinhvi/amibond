<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: baocao_nhap_xuat_ton.php
 * PHÂN HỆ: Nhật Ký Nhập - Xuất Kho Thành Phẩm Chi Tiết (Tối ưu đồng bộ mã A, lọc linh hoạt và Tổng động)
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// Tiếp nhận bộ lọc thời gian
$tu_ngay = isset($_GET['tu_ngay']) ? trim($_GET['tu_ngay']) : date('Y-m-01');
$den_ngay = isset($_GET['den_ngay']) ? trim($_GET['den_ngay']) : date('Y-m-d');
$filter_sp = isset($_GET['ma_hang']) ? trim($_GET['ma_hang']) : '';

// 1. Lấy danh sách thành phẩm từ bảng danh_muc_thanh_pham phục vụ bộ lọc select2
$danh_sach_sp = $pdo->query("SELECT ma_hang, ten_hang FROM danh_muc_thanh_pham ORDER BY ma_hang ASC")->fetchAll(PDO::FETCH_ASSOC);

// 2. Xây dựng câu truy vấn kết hợp (UNION ALL) xử lý triệt để mã có/không có chữ A
$params = [
    'tu_ngay1' => $tu_ngay, 'den_ngay1' => $den_ngay,
    'tu_ngay2' => $tu_ngay, 'den_ngay2' => $den_ngay
];

$where_nhap = "";
$where_xuat = "";
if (!empty($filter_sp)) {
    // Xử lý bộ lọc sản phẩm để khớp cả dạng có chữ A và không có chữ A
    $clean_filter = ltrim($filter_sp, 'A');
    $where_nhap .= " AND (n.ma_sp = :ma_hang1 OR n.ma_sp = CONCAT('A', :ma_hang1_a))";
    $where_xuat .= " AND (x.ma_sp = :ma_hang2 OR TRIM(LEADING 'A' FROM x.ma_sp) = :ma_hang2_clean)";
    
    $params['ma_hang1'] = $clean_filter;
    $params['ma_hang1_a'] = $clean_filter;
    $params['ma_hang2'] = $clean_filter;
    $params['ma_hang2_clean'] = $clean_filter;
}

$sql = "
    SELECT 
        n.ngay_thuc_hien AS ngay_giao_dịch,
        'NHAP' AS loai_gd,
        n.ma_phieu,
        n.ma_sp,
        COALESCE(d.ten_hang, n.ma_sp) AS ten_sp,
        n.ma_lo AS thong_tin_lo,
        (n.so_luong * CAST(SUBSTRING(n.ma_sp, 6, 4) AS DECIMAL(10,2))) AS khoi_luong_nhap,
        0 AS khoi_luong_xuat,
        'Kho Thành Phẩm (Sản xuất)' AS doi_tac_dien_giai,
        n.ghi_chu
    FROM nhat_ky_thanh_pham n
    LEFT JOIN danh_muc_thanh_pham d ON (n.ma_sp = d.ma_hang OR TRIM(LEADING 'A' FROM n.ma_sp) = d.ma_hang)
    WHERE DATE(n.ngay_thuc_hien) BETWEEN :tu_ngay1 AND :den_ngay1
      AND (n.ma_phieu NOT LIKE 'HD%' OR n.ma_phieu IS NULL)
      $where_nhap

    UNION ALL

    SELECT 
        x.ngay_xuat AS ngay_giao_dịch,
        'XUAT' AS loai_gd,
        x.ma_phieu,
        x.ma_sp,
        COALESCE(d.ten_hang, x.ten_sp) AS ten_sp,
        x.ma_lo AS thong_tin_lo,
        0 AS khoi_luong_nhap,
        x.khoi_luong_kg AS khoi_luong_xuat,
        x.khach_hang AS doi_tac_dien_giai,
        x.ghi_chu
    FROM nhat_ky_xuat_kho x
    LEFT JOIN danh_muc_thanh_pham d ON (x.ma_sp = d.ma_hang OR TRIM(LEADING 'A' FROM x.ma_sp) = d.ma_hang)
    WHERE DATE(x.ngay_xuat) BETWEEN :tu_ngay2 AND :den_ngay2
      $where_xuat

    ORDER BY ngay_giao_dịch ASC, ma_phieu ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$nhat_ky_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Tính tổng KPI ban đầu
$tong_nhap_kpi = 0;
$tong_xuat_kpi = 0;
foreach ($nhat_ky_list as $row) {
    $tong_nhap_kpi += (float)$row['khoi_luong_nhap'];
    $tong_xuat_kpi += (float)$row['khoi_luong_xuat'];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Nhật Ký Nhập - Xuất Kho Thành Phẩm</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <style>
        body { background: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .table-custom th { font-size: 11px; text-transform: uppercase; background: #0f172a !important; color: white !important; padding: 10px 8px; vertical-align: middle; white-space: nowrap; }
        .table-custom td { font-size: 12.5px; vertical-align: middle; }
        .mono { font-family: 'JetBrains Mono', monospace; }
        .kpi-card { border: none; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); transition: 0.2s; }
        .kpi-card:hover { transform: translateY(-2px); }
        
        .th-container { display: flex; flex-direction: column; gap: 4px; width: 100%; }
        .column-search { width: 100%; font-size: 11px; padding: 4px 8px; border: 1px solid #475569; border-radius: 4px; outline: none; background: #ffffff; color: #1e293b; font-weight: normal; }
        .column-search:focus { border-color: #38bdf8; background: #f0f9ff; box-shadow: 0 0 0 2px rgba(56, 189, 248, 0.2); }

        @media print {
            .no-print { display: none !important; }
            .main-content { margin-left: 0 !important; padding: 0 !important; }
            body { background: white !important; }
        }
    </style>
</head>
<body>

<?php include '../sidebar.php'; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-dark mb-1"><i class="bi bi-journal-text me-2 text-primary"></i>NHẬT KÝ NHẬP - XUẤT KHO THÀNH PHẨM</h4>
            <small class="text-muted">Chi tiết từng phát sinh giao dịch từ ngày <b class="text-dark"><?= date('d/m/Y', strtotime($tu_ngay)) ?></b> đến ngày <b class="text-dark"><?= date('d/m/Y', strtotime($den_ngay)) ?></b></small>
        </div>
        <div class="d-flex gap-2 no-print">
            <button class="btn btn-success btn-sm fw-bold rounded-pill px-4 shadow-sm d-flex align-items-center" onclick="exportToExcel()">
                <i class="bi bi-file-earmark-excel me-1.5"></i> XUẤT EXCEL
            </button>
            <button class="btn btn-outline-dark btn-sm fw-bold rounded-pill px-4 shadow-sm d-flex align-items-center" onclick="window.print()">
                <i class="bi bi-printer-fill me-1.5"></i> IN BÁO CÁO
            </button>
        </div>
    </div>

    <!-- KPI CARDS -->
    <div class="row g-3 mb-4 no-print">
        <div class="col-md-4">
            <div class="card kpi-card bg-white p-3 border-start border-4 border-success">
                <div class="text-muted small fw-bold text-uppercase">Tổng Nhập Trong Kỳ (Kg)</div>
                <div class="h3 fw-extrabold text-success mono mb-0 mt-1"><?= number_format($tong_nhap_kpi, 0, ',', '.') ?> <small class="fs-6">kg</small></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card kpi-card bg-white p-3 border-start border-4 border-danger">
                <div class="text-muted small fw-bold text-uppercase">Tổng Xuất Bán Trong Kỳ (Kg)</div>
                <div class="h3 fw-extrabold text-danger mono mb-0 mt-1"><?= number_format($tong_xuat_kpi, 0, ',', '.') ?> <small class="fs-6">kg</small></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card kpi-card bg-white p-3 border-start border-4 border-primary">
                <div class="text-muted small fw-bold text-uppercase">Chênh Lệch (Nhập - Xuất)</div>
                <?php $chenh_lech = $tong_nhap_kpi - $tong_xuat_kpi; ?>
                <div class="h3 fw-extrabold <?= $chenh_lech >= 0 ? 'text-primary' : 'text-warning' ?> mono mb-0 mt-1">
                    <?= number_format($chenh_lech, 0, ',', '.') ?> <small class="fs-6">kg</small>
                </div>
            </div>
        </div>
    </div>

    <!-- BỘ LỌC CHUNG -->
    <div class="card border-0 shadow-sm rounded-3 mb-4 no-print">
        <div class="card-body p-3 bg-white">
            <form method="GET" action="" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-muted mb-1">Từ ngày (Thời điểm A):</label>
                    <input type="date" name="tu_ngay" class="form-control form-control-sm border-2" value="<?= $tu_ngay ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-muted mb-1">Đến ngày (Thời điểm B):</label>
                    <input type="date" name="den_ngay" class="form-control form-control-sm border-2" value="<?= $den_ngay ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-muted mb-1">Lọc nhanh mã thành phẩm:</label>
                    <select name="ma_hang" class="form-select form-select-sm border-2 select2-init">
                        <option value="">-- Tất cả thành phẩm --</option>
                        <?php foreach($danh_sach_sp as $sp): ?>
                            <option value="<?= $sp['ma_hang'] ?>" <?= $filter_sp === $sp['ma_hang'] ? 'selected' : '' ?>>
                                [<?= $sp['ma_hang'] ?>] - <?= htmlspecialchars($sp['ten_hang']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm fw-bold w-100 rounded-3"><i class="bi bi-search me-1"></i> XEM BÁO CÁO</button>
                    <a href="baocao_nhap_xuat_ton.php" class="btn btn-outline-secondary btn-sm fw-semibold w-100 rounded-3">ĐẶT LẠI</a>
                </div>
            </form>
        </div>
    </div>

    <!-- BẢNG HIỂN THỊ KẾT QUẢ CHI TIẾT -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-custom" id="report_table">
                <thead>
                    <tr>
                        <th width="40" class="text-center">STT</th>
                        <th width="110" class="text-center">Ngày Thực Hiện</th>
                        <th width="90" class="text-center">Loại GD</th>
                        <th width="120">
                            <div class="th-container">
                                <span>Mã Phiếu</span>
                                <input type="text" class="column-search" placeholder="Tìm phiếu..." onkeyup="filterTable()">
                            </div>
                        </th>
                        <th width="120">
                            <div class="th-container">
                                <span>Mã Thành Phẩm</span>
                                <input type="text" class="column-search" placeholder="Tìm mã..." onkeyup="filterTable()">
                            </div>
                        </th>
                        <th class="text-start" style="width: 18%;">
                            <div class="th-container">
                                <span>Tên Thành Phẩm</span>
                                <input type="text" class="column-search" placeholder="Tìm tên hàng..." onkeyup="filterTable()">
                            </div>
                        </th>
                        <th class="text-start" style="width: 22%;">
                            <div class="th-container">
                                <span>Khách Hàng / Đối Tác & Ghi Chú</span>
                                <input type="text" class="column-search" placeholder="Tìm khách hàng / ghi chú..." onkeyup="filterTable()">
                            </div>
                        </th>
                        <th class="text-end" width="105" style="color: #bbf7d0;">Lượng Nhập (Kg)</th>
                        <th class="text-end" width="105" style="color: #fecaca;">Lượng Xuất (Kg)</th>
                    </tr>
                </thead>
                <tbody id="report_tbody">
                    <?php if(empty($nhat_ky_list)): ?>
                        <tr><td colspan="9" class="text-center py-5 text-muted fw-semibold">Không phát sinh giao dịch nhập/xuất nào trong khoảng thời gian này!</td></tr>
                    <?php else: ?>
                        <?php 
                        $stt = 1;
                        $tong_nhap_bang = 0;
                        $tong_xuat_bang = 0;
                        foreach ($nhat_ky_list as $row): 
                            $l_nhap = (float)$row['khoi_luong_nhap'];
                            $l_xuat = (float)$row['khoi_luong_xuat'];
                            $tong_nhap_bang += $l_nhap;
                            $tong_xuat_bang += $l_xuat;
                            
                            $badge_class = ($row['loai_gd'] === 'NHAP') ? 'bg-success text-white' : 'bg-danger text-white';
                            $text_nhap_hien_thi = $l_nhap > 0 ? '+' . number_format($l_nhap, 0, ',', '.') : '--';
                            $text_xuat_hien_thi = $l_xuat > 0 ? '-' . number_format($l_xuat, 0, ',', '.') : '--';
                        ?>
                        <tr data-nhap="<?= $l_nhap ?>" data-xuat="<?= $l_xuat ?>">
                            <td class="text-center text-muted row-stt"><?= $stt++ ?></td>
                            <td class="text-center text-secondary mono"><?= date('d/m/Y H:i', strtotime($row['ngay_giao_dịch'])) ?></td>
                            <td class="text-center"><span class="badge <?= $badge_class ?>" style="font-size:10px;"><?= $row['loai_gd'] === 'NHAP' ? 'NHẬP KHO' : 'XUẤT BÁN' ?></span></td>
                            <td class="text-center fw-bold mono text-dark"><?= htmlspecialchars($row['ma_phieu']) ?></td>
                            <td class="text-center fw-bold text-primary mono"><?= htmlspecialchars($row['ma_sp']) ?></td>
                            <td class="text-start fw-bold text-dark"><?= htmlspecialchars($row['ten_sp']) ?></td>
                            <td class="text-start small">
                                <b><?= htmlspecialchars($row['doi_tac_dien_giai']) ?></b>
                                <?= !empty($row['thong_tin_lo']) ? '<br><small class="text-muted font-monospace">Lô: ' . htmlspecialchars($row['thong_tin_lo']) . '</small>' : '' ?>
                                <?= !empty($row['ghi_chu']) ? '<br><small class="text-secondary italic">Ghi chú: ' . htmlspecialchars($row['ghi_chu']) . '</small>' : '' ?>
                            </td>
                            <td class="text-end mono fw-bold text-success bg-success-subtle"><?= $text_nhap_hien_thi ?></td>
                            <td class="text-end mono fw-bold text-danger bg-danger-subtle"><?= $text_xuat_hien_thi ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <!-- DÒNG TỔNG CỘNG ĐỘNG (LIVE TOTAL) -->
                <?php if(!empty($nhat_ky_list)): ?>
                <tfoot>
                    <tr class="table-dark fw-bold text-uppercase" style="font-size: 13px;">
                        <td colspan="7" class="text-end py-3">Tổng cộng sản lượng trong kỳ:</td>
                        <td id="total_nhap_cell" class="text-end mono text-success bg-success bg-opacity-25 py-3"><?= number_format($tong_nhap_bang, 0, ',', '.') ?> kg</td>
                        <td id="total_xuat_cell" class="text-end mono text-danger bg-danger bg-opacity-25 py-3"><?= number_format($tong_xuat_bang, 0, ',', '.') ?> kg</td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    if ($.fn.select2) {
        $('.select2-init').select2({
            width: '100%',
            minimumResultsForSearch: 0
        });
    }
});

// Hàm lọc dữ liệu tức thì theo từng ô tìm kiếm và tự động cập nhật tổng cộng (Live Total)
function filterTable() {
    let inputs = document.querySelectorAll('.column-search');
    let filters = Array.from(inputs).map(input => input.value.toLowerCase().trim());
    let tbody = document.getElementById('report_tbody');
    let rows = tbody.getElementsByTagName('tr');

    let visibleIndex = 1;
    let sumNhap = 0;
    let sumXuat = 0;

    for (let i = 0; i < rows.length; i++) {
        let cells = rows[i].getElementsByTagName('td');
        if (cells.length < 9) continue;

        let match = true;
        let searchColIndices = [3, 4, 5, 6]; // Cột: Mã Phiếu, Mã SP, Tên SP, Đối tác/Ghi chú

        for (let idx = 0; idx < searchColIndices.length; idx++) {
            let colIdx = searchColIndices[idx];
            let filterVal = filters[idx];
            if (filterVal !== "") {
                let cellText = cells[colIdx].textContent || cells[colIdx].innerText;
                if (cellText.toLowerCase().indexOf(filterVal) === -1) {
                    match = false;
                    break;
                }
            }
        }

        if (match) {
            rows[i].style.display = "";
            let sttCell = rows[i].querySelector('.row-stt');
            if (sttCell) sttCell.textContent = visibleIndex++;

            // Cộng dồn vào tổng động
            sumNhap += parseFloat(rows[i].getAttribute('data-nhap')) || 0;
            sumXuat += parseFloat(rows[i].getAttribute('data-xuat')) || 0;
        } else {
            rows[i].style.display = "none";
        }
    }

    // Cập nhật giá trị vào dòng tổng cộng ở cuối bảng
    let totalNhapCell = document.getElementById('total_nhap_cell');
    let totalXuatCell = document.getElementById('total_xuat_cell');
    if (totalNhapCell) totalNhapCell.textContent = formatNumber(sumNhap) + " kg";
    if (totalXuatCell) totalXuatCell.textContent = formatNumber(sumXuat) + " kg";
}

function formatNumber(num) {
    return num.toLocaleString('vi-VN', { maximumFractionDigits: 2 });
}

function exportToExcel() {
    let html = document.getElementById('report_table').outerHTML;
    let url = 'data:application/vnd.ms-excel,' + encodeURIComponent(html);
    let downloadLink = document.createElement("a");
    downloadLink.href = url;
    downloadLink.download = "NhatKy_NhapXuat_ThanhPham_AMIBOND_<?= $tu_ngay ?>_den_<?= $den_ngay ?>.xls";
    document.body.appendChild(downloadLink);
    downloadLink.click();
    document.body.removeChild(downloadLink);
}
</script>

</body>
</html>