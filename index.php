<?php 
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Trung Tâm Chỉ Huy & Giám Sát Vận Hành Tổng Quan (Dashboard V6.8 - Tối Ưu Tỷ Trọng Khối Lượng Tồn Kho)
 * Cập nhật: Sửa đổi logic tính sản lượng trong ngày, biểu đồ xu hướng và chuyển đổi Top 5 tồn kho sang bảng kho_thanh_pham_chi_tiet.
 */
require 'config.php'; 

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_fullname = $_SESSION['fullname'] ?? 'Quản trị viên';
$user_role = $_SESSION['role'] ?? '';
$today = date('Y-m-d');

// --- 1. THỐNG KÊ SẢN XUẤT TRONG NGÀY (Sử dụng toán tử IN chuẩn hóa cú pháp SQL) ---
$sql_prod = "SELECT COUNT(*) as total_batches, SUM(tong_kl) as total_kg 
             FROM lenh_san_xuat_log 
             WHERE DATE(ngay_san_xuat) = ? AND trang_thai IN ('DA_NAU_XONG', 'DANG_NAU', 'DA_HOAN_THANH')";
$stmt_prod = $pdo->prepare($sql_prod);
$stmt_prod->execute([$today]);
$prod_stats = $stmt_prod->fetch();

// --- 2. QUÉT SỰ CỐ CẠN KIỆT VẬT TƯ & BAO BÌ ĐỘNG (Thanh chữ chạy) ---
$vattu_alert = $pdo->query("SELECT ma_nl, ten_nl, so_luong_ton, don_vi_tinh FROM nguyen_lieu WHERE so_luong_ton < ton_kho_toi_thieu")->fetchAll();
$baobi_alert = $pdo->query("SELECT ma_bb, ten_bb, so_luong_ton, don_vi_tinh FROM kho_bao_bi_vattu WHERE so_luong_ton < ton_kho_toi_thieu")->fetchAll();
$total_alerts_count = count($vattu_alert) + count($baobi_alert);

// --- 3. TRUY VẤN SỐ LIỆU TỒN KHO TIME-REAL (Cập nhật lấy từ kho_thanh_pham_chi_tiet) ---
$total_kg_btp = $pdo->query("SELECT SUM(so_luong_ton) FROM ton_kho_btp")->fetchColumn() ?: 0;

// Lấy tổng số kiện hiện tại từ bảng chi tiết lô bãi
$total_kien_tp = $pdo->query("SELECT SUM(so_kien) FROM kho_thanh_pham_chi_tiet")->fetchColumn() ?: 0; 

// Luồng tính toán khối lượng thành phẩm (TP) dựa trên kho_thanh_pham_chi_tiet và danh_muc_thanh_pham:
$sql_calc_tp_kg = "SELECT SUM(ct.so_kien * dm.trong_luong) as total_kg 
                   FROM kho_thanh_pham_chi_tiet ct
                   JOIN danh_muc_thanh_pham dm ON ct.ma_sp = dm.ma_hang";
$total_kg_tp = $pdo->query($sql_calc_tp_kg)->fetchColumn() ?: 0;

$total_cai_bb = $pdo->query("SELECT SUM(so_luong_ton) FROM kho_bao_bi_vattu")->fetchColumn() ?: 0;

// --- 4. 🌟 TRUY VẤN TOP 5 SẢN PHẨM THÀNH PHẨM TỒN KHO LỚN NHẤT (Lấy từ kho_thanh_pham_chi_tiet tính theo KG) ---
$sql_top_stock_tp = "SELECT ct.ma_sp as ma_sp, dm.ten_hang as ten_sp, 
                            ROUND(SUM(ct.so_kien) * dm.trong_luong, 0) as kg_ton 
                     FROM kho_thanh_pham_chi_tiet ct
                     LEFT JOIN danh_muc_thanh_pham dm ON ct.ma_sp = dm.ma_hang
                     GROUP BY ct.ma_sp, dm.ten_hang, dm.trong_luong
                     ORDER BY kg_ton DESC LIMIT 5";
