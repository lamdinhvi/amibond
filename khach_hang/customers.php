<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Quản Lý Khách Hàng Chuyên Biệt (V7.2 - Tích hợp Bộ Lọc Theo Từng Cột)
 * Tính năng: Chỉ quản lý Khách Hàng mua hàng, hỗ trợ ô tìm kiếm trực tiếp trên đầu mỗi cột.
 */
require '../config.php';
require 'functions_customer.php';

// 1. Truy vấn danh sách CHỈ KHÁCH HÀNG
$sql = "SELECT k.*, n.ten_nhom, n.he_so_loi_nhuan,
               (SELECT MIN(dc.sdt_nhan_tai_kho) 
                FROM khach_hang_dia_chi dc 
                WHERE dc.ma_kh = k.ma_kh AND dc.sdt_nhan_tai_kho IS NOT NULL AND dc.sdt_nhan_tai_kho != '') AS sdt_kho
        FROM danh_muc_khach_hang k
        LEFT JOIN danh_muc_nhom_khach n ON k.id_nhom_kh = n.id
        WHERE k.loai_kh = 'CHINH_THUC' AND (k.is_khach_hang = 1 OR k.is_khach_hang IS NULL)
        ORDER BY k.ten_khach_hang ASC";
$clients = $pdo->query($sql)->fetchAll();

