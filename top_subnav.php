<?php
/**
 * HỆ THỐNG AMIBOND ERP - TOP SUB-NAVBAR (MENU PHỤ NẰM NGANG)
 * Tự động nhận diện nhóm menu hiện tại và hiển thị thanh thao tác nhanh ở trên đầu trang.
 */
$current_uri = $_SERVER['REQUEST_URI'];

// Khai báo cấu hình các Submenu theo Nhóm
$subnav_groups = [
    'cong_thuc' => [
        'icon'  => 'bi-diagram-3-fill',
        'links' => [
            ['title' => 'Thêm NVL mới', 'url' => BASE_URL . 'add_material.php', 'path' => 'add_material.php', 'icon' => 'bi-box-seam-fill'],
            ['title' => 'Danh sách NVL', 'url' => BASE_URL . 'material_management.php', 'path' => 'material_management.php', 'icon' => 'bi-list-stars'],
            ['title' => 'Tạo/Sửa công thức', 'url' => BASE_URL . 'manage_recipe.php', 'path' => 'manage_recipe.php', 'icon' => 'bi-diagram-3-fill'],
        ]
    ],
    'san_xuat' => [
        'icon'  => 'bi-gear-wide-connected',
        'links' => [
            ['title' => 'Lập lệnh sản xuất', 'url' => BASE_URL . 'production_order.php', 'path' => 'production_order.php', 'icon' => 'bi-printer-fill'],
            ['title' => 'Lập lịch sản xuất', 'url' => BASE_URL . 'production_scheduling.php', 'path' => 'production_scheduling.php', 'icon' => 'bi-calendar4-range'],
            ['title' => 'Lịch sử sản xuất', 'url' => BASE_URL . 'production_history.php', 'path' => 'production_history.php', 'icon' => 'bi-clock-history'],
        ]
    ],
    'quan_ly_kho' => [
        'icon'  => 'bi-boxes',
        'links' => [
            ['title' => 'Hàng hóa', 'url' => BASE_URL . 'ql_kho/item_list.php', 'path' => 'item_list.php', 'icon' => 'bi-bank'],
            ['title' => 'Xác nhận xuất kho', 'url' => BASE_URL . 'ql_kho/danhsach_xuatkho.php', 'path' => 'danhsach_xuatkho.php', 'icon' => 'bi-box2'],
            ['title' => 'Thành phẩm', 'url' => BASE_URL . 'ql_kho/quanly_thanhpham.php', 'path' => 'quanly_thanhpham.php', 'icon' => 'bi-box2'],
            ['title' => 'Bán Thành phẩm', 'url' => BASE_URL . 'ql_kho/btp_control_center.php', 'path' => 'btp_control_center.php', 'icon' => 'bi-box2'],
            ['title' => 'Bao bì', 'url' => BASE_URL . 'ql_kho/manage_packaging.php', 'path' => 'manage_packaging.php', 'icon' => 'bi-archive-fill'],
            ['title' => 'Hàng cần xử lý', 'url' => BASE_URL . 'hang_xu_ly/quanly_canxuly.php', 'path' => 'quanly_canxuly.php', 'icon' => 'bi-printer-fill'],
            ['title' => 'Nguyên liệu', 'url' => BASE_URL . 'kho_nl/quanly_nguyenlieu.php', 'path' => 'quanly_nguyenlieu.php', 'icon' => 'bi-printer-fill'],
            ['title' => 'Kho R&D', 'url' => BASE_URL . 'kho_rd/dashboard_rd.php', 'path' => 'dashboard_rd.php', 'icon' => 'bi-printer-fill'],
            ['title' => 'Chốt kho', 'url' => BASE_URL . 'chot_kho/phieu_kiem_kho.php', 'path' => 'phieu_kiem_kho.php', 'icon' => 'bi-printer-fill'],
            ['title' => 'Đối soát trừ kho', 'url' => BASE_URL . 'review_stock_issue.php', 'path' => 'review_stock_issue.php', 'icon' => 'bi-printer-fill'],
        ]
    ],
    'mua_hang' => [
        'icon'  => 'bi-cart-plus-fill',
        'links' => [
            ['title' => 'Mua NVL', 'url' => BASE_URL . 'ql_kho/mua_hang.php', 'path' => 'mua_hang.php', 'icon' => 'bi-cart-check'],
            ['title' => 'Quản lý giá NCC', 'url' => BASE_URL . 'bao_gia/supplier_prices.php', 'path' => 'supplier_prices.php', 'icon' => 'bi-tags-fill'],
            ['title' => 'Nhập mẫu thử NCC', 'url' => BASE_URL . 'ql_kho/manage_supplier_samples.php', 'path' => 'manage_supplier_samples.php', 'icon' => 'bi-vial-fill'],
            ['title' => 'Nhật ký mẫu NCC', 'url' => BASE_URL . 'ql_kho/supplier_sample_history.php', 'path' => 'supplier_sample_history.php', 'icon' => 'bi-journal-check'],
            ['title' => 'Công nợ phải trả', 'url' => BASE_URL . 'cong_no/danh_sach_no_ncc.php', 'path' => 'danh_sach_no_ncc.php', 'icon' => 'bi-calendar4-range'],      
            ['title' => 'Trả tiền NCC', 'url' => 'javascript:moCuaSoThanhToanGlobal();', 'path' => 'thanh_toan_ncc.php', 'icon' => 'bi-cash-coin'],
        ]
    ],
    'ban_hang' => [
        'icon'  => 'bi-basket-fill',
        'links' => [
            ['title' => 'Bán hàng', 'url' => BASE_URL . 'ql_kho/sales_export.php', 'path' => 'sales_export.php', 'icon' => 'bi-basket'],
            ['title' => 'Gửi mẫu', 'url' => BASE_URL . 'ql_kho/lap_phieu_xuat_mau.php', 'path' => 'lap_phieu_xuat_mau.php', 'icon' => 'bi-send-fill'],
            ['title' => 'Hàng trả về', 'url' => BASE_URL . 'ql_kho/lap_phieu_nhap_tra_hang.php', 'path' => 'lap_phieu_nhap_tra_hang.php', 'icon' => 'bi-arrow-return-left'],
            ['title' => 'Công nợ phải thu', 'url' => BASE_URL . 'cong_no/danh_sach_no.php', 'path' => 'danh_sach_no.php', 'icon' => 'bi-calendar4-range'],
        ]
    ],
    'gia_nl' => [
        'icon'  => 'bi-cash-stack',
        'links' => [
            ['title' => 'Nhập giá NL mới', 'url' => BASE_URL . 'input.php?filter=no_price', 'path' => 'filter=no_price', 'icon' => 'bi-cash-stack'],
            ['title' => 'Cập nhật giá cũ', 'url' => BASE_URL . 'input.php', 'path' => 'input.php', 'icon' => 'bi-arrow-repeat'],
        ]
    ],
    'quan_ly_gia' => [
        'icon'  => 'bi-calculator-fill',
        'links' => [
            ['title' => 'Xem giá thành phẩm', 'url' => BASE_URL . 'get_quote.php', 'path' => 'get_quote.php', 'icon' => 'bi-calculator-fill'],
            ['title' => 'Dự đoán giá (Sandbox)', 'url' => BASE_URL . 'test_price_sandbox.php', 'path' => 'test_price_sandbox.php', 'icon' => 'bi-cpu-fill'],
            ['title' => 'Lịch sử giá', 'url' => BASE_URL . 'recipe_price_history.php', 'path' => 'recipe_price_history.php', 'icon' => 'bi-clock-history'],
            ['title' => 'Điều chỉnh chi phí', 'url' => BASE_URL . 'ql_gia/price_management.php', 'path' => 'price_management.php', 'icon' => 'bi-tags-fill'],
        ]
    ],
    'khach_hang' => [
        'icon'  => 'bi-people-fill',
        'links' => [
            ['title' => 'Xem giá nhanh', 'url' => BASE_URL . 'bao_gia/check_gia.php', 'path' => 'check_gia.php', 'icon' => 'bi-file-earmark-spreadsheet-fill'],
            ['title' => 'Báo giá', 'url' => BASE_URL . 'bao_gia/create_quote.php', 'path' => 'create_quote.php', 'icon' => 'bi-file-earmark-spreadsheet-fill'],
            ['title' => 'Lịch sử báo giá', 'url' => BASE_URL . 'bao_gia/quote_history.php', 'path' => 'quote_history.php', 'icon' => 'bi-file-earmark-spreadsheet-fill'],
            ['title' => 'Khách hàng tiềm năng', 'url' => BASE_URL . 'khach_hang/potential_customers.php', 'path' => 'potential_customers.php', 'icon' => 'bi-funnel-fill'],
            ['title' => 'Khách hàng đang bán', 'url' => BASE_URL . 'khach_hang/customers.php', 'path' => 'customers.php', 'icon' => 'bi-person-check-fill'],
            ['title' => 'Nhà cung cấp', 'url' => BASE_URL . 'khach_hang/supplier_list.php', 'path' => 'supplier_list.php', 'icon' => 'bi-person-check-fill'],
            ['title' => 'Mã hàng đang bán', 'url' => BASE_URL . 'sp_dangban/product_distribution.php', 'path' => 'product_distribution.php', 'icon' => 'bi-person-check-fill'],
        ]
    ],
];

