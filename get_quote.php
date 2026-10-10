<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND ERP
 * Trang: Xem & Tra Cứu Giá Sản Phẩm (Bản V12.7 - Khắc phục hoàn chỉnh lấy ngày xuất kho gần nhất)
 */
require 'config.php'; 

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_fullname = $_SESSION['fullname'] ?? 'Quản trị viên';
$user_role = $_SESSION['role'] ?? '';

require 'ProductController.php';
$controller = new ProductController($pdo);

// 1. LẤY DANH SÁCH TẤT CẢ SẢN PHẨM
$sql_all = "SELECT 
            d.ma_sp, 
            d.ten_sp, 
            COALESCE(q.chi_phi_co_dinh, 0) AS chi_phi_co_dinh,
            COALESCE(q.chi_phi_canh_tranh, 0) AS chi_phi_canh_tranh,
            COALESCE(q.gia_thanh_tong, 0) AS gia_thanh_tong,
            (
                SELECT MAX(t2.phien_ban) 
                FROM cong_thuc_san_pham t2 
                WHERE t2.ma_sp = d.ma_sp 
                AND t2.is_default = 1
            ) AS phien_ban_moi,
            (
                SELECT COALESCE(SUM(
                    (SELECT g2.gia_nl FROM gia_nguyen_lieu g2 
                     WHERE g2.ma_nl = t1.ma_nl AND g2.ngay_ap_dung <= CURDATE() 
                     ORDER BY g2.ngay_ap_dung DESC, g2.id DESC LIMIT 1) * t1.ti_le_phan_tram / 100
                ), 0)
                FROM cong_thuc_san_pham t1 
                WHERE t1.ma_sp = d.ma_sp 
                AND t1.is_default = 1
            ) AS gia_von_raw,
            (
                SELECT COUNT(*) 
                FROM cong_thuc_san_pham ct3 
                WHERE ct3.ma_sp = d.ma_sp 
                AND ct3.is_default = 1
                AND NOT EXISTS (
                    SELECT 1 FROM gia_nguyen_lieu g3 
                    WHERE g3.ma_nl = ct3.ma_nl AND g3.gia_nl > 0
                )
            ) as so_nl_thieu_gia
        FROM danh_muc_san_pham_moi d
        LEFT JOIN quan_ly_gia_thanh q ON d.ma_sp = q.ma_sp
        ORDER BY d.ma_sp ASC";
$all_products = $pdo->query($sql_all)->fetchAll();

// 1.2 TẢI TOÀN BỘ DANH SÁCH BAO BÌ TỪ KHO ĐỂ TÍNH GIÁ CẤU THÀNH
$sql_packaging_all = "SELECT ma_bb, ten_bb, gia_nhap_bao_bi, trong_luong_vo FROM kho_bao_bi_vattu WHERE trong_luong_vo > 0";
$packagings = $pdo->query($sql_packaging_all)->fetchAll(PDO::FETCH_ASSOC);

// 2. LOGIC TRA CỨU ĐƠN LẺ THEO PHIÊN BẢN (KHỐI CHI TIẾT BÊN TRÁI)
$selected_ma_sp = $_GET['ma_sp'] ?? '';
$selected_v = $_GET['v'] ?? ''; 
$quote_data = null;
$customer_list = []; 
$final_price_nvl = 0;
$current_v_note = ""; 

$cp_co_dinh = 0;
$cp_canh_tranh = 0;
$gia_thanh_tong_db = 0;
$ngay_cp_sx = "";

// Biến lưu trữ chi phí các loại bao bì tính toán
$gia_bao_bi_phuy_sat = 0;
$ds_gia_bao_bi_khac = [];

