<?php 
/**
 * HỆ THỐNG AMIBOND ERP - SIDEBAR ĐA CẤP SỬA LỖI TOGGLE VÀ LOGO
 * Cập nhật: Tách riêng Mua hàng & Bán hàng thành 2 mục độc lập.
 */
$current_uri = $_SERVER['REQUEST_URI']; 
$role = $_SESSION['role'] ?? ''; 
$fullname = $_SESSION['fullname'] ?? 'Người dùng';

// Hàm hỗ trợ kiểm tra Active link
function isActive($path, $current_uri) {
    return strpos($current_uri, $path) !== false ? 'active' : '';
}

// Hàm kiểm tra nhóm menu active
function isGroupActive($paths, $current_uri) {
    foreach ($paths as $path) {
        if (strpos($current_uri, $path) !== false) return true;
    }
    return false;
}

// Map màu sắc cho từng chức vụ
$role_badges = [
    'admin'    => ['bg' => 'bg-danger', 'label' => 'Quản trị viên'],
    'ke_toan'  => ['bg' => 'bg-success', 'label' => 'Kế toán'],
    'ketoan'   => ['bg' => 'bg-success', 'label' => 'Kế toán'],
    'san_xuat' => ['bg' => 'bg-primary', 'label' => 'Sản xuất'],
    'kho'      => ['bg' => 'bg-warning text-dark', 'label' => 'Thủ kho']
];
$current_badge = $role_badges[$role] ?? ['bg' => 'bg-secondary', 'label' => 'Nhân viên'];
?>

