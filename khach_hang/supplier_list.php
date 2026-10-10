<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Quản Lý Nhà Cung Cấp & Đối Tác Cung Ứng Vật Tư (V7.2 - Tích hợp Bộ Lọc Theo Từng Cột)
 * Tính năng: Hiển thị và quản lý chuyên biệt thông tin Nhà Cung Cấp (NCC), hỗ trợ ô tìm kiếm trực tiếp trên từng cột.
 */
require '../config.php';
require 'functions_customer.php';

// 1. Truy vấn danh sách CHỈ NHÀ CUNG CẤP (NCC)
$sql = "SELECT k.*, 
               (SELECT MIN(dc.sdt_nhan_tai_kho) 
                FROM khach_hang_dia_chi dc 
                WHERE dc.ma_kh = k.ma_kh AND dc.sdt_nhan_tai_kho IS NOT NULL AND dc.sdt_nhan_tai_kho != '') AS sdt_kho
        FROM danh_muc_khach_hang k
        WHERE k.is_nha_cung_cap = 1 OR k.ma_kh LIKE 'NCC%'
        ORDER BY k.ten_khach_hang ASC";
$suppliers = $pdo->query($sql)->fetchAll();

$total_suppliers = count($suppliers);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Danh Sách Nhà Cung Cấp - AMIBOND ERP</title>
    <?php include '../head_assets.php'; ?>
    <style>
        :root { --ami-supplier: #d97706; --ami-bg: #f8f9fa; }
        body { background-color: var(--ami-bg); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        
        .customer-card { border: none; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); background: #fff; }
        
        .sortable-header { cursor: pointer; position: relative; user-select: none; transition: background-color 0.2s; }
        .sortable-header:hover { background-color: #fef3c7 !important; color: var(--ami-supplier) !important; }
        .sort-icon { margin-left: 3px; font-size: 11px; font-weight: bold; color: #cbd5e1; }
        
        .filterable-cell { cursor: pointer; transition: color 0.15s ease-in-out; }
        .filterable-cell:hover { color: var(--ami-supplier) !important; text-decoration: underline !important; }
        
        .avatar-box-ncc { width: 40px; height: 40px; background: #fef3c7; color: #b45309; display: flex; align-items: center; justify-content: center; border-radius: 10px; font-weight: 700; font-size: 1.1rem; }

        .search-container { position: relative; }
        .search-container i { position: absolute; left: 20px; top: 13px; color: #adb5bd; }
        .search-box { border-radius: 50px; padding-left: 50px; border: 2px solid #eee; height: 48px; transition: 0.3s; }
        .search-box:focus { border-color: var(--ami-supplier); box-shadow: none; }
        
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

        /* Dán cố định Header Bảng NCC bao gồm cả Hàng Lọc Cột */
        .table thead tr:nth-child(1) th {
            position: sticky;
            top: 0;
            z-index: 12;
            background: #fffbe0;
            color: #78350f;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 12px 8px;
            border-bottom: 1px solid #fef3c7;
        }

        .table thead tr.column-search-row th {
            position: sticky;
            top: 42px; /* Dưới hàng tiêu đề chính */
            z-index: 11;
            background: #fffdf2;
            padding: 6px 6px;
            border-bottom: 2px solid #fde68a;
        }

        /* Style các ô input lọc theo từng cột dành cho Nhà Cung Cấp */
        .col-search-input {
            width: 100%;
            font-size: 11px;
            padding: 4px 8px;
            border-radius: 6px;
            border: 1px solid #fcd34d;
            background-color: #ffffff;
            transition: all 0.2s;
        }
        .col-search-input:focus {
            border-color: var(--ami-supplier);
            outline: none;
            box-shadow: 0 0 0 2px rgba(217, 119, 6, 0.15);
            background-color: #fff;
        }
        .col-search-input::placeholder {
            color: #d97706;
            opacity: 0.6;
            font-weight: 400;
        }

        .table tbody tr { transition: all 0.2s; }
        .table tbody tr:hover { background-color: #fffdf5; }

        .active-filter-badge {
            display: inline-flex;
            align-items: center;
            background-color: #fef3c7;
            color: #b45309;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid #fde68a;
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
                <h4 class="fw-bold text-dark mb-1 text-uppercase"><i class="bi bi-truck me-2 text-warning"></i> QUẢN LÝ NHÀ CUNG CẤP & ĐỐI TÁC VẬT TƯ</h4>
            </div>
            <div class="d-flex gap-2">
                <a href="add_customer.php?type=NCC" class="btn btn-warning text-dark rounded-pill px-4 fw-bold shadow-sm">
                    <i class="bi bi-plus-circle me-2"></i>THÊM NHÀ CUNG CẤP
                </a>
            </div>
        </div>

        <div class="customer-card p-3 mb-4">
            <div class="row g-3 align-items-center">
                <div class="col-md-7 search-container">
                    <i class="bi bi-search"></i>
                    <input type="text" id="searchSupplier" class="form-control search-box" placeholder="Tìm kiếm tổng hợp toàn bộ bảng nhà cung cấp...">
                </div>
                <div class="col-md-5 text-end pe-3">
                    <div id="filterStatusContainer" class="d-inline-block me-3 text-start" style="display: none !important;">
                        <span class="active-filter-badge">
                            <span id="filterLabel">Đang lọc...</span>
                            <span class="btn-close-filter" onclick="clearSmartFilter()">&times;</span>
                        </span>
                    </div>
                    <span class="text-muted small">ĐANG HIỂN THỊ:</span> 
                    <span class="h4 fw-bold text-warning ms-2" id="visibleCount"><?= $total_suppliers ?></span>
                    <span class="text-muted small ms-1">/ <span id="spanTotal"><?= $total_suppliers ?></span> Nhà cung cấp</span>
                </div>
            </div>
        </div>
    </div> 

    <div class="customer-card">
        <div class="table-responsive">
            <table class="table align-middle mb-0" id="supplierTable">
                <thead>
                    <!-- HÀNG 1: TIÊU ĐỀ CỘT & SẮP XẾP -->
                    <tr>
                        <th class="ps-4 sortable-header" data-sort-col="0">Mã & Tên Nhà Cung Cấp <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="1">Hạn Mức & Điều Khoản Nợ <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="2">SĐT Liên Hệ / Kho <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="3">Mã Số Thuế <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="4">Địa Chỉ ĐKKD <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="5">Nhân Viên Phụ Trách <span class="sort-icon">↕</span></th>
                        <th class="sortable-header" data-sort-col="6" style="width: 140px;">Ghi Chú Vận Tư <span class="sort-icon">↕</span></th>
                        <th class="text-center" style="width: 100px;">Thao Tác</th>
                    </tr>

                    <!-- HÀNG 2: TÌM KIẾM TRỰC TIẾP TRÊN TỪNG CỘT -->
                    <tr class="column-search-row">
                        <th class="ps-4"><input type="text" class="col-search-input" data-col="0" placeholder="🔍 Lọc tên/Mã NCC..."></th>
                        <th><input type="text" class="col-search-input" data-col="1" placeholder="🔍 Lọc hạn mức/ĐK..."></th>
                        <th><input type="text" class="col-search-input" data-col="2" placeholder="🔍 Lọc SĐT..."></th>
                        <th><input type="text" class="col-search-input" data-col="3" placeholder="🔍 Lọc MST..."></th>
                        <th><input type="text" class="col-search-input" data-col="4" placeholder="🔍 Lọc địa chỉ..."></th>
                        <th><input type="text" class="col-search-input" data-col="5" placeholder="🔍 Lọc phụ trách..."></th>
                        <th><input type="text" class="col-search-input" data-col="6" placeholder="🔍 Lọc ghi chú..."></th>
                        <th class="text-center">
                            <button type="button" class="btn btn-xs btn-outline-warning text-dark py-0 px-2 rounded-3" style="font-size: 10px;" onclick="clearAllColSearch()" title="Xóa tất cả bộ lọc cột">Xóa</button>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($suppliers as $original_index => $s): 
                        $loai_dk = $s['loai_dieu_khoan'] ?? 'THEO_NGAY';
                        $text_dieu_khoan = '';
                        if ($loai_dk === 'THEO_NGAY') {
                            $text_dieu_khoan = 'Nợ ' . ($s['so_ngay_no'] ?? 30) . ' ngày';
                        } else if ($loai_dk === 'CHOT_CUOI_THANG') {
                            $text_dieu_khoan = 'EOM (+' . ($s['so_ngay_gia_han'] ?? 0) . 'n)';
                        } else if ($loai_dk === 'CHOT_NGAY_CO_DINH') {
                            $text_dieu_khoan = 'Chốt ngày ' . ($s['ngay_chot_so'] ?? 25) . ' (+' . ($s['so_ngay_gia_han'] ?? 0) . 'n)';
                        } else if ($loai_dk === 'THANH_TOAN_NGAY') {
                            $text_dieu_khoan = 'Thanh toán ngay';
                        }
                    ?>
                    <tr data-client-id="<?= htmlspecialchars($s['ma_kh'], ENT_QUOTES, 'UTF-8') ?>" data-original-order="<?= $original_index ?>">
                        <!-- Cột 0: Tên & Mã NCC -->
                        <td class="ps-4">
                            <div class="d-flex align-items-center">
                                <div class="avatar-box-ncc me-3"><?= mb_substr($s['ten_khach_hang'], 0, 1, 'UTF-8') ?></div>
                                <div>
                                    <div class="fw-bold text-dark mb-1 filterable-cell" data-filter-type="name" data-value="<?= htmlspecialchars($s['ten_khach_hang'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($s['ten_khach_hang'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <small class="text-muted font-monospace filterable-cell me-1" style="font-size: 10px;" data-filter-type="id" data-value="<?= htmlspecialchars($s['ma_kh'], ENT_QUOTES, 'UTF-8') ?>">Mã NCC: <?= htmlspecialchars($s['ma_kh'], ENT_QUOTES, 'UTF-8') ?></small>
                                </div>
                            </div>
                        </td>
                        <!-- Cột 1: Hạn mức & Điều khoản nợ -->
                        <td>
                            <div class="small">
                                <span class="fw-bold text-danger" data-value="<?= $s['no_toi_da'] ?? 0 ?>"><?= isset($s['no_toi_da']) && $s['no_toi_da'] > 0 ? number_format($s['no_toi_da']) . 'đ' : 'Không giới hạn' ?></span>
                                <div class="text-muted font-monospace" style="font-size: 10px;" data-value="<?= htmlspecialchars($text_dieu_khoan, ENT_QUOTES, 'UTF-8') ?>">
                                    <i class="bi bi-clock-history me-1"></i><?= htmlspecialchars($text_dieu_khoan, ENT_QUOTES, 'UTF-8') ?>
                                </div>
                            </div>
                        </td>
                        <!-- Cột 2: SĐT -->
                        <td>
                            <?php if(!empty($s['sdt_kho'])): ?>
                                <a href="tel:<?= htmlspecialchars($s['sdt_kho'], ENT_QUOTES, 'UTF-8') ?>" class="text-warning-emphasis fw-semibold text-decoration-none font-monospace small" data-value="<?= htmlspecialchars($s['sdt_kho'], ENT_QUOTES, 'UTF-8') ?>">
                                    <i class="bi bi-telephone me-1"></i><?= htmlspecialchars($s['sdt_kho'], ENT_QUOTES, 'UTF-8') ?>
                                </a>
                            <?php else: ?>
                                <span class="text-muted small" data-value="">---</span>
                            <?php endif; ?>
                        </td>
                        <!-- Cột 3: MST -->
                        <td><code class="text-dark small fw-bold filterable-cell" data-filter-type="mst" data-value="<?= htmlspecialchars($s['ma_so_thue'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($s['ma_so_thue'] ?: '---', ENT_QUOTES, 'UTF-8') ?></code></td>
                        <!-- Cột 4: Địa chỉ ĐKKD -->
                        <td>
                            <div class="text-muted text-truncate filterable-cell" style="max-width: 220px; font-size: 11px;" title="<?= htmlspecialchars($s['dia_chi_dkkd'], ENT_QUOTES, 'UTF-8') ?>" data-filter-type="address" data-value="<?= htmlspecialchars($s['dia_chi_dkkd'], ENT_QUOTES, 'UTF-8') ?>">
                                <i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($s['dia_chi_dkkd'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </td>
                        <!-- Cột 5: Phụ trách -->
                        <td>
                            <span class="badge bg-light text-secondary border fw-normal filterable-cell" data-filter-type="sales" data-value="<?= htmlspecialchars($s['nvbh'] ?: 'Hệ thống', ENT_QUOTES, 'UTF-8') ?>">
                                <i class="bi bi-person me-1"></i><?= htmlspecialchars($s['nvbh'] ?: 'Hệ thống', ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </td>
                        <!-- Cột 6: Ghi chú vận tư -->
                        <td>
                            <div class="text-secondary text-truncate small fw-semibold" style="max-width: 130px;" title="<?= htmlspecialchars($s['ghi_chu'] ?? '', ENT_QUOTES, 'UTF-8') ?>" data-value="<?= htmlspecialchars($s['ghi_chu'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <?= !empty($s['ghi_chu']) ? htmlspecialchars($s['ghi_chu'], ENT_QUOTES, 'UTF-8') : '<span class="text-muted fw-normal">---</span>' ?>
                            </div>
                        </td>
                        <!-- Cột 7: Thao tác -->
                        <td class="text-center pe-4">
                            <div class="d-flex justify-content-center gap-2">
                                <a href="customer_edit.php?id=<?= htmlspecialchars($s['ma_kh'], ENT_QUOTES, 'UTF-8') ?>" class="btn-action btn btn-outline-warning btn-edit-trigger" title="Sửa thông tin NCC">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <button type="button" onclick="deleteConfirm('<?= htmlspecialchars($s['ma_kh'], ENT_QUOTES, 'UTF-8') ?>')" class="btn-action btn btn-outline-danger" title="Xóa nhà cung cấp">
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

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bundle.min.js"></script>

<script>
let smartFilter = { type: null, value: "" };

// HÀM LỌC TỔNG HỢP (TÌM KIẾM TỔNG + SMART FILTER + LỌC THEO TỪNG CỘT)
function filterTable() {
    const searchVal = document.getElementById('searchSupplier').value.toLowerCase().trim();
    const rows = document.querySelectorAll('#supplierTable tbody tr');
    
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
        let matchesSearch = text.includes(searchVal);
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

        if (matchesSearch && matchesSmart && matchesColumns) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    document.getElementById('visibleCount').innerText = visibleCount;
}

// XÓA TẤT CẢ BỘ LỌC CỘT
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
        case 'id': typeLabel = "Mã NCC"; break;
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

    $('.sortable-header').on('click', function() {
        const colIndex = $(this).data('sort-col');
        const table = $('#supplierTable');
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

    $(document).on('input', '.col-search-input', function() {
        filterTable();
    });

    $(document).on('click', '.filterable-cell', function(e) {
        if ($(e.target).closest('a, button').length > 0) return;
        const type = $(this).data('filter-type');
        const value = $(this).data('value');
        const labelName = $(this).text().replace('Mã NCC:', '').trim();
        activateSmartFilter(type, value, labelName);
    });
    
    if(document.getElementById('searchSupplier')) {
        document.getElementById('searchSupplier').addEventListener('input', filterTable);
    }
});

// Cập nhật đường dẫn xóa trỏ trực tiếp sang delete_customer.php kèm type=NCC
window.deleteConfirm = function(maNCC) {
    if(confirm("Xác nhận ngừng hợp tác và xóa nhà cung cấp [" + maNCC + "]? Hệ thống sẽ tự động dọn sạch công nợ và dữ liệu liên quan.")) {
        window.location.href = "process_delete_customer.php?id=" + encodeURIComponent(maNCC) + "&type=NCC";
    }
};
</script>
</body>
</html>