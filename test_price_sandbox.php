<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Dự đoán giá cấu thành công thức & Biến động giá vật tư - V14.1 (Fixed Layout)
 * Tối ưu: Cố định layout bảng, chống co cụm cột khi tên nguyên liệu phụ gia quá dài.
 */
require 'config.php'; 
if (session_status() === PHP_SESSION_NONE) session_start();

// --- LUỒNG TỰ XỬ LÝ API NỘI BỘ (SELF-HANDLING API) ---
if (isset($_GET['action']) && $_GET['action'] === 'get_factory_costs') {
    error_reporting(0);
    ini_set('display_errors', 0);
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_sp = trim($_GET['ma_sp'] ?? '');
    $res = ['chi_phi_co_dinh' => 0.00, 'chi_phi_canh_tranh' => 0.00];
    
    if (!empty($ma_sp)) {
        $stmt = $pdo->prepare("SELECT chi_phi_co_dinh, chi_phi_canh_tranh FROM quan_ly_gia_thanh WHERE ma_sp = ? LIMIT 1");
        $stmt->execute([$ma_sp]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($data) {
            $res['chi_phi_co_dinh'] = (float)$data['chi_phi_co_dinh'];
            $res['chi_phi_canh_tranh'] = (float)$data['chi_phi_canh_tranh'];
        }
    }
    echo json_encode($res, JSON_NUMERIC_CHECK);
    exit;
}

// --- KIỂM TRA ĐĂNG NHẬP CHO GIAO DIỆN HTML ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_fullname = $_SESSION['fullname'] ?? 'Quản trị viên';
$user_role = $_SESSION['role'] ?? '';

// 1. Lấy danh sách nguyên liệu và giá áp dụng thời gian thực
$sql_nl = "SELECT n.ma_nl, n.ten_nl, n.ten_nl_sx, 
            (SELECT g.gia_nl FROM gia_nguyen_lieu g 
             WHERE g.ma_nl = n.ma_nl AND g.ngay_ap_dung <= CURDATE() 
             ORDER BY g.ngay_ap_dung DESC, g.id DESC LIMIT 1) as gia_nl 
           FROM nguyen_lieu n 
           ORDER BY n.ten_nl_sx ASC";
$nguyen_lieu = $pdo->query($sql_nl)->fetchAll(PDO::FETCH_ASSOC);

// 2. Lấy danh sách bản nháp sandbox đã lưu
$all_drafts = $pdo->query("SELECT id, ten_ban_nhap, gia_du_toan, du_lieu_json, ngay_tao FROM cong_thuc_sandbox ORDER BY ngay_tao DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);

// 3. Gọi chuẩn xác bảng danh_muc_san_pham_moi để bốc mã và tên gốc hệ thống
$sql_samples = "SELECT d.ma_sp, d.ten_sp 
                FROM danh_muc_san_pham_moi d
                WHERE d.ma_sp IN (SELECT DISTINCT ma_sp FROM cong_thuc_san_pham)
                ORDER BY d.ma_sp ASC";
$samples = $pdo->query($sql_samples)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Dự đoán giá công thức - AMIBOND Sandbox</title>
    <?php include 'head_assets.php'; ?>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    
    <style>
        .select2-container--default .select2-selection--single { height: 38px; border: 2px solid #dee2e6; border-radius: 8px; }
        .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 34px; }
        .select2-container--default .select2-selection--single .select2-selection__arrow { height: 34px; }
        .sandbox-card { border-radius: 20px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.05); background: #fff; }
        .price-highlight { font-size: 2.5rem; font-weight: 800; color: #1e3a8a; font-family: 'JetBrains Mono', monospace; }
        .draft-item:hover { background-color: #f1f5f9; cursor: pointer; }
        .sample-section { background: #eef2ff; border-left: 5px solid #4e73df; }
        .input-pricing-factor { font-weight: 700; text-align: right; border: 1px solid #cbd5e1; border-radius: 6px; }
        .input-pricing-factor:focus { border-color: #4e73df; background-color: #f0f9ff; }

        /* 🌟 THÀNH PHẦN CSS MỚI: Khóa cứng layout ma trận bảng, tự động cắt chữ ba chấm */
        .table-fixed-layout { table-layout: fixed; width: 100%; }
        .table-fixed-layout td { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        
        /* Ép Select2 không được đẩy phình bề ngang của cột */
        .table-fixed-layout .select2-container { max-width: 100% !important; width: 100% !important; }
        .table-fixed-layout .select2-selection__rendered { padding-right: 20px !important; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: left; }

        @media print { .sidebar, .no-print, .btn-trash, .draft-section { display: none !important; } .main-content { margin-left: 0; padding: 0; width:100% !important; } }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-flask text-primary me-2"></i>BẢNG KHẢO SÁT & DỰ ĐOÁN GIÁ VỐN</h4>
            <p class="text-muted small mb-0">Tính toán chi phí cấu thành trên 1kg thành phẩm dựa theo tỷ lệ % công thức.</p>
        </div>
        <div class="no-print d-flex gap-2">
            <div class="input-group">
                <span class="input-group-text bg-primary text-white border-0 rounded-start-pill small fw-bold">QUY ĐỔI MẺ (kg)</span>
                <input type="number" id="mainTotalWeight" class="form-control border-primary fw-bold text-center text-primary" style="width: 120px;" value="1000" placeholder="Ví dụ: 1000" oninput="calculateTotal('weight')">
                <span class="input-group-text bg-light border-0 rounded-end-pill fw-bold">KG</span>
            </div>
            <button class="btn btn-outline-dark rounded-pill px-4 fw-semibold" onclick="location.reload()">Làm mới</button>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card sandbox-card mb-4 sample-section no-print">
                <div class="card-body p-3">
                    <label class="fw-bold mb-2 small text-primary text-uppercase"><i class="bi bi-search me-1"></i> Tham chiếu cấu hình công thức gốc trong máy</label>
                    <div class="row g-2">
                        <div class="col-md-7">
                            <select class="form-select border-2 rounded-pill fw-semibold" id="sampleProduct" onchange="fetchSampleVersions(this.value)">
                                <option value="">-- Chọn mã sản phẩm thương mại để bốc mẫu --</option>
                                <?php foreach($samples as $s): ?>
                                    <option value="<?= $s['ma_sp'] ?>"><?= $s['ma_sp'] ?> - <?= htmlspecialchars($s['ten_sp']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select class="form-select border-2 rounded-pill fw-semibold" id="sampleVersion" style="display:none;"></select>
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-primary window-btn w-100 rounded-pill fw-bold" onclick="loadRealRecipe()">NẠP MẪU</button>
                        </div>
                    </div>
                    <div id="sampleLoader" class="spinner-border spinner-border-sm text-primary mt-2 ms-3" style="display:none;"></div>
                </div>
            </div>

            <div class="card sandbox-card mb-4">
                <div class="card-body p-4">
                    <div class="table-responsive">
                        <table class="table align-middle table-fixed-layout" id="testTable">
                            <thead class="text-muted small text-uppercase">
                                <tr>
                                    <th width="35%">Nguyên Liệu Phụ Gia</th>
                                    <th width="14%" class="text-end">Giá Lúc Lưu</th>
                                    <th width="14%" class="text-end">Giá Hiện Tại</th>
                                    <th width="12%" class="text-center">Tỉ Lệ (%)</th>
                                    <th width="10%" class="text-center">KL (KG)</th>
                                    <th width="12%" class="text-end text-dark">Thành Tiền</th>
                                    <th width="3%" class="no-print"></th>
                                </tr>
                            </thead>
                            <tbody id="sandboxBody"></tbody>
                        </table>
                    </div>
                    <button class="btn btn-primary btn-sm rounded-pill px-3 no-print fw-bold mt-2" onclick="addRow()">
                        <i class="bi bi-plus-circle me-1"></i> THÊM DÒNG VẬT TƯ
                    </button>
                </div>
            </div>

            <div class="card sandbox-card draft-section no-print">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3 text-secondary"><i class="bi bi-journal-text me-2"></i>CÁC BẢN DỰ TOÁN ĐÃ LƯU TRONG HỆ THỐNG</h6>
                    <div class="list-group list-group-flush">
                        <?php foreach($all_drafts as $d): ?>
                        <div class="list-group-item draft-item d-flex justify-content-between align-items-center py-3 border border-1 mb-2 rounded-3" 
                             data-json="<?= htmlspecialchars($d['du_lieu_json'], ENT_QUOTES, 'UTF-8') ?>" 
                             onclick="loadDraft(this)">
                            <div>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($d['ten_ban_nhap']) ?></div>
                                <small class="text-muted"><i class="bi bi-clock me-1"></i><?= date('d/m/Y H:i', strtotime($d['ngay_tao'])) ?></small>
                            </div>
                            <div class="text-end">
                                <span class="badge bg-success rounded-pill px-3 py-2 fw-bold" style="font-size:12.5px;"><?= number_format($d['gia_du_toan']) ?> đ/kg</span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card sandbox-card sticky-top" style="top: 30px; z-index: 99;">
                <div class="card-body p-4 text-center">
                    <span class="text-muted small text-uppercase fw-bold d-block mb-1">GIÁ THÀNH TỔNG HỢP GỐC / 1 KG</span>
                    <div class="price-highlight my-2"><span id="storedGrandTotalDisplay">0</span> <small class="fs-4">đ</small></div>
                    
                    <div class="card shadow-sm border-0 rounded-4 mt-3 bg-light text-start">
                        <div class="card-body p-3">
                            <h6 class="fw-bold small text-uppercase mb-3 text-muted border-bottom pb-2"><i class="bi bi-graph-up-arrow me-1"></i> 1. Phân tích biến động giá vốn NL</h6>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-secondary">Vốn tại thời điểm lưu:</span>
                                <span id="storedGrandTotal" class="fw-bold text-dark">0 đ</span>
                            </div>
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-secondary">Vốn thị trường hiện tại:</span>
                                <span id="currentGrandTotal" class="fw-bold text-dark">0 đ</span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-secondary">Chênh lệch biên độ:</span>
                                <span id="varianceTotal" class="fw-bold">0 đ</span>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm border-0 rounded-4 mt-2 text-start" style="background-color: #fff7ed;">
                        <div class="card-body p-3">
                            <h6 class="fw-bold small text-uppercase mb-3 border-bottom pb-2" style="color: #c2410c;"><i class="bi bi-sliders me-1"></i> 2. Chi phí nhà máy (Sửa tạm xem giá)</h6>
                            <div class="row align-items-center g-2 mb-2">
                                <div class="col-7"><span class="text-secondary small">Chi phí cố định:</span></div>
                                <div class="col-5">
                                    <div class="input-group input-group-sm">
                                        <input type="number" id="fixedCostInput" class="form-control input-pricing-factor" value="0" oninput="recalculatePricingMatrix()">
                                        <span class="input-group-text bg-transparent border-0 small">đ</span>
                                    </div>
                                </div>
                            </div>
                            <div class="row align-items-center g-2">
                                <div class="col-7">
                                    <span class="text-secondary small">Lợi thế cạnh tranh:</span>
                                    <small class="text-muted d-block" style="font-size: 10px; line-height: 1.1;">Tính theo % giá vốn NL hiện tại</small>
                                </div>
                                <div class="col-5">
                                    <div class="input-group input-group-sm">
                                        <input type="number" step="0.1" id="competitiveCostInput" class="form-control input-pricing-factor text-danger" value="0" oninput="recalculatePricingMatrix()">
                                        <span class="input-group-text bg-transparent border-0 small fw-bold text-danger">%</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm border-0 rounded-4 mt-2 text-start" style="background-color: #f0fdf4;">
                        <div class="card-body p-3">
                            <h6 class="fw-bold small text-uppercase mb-3 text-success border-bottom pb-2"><i class="bi bi-people-fill me-1"></i> 3. Ma trận giá thành theo hệ số</h6>
                            <div class="d-flex justify-content-between mb-2 small border-bottom pb-1">
                                <span class="text-dark">Hệ số kinh doanh <strong class="text-success">1.10</strong>:</span>
                                <span id="priceFactor1" class="fw-bold font-monospace text-success">0 đ</span>
                            </div>
                            <div class="d-flex justify-content-between mb-2 small border-bottom pb-1">
                                <span class="text-dark">Hệ số kinh doanh <strong class="text-success">1.15</strong>:</span>
                                <span id="priceFactor2" class="fw-bold font-monospace text-success">0 đ</span>
                            </div>
                            <div class="d-flex justify-content-between mb-2 small border-bottom pb-1">
                                <span class="text-dark">Hệ số kinh doanh <strong class="text-success">1.20</strong>:</span>
                                <span id="priceFactor3" class="fw-bold font-monospace text-success">0 đ</span>
                            </div>
                            <div class="d-flex justify-content-between small">
                                <span class="text-dark">Hệ số kinh doanh <strong class="text-success">1.35</strong>:</span>
                                <span id="priceFactor4" class="fw-bold font-monospace text-success">0 đ</span>
                            </div>
                        </div>
                    </div>

                    <div id="alertArea" class="mt-3"></div>

                    <div class="card-body p-0 mt-3">
                        <div class="d-flex justify-content-between small mb-1 text-muted">
                            <span>Tổng khối lượng mẻ:</span>
                            <span id="displayTotalKg" class="fw-bold text-success">0 kg</span>
                        </div>
                        <div class="d-flex justify-content-between small text-muted">
                            <span>Tổng tỉ lệ công thức:</span>
                            <span id="totalPercent" class="fw-bold text-primary">0.00%</span>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-top no-print">
                        <input type="text" id="draftName" class="form-control rounded-pill mb-2 text-center fw-bold border-2" placeholder="Đặt tên bản nháp khảo sát...">
                        <button class="btn btn-primary w-100 rounded-pill fw-bold py-2 mb-2 shadow-sm" onclick="saveDraft()">
                            <i class="bi bi-save me-2"></i> LƯU CÔNG THỨC DỰ TOÁN
                        </button>
                        <button class="btn btn-success w-100 rounded-pill fw-bold py-2 shadow-sm" onclick="window.print()">
                            <i class="bi bi-printer me-2"></i> IN BẢN DỰ TOÁN (A4)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const rawMaterials = <?= json_encode($nguyen_lieu) ?>;

function addRow(maNl = "0", priceStored = 0, percent = 0) {
    const tbody = document.getElementById('sandboxBody');
    const currentNL = rawMaterials.find(m => m.ma_nl == maNl);
    const priceCurrent = currentNL ? parseFloat(currentNL.gia_nl) : priceStored;
    
    const diff = priceCurrent - priceStored;
    const diffClass = diff > 0 ? 'text-danger' : (diff < 0 ? 'text-success' : 'text-muted');
    const diffIcon = diff > 0 ? '↑' : (diff < 0 ? '↓' : '');

    const tr = document.createElement('tr');
    tr.className = 'sandbox-row';
    tr.innerHTML = `
        <td>
            <select class="form-select select-nl select-search" onchange="updateRowPrice(this)">
                <option value="0" data-price="0">-- Chọn nguyên liệu --</option>
                ${rawMaterials.map(m => `<option value="${m.ma_nl}" data-price="${m.gia_nl}" ${m.ma_nl == maNl ? 'selected' : ''}>${m.ma_nl} - ${m.ten_nl_sx}</option>`).join('')}
            </select>
        </td>
        <td><input type="number" class="form-control input-price text-end fw-semibold" value="${priceStored}" oninput="calculateTotal('price')"></td>
        <td><div class="fw-bold text-end ${diffClass}">${Math.round(priceCurrent).toLocaleString('vi-VN')}đ ${diffIcon}</div></td>
        <td><input type="number" step="0.0001" class="form-control input-percent text-center fw-bold text-primary" value="${percent}" oninput="calculateTotal('percent')"></td>
        <td><input type="number" step="0.1" class="form-control input-kg text-center fw-bold text-success" value="0" oninput="calculateTotal('kg')"></td>
        <td class="text-end fw-bold row-subtotal" style="color:#198754;">0đ</td>
        <td class="no-print text-center">
            <button class="btn btn-link text-danger p-0 align-middle" onclick="this.closest('tr').remove(); calculateTotal('percent');"><i class="bi bi-trash3-fill fs-5"></i></button>
        </td>
    `;
    tbody.appendChild(tr);
    
    $(tr).find('.select-search').select2({ width: '100%' });
    calculateTotal('percent');
}

function calculateTotal(trigger) {
    let mainTotalWeight = parseFloat(document.getElementById('mainTotalWeight').value) || 0;
    let grandTotalStored = 0; 
    let grandTotalCurrent = 0; 
    let totalPercent = 0;
    let totalKg = 0;

    const rows = document.querySelectorAll('#sandboxBody tr.sandbox-row');

    if (trigger === 'kg') {
        rows.forEach(row => {
            totalKg += parseFloat(row.querySelector('.input-kg').value) || 0;
        });
        mainTotalWeight = totalKg;
        document.getElementById('mainTotalWeight').value = totalKg.toFixed(2);
    }

    rows.forEach(row => {
        const inputPercent = row.querySelector('.input-percent');
        const inputKg = row.querySelector('.input-kg');
        const priceStored = parseFloat(row.querySelector('.input-price').value) || 0;
        
        let percent = parseFloat(inputPercent.value) || 0;
        let kg = parseFloat(inputKg.value) || 0;

        if (trigger === 'percent' || trigger === 'weight' || trigger === 'price') {
            if (mainTotalWeight > 0) {
                kg = (percent * mainTotalWeight) / 100;
                inputKg.value = kg.toFixed(2);
            }
        } else if (trigger === 'kg') {
            if (mainTotalWeight > 0) {
                percent = (kg / mainTotalWeight) * 100;
                inputPercent.value = percent.toFixed(4);
            }
        }

        const maNl = row.querySelector('.select-nl').value;
        const currentNL = rawMaterials.find(m => m.ma_nl == maNl);
        const priceCurrent = currentNL ? parseFloat(currentNL.gia_nl) : priceStored;

        const subStored = (priceStored * percent) / 100;
        const subCurrent = (priceCurrent * percent) / 100;

        row.querySelector('.row-subtotal').innerText = Math.round(subStored).toLocaleString('vi-VN') + " đ";
        
        grandTotalStored += subStored;
        grandTotalCurrent += subCurrent;
        totalPercent += percent;
        if (trigger !== 'kg') totalKg += kg;
    });

    document.getElementById('storedGrandTotal').innerText = Math.round(grandTotalStored).toLocaleString('vi-VN') + " đ";
    document.getElementById('currentGrandTotal').innerText = Math.round(grandTotalCurrent).toLocaleString('vi-VN') + " đ";
    document.getElementById('totalPercent').innerText = totalPercent.toFixed(2) + "%";
    document.getElementById('displayTotalKg').innerText = totalKg.toLocaleString('vi-VN') + " kg";

    const variance = grandTotalCurrent - grandTotalStored;
    const varElem = document.getElementById('varianceTotal');
    varElem.innerText = (variance > 0 ? '+' : '') + Math.round(variance).toLocaleString('vi-VN') + " đ";
    varElem.className = variance > 0 ? 'fw-bold text-danger' : (variance < 0 ? 'fw-bold text-success' : 'fw-bold text-muted');

    const alertArea = document.getElementById('alertArea');
    if (Math.abs(totalPercent - 100) > 0.01 && totalPercent > 0) {
        alertArea.innerHTML = `<div class="alert alert-warning border-0 small fw-bold mb-0 py-2 text-center rounded-3 shadow-sm text-amber-800"><i class="bi bi-exclamation-triangle-fill me-1"></i> Tỷ lệ công thức hiện tại (${totalPercent.toFixed(2)}%) chưa cân bằng 100%!</div>`;
    } else {
        alertArea.innerHTML = '';
    }

    recalculatePricingMatrix(grandTotalStored);
}

function recalculatePricingMatrix(currentCoreCost = null) {
    if (currentCoreCost === null) {
        currentCoreCost = parseFloat(document.getElementById('storedGrandTotal').innerText.replace(/\./g, '')) || 0;
    }

    const fixedCost = parseFloat(document.getElementById('fixedCostInput').value) || 0;
    const competitivePercent = parseFloat(document.getElementById('competitiveCostInput').value) || 0;
    
    const competitiveValueReal = (currentCoreCost * competitivePercent) / 100;
    const baseReleasePrice = currentCoreCost + fixedCost + competitiveValueReal;

    document.getElementById('storedGrandTotalDisplay').innerText = Math.round(baseReleasePrice).toLocaleString('vi-VN');

    document.getElementById('priceFactor1').innerText = Math.round(baseReleasePrice * 1.10).toLocaleString('vi-VN') + " đ";
    document.getElementById('priceFactor2').innerText = Math.round(baseReleasePrice * 1.15).toLocaleString('vi-VN') + " đ";
    document.getElementById('priceFactor3').innerText = Math.round(baseReleasePrice * 1.20).toLocaleString('vi-VN') + " đ";
    document.getElementById('priceFactor4').innerText = Math.round(baseReleasePrice * 1.35).toLocaleString('vi-VN') + " đ";
}

function updateRowPrice(select) {
    const price = select.options[select.selectedIndex].getAttribute('data-price');
    const row = select.closest('tr');
    row.querySelector('.input-price').value = price;
    calculateTotal('price');
}

function fetchSampleVersions(maSp) {
    const verSelect = document.getElementById('sampleVersion');
    if (!maSp) { verSelect.style.display = 'none'; return; }
    document.getElementById('sampleLoader').style.display = 'inline-block';
    
    let maSpTraCuu = maSp;
    if (maSp.indexOf('A') === 0 && maSp.length >= 12) {
        maSpTraCuu = maSp.substring(1, maSp.length - 6);
    }

    fetch(`api_get_product_versions.php?ma_sp=${maSpTraCuu}`).then(res => res.json()).then(data => {
        verSelect.innerHTML = '<option value="">Bản v...</option>';
        data.forEach(v => { verSelect.add(new Option(`v.${v.phien_ban}`, v.phien_ban)); });
        verSelect.style.display = 'block';
        document.getElementById('sampleLoader').style.display = 'none';
    });
}

function loadRealRecipe() {
    const maSp = document.getElementById('sampleProduct').value;
    const v = document.getElementById('sampleVersion').value;
    if (!maSp || !v) { alert("Vui lòng chọn Mã sản phẩm và Phiên bản!"); return; }

    let maSpTraCuu = maSp;
    if (maSp.indexOf('A') === 0 && maSp.length >= 12) {
        maSpTraCuu = maSp.substring(1, maSp.length - 6);
    }

    fetch(`?action=get_factory_costs&ma_sp=${maSpTraCuu}`)
    .then(res => res.json())
    .then(costData => {
        document.getElementById('fixedCostInput').value = costData.chi_phi_co_dinh || 0;
        document.getElementById('competitiveCostInput').value = costData.chi_phi_canh_tranh || 0;
        
        return fetch(`api_get_recipe_details.php?ma_sp=${maSpTraCuu}&v=${v}`);
    })
    .then(res => res.json())
    .then(data => {
        document.getElementById('sandboxBody').innerHTML = ''; 
        data.forEach(item => { addRow(item.ma_nl, item.gia_hien_tai, item.ti_le_phan_tram); });
        
        calculateTotal('percent');
    })
    .catch(err => {
        alert("Lỗi liên thông đồng bộ dữ liệu cấu thành giá: " + err);
    });
}

// Giữ bộ lọc mảng sạch khi push dữ liệu nháp
function saveDraft() {
    const name = document.getElementById('draftName').value.trim();
    if (!name) { alert("Vui lòng nhập tên bản nháp khảo sát!"); return; }
    const items = [];
    document.querySelectorAll('#sandboxBody tr.sandbox-row').forEach(row => {
        const selectNl = row.querySelector('.select-nl');
        if(selectNl.value !== "0") {
            items.push({
                ma_nl: selectNl.value,
                gia: row.querySelector('.input-price').value,
                ti_le: row.querySelector('.input-percent').value
            });
        }
    });
    fetch('api_save_sandbox.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            ten_ban_nhap: name,
            items: items,
            gia_du_toan: parseFloat(document.getElementById('currentGrandTotal').innerText.replace(/\./g, ''))
        })
    }).then(res => res.json()).then(data => { if(data.success) location.reload(); });
}

function loadDraft(element) {
    if (!confirm("Hệ thống tiến hành đè dữ liệu bản nháp khảo sát này lên bảng tính hiện hành?")) return;
    try {
        const rawJson = element.getAttribute('data-json');
        const data = JSON.parse(rawJson);
        document.getElementById('sandboxBody').innerHTML = ''; 
        data.forEach(item => { addRow(item.ma_nl, item.gia, item.ti_le); });
        calculateTotal('percent');
    } catch (e) {
        alert("Lỗi cấu trúc dữ liệu bản nháp: " + e.message);
    }
}

$(document).ready(function() {
    for(let i=0; i<3; i++) { addRow(); }
});
</script>
</body>
</html>