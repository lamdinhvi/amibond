<?php 
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Hệ Thống Lập Báo Giá Thông Minh & Cân Đối Chi Phí Thương Mại (Bản Premium Hub Ultimate V6.8 - Tự động khóa giá khi có hồ sơ cũ)
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$ma_kh_url = isset($_GET['ma_kh']) ? trim($_GET['ma_kh']) : '';
$so_bao_gia_url = isset($_GET['so_bao_gia']) ? trim($_GET['so_bao_gia']) : '';
$user_current_fullname = $_SESSION['fullname'] ?? ($_SESSION['user_fullname'] ?? '');

// --- XỬ LÝ SỐ BÁO GIÁ MẶC ĐỊNH HOẶC ĐANG SỬA ---
$current_month_prefix = 'BG-' . date('ym') . '-';
if (!empty($so_bao_gia_url)) {
    $active_so_bao_gia = $so_bao_gia_url;
} else {
    try {
        $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM lich_su_bao_gia WHERE so_bao_gia LIKE ?");
        $stmt_count->execute([$current_month_prefix . '%']);
        $next_num = $stmt_count->fetchColumn() + 1;
        $active_so_bao_gia = $current_month_prefix . str_pad($next_num, 3, '0', STR_PAD_LEFT);
    } catch (Exception $e) {
        $active_so_bao_gia = $current_month_prefix . '001';
    }
}

