<?php
require 'config.php'; // File này đã có session_start() và ob_start() như chúng ta đã sửa

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Lấy thông tin người dùng từ Session
$user_fullname = $_SESSION['fullname'] ?? 'Quản trị viên';
$user_role = $_SESSION['role'] ?? '';



// Nhận tham số lọc từ Taskbar
$filter = $_GET['filter'] ?? '';

// 1. Lấy danh sách nguyên liệu và GIÁ MỚI NHẤT
$sql_list = "SELECT 
                n.ma_nl, 
                n.ma_nhom, 
                n.ten_nl, 
                n.ten_nl_sx, 
                n.mo_ta, 
                n.don_vi_tinh, 
                g.gia_nl, 
                g.ngay_ap_dung 
             FROM nguyen_lieu n
             LEFT JOIN gia_nguyen_lieu g ON n.ma_nl = g.ma_nl
             WHERE g.id = (
                SELECT id FROM gia_nguyen_lieu 
                WHERE ma_nl = n.ma_nl 
                AND ngay_ap_dung <= CURDATE() 
                ORDER BY ngay_ap_dung DESC, id DESC LIMIT 1
             ) OR g.id IS NULL"; 

// 2. Xử lý lọc nguyên liệu chưa có giá
if ($filter === 'no_price') {
    $sql_list = "SELECT * FROM ($sql_list) as sub WHERE gia_nl = 0 OR gia_nl IS NULL";
}