$top_stock_tp = $pdo->query($sql_top_stock_tp)->fetchAll(PDO::FETCH_ASSOC);

// --- 5. SỨC KHỎE VÀ ĐỊNH MỨC VẬT TƯ ---
$sql_stock_health = "SELECT 
                        SUM(CASE WHEN so_luong_ton < ton_kho_toi_thieu THEN 1 ELSE 0 END) as can_kiet_count,
                        SUM(CASE WHEN ton_kho_toi_da > 0 AND so_luong_ton > ton_kho_toi_da THEN 1 ELSE 0 END) as qua_tai_count
                     FROM nguyen_lieu";
$stock_health = $pdo->query($sql_stock_health)->fetch();
$count_can_kiet = $stock_health['can_kiet_count'] ?? 0;
$count_qua_tai  = $stock_health['qua_tai_count'] ?? 0;

$sql_alert = "SELECT COUNT(DISTINCT c.ma_sp) as thieu_gia_count
              FROM cong_thuc_san_pham c
              WHERE c.ma_nl NOT IN (SELECT DISTINCT ma_nl FROM gia_nguyen_lieu)";
$alert_stats = $pdo->query($sql_alert)->fetch();

$count_sp = $pdo->query("SELECT COUNT(*) FROM danh_muc_san_pham_moi")->fetchColumn();
$count_nl = $pdo->query("SELECT COUNT(DISTINCT ma_nl) FROM nguyen_lieu")->fetchColumn();