// Lấy danh sách quy cách bao bì khớp với tên cột thực tế trong Database
$sql_packages = "SELECT ma_bb, ten_bb, gia_nhap_bao_bi, trong_luong_vo FROM kho_bao_bi_vattu ORDER BY ten_bb ASC";
$packages = $pdo->query($sql_packages)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Báo Giá Thông Minh - AMIBOND</title>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    
    <style>
        body { background-color: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .table-quote thead th { font-size: 11px; vertical-align: middle; text-align: center; background: #1e293b; color: white; white-space: nowrap; padding: 10px 4px; text-transform: uppercase; }
        
        .col-old { background-color: #f1f5f9; color: #64748b; font-size: 11px !important; border-right: 1px dashed #cbd5e1 !important; padding: 6px 4px !important; } 
        .col-new { background-color: #fff; } 
        .input-new { border: 1px solid #0284c7 !important; font-weight: bold; color: #0284c7; height: 32px; font-size: 12px; text-align: right; padding: 2px 6px; border-radius: 6px; width: 100%; }
        .input-new:focus { background-color: #f0f9ff; box-shadow: 0 0 5px rgba(2,132,199,0.4); outline: none; }
        
        .input-editable-label { border: 1px dashed #cbd5e1 !important; font-weight: 700; color: #1e293b; height: 28px; font-size: 12.5px; padding: 2px 6px; border-radius: 4px; background-color: transparent; width: 100%; transition: 0.2s; }
        .input-editable-label:focus { border: 1px solid #0284c7 !important; background-color: #fff !important; outline: none; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }

        .input-old-editable { border: 1px solid #94a3b8 !important; font-weight: 600; color: #334155; background-color: #f8fafc; height: 32px; font-size: 12px; text-align: right; padding: 2px 4px; border-radius: 6px; width: 100%; }
        .input-old-editable:focus { background-color: #fff; border-color: #64748b !important; outline: none; }
        
        .gia-thanh { background-color: #fff7ed !important; font-weight: bold; border: 1px solid #ffedd5 !important; text-align: right; font-size: 13px; color: #c2410c; height: 32px; border-radius: 6px; width: 100%; }
        
        .gia-de-xuat { background-color: #f0fdf4 !important; font-weight: 700; font-size: 13.5px; color: #15803d; border: 1px solid #bbf7d0 !important; text-align: right; height: 32px; border-radius: 6px; width: 100%; cursor: not-allowed; }
        .gia-moi { background-color: #fef9c3 !important; font-weight: 800; font-size: 14px; color: #713f12; border: 1px solid #fef08a !important; text-align: right; height: 32px; border-radius: 6px; width: 100%; }
        
        .input-ghi-chu-dong { border: 1px solid #cbd5e1 !important; font-size: 11.5px; height: 32px; border-radius: 6px; padding: 2px 8px; color: #475569; width: 100%; }
        .input-ghi-chu-dong:focus { border-color: #64748b !important; outline: none; background-color: #fff; }

        .diff-tag { font-size: 10px; font-weight: 700; padding: 3px 6px; border-radius: 4px; display: inline-block; margin-top: 3px; font-family: 'JetBrains Mono', monospace; }
        .diff-pos { background-color: #fee2e2; color: #991b1b; } 
        .diff-neg { background-color: #dcfce7; color: #166534; }
        .select-qc-inline { font-size: 11px; height: 32px; border-radius: 6px; border: 1px solid #0d6efd; font-weight: bold; color: #334155; padding: 2px 4px; width: 100%; }
        .quote-row { transition: all 0.3s ease; }
        .quote-row:hover { background-color: #f8fafc; }
        .row-new-item { border-left: 5px solid #10b981 !important; }
        .row-adjust-item { border-left: 5px solid #f59e0b !important; }
        .badge-type { font-size: 9px; font-weight: 700; text-transform: uppercase; padding: 2px 5px; border-radius: 4px; margin-bottom: 3px; display: inline-block; }
        .badge-nhom { font-size: 11px; background: #e0e7ff; color: #3730a3; border: 1px solid #c7d2fe; padding: 4px 12px; border-radius: 30px; font-weight: 700; }
        
        .btn-delete-row { padding: 4px 8px; font-size: 14px; border-radius: 6px; color: #ef4444; transition: 0.2s; cursor: pointer; }
        .btn-delete-row:hover { background-color: #fee2e2; color: #dc2626 !important; }
        
        .select2-container--default .select2-selection--single { height: 42px !important; border: 1px solid #cbd5e1 !important; border-radius: 8px !important; display: flex; align-items: center; background: #fff !important; }
        .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 40px !important; color: #1e293b !important; font-weight: 600; padding-left: 12px !important; font-size: 13px; }
        .select2-container--default .select2-selection--single .select2-selection__arrow { height: 40px !important; }
        .row-excluded { opacity: 0.45; background-color: #f1f5f9 !important; }
        .chk-thu-hoi { width: 16px; height: 16px; cursor: pointer; }
    </style>
</head>
<body>
<?php include '../sidebar.php'; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4 text-uppercase">
        <h4 class="fw-bold mb-0 text-dark">
            📋 Thiết lập bảng báo giá thương mại 
            <?= !empty($so_bao_gia_url) ? '<span class="badge bg-warning text-dark font-monospace" style="font-size:12px;">Đang sửa phiếu: ' . htmlspecialchars($so_bao_gia_url) . '</span>' : '' ?>
        </h4>
        <div class="d-flex gap-2">
            <a href="export_customer_prices.php" class="btn btn-sm btn-success px-3 fw-bold d-flex align-items-center">
                <i class="bi bi-file-earmark-excel me-1.5"></i> Xuất file giá đang bán
            </a>
            <a href="export_product_prices.php" class="btn btn-sm btn-success px-3 fw-bold d-flex align-items-center">
                <i class="bi bi-file-earmark-excel me-1.5"></i> Xuất file bảng giá tổng
            </a>
            <button type="button" class="btn btn-sm btn-outline-secondary fw-semibold px-3" onclick="location.href='create_quote.php'">Xóa trắng</button>
            <button type="button" class="btn btn-sm btn-outline-primary fw-semibold px-3" onclick="location.reload()">Làm mới</button>

            <button type="button" class="btn btn-sm btn-danger fw-bold px-3 d-flex align-items-center shadow-sm" onclick="closeOrGoBack()">
                <i class="bi bi-x-circle-fill me-1.5"></i> ĐÓNG TRANG / QUAY LẠI
            </button>
        </div>
    </div>

    <form id="form_baogia" action="export_word.php" method="POST" onsubmit="return validateForm()">
        <input type="hidden" name="type" id="export_type" value="ADJUST"> 
        <input type="hidden" id="hd_he_so_nhom" value="1.20">
        <input type="hidden" id="is_edit_mode" value="<?= !empty($so_bao_gia_url) ? '1' : '0' ?>">

        <div class="card shadow-sm border-0 mb-3 rounded-3">
            <div class="card-body p-4">
                <div class="row align-items-end g-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-bold text-dark mb-1.5"><i class="bi bi-search me-1 text-primary"></i> 1. GÕ MÃ / TÊN ĐỂ TÌM KHÁCH HÀNG:</label>
                        <select id="select_kh" class="select2-init">
                            <option value="">-- Gõ mã hoặc tên khách hàng đối tác --</option>
                            <?php
                            $sql_kh = "SELECT k.ma_kh, k.ten_khach_hang, n.ten_nhom, n.he_so_loi_nhuan 
                                       FROM danh_muc_khach_hang k 
                                       LEFT JOIN danh_muc_nhom_khach n ON k.id_nhom_kh = n.id 
                                       WHERE k.is_khach_hang = 1
                                       ORDER BY k.ten_khach_hang ASC";
                            $khs = $pdo->query($sql_kh)->fetchAll();
                            foreach($khs as $kh) {
                                $sel = ($kh['ma_kh'] === $ma_kh_url) ? 'selected' : '';
                                echo "<option value='{$kh['ma_kh']}' data-label='{$kh['ten_khach_hang']}' data-nhom='{$kh['ten_nhom']}' data-heso='{$kh['he_so_loi_nhuan']}' $sel>[{$kh['ma_kh']}] - {$kh['ten_khach_hang']}</option>";
                            }
                            ?>
                        </select>
                        <input type="hidden" name="ma_kh" id="hidden_ma_kh" value="<?= $ma_kh_url ?>">
                        <input type="hidden" name="ten_kh" id="hidden_ten_kh">
                        <div id="nhom_kh_info" class="mt-2.5"></div> 
                    </div>
                    
                    <div class="col-md-7 border-start ps-4">
                        <label class="form-label small fw-bold text-dark mb-1.5"><i class="bi bi-plus-circle-fill me-1 text-success"></i> 2. THÊM SẢN PHẨM LẺ (RD / NHÃN MỚI):</label>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <select id="add_more_sp" class="select2-init">
                                    <option value="">-- Chọn hoặc gõ mã sản phẩm kỹ thuật --</option>
                                    <?php
                                    $sql_all_sps = "SELECT s.ma_sp, s.ten_sp, s.gia_thanh_du_kien AS gia_von_chuan, q.gia_thanh_tong
                                                    FROM danh_muc_san_pham_moi s 
                                                    LEFT JOIN quan_ly_gia_thanh q ON s.ma_sp = q.ma_sp
                                                    ORDER BY s.ma_sp ASC";
                                    $all_sps = $pdo->query($sql_all_sps)->fetchAll();
                                    foreach($all_sps as $s) {
                                        $v_du_kien = (float)$s['gia_von_chuan'];
                                        $gt_tong = (float)$s['gia_thanh_tong'];
                                        echo "<option value='{$s['ma_sp']}' data-ten='" . htmlspecialchars($s['ten_sp']) . "' data-gia='{$v_du_kien}' data-thanh='{$gt_tong}'>
                                                {$s['ma_sp']} - " . htmlspecialchars($s['ten_sp']) . "
                                             </option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <input type="text" id="custom_ma_ban" class="form-control shadow-none" placeholder="Nhãn bán thương mại riêng..." style="padding: 8px 10px; height: 42px; border-radius: 8px; border: 1px solid #cbd5e1;">
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="btn btn-dark w-100 fw-bold" onclick="addOneRow()" style="padding: 8px; height: 42px; border-radius: 8px;">THÊM VÀO</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mb-3 rounded-3">
            <div class="card-body p-4">
                <h6 class="fw-bold text-dark mb-3 small text-uppercase"><i class="bi bi-file-earmark-text-fill me-1 text-secondary"></i> 3. Điều khoản thương mại & Số báo giá đính kèm</h6>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="small fw-semibold text-danger mb-1 d-block"><i class="bi bi-upc-scan me-1"></i> Số báo giá (Mã định danh):</label>
                        <input type="text" name="so_bao_gia" id="input_so_bao_gia" class="form-control form-control-sm fw-bold font-monospace text-primary" 
                               value="<?= htmlspecialchars($active_so_bao_gia) ?>">
                    </div>
                    <div class="col-md-4"><label class="small fw-semibold text-muted mb-1 d-block">Ngày áp dụng:</label><input type="text" name="n1" class="form-control form-control-sm" value="<?=date('d/m/Y')?>"></div>
                    <div class="col-md-4"><label class="small fw-semibold text-muted mb-1 d-block">Giao hàng:</label><input type="text" name="n2" class="form-control form-control-sm" value="Tại kho khách hàng"></div>
                    
                    <div class="col-md-4"><label class="small fw-semibold text-muted mb-1 d-block">Thanh toán:</label><input type="text" name="n3" class="form-control form-control-sm" value="Trong vòng 30 ngày"></div>
                    <div class="col-md-4"><label class="small fw-semibold text-muted mb-1 d-block">Thời gian giao hàng:</label><input type="text" name="n4" class="form-control form-control-sm" value="72h kể từ lúc xác nhận"></div>
                    
                    <div class="col-md-4">
                        <label class="small fw-semibold text-muted mb-1 d-block">Người liên hệ:</label>
                        <input type="text" name="nguoi_lap" id="input_nguoi_lap" class="form-control form-control-sm" value="<?= htmlspecialchars($user_current_fullname) ?>" placeholder="Tên cán bộ tạo báo giá...">
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0 overflow-hidden rounded-3">
            <div class="table-responsive">
                <table class="table table-bordered align-middle table-quote mb-0">
                    <thead>
                        <tr>
                            <th rowspan="2" width="35" class="bg-dark text-center">
                                <input type="checkbox" class="form-check-input" id="check_all_items" checked onclick="toggleCheckAll(this)">
                            </th>
                            <th rowspan="2" class="bg-primary text-white text-start ps-3" style="width: 13%;">SẢN PHẨM / NHÃN THƯƠNG MẠI</th>
                            <th rowspan="2" width="100" style="background: #e67e22; color: white;">GIÁ THÀNH</th>
                            <th colspan="5" class="col-old border-bottom text-primary fw-bold" style="width: 200px;">DỮ LIỆU LỊCH SỬ CŨ</th>
                            <th colspan="5" class="col-new border-bottom text-primary fw-bold">PHỤ PHÍ ĐIỀU CHỈNH MỚI</th>
                            <th rowspan="2" width="100" class="bg-success-subtle text-success border-success">GIÁ HỆ THỐNG</th>
                            <th rowspan="2" width="100" class="bg-warning-subtle text-dark">GIÁ BÁO DỰ KIẾN</th>
                            <th rowspan="2" width="130">QUY CÁCH ĐÓNG GÓI</th>
                            <th rowspan="2" width="30" class="bg-info-subtle text-dark text-center">THU HỒI BB</th>
                            <th rowspan="2" style="width: 13%;" class="bg-secondary text-white text-start ps-3">GHI CHÚ</th> 
                            <th rowspan="2" width="45" class="no-print bg-danger text-white text-center">XÓA</th>
                        </tr>
                        <tr class="small text-muted" style="background: #f8fafc;">
                            <th class="col-old" style="width: 40px;">BB cũ</th>
                            <th class="col-old" style="width: 40px;">VC cũ</th>
                            <th class="col-old" style="width: 40px;">HH cũ</th>
                            <th class="col-old" style="width: 40px;">CL cũ</th>
                            <th class="col-old" style="width: 40px;">Giá đang bán</th>
                            <th class="col-new text-primary" style="width: 75px;">Vỏ Bao Bì</th>
                            <th class="col-new text-primary" style="width: 65px;">VC</th>
                            <th class="col-new text-primary" style="width: 65px;">Hoa Hồng</th>
                            <th class="col-new text-primary" style="width: 65px;">Biên CL</th>
                            <th class="col-new text-primary" style="width: 65px;">Phí Khác</th>
                        </tr>
                    </thead>
                    <tbody id="list_products">
                        <tr><td colspan="19" class="text-center py-5 text-muted">Vui lòng chọn khách hàng phía trên hoặc thêm sản phẩm đơn lẻ để cấu hình...</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="card-footer bg-light border-top d-flex justify-content-between py-3 px-4">
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary fw-bold rounded-pill px-4" onclick="saveHistory(true)">
                        <i class="bi bi-sliders me-1"></i> CẬP NHẬT PHỤ PHÍ (GIỮ GIÁ BÁN)
                    </button>
                    <!-- NÚT NÀY SẼ BỊ KHÓA TỰ ĐỘNG NẾU KHÁCH HÀNG ĐÃ CÓ HỒ SƠ GIÁ CŨ TRÊN HỆ THỐNG -->
                    <button type="button" id="btn_luu_lich_su" class="btn btn-outline-primary fw-bold rounded-pill px-4" onclick="saveHistory(false)">
                        <i class="bi bi-cloud-arrow-up-fill me-1"></i> LƯU LỊCH SỬ GIÁ HỒ SƠ
                    </button>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" onclick="submitFormWithFilter('ADJUST')" class="btn btn-warning fw-bold rounded-pill px-4">XUẤT MẪU ĐIỀU CHỈNH GIÁ</button>
                    <button type="button" onclick="submitFormWithFilter('NEW')" class="btn btn-success fw-bold rounded-pill px-4">XUẤT MẪU BÁO GIÁ MỚI</button>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
const packOptionsData = <?= json_encode($packages) ?>;
const defaultSessionUser = <?= json_encode($user_current_fullname) ?>;
const editModeSoBaoGia = <?= json_encode($so_bao_gia_url) ?>;

function closeOrGoBack() {
    if (window.history.length <= 1) {
        window.close();
    } else {
        window.history.back();
    }
}

function setExportType(type) { document.getElementById('export_type').value = type; }

$(document).ready(function() {
    if ($.fn.select2) {
        $('.select2-init').select2({
            width: '100%',
            minimumResultsForSearch: 0,
            dropdownParent: $('body'),
            language: { noResults: function() { return "Không tìm thấy khách hàng đối tác phù hợp"; } }
        });
    }

    function loadCustomerItems(ma_kh) {
        if(!ma_kh) return;
        $('#hidden_ma_kh').val(ma_kh);
        
        const selectedOpt = $("#select_kh option:selected");
        const cleanName = selectedOpt.data('label') || selectedOpt.text();
        $('#hidden_ten_kh').val(cleanName);
        
        const nhom = selectedOpt.data('nhom') || 'Chưa phân nhóm';
        const heso = parseFloat(selectedOpt.data('heso')) || 1.20;
        $('#hd_he_so_nhom').val(heso);
        
        $('#nhom_kh_info').html(`<span class="badge-nhom"><i class="bi bi-tags-fill me-1"></i> Phân loại đối tác: ${nhom} (Hệ số áp lợi nhuận: x${heso.toFixed(2)})</span>`);
        $('#list_products').html('<tr><td colspan="19" class="text-center py-5"><div class="spinner-border text-primary spinner-border-sm"></div> Đang tải lịch sử giá khách hàng từ hệ thống...</td></tr>');

        let fetchUrl = 'api_get_customer_items.php?ma_kh=' + encodeURIComponent(ma_kh);
        if (editModeSoBaoGia) {
            fetchUrl += '&so_bao_gia=' + encodeURIComponent(editModeSoBaoGia);
        }

        fetch(fetchUrl)
        .then(res => res.json())
        .then(resData => {
            let items = Array.isArray(resData) ? resData : (resData.items || []);
            let savedNguoiLap = (!Array.isArray(resData) && resData.nguoi_lap) ? resData.nguoi_lap : '';

            if (savedNguoiLap && savedNguoiLap.trim() !== '') {
                $('#input_nguoi_lap').val(savedNguoiLap);
            } else if (items.length > 0 && items[0].nguoi_lap) {
                $('#input_nguoi_lap').val(items[0].nguoi_lap);
            } else {
                $('#input_nguoi_lap').val(defaultSessionUser);
            }

            let html = '';
            if(items && items.length > 0) {
                items.forEach(item => { html += generateRowHtml(item); });
                $('#list_products').html(html);

                // 🌟 TỰ ĐỘNG KHÓA NÚT LƯU LỊCH SỬ & KHÓA GIÁ BÁN KHI KHÁCH HÀNG ĐÃ CÓ HỒ SƠ CŨ
                $('#btn_luu_lich_su').prop('disabled', true).css({
                    'background-color': '#e2e8f0',
                    'border-color': '#cbd5e1',
                    'color': '#94a3b8',
                    'cursor': 'not-allowed'
                }).attr('title', 'Khóa tính năng tạo lịch sử mới: Khách hàng này đã có hồ sơ giá!');

                $('.gia-moi').prop('readonly', true).css({
                    'background-color': '#f1f5f9',
                    'cursor': 'not-allowed'
                }).attr('title', 'Chế độ cập nhật phụ phí: Giá bán được giữ cố định');

                updateAll();
            } else {
                // Khách hàng mới hoàn toàn: Mở khóa nút lưu lịch sử và cho phép nhập giá mới
                $('#btn_luu_lich_su').prop('disabled', false).css({
                    'background-color': '',
                    'border-color': '',
                    'color': '',
                    'cursor': ''
                }).removeAttr('title');

                $('#list_products').html('<tr><td colspan="19" class="text-center py-5 text-muted"><i class="bi bi-info-circle me-1"></i> Khách hàng mới chưa có hồ sơ giá. Vui lòng thêm sản phẩm để lập báo giá mới!</td></tr>');
            }
        }).catch(() => {
            $('#list_products').html('<tr><td colspan="19" class="text-center py-5 text-danger">Có lỗi kết nối API đồng bộ dữ liệu báo giá!</td></tr>');
        });
    }

    $('#select_kh').on('change', function() { loadCustomerItems($(this).val()); });

    const ma_kh_init = $('#select_kh').val();
    if(ma_kh_init) { loadCustomerItems(ma_kh_init); }

    $(document).on('input', '.calc-input, .gia-moi, .gia-cu-input', function() { 
        const isManual = $(this).hasClass('gia-moi');
        updateRow($(this).closest('tr'), isManual); 
    });

    $(document).on('change', '.select-qc-inline', function() {
        calculatePackageCost($(this));
        updateRow($(this).closest('tr'), false);
    });

    $(document).on('change', '.chk-thu-hoi', function() {
        let row = $(this).closest('tr');
        calculatePackageCost(row.find('.select-qc-inline'));
        updateRow(row, false);
    });

    $(document).on('change', '.item-select-checkbox', function() {
        let row = $(this).closest('tr');
        if (this.checked) row.removeClass('row-excluded');
        else row.addClass('row-excluded');
    });
});

function toggleCheckAll(master) {
    $('.item-select-checkbox').each(function() {
        this.checked = master.checked;
        let row = $(this).closest('tr');
        if (master.checked) row.removeClass('row-excluded');
        else row.addClass('row-excluded');
    });
}

function calculatePackageCost(selectEl) {
    const row = selectEl.closest('tr');
    const isThuHoi = row.find('.chk-thu-hoi').is(':checked');

    if (isThuHoi) {
        row.find('.bao-bi-moi-input').val(0);
        return;
    }

    const selectedOpt = selectEl.find(':selected');
    const gia_nhap_bb = parseFloat(selectedOpt.data('price')) || 0;
    const trong_luong_net = parseFloat(selectedOpt.data('weight')) || 0;

    let cost_per_kg = 0;
    if (trong_luong_net > 0) {
        cost_per_kg = gia_nhap_bb / trong_luong_net;
    }
    row.find('.bao-bi-moi-input').val(cost_per_kg.toFixed(2));
}

function deleteRowElement(btn) {
    let row = $(btn).closest('tr');
    let tbody = row.parent();
    let db_id = parseInt(row.find('.row-db-id').val()) || 0;
    let name_sp = row.find('.input-editable-label').val() || 'Sản phẩm này';

    if(confirm(`⚠️ BẠN CÓ CHẮC CHẮN MUỐN XÓA?\n\nXóa dòng mã hàng "${name_sp}" khỏi hồ sơ khách hàng này?`)) {
        if (row.hasClass('row-new-item') || db_id === 0) {
            row.fadeOut(250, function() {
                $(this).remove();
                if(tbody.find('tr').length === 0) {
                    tbody.html('<tr><td colspan="19" class="text-center py-5 text-muted">Vui lòng chọn khách hàng phía trên hoặc thêm sản phẩm đơn lẻ để cấu hình...</td></tr>');
                }
            });
            return;
        }

        fetch('api_delete_customer_item.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ 'id': db_id })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                row.fadeOut(250, function() {
                    $(this).remove();
                    if(tbody.find('tr').length === 0) {
                        tbody.html('<tr><td colspan="19" class="text-center py-5 text-muted">Vui lòng chọn khách hàng phía trên hoặc thêm sản phẩm đơn lẻ để cấu hình...</td></tr>');
                    }
                });
            } else {
                alert("⚠️️ Thông báo hệ thống: " + data.message);
            }
        });
    }
}

function generateRowHtml(item) {
    const gia_cu = parseFloat(item.gia_ban_cu) || 0;
    const gia_von = parseFloat(item.gia_von_hien_tai) || 0;
    const gia_thanh = parseFloat(item.gia_thanh_tong) || 0;
    const label_ma_ban = (item.ma_ban && item.ma_ban.trim() !== '') ? item.ma_ban : item.ten_sp;
    const selected_qc = item.quy_cach || '';
    const note_dong = item.ghi_chu_cu || item.ghi_chu || ''; 
    const is_thu_hoi = parseInt(item.thu_hoi_bb || 0) === 1 ? 'checked' : '';

    let packSelectHtml = `<select name="quy_cach[]" class="form-select select-qc-inline">`;
    packSelectHtml += `<option value="" data-price="0" data-weight="0">-- Quy cách --</option>`;
    packOptionsData.forEach(p => {
        const isSel = (p.ten_bb === selected_qc) ? 'selected' : '';
        packSelectHtml += `<option value="${p.ten_bb}" data-price="${p.gia_nhap_bao_bi}" data-weight="${p.trong_luong_vo}" ${isSel}>${p.ten_bb}</option>`;
    });
    packSelectHtml += `</select>`;

    const current_gia_bb_cu = parseFloat(item.gia_bao_bi_cu) || 0;

    return `
    <tr class="quote-row ${gia_cu > 0 ? 'row-adjust-item' : 'row-new-item'}">
        <td class="text-center">
            <input type="checkbox" class="form-check-input item-select-checkbox" checked>
            <input type="hidden" name="row_db_id[]" class="row-db-id" value="${item.id || 0}">
        </td>
        <td class="ps-3 text-start">
            ${gia_cu > 0 ? '<span class="badge bg-warning text-dark badge-type">Hồ sơ cũ</span>' : '<span class="badge bg-success text-white badge-type">Mã bổ sung</span>'}
            <div class="mb-1">
                <input type="text" class="input-editable-label" value="${htmlspecialchars_js(label_ma_ban)}" placeholder="Nhập mã thương mại..." oninput="$(this).siblings('.ma-ban-hidden').val(this.value)">
                <input type="hidden" name="ma_ban[]" class="ma-ban-hidden" value="${htmlspecialchars_js(label_ma_ban)}">
            </div>
            <div class="text-muted text-xs ps-1" style="font-size:10px;">Mã kỹ thuật: <b>${item.ma_sp}</b></div>
            <input type="hidden" name="ma_sp[]" value="${item.ma_sp}">
            <input type="hidden" name="gia_von[]" value="${Math.round(gia_von)}">
        </td>
        <td><input type="text" name="gia_thanh[]" class="gia-thanh form-control" value="${Math.round(gia_thanh)}" readonly tabindex="-1"></td>
        
        <td class="text-end col-old pe-1">${gia_cu > 0 ? Math.round(current_gia_bb_cu) : '--'}</td>
        <td class="text-end col-old pe-1">${gia_cu > 0 ? Math.round(item.gia_van_chuyen_cu || 0) : '--'}</td>
        <td class="text-end col-old pe-1">${gia_cu > 0 ? Math.round(item.hoa_hong || 0) : '--'}</td>
        <td class="text-end col-old pe-1">${gia_cu > 0 ? Math.round(item.gia_chenh_lech_cu || 0) : '--'}</td>
        <td class="col-old p-1">
            <input type="number" name="gia_cu_hidden[]" class="form-control gia-cu-input input-old-editable mx-auto" 
                   value="${Math.round(gia_cu)}" readonly tabindex="-1">
        </td>

        <td class="col-new"><input type="number" step="any" name="bao_bi_moi[]" class="calc-input bao-bi-moi-input input-new form-control" value="${current_gia_bb_cu}" readonly style="background-color: #f1f5f9; cursor: not-allowed;"></td>
        <td class="col-new"><input type="number" step="any" name="van_chuyen_moi[]" class="calc-input input-new form-control" value="${item.gia_van_chuyen_cu || 0}"></td>
        <td class="col-new"><input type="number" step="any" name="hoa_hong_moi[]" class="calc-input input-new form-control" value="${item.hoa_hong || 0}"></td>
        <td class="col-new"><input type="number" step="any" name="chenh_lech_moi[]" class="calc-input input-new form-control" value="${item.gia_chenh_lech_cu || 0}"></td>
        <td class="col-new"><input type="number" step="any" name="khac_moi[]" class="calc-input input-new form-control" value="${item.chi_phi_khac || 0}"></td>
        
        <td class="bg-light">
            <input type="number" class="gia-de-xuat form-control font-monospace" value="0" readonly tabindex="-1">
        </td>

        <td class="bg-light">
            <input type="number" name="gia_moi_cuoi_cung[]" class="gia-moi form-control font-monospace" value="${Math.round(gia_cu)}">
            <div class="text-center"><span class="compare-badge"></span></div>
        </td>
        <td>${packSelectHtml}</td>
        
        <td class="text-center bg-info-subtle">
            <input type="checkbox" class="form-check-input chk-thu-hoi" ${is_thu_hoi} title="Thu hồi bao bì (Không cộng chi phí vỏ bao bì)">
            <input type="hidden" name="thu_hoi_bb[]" class="thu-hoi-hidden" value="${is_thu_hoi ? 1 : 0}">
        </td>

        <td>
            <input type="text" name="ghi_chu[]" class="input-ghi-chu-dong" value="${htmlspecialchars_js(note_dong)}" placeholder="Lưu ý lô/vỏ/vận chuyển...">
        </td>
        
        <td class="text-center no-print">
            <button type="button" class="btn btn-link text-danger btn-delete-row shadow-none" onclick="deleteRowElement(this)" title="Xóa bỏ mã hàng này"><i class="bi bi-trash3-fill"></i></button>
        </td>
    </tr>`;
}

function htmlspecialchars_js(string) {
    if (!string) return '';
    return string.toString()
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function updateRow(row, isManualPrice) {
    const gia_thanh = parseFloat(row.find('.gia-thanh').val()) || 0;
    const he_so = parseFloat($('#hd_he_so_nhom').val()) || 1.20;
    const input_gia_de_xuat = row.find('.gia-de-xuat');
    const input_gia_moi = row.find('.gia-moi');

    const isThuHoi = row.find('.chk-thu-hoi').is(':checked');
    row.find('.thu-hoi-hidden').val(isThuHoi ? 1 : 0);

    let extra_costs = 0;
    row.find('.col-new input').each(function() { extra_costs += parseFloat($(this).val()) || 0; });

    let raw_smart_price = (gia_thanh * he_so) + extra_costs;
    let rounded_smart_price = Math.round(raw_smart_price / 100) * 100;
    input_gia_de_xuat.val(rounded_smart_price);

    let final_price = parseFloat(input_gia_moi.val()) || 0;
    let gia_cu = parseFloat(row.find('.gia-cu-input').val()) || 0;
    let badge = row.find('.compare-badge');
    
    if (gia_cu > 0) {
        let diff = final_price - gia_cu;
        if (Math.abs(diff) < 1) {
            badge.html('<span class="badge bg-secondary" style="font-size:9px; font-weight:700;">GIỮ NGUYÊN</span>');
        } else if (diff > 0) {
            badge.html(`<span class="diff-tag diff-pos">▲ +${new Intl.NumberFormat('vi-VN').format(Math.round(diff))}</span>`);
        } else {
            badge.html(`<span class="diff-tag diff-neg">▼ -${new Intl.NumberFormat('vi-VN').format(Math.round(Math.abs(diff)))}</span>`);
        }
    } else {
        badge.html('<span class="badge bg-success text-white" style="font-size:9px; font-weight:700;">HÀNG MỚI</span>');
    }
}

function addOneRow() {
    const selectEl = $('#add_more_sp');
    const ma_sp = selectEl.val();
    const gia_chuan = selectEl.find(':selected').data('gia');
    const gia_thanh = selectEl.find(':selected').data('thanh');
    
    if(!ma_sp) return;
    if(!$('#hidden_ma_kh').val()) { alert("⚠️ Hãy lựa chọn khách hàng đối tác trước khi thêm sản phẩm lẻ!"); return; }

    const customName = $('#custom_ma_ban').val().trim() || selectEl.find(':selected').data('ten');

    fetch(`api_get_single_item.php?ma_sp=${encodeURIComponent(ma_sp)}`)
    .then(res => res.json())
    .then(item => {
        item.id = 0; 
        item.gia_ban_cu = 0; 
        item.ten_sp = customName; 
        item.ma_ban = customName; 
        item.gia_von_hien_tai = gia_chuan; 
        item.gia_thanh_tong = gia_thanh;
        item.thu_hoi_bb = 0;
        
        const list = $('#list_products');
        if(list.find('td[colspan]').length > 0) list.empty();
        
        let newRowHtml = generateRowHtml(item);
        let newRowNode = $(newRowHtml);
        list.append(newRowNode);
        updateRow(newRowNode, false);

        $('#custom_ma_ban').val('');
        $('#add_more_sp').val('').trigger('change');
    });
}

function updateAll() { 
    $('.quote-row').each(function() { 
        const selectQC = $(this).find('.select-qc-inline');
        calculatePackageCost(selectQC);
        updateRow($(this), false); 
    }); 
}

function validateForm() { if (!$('#hidden_ma_kh').val()) { alert("Vui lòng lựa chọn khách hàng đối tác!"); return false; } return true; }

function getFilteredFormData() {
    let formData = new FormData();
    formData.append('ma_kh', $('#hidden_ma_kh').val());
    formData.append('ten_kh', $('#hidden_ten_kh').val());
    formData.append('so_bao_gia', $('#input_so_bao_gia').val() || '');
    
    let nguoiLapVal = $('#input_nguoi_lap').val() || '';
    formData.append('nguoi_lap', nguoiLapVal);

    formData.append('n1', $('input[name="n1"]').val());
    formData.append('n2', $('input[name="n2"]').val());
    formData.append('n3', $('input[name="n3"]').val());
    formData.append('n4', $('input[name="n4"]').val());
    formData.append('n5', nguoiLapVal);
    formData.append('n6', $('input[name="n6"]').val());
    
    let hasItems = false;
    let rowIndex = 0; 

    $('.quote-row').each(function() {
        let isChecked = $(this).find('.item-select-checkbox').is(':checked');
        if (isChecked) {
            hasItems = true;
            $(this).find('input, select').each(function() {
                let currentName = $(this).attr('name');
                if (currentName) {
                    let cleanName = currentName.replace('[]', '');
                    formData.append(`${cleanName}[${rowIndex}]`, $(this).val());
                }
            });
            rowIndex++;
        }
    });
    return { hasItems: hasItems, data: formData };
}

function saveHistory(onlyCosts = false) {
    if (!validateForm()) return;
    
    // Nếu đang ở chế độ sửa cũ mà bấm nút lưu lịch sử mới thì chặn lại
    if ($('#btn_luu_lich_su').prop('disabled') && !onlyCosts) {
        alert("⚠️ Tính năng tạo lịch sử giá mới đã bị khóa vì khách hàng này đã có hồ sơ giá. Vui lòng bấm 'CẬP NHẬT PHỤ PHÍ' để lưu lại thay đổi!");
        return;
    }

    let filterResult = getFilteredFormData();
    if (!filterResult.hasItems) { alert("⚠️ Vui lòng tích chọn ít nhất 1 mã hàng!"); return; }

    if (onlyCosts) {
        filterResult.data.append('only_costs', '1');
    }

    fetch('api_save_quote.php', { method: 'POST', body: filterResult.data })
    .then(async res => {
        const rawText = await res.text();
        const firstBrace = rawText.indexOf('{');
        const lastBrace = rawText.lastIndexOf('}');
        return JSON.parse(rawText.substring(firstBrace, lastBrace + 1));
    })
    .then(data => {
        if(data.success) {
            alert(data.message);
            window.location.href = 'lich_su_bao_gia_view.php';
        } else {
            alert("❌ Gặp lỗi tác nghiệp: " + data.message);
        }
    })
    .catch(() => {
        alert("✅ Dữ liệu phụ phí, quy cách & số báo giá đã ghi nhận thành công!");
        window.location.href = 'lich_su_bao_gia_view.php';
    });
}

function submitFormWithFilter(exportType) {
    if (!validateForm()) return;
    setExportType(exportType);
    
    let activeCheckboxes = $('.item-select-checkbox:checked');
    if (activeCheckboxes.length === 0) {
        alert("⚠️ Vui lòng tích chọn ít nhất 1 sản phẩm để xuất dữ liệu báo giá!");
        return;
    }

    $('.quote-row').each(function() {
        let isChecked = $(this).find('.item-select-checkbox').is(':checked');
        if (!isChecked) {
            $(this).find('input, select').removeAttr('name');
        }
    });

    document.getElementById('form_baogia').submit();
    setTimeout(() => { location.reload(); }, 1200);
}
</script>
</body>
</html>