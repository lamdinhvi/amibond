<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Kế Toán Quản Trị & Phân Tích Giá Vốn - V3.2 (Enterprise Standard)
 * Khắc phục: Đồng bộ tuyến tính tuyệt đối giữa biểu đồ Chart.js và bảng dữ liệu theo chiều (Mới nhất nằm trên đầu).
 * Tối ưu: Lọc nhóm điểm giá giao thoa để tránh hiện tượng lặp điểm trên đồ thị xu hướng.
 */
require 'config.php'; 

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_fullname = $_SESSION['fullname'] ?? 'Quản trị viên';
$user_role = $_SESSION['role'] ?? '';

$ma_sp = $_GET['ma_sp'] ?? '';
$version = $_GET['v'] ?? '';

// 1. Lấy danh sách sản phẩm từ Master Data
$stmt_products = $pdo->query("SELECT ma_sp, ten_sp FROM danh_muc_san_pham_moi ORDER BY ma_sp ASC");
$products = $stmt_products->fetchAll();

$price_evolution = [];
if (!empty($ma_sp) && !empty($version)) {
    // Lấy công thức cấu thành mẻ keo nền
    $stmt_recipe = $pdo->prepare("SELECT ma_nl, ti_le_phan_tram FROM cong_thuc_san_pham WHERE ma_sp = ? AND phien_ban = ?");
    $stmt_recipe->execute([$ma_sp, $version]);
    $ingredients = $stmt_recipe->fetchAll();

    /** * [NÂNG CẤP SQL V3.2]: Lấy chính xác mốc ID lớn nhất của từng đợt biến động giá
     * để loại bỏ hiện tượng trùng lặp điểm giá khi nhiều hóa chất cùng cập nhật một ngày.
     */
    $sql_points = "SELECT MAX(id) as id, ngay_ap_dung 
                   FROM gia_nguyen_lieu 
                   WHERE ma_nl IN (SELECT ma_nl FROM cong_thuc_san_pham WHERE ma_sp = ? AND phien_ban = ?)
                   GROUP BY ngay_ap_dung 
                   ORDER BY ngay_ap_dung DESC, id DESC LIMIT 20";
    $stmt_points = $pdo->prepare($sql_points);
    $stmt_points->execute([$ma_sp, $version]);
    $price_points = $stmt_points->fetchAll();

    foreach ($price_points as $point) {
        $total_cost = 0;
        foreach ($ingredients as $ing) {
            // Truy vấn bốc giá hóa chất thô lùi sâu về quá khứ theo mốc ID chứng từ
            $stmt_p = $pdo->prepare("SELECT gia_nl FROM gia_nguyen_lieu 
                                     WHERE ma_nl = ? 
                                     AND (ngay_ap_dung < ? OR (ngay_ap_dung = ? AND id <= ?)) 
                                     ORDER BY ngay_ap_dung DESC, id DESC LIMIT 1");
            $stmt_p->execute([$ing['ma_nl'], $point['ngay_ap_dung'], $point['ngay_ap_dung'], $point['id']]);
            $price = $stmt_p->fetchColumn() ?: 0;
            $total_cost += ($ing['ti_le_phan_tram'] * $price) / 100;
        }
        
        $label = date('d/m', strtotime($point['ngay_ap_dung'])) . " (#" . $point['id'] . ")";
        $price_evolution[] = [
            'ngay' => $label, 
            'gia_von' => $total_cost,
            'full_info' => date('d/m/Y', strtotime($point['ngay_ap_dung'])) . " (Lần #" . $point['id'] . ")"
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Tra cứu lịch sử giá phiên bản - AMIBOND</title>
    <?php include 'head_assets.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .filter-card { border: none; border-radius: 12px; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; }
        .misa-table th { font-size: 11px; text-transform: uppercase; color: #475569; font-weight: 700; letter-spacing: 0.5px; }
        .btn-ami { background-color: #0284c7; color: #fff; font-weight: bold; border-radius: 8px; border: none; transition: 0.2s; }
        .btn-ami:hover { background-color: #0369a1; color: #fff; }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="mb-4">
        <h4 class="fw-bold text-dark text-uppercase mb-1">📈 Lịch sử biến động giá vốn thành phẩm</h4>
        <small class="text-muted fw-semibold">Hệ thống phân tích biên lợi nhuận bốc tách theo định mức công thức</small>
    </div>

    <div class="filter-card p-4 mb-4 border shadow-sm">
        <form action="" method="GET" class="row g-3">
            <div class="col-md-5">
                <label class="form-label fw-bold small text-muted">1. CHỌN MÃ SẢN PHẨM</label>
                <select name="ma_sp" id="ma_sp" class="form-select shadow-none border-2" required>
                    <option value="">-- Danh mục sản phẩm --</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= $p['ma_sp'] ?>" <?= ($ma_sp == $p['ma_sp']) ? 'selected' : '' ?>>
                            <?= $p['ma_sp'] ?> - <?= htmlspecialchars($p['ten_sp']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small text-muted">2. CHỌN PHIÊN BẢN BOM</label>
                <select name="v" id="version_select" class="form-select shadow-none border-2" required>
                    <option value="">-- Chọn phiên bản --</option>
                    <?php 
                    if (!empty($ma_sp)) {
                        $stmt_v = $pdo->prepare("SELECT DISTINCT phien_ban, ten_phien_ban FROM cong_thuc_san_pham WHERE ma_sp = ? ORDER BY phien_ban DESC");
                        $stmt_v->execute([$ma_sp]);
                        while ($row_v = $stmt_v->fetch()) {
                            $sel = ($version == $row_v['phien_ban']) ? 'selected' : '';
                            $ten_v = !empty($row_v['ten_phien_ban']) ? " - " . $row_v['ten_phien_ban'] : "";
                            echo "<option value='{$row_v['phien_ban']}' $sel>v{$row_v['phien_ban']}{$ten_v}</option>";
                        }
                    }
                    ?>
                </select>
            </div>
            <div class="col-md-3 d-grid">
                <label class="form-label">&nbsp;</label>
                <button type="submit" class="btn btn-ami shadow-sm px-4">TRA CỨU LỊCH SỬ</button>
            </div>
        </form>
    </div>

    <?php if (!empty($price_evolution)): ?>
        <div class="row g-4">
            <div class="col-12">
                <div class="card p-4 shadow-sm border border-2 border-light rounded-3">
                    <h6 class="fw-bold text-primary mb-4"><i class="bi bi-graph-up-arrow me-2"></i>Biểu đồ xu hướng giá vốn bồn nấu: <?= $ma_sp ?> (v<?= $version ?>)</h6>
                    <div style="height: 320px;">
                        <canvas id="priceChart"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-12">
                <div class="card shadow-sm border-0 rounded-3 overflow-hidden">
                    <div class="card-header bg-white py-3 border-bottom">
                        <h6 class="mb-0 fw-bold text-dark text-uppercase small"><i class="bi bi-list-ol me-2 text-primary"></i>Chi tiết các đợt biến động giá gốc (Mới nhất xếp đầu)</h6>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle text-center mb-0 misa-table">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-start ps-4">Thời điểm hạch toán (Ngày & ID)</th>
                                    <th class="text-end pe-4">Giá vốn định mức (VNĐ/kg)</th>
                                    <th>Trạng thái liên thông</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($price_evolution as $item): ?>
                                <tr>
                                    <td class="text-start ps-4 fw-semibold text-secondary">
                                        <i class="bi bi-calendar-check me-2 text-primary"></i><?= $item['full_info'] ?>
                                    </td>
                                    <td class="text-end pe-4 fw-bold text-danger fs-5">
                                        <?= number_format($item['gia_von'], 2, ',', '.') ?> đ
                                    </td>
                                    <td><span class="badge bg-success bg-opacity-10 text-success rounded-pill px-3 py-1.5 fw-bold text-xs">Ghi sổ MasterData</span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php elseif ($ma_sp && $version): ?>
        <div class="alert alert-info border-0 shadow-sm rounded-3"><i class="bi bi-info-circle me-2"></i> Không có dữ liệu biến động giá hóa chất thô đối ứng cho phiên bản này.</div>
    <?php endif; ?>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$('#ma_sp').on('change', function() {
    let ma_sp = $(this).val();
    let v_select = $('#version_select');
    if(!ma_sp) { v_select.html('<option value="">-- Chọn phiên bản --</option>'); return; }
    v_select.html('<option value="">Đang tải...</option>');
    $.ajax({
        url: 'get_versions.php',
        type: 'GET',
        data: { ma_sp: ma_sp },
        dataType: 'json',
        success: function(res) {
            let html = '<option value="">-- Chọn phiên bản --</option>';
            if (res && res.length > 0) {
                res.forEach(function(item) {
                    let ten = item.ten_v ? " - " + item.ten_v : "";
                    html += `<option value="${item.phien_ban}">v${item.phien_ban}${ten}</option>`;
                });
            }
            v_select.html(html);
        }
    });
});

<?php if (!empty($price_evolution)): ?>
const ctx = document.getElementById('priceChart').getContext('2d');
// [FIXED LINEAR]: Đảo ngược mảng PHP để đồ thị chạy đúng tuyến tính từ trái qua phải (Cũ -> Mới)
const rawData = <?= json_encode(array_reverse($price_evolution)) ?>;
new Chart(ctx, {
    type: 'line',
    data: {
        labels: rawData.map(d => d.ngay),
        datasets: [{
            label: 'Giá vốn biến động (VNĐ/Kg)',
            data: rawData.map(d => d.gia_von),
            borderColor: '#0284c7',
            backgroundColor: 'rgba(2, 132, 199, 0.05)',
            fill: true,
            tension: 0.3,
            pointRadius: 5,
            pointHoverRadius: 7,
            borderWidth: 2.5
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: { 
            y: { 
                ticks: { 
                    callback: v => v.toLocaleString('vi-VN') + 'đ' 
                } 
            } 
        },
        plugins: {
            legend: { display: false }
        }
    }
});
<?php endif; ?>
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>