// --- 6. TOP SẢN PHẨM ĐÃ SẢN XUẤT NHIỀU NHẤT ---
$top_products = $pdo->query("SELECT ma_sp, SUM(tong_kl) as total_produced 
                             FROM lenh_san_xuat_log 
                             WHERE trang_thai IN ('DA_NAU_XONG', 'DANG_NAU', 'DA_HOAN_THANH')
                             GROUP BY ma_sp 
                             ORDER BY total_produced DESC LIMIT 5")->fetchAll();

$max_produced_baseline = 1;
if (!empty($top_products)) {
    $max_produced_baseline = (float)$top_products[0]['total_produced'];
}

// --- 7. BIẾN ĐỘNG GIÁ NGUYÊN LIỆU GẦN ĐÂY ---
$price_swings = $pdo->query("SELECT l.ma_nl, l.gia_cu, l.gia_moi, n.ten_nl, l.ngay_thay_doi
                             FROM lich_su_gia l
                             JOIN nguyen_lieu n ON l.ma_nl = n.ma_nl
                             ORDER BY l.ngay_thay_doi DESC LIMIT 4")->fetchAll();

// --- 8. DỮ LIỆU XU HƯỚNG SẢN XUẤT 7 NGÀY (Đồng bộ lọc theo ngay_san_xuat và nhóm trạng thái hoạt động) ---
$chart_timeline = [];
$chart_production_data = [];
for ($i = 6; $i >= 0; $i--) {
    $date_label = date('Y-m-d', strtotime("-$i days"));
    $display_label = date('d/m', strtotime("-$i days"));
    
    $sql_day = "SELECT SUM(tong_kl) as daily_sum FROM lenh_san_xuat_log WHERE DATE(ngay_san_xuat) = ? AND trang_thai IN ('DA_NAU_XONG', 'DANG_NAU', 'DA_HOAN_THANH')";
    $stmt_day = $pdo->prepare($sql_day);
    $stmt_day->execute([$date_label]);
    $day_sum = $stmt_day->fetchColumn() ?: 0;
    
    $chart_timeline[] = $display_label;
    $chart_production_data[] = (float)$day_sum;
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AMIBOND ERP - Trung Tâm Chỉ Huy Nhà Máy</title>
    <?php include 'head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { background-color: #f8fafc; font-family: 'Plus Jakarta Sans', sans-serif; color: #334155; }
        .main-content { margin-left: var(--sidebar-width); padding: 25px 35px; }
        
        .marquee-alert-container {
            background: #fff1f2; border: 1px solid #fecdd3; border-radius: 10px;
            padding: 10px 20px; display: flex; align-items: center; overflow: hidden;
        }
        .marquee-title {
            background: #ef4444; color: #fff; font-weight: 700; font-size: 11px;
            padding: 4px 10px; border-radius: 6px; text-transform: uppercase; white-space: nowrap; margin-right: 15px;
        }
        .marquee-text-flow { flex-grow: 1; overflow: hidden; white-space: nowrap; display: flex; }
        .marquee-content { display: inline-block; padding-left: 100%; animation: marqueeTranslate 25s linear infinite; font-size: 13px; font-weight: 600; color: #991b1b; }
        @keyframes marqueeTranslate { 0% { transform: translate3d(0, 0, 0); } 100% { transform: translate3d(-100%, 0, 0); } }

        .kpi-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 22px; transition: all 0.3s ease; }
        .kpi-card:hover { transform: translateY(-4px); box-shadow: 0 12px 24px -8px rgba(15,23,42,0.06); }
        .kpi-icon-box { width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
        .kpi-value { font-size: 24px; font-weight: 700; color: #0f172a; margin-top: 8px; }
        
        .dashboard-panel { background: #fff; border: 1px solid #e2e8f0; border-radius: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.02); height: 100%; display: flex; flex-direction: column; }
        .panel-heading { padding: 20px 24px; border-bottom: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; }
        .panel-heading h6 { font-weight: 700; color: #0f172a; font-size: 13.5px; text-transform: uppercase; margin-bottom: 0; }
        .panel-body { padding: 24px; flex-grow: 1; }

        .flat-table th { font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700; padding: 10px 12px; border-bottom: 2px solid #f1f5f9; }
        .flat-table td { padding: 12px; font-size: 12.5px; color: #334155; border-bottom: 1px solid #f1f5f9; }
        
        .pulse-indicator { width: 9px; height: 9px; background: #10b981; border-radius: 50%; display: inline-block; animation: pulseGlow 1.8s infinite; }
        @keyframes pulseGlow { 0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); } 70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); } 100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); } }
        .diff-tag { font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 30px; }
    </style>
</head>
<body>
    
<?php include 'sidebar.php'; ?>

<div class="main-content">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-dark mb-0 text-uppercase" style="font-weight: 800; letter-spacing: -0.5px;">🎛️ TRUNG TÂM ĐIỀU HÀNH TỔNG QUAN</h4>
            <p class="text-muted small mb-0 mt-1 d-flex align-items-center">
                <span class="pulse-indicator me-2"></span> Giám sát sản lượng điều phối và cân đối trữ lượng chuỗi cung ứng AMIBOND
            </p>
        </div>
        <div class="font-monospace fw-bold text-secondary bg-white border rounded-3 p-2 px-3 shadow-sm text-xs">
            <i class="bi bi-cpu text-primary me-2"></i>REALTIME SYSTEM ACTIVE
        </div>
    </div>

    <?php if ($total_alerts_count > 0): ?>
        <div class="marquee-alert-container mb-4 shadow-sm">
            <div class="marquee-title"><i class="bi bi-exclamation-octagon-fill me-1"></i> Vật tư chạm sàn</div>
            <div class="marquee-text-flow">
                <div class="marquee-content">
                    ⚠️ HỆ THỐNG PHÁT HIỆN: Đang có <span class="text-dark fw-bold"><?= $total_alerts_count ?></span> mã nguyên liệu và quy cách vỏ bao bì nằm dưới mức an toàn lưu trữ tối thiểu. Vui lòng phê duyệt mua hàng!
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-4 mb-4">
        <div class="col-md-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <span class="text-muted text-xs fw-bold text-uppercase">Mẻ Nấu Trong Ngày</span>
                        <div class="kpi-value"><?= number_format($prod_stats['total_batches'] ?? 0) ?> <span class="fs-6 text-muted font-normal">Mẻ</span></div>
                    </div>
                    <div class="kpi-icon-box bg-primary bg-opacity-10 text-primary"><i class="bi bi-calendar-check-fill"></i></div>
                </div>
                <div class="mt-2 text-muted text-xs font-monospace">Lượng nạp: <b><?= number_format($prod_stats['total_kg'] ?? 0, 1) ?></b> kg</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <span class="text-muted text-xs fw-bold text-uppercase">Tồn Bồn Keo (BTP)</span>
                        <div class="kpi-value text-warning-emphasis"><?= number_format($total_kg_btp, 0) ?> <span class="fs-6 text-muted font-normal">kg</span></div>
                    </div>
                    <div class="kpi-icon-box bg-warning bg-opacity-10 text-warning-emphasis"><i class="bi bi-droplet-half"></i></div>
                </div>
                <div class="mt-2 text-muted text-xs font-monospace">Bán thành phẩm lỏng dạng xả bồn</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <span class="text-muted text-xs fw-bold text-uppercase">Tồn Kho Đóng Gói (TP)</span>
                        <div class="kpi-value text-success"><?= number_format($total_kien_tp, 0) ?> <span class="fs-6 text-muted font-normal">Kiện</span></div>
                    </div>
                    <div class="kpi-icon-box bg-success bg-opacity-10 text-success"><i class="bi bi-boxes"></i></div>
                </div>
                <div class="mt-2 text-dark text-xs fw-bold font-monospace"><i class="bi bi-calculator me-1 text-success"></i>Hạch toán cân: ~<b><?= number_format($total_kg_tp, 1) ?></b> kg</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="kpi-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <span class="text-muted text-xs fw-bold text-uppercase">Tồn Bãi Vỏ Bao Bì</span>
                        <div class="kpi-value text-info-emphasis"><?= number_format($total_cai_bb, 0) ?> <span class="fs-6 text-muted font-normal">Cái</span></div>
                    </div>
                    <div class="kpi-icon-box bg-info bg-opacity-10 text-info-emphasis"><i class="bi bi-archive-fill"></i></div>
                </div>
                <div class="mt-2 text-muted text-xs font-monospace">Lượng phuy trống / pallet dự phòng</div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-7">
            <div class="dashboard-panel p-4">
                <h6 class="fw-bold text-dark mb-1"><i class="bi bi-graph-up text-primary me-2"></i>Biểu Đồ Xu Hướng Lò Nấu Kỹ Thuật</h6>
                <small class="text-muted text-xs d-block mb-3">Thống kê tổng khối lượng (kg) nạp lò trộn trong chu kỳ 7 ngày gần nhất</small>
                <div style="position: relative; height:260px; width:100%;">
                    <canvas id="productionTrendChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="dashboard-panel p-4">
                <h6 class="fw-bold text-dark mb-1"><i class="bi bi-arrow-repeat text-success me-2"></i>Cân Bằng Trữ Lượng Hệ Thống Kho</h6>
                <small class="text-muted text-xs d-block mb-3">Đối soát Khối lượng (kg - Trục trái) và Số lượng đóng gói (Kiện/Cái - Trục phải)</small>
                <div style="position: relative; height:260px; width:100%;">
                    <canvas id="stockDualAxisChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="dashboard-panel p-4">
                <h6 class="fw-bold text-dark mb-1"><i class="bi bi-bar-chart-steps text-info me-2"></i>Top 5 Sản Phẩm Thành Phẩm Tồn Kho Nhiều Nhất</h6>
                <small class="text-muted text-xs d-block mb-3">Kiểm soát phân bổ diện tích bãi chứa pallet thương mại (Tính theo tổng khối lượng kg)</small>
                <div style="position: relative; height:240px; width:100%;">
                    <canvas id="topStockTpChart"></canvas>
                </div>
            </div>
        </div>
        
        <div class="col-lg-6">
            <div class="dashboard-panel">
                <div class="panel-heading py-3">
                    <h6>📈 Biên độ giao dịch & Biến động giá thô mới nhất</h6>
                    <small class="text-muted font-monospace text-xs">Logistics hạch toán</small>
                </div>
                <div class="panel-body py-1">
                    <table class="w-100 flat-table text-center align-middle">
                        <tbody>
                            <?php if(empty($price_swings)): ?>
                                <tr><td class="text-muted text-center py-4">Nhật ký biến động giá thô trống.</td></tr>
                            <?php endif; ?>
                            <?php foreach($price_swings as $swing): 
                                $diff = (float)$swing['gia_moi'] - (float)$swing['gia_cu'];
                                $pct = ($swing['gia_cu'] > 0) ? ($diff / (float)$swing['gia_cu']) * 100 : 0;
                            ?>
                            <tr>
                                <td class="text-start fw-bold text-dark" style="max-width:180px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                    <?= $swing['ma_nl'] ?> <span class="d-block text-muted small fw-normal font-monospace" style="font-size:10px;"><?= htmlspecialchars($swing['ten_nl']) ?></span>
                                </td>
                                <td>
                                    <span class="font-monospace fw-bold <?= $diff > 0 ? 'text-danger' : 'text-success' ?>">
                                        <?= $diff > 0 ? '▲ +' : '▼ ' ?><?= number_format(abs($diff)) ?>đ
                                    </span>
                                </td>
                                <td class="text-end pe-3">
                                    <span class="diff-tag font-monospace <?= $diff > 0 ? 'bg-danger text-white' : 'bg-success text-white' ?>">
                                        <?= number_format(abs($pct), 1) ?>%
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="dashboard-panel">
                <div class="panel-heading">
                    <h6>📊 Hiệu suất lũy kế top 5 mã hàng sản lượng bồn cao nhất</h6>
                </div>
                <div class="panel-body">
                    <?php if(empty($top_products)): ?>
                        <div class="text-center py-4 text-muted small">Không có dữ liệu lệnh điều phối bồn.</div>
                    <?php else: ?>
                        <?php foreach($top_products as $top): 
                            $kg_produced = (float)$top['total_produced'];
                            $dynamic_pct = ($max_produced_baseline > 0) ? round(($kg_produced / $max_produced_baseline) * 100, 1) : 0;
                        ?>
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-bold text-dark small"><?= $top['ma_sp'] ?></span>
                                    <span class="font-monospace text-dark fw-bold small"><?= number_format($kg_produced) ?> kg</span>
                                </div>
                                <div class="progress" style="height: 6px; background-color: #f1f5f9;">
                                    <div class="progress-bar bg-primary" role="progressbar" style="width: <?= $dynamic_pct ?>%"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="dashboard-panel p-4">
                <h6 class="fw-bold text-dark text-uppercase small mb-3"><i class="bi bi-shield-check text-success me-2"></i>Chỉ số kiểm soát an toàn hệ thống dữ liệu</h6>
                <div class="d-flex flex-column gap-2">
                    <div class="border rounded-3 p-2.5 d-flex justify-content-between align-items-center px-3 <?= $count_can_kiet > 0 ? 'bg-danger-subtle text-danger border-danger-subtle' : 'bg-light text-muted' ?>">
                        <span class="small fw-semibold"><i class="bi bi-shield-x me-2"></i>Hóa chất thô hụt sàn an toàn (Min):</span>
                        <span class="badge bg-danger rounded-pill font-monospace"><?= number_format($count_can_kiet) ?> mã</span>
                    </div>
                    <div class="border rounded-3 p-2.5 d-flex justify-content-between align-items-center px-3 <?= $count_qua_tai > 0 ? 'bg-warning-subtle text-warning-emphasis border-warning-subtle' : 'bg-light text-muted' ?>">
                        <span class="small fw-semibold"><i class="bi bi-exclamation-square me-2"></i>Mã hóa chất vượt trần lưu trữ (Max):</span>
                        <span class="badge bg-warning text-dark rounded-pill font-monospace"><?= number_format($count_qua_tai) ?> mã</span>
                    </div>
                    <div class="border rounded-3 p-2.5 d-flex justify-content-between align-items-center px-3 <?= $alert_stats['thieu_gia_count'] > 0 ? 'bg-warning-subtle text-warning-emphasis border-warning-subtle' : 'bg-light text-muted' ?>">
                        <span class="small fw-semibold"><i class="bi bi-currency-dollar me-2"></i>Định mức công thức chưa cấu hình giá vốn:</span>
                        <span class="badge bg-warning text-dark rounded-pill font-monospace"><?= number_format($alert_stats['thieu_gia_count']) ?> mã</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'modal_add_product.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function() {
    // 1. Đồ thị Xu hướng sản xuất
    const ctxTrend = document.getElementById('productionTrendChart').getContext('2d');
    new Chart(ctxTrend, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($chart_timeline); ?>,
            datasets: [{
                label: 'Sản lượng (kg)',
                data: <?php echo json_encode($chart_production_data); ?>,
                borderColor: '#0284c7',
                backgroundColor: 'rgba(2, 132, 199, 0.04)',
                borderWidth: 2.5,
                fill: true,
                tension: 0.3,
                pointBackgroundColor: '#0284c7'
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
    });

    // 2. Đồ thị Cân bằng kho đối soát đa trục
    const ctxDual = document.getElementById('stockDualAxisChart').getContext('2d');
    new Chart(ctxDual, {
        type: 'bar',
        data: {
            labels: ['Bán thành phẩm', 'Thành phẩm', 'Vỏ Bao Bì'],
            datasets: [
                {
                    label: 'Khối lượng (kg)',
                    data: [<?= $total_kg_btp ?>, <?= $total_kg_tp ?>, 0],
                    backgroundColor: '#38bdf8',
                    yAxisID: 'y-kg',
                    borderRadius: 6,
                    barThickness: 22
                },
                {
                    label: 'Số lượng (Kiện/Cái)',
                    data: [0, <?= $total_kien_tp ?>, <?= $total_cai_bb ?>],
                    backgroundColor: '#34d399',
                    yAxisID: 'y-count',
                    borderRadius: 6,
                    barThickness: 22
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                'y-kg': { type: 'linear', position: 'left', title: { display: true, text: 'Trọng lượng (kg)', font: { weight: 'bold', size: 11 } } },
                'y-count': { type: 'linear', position: 'right', title: { display: true, text: 'Đóng gói (Kiện/Cái)', font: { weight: 'bold', size: 11 } }, grid: { drawOnChartArea: false } }
            },
            plugins: { legend: { position: 'top', labels: { font: { family: 'Plus Jakarta Sans', size: 11 } } } }
        }
    });

    // 3. 🌟 Đồ thị xếp hạng Top sản phẩm thành phẩm tồn kho cao nhất (Tính toán chuyển sang KG)
    const ctxTopStock = document.getElementById('topStockTpChart').getContext('2d');
    new Chart(ctxTopStock, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_column($top_stock_tp, 'ma_sp')); ?>,
            datasets: [{
                label: 'Tổng khối lượng tồn (kg)',
                data: <?php echo json_encode(array_column($top_stock_tp, 'kg_ton')); ?>,
                backgroundColor: 'rgba(99, 102, 241, 0.85)',
                borderRadius: 6,
                barThickness: 18
            }]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { beginAtZero: true, grid: { color: '#f1f5f9' } },
                y: { grid: { display: false }, ticks: { font: { family: 'Plus Jakarta Sans', size: 11 } } }
            }
        }
    });
});
</script>
</body>
</html>