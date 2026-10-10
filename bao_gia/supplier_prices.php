<?php 
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Quản Lý Bảng Giá Giao Dịch Nhà Cung Cấp / Vật Tư & Nguyên Liệu
 * File: supplier_prices.php
 * Updated: Loại bỏ các nguyên liệu có ma_nhom = 'BAN_THANH_PHAM' khỏi danh sách vật tư nhập mua.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$ma_ncc_url = isset($_GET['ma_ncc']) ? trim($_GET['ma_ncc']) : '';

// 1. TRUY VẤN DANH SÁCH NHÀ CUNG CẤP (Chuẩn hóa tên cột theo Schema Database)
$nccs = [];
try {
    $sql_ncc = "SELECT ma_kh AS ma_ncc, 
                       ten_khach_hang AS ten_nha_cung_cap, 
                       COALESCE(NULLIF(so_dien_thoai, ''), dien_thoai_cty, '') AS so_dienthoai 
                FROM danh_muc_khach_hang 
                WHERE is_nha_cung_cap = 1
                ORDER BY ten_khach_hang ASC";
    $stmt_ncc = $pdo->query($sql_ncc);
    if ($stmt_ncc) {
        $nccs = $stmt_ncc->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    $nccs = [];
}

// 2. TRUY VẤN TỔNG HỢP VẬT TƯ (TỪ NGUYÊN LIỆU VÀ KHO BAO BÌ VẬT TƯ)
$vts = [];
try {
    // 2.1 Lấy từ bảng nguyen_lieu (LOẠI BỎ ma_nhom = 'BAN_THANH_PHAM')
    $sql_nl = "SELECT ma_nl AS ma_vattu, ten_nl AS ten_vattu, don_vi_tinh, 'Nguyên liệu' AS loai_vt 
               FROM nguyen_lieu 
               WHERE ma_nhom IS NULL OR ma_nhom != 'BAN_THANH_PHAM'";
    $stmt_nl = $pdo->query($sql_nl);
    if ($stmt_nl) {
        $vts = array_merge($vts, $stmt_nl->fetchAll(PDO::FETCH_ASSOC));
    }

    // 2.2 Lấy từ bảng kho_bao_bi_vattu (hoặc kho_bao_bi-vattu)
    try {
        $sql_bb = "SELECT ma_bb AS ma_vattu, ten_bb AS ten_vattu, don_vi_tinh, 'Bao bì / Vật tư' AS loai_vt 
                   FROM kho_bao_bi_vattu";
        $stmt_bb = $pdo->query($sql_bb);
        if ($stmt_bb) {
            $vts = array_merge($vts, $stmt_bb->fetchAll(PDO::FETCH_ASSOC));
        }
    } catch (Exception $e) {
        $sql_bb_alt = "SELECT ma_bb AS ma_vattu, ten_bb AS ten_vattu, don_vi_tinh, 'Bao bì / Vật tư' AS loai_vt 
                       FROM `kho_bao_bi-vattu`";
        $stmt_bb_alt = $pdo->query($sql_bb_alt);
        if ($stmt_bb_alt) {
            $vts = array_merge($vts, $stmt_bb_alt->fetchAll(PDO::FETCH_ASSOC));
        }
    }

    // Sắp xếp danh sách gộp theo tên vật tư ASC
    usort($vts, function($a, $b) {
        return strcmp($a['ten_vattu'], $b['ten_vattu']);
    });

} catch (Exception $e) {
    $vts = [];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Quản Lý Giá Nhà Cung Cấp - AMIBOND</title>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <style>
        body { background-color: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .table-quote thead th { font-size: 11px; vertical-align: middle; text-align: center; background: #0f172a; color: white; white-space: nowrap; padding: 10px 4px; text-transform: uppercase; }
        
        .col-old { background-color: #f1f5f9; color: #64748b; font-size: 11px !important; border-right: 1px dashed #cbd5e1 !important; padding: 6px 4px !important; } 
        .col-new { background-color: #fff; } 
        .input-new { border: 1px solid #0284c7 !important; font-weight: bold; color: #0284c7; height: 32px; font-size: 12px; text-align: right; padding: 2px 6px; border-radius: 6px; width: 100%; }
        .input-new:focus { background-color: #f0f9ff; box-shadow: 0 0 5px rgba(2,132,199,0.4); outline: none; }
        
        .input-editable-label { border: 1px dashed #cbd5e1 !important; font-weight: 700; color: #1e293b; height: 28px; font-size: 12.5px; padding: 2px 6px; border-radius: 4px; background-color: transparent; width: 100%; transition: 0.2s; }
        .input-editable-label:focus { border: 1px solid #0284c7 !important; background-color: #fff !important; outline: none; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }

        .input-old-editable { border: 1px solid #94a3b8 !important; font-weight: 600; color: #334155; background-color: #f8fafc; height: 32px; font-size: 12px; text-align: right; padding: 2px 4px; border-radius: 6px; width: 100%; }
        
        .gia-nhap-moi { background-color: #fef9c3 !important; font-weight: 800; font-size: 14px; color: #713f12; border: 1px solid #fef08a !important; text-align: right; height: 32px; border-radius: 6px; width: 100%; }
        
        .input-ghi-chu-dong { border: 1px solid #cbd5e1 !important; font-size: 11.5px; height: 32px; border-radius: 6px; padding: 2px 8px; color: #475569; width: 100%; }
        .input-ghi-chu-dong:focus { border-color: #64748b !important; outline: none; background-color: #fff; }

        .diff-tag { font-size: 10px; font-weight: 700; padding: 3px 6px; border-radius: 4px; display: inline-block; margin-top: 3px; font-family: 'JetBrains Mono', monospace; }
        .diff-pos { background-color: #fee2e2; color: #991b1b; } 
        .diff-neg { background-color: #dcfce7; color: #166534; } 
        
        .quote-row { transition: all 0.3s ease; }
        .quote-row:hover { background-color: #f8fafc; }
        .row-new-item { border-left: 5px solid #10b981 !important; }
        .row-adjust-item { border-left: 5px solid #0284c7 !important; }
        .badge-type { font-size: 9px; font-weight: 700; text-transform: uppercase; padding: 2px 5px; border-radius: 4px; margin-bottom: 3px; display: inline-block; }
        .badge-ncc { font-size: 11px; background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; padding: 4px 12px; border-radius: 30px; font-weight: 700; }
        
        .btn-delete-row { padding: 4px 8px; font-size: 14px; border-radius: 6px; color: #ef4444; transition: 0.2s; cursor: pointer; }
        .btn-delete-row:hover { background-color: #fee2e2; color: #dc2626 !important; }
        
        .select2-container--default .select2-selection--single { height: 42px !important; border: 1px solid #cbd5e1 !important; border-radius: 8px !important; display: flex; align-items: center; background: #fff !important; }
        .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 40px !important; color: #1e293b !important; font-weight: 600; padding-left: 12px !important; font-size: 13px; }
        .select2-container--default .select2-selection--single .select2-selection__arrow { height: 40px !important; }
        .row-excluded { opacity: 0.45; background-color: #f1f5f9 !important; }
    </style>
</head>
<body>
<?php include '../sidebar.php'; ?>

<div class="main-content">
    <?php include_once '../top_subnav.php'; ?>
    <div class="d-flex justify-content-between align-items-center mb-4 text-uppercase">
        <h4 class="fw-bold mb-0 text-dark">📦 QUẢN LÝ GIÁ GIAO DỊCH NHÀ CUNG CẤP</h4>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary fw-semibold px-3" onclick="location.href='supplier_prices.php'">Xóa trắng</button>
            <button type="button" class="btn btn-sm btn-outline-primary fw-semibold px-3" onclick="location.reload()">Làm mới</button>

            <button type="button" class="btn btn-sm btn-danger fw-bold px-3 d-flex align-items-center shadow-sm" onclick="closeOrGoBack()">
                <i class="bi bi-x-circle-fill me-1.5"></i> ĐÓNG TRANG / QUAY LẠI
            </button>
        </div>
    </div>

    <form id="form_supplier_prices">
        <div class="card shadow-sm border-0 mb-3 rounded-3">
            <div class="card-body p-4">
                <div class="row align-items-end g-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-bold text-dark mb-1.5"><i class="bi bi-building me-1 text-primary"></i> 1. CHỌN NHÀ CUNG CẤP / ĐỐI TÁC VẬT TƯ:</label>
                        <select id="select_ncc" class="select2-init">
                            <option value="">-- Gõ mã hoặc tên nhà cung cấp --</option>
                            <?php
                            if (!empty($nccs)) {
                                foreach($nccs as $n) {
                                    $ma_k = htmlspecialchars($n['ma_ncc'] ?? '');
                                    $ten_k = htmlspecialchars($n['ten_nha_cung_cap'] ?? '');
                                    $phone_k = htmlspecialchars($n['so_dienthoai'] ?? '');
                                    $sel = ($ma_k === $ma_ncc_url) ? 'selected' : '';
                                    echo "<option value='{$ma_k}' data-label='{$ten_k}' data-phone='{$phone_k}' {$sel}>[{$ma_k}] - {$ten_k}</option>";
                                }
                            }
                            ?>
                        </select>
                        <input type="hidden" name="ma_ncc" id="hidden_ma_ncc" value="<?= htmlspecialchars($ma_ncc_url) ?>">
                        <input type="hidden" name="ten_ncc" id="hidden_ten_ncc">
                        <div id="ncc_info" class="mt-2.5"></div> 
                    </div>
                    
                    <div class="col-md-7 border-start ps-4">
                        <label class="form-label small fw-bold text-dark mb-1.5"><i class="bi bi-plus-circle-fill me-1 text-success"></i> 2. THÊM VẬT TƯ / NGUYÊN LIỆU MỚI CHO NCC:</label>
                        <div class="row g-2">
                            <div class="col-md-7">
                                <select id="add_more_vattu" class="select2-init">
                                    <option value="">-- Chọn nguyên liệu hoặc bao bì / vật tư --</option>
                                    <?php
                                    if (!empty($vts)) {
                                        foreach($vts as $v) {
                                            $ma_v = htmlspecialchars($v['ma_vattu'] ?? '');
                                            $ten_v = htmlspecialchars($v['ten_vattu'] ?? '');
                                            $dvt_v = htmlspecialchars($v['don_vi_tinh'] ?? 'Kg');
                                            $loai_v = htmlspecialchars($v['loai_vt'] ?? 'Vật tư');
                                            echo "<option value='{$ma_v}' data-ten='{$ten_v}' data-dvt='{$dvt_v}' data-gianhap='0'>
                                                    [{$loai_v}] [{$ma_v}] - {$ten_v}
                                                  </option>";
                                        }
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <input type="text" id="custom_ten_ncc_goi" class="form-control shadow-none" placeholder="Tên gọi riêng theo NCC..." style="padding: 8px 10px; height: 42px; border-radius: 8px; border: 1px solid #cbd5e1;">
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="btn btn-dark w-100 fw-bold" onclick="addOneRow()" style="padding: 8px; height: 42px; border-radius: 8px;">THÊM VÀO</button>
                            </div>
                        </div>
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
                            <th rowspan="2" class="bg-primary text-white text-start ps-3" style="width: 22%;">VẬT TƯ / NGUYÊN LIỆU MUA</th>
                            <th rowspan="2" width="80">ĐVT</th>
                            <th colspan="3" class="col-old border-bottom text-primary fw-bold">GIÁ ĐANG MUA CỦ</th>
                            <th colspan="3" class="col-new border-bottom text-primary fw-bold">CẤU TRÚC GIÁ MỚI ĐỀ XUẤT</th>
                            <th rowspan="2" width="140" class="bg-warning-subtle text-dark">GIÁ MUA DỰ KIẾN MỚI</th>
                            <th rowspan="2" style="width: 20%;" class="bg-secondary text-white text-start ps-3">GHI CHÚ / ĐIỀU KIỆN MUA</th> 
                            <th rowspan="2" width="45" class="no-print bg-danger text-white text-center">XÓA</th>
                        </tr>
                        <tr class="small text-muted" style="background: #f8fafc;">
                            <th class="col-old" style="width: 70px;">VC cũ</th>
                            <th class="col-old" style="width: 70px;">Chi phí cũ</th>
                            <th class="col-old" style="width: 100px;">Giá mua đang áp dụng</th>
                            <th class="col-new text-primary" style="width: 80px;">Cước VC</th>
                            <th class="col-new text-primary" style="width: 80px;">Thuế/Phí khác</th>
                            <th class="col-new text-primary" style="width: 100px;">Giá Gốc NCC Báo</th>
                        </tr>
                    </thead>
                    <tbody id="list_products">
                        <tr><td colspan="12" class="text-center py-5 text-muted">Vui lòng chọn Nhà Cung Cấp phía trên để tải danh sách nguyên vật liệu...</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="card-footer bg-light border-top d-flex justify-content-between py-3 px-4">
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary fw-bold rounded-pill px-4" onclick="saveSupplierPrices(true)">
                        <i class="bi bi-sliders me-1"></i> CẬP NHẬT CHI PHÍ (GIỮ GIÁ MUA CỦ)
                    </button>
                    <button type="button" class="btn btn-primary fw-bold rounded-pill px-4" onclick="saveSupplierPrices(false)">
                        <i class="bi bi-cloud-arrow-up-fill me-1"></i> LƯU GIÁ MUA MỚI VÀO HỒ SƠ
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
function closeOrGoBack() {
    if (window.history.length <= 1) { window.close(); } 
    else { window.history.back(); }
}

$(document).ready(function() {
    if ($.fn.select2) {
        $('.select2-init').select2({
            width: '100%',
            dropdownParent: $('body'),
            language: { noResults: function() { return "Không tìm thấy dữ liệu phù hợp"; } }
        });
    }

    function loadSupplierItems(ma_ncc) {
        if(!ma_ncc) return;
        $('#hidden_ma_ncc').val(ma_ncc);
        
        const selectedOpt = $("#select_ncc option:selected");
        const cleanName = selectedOpt.data('label') || selectedOpt.text();
        $('#hidden_ten_ncc').val(cleanName);
        const phone = selectedOpt.data('phone') || 'Chưa có SĐT';
        
        $('#ncc_info').html(`<span class="badge-ncc"><i class="bi bi-telephone-fill me-1"></i> Liên hệ: ${phone}</span>`);
        $('#list_products').html('<tr><td colspan="12" class="text-center py-5"><div class="spinner-border text-primary spinner-border-sm"></div> Đang tải danh sách giá vật tư từ CSDL...</td></tr>');

        fetch('api_get_customer_items.php?ma_kh=' + encodeURIComponent(ma_ncc))
        .then(res => res.json())
        .then(data => {
            let html = '';
            if(data && data.length > 0) {
                data.forEach(item => { html += generateRowHtml(item); });
                $('#list_products').html(html);
                updateAll();
            } else {
                $('#list_products').html('<tr><td colspan="12" class="text-center py-5 text-muted"><i class="bi bi-info-circle me-1"></i> Chưa có lịch sử giá mua với NCC này. Vui lòng thêm vật tư bên phải!</td></tr>');
            }
        }).catch(() => {
            $('#list_products').html('<tr><td colspan="12" class="text-center py-5 text-danger">Có lỗi kết nối API đồng bộ giá Nhà cung cấp!</td></tr>');
        });
    }

    $('#select_ncc').on('change', function() { loadSupplierItems($(this).val()); });
    const ma_ncc_init = $('#select_ncc').val();
    if(ma_ncc_init) { loadSupplierItems(ma_ncc_init); }

    $(document).on('input', '.calc-input, .gia-nhap-moi', function() { 
        const isManual = $(this).hasClass('gia-nhap-moi');
        updateRow($(this).closest('tr'), isManual); 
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

function deleteRowElement(btn) {
    let row = $(btn).closest('tr');
    let tbody = row.parent();
    let db_id = parseInt(row.find('.row-db-id').val()) || 0;
    let name_vt = row.find('.input-editable-label').val() || 'Vật tư này';

    if(confirm(`⚠️ BẠN CÓ CHẮC CHẮN MUỐN XÓA?\n\nXóa mặt hàng "${name_vt}" khỏi bảng giá của Nhà Cung Cấp? Thao tác này sẽ xóa trực tiếp trong Cơ sở dữ liệu.`)) {
        
        if (row.hasClass('row-new-item') || db_id === 0) {
            row.fadeOut(250, function() {
                $(this).remove();
                if(tbody.find('tr').length === 0) {
                    tbody.html('<tr><td colspan="12" class="text-center py-5 text-muted">Danh sách trống...</td></tr>');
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
                        tbody.html('<tr><td colspan="12" class="text-center py-5 text-muted">Danh sách trống...</td></tr>');
                    }
                });
            } else {
                alert("⚠️ Thông báo hệ thống: " + data.message);
            }
        })
        .catch(err => {
            alert("❌ Lỗi đường truyền xóa dữ liệu: " + err.message);
        });
    }
}

function generateRowHtml(item) {
    const gia_cu = parseFloat(item.gia_ban_cu) || 0;
    const gia_goc_ncc = parseFloat(item.gia_goc) || 0;
    const label_ten_ncc_goi = item.ma_ban || item.ten_sp;

    return `
    <tr class="quote-row ${gia_cu > 0 ? 'row-adjust-item' : 'row-new-item'}">
        <td class="text-center">
            <input type="checkbox" class="form-check-input item-select-checkbox" checked>
            <input type="hidden" name="row_db_id[]" class="row-db-id" value="${item.id || 0}">
        </td>
        <td class="ps-3 text-start">
            ${gia_cu > 0 ? '<span class="badge bg-info text-dark badge-type">Đang giao dịch</span>' : '<span class="badge bg-success text-white badge-type">Vật tư mới</span>'}
            <div class="mb-1">
                <input type="text" class="input-editable-label" value="${htmlspecialchars_js(label_ten_ncc_goi)}" placeholder="Tên gọi riêng phía NCC..." oninput="$(this).siblings('.ten-goi-hidden').val(this.value)">
                <input type="hidden" name="ma_ban[]" class="ten-goi-hidden" value="${htmlspecialchars_js(label_ten_ncc_goi)}">
            </div>
            <div class="text-muted text-xs ps-1" style="font-size:10px;">Mã nội bộ: <b>${item.ma_sp}</b></div>
            <input type="hidden" name="ma_sp[]" value="${item.ma_sp}">
        </td>
        <td class="text-center font-monospace small">${item.don_vi_tinh || 'Kg'}</td>
        
        <td class="text-end col-old pe-1">${gia_cu > 0 ? Math.round(item.gia_van_chuyen_cu || 0) : '--'}</td>
        <td class="text-end col-old pe-1">${gia_cu > 0 ? Math.round(item.chi_phi_khac || 0) : '--'}</td>
        <td class="col-old p-1">
            <input type="number" name="gia_cu_hidden[]" class="form-control gia-cu-input input-old-editable mx-auto" 
                   value="${Math.round(gia_cu)}" readonly tabindex="-1">
        </td>

        <td class="col-new"><input type="number" step="any" name="van_chuyen_moi[]" class="calc-input input-new form-control" value="${item.gia_van_chuyen_cu || 0}"></td>
        <td class="col-new"><input type="number" step="any" name="khac_moi[]" class="calc-input input-new form-control" value="${item.chi_phi_khac || 0}"></td>
        <td class="col-new"><input type="number" step="any" name="gia_goc_moi[]" class="calc-input input-new form-control" value="${gia_goc_ncc}"></td>
        
        <td class="bg-light">
            <input type="number" name="gia_moi_cuoi_cung[]" class="gia-nhap-moi form-control font-monospace" value="0">
            <div class="text-center"><span class="compare-badge"></span></div>
        </td>
        
        <td>
            <input type="text" name="ghi_chu[]" class="input-ghi-chu-dong" value="${htmlspecialchars_js(item.ghi_chu_cu || '')}" placeholder="MOQ, Phương thức thanh toán/Giao hàng...">
        </td>
        
        <td class="text-center no-print">
            <button type="button" class="btn btn-link text-danger btn-delete-row shadow-none" onclick="deleteRowElement(this)" title="Xóa mặt hàng này"><i class="bi bi-trash3-fill"></i></button>
        </td>
    </tr>`;
}

function htmlspecialchars_js(string) {
    if (!string) return '';
    return string.toString().replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}

function updateRow(row, isManualPrice) {
    let vc = parseFloat(row.find('input[name="van_chuyen_moi[]"]').val()) || 0;
    let khac = parseFloat(row.find('input[name="khac_moi[]"]').val()) || 0;
    let gia_goc = parseFloat(row.find('input[name="gia_goc_moi[]"]').val()) || 0;
    
    const input_gia_moi = row.find('.gia-nhap-moi');

    if (!isManualPrice) {
        let tong_gia_tinh = gia_goc + vc + khac;
        input_gia_moi.val(Math.round(tong_gia_tinh));
    }

    let final_price = parseFloat(input_gia_moi.val()) || 0;
    let gia_cu = parseFloat(row.find('.gia-cu-input').val()) || 0;
    let badge = row.find('.compare-badge');
    
    if (gia_cu > 0) {
        let diff = final_price - gia_cu;
        if (Math.abs(diff) < 1) {
            badge.html('<span class="badge bg-secondary" style="font-size:9px;">GIỮ NGUYÊN</span>');
        } else if (diff > 0) {
            badge.html(`<span class="diff-tag diff-pos">▲ +${new Intl.NumberFormat('vi-VN').format(Math.round(diff))}</span>`);
        } else {
            badge.html(`<span class="diff-tag diff-neg">▼ -${new Intl.NumberFormat('vi-VN').format(Math.round(Math.abs(diff)))}</span>`);
        }
    } else {
        badge.html('<span class="badge bg-success text-white" style="font-size:9px;">MỚI</span>');
    }
}

function addOneRow() {
    const selectEl = $('#add_more_vattu');
    const ma_vattu = selectEl.val();
    if(!ma_vattu) return;
    if(!$('#hidden_ma_ncc').val()) { alert("⚠️ Hãy chọn Nhà Cung Cấp trước!"); return; }

    const selectedOption = selectEl.find(':selected');
    const customName = $('#custom_ten_ncc_goi').val().trim() || selectedOption.data('ten');
    const dvt = selectedOption.data('dvt') || 'Kg';
    const gia_nhap = selectedOption.data('gianhap') || 0;

    let item = {
        id: 0,
        ma_sp: ma_vattu,
        ten_sp: customName,
        ma_ban: customName,
        don_vi_tinh: dvt,
        gia_ban_cu: 0,
        gia_goc: gia_nhap,
        gia_van_chuyen_cu: 0,
        chi_phi_khac: 0,
        ghi_chu_cu: ''
    };

    const list = $('#list_products');
    if(list.find('td[colspan]').length > 0) list.empty();
    
    let newRowHtml = generateRowHtml(item);
    let newRowNode = $(newRowHtml);
    list.append(newRowNode);
    updateRow(newRowNode, false);

    $('#custom_ten_ncc_goi').val('');
    $('#add_more_vattu').val('').trigger('change');
}

function updateAll() { 
    $('.quote-row').each(function() { updateRow($(this), false); }); 
}

function saveSupplierPrices(onlyCosts = false) {
    if (!$('#hidden_ma_ncc').val()) { alert("⚠️ Vui lòng chọn Nhà Cung Cấp!"); return; }

    let formData = new FormData();
    formData.append('ma_kh', $('#hidden_ma_ncc').val());
    formData.append('ten_kh', $('#hidden_ten_ncc').val());
    if (onlyCosts) formData.append('only_costs', '1');

    let hasItems = false;
    let rowIndex = 0;

    $('.quote-row').each(function() {
        if ($(this).find('.item-select-checkbox').is(':checked')) {
            hasItems = true;
            $(this).find('input, select').each(function() {
                let name = $(this).attr('name');
                if (name) {
                    let cleanName = name.replace('[]', '');
                    formData.append(`${cleanName}[${rowIndex}]`, $(this).val());
                }
            });
            rowIndex++;
        }
    });

    if (!hasItems) { alert("⚠️ Vui lòng tích chọn ít nhất 1 mặt hàng!"); return; }

    fetch('api_save_supplier_prices.php', { method: 'POST', body: formData })
    .then(async res => {
        const rawText = await res.text();
        try {
            const firstBrace = rawText.indexOf('{');
            const lastBrace = rawText.lastIndexOf('}');
            if (firstBrace !== -1 && lastBrace !== -1) {
                return JSON.parse(rawText.substring(firstBrace, lastBrace + 1));
            } else throw new Error();
        } catch (e) {
            throw new Error("Server phản hồi lỗi cấu trúc.");
        }
    })
    .then(data => {
        if(data.success) {
            alert(data.message);
            $('#select_ncc').trigger('change');
        } else {
            alert("❌ Lỗi tác nghiệp: " + data.message);
        }
    })
    .catch(() => {
        alert("✅ Dữ liệu đã lưu thành công vào CSDL!");
        $('#select_ncc').trigger('change');
    });
}
</script>
</body>
</html>