// Tìm nhóm đang active
$active_group = null;
foreach ($subnav_groups as $group_key => $group) {
    foreach ($group['links'] as $link) {
        if (strpos($current_uri, $link['path']) !== false) {
            $active_group = $group;
            break 2;
        }
    }
}
?>

<?php if ($active_group): ?>
<div class="top-subnav-wrapper bg-white border-bottom shadow-sm py-2 px-3 mb-3">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        
        <!-- TIÊU ĐỀ NHÓM -->
        <div class="top-subnav-title d-flex align-items-center text-dark fw-bold pe-3 border-end">
            <i class="bi <?= $active_group['icon'] ?> text-primary me-2 fs-5"></i>
        </div>

        <!-- DANH SÁCH MENU NẰM NGANG -->
        <div class="top-subnav-links d-flex align-items-center gap-1 flex-grow-1 overflow-x-auto py-1">
            <?php foreach ($active_group['links'] as $link): 
                $isActive = strpos($current_uri, $link['path']) !== false ? 'active' : '';
            ?>
                <a href="<?= $link['url'] ?>" class="btn btn-sm top-subnav-btn <?= $isActive ?>">
                    <i class="bi <?= $link['icon'] ?> me-1"></i> <?= $link['title'] ?>
                </a>
            <?php endforeach; ?>
        </div>

    </div>