if ($selected_ma_sp) {
    // A. Lấy chi phí cố định và biến đổi
    $stmt_info = $pdo->prepare("SELECT chi_phi_co_dinh, chi_phi_canh_tranh, gia_thanh_tong, ngay_cap_nhat FROM quan_ly_gia_thanh WHERE ma_sp = ?");
    $stmt_info->execute([$selected_ma_sp]);
    $prod_info = $stmt_info->fetch();
    
    $cp_co_dinh = (float)($prod_info['chi_phi_co_dinh'] ?? 0);
    $cp_canh_tranh = (float)($prod_info['chi_phi_canh_tranh'] ?? 0);
    $ngay_cp_sx = $prod_info['ngay_cap_nhat'] ?? '';

    if (empty($selected_v)) {
        $stmt_v = $pdo->prepare("SELECT MAX(phien_ban) FROM cong_thuc_san_pham WHERE ma_sp = ? AND is_default = 1");
        $stmt_v->execute([$selected_ma_sp]);
        $selected_v = $stmt_v->fetchColumn() ?: 1;
    }

    // B. Lấy công thức chi tiết
    $sql = "SELECT ct.ma_nl, nl.ten_nl, ct.ti_le_phan_tram, ct.ten_phien_ban,
                   (SELECT gia_nl FROM gia_nguyen_lieu g4 
                    WHERE g4.ma_nl = ct.ma_nl AND g4.ngay_ap_dung <= CURDATE() 
                    ORDER BY g4.ngay_ap_dung DESC, g4.id DESC LIMIT 1) as gia_hien_tai,
                   (SELECT ngay_ap_dung FROM gia_nguyen_lieu g5 
                    WHERE g5.ma_nl = ct.ma_nl AND g5.ngay_ap_dung <= CURDATE() 
                    ORDER BY g5.ngay_ap_dung DESC, g5.id DESC LIMIT 1) as ngay_ap_dung_gia,
                   (SELECT ngay_tao FROM gia_nguyen_lieu g6 
                    WHERE g6.ma_nl = ct.ma_nl AND g6.ngay_ap_dung <= CURDATE() 
                    ORDER BY g6.ngay_ap_dung DESC, g6.id DESC LIMIT 1) as ngay_nhap_gia
            FROM cong_thuc_san_pham ct
            JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl
            WHERE ct.ma_sp = ? AND ct.phien_ban = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$selected_ma_sp, $selected_v]);
    $quote_data = $stmt->fetchAll();

    if (!empty($quote_data)) {
        $current_v_note = $quote_data[0]['ten_phien_ban'];
        foreach ($quote_data as $item) {
            $final_price_nvl += ((float)$item['gia_hien_tai'] * (float)$item['ti_le_phan_tram'] / 100);
        }
    }

    // C. PHÂN TÍCH CHI PHÍ BAO BÌ TỪ KHO VẬT TƯ
    foreach ($packagings as $pkg) {
        $chi_phi_1kg = (float)$pkg['gia_nhap_bao_bi'] / (float)$pkg['trong_luong_vo'];
        if (strpos(mb_strtolower($pkg['ten_bb'], 'UTF-8'), 'phuy sắt') !== false) {
            $gia_bao_bi_phuy_sat = $chi_phi_1kg;
        } else {
            $ds_gia_bao_bi_khac[] = [
                'ten' => $pkg['ten_bb'],
                'gia_bb_1kg' => $chi_phi_1kg
            ];
        }
    }

    // D. TRUY VẤN LẤY KHÁCH HÀNG & CHỈ LẤY 1 NGÀY XUẤT KHO GẦN NHẤT DUY NHẤT CỦA KHÁCH HÀNG ĐÓ
    $sql_cust = "SELECT DISTINCT 
                    kh_sp.ten_khach_hang, 
                    kh_sp.ma_kh,
                    kh_sp.gia_ban_cu,
                    kh_sp.quy_cach,
                    COALESCE(kh_sp.hoa_hong, 0) AS hoa_hong,
                    COALESCE(kh_sp.chi_phi_van_chuyen, 0) AS chi_phi_van_chuyen,
                    COALESCE(kh_sp.gia_bao_bi_cu, 0) AS chi_phi_bao_bi,
                    dmkh.id_nhom_kh,
                    nk_sub.ngay_ban_gan_nhat
                FROM khach_hang_san_pham kh_sp
                JOIN danh_muc_khach_hang dmkh ON kh_sp.ma_kh = dmkh.ma_kh
                LEFT JOIN (
                    SELECT 
                        khach_hang, 
                        MAX(ngay_xuat) AS ngay_ban_gan_nhat
                    FROM nhat_ky_xuat_kho
                    WHERE trang_thai = 1
                    GROUP BY khach_hang
                ) nk_sub ON (
                    nk_sub.khach_hang COLLATE utf8mb4_unicode_ci = kh_sp.ten_khach_hang COLLATE utf8mb4_unicode_ci 
                    OR nk_sub.khach_hang COLLATE utf8mb4_unicode_ci = kh_sp.ma_kh COLLATE utf8mb4_unicode_ci
                )
                WHERE kh_sp.ma_sp = ? 
                AND dmkh.loai_kh = 'chinh_thuc'
                ORDER BY kh_sp.ten_khach_hang ASC";

    $stmt_cust = $pdo->prepare($sql_cust);
    $stmt_cust->execute([$selected_ma_sp]);
    $customer_list = $stmt_cust->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Trung Tâm Giá - AMIBOND</title>
    <?php include 'head_assets.php'; ?>
    <style>
        .title { font-size: 2.2rem; font-weight: 800; color: #198754; }
        .price-total { font-size: 2.2rem; font-weight: 800; color: #0d6efd; }
        .disabled-row { opacity: 0.6; background-color: #f8f9fa; }
        .row-clickable { cursor: pointer !important; }
        .row-clickable:hover { background-color: #f8f9fa !important; }
        .row-expired { background-color: #fff5f5 !important; color: #dc3545 !important; border-left: 4px solid #dc3545 !important; }
        .blink { animation: blinker 1.5s linear infinite; }
        @keyframes blinker { 50% { opacity: 0.3; } }
        .cost-box { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 10px; }
        .client-price-box { background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; transition: 0.2s; }
        .client-price-box:hover { border-color: #0d6efd; box-shadow: 0 4px 12px rgba(13,110,253,0.08); }
        .table-danger { background-color: #f8d7da !important; }
        .form-control-static { background-color: #e2e8f0 !important; color: #1e293b !important; font-weight: 700; border: 1px solid #cbd5e1; }
        .customer-box { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <h4 class="fw-bold mb-0">TRUNG TÂM PHÂN TÍCH GIÁ THÀNH ERP</h4>
        <div class="text-muted small fw-bold">Ngày đối soát: <?= date('d/m/Y') ?></div>
    </div>

    <div class="row g-4">
        <!-- CỘT BÊN TRÁI: KHỐI TÍNH TOÁN GIÁ THÀNH SẢN PHẨM -->
        <div class="col-lg-6 no-print">
            <div class="card p-4 mb-4 shadow-sm border-0">
                <h6 class="fw-bold mb-3 text-primary text-uppercase small"><i class="bi bi-search me-2"></i>Tra cứu chi tiết theo phiên bản</h6>
                <form action="" method="GET" id="quoteForm">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Sản phẩm:</label>
                            <select name="ma_sp" id="select_ma_sp" class="form-select border-2" onchange="loadVersions(this.value)">
                                <option value="">-- Chọn sản phẩm --</option>
                                <?php foreach($all_products as $p): ?>
                                    <option value="<?= $p['ma_sp'] ?>" <?= ($selected_ma_sp == $p['ma_sp']) ? 'selected' : '' ?>>
                                        <?= $p['ma_sp'] ?> - <?= htmlspecialchars($p['ten_sp']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Phiên bản:</label>
                            <select name="v" id="select_version" class="form-select border-2" <?= empty($selected_ma_sp) ? 'disabled' : '' ?> onchange="document.getElementById('quoteForm').submit();">
                                <option value="">-- Chọn phiên bản --</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 fw-bold shadow-sm rounded-pill py-2 mt-3">TÍNH TOÁN GIÁ THÀNH</button>
                </form>
            </div>

            <?php if ($selected_ma_sp && $quote_data): 
                $loi_the_canh_tranh = $final_price_nvl * ($cp_canh_tranh / 100);
                $gia_thanh_chua_bb = $final_price_nvl + $cp_co_dinh + $loi_the_canh_tranh;
                $gia_thanh_co_phuy_sat = $gia_thanh_chua_bb + $gia_bao_bi_phuy_sat;
            ?>
                <div class="card shadow border-0 rounded-4 overflow-hidden mb-4">
                    <div class="card-body text-center py-4">
                        <p class="title mb-0"><?= $selected_ma_sp ?> (v<?= $selected_v ?>)</p>

                        <div class="mt-4 text-start pt-3 border-top">
                            <h6 class="fw-bold mb-2 small text-uppercase text-muted">Công thức thành phần nguyên liệu:</h6>
                            <table class="table table-sm small align-middle">
                                <thead class="table-light">
                                    <tr class="text-muted border-bottom text-center text-uppercase" style="font-size: 9px;">
                                        <th class="text-start">Nguyên liệu</th>
                                        <th>Tỉ lệ (%)</th>
                                        <th class="text-end">Giá bán</th>
                                        <th>Cập nhật</th>
                                        <th class="text-end">Thành tiền</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($quote_data as $item): 
                                        $ngay_nhap = $item['ngay_nhap_gia']; 
                                        $gia = (float)$item['gia_hien_tai'];
                                        $ti_le = (float)$item['ti_le_phan_tram'];
                                        $diff = $ngay_nhap ? (time() - strtotime($ngay_nhap)) / (60 * 60 * 24) : 999;
                                        $is_expired = ($diff > 30); 
                                        $is_missing_price = ($gia <= 0);
                                        $thanh_tien = ($gia * $ti_le / 100);
                                        
                                        $row_class = 'row-clickable text-center';
                                        if ($is_missing_price) $row_class .= ' table-danger';
                                        elseif ($is_expired) $row_class .= ' row-expired';
                                    ?>
                                    <tr class="<?= $row_class ?>" onclick="openQuickUpdate('<?= $item['ma_nl'] ?>', '<?= htmlspecialchars(addslashes($item['ten_nl'])) ?>', '<?= $gia ?>')">
                                        <td class="fw-bold py-2 text-start">
                                            <?= htmlspecialchars($item['ten_nl']) ?>
                                            <span class="date-label d-block" style="font-size: 8px;">Áp dụng: <?= $item['ngay_ap_dung_gia'] ? date('d/m/y', strtotime($item['ngay_ap_dung_gia'])) : 'N/A' ?></span>
                                        </td>
                                        <td class="font-monospace fw-semibold"><?= number_format($ti_le, 2, ',', '.') ?>%</td>
                                        <td class="text-end font-monospace"><?= number_format($gia, 0, ',', '.') ?>đ</td>
                                        <td>
                                            <?php if($is_missing_price): ?>
                                                <span class="badge bg-danger blink" style="font-size:8px;">THIẾU</span>
                                            <?php else: ?>
                                                <span class="<?= $is_expired ? 'blink fw-bold text-danger' : '' ?>" style="font-size:10px;"><?= date('d/m/y', strtotime($ngay_nhap)) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end fw-bold font-monospace text-success"><?= number_format($thanh_tien, 2, ',', '.') ?>đ</td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- CHI TIẾT CẤU THÀNH GIÁ -->
                        <div class="cost-box p-3 my-3 text-start">
                            <h6 class="fw-bold text-dark mb-3 small text-uppercase border-bottom pb-2">
                                <i class="bi bi-calculator me-1 text-primary"></i>II. Chi tiết cấu thành giá ($/kg)
                            </h6>
                            <div class="row g-3">
                                <div class="col-md-6 border-end pe-md-3" style="border-color: #cbd5e1 !important;">
                                    <div class="row g-2">
                                        <div class="col-12">
                                            <small class="text-muted fw-bold d-block mb-1" style="font-size: 9px;">1. GIÁ VỐN NL</small>
                                            <div class="form-control form-control-sm form-control-static text-end py-2">
                                                <?= number_format($final_price_nvl, 2, ',', '.') ?> đ
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <small class="text-muted fw-bold d-block mb-1" style="font-size: 9px;">2. CP SẢN XUẤT (CỐ ĐỊNH)</small>
                                            <div class="form-control form-control-sm form-control-static text-end py-2">
                                                <?= number_format($cp_co_dinh, 2, ',', '.') ?> đ
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <small class="text-muted fw-bold d-block mb-1" style="font-size: 9px;">3. LỢI THẾ CẠNH TRANH (<?= $cp_canh_tranh ?>%)</small>
                                            <div class="form-control form-control-sm form-control-static text-end py-2">
                                                <?= number_format($cp_canh_tranh, 2, ',', '.') ?> %
                                            </div>
                                        </div>
                                        <div class="col-12 mt-3">
                                            <small class="text-danger fw-bold d-block mb-1" style="font-size: 12px;">4. GIÁ THÀNH (CHƯA BAO BÌ)</small>
                                            <div class="form-control form-control-sm form-control-static text-end bg-light-danger fw-bold text-danger py-2" style="border: 1px solid #f5c2c7; background-color: #fff1f2 !important;">
                                                <strong class="text-primary font-monospace" style="font-size: 20px;"><?= number_format($gia_thanh_chua_bb, 2, ',', '.') ?> đ</strong>
                                            </div>
                                        </div>
                                        <div class="col-12 mt-3">
                                            <small class="text-danger fw-bold d-block mb-1" style="font-size: 12px;">4. GIÁ THÀNH (ĐÃ GỒM PHUY SẮT)</small>
                                            <div class="form-control form-control-sm form-control-static text-end bg-light-danger fw-bold text-danger py-2" style="border: 1px solid #f5c2c7; background-color: #fff1f2 !important;">
                                                <strong class="text-primary font-monospace" style="font-size: 20px;"><?= number_format($gia_thanh_co_phuy_sat, 2, ',', '.') ?> đ</strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-6 ps-md-3">
                                    <small class="text-muted fw-bold d-block mb-2" style="font-size: 9px;">5. ĐƠN GIÁ BAO BÌ QUY ĐỔI TRÊN 1KG SẢN PHẨM:</small>
                                    <div class="d-flex flex-column gap-2" style="max-height: 290px; overflow-y: auto; padding-right: 2px;">
                                        <div class="p-2 border rounded bg-white small d-flex justify-content-between align-items-center shadow-sm" style="border-left: 3px solid #0d6efd !important;">
                                            <span class="text-dark fw-semibold text-truncate" style="max-width: 150px;">Phuy sắt (Mặc định)</span>
                                            <strong class="text-primary font-monospace"><?= number_format($gia_bao_bi_phuy_sat, 2, ',', '.') ?> đ</strong>
                                        </div>
                                        <?php foreach ($ds_gia_bao_bi_khac as $pkg_khac): ?>
                                            <div class="p-2 border rounded bg-white small d-flex justify-content-between align-items-center" style="border-left: 3px solid #6c757d !important;">
                                                <span class="text-muted text-truncate" style="max-width: 150px;" title="<?= htmlspecialchars($pkg_khac['ten']) ?>">
                                                    <?= htmlspecialchars($pkg_khac['ten']) ?>
                                                </span>
                                                <strong class="text-dark font-monospace"><?= number_format($pkg_khac['gia_bb_1kg'], 2, ',', '.') ?> đ</strong>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php 
                            $gia_nhom1 = round(($gia_thanh_chua_bb * 1.10) / 100) * 100 + $gia_bao_bi_phuy_sat;
                            $gia_nhom2 = round(($gia_thanh_chua_bb * 1.15) / 100) * 100 + $gia_bao_bi_phuy_sat;
                            $gia_nhom3 = round(($gia_thanh_chua_bb * 1.20) / 100) * 100 + $gia_bao_bi_phuy_sat;
                            $gia_nhom4 = round(($gia_thanh_chua_bb * 1.35) / 100) * 100 + $gia_bao_bi_phuy_sat;
                        ?>
                        <div class="pt-2 text-start">
                            <h6 class="fw-bold text-success mb-2 small text-uppercase"><i class="bi bi-people-fill me-1"></i>Bảng giá hệ số nhóm KH (Cộng bao bì Phuy Sắt):</h6>
                            <div class="row g-2">
                                <div class="col-6">
                                    <div class="client-price-box p-2">
                                        <small class="text-muted d-block fw-semibold" style="font-size:10px;">Nhóm 1 (Hệ số 1.10)</small>
                                        <strong class="text-primary font-monospace"><?= number_format($gia_nhom1, 0, ',', '.') ?> đ</strong>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="client-price-box p-2">
                                        <small class="text-muted d-block fw-semibold" style="font-size:10px;">Nhóm 2 (Hệ số 1.15)</small>
                                        <strong class="text-primary font-monospace"><?= number_format($gia_nhom2, 0, ',', '.') ?> đ</strong>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="client-price-box p-2">
                                        <small class="text-muted d-block fw-semibold" style="font-size:10px;">Nhóm 3 (Hệ số 1.20)</small>
                                        <strong class="text-primary font-monospace"><?= number_format($gia_nhom3, 0, ',', '.') ?> đ</strong>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="client-price-box p-2">
                                        <small class="text-muted d-block fw-semibold" style="font-size:10px;">Nhóm 4 (Hệ số 1.35)</small>
                                        <strong class="text-danger font-monospace"><?= number_format($gia_nhom4, 0, ',', '.') ?> đ</strong>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- CỘT BÊN PHẢI: BẢNG GIÁ HỆ THỐNG & ĐỐI SOÁT KHÁCH HÀNG -->
        <div class="col-lg-6">
            <div class="card shadow-sm border-0 overflow-hidden mb-4">
                <div class="card-header bg-white py-3 border-0 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-dark text-uppercase small">Bảng Giá Niêm Yết Hệ Thống</h6>
                    <button class="btn btn-success btn-sm rounded-pill px-3 no-print fw-bold shadow-sm" onclick="viewMultiple()">
                        <i class="bi bi-printer me-1"></i> IN BÁO GIÁ NHÓM
                    </button>
                </div>

                <button id="btnSyncAll" class="btn btn-warning shadow-sm fw-bold rounded-pill mx-3 mb-2 px-4 py-2">
                    <i class="bi bi-arrow-repeat me-2"></i> ĐỒNG BỘ CHUỖI GIÁ HỆ THỐNG
                </button>

                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 420px;">
                        <table class="table table-hover align-middle mb-0" id="table-multiple">
                            <thead class="table-light sticky-top text-center small">
                                <tr>
                                    <th width="8%" class="no-print">
                                        <input type="checkbox" class="form-check-input" id="select-all" onclick="toggleSelectAll()">
                                    </th>
                                    <th class="text-start" style="width: 52%;">Sản phẩm & Phiên bản công thức</th>
                                    <th class="text-end pe-4" width="40%">Giá vốn nguyên liệu</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($all_products as $p): 
                                    $gia_von_nvl = (float)$p['gia_von_raw'];
                                ?>
                                <tr class="text-center small <?= ($p['so_nl_thieu_gia'] > 0) ? 'disabled-row' : '' ?>">
                                    <td class="no-print">
                                        <input type="checkbox" class="form-check-input item-checkbox" 
                                               data-ma="<?= $p['ma_sp'] ?>" 
                                               data-v="<?= $p['phien_ban_moi'] ?>"
                                               <?= ($p['so_nl_thieu_gia'] > 0) ? 'disabled' : '' ?>>
                                    </td>
                                    <td class="text-start">
                                        <div class="fw-bold text-primary row-clickable" onclick="window.location.href='?ma_sp=<?= $p['ma_sp'] ?>&v=<?= $p['phien_ban_moi'] ?>'">
                                            <?= $p['ma_sp'] ?> 
                                            <span class="badge bg-dark text-white text-end" style="font-size:9px; vertical-align: middle;">v.<?= $p['phien_ban_moi'] ?: '1' ?></span>
                                        </div>
                                        <div class="text-muted small" style="font-size: 11px;"><?= htmlspecialchars($p['ten_sp']) ?></div>
                                    </td>
                                    <td class="text-end pe-4 fw-bold <?= ($p['so_nl_thieu_gia'] > 0) ? 'text-danger' : 'text-success' ?> font-monospace">
                                        <?= number_format($gia_von_nvl, 2, ',', '.') ?>đ
                                        <?php if($p['so_nl_thieu_gia'] > 0): ?>
                                            <div style="font-size: 9px; color: #dc3545;">⚠️ Thiếu <?= $p['so_nl_thieu_gia'] ?> giá NL</div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- BẢNG ĐỐI SOÁT KHÁCH HÀNG: CẬP NHẬT GIÁ THỰC THU & CHÊNH LỆCH THEO ID_NHOM_KH -->
            <?php if ($selected_ma_sp): ?>
                <div class="card customer-box p-4 border-0 shadow-sm">
                    <h6 class="fw-bold text-dark mb-3 small text-uppercase d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-person-lines-fill me-2 text-primary"></i>Khách hàng đang mua [<?= $selected_ma_sp ?>]:</span>
                        <span class="badge bg-light text-secondary font-monospace" style="font-size: 11px;">Đối soát: Thực thu & Xuất bãi</span>
                    </h6>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm small align-middle mb-0">
                            <thead class="table-light text-center" style="font-size: 11px;">
                                <tr>
                                    <th class="text-start">Tên khách hàng</th>
                                    <th>Quy cách</th>
                                    <th class="text-end">Giá hiệu lực</th>
                                    <th class="text-end">Giá thực thu</th>
                                    <th class="text-end">Chênh lệch (đ/kg)</th>
                                    <th class="text-center">Ngày bán gần nhất</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(empty($customer_list)): ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-3">Chưa có dữ liệu liên kết khách hàng cho sản phẩm này.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach($customer_list as $cust): 
                                        $gia_ban_cu = (float)$cust['gia_ban_cu'];
                                        $hoa_hong = (float)$cust['hoa_hong'];
                                        $chi_phi_vc = (float)$cust['chi_phi_van_chuyen'];
                                        $chi_phi_bb = (float)$cust['chi_phi_bao_bi'];
                                        $id_nhom_kh = trim($cust['id_nhom_kh'] ?? '');

                                        // 1. TỔNG CÁC CHI PHÍ TRUNG GIAN
                                        $tong_chi_phi_trung_gian = $hoa_hong + $chi_phi_vc + $chi_phi_bb;

                                        // 2. GIÁ THỰC THU = Giá bán - Tổng chi phí trung gian
                                        $gia_thuc_thu = $gia_ban_cu - $tong_chi_phi_trung_gian; 

                                        // 3. XÁC ĐỊNH HỆ SỐ THEO ID NHÓM KHÁCH HÀNG (id_nhom_kh)
                                        $he_so = 1.15; // Mặc định nhóm 2
                                        if ($id_nhom_kh == '1' || stripos($id_nhom_kh, 'nhom_1') !== false || stripos($id_nhom_kh, 'nhóm 1') !== false) {
                                            $he_so = 1.10;
                                        } elseif ($id_nhom_kh == '2' || stripos($id_nhom_kh, 'nhom_2') !== false || stripos($id_nhom_kh, 'nhóm 2') !== false) {
                                            $he_so = 1.15;
                                        } elseif ($id_nhom_kh == '3' || stripos($id_nhom_kh, 'nhom_3') !== false || stripos($id_nhom_kh, 'nhóm 3') !== false) {
                                            $he_so = 1.20;
                                        } elseif ($id_nhom_kh == '4' || stripos($id_nhom_kh, 'nhom_4') !== false || stripos($id_nhom_kh, 'nhóm 4') !== false) {
                                            $he_so = 1.35;
                                        }

                                        // 4. TÍNH GIÁ KỲ VỌNG THEO CÔNG THỨC: Giá thành chưa bao bì * Hệ số nhóm
                                        $gia_ky_vong = $gia_thanh_chua_bb * $he_so;

                                        // 5. CHÊNH LỆCH = GIÁ THỰC THU - (GIÁ THÀNH X HỆ SỐ)
                                        $chenh_lech = $gia_thuc_thu - $gia_ky_vong;
                                        $is_alert = ($chenh_lech < 0);
                                        $ngay_ban = $cust['ngay_ban_gan_nhat'];
                                    ?>
                                        <tr>
                                            <td class="fw-bold text-dark text-start py-2">
                                                <i class="bi bi-person-check-fill text-success me-1"></i>
                                                <?= htmlspecialchars($cust['ten_khach_hang']) ?> (<?= htmlspecialchars($cust['ma_kh']) ?>)
                                                <span class="badge bg-secondary-subtle text-dark ms-1" style="font-size: 8px;">Nhóm: <?= htmlspecialchars($id_nhom_kh ?: 'N/A') ?></span>
                                            </td>
                                            <td class="text-center font-monospace text-muted"><?= htmlspecialchars($cust['quy_cach'] ?: 'N/A') ?></td>
                                            <td class="text-end font-monospace fw-semibold"><?= number_format($gia_ban_cu, 0, ',', '.') ?> đ</td>
                                            
                                            <!-- CỘT GIÁ THỰC THU -->
                                            <td class="text-end font-monospace fw-bold text-primary" title="Giá bán: <?= number_format($gia_ban_cu, 0) ?>đ - Tổng phí trung gian: <?= number_format($tong_chi_phi_trung_gian, 0) ?>đ">
                                                <?= number_format($gia_thuc_thu, 0, ',', '.') ?> đ
                                            </td>

                                            <!-- CỘT CHÊNH LỆCH GIÁ -->
                                            <td class="text-end font-monospace fw-bold <?= $is_alert ? 'text-danger' : 'text-success' ?>" title="Giá thực thu: <?= number_format($gia_thuc_thu, 0) ?>đ - Kỳ vọng (Giá thành x Hệ số <?= $he_so ?>): <?= number_format($gia_ky_vong, 0) ?>đ">
                                                <?php if($chenh_lech > 0) echo '+'; ?>
                                                <?= number_format($chenh_lech, 0, ',', '.') ?> đ
                                                <?php if ($is_alert): ?>
                                                    <i class="bi bi-arrow-down-circle-fill ms-1" title="Giá thực thu thấp hơn kỳ vọng hệ thống!"></i>
                                                <?php else: ?>
                                                    <i class="bi bi-arrow-up-circle-fill ms-1"></i>
                                                <?php endif; ?>
                                            </td>

                                            <!-- CỘT NGÀY BÁN GẦN NHẤT -->
                                            <td class="text-center font-monospace">
                                                <?php if(!empty($ngay_ban)): ?>
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                                                        <?= date('d/m/Y', strtotime($ngay_ban)) ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted" style="font-size: 10px;">Chưa xuất bãi</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="modalQuickUpdate" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-danger text-white border-0">
                <h6 class="modal-title fw-bold small text-uppercase">Cập nhật ngày nhập giá</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="small mb-1">Nguyên liệu: <b id="modal_nl_name" class="text-primary"></b></p>
                <input type="hidden" id="modal_ma_nl">
                <div class="mb-3 text-start">
                    <label class="small fw-bold">Giá niêm yết mới (đ/kg):</label>
                    <input type="number" id="modal_gia_nl" class="form-control border-2 fw-bold text-danger fs-5 text-center">
                </div>
                <div class="mb-3 text-start">
                    <label class="small fw-bold">Ngày nhập thực tế:</label>
                    <input type="date" id="modal_ngay_nhap" class="form-control border-2 text-center" value="<?= date('Y-m-d') ?>">
                </div>
                <button type="button" class="btn btn-primary w-100 rounded-pill fw-bold mb-2 py-2" onclick="submitQuickPrice(false)">CẬP NHẬT GIÁ & NGÀY</button>
                <button type="button" class="btn btn-outline-dark w-100 rounded-pill py-2 small" onclick="submitQuickPrice(true)">CHỈ LÀM MỚI NGÀY</button>
            </div>
        </div>
    </div>
</div>

<script>
function openQuickUpdate(ma, ten, gia) {
    document.getElementById('modal_ma_nl').value = ma;
    document.getElementById('modal_nl_name').innerText = ten;
    document.getElementById('modal_gia_nl').value = gia;
    document.getElementById('modal_ngay_nhap').value = new Date().toISOString().split('T')[0];
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalQuickUpdate')).show();
}

function submitQuickPrice(onlyDate = false) {
    const ma = document.getElementById('modal_ma_nl').value;
    const gia = document.getElementById('modal_gia_nl').value;
    const ngay = document.getElementById('modal_ngay_nhap').value;
    fetch('api_update_price_quick.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ma_nl: ma, gia_nl: gia, only_date: onlyDate, ngay_nhap: ngay })
    })
    .then(res => res.json())
    .then(data => data.success ? location.reload() : alert("Lỗi: " + data.message));
}

function loadVersions(maSP) {
    const vSelect = document.getElementById('select_version');
    if(!maSP) { vSelect.innerHTML = '<option value="">-- Phiên bản --</option>'; vSelect.disabled = true; return; }
    fetch('get_versions.php?ma_sp=' + encodeURIComponent(maSP))
        .then(res => res.json())
        .then(data => {
            vSelect.innerHTML = '';
            data.sort((a, b) => b.phien_ban - a.phien_ban).forEach((v) => {
                const opt = document.createElement('option');
                opt.value = v.phien_ban;
                opt.text = `v.${v.phien_ban}${v.is_default == 1 ? ' [Mẻ chính thức]' : (v.ten_v ? ' - '+v.ten_v : ' [Bản thử nghiệm]')}`;
                
                if ('<?= $selected_v ?>' != '' && v.phien_ban == '<?= $selected_v ?>') {
                    opt.selected = true;
                } else if ('<?= $selected_v ?>' == '' && v.is_default == 1) {
                    opt.selected = true;
                }
                vSelect.appendChild(opt);
            });
            vSelect.disabled = false;
        });
}

<?php if($selected_ma_sp): ?>
window.onload = function() { loadVersions('<?= $selected_ma_sp ?>'); };
<?php endif; ?>

function toggleSelectAll() {
    const isChecked = document.getElementById('select-all').checked;
    document.querySelectorAll('.item-checkbox:not(:disabled)').forEach(cb => cb.checked = isChecked);
}

function viewMultiple() {
    const checkboxes = document.querySelectorAll('.item-checkbox:checked');
    if (checkboxes.length === 0) return alert("Vui lòng chọn mã hàng!");
    const selected = Array.from(checkboxes).map(cb => `${cb.dataset.ma}:${cb.dataset.v}`);
    window.location.href = `multi_view.php?items=${selected.join(',')}`;
}

document.getElementById('btnSyncAll').addEventListener('click', function() {
    if(!confirm("Đồng bộ lại toàn bộ chuỗi giá?")) return;
    const btn = this;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Đang tính...';
    fetch('api_sync_btp_prices.php')
    .then(res => res.json())
    .then(data => data.success ? location.reload() : alert("Lỗi: " + data.message))
    .finally(() => btn.disabled = false);
});
</script>
<?php include 'modal_add_product.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>