$sql_list .= " ORDER BY ma_nl ASC";
$materials = $pdo->query($sql_list)->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giá Nguyên Liệu - AMIBOND ERP</title>
    <?php include 'head_assets.php'; ?>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .card { border: none; border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .chart-container { position: relative; height: 320px; width: 100%; }
        .table-scroll { max-height: 450px; overflow-y: auto; }
        .form-label { font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 700; color: #666; }
        .select2-container--default .select2-selection--single { height: 40px; border: 2px solid #dee2e6; border-radius: 8px; display: flex; align-items: center; }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-0"><?= $filter==='no_price'?'Nhập Giá Nguyên Liệu':'Quản Lý Giá Nguyên Liệu' ?></h4>
            <?php if($filter==='no_price'): ?>
                <span class="badge bg-danger rounded-pill mt-2">Cần nhập giá cho <?= count($materials) ?> mặt hàng</span>
            <?php endif; ?>
        </div>
        <button class="btn btn-warning rounded-pill px-4 fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalNewMaterial">
            <i class="bi bi-plus-circle me-2"></i>THÊM MÃ MỚI
        </button>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-dark text-white py-3 border-0" style="border-radius: 15px 15px 0 0;">
                    <h6 class="mb-0 fw-bold text-uppercase small">Cập Nhật Thông Tin Giá</h6>
                </div>
                <div class="card-body p-4">
                    <form action="process.php" method="POST">
                        <div class="mb-3">
                            <label class="form-label">Chọn Nguyên Liệu</label>
                            <select name="ma_nl" id="select_ma_nl" class="form-select select2-enable" required onchange="fillMaterialData()">
                                <option value="">-- Tìm mã hoặc tên --</option>
                                <?php foreach($materials as $m): ?>
                                    <option value="<?= $m['ma_nl'] ?>" 
                                            data-internal="<?= htmlspecialchars($m['ten_nl_sx']) ?>"
                                            data-desc="<?= htmlspecialchars($m['mo_ta'] ?? '') ?>"
                                            data-unit="<?= htmlspecialchars($m['don_vi_tinh']) ?>"
                                            data-price="<?= $m['gia_nl'] ?>">
                                        <?= $m['ma_nl'] ?> - <?= $m['ten_nl_sx'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label small">Tên NL Sản Xuất</label>
                            <input type="text" id="display_ten_sx" class="form-control bg-light border-0" readonly>
                        </div>

                        <div class="row mb-3 text-center">
                            <div class="col-8">
                                <label class="form-label text-danger">Giá Mới (VNĐ)</label>
                                <input type="number" id="input_gia_nl" name="gia_nl" class="form-control form-control-lg border-2 border-danger fw-bold text-danger text-center" required>
                            </div>
                            <div class="col-4">
                                <label class="form-label">ĐVT</label>
                                <input type="text" id="display_dvt" class="form-control bg-light text-center border-0" readonly>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small">Mô tả / Ghi chú</label>
                            <textarea id="display_mo_ta" name="mo_ta" class="form-control border-2" rows="2"></textarea>
                        </div>

                        <div class="mb-4">
                            <label class="form-label small">Ngày Áp Dụng</label>
                            <input type="date" name="ngay_ap_dung" class="form-control border-2" value="<?= date('Y-m-d') ?>">
                        </div>

                        <button type="submit" name="update_price" class="btn btn-primary w-100 fw-bold py-3 shadow-sm rounded-pill">
                            <i class="bi bi-check-circle me-2"></i> XÁC NHẬN LƯU GIÁ
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white py-3 border-0">
                    <h6 class="mb-0 fw-bold text-secondary text-uppercase small" id="chart_title">Biến Động Giá Hệ Thống</h6>
                </div>
                <div class="card-body">
                    <div class="chart-container">
                        <canvas id="lineChartPrices"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="card shadow-sm mb-5">
                <div class="card-header bg-white py-3 border-0">
                    <h6 class="mb-0 fw-bold text-secondary text-uppercase small">Nhật Ký Thay Đổi Giá Toàn Hệ Thống</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive table-scroll">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small text-uppercase sticky-top">
                                <tr>
                                    <th class="ps-4">Mã NL</th>
                                    <th class="text-end">Giá Cũ</th>
                                    <th class="text-end text-primary">Giá Mới</th>
                                    <th class="text-center">Biến Động</th>
                                    <th class="pe-4 text-end">Ngày Thay Đổi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $sql_h = "SELECT * FROM lich_su_gia ORDER BY ngay_thay_doi DESC LIMIT 30";
                                $stmt_h = $pdo->query($sql_h);
                                $all_history = [];
                                while ($h = $stmt_h->fetch()):
                                    $all_history[] = $h;
                                    $diff = $h['gia_moi'] - $h['gia_cu'];
                                ?>
                                <tr>
                                    <td class="ps-4 fw-bold text-dark"><?= $h['ma_nl'] ?></td>
                                    <td class="text-end text-muted"><?= number_format($h['gia_cu'], 0, ',', '.') ?>đ</td>
                                    <td class="text-end fw-bold text-primary"><?= number_format($h['gia_moi'], 0, ',', '.') ?>đ</td>
                                    <td class="text-center fw-bold small <?= $diff > 0 ? 'text-danger' : ($diff < 0 ? 'text-success' : 'text-muted') ?>">
                                        <?php if($diff != 0): ?>
                                            <i class="bi <?= $diff > 0 ? 'bi-caret-up-fill' : 'bi-caret-down-fill' ?>"></i>
                                            <?= number_format(abs($diff), 0, ',', '.') ?>
                                        <?php else: ?> -- <?php endif; ?>
                                    </td>
                                    <td class="pe-4 text-end text-muted small"><?= date('d/m/Y H:i', strtotime($h['ngay_thay_doi'])) ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
let priceChart; // Biến chart toàn cục
const allHistoryData = <?= json_encode(array_reverse($all_history)) ?>;

$(document).ready(function() {
    $('.select2-enable').select2({ width: '100%' });
    // Khởi tạo biểu đồ mặc định (Dữ liệu chung)
    renderChart(allHistoryData, 'Biến Động Giá Hệ Thống');
});

function fillMaterialData() {
    const select = document.getElementById('select_ma_nl');
    const selected = select.options[select.selectedIndex];
    
    if (selected.value) {
        document.getElementById('display_ten_sx').value = selected.getAttribute('data-internal');
        document.getElementById('display_dvt').value = selected.getAttribute('data-unit');
        document.getElementById('input_gia_nl').value = selected.getAttribute('data-price');
        document.getElementById('display_mo_ta').value = selected.getAttribute('data-desc');
        
        // Cập nhật biểu đồ theo mã NL đã chọn
        updateChartForMaterial(selected.value);
        
        document.getElementById('input_gia_nl').focus();
    }
}

function updateChartForMaterial(ma_nl) {
    fetch(`get_price_history.php?ma_nl=${ma_nl}`)
        .then(res => res.json())
        .then(data => {
            if(data.length > 0) {
                renderChart(data, `Lịch sử giá: ${ma_nl}`);
            } else {
                // Nếu mã này chưa có lịch sử, xóa chart hoặc hiện dữ liệu mặc định
                if(priceChart) priceChart.destroy();
                $('#chart_title').text(`Mã ${ma_nl} chưa có dữ liệu lịch sử`);
            }
        });
}

function renderChart(history, label) {
    const ctx = document.getElementById('lineChartPrices').getContext('2d');
    const labels = history.map(item => {
        const d = new Date(item.ngay_thay_doi);
        return d.getDate() + '/' + (d.getMonth()+1);
    });
    const prices = history.map(item => item.gia_moi);
    $('#chart_title').text(label);

    if (priceChart) priceChart.destroy();

    priceChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Giá NL (đ/kg)',
                data: prices,
                borderColor: '#0d6efd',
                backgroundColor: 'rgba(13, 110, 253, 0.1)',
                fill: true,
                tension: 0.3,
                pointRadius: 5,
                pointHoverRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { 
                legend: { display: false },
                tooltip: { 
                    callbacks: {
                        label: (ctx) => `Giá: ${ctx.parsed.y.toLocaleString()} đ/kg`
                    }
                }
            },
            scales: {
                y: { beginAtZero: false, ticks: { callback: (val) => val.toLocaleString() + 'đ' } }
            }
        }
    });
}
</script>

<?php include 'modal_add_product.php'; ?>
</body>
</html>