// 2. Lấy danh sách nhóm khách hàng
$groups = $pdo->query("SELECT * FROM danh_muc_nhom_khach ORDER BY he_so_loi_nhuan ASC")->fetchAll();
$total_clients = count($clients);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Danh Sách Khách Hàng - AMIBOND ERP</title>
    <?php include '../head_assets.php'; ?>
    <style>
        :root { --ami-primary: #0d6efd; --ami-bg: #f8f9fa; }
        body { background-color: var(--ami-bg); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        
        .customer-card { border: none; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); background: #fff; }
        
        .sortable-header { cursor: pointer; position: relative; user-select: none; transition: background-color 0.2s; }
        .sortable-header:hover { background-color: #f1f5f9 !important; color: var(--ami-primary) !important; }
        .sort-icon { margin-left: 3px; font-size: 11px; font-weight: bold; color: #cbd5e1; }
        
        .filterable-cell { cursor: pointer; transition: color 0.15s ease-in-out; }
        .filterable-cell:hover { color: var(--ami-primary) !important; text-decoration: underline !important; }
        
        .avatar-box { width: 40px; height: 40px; background: #eef4ff; color: var(--ami-primary); display: flex; align-items: center; justify-content: center; border-radius: 10px; font-weight: 700; font-size: 1.1rem; }
        
        .margin-badge { font-size: 10px; font-weight: 700; padding: 4px 12px; border-radius: 50px; border: 1px solid transparent; display: inline-block; cursor: pointer; }
        .margin-strategic { background: #e7f5ff; color: #007bff; border-color: #b3d7ff; }
        .margin-normal { background: #f0fff4; color: #198754; border-color: #c3e6cb; }
        .margin-retail { background: #fff5f5; color: #dc3545; border-color: #feb2b2; }

        .search-container { position: relative; }
        .search-container i { position: absolute; left: 20px; top: 13px; color: #adb5bd; }
        .search-box { border-radius: 50px; padding-left: 50px; border: 2px solid #eee; height: 48px; transition: 0.3s; }
        .search-box:focus { border-color: var(--ami-primary); box-shadow: none; }
        
        .btn-action { width: 36px; height: 36px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; transition: 0.2s; }
        .btn-action:hover { transform: translateY(-2px); }

        .sticky-tools {
            position: sticky;
            top: 0;
            z-index: 1000;
            background-color: var(--ami-bg);
            padding-top: 15px;
            padding-bottom: 10px;
        }

        .table-responsive {
            max-height: calc(100vh - 250px);
            overflow-y: auto;
        }

        /* Dán cố định Header Bảng bao gồm cả Hàng Lọc Cột */
        .table thead tr:nth-child(1) th {
            position: sticky;
            top: 0;
            z-index: 12;
            background: #fdfdfd;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 12px 8px;
            border-bottom: 1px solid #f1f1f1;
            color: #6c757d;
        }

        .table thead tr.column-search-row th {
            position: sticky;
            top: 42px; /* Dưới hàng tiêu đề chính */
            z-index: 11;
            background: #f8fafc;
            padding: 6px 6px;
            border-bottom: 2px solid #e2e8f0;
        }

        /* Style các ô input lọc theo từng cột */
        .col-search-input {
            width: 100%;
            font-size: 11px;
            padding: 4px 8px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background-color: #ffffff;
            transition: all 0.2s;
        }
        .col-search-input:focus {
            border-color: var(--ami-primary);
            outline: none;
            box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.15);
            background-color: #fff;
        }
        .col-search-input::placeholder {
            color: #94a3b8;
            font-weight: 400;
        }

        .table tbody tr { transition: all 0.2s; }
        .table tbody tr:hover { background-color: #f8fbff; }

        .active-filter-badge {
            display: inline-flex;
            align-items: center;
            background-color: #e6f2ff;
            color: #0d6efd;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid #b3d7ff;
        }
        .active-filter-badge .btn-close-filter { cursor: pointer; margin-left: 8px; font-weight: bold; color: #dc3545; }
    </style>
</head>
<body>

<?php include '../sidebar.php'; ?>

<div class="main-content">
    <div class="sticky-tools">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-dark mb-1 text-uppercase">👤 QUẢN LÝ KHÁCH HÀNG MUA HÀNG</h4>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-dark rounded-pill px-4 fw-bold shadow-sm" onclick="forceOpenGroupModal()">
                    <i class="bi bi-grid-3x3-gap me-2"></i>CẤU HÌNH NHÓM
                </button>
                <a href="add_customer.php" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm">
                    <i class="bi bi-person-plus me-2"></i>THÊM KHÁCH HÀNG
                </a>
            </div>
        </div>

        <div class="customer-card p-3 mb-4">
            <div class="row g-3 align-items-center">
                <div class="col-md-5 search-container">
                    <i class="bi bi-search"></i>
                    <input type="text" id="searchClient" class="form-control search-box" placeholder="Tìm kiếm tổng hợp toàn bộ bảng...">
                </div>
                <div class="col-md-3">
                    <select class="form-select search-box px-3" id="filterGroup">
                        <option value="">-- Tất cả nhóm khách --</option>
                        <?php foreach($groups as $g): ?>
                            <option value="<?= htmlspecialchars($g['ten_nhom']) ?>"><?= htmlspecialchars($g['ten_nhom']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 text-end pe-3">
                    <div id="filterStatusContainer" class="d-inline-block me-3 text-start" style="display: none !important;">
                        <span class="active-filter-badge">
                            <span id="filterLabel">Đang lọc...</span>
                            <span class="btn-close-filter" onclick="clearSmartFilter()">&times;</span>
                        </span>
                    </div>
                    <span class="text-muted small">ĐANG HIỂN THỊ:</span> 
                    <span class="h4 fw-bold text-primary ms-2" id="visibleCount"><?= $total_clients ?></span>
                    <span class="text-muted small ms-1">/ <span id="spanTotal"><?= $total_clients ?></span> Khách hàng</span>
                </div>
            </div>
        </div>
    </div> 

    <div class="customer-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0" id="clientTable">
                <thead>
                    <!-- HÀNG 1: TIÊU ĐỀ CỘT & SẮP XẾP -->
                    <tr>
                        <th class="ps-4 sortable-header" data-sort-col="0">Mã & Tên Khách <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="1">Phân Nhóm Giá <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="2">Hạn Mức & Điều Khoản <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="3">SĐT Nhận Kho <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="4">Mã Số Thuế <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="5">Địa Chỉ Kinh Doanh <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="6">Phụ Trách <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="7" style="width: 140px;">Ghi Chú <span class="sort-icon">↕</span></th>
                        <th class="text-center" style="width: 110px;">Thao Tác</th>
                    </tr>
                    
                    <!-- HÀNG 2: TÌM KIẾM TRỰC TIẾP TRÊN TỪNG CỘT -->
                    <tr class="column-search-row">
                        <th class="ps-4"><input type="text" class="col-search-input" data-col="0" placeholder="🔍 Lọc tên/ID..."></th>
                        <th><input type="text" class="col-search-input" data-col="1" placeholder="🔍 Lọc nhóm..."></th>
                        <th><input type="text" class="col-search-input" data-col="2" placeholder="🔍 Lọc nợ/ĐK..."></th>
                        <th><input type="text" class="col-search-input" data-col="3" placeholder="🔍 Lọc SĐT..."></th>
                        <th><input type="text" class="col-search-input" data-col="4" placeholder="🔍 Lọc MST..."></th>
                        <th><input type="text" class="col-search-input" data-col="5" placeholder="🔍 Lọc địa chỉ..."></th>
                        <th><input type="text" class="col-search-input" data-col="6" placeholder="🔍 Lọc sales..."></th>
                        <th><input type="text" class="col-search-input" data-col="7" placeholder="🔍 Lọc ghi chú..."></th>
                        <th class="text-center">
                            <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 rounded-3" style="font-size: 10px;" onclick="clearAllColSearch()" title="Xóa tất cả bộ lọc cột">Xóa</button>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($clients as $original_index => $c): 
                        $badge_style = 'margin-normal';
                        $margin = (float)($c['he_so_loi_nhuan'] ?? 1.0);
                        if($margin <= 1.15) $badge_style = 'margin-strategic';
                        else if($margin >= 1.30) $badge_style = 'margin-retail';

                        $loai_dk = $c['loai_dieu_khoan'] ?? 'THEO_NGAY';
                        $text_dieu_khoan = '';
                        if ($loai_dk === 'THEO_NGAY') {
                            $text_dieu_khoan = 'Nợ ' . ($c['so_ngay_no'] ?? 30) . ' ngày';
                        } else if ($loai_dk === 'CHOT_CUOI_THANG') {
                            $text_dieu_khoan = 'EOM (+' . ($c['so_ngay_gia_han'] ?? 0) . 'n)';
                        } else if ($loai_dk === 'CHOT_NGAY_CO_DINH') {
                            $text_dieu_khoan = 'Chốt ngày ' . ($c['ngay_chot_so'] ?? 25) . ' (+' . ($c['so_ngay_gia_han'] ?? 0) . 'n)';
                        } else if ($loai_dk === 'THANH_TOAN_NGAY') {
                            $text_dieu_khoan = 'Thanh toán ngay';
                        }
                    ?>
                    <tr data-client-id="<?= htmlspecialchars($c['ma_kh']) ?>" data-original-order="<?= $original_index ?>">
                        <!-- Cột 0: Tên & ID -->
                        <td class="ps-4">
                            <div class="d-flex align-items-center">
                                <div class="avatar-box me-3"><?= mb_substr($c['ten_khach_hang'], 0, 1, 'UTF-8') ?></div>
                                <div>
                                    <div class="fw-bold text-dark mb-1 filterable-cell" data-filter-type="name" data-value="<?= htmlspecialchars($c['ten_khach_hang']) ?>"><?= htmlspecialchars($c['ten_khach_hang']) ?></div>
                                    <small class="text-muted font-monospace filterable-cell me-1" style="font-size: 10px;" data-filter-type="id" data-value="<?= $c['ma_kh'] ?>">ID: <?= $c['ma_kh'] ?></small>
                                </div>
                            </div>
                        </td>
                        <!-- Cột 1: Nhóm giá -->
                        <td>
                            <span class="margin-badge <?= $badge_style ?>" data-filter-type="group" data-value="<?= htmlspecialchars($c['ten_nhom'] ?? 'Mặc định') ?>">
                                <?= htmlspecialchars($c['ten_nhom'] ?? 'Mặc định') ?> (x<?= number_format($margin, 2) ?>)
                            </span>
                        </td>
                        <!-- Cột 2: Hạn mức & Điều khoản -->
                        <td>
                            <div class="small">
                                <span class="fw-bold text-danger" data-value="<?= $c['no_toi_da'] ?? 0 ?>"><?= isset($c['no_toi_da']) && $c['no_toi_da'] > 0 ? number_format($c['no_toi_da']) . 'đ' : 'Không giới hạn' ?></span>
                                <div class="text-muted font-monospace" style="font-size: 10px;" data-value="<?= $text_dieu_khoan ?>">
                                    <i class="bi bi-clock-history me-1"></i><?= $text_dieu_khoan ?>
                                </div>
                            </div>
                        </td>
                        <!-- Cột 3: SĐT kho -->
                        <td>
                            <?php if(!empty($c['sdt_kho'])): ?>
                                <a href="tel:<?= htmlspecialchars($c['sdt_kho']) ?>" class="text-primary fw-semibold text-decoration-none font-monospace small" data-value="<?= htmlspecialchars($c['sdt_kho']) ?>">
                                    <i class="bi bi-telephone me-1"></i><?= htmlspecialchars($c['sdt_kho']) ?>
                                </a>
                            <?php else: ?>
                                <span class="text-muted small" data-value="">---</span>
                            <?php endif; ?>
                        </td>
                        <!-- Cột 4: Mã số thuế -->
                        <td><code class="text-dark small fw-bold filterable-cell" data-filter-type="mst" data-value="<?= $c['ma_so_thue'] ?>"><?= $c['ma_so_thue'] ?: '---' ?></code></td>
                        <!-- Cột 5: Địa chỉ -->
                        <td>
                            <div class="text-muted text-truncate filterable-cell" style="max-width: 200px; font-size: 11px;" title="<?= htmlspecialchars($c['dia_chi_dkkd']) ?>" data-filter-type="address" data-value="<?= htmlspecialchars($c['dia_chi_dkkd']) ?>">
                                <i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($c['dia_chi_dkkd']) ?>
                            </div>
                        </td>
                        <!-- Cột 6: Phụ trách sales -->
                        <td>
                            <span class="badge bg-light text-secondary border fw-normal filterable-cell" data-filter-type="sales" data-value="<?= htmlspecialchars($c['nvbh'] ?: 'Hệ thống') ?>">
                                <i class="bi bi-person me-1"></i><?= htmlspecialchars($c['nvbh'] ?: 'Hệ thống') ?>
                            </span>
                        </td>
                        <!-- Cột 7: Ghi chú -->
                        <td>
                            <div class="text-secondary text-truncate small fw-semibold" style="max-width: 130px;" title="<?= htmlspecialchars($c['ghi_chu'] ?? '') ?>" data-value="<?= htmlspecialchars($c['ghi_chu'] ?? '') ?>">
                                <?= !empty($c['ghi_chu']) ? htmlspecialchars($c['ghi_chu']) : '<span class="text-muted fw-normal">---</span>' ?>
                            </div>
                        </td>
                        <!-- Cột 8: Công cụ -->
                        <td class="text-center pe-4">
                            <div class="d-flex justify-content-center gap-2">
                                <a href="customer_edit.php?id=<?= $c['ma_kh'] ?>" class="btn-action btn btn-outline-primary btn-edit-trigger" title="Sửa hồ sơ">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <a href="<?= BASE_URL ?>bao_gia/create_quote.php?ma_kh=<?= $c['ma_kh'] ?>" class="btn-action btn btn-primary btn-quote-trigger" title="Tạo báo giá">
                                    <i class="bi bi-calculator"></i>
                                </a>
                                <button type="button" onclick="deleteConfirm('<?= $c['ma_kh'] ?>')" class="btn-action btn btn-outline-danger" title="Xóa khách hàng">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL CẤU HÌNH NHÓM KHÁCH HÀNG -->
<div class="modal fade" id="modalNhomKhach" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pb-0">
                <h5 class="fw-bold"><i class="bi bi-layers-half me-2 text-primary"></i>Cấu hình hệ số lợi nhuận</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="bg-light rounded-3 p-3 mb-4 border">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="small fw-bold mb-1">Tên nhóm</label>
                            <input type="text" id="group_name" class="form-control" placeholder="Ví dụ: Đại lý chiến lược">
                        </div>
                        <div class="col-md-3">
                            <label class="small fw-bold mb-1">Hệ số lãi</label>
                            <input type="number" id="group_margin" class="form-control" step="0.01" value="1.20">
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button type="button" class="btn btn-primary w-100 fw-bold" onclick="addGroup()">THÊM MỚI</button>
                        </div>
                    </div>
                </div>
                <div class="table-responsive" style="max-height: 350px;">
                    <table class="table table-sm align-middle">
                        <thead class="small text-muted">
                            <tr>
                                <th>Nhóm Khách Hàng</th>
                                <th class="text-center">Hệ Số Multiplier</th>
                                <th class="text-center">Thao Tác</th>
                            </tr>
                        </thead>
                        <tbody id="groupList">
                            <?php foreach($groups as $g): ?>
                            <tr>
                                <td class="fw-bold ps-2"><?= htmlspecialchars($g['ten_nhom']) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3">
                                        x<?= number_format($g['he_so_loi_nhuan'], 2) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-link btn-sm text-danger text-decoration-none" onclick="deleteGroup(<?= $g['id'] ?>)">
                                        <i class="bi bi-trash me-1"></i> Xóa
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
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bundle.min.js"></script>

<script>
let smartFilter = { type: null, value: "" };

// HÀM LỌC TỔNG HỢP (KẾT HỢP TÌM TỔNG + DROPDOWN NHÓM + SMART FILTER + LỌC TỪNG CỘT)
function filterTable() {
    const searchVal = document.getElementById('searchClient').value.toLowerCase().trim();
    const groupSelectVal = document.getElementById('filterGroup').value.toLowerCase();
    const rows = document.querySelectorAll('#clientTable tbody tr');
    
    // Đọc tất cả các giá trị ô lọc cột
    const colInputs = document.querySelectorAll('.col-search-input');
    let colFilters = {};
    colInputs.forEach(input => {
        const colIdx = input.getAttribute('data-col');
        const val = input.value.toLowerCase().trim();
        if (val !== '') {
            colFilters[colIdx] = val;
        }
    });

    let visibleCount = 0;

    rows.forEach(row => {
        const text = row.innerText.toLowerCase();
        
        // 1. Kiểm tra ô tìm kiếm tổng
        let matchesSearch = text.includes(searchVal);
        
        // 2. Kiểm tra dropdown nhóm
        let matchesGroupSelect = groupSelectVal === "" || text.includes(groupSelectVal);
        
        // 3. Kiểm tra smart filter (khi click vào cell)
        let matchesSmart = true;
        if (smartFilter.type && smartFilter.value !== "") {
            const targetCell = row.querySelector(`[data-filter-type="${smartFilter.type}"]`);
            if (targetCell) {
                const cellValue = targetCell.getAttribute('data-value').toLowerCase().trim();
                if (smartFilter.type === 'address' || smartFilter.type === 'name') {
                    matchesSmart = cellValue.includes(smartFilter.value.toLowerCase());
                } else {
                    matchesSmart = (cellValue === smartFilter.value.toLowerCase());
                }
            } else {
                matchesSmart = false;
            }
        }

        // 4. Kiểm tra điều kiện lọc theo từng cột riêng biệt
        let matchesColumns = true;
        for (let colIdx in colFilters) {
            const filterKeyword = colFilters[colIdx];
            const cell = row.children[colIdx];
            if (cell) {
                const cellText = cell.innerText.toLowerCase().trim();
                if (!cellText.includes(filterKeyword)) {
                    matchesColumns = false;
                    break;
                }
            }
        }

        // Hiển thị nếu thỏa mãn TẤT CẢ bộ lọc
        if (matchesSearch && matchesGroupSelect && matchesSmart && matchesColumns) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    document.getElementById('visibleCount').innerText = visibleCount;
}

// XÓA BỘ LỌC CỦA CÁC CỘT
function clearAllColSearch() {
    document.querySelectorAll('.col-search-input').forEach(input => {
        input.value = '';
    });
    filterTable();
}

function activateSmartFilter(type, value, labelName) {
    if (!value || value === "---") return;
    smartFilter.type = type;
    smartFilter.value = value;
    
    let typeLabel = "Lọc";
    switch(type) {
        case 'name': typeLabel = "Tên"; break;
        case 'id': typeLabel = "Mã"; break;
        case 'group': typeLabel = "Nhóm"; break;
        case 'mst': typeLabel = "MST"; break;
        case 'address': typeLabel = "Địa chỉ"; break;
        case 'sales': typeLabel = "Phụ trách"; break;
    }
    
    document.getElementById('filterLabel').innerText = `${typeLabel}: ${labelName}`;
    $('#filterStatusContainer').attr('style', 'display: inline-block !important;');
    filterTable();
}

function clearSmartFilter() {
    smartFilter.type = null;
    smartFilter.value = "";
    $('#filterStatusContainer').attr('style', 'display: none !important;');
    filterTable();
}

$(document).ready(function() {
    let columnSortStates = {};

    // SẮP XẾP BẢNG KHI CLICK VÀO TIÊU ĐỀ CỘT (CHỈ SẮP XẾP HÀNG TBODY)
    $('.sortable-header').on('click', function() {
        const colIndex = $(this).data('sort-col');
        const table = $('#clientTable');
        const tbody = table.find('tbody');
        const rows = tbody.find('tr').toArray();

        if (columnSortStates[colIndex] === undefined) columnSortStates[colIndex] = 0;
        columnSortStates[colIndex] = (columnSortStates[colIndex] + 1) % 4;
        const currentState = columnSortStates[colIndex];

        $('.sortable-header').not(this).find('.sort-icon').text('↕');
        $('.sortable-header').not(this).each(function() { columnSortStates[$(this).data('sort-col')] = 0; });

        const iconSpan = $(this).find('.sort-icon');
        if (currentState === 1) iconSpan.text('∅ ↑'); 
        else if (currentState === 2) iconSpan.text('▲ A-Z'); 
        else if (currentState === 3) iconSpan.text('▼ Z-A'); 
        else iconSpan.text('↕'); 

        function getCellValue(row, index) {
            const cell = $(row).children('td').eq(index);
            let val = cell.data('value') || cell.find('[data-value]').data('value') || cell.text();
            return val.toString().trim();
        }

        rows.sort(function(a, b) {
            if (currentState === 0) return parseInt($(a).data('original-order')) - parseInt($(b).data('original-order'));

            let valA = getCellValue(a, colIndex);
            let valB = getCellValue(b, colIndex);
            let isEmptyA = (valA === '' || valA === '---' || valA.toLowerCase() === 'hệ thống');
            let isEmptyB = (valB === '' || valB === '---' || valB.toLowerCase() === 'hệ thống');

            if (currentState === 1) {
                if (isEmptyA && !isEmptyB) return -1;
                if (!isEmptyA && isEmptyB) return 1;
                return 0;
            }

            if (isEmptyA && !isEmptyB) return 1;
            if (!isEmptyA && isEmptyB) return -1;
            if (isEmptyA && isEmptyB) return 0;

            let numA = parseFloat(valA.replace(/[^\d.-]/g, ''));
            let numB = parseFloat(valB.replace(/[^\d.-]/g, ''));
            if (!isNaN(numA) && !isNaN(numB) && valA.match(/^\d/) && valB.match(/^\d/)) {
                return (currentState === 2) ? numA - numB : numB - numA;
            }

            return (currentState === 2) ? valA.localeCompare(valB, 'vi') : valB.localeCompare(valA, 'vi');
        });

        $.each(rows, function(index, row) { tbody.append(row); });
    });

    // LẮP SỰ KIỆN LỌC KHI GÕ VÀO Ô LỌC TỪNG CỘT
    $(document).on('input', '.col-search-input', function() {
        filterTable();
    });

    $(document).on('click', '.filterable-cell, .margin-badge[data-filter-type]', function(e) {
        if ($(e.target).closest('a, button').length > 0) return;
        const type = $(this).data('filter-type');
        const value = $(this).data('value');
        const labelName = $(this).text().replace('ID:', '').trim();
        activateSmartFilter(type, value, labelName);
    });
    
    if(document.getElementById('searchClient')) {
        document.getElementById('searchClient').addEventListener('input', filterTable);
    }
    if(document.getElementById('filterGroup')) {
        document.getElementById('filterGroup').addEventListener('change', function() {
            if (smartFilter.type === 'group') clearSmartFilter();
            filterTable();
        });
    }
});

function forceOpenGroupModal() {
    const modalEl = document.getElementById('modalNhomKhach');
    if (!modalEl) return;
    let myModal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
    myModal.show();
}

function addGroup() {
    const ten = document.getElementById('group_name').value;
    const margin = document.getElementById('group_margin').value;
    if(!ten || !margin) return alert("Vui lòng nhập đầy đủ!");
    fetch('api_manage_groups.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'add', ten: ten, margin: margin })
    })
    .then(res => res.json())
    .then(data => { if(data.success) location.reload(); else alert(data.message); });
}

function deleteGroup(id) {
    if(confirm("Xác nhận xóa nhóm khách hàng này?")) {
        fetch('api_manage_groups.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete', id: id })
        })
        .then(res => res.json())
        .then(data => { if(data.success) location.reload(); else alert(data.message); });
    }
}

window.deleteConfirm = function(maKH) {
    if(confirm("Xác nhận xóa khách hàng " + maKH + "?")) {
        window.location.href = "process_delete.php?id=" + maKH;
    }
};
</script>
</body>
</html>