<div class="sidebar shadow-sm">
    <!-- BRAND LOGO ĐƯỢC CHUẨN HÓA SẮC NÉT (DÙNG SVG) -->
    <a href="<?= BASE_URL ?>index.php" class="brand-logo text-decoration-none py-3 px-3 d-flex align-items-center justify-content-center">
        <div class="logo-icon-box me-2">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 1L3 5V11C3 16.55 6.84 21.74 12 23C17.16 21.74 21 16.55 21 11V5L12 1ZM10 15.5L6 11.5L7.41 10.09L10 12.67L16.59 6.08L18 7.5L10 15.5Z" fill="white"/>
            </svg>
        </div>
        <div class="brand-text d-flex align-items-center">
            <span class="brand-name">AMIBOND</span>
            <span class="brand-tag">ERP</span>
        </div>
    </a>

    <!-- USER PROFILE BOX -->
    <div class="user-profile-box mx-2 mb-2 p-2 rounded bg-light border d-flex align-items-center">
        <div class="avatar-circle me-2 bg-primary text-white d-flex align-items-center justify-content-center fw-bold shadow-sm">
            <?= mb_substr($fullname, 0, 1) ?>
        </div>
        <div class="overflow-hidden me-auto">
            <div class="fw-bold text-dark text-truncate small" title="<?= $fullname ?>"><?= $fullname ?></div>
            <span class="badge <?= $current_badge['bg'] ?>" style="font-size: 0.65rem;">
                <?= $current_badge['label'] ?>
            </span>
        </div>
    </div>

    <!-- Ô TÌM KIẾM MENU NHANH -->
    <div class="px-2 mb-2">
        <div class="input-group input-group-sm">
            <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-muted"></i></span>
            <input type="text" id="menuSearch" class="form-control border-start-0" placeholder="Tìm chức năng..." onkeyup="filterMenu()">
        </div>
    </div>
    
    <!-- KHU VỰC DANH SÁCH MENU (SCROLLABLE) -->
    <div class="sidebar-scroll-area px-2">
        <div class="menu-container">

            <!-- 1. QUẢN LÝ CÔNG THỨC -->
            <?php if ($role == 'san_xuat' || $role == 'admin'): 
                $group_ct = ['add_material.php', 'material_management.php', 'manage_recipe.php', 'recipe_detail.php'];
                $isOpenCT = isGroupActive($group_ct, $current_uri);
            ?>
            <div class="menu-group mb-1">
                <button class="menu-toggle-btn <?= $isOpenCT ? 'open' : '' ?>" onclick="toggleSubMenu(this)">
                    <span><i class="bi bi-diagram-3-fill text-primary me-2"></i> 1. Quản Lý Công Thức</span>
                    <i class="bi bi-chevron-down arrow-icon"></i>
                </button>
                <div class="submenu-box" style="display: <?= $isOpenCT ? 'block' : 'none' ?>;">
                    <nav class="nav flex-column gap-1 py-1 ps-2">
                        <a class="nav-link" href="<?= BASE_URL ?>#" data-bs-toggle="modal" data-bs-target="#modalAddProduct">
                            <i class="bi bi-file-earmark-plus-fill me-2"></i>Thêm mã hàng mới
                        </a>
                        <a class="nav-link <?= isActive('add_material.php', $current_uri) ?>" href="<?= BASE_URL ?>add_material.php">
                            <i class="bi bi-box-seam-fill me-2"></i>Thêm nguyên liệu mới
                        </a>
                        <a class="nav-link <?= isActive('material_management.php', $current_uri) ?>" href="<?= BASE_URL ?>material_management.php">
                            <i class="bi bi-list-stars me-2"></i>Danh sách NVL
                        </a>
                        <a class="nav-link <?= (strpos($current_uri, 'manage_recipe.php') !== false || strpos($current_uri, 'recipe_detail.php') !== false) ? 'active' : '' ?>" href="<?= BASE_URL ?>manage_recipe.php">
                            <i class="bi bi-diagram-3-fill me-2"></i>Tạo/Sửa công thức
                        </a>
                    </nav>
                </div>
            </div>
            <?php endif; ?>

            <!-- 2. QUẢN LÝ SẢN XUẤT -->
            <?php if ($role == 'san_xuat' || $role == 'admin'): 
                $group_sx = ['production_order.php', 'production_scheduling.php', 'production_history.php'];
                $isOpenSX = isGroupActive($group_sx, $current_uri);
            ?>
            <div class="menu-group mb-1">
                <button class="menu-toggle-btn <?= $isOpenSX ? 'open' : '' ?>" onclick="toggleSubMenu(this)">
                    <span><i class="bi bi-gear-wide-connected text-primary me-2"></i> 2. Quản Lý Sản Xuất</span>
                    <i class="bi bi-chevron-down arrow-icon"></i>
                </button>
                <div class="submenu-box" style="display: <?= $isOpenSX ? 'block' : 'none' ?>;">
                    <nav class="nav flex-column gap-1 py-1 ps-2">
                        <a class="nav-link <?= isActive('production_order.php', $current_uri) ?>" href="<?= BASE_URL ?>production_order.php">
                            <i class="bi bi-printer-fill me-2"></i>Lập lệnh sản xuất
                        </a>
                        <a class="nav-link <?= isActive('production_scheduling.php', $current_uri) ?>" href="<?= BASE_URL ?>production_scheduling.php">
                            <i class="bi bi-calendar4-range me-2"></i>Lập lịch sản xuất
                        </a>
                        <a class="nav-link <?= isActive('production_history.php', $current_uri) ?>" href="<?= BASE_URL ?>production_history.php">
                            <i class="bi bi-clock-history me-2"></i>Lịch sử sản xuất
                        </a>
                    </nav>
                </div>
            </div>
            <?php endif; ?>

            <!-- 3. QUẢN LÝ KHO -->
            <?php if ($role == 'kho' || $role == 'admin' || $role == 'san_xuat'): 
                $group_kho = ['item_list.php', 'danhsach_xuatkho.php', 'quanly_thanhpham.php', 'btp_control_center.php', 'manage_packaging.php', 'quanly_canxuly.php', 'quanly_nguyenlieu.php', 'dashboard_rd.php', 'phieu_kiem_kho.php', 'review_stock_issue.php'];
                $isOpenKho = isGroupActive($group_kho, $current_uri);
            ?>
            <div class="menu-group mb-1">
                <button class="menu-toggle-btn <?= $isOpenKho ? 'open' : '' ?>" onclick="toggleSubMenu(this)">
                    <span><i class="bi bi-boxes text-warning me-2"></i> 3. Quản Lý Kho</span>
                    <i class="bi bi-chevron-down arrow-icon"></i>
                </button>
                <div class="submenu-box" style="display: <?= $isOpenKho ? 'block' : 'none' ?>;">
                    <nav class="nav flex-column gap-1 py-1 ps-2">
                        <a class="nav-link <?= isActive('item_list.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_kho/item_list.php">
                            <i class="bi bi-bank me-2"></i>Quản lý hàng hóa
                        </a>
                        <a class="nav-link <?= isActive('danhsach_xuatkho.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_kho/danhsach_xuatkho.php">
                            <i class="bi bi-box2 me-2"></i>Xác nhận xuất kho
                        </a>
                        <a class="nav-link <?= isActive('xac_nhan_nhap_kho.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_kho/xac_nhan_nhap_kho.php">
                            <i class="bi bi-box2 me-2"></i>Xác nhận nhập kho
                        </a>
                        <a class="nav-link <?= isActive('quanly_thanhpham.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_kho/quanly_thanhpham.php">
                            <i class="bi bi-box2 me-2"></i>Thành phẩm
                        </a>
                        <a class="nav-link <?= isActive('btp_control_center.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_kho/btp_control_center.php">
                            <i class="bi bi-box2 me-2"></i>Bán Thành phẩm
                        </a>
                        <a class="nav-link <?= isActive('manage_packaging.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_kho/manage_packaging.php">
                            <i class="bi bi-archive-fill me-2"></i>Quản lý bao bì
                        </a>
                        <a class="nav-link <?= isActive('quanly_canxuly.php', $current_uri) ?>" href="<?= BASE_URL ?>hang_xu_ly/quanly_canxuly.php">
                            <i class="bi bi-printer-fill me-2"></i>Hàng cần xử lý
                        </a>
                        <a class="nav-link <?= isActive('quanly_nguyenlieu.php', $current_uri) ?>" href="<?= BASE_URL ?>kho_nl/quanly_nguyenlieu.php">
                            <i class="bi bi-printer-fill me-2"></i>Quản lý nguyên liệu
                        </a>
                        <a class="nav-link <?= isActive('dashboard_rd.php', $current_uri) ?>" href="<?= BASE_URL ?>kho_rd/dashboard_rd.php">
                            <i class="bi bi-printer-fill me-2"></i>Quản lý kho R&D
                        </a>
                        <a class="nav-link <?= isActive('phieu_kiem_kho.php', $current_uri) ?>" href="<?= BASE_URL ?>chot_kho/phieu_kiem_kho.php">
                            <i class="bi bi-printer-fill me-2"></i>Chốt kho
                        </a>
                        <a class="nav-link <?= isActive('review_stock_issue.php', $current_uri) ?>" href="<?= BASE_URL ?>review_stock_issue.php">
                            <i class="bi bi-printer-fill me-2"></i>Đối soát trừ kho
                        </a>
                        <a class="nav-link <?= isActive('baocao_nhap_xuat_ton.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_kho/baocao_nhap_xuat_ton.php">
                            <i class="bi bi-printer-fill me-2"></i>Báo cáo xuất/nhập kho TP
                        </a>
                    </nav>
                </div>
            </div>
            <?php endif; ?>

            <!-- 4. QUẢN LÝ MUA HÀNG (TÁCH RIÊNG) -->
            <?php if ($role == 'kho' || $role == 'admin' || $role == 'san_xuat' || $role == 'ke_toan' || $role == 'ketoan'): 
                $group_mh = ['mua_hang.php', 'supplier_prices.php', 'danh_sach_no_ncc.php'];
                $isOpenMH = isGroupActive($group_mh, $current_uri);
            ?>
            <div class="menu-group mb-1">
                <button class="menu-toggle-btn <?= $isOpenMH ? 'open' : '' ?>" onclick="toggleSubMenu(this)">
                    <span><i class="bi bi-cart-plus-fill text-danger me-2"></i> 4. Quản Lý Mua Hàng</span>
                    <i class="bi bi-chevron-down arrow-icon"></i>
                </button>
                <div class="submenu-box" style="display: <?= $isOpenMH ? 'block' : 'none' ?>;">
                    <nav class="nav flex-column gap-1 py-1 ps-2">
                        <a class="nav-link <?= isActive('mua_hang.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_kho/mua_hang.php">
                            <i class="bi bi-cart-check me-2"></i>Mua NVL
                        </a>
                        <a class="nav-link <?= isActive('supplier_prices.php', $current_uri) ?>" href="<?= BASE_URL ?>bao_gia/supplier_prices.php">
                            <i class="bi bi-tags-fill me-2"></i>Quản lý giá NCC
                        </a>
                        <a class="nav-link <?= isActive('danh_sach_no_ncc.php', $current_uri) ?>" href="<?= BASE_URL ?>cong_no/danh_sach_no_ncc.php">
                            <i class="bi bi-calendar4-range me-2"></i>Công nợ phải trả
                        </a>
                    </nav>
                </div>
            </div>
            <?php endif; ?>

            <!-- 5. QUẢN LÝ BÁN HÀNG (TÁCH RIÊNG) -->
            <?php if ($role == 'kho' || $role == 'admin' || $role == 'san_xuat' || $role == 'ke_toan' || $role == 'ketoan'): 
                $group_bh = ['sales_export.php', 'lap_phieu_xuat_mau.php', 'danh_sach_xuat_kho_ban_hang.php', 'danh_sach_xuat_mau.php', 'lap_phieu_nhap_tra_hang.php', 'danh_sach_hang_tra_lai.php', 'danh_sach_no.php'];
                $isOpenBH = isGroupActive($group_bh, $current_uri);
            ?>
            <div class="menu-group mb-1">
                <button class="menu-toggle-btn <?= $isOpenBH ? 'open' : '' ?>" onclick="toggleSubMenu(this)">
                    <span><i class="bi bi-basket-fill text-success me-2"></i> 5. Quản Lý Bán Hàng</span>
                    <i class="bi bi-chevron-down arrow-icon"></i>
                </button>
                <div class="submenu-box" style="display: <?= $isOpenBH ? 'block' : 'none' ?>;">
                    <nav class="nav flex-column gap-1 py-1 ps-2">
                        <a class="nav-link <?= isActive('sales_export.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_kho/sales_export.php">
                            <i class="bi bi-basket me-2"></i>Bán hàng
                        </a>
                        <a class="nav-link <?= isActive('lap_phieu_xuat_mau.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_kho/lap_phieu_xuat_mau.php">
                            <i class="bi bi-send-fill me-2"></i>Gửi mẫu
                        </a>
                        <a class="nav-link <?= isActive('lap_phieu_nhap_tra_hang.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_kho/lap_phieu_nhap_tra_hang.php">
                            <i class="bi bi-arrow-return-left me-2"></i>Hàng trả về
                        </a>
                        <a class="nav-link <?= isActive('danh_sach_no.php', $current_uri) ?>" href="<?= BASE_URL ?>cong_no/danh_sach_no.php">
                            <i class="bi bi-calendar4-range me-2"></i>Công nợ phải thu
                        </a>
                    </nav>
                </div>
            </div>
            <?php endif; ?>

            <!-- 6. GIÁ NGUYÊN LIỆU (ADMIN) -->
            <?php if ($role == 'admin'): 
                $group_nl = ['input.php'];
                $isOpenNL = isGroupActive($group_nl, $current_uri);
            ?>
            <div class="menu-group mb-1">
                <button class="menu-toggle-btn <?= $isOpenNL ? 'open' : '' ?>" onclick="toggleSubMenu(this)">
                    <span><i class="bi bi-cash-stack text-danger me-2"></i> 6. Giá Nguyên Liệu</span>
                    <i class="bi bi-chevron-down arrow-icon"></i>
                </button>
                <div class="submenu-box" style="display: <?= $isOpenNL ? 'block' : 'none' ?>;">
                    <nav class="nav flex-column gap-1 py-1 ps-2">
                        <a class="nav-link <?= strpos($current_uri, 'filter=no_price') !== false ? 'active' : '' ?>" href="<?= BASE_URL ?>input.php?filter=no_price">
                            <i class="bi bi-cash-stack me-2"></i>Nhập giá NL mới
                        </a>
                        <a class="nav-link <?= (strpos($current_uri, 'input.php') !== false && strpos($current_uri, 'filter=no_price') === false) ? 'active' : '' ?>" href="<?= BASE_URL ?>input.php">
                            <i class="bi bi-arrow-repeat me-2"></i>Cập nhật giá cũ
                        </a>
                    </nav>
                </div>
            </div>
            <?php endif; ?>

            <!-- 7. QUẢN LÝ GIÁ (ADMIN) -->
            <?php if ($role == 'admin'): 
                $group_gia = ['get_quote.php', 'test_price_sandbox.php', 'recipe_price_history.php', 'price_management.php'];
                $isOpenGia = isGroupActive($group_gia, $current_uri);
            ?>
            <div class="menu-group mb-1">
                <button class="menu-toggle-btn <?= $isOpenGia ? 'open' : '' ?>" onclick="toggleSubMenu(this)">
                    <span><i class="bi bi-calculator-fill text-primary me-2"></i> 7. Quản Lý Giá</span>
                    <i class="bi bi-chevron-down arrow-icon"></i>
                </button>
                <div class="submenu-box" style="display: <?= $isOpenGia ? 'block' : 'none' ?>;">
                    <nav class="nav flex-column gap-1 py-1 ps-2">
                        <a class="nav-link <?= isActive('get_quote.php', $current_uri) ?>" href="<?= BASE_URL ?>get_quote.php">
                            <i class="bi bi-calculator-fill me-2"></i>Xem giá thành phẩm
                        </a>
                        <a class="nav-link <?= isActive('test_price_sandbox.php', $current_uri) ?>" href="<?= BASE_URL ?>test_price_sandbox.php">
                            <i class="bi bi-cpu-fill me-2"></i>Dự đoán giá (Sandbox)
                        </a>
                        <a class="nav-link <?= isActive('recipe_price_history.php', $current_uri) ?>" href="<?= BASE_URL ?>recipe_price_history.php">
                            <i class="bi bi-clock-history me-2"></i>Lịch sử giá
                        </a>
                        <a class="nav-link <?= isActive('price_management.php', $current_uri) ?>" href="<?= BASE_URL ?>ql_gia/price_management.php">
                            <i class="bi bi-tags-fill me-2"></i>Điều chỉnh chi phí
                        </a>
                    </nav>
                </div>
            </div>
            <?php endif; ?>

            <!-- 8. QUẢN LÝ KHÁCH HÀNG -->
            <?php if ($role == 'ke_toan' || $role == 'ketoan' || $role == 'admin'): 
                $group_kh = ['check_gia.php', 'create_quote.php', 'quote_history.php', 'potential_customers.php', 'customers.php', 'supplier_list.php', 'product_distribution.php'];
                $isOpenKH = isGroupActive($group_kh, $current_uri);
            ?>
            <div class="menu-group mb-1">
                <button class="menu-toggle-btn <?= $isOpenKH ? 'open' : '' ?>" onclick="toggleSubMenu(this)">
                    <span><i class="bi bi-people-fill text-info me-2"></i> 8. Quản Lý Khách Hàng</span>
                    <i class="bi bi-chevron-down arrow-icon"></i>
                </button>
                <div class="submenu-box" style="display: <?= $isOpenKH ? 'block' : 'none' ?>;">
                    <nav class="nav flex-column gap-1 py-1 ps-2">
                        <a class="nav-link <?= isActive('check_gia.php', $current_uri) ?>" href="<?= BASE_URL ?>bao_gia/check_gia.php">
                            <i class="bi bi-file-earmark-spreadsheet-fill me-2"></i>Xem giá nhanh
                        </a>
                        <a class="nav-link <?= isActive('create_quote.php', $current_uri) ?>" href="<?= BASE_URL ?>bao_gia/create_quote.php">
                            <i class="bi bi-file-earmark-spreadsheet-fill me-2"></i>Báo giá
                        </a>
                        <a class="nav-link <?= isActive('quote_history.php', $current_uri) ?>" href="<?= BASE_URL ?>bao_gia/quote_history.php">
                            <i class="bi bi-file-earmark-spreadsheet-fill me-2"></i>Lịch sử báo giá
                        </a>
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'potential_customers.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>khach_hang/potential_customers.php">
                            <i class="bi bi-funnel-fill text-warning me-2"></i>Khách hàng tiềm năng
                        </a>
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'customers.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>khach_hang/customers.php">
                            <i class="bi bi-person-check-fill text-success me-2"></i>Khách hàng đang bán
                        </a>
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'supplier_list.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>khach_hang/supplier_list.php">
                            <i class="bi bi-person-check-fill text-success me-2"></i>Nhà cung cấp
                        </a>
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'product_distribution.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>sp_dangban/product_distribution.php">
                            <i class="bi bi-person-check-fill text-success me-2"></i>Mã hàng đang bán
                        </a>
                    </nav>
                </div>
            </div>
            <?php endif; ?>

            <!-- 9. XUẤT EXCEL (ADMIN) -->
            <?php if ($role == 'admin'): 
                $group_excel = ['export_center.php'];
                $isOpenExcel = isGroupActive($group_excel, $current_uri);
            ?>
            <div class="menu-group mb-1">
                <button class="menu-toggle-btn <?= $isOpenExcel ? 'open' : '' ?>" onclick="toggleSubMenu(this)">
                    <span><i class="bi bi-file-earmark-excel-fill text-success me-2"></i> 9. Xuất Excel</span>
                    <i class="bi bi-chevron-down arrow-icon"></i>
                </button>
                <div class="submenu-box" style="display: <?= $isOpenExcel ? 'block' : 'none' ?>;">
                    <nav class="nav flex-column gap-1 py-1 ps-2">
                        <a class="nav-link <?= isActive('export_center.php', $current_uri) ?>" href="<?= BASE_URL ?>bao_gia/xuat_excel/export_center.php">
                            <i class="bi bi-calculator-fill me-2"></i>Xuất Excel
                        </a>
                    </nav>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>

    <!-- NÚT ĐĂNG XUẤT FOOTER -->
    <div class="mt-auto p-2 border-top">
        <a href="<?= BASE_URL ?>logout.php" class="btn btn-sm btn-outline-danger w-100 fw-bold rounded-pill">
            <i class="bi bi-box-arrow-left me-1"></i> Đăng xuất
        </a>
    </div>
