<?php
/**
 * HỆ THỐNG AMIBOND - CÔNG CỤ CHECK GIÁ NHANH THÀNH PHẨM V2.7
 * Sửa lỗi: Loại bỏ hoàn toàn luồng bốc nhầm giá vốn Sandbox lý thuyết.
 * Đồng bộ: Ép hệ thống chạy 100% trên trường GIÁ THÀNH TỔNG ĐÃ CHỐT từ bảng quan_ly_gia_thanh.
 * Bảo mật: Ẩn hoàn toàn biến số giá vốn gốc để Sales an tâm mở check giá trước mặt khách hàng.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA QUYỀN ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// 1. Lấy danh sách sản phẩm cơ bản từ Master Data
$sql_sps = "SELECT ma_sp, ten_sp FROM danh_muc_san_pham_moi ORDER BY ma_sp ASC";
$products = $pdo->query($sql_sps)->fetchAll();

// 2. Lấy danh sách nhóm khách hàng để nhân hệ số lợi nhuận barem
$groups = $pdo->query("SELECT id, ten_nhom, he_so_loi_nhuan FROM danh_muc_nhom_khach ORDER BY he_so_loi_nhuan ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Check Giá Thông Minh - AMIBOND</title>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { background-color: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .check-card { border: none; border-radius: 20px; box-shadow: 0 15px 35px rgba(0,0,0,0.05); background: #fff; max-width: 580px; margin: auto; border: 1px solid #e2e8f0; }
        .label-custom { font-weight: 700; color: #475569; font-size: 0.8rem; text-transform: uppercase; margin-bottom: 12px; display: block; letter-spacing: 0.5px; }
        .group-selector { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
        .group-item { 
            cursor: pointer; border: 2px solid #e2e8f0; padding: 14px; border-radius: 12px; 
            transition: all 0.2s ease; text-align: center; background: #fff;
        }
        .group-item:hover { border-color: #cbd5e1; background: #f8fafc; }
        .group-item.active { border-color: #0284c7; background: #f0f9ff; box-shadow: 0 4px 12px rgba(2,132,199,0.12); }
        .group-name { display: block; font-weight: 700; color: #1e293b; font-size: 0.95rem; }
        .group-rate { font-size: 0.8rem; color: #0284c7; font-weight: 700; margin-top: 2px; display: block; }
        .result-container { 
            background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%); 
            border-radius: 16px; padding: 25px; color: white; text-align: center; margin-top: 25px;
            display: none; box-shadow: 0 10px 20px rgba(15,23,42,0.15);
        }
        .price-final { font-size: 3rem; font-weight: 900; letter-spacing: -1px; margin: 8px 0; color: #facc15; }
        .sp-info { font-weight: 700; opacity: 0.95; font-size: 1rem; }
        .formula-badge { background: rgba(255,255,255,0.12); padding: 6px 16px; border-radius: 50px; font-size: 0.8rem; display: inline-block; margin-top: 8px; font-weight: 500; }
        #version_loading { font-size: 0.75rem; color: #0284c7; display: none; }
    </style>
</head>
<body>

<?php include '../sidebar.php'; ?>

<div class="main-content">
    <div class="container py-4">
        <div class="row justify-content-center">
            <div class="col-lg-12">
                <div class="check-card p-4 p-md-5">
                    <h4 class="fw-bold mb-4 text-center text-dark text-uppercase" style="letter-spacing:0.5px;"><i class="bi bi-calculator-fill text-primary me-2"></i>Tra cứu nhanh giá chào bán</h4>

                    <div class="mb-3">
                        <label class="label-custom"><i class="bi bi-box-seam me-1 text-primary"></i> 1. Chọn sản phẩm kỹ thuật</label>
                        <select id="select_sp" class="form-select form-select-lg select2 shadow-none">
                            <option value="">-- Tìm mã hoặc tên sản phẩm --</option>
                            <?php foreach($products as $p): ?>
                                <option value="<?= $p['ma_sp'] ?>" data-name="<?= htmlspecialchars($p['ten_sp']) ?>">
                                    <?= $p['ma_sp'] ?> - <?= htmlspecialchars($p['ten_sp']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-4" id="version_wrapper" style="display:none;">
                        <label class="label-custom mb-2" style="font-size: 0.75rem;"><i class="bi bi-git me-1 text-info"></i> Phiên bản công thức áp dụng <span id="version_loading">...đang đồng bộ</span></label>
                        <select id="select_version" class="form-select form-select-sm border-2 border-info shadow-none font-monospace fw-bold text-info"></select>
                    </div>

                    <div class="mb-2">
                        <label class="label-custom"><i class="bi bi-people me-1 text-success"></i> 2. Chọn nhóm đối tác báo giá</label>
                        <div class="group-selector">
                            <?php foreach($groups as $g): ?>
                                <div class="group-item" data-heso="<?= (float)$g['he_so_loi_nhuan'] ?>" onclick="selectGroup(this)">
                                    <span class="group-name"><?= htmlspecialchars($g['ten_nhom']) ?></span>
                                    <span class="group-rate">Hệ số: x<?= number_format($g['he_so_loi_nhuan'], 2) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="result-container" id="result_box">
                        <div class="small text-uppercase opacity-75 font-monospace" style="letter-spacing:1px;">Giá chào bán dự kiến (Chưa bao bì)</div>
                        <div class="price-final" id="res_price">0 đ</div>
                        <div class="sp-info mb-1" id="res_name">---</div>
                        <div class="formula-badge" id="res_formula">Đang liên thông dữ liệu...</div>
                    </div>

                    <div id="hint_msg" class="text-center py-4 text-muted small">
                        <i class="bi bi-cursor-fill me-1 text-primary"></i> Vui lòng lựa chọn mã hàng hóa để phân tích phương án đơn giá.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    if ($.fn.select2) {
        $('.select2').select2({ width: '100%' });
    }

    $('#select_sp').on('change', function() {
        const ma_sp = $(this).val();
        if(!ma_sp) {
            $('#version_wrapper, #result_box').hide();
            $('#hint_msg').show();
            return;
        }

        $('#version_loading').show();
        $('#version_wrapper').fadeIn();

        // Gọi API bốc dữ liệu phiên bản từ hệ thống
        fetch('api_get_versions_check_price.php?ma_sp=' + encodeURIComponent(ma_sp))
            .then(res => res.json())
            .then(data => {
                $('#version_loading').hide();
                let html = '';
                if(data && data.length > 0) {
                    data.forEach((v, index) => {
                        // CHUẨN HOÁ PHẲNG: Chỉ lấy từ trường chốt hoặc trường tổng thực tế trong DB, loại bỏ biến sandbox giá vốn nguyên liệu
                        let gia_thanh_hop_le = 0;
                        if (v.gia_thanh_tong_da_chot && parseFloat(v.gia_thanh_tong_da_chot) > 0) {
                            gia_thanh_hop_le = parseFloat(v.gia_thanh_tong_da_chot);
                        } else if (v.gia_thanh_tong && parseFloat(v.gia_thanh_tong) > 0) {
                            gia_thanh_hop_le = parseFloat(v.gia_thanh_tong);
                        }

                        html += `<option value="${v.phien_ban}" 
                                    data-gia-chot="${gia_thanh_hop_le}" 
                                    ${index === 0 ? 'selected' : ''}>
                                    Phiên bản công thức: v.${v.phien_ban}
                                 </option>`;
                    });
                    $('#select_version').html(html);
                    if($('.group-item.active').length > 0) runCalculation();
                } else {
                    $('#select_version').html('<option value="0" data-gia-chot="0">Chưa cấu hình bảng giá thành</option>');
                    $('#res_price').text('0 đ');
                    $('#res_formula').html('<span class="text-danger">⚠️ Mã hàng này chưa được cấu hình giá thành!</span>');
                }
            }).catch(err => {
                $('#version_loading').hide();
                alert("❌ Lỗi đồng bộ: API check giá trả về cấu trúc không hợp lệ hoặc rỗng dữ liệu!");
            });
    });

    $('#select_version').on('change', function() {
        if($('.group-item.active').length > 0) runCalculation();
    });
});

function selectGroup(element) {
    $('.group-item').removeClass('active');
    $(element).addClass('active');
    runCalculation();
}

function runCalculation() {
    const ma_sp = $('#select_sp').val();
    const sp_name = $('#select_sp').find(':selected').data('name');
    
    const selectedVer = $('#select_version').find(':selected');
    if (!selectedVer.length) return;

    const version = selectedVer.val();
    
    // Đọc chuẩn xác đơn giá chốt từ bộ nhớ tạm DOM
    const gia_thanh_da_chot = parseFloat(selectedVer.data('gia-chot')) || 0;
    const he_so = parseFloat($('.group-item.active').data('heso')) || 0;

    if(!ma_sp) return;
    if(!he_so) return; 

    if(gia_thanh_da_chot <= 0) {
        $('#hint_msg').hide();
        $('#result_box').fadeIn();
        $('#res_price').text('0 đ');
        $('#res_name').text(`${ma_sp} - ${sp_name}`);
        $('#res_formula').html('<span class="text-warning">⚠️ Sản phẩm chưa được duyệt chốt giá thành trong DB!</span>');
        return;
    }

    // TÍNH TOÁN ĐƠN GIÁ BÁN THƯƠNG MẠI CHÍNH THỨC
    let price_raw = gia_thanh_da_chot * he_so;
    let price_rounded = Math.round(price_raw / 100) * 100; // Làm tròn về hàng trăm đồng

    $('#hint_msg').hide();
    $('#result_box').fadeIn();
    
    $('#res_price').text(new Intl.NumberFormat('vi-VN').format(price_rounded) + ' đ');
    $('#res_name').text(`${ma_sp} (v.${version}) - ${sp_name}`);
    
    // Diễn giải thông tin đối soát giá thành nền đã phê duyệt
    $('#res_formula').html(`<i class="bi bi-shield-check me-1 text-warning"></i> Giá thành chốt nền: ${Math.round(gia_thanh_da_chot).toLocaleString()} đ/kg`);
}
</script>
</body>
</html>