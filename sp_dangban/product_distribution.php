<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Báo Cáo Phân Phối Mặt Hàng & Đối Soát Khách Hàng Tiêu Thụ (Bản V2.2 - Cập Nhật Thứ Tự Công Thức)
 * Cập nhật: Thay đổi thuật toán tính Giá mới hệ thống = (Giá thành * Hệ số) + Tổng phụ phí thương mại.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA QUYỀN ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Lấy danh sách sản phẩm phục vụ ô gõ tìm kiếm nhanh
$products = $pdo->query("SELECT ma_sp, ten_sp FROM danh_muc_san_pham_moi ORDER BY ma_sp ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Đối Soát Phân Phối Mặt Hàng</title>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { background-color: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .misa-card { border: none; border-radius: 12px; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; }
        .table-dist thead th { font-size: 11px; vertical-align: middle; text-align: center; background: #0f172a; color: white; white-space: nowrap; padding: 12px 6px; text-transform: uppercase; }
        .table-dist tbody td { font-size: 13px; color: #334155; padding: 10px 6px; }
        .font-monospace { font-family: 'JetBrains Mono', monospace; }
        .badge-formula { font-size: 10px; font-weight: 500; background-color: #e2e8f0; color: #475569; padding: 2px 6px; border-radius: 4px; display: inline-block; margin-top: 2px; }
    </style>
</head>
<body>
<?php include '../sidebar.php'; ?>

<div class="main-content">
    <div class="mb-4">
        <h4 class="fw-bold mb-0 text-dark text-uppercase">🎯 Đối soát phân phối & Thiết lập phương án đơn giá thành phẩm</h4>
        <small class="text-muted fw-semibold">Đối chiếu giá đang áp dụng ngoài thị trường với barem đề xuất tự động từ hệ thống AMIBOND</small>
    </div>

    <div class="card misa-card mb-4">
        <div class="card-body p-4">
            <div class="row align-items-center">
                <div class="col-md-8 mx-auto text-center">
                    <label class="fw-bold text-uppercase small text-muted d-block mb-2">Lựa chọn mặt hàng cần đối soát và tính toán giá hệ thống:</label>
                    <select id="select_product_search" class="form-select form-select-lg select2 shadow-none">
                        <option value="">-- Gõ mã hoặc tên mặt hàng thương mại --</option>
                        <?php foreach($products as $p): ?>
                            <option value="<?= $p['ma_sp'] ?>" data-name="<?= htmlspecialchars($p['ten_sp']) ?>">
                                <?= $p['ma_sp'] ?> - <?= htmlspecialchars($p['ten_sp']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="card misa-card overflow-hidden" id="result_wrapper" style="display:none;">
        <div class="card-header bg-white py-3 px-4 border-bottom">
            <h6 class="mb-0 fw-bold text-primary text-uppercase" id="display_product_title">Danh sách đối tác mua hàng</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-striped table-hover align-middle table-dist mb-0">
                <thead>
                    <tr>
                        <th width="7%">Mã Khách</th>
                        <th style="text-align:left; width:21%;">Tên Doanh Nghiệp / Đối Tác</th>
                        <th width="11%">Nhãn Hiệu Thương Mại</th>
                        <th width="11%">Quy Cách</th>
                        <th width="7%">Vỏ BB</th>
                        <th width="7%">Vận Chuyển</th>
                        <th width="7%">Hoa Hồng</th>
                        <th width="7%">Phí Khác</th> 
                        <th width="9%" class="bg-secondary text-white">Giá Đang Bán</th> 
                        <th width="11%" class="bg-primary text-white">Giá Mới Hệ Thống</th> 
                        <th width="7%">Kinh Doanh</th>
                    </tr>
                </thead>
                <tbody id="customer_list_body">
                    </tbody>
            </table>
        </div>
    </div>

    <div id="hint_box" class="text-center py-5 misa-card">
        <h5 class="text-muted"><i class="bi bi-arrow-up-circle-fill text-primary me-2"></i>Vui lòng chọn một mã hàng hóa ở trên để hệ thống tiến hành bóc tách và hạch toán phương án giá!</h5>
    </div>
</div>

<script>
$(document).ready(function() {
    if ($.fn.select2) {
        $('.select2').select2({ width: '100%' });
    }

    $('#select_product_search').on('change', function() {
        const ma_sp = $(this).val();
        const sp_name = $(this).find(':selected').data('name');

        if(!ma_sp) {
            $('#result_wrapper').hide();
            $('#hint_box').show();
            return;
        }

        $('#hint_box').hide();
        $('#customer_list_body').html('<tr><td colspan="11" class="text-center py-5"><div class="spinner-border text-primary spinner-border-sm"></div> Hệ thống đang liên thông dữ liệu và tính toán phương án đơn giá...</td></tr>');
        $('#result_wrapper').fadeIn();
        $('#display_product_title').text(`📦 Mặt hàng hạch toán: ${ma_sp} - ${sp_name}`);

        // Gọi AJAX lấy dữ liệu phẳng tích hợp từ tệp API Backend
        fetch('api_get_product_customers.php?ma_sp=' + encodeURIComponent(ma_sp))
        .then(res => res.json())
        .then(data => {
            if (data.sql_error) {
                $('#customer_list_body').html(`<tr><td colspan="11" class="text-center py-5 text-danger fw-bold fs-6"><i class="bi bi-exclamation-triangle-fill me-2"></i>${data.message}</td></tr>`);
                return;
            }

            let html = '';
            if(data && data.length > 0) {
                data.forEach(row => {
                    // ─── ĐỒNG BỘ THÀNH PHẦN TOÁN HỌC TỪ API ───
                    let gt_chot    = parseFloat(row.gia_thanh_chot) || 0;
                    let he_so_nhom = parseFloat(row.he_so_nhom) || 1.20;
                    
                    let bb   = parseFloat(row.chi_phi_bao_bi) || 0;
                    let vc   = parseFloat(row.chi_phi_van_chuyen) || 0;
                    let hh   = parseFloat(row.hoa_hong) || 0;
                    let khac = parseFloat(row.chi_phi_khac) || 0;
                    let cl   = parseFloat(row.bien_cl) || 0;

                    // ─── CẬP NHẬT CÔNG THỨC MỚI THEO YÊU CẦU ───
                    // Phép tính: (Giá thành chốt * Hệ số nhóm KH) + Tổng các chi phí cấu thành phụ trợ liên quan
                    let gia_he_thong_raw = (gt_chot * he_so_nhom) + bb + vc + hh + khac + cl;
                    
                    // Làm tròn đơn giá bán ra về hàng trăm đồng chuẩn chỉnh kế toán thương mại
                    let gia_he_thong_rounded = Math.round(gia_he_thong_raw / 100) * 100;

                    // Định vị màu sắc cảnh báo biên lợi nhuận trực quan cho Ban giám đốc đối soát
                    let alert_style = "color: #0369a1; font-weight: 800;";
                    if(gia_he_thong_rounded > row.gia_dang_ban) {
                        // Giá đề xuất hệ thống cao hơn mức đang bán ngoài thị trường -> Cảnh báo hụt biên lợi nhuận
                        alert_style = "color: #b91c1c; font-weight: 800; background-color: #fef2f2;";
                    } else if(gia_he_thong_rounded < row.gia_dang_ban) {
                        // Mức giá đang bán an toàn cao hơn mức sàn hệ thống nhu cầu
                        alert_style = "color: #15803d; font-weight: 800; background-color: #f0fdf4;";
                    }

                    html += `
                    <tr>
                        <td class="text-center font-monospace fw-bold text-secondary">${row.ma_kh}</td>
                        <td class="fw-bold text-dark text-start text-uppercase" style="font-size:12px;">${row.ten_khach_hang}</td>
                        <td class="text-center fw-semibold text-primary">${row.ma_ban ? row.ma_ban : sp_name}</td>
                        <td class="text-center small">${row.quy_cach}</td>
                        <td class="text-end text-muted">${new Intl.NumberFormat('vi-VN').format(bb)} đ</td>
                        <td class="text-end text-muted">${new Intl.NumberFormat('vi-VN').format(vc)} đ</td>
                        <td class="text-end text-muted">${new Intl.NumberFormat('vi-VN').format(hh)} đ</td>
                        <td class="text-end text-muted">${new Intl.NumberFormat('vi-VN').format(khac)} đ</td> 
                        
                        <td class="text-end fw-bold text-dark bg-light font-monospace" style="font-size:13px;">
                            ${row.gia_dang_ban > 0 ? new Intl.NumberFormat('vi-VN').format(row.gia_dang_ban) + ' đ' : 'MÃ MỚI'}
                        </td>
                        
                        <td class="text-end font-monospace" style="font-size:14px; ${alert_style}">
                            ${new Intl.NumberFormat('vi-VN').format(gia_he_thong_rounded)} đ
                            <br><span class="badge-formula">Barem: x${he_so_nhom.toFixed(2)}</span>
                        </td>
                        
                        <td class="text-center fw-medium text-secondary small"><i class="bi bi-person-badge text-muted me-1"></i>${row.nvbh ? row.nvbh : '---'}</td>
                    </tr>`;
                });
                $('#customer_list_body').html(html);
            } else {
                $('#customer_list_body').html('<tr><td colspan="11" class="text-center py-5 text-muted"><i class="bi bi-info-circle me-1"></i> Hiện chưa có đối tác nào phát sinh hồ sơ giá cho sản phẩm này trong hệ thống.</td></tr>');
            }
        })
        .catch((err) => {
            $('#customer_list_body').html('<tr><td colspan="11" class="text-center py-5 text-danger fw-bold">❌ Lỗi đường truyền: API kết nối dữ liệu phẳng trả về cấu trúc lỗi hoặc trống!</td></tr>');
        });
    });
});
</script>
</body>
</html>