</div>

<style>
.sidebar { width: 260px; height: 100vh; display: flex; flex-direction: column; background: #ffffff; border-right: 1px solid #cbd5e1; font-family: 'Segoe UI', system-ui, sans-serif; }
.avatar-circle { width: 34px; height: 34px; border-radius: 50%; font-size: 0.95rem; flex-shrink: 0; }
.sidebar-scroll-area { flex-grow: 1; overflow-y: auto; }

/* STYLES BRAND LOGO CHUẨN SẮC NÉT */
.logo-icon-box {
    background: linear-gradient(135deg, #0284c7, #2563eb);
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 4px 6px -1px rgba(2, 132, 199, 0.3);
    flex-shrink: 0;
}
.brand-name {
    font-weight: 900;
    font-size: 1.2rem;
    color: #0f172a;
    letter-spacing: 0.5px;
}
.brand-tag {
    background: #0284c7;
    color: #ffffff;
    font-size: 0.75rem;
    font-weight: 800;
    padding: 2px 6px;
    border-radius: 4px;
    margin-left: 6px;
    font-family: monospace;
    box-shadow: 0 2px 4px rgba(2, 132, 199, 0.2);
}

/* CUSTOM BUTTON TOGGLE MENU THUẦN JS */
.menu-toggle-btn {
    width: 100%;
    padding: 9px 10px;
    font-size: 12.5px;
    font-weight: 700;
    color: #1e293b;
    background: #f8fafc;
    border: 1px solid #f1f5f9;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    cursor: pointer;
    transition: all 0.2s ease;
}
.menu-toggle-btn:hover {
    background: #e0f2fe;
    color: #0284c7;
}
.menu-toggle-btn.open {
    background: #e0f2fe;
    color: #0284c7;
    border-color: #bae6fd;
}
.arrow-icon {
    font-size: 0.75rem;
    transition: transform 0.2s ease;
}
.menu-toggle-btn.open .arrow-icon {
    transform: rotate(180deg);
}

/* LINK MENU CON & TRẠNG THÁI ACTIVE NỔI BẬT */
.nav-link { 
    padding: 7px 10px; 
    font-size: 12px; 
    color: #475569; 
    border-radius: 6px; 
    transition: all 0.15s ease-in-out; 
    font-weight: 500;
}
.nav-link:hover { 
    color: #0284c7; 
    background: #f1f5f9; 
}

/* NỔI BẬT DÒNG ACTIVE - CHỮ TRẮNG NỀN XANH TƯƠNG PHẢN CAO */
.nav-link.active { 
    color: #ffffff !important; 
    font-weight: 700 !important; 
    background: #0284c7 !important; 
    box-shadow: 0 3px 6px rgba(2, 132, 199, 0.3);
}
.nav-link.active i {
    color: #ffffff !important;
}
</style>

<script>
// HÀM TOGGLE SUBMENU ĐỘC LẬP BẰNG JS THUẦN (CHỐNG LỖI BẤM KHÔNG DÙNG ĐƯỢC)
function toggleSubMenu(btn) {
    const parentGroup = btn.closest('.menu-group');
    const subMenu = parentGroup.querySelector('.submenu-box');
    
    if (subMenu.style.display === 'none' || subMenu.style.display === '') {
        subMenu.style.display = 'block';
        btn.classList.add('open');
    } else {
        subMenu.style.display = 'none';
        btn.classList.remove('open');
    }
}

document.addEventListener("DOMContentLoaded", function() {
    // Tự động cuộn tới item active khi tải trang
    const activeLink = document.querySelector('.sidebar .nav-link.active');
    if (activeLink) {
        activeLink.scrollIntoView({ behavior: "smooth", block: "center" });
    }
});

// HÀM TÌM KIẾM MENU NHANH
function filterMenu() {
    let input = document.getElementById('menuSearch').value.toLowerCase();
    let items = document.querySelectorAll('.sidebar .nav-link');
    let groups = document.querySelectorAll('.sidebar .menu-group');

    if (input === '') {
        items.forEach(el => el.style.display = 'flex');
        groups.forEach(g => {
            let sub = g.querySelector('.submenu-box');
            let btn = g.querySelector('.menu-toggle-btn');
        });
        return;
    }

    groups.forEach(g => {
        let sub = g.querySelector('.submenu-box');
        let btn = g.querySelector('.menu-toggle-btn');
        let hasMatch = false;

        let links = g.querySelectorAll('.nav-link');
        links.forEach(el => {
            let text = el.textContent.toLowerCase();
            if (text.includes(input)) {
                el.style.display = 'flex';
                hasMatch = true;
            } else {
                el.style.display = 'none';
            }
        });

        if (hasMatch) {
            sub.style.display = 'block';
            btn.classList.add('open');
        }
    });
}
</script>