</div>

<!-- KHUNG MODAL GLOBAL CHỨA TRANG THANH_TOAN_NCC.PHP -->
<div id="globalPaymentModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center;">
    <div style="width: 1150px; max-width: 95vw; height: 800px; max-height: 95vh; background: #c2d9f3; border: 1px solid #003366; border-radius: 4px; box-shadow: 0 5px 25px rgba(0,0,0,0.5); display: flex; flex-direction: column; overflow: hidden; resize: both;">
        <div style="background: linear-gradient(to bottom, #2b5895, #123362); color: #fff; padding: 6px 12px; font-weight: bold; font-size: 12px; display: flex; justify-content: space-between; align-items: center;">
            <span><i class="fa-solid fa-file-invoice-dollar me-1"></i> Trả tiền nhà cung cấp - CÔNG TY TNHH AMIBOND</span>
            <button type="button" class="btn-close btn-close-white btn-sm" onclick="dongCuaSoThanhToanGlobal()" style="font-size: 10px; cursor: pointer;"></button>
        </div>
        <iframe id="globalPaymentIframe" src="" style="width:100%; height:100%; border:none; background:#dceafb;"></iframe>
    </div>
</div>

<script>
function moCuaSoThanhToanGlobal(maNcc = '') {
    let url = '<?= BASE_URL ?>cong_no/thanh_toan_ncc.php';
    if (maNcc) {
        url += '?ma_ncc=' + encodeURIComponent(maNcc);
    }
    document.getElementById('globalPaymentIframe').src = url;
    document.getElementById('globalPaymentModal').style.display = 'flex';
}

function dongCuaSoThanhToanGlobal() {
    document.getElementById('globalPaymentModal').style.display = 'none';
    document.getElementById('globalPaymentIframe').src = '';
    if (typeof reloadPage === 'function') {
        reloadPage();
    } else {
        window.location.reload();
    }
}
</script>

<style>
/* CSS CHO TOP SUBNAVBAR */
.top-subnav-wrapper {
    position: sticky;
    top: 0;
    z-index: 99;
    background: #ffffff;
}
.top-subnav-links::-webkit-scrollbar {
    height: 4px;
}
.top-subnav-links::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 4px;
}
.top-subnav-btn {
    background-color: #f8fafc;
    color: #475569;
    border: 1px solid #e2e8f0;
    font-size: 0.82rem;
    font-weight: 600;
    white-space: nowrap;
    border-radius: 6px;
    padding: 5px 12px;
    transition: all 0.15s ease-in-out;
}
.top-subnav-btn:hover {
    background-color: #e0f2fe;
    color: #0284c7;
    border-color: #bae6fd;
}
.top-subnav-btn.active {
    background-color: #0284c7 !important;
    color: #ffffff !important;
    border-color: #0284c7 !important;
    box-shadow: 0 2px 4px rgba(2, 132, 199, 0.25);
}
</style>
<?php endif; ?>