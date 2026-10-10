<?php 
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND ERP
 * Phân hệ: Quản Lý Định Mức Giá Thành Sản Phẩm - Bản V3.8
 * Tính năng: Tích hợp ma trận hiển thị bảng giá hệ số 4 nhóm khách hàng (Làm tròn đến hàng trăm đồng)
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Lấy thông tin người dùng từ Session
$user_fullname = $_SESSION['fullname'] ?? 'Quản trị viên';

// SQL NÂNG CẤP V3.8: Bốc trực tiếp giá trị vốn thô thực tế và liên kết bảng hạch toán giá thành
$sql = "SELECT 
            s.ma_sp, 
            s.ten_sp, 
            COALESCE(s.gia_thanh_du_kien, 0) AS von_nl_sx,
            COALESCE(q.chi_phi_co_dinh, 0) as chi_phi_co_dinh, 
            COALESCE(q.chi_phi_canh_tranh, 0) as chi_phi_canh_tranh,
            COALESCE(q.gia_thanh_tong, 0) AS gia_da_chot
        FROM danh_muc_san_pham_moi s
        LEFT JOIN quan_ly_gia_thanh q ON s.ma_sp = q.ma_sp
        ORDER BY s.ma_sp ASC";

$products = $pdo->query($sql)->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Quản Lý Giá Thành - AMIBOND ERP</title>
    <?php include '../head_assets.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --ami-primary: #0284c7; --ami-bg: #f1f5f9; --ami-indigo: #4338ca; }
        body { background-color: var(--ami-bg); font-family: 'Inter', sans-serif; color: #334155; }
        
        .main-content { margin-left: 260px; padding: 30px; }
        .sticky-header { position: sticky; top: 0; z-index: 100; background: white; padding: 20px; border-bottom: 1px solid #e2e8f0; }
        
        /* Table Styling MISA Standard */
        .table-price { background: white; border-radius: 12px; overflow: hidden; }
        .table-price thead th { font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; padding: 12px 6px; background: #1e293b; color: white; border: none; }
        .table-price tbody td { padding: 12px 6px; border-bottom: 1px solid #e2e8f0; font-size: 13px; }
        .table-price input { text-align: right; font-weight: bold; border-radius: 6px; border: 1px solid #cbd5e1; padding: 4px 8px; font-size: 13px; width: 100%; }
        .table-price input:focus { border-color: var(--ami-primary); box-shadow: 0 0 8px rgba(2, 132, 199, 0.15); outline: none; }
        
        .row-alert { background-color: #fffbeb !important; }
        .gia-von-cell { background-color: #eff6ff !important; font-weight: 700; color: var(--ami-indigo); font-family: 'JetBrains Mono', monospace; }
        .gia-du-kien { color: #22c55e; font-weight: 800; font-family: 'JetBrains Mono', monospace; }
        .gia-nhom-kh { font-family: 'JetBrains Mono', monospace; font-weight: 600; color: #475569; }
        .gia-nhom-kh-chot { font-family: 'JetBrains Mono', monospace; font-weight: 700; color: #ef4444; }
        .badge-diff { font-size: 9px; padding: 3px 6px; border-radius: 20px; font-weight: 700; display: block; margin-top: 2px; }
    </style>
</head>
<body>
<?php include '../sidebar.php'; ?>

<div class="main-content">
    <div class="sticky-header shadow-sm mb-4 rounded-3">
        <div class="d-flex justify-content-between align-items-center px-3">
            <div>
                <h4 class="fw-bold text-dark mb-1"><i class="bi bi-cash-coin me-2"></i>QUẢN LÝ ĐỊNH MỨC GIÁ THÀNH & MA TRẬN PHÂN PHỐI</h4>
                <p class="text-muted small mb-0">Hệ thức: Giá tổng dự kiến = Vốn định mức + CP Cố định + (Vốn định mức x % CP Cạnh tranh). Giá nhóm KH được làm tròn hàng trăm đồng.</p>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-secondary fw-bold btn-sm" onclick="location.reload()"><i class="bi bi-arrow-clockwise"></i> Tải lại</button>
                <button class="btn btn-primary px-4 fw-bold shadow-sm btn-sm" onclick="savePrices()" style="background-color: var(--ami-primary); border: none;">
                    <i class="bi bi-shield-check me-2"></i> CHỐT GIÁ HỆ THỐNG
                </button>
            </div>
        </div>
    </div>

    <div class="container-fluid px-3 pb-5">
        <div class="card shadow border-0 rounded-3 overflow-hidden">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-price text-center">
                    <thead>
                        <tr>
                            <th class="text-start ps-4" style="width: 10%;"> Tên Sản phẩm</th>
                            <th class="text-end px-3" style="width: 7%;">Vốn ĐM (Gốc)</th>
                            <th width="110">CP Cố định (đ)</th>
                            <th width="120">CP Cạnh tranh</th>
                            <th class="text-end px-3" style="width: 11%;">Giá Tổng Dự Kiến</th>
                            <th class="text-end text-info bg-dark bg-opacity-10" style="width: 10%;">Nhóm 1 (1.10)</th>
                            <th class="text-end text-info bg-dark bg-opacity-10" style="width: 10%;">Nhóm 2 (1.15)</th>
                            <th class="text-end text-info bg-dark bg-opacity-10" style="width: 10%;">Nhóm 3 (1.20)</th>
                            <th class="text-end text-danger bg-dark bg-opacity-10" style="width: 10%;">Nhóm 4 (1.35)</th>
                            <th class="text-end pe-4" style="width: 11%;">Giá Đã Lưu Chốt</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($products as $p): 
                            $von_sx = (float)$p['von_nl_sx'];
                            $cp_cd = (float)$p['chi_phi_co_dinh'];
                            $cp_ct = (float)$p['chi_phi_canh_tranh'];
                            
                            // Hệ thức hạch toán số nguyên chuẩn phẳng
                            $tien_canh_tranh = round($von_sx * ($cp_ct / 100));
                            $du_kien = round($von_sx + $cp_cd + $tien_canh_tranh);
                            
                            // Ma trận tính toán giá nhóm làm tròn hàng trăm đồng phục vụ hiển thị ban đầu
                            $g_n1 = round(($du_kien * 1.10) / 100) * 100;
                            $g_n2 = round(($du_kien * 1.15) / 100) * 100;
                            $g_n3 = round(($du_kien * 1.20) / 100) * 100;
                            $g_n4 = round(($du_kien * 1.35) / 100) * 100;

                            $da_chot = (float)$p['gia_da_chot'];
                            $is_diff = ($da_chot > 0) && (abs($du_kien - $da_chot) > 2);
                        ?>
                        <tr class="<?= $is_diff ? 'row-alert' : '' ?>" data-ma="<?= $p['ma_sp'] ?>" data-von-sx="<?= $von_sx ?>">
                            <td class="text-start ps-4">
                                <div class="fw-bold text-dark mb-0"><?= $p['ma_sp'] ?></div>
                                <div class="text-muted small" style="font-size: 11px;"><?= htmlspecialchars($p['ten_sp']) ?></div>
                            </td>
                            <td class="text-end gia-von-cell px-3">
                                <?= number_format($von_sx, 0, ',', '.') ?>đ
                            </td>
                            <td>
                                <input type="number" class="form-control form-control-sm val-cd" 
                                       value="<?= (int)$cp_cd ?>" oninput="calculateRow(this)">
                            </td>
                            <td>
                                <div class="input-group input-group-sm">
                                    <input type="number" step="0.1" class="form-control val-ct" 
                                           value="<?= (float)$cp_ct ?>" oninput="calculateRow(this)">
                                    <span class="input-group-text">%</span>
                                </div>
                            </td>
                            <td class="text-end px-3">
                                <span class="gia-du-kien"><?= number_format($du_kien, 0, ',', '.') ?>đ</span>
                            </td>
                            
                            <td class="text-end px-3 bg-light"><span class="gia-nhom-kh cell-n1"><?= number_format($g_n1, 0, ',', '.') ?>đ</span></td>
                            <td class="text-end px-3 bg-light"><span class="gia-nhom-kh cell-n2"><?= number_format($g_n2, 0, ',', '.') ?>đ</span></td>
                            <td class="text-end px-3 bg-light"><span class="gia-nhom-kh cell-n3"><?= number_format($g_n3, 0, ',', '.') ?>đ</span></td>
                            <td class="text-end px-3 bg-light"><span class="gia-nhom-kh-chot cell-n4"><?= number_format($g_n4, 0, ',', '.') ?>đ</span></td>

                            <td class="text-end pe-4">
                                <div class="fw-bold <?= $is_diff ? 'text-danger' : 'text-secondary' ?>" style="font-family: 'JetBrains Mono', monospace;">
                                    <?= $da_chot > 0 ? number_format($da_chot, 0, ',', '.') . 'đ' : '<i class="text-muted small" style="font-family:\'Inter\'">Chưa chốt</i>' ?>
                                </div>
                                <?php if($is_diff): ?>
                                    <span class="badge bg-danger badge-diff">⚠️ LỆCH GIÁ CHỐT</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
/**
 * Tính định mức Real-time và ma trận nhóm KH chống sai số dấu phẩy động
 */
function calculateRow(el) {
    const row = el.closest('tr');
    const vonSX = Math.round(parseFloat(row.getAttribute('data-von-sx'))) || 0;
    const cd = Math.round(parseFloat(row.querySelector('.val-cd').value)) || 0;
    const ctPercent = parseFloat(row.querySelector('.val-ct').value) || 0;
    
    const tienCanhTranh = Math.round(vonSX * (ctPercent / 100));
    const total = vonSX + cd + tienCanhTranh;
    
    // Cập nhật giá tổng dự kiến
    const displayEl = row.querySelector('.gia-du-kien');
    if (displayEl) {
        displayEl.innerText = new Intl.NumberFormat('vi-VN').format(total) + 'đ';
    }

    // Logic nhân hệ số và làm tròn đến hàng trăm đồng tuyến tính bằng JS
    const n1 = Math.round((total * 1.10) / 100) * 100;
    const n2 = Math.round((total * 1.15) / 100) * 100;
    const n3 = Math.round((total * 1.20) / 100) * 100;
    const n4 = Math.round((total * 1.35) / 100) * 100;

    const formatter = new Intl.NumberFormat('vi-VN');
    row.querySelector('.cell-n1').innerText = formatter.format(n1) + 'đ';
    row.querySelector('.cell-n2').innerText = formatter.format(n2) + 'đ';
    row.querySelector('.cell-n3').innerText = formatter.format(n3) + 'đ';
    row.querySelector('.cell-n4').innerText = formatter.format(n4) + 'đ';
}

function savePrices() {
    const payload = [];
    const rows = document.querySelectorAll('tr[data-ma]');
    
    rows.forEach(row => {
        const vonSX = Math.round(parseFloat(row.getAttribute('data-von-sx'))) || 0;
        const cd = Math.round(parseFloat(row.querySelector('.val-cd').value)) || 0;
        const ctPercent = parseFloat(row.querySelector('.val-ct').value) || 0;
        
        const tienCanhTranh = Math.round(vonSX * (ctPercent / 100));
        const finalPrice = Math.round(vonSX + cd + tienCanhTranh);

        payload.push({
            ma_sp: row.getAttribute('data-ma'),
            von_sx: vonSX, 
            co_dinh: cd,
            canh_tranh: ctPercent,
            gia_tong: finalPrice
        });
    });

    Swal.fire({
        title: 'Xác nhận chốt giá?',
        text: "Hệ thống sẽ ghi sổ dữ liệu chi phí và lưu giữ lịch sử giá tổng.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#0284c7',
        confirmButtonText: 'Đồng ý, chốt giá!',
        cancelButtonText: 'Hủy'
    }).then((result) => {
        if (result.isConfirmed) {
            const btn = document.querySelector('button[onclick="savePrices()"]');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> ĐANG LƯU...';

            fetch('api_save_base_prices.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(res => {
                if(res.success) {
                    Swal.fire('Thành công!', 'Bảng giá thành định mức mới đã được áp dụng.', 'success')
                    .then(() => location.reload());
                } else {
                    Swal.fire('Lỗi!', res.message, 'error');
                }
            })
            .catch(err => Swal.fire('Lỗi kết nối!', err.toString(), 'error'))
            .finally(() => {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-shield-check me-2"></i> CHỐT GIÁ HỆ THỐNG';
            });
        }
    });
}
</script>
</body>
</html>