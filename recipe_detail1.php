<?php 
require 'config.php'; 
require 'ProductController.php';
$controller = new ProductController($pdo);

$ma_sp = $_GET['ma_sp'] ?? '';

// 1. Lấy danh sách các phiên bản
$stmt_versions = $pdo->prepare("SELECT phien_ban, ngay_tao_ct, 
                                MAX(do_nhot_muc_tieu) as visco,
                                MAX(ph_yeu_cau) as ph_muc_tieu,
                                MAX(ten_phien_ban) as ten_v 
                                FROM cong_thuc_san_pham WHERE ma_sp = ? 
                                GROUP BY phien_ban ORDER BY phien_ban DESC");
$stmt_versions->execute([$ma_sp]);
$all_versions = $stmt_versions->fetchAll();

// 2. XÁC ĐỊNH PHIÊN BẢN HIỂN THỊ
$version = $_GET['v'] ?? ($all_versions[0]['phien_ban'] ?? null);

if ($version) {
    // Tối ưu Query để lấy giá chính xác hơn
    $sql_v = "SELECT ct.*, nl.ten_nl_sx, nl.don_vi_tinh,
              (SELECT g.gia_nl FROM gia_nguyen_lieu g 
               WHERE g.ma_nl = ct.ma_nl AND g.ngay_ap_dung <= CURDATE() 
               ORDER BY g.ngay_ap_dung DESC, g.id DESC LIMIT 1) as gia_hien_tai
              FROM cong_thuc_san_pham ct
              JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl
              WHERE ct.ma_sp = ? AND ct.phien_ban = ?
              ORDER BY ct.id ASC"; 
    $stmt_v = $pdo->prepare($sql_v);
    $stmt_v->execute([$ma_sp, $version]);
    $current_recipe = $stmt_v->fetchAll();
} else {
    $current_recipe = [];
}

// 3. Lấy danh sách nguyên liệu
$nl_list = $pdo->query("
    SELECT n.ma_nl, n.ten_nl_sx, 
            (SELECT g.gia_nl FROM gia_nguyen_lieu g 
             WHERE g.ma_nl = n.ma_nl AND g.ngay_ap_dung <= CURDATE() 
             ORDER BY g.ngay_ap_dung DESC, g.id DESC LIMIT 1) as gia_nl
    FROM nguyen_lieu n
    ORDER BY n.ma_nl ASC
")->fetchAll();

// 4. Lấy danh sách sản phẩm khác để làm Bán thành phẩm
$product_list = $pdo->prepare("SELECT ma_sp, ten_sp FROM danh_muc_san_pham_moi WHERE ma_sp != ? ORDER BY ma_sp ASC");
$product_list->execute([$ma_sp]);
$all_products = $product_list->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Chi tiết công thức - <?= htmlspecialchars($ma_sp) ?></title>
    <?php include 'head_assets.php'; ?>
    
    <style>
        .card { border: none; border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .version-badge { font-size: 0.8rem; vertical-align: middle; }
        .nav-pills-custom .nav-link { color: #666; font-weight: bold; border-radius: 10px; padding: 8px 20px; }
        .nav-pills-custom .nav-link.active { background-color: #0d6efd; color: white; box-shadow: 0 4px 10px rgba(13,110,253,0.3); }
        .table-recipe th { background-color: #f8f9fa; color: #555; font-size: 11px; letter-spacing: 0.5px; }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Sản phẩm</a></li>
                <li class="breadcrumb-item active fw-bold"><?= htmlspecialchars($ma_sp) ?></li>
            </ol>
        </nav>
        <div class="btn-group shadow-sm rounded-pill overflow-hidden">
            <button class="btn btn-white border-end px-3 py-2" data-bs-toggle="offcanvas" data-bs-target="#offcanvasHistory">
                <i class="bi bi-clock-history me-1"></i> Lịch sử (<?= count($all_versions) ?>)
            </button>
            <a href="export_excel.php?ma_sp=<?= urlencode($ma_sp) ?>" class="btn btn-white px-3 py-2">
                <i class="bi bi-file-earmark-excel me-1 text-success"></i> Xuất Excel
            </a>
        </div>
    </div>

    <div class="card shadow border-0 overflow-hidden">
        <div class="card-header bg-dark text-white py-3 border-0 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-uppercase small ls-1"><i class="bi bi-calculator me-2"></i>Chi tiết công thức pha chế</h6>
            <?php if($version): ?><span class="badge bg-primary">PHIÊN BẢN v.<?= $version ?></span><?php endif; ?>
        </div>
        <div class="card-body p-4">
            <form id="recipeForm" action="save_recipe.php" method="POST">
                <input type="hidden" name="ma_sp" value="<?= htmlspecialchars($ma_sp) ?>">

                <div class="row g-3 mb-4 p-3 bg-light rounded-4 border">
                    <div class="col-md-3">
                        <label class="form-label fw-bold small text-muted">ĐỘ NHỚT TIÊU CHUẨN</label>
                        <input type="text" name="do_nhot" class="form-control border-2" value="<?= htmlspecialchars($current_recipe[0]['do_nhot_muc_tieu'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold small text-muted">HÀM LƯỢNG RẮN (%)</label>
                        <input type="text" name="ham_luong_ran" class="form-control border-2" value="<?= htmlspecialchars($current_recipe[0]['ham_luong_ran_muc_tieu'] ?? '') ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-bold small text-muted">ĐỘ PH</label>
                        <input type="text" name="ph_yeu_cau" class="form-control border-2 fw-bold text-primary" value="<?= htmlspecialchars($current_recipe[0]['ph_yeu_cau'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold small text-muted">MÔ TẢ PHIÊN BẢN NÀY</label>
                        <input type="text" name="ten_phien_ban" class="form-control border-primary border-2" value="<?= htmlspecialchars($current_recipe[0]['ten_phien_ban'] ?? '') ?>" placeholder="VD: Thay đổi nhựa tăng độ bám dính...">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold text-uppercase small text-muted mb-0">Chi tiết thành phần</h6>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="modeFixedWeight" onchange="toggleWeightColumn()">
                        <label class="form-check-label small fw-bold" for="modeFixedWeight">CHẾ ĐỘ KEO PHẢN ỨNG (NHẬP KG)</label>
                    </div>
                </div>

                <table class="table table-bordered align-middle table-recipe" id="recipeTable">
                    <thead class="text-center text-uppercase fw-bold bg-light small">
                        <tr>
                            <th width="40%">Nguyên Liệu / BTP</th>
                            <th width="15%">Tỉ lệ (%)</th>
                            <th width="15%" class="col-kg" style="display: none;">Khối lượng (kg)</th> 
                            <th width="30%">Ghi chú</th>
                            <th width="10%">Xóa</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (empty($current_recipe)): ?>
                            <tr>
                                <td>
                                    <select class="form-select select-nl select2-enable" name="ma_nl[]" onchange="checkNewMaterial(this)">
                                        <option value="">-- Chọn NL --</option>
                                        <?php foreach($nl_list as $nl): ?>
                                            <option value="<?= $nl['ma_nl'] ?>" data-price="<?= $nl['gia_nl'] ?>"><?= $nl['ma_nl'] ?> - <?= $nl['ten_nl_sx'] ?></option>
                                        <?php endforeach; ?>
                                        <option value="ADD_NEW" class="fw-bold text-primary">+ THÊM MỚI...</option>
                                    </select>
                                </td>
                                <td>
                                    <input type="number" step="0.0001" name="ti_le[]" 
                                        class="form-control text-center row-percent fw-bold" 
                                        value="<?= number_format($item['ti_le_phan_tram'], 4, '.', '') ?>" 
                                        oninput="calculateTotalPercent()">
                                </td>
                                <td class="col-kg" style="display: none;">
                                    <input type="number" step="0.0001" name="khoi_luong_kg[]" 
                                        class="form-control text-center row-weight border-primary" 
                                        value="<?= number_format($item['khoi_luong_kg'], 4, '.', '') ?>" 
                                        oninput="syncFromWeight(this)">
                                </td>
                                <td><input type="text" name="ghi_chu_nl[]" class="form-control" placeholder="..."></td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-outline-danger btn-sm border-0" onclick="removeRow(this)"><i class="bi bi-trash"></i></button>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($current_recipe as $item): ?>
                            <tr>
                                <td>
                                    <select class="form-select select-nl select2-enable" name="ma_nl[]" onchange="checkNewMaterial(this)">
                                        <?php foreach($nl_list as $nl): ?>
                                            <option value="<?= $nl['ma_nl'] ?>" data-price="<?= $nl['gia_nl'] ?>" <?= ($nl['ma_nl'] == $item['ma_nl']) ? 'selected' : '' ?>>
                                                <?= $nl['ma_nl'] ?> - <?= $nl['ten_nl_sx'] ?>
                                            </option>
                                        <?php endforeach; ?>
                                        <option value="ADD_NEW" class="fw-bold text-primary">+ THÊM MỚI...</option>
                                    </select>
                                </td>
                                <td>
                                    <input type="number" step="0.0001" name="ti_le[]" 
                                        class="form-control text-center row-percent fw-bold border-2" 
                                        oninput="syncFromPercent(this)" 
                                        value="<?= number_format($item['ti_le_phan_tram'], 4, '.', '') ?>">
                                </td>
                                <td class="col-kg" style="display: none;">
                                    <input type="number" step="0.0001" name="khoi_luong_kg[]" 
                                        class="form-control text-center row-weight border-primary" 
                                        oninput="syncFromWeight(this)" 
                                        value="<?= number_format($item['khoi_luong_kg'], 4, '.', '') ?>">
                                </td>
                                <td><input type="text" name="ghi_chu_nl[]" class="form-control" value="<?= htmlspecialchars($item['ghi_chu_nl'] ?? '') ?>"></td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-outline-danger btn-sm border-0" onclick="removeRow(this)"><i class="bi bi-trash"></i></button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>

                <div class="d-flex justify-content-between align-items-center mt-3">
                    <button type="button" class="btn btn-light border rounded-pill px-4 btn-sm fw-bold" onclick="addRow()">
                        <i class="bi bi-plus-circle me-1 text-primary"></i> THÊM DÒNG
                    </button>
                    <div class="d-flex gap-3 align-items-center">
                        <span id="percentBadge" class="badge bg-danger fs-6 rounded-pill px-4 py-2 shadow-sm">Tổng: 0%</span>
                        <span id="weightBadge" class="badge bg-dark fs-6 rounded-pill px-4 py-2 shadow-sm">Tổng mẻ: 0.00 kg</span>
                    </div>
                </div>

                <div class="mt-5 border-top pt-4 d-flex justify-content-between align-items-center">
                    <div class="text-start">
                        <p class="text-muted small mb-0">💡 <b>Lưu phiên bản mới:</b> Tạo số v. tiếp theo (Dùng khi đổi công thức thực tế).</p>
                        <p class="text-muted small">💡 <b>Cập nhật hiện tại:</b> Ghi đè dữ liệu vào bản v.<?= $version ?> (Dùng khi nhập sai số).</p>
                    </div>
                    <div class="btn-group shadow-lg rounded-pill overflow-hidden">
                        <button type="button" onclick="submitRecipe('update')" class="btn btn-outline-primary px-4 py-3 fw-bold">
                            <i class="bi bi-pencil-fill me-2"></i>CẬP NHẬT BẢN v.<?= $version ?>
                        </button>
                        
                        <button type="button" id="saveBtn" onclick="submitRecipe('new')" class="btn btn-primary px-5 py-3 fw-bold" disabled>
                            <i class="bi bi-plus-circle-fill me-2"></i>LƯU PHIÊN BẢN MỚI
                        </button>
                    </div>
                </div>

                <input type="hidden" name="save_mode" id="save_mode" value="new">
                <input type="hidden" name="current_version" value="<?= $version ?>">
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="modalQuickAddNL" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-primary text-white border-0">
                <h6 class="modal-title fw-bold text-uppercase small">Thêm nhanh vào danh mục</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <ul class="nav nav-pills nav-pills-custom mb-4 bg-light p-1 rounded-3" role="tablist">
                    <li class="nav-item flex-fill text-center">
                        <button class="nav-link active w-100" data-bs-toggle="pill" data-bs-target="#tabRaw" type="button">NGUYÊN LIỆU THÔ</button>
                    </li>
                    <li class="nav-item flex-fill text-center">
                        <button class="nav-link w-100" data-bs-toggle="pill" data-bs-target="#tabSemi" type="button">BÁN THÀNH PHẨM</button>
                    </li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade show active" id="tabRaw">
                        <div class="row g-3">
                            <div class="col-6"><label class="small fw-bold">Mã NL</label><input type="text" id="q_ma_nl" class="form-control" placeholder="VD: NL001"></div>
                            <div class="col-6"><label class="small fw-bold">Mã nhóm</label><input type="text" id="q_ma_nhom" class="form-control" placeholder="VD: NHUA"></div>
                            <div class="col-12"><label class="small fw-bold">Tên Nguyên Liệu</label><input type="text" id="q_ten_nl" class="form-control"></div>
                            <div class="col-12"><label class="small fw-bold">Tên Nguyên Liệu (dùng cho SX)</label><input type="text" id="q_ten_nl_sx" class="form-control"></div>
                            <div class="col-6"><label class="small fw-bold">ĐVT</label><input type="text" id="q_dvt" class="form-control" value="kg"></div>
                            <div class="col-6"><label class="small fw-bold text-danger">Giá hiện tại</label><input type="number" id="q_gia_nl" class="form-control border-danger fw-bold"></div>
                            <button type="button" class="btn btn-primary w-100 rounded-pill py-2 mt-4 fw-bold" onclick="submitQuickAdd('raw')">XÁC NHẬN LƯU</button>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="tabSemi">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="small fw-bold text-primary">1. CHỌN SẢN PHẨM GỐC</label>
                                <select id="q_ma_sp_origin" class="form-select border-primary" onchange="fetchVersions(this.value)">
                                    <option value="">-- Chọn sản phẩm làm nguyên liệu --</option>
                                    <?php foreach($all_products as $p): ?>
                                        <option value="<?= $p['ma_sp'] ?>" data-name="<?= htmlspecialchars($p['ten_sp']) ?>">
                                            <?= $p['ma_sp'] ?> - <?= htmlspecialchars($p['ten_sp']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div id="semiDetailsForm" style="display:none;">
                                <div class="row g-3 mt-1 p-3 bg-light rounded-3 border">
                                    <div class="col-12">
                                        <label class="small fw-bold text-danger">2. CHỌN PHIÊN BẢN CÔNG THỨC</label>
                                        <select id="q_phien_ban_origin" class="form-select border-danger fw-bold" onchange="suggestSemiInfo()"></select>
                                    </div>
                                    
                                    <hr class="my-3">
                                    <label class="small fw-bold text-muted">THÔNG TIN NGUYÊN LIỆU MỚI SẼ TẠO:</label>

                                    <div class="col-6">
                                        <label class="small fw-bold">Mã NL mới</label>
                                        <input type="text" id="s_ma_nl" class="form-control form-control-sm" placeholder="Mã tự động">
                                    </div>
                                    <div class="col-6">
                                        <label class="small fw-bold">Mã nhóm</label>
                                        <input type="text" id="s_ma_nhom" class="form-control form-control-sm" value="BAN_THANH_PHAM">
                                    </div>
                                    <div class="col-12">
                                        <label class="small fw-bold">Tên Nguyên Liệu</label>
                                        <input type="text" id="s_ten_nl" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-12">
                                        <label class="small fw-bold">Tên NL Sản xuất</label>
                                        <input type="text" id="s_ten_nl_sx" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-12">
                                        <label class="small fw-bold">Ghi chú mã nhóm</label>
                                        <input type="text" id="s_ghi_chu_nhom" class="form-control form-control-sm" placeholder="VD: Keo nền tự nấu">
                                    </div>
                                    <div class="col-12">
                                        <label class="small fw-bold">Mô tả chi tiết</label>
                                        <textarea id="s_mo_ta" class="form-control form-control-sm" rows="2"></textarea>
                                    </div>
                                    <div class="col-12 mt-3">
                                        <button type="button" class="btn btn-success w-100 rounded-pill fw-bold" onclick="submitQuickAdd('semi')">XÁC NHẬN TẠO BTP</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="offcanvas offcanvas-end shadow-lg" tabindex="-1" id="offcanvasHistory" style="width: 400px;">
    <div class="offcanvas-header bg-light border-bottom">
        <h5 class="offcanvas-title fw-bold text-primary"><i class="bi bi-clock-history me-2"></i>LỊCH SỬ PHIÊN BẢN</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body p-0">
        <div class="list-group list-group-flush">
            <?php foreach($all_versions as $v): ?>
                <a href="?ma_sp=<?= urlencode($ma_sp) ?>&v=<?= $v['phien_ban'] ?>" 
                   class="list-group-item list-group-item-action py-3 <?= ($v['phien_ban'] == $version) ? 'bg-primary-subtle border-start border-4 border-primary' : '' ?>">
                    <div class="d-flex justify-content-between">
                        <span class="fw-bold">v.<?= $v['phien_ban'] ?></span>
                        <small class="text-muted"><?= date('d/m/Y H:i', strtotime($v['ngay_tao_ct'])) ?></small>
                    </div>
                    <div class="small text-dark mt-1"><?= htmlspecialchars($v['ten_v'] ?: 'Phiên bản không tên') ?></div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>


function calculateTotalPercent() {
    updateAllBadges(); // Chỉ đơn giản là gọi hàm mới
}


let currentSelectElement = null;

document.addEventListener('DOMContentLoaded', calculateTotalPercent);

function checkNewMaterial(selectObj) {
    if (selectObj.value === "ADD_NEW") {
        currentSelectElement = selectObj;
        const modal = new bootstrap.Modal(document.getElementById('modalQuickAddNL'));
        modal.show();
        selectObj.value = "";
    } else {
        calculateTotalPercent();
    }
}

function fetchVersions(maSp) {
    if(!maSp) {
        document.getElementById('semiDetailsForm').style.display = 'none';
        return;
    }
    fetch('api_get_product_versions.php?ma_sp=' + maSp)
    .then(res => res.json())
    .then(data => {
        const sel = document.getElementById('q_phien_ban_origin');
        sel.innerHTML = '<option value="">-- Chọn phiên bản --</option>';
        data.forEach(v => {
            const opt = new Option(`v.${v.phien_ban} - ${v.ten_phien_ban || 'Không tên'}`, v.phien_ban);
            sel.add(opt);
        });
        document.getElementById('semiDetailsForm').style.display = 'block';
    });
}

function toggleWeightColumn() {
    const isChecked = document.getElementById('modeFixedWeight').checked;
    const kgCols = document.querySelectorAll('.col-kg');
    kgCols.forEach(col => col.style.display = isChecked ? 'table-cell' : 'none');

    if (!isChecked) {
        document.querySelectorAll('.row-weight').forEach(input => input.value = 0);
    }
    updateAllBadges(); // Cập nhật lại trạng thái nút Lưu
}

function addRow() {
    const tableBody = document.querySelector('#recipeTable tbody');
    const firstRow = tableBody.querySelector('tr');
    
    // Nếu dùng Select2 thì phải hủy trước khi clone
    if (window.jQuery && $('.select2-enable').data('select2')) {
        $('.select2-enable').select2('destroy');
    }

    const newRow = firstRow.cloneNode(true);
    
    // Reset giá trị
    newRow.querySelector('select').value = "";
    newRow.querySelectorAll('input').forEach(input => input.value = "");

    tableBody.appendChild(newRow);
    
    // Khởi tạo lại Select2
    if (typeof initSelect2 === "function") initSelect2();
}

function removeRow(btn) {
    if(document.querySelectorAll('#recipeTable tbody tr').length > 1) {
        btn.closest('tr').remove();
        calculateTotalPercent();
    }
}

function suggestSemiInfo() {
    const spSel = document.getElementById('q_ma_sp_origin');
    const vSel = document.getElementById('q_phien_ban_origin');
    
    if(!vSel.value) return;

    const maSp = spSel.value;
    const tenSp = spSel.options[spSel.selectedIndex].dataset.name;
    const ver = vSel.value;

    // Gợi ý thông tin
    document.getElementById('s_ma_nl').value = `WIP-${maSp}-V${ver}`;
    document.getElementById('s_ten_nl').value = `${tenSp} (Phiên bản ${ver})`;
    document.getElementById('s_ten_nl_sx').value = `${tenSp} (v.${ver})`;
    document.getElementById('s_mo_ta').value = `Bán thành phẩm liên kết từ sản phẩm ${maSp} phiên bản ${ver}`;
}

function submitRecipe(mode) {
    document.getElementById('save_mode').value = mode;
    
    if (mode === 'update') {
        if (!confirm("Bạn có chắc chắn muốn GHI ĐÈ dữ liệu vào phiên bản hiện tại không? Hành động này không thể hoàn tác.")) {
            return;
        }
    }
    
    document.getElementById('recipeForm').submit();
}

// Hàm tính tổng dùng chung
function getSum(selector) {
    let sum = 0;
    document.querySelectorAll(selector).forEach(input => {
        sum += parseFloat(input.value) || 0;
    });
    return sum;
}

// 1. Khi nhập % (Dùng cho HÀNG THƯỜNG)
function syncFromPercent(el) {
    // Chỉ đơn giản là cập nhật lại các Badge tổng ở dưới để kiểm tra đủ 100% chưa
    // Không tự tính ra KG nữa để tránh rác dữ liệu
    updateAllBadges();
}

// 2. Khi nhập KG (Dùng cho HÀNG PHẢN ỨNG)
function syncFromWeight(el) {
    const rows = document.querySelectorAll('#recipeTable tbody tr');
    let totalWeight = 0;

    // Tính tổng KG hiện tại của tất cả các dòng
    rows.forEach(r => {
        const wIn = r.querySelector('.row-weight');
        totalWeight += parseFloat(wIn.value) || 0;
    });

    // Nếu có nhập KG, tính ngược lại % cho từng dòng
    if (totalWeight > 0) {
        rows.forEach(r => {
            const wIn = r.querySelector('.row-weight');
            const pIn = r.querySelector('.row-percent');
            if (wIn && pIn) {
                const valW = parseFloat(wIn.value) || 0;
                pIn.value = ((valW / totalWeight) * 100).toFixed(4);
            }
        });
    }
    updateAllBadges();
}

// 3. Cập nhật Badge hiển thị
function updateAllBadges() {
    let totalP = 0;
    let totalW = 0;
    
    // 1. Tính tổng thực tế từ các ô nhập liệu
    document.querySelectorAll('.row-percent').forEach(i => totalP += parseFloat(i.value) || 0);
    document.querySelectorAll('.row-weight').forEach(i => totalW += parseFloat(i.value) || 0);

    const pBadge = document.getElementById('percentBadge');
    const wBadge = document.getElementById('weightBadge');
    const saveBtn = document.getElementById('saveBtn');

    // 2. Định nghĩa sai số cho phép (0.01)
    const tolerance = 0.01;
    const isPercentOk = Math.abs(totalP - 100) <= tolerance;

    // 3. Logic kiểm tra điều kiện lưu
    if (isPercentOk) {
        // TRƯỜNG HỢP 1: Đủ 100% (Hàng thường hoặc Hàng phản ứng đã tính toán xong)
        pBadge.innerText = `Tổng tỉ lệ: ${totalP.toFixed(4)}%`; // Hiển thị 2 số lẻ cho gọn
        pBadge.className = "badge bg-success fs-6 rounded-pill px-4 py-2 shadow-sm";
        saveBtn.disabled = false;
    } 
    else if (totalW > 0) {
        // TRƯỜNG HỢP 2: Chưa đủ 100% % nhưng có nhập KG (Ưu tiên hàng phản ứng)
        // Lúc này nút lưu vẫn mở vì hệ thống hiểu Vũ đang nhập theo khối lượng tuyệt đối
        pBadge.innerText = `Tổng tỉ lệ: ${totalP.toFixed(4)}%`;
        pBadge.className = "badge bg-info fs-6 rounded-pill px-4 py-2 shadow-sm";
        saveBtn.disabled = false;
    } 
    else {
        // TRƯỜNG HỢP 3: Sai tỉ lệ và không có khối lượng (Lỗi)
        pBadge.innerText = `Tổng tỉ lệ: ${totalP.toFixed(4)}% (Chưa đạt)`;
        pBadge.className = "badge bg-danger fs-6 rounded-pill px-4 py-2 shadow-sm";
        saveBtn.disabled = true;
    }
    
    // 4. Cập nhật nhãn hiển thị tổng khối lượng
    if(wBadge) {
        wBadge.innerText = `Tổng mẻ cố định: ${totalW.toFixed(4)} kg`;
    }
}

function submitQuickAdd(type) {
    let data = {};
    
    if (type === 'raw') {
        // Lấy dữ liệu từ các ô nhập liệu của Tab NGUYÊN LIỆU THÔ
        data = {
            type: 'RAW',
            ma_nl: document.getElementById('q_ma_nl').value.trim(),
            ma_nhom: document.getElementById('q_ma_nhom').value.trim(),
            ten_nl: document.getElementById('q_ten_nl').value.trim(),
            ten_nl_sx: document.getElementById('q_ten_nl_sx').value.trim(),
            don_vi: document.getElementById('q_dvt').value || 'kg',
            gia_nl: document.getElementById('q_gia_nl').value || 0,
            ghi_chu_nhom: "", // NL thô có thể để trống hoặc thêm ô nhập nếu cần
            mo_ta: ""
        };
    } else {
        // Lấy dữ liệu từ các ô nhập liệu của Tab BÁN THÀNH PHẨM (Mới)
        const spSel = document.getElementById('q_ma_sp_origin');
        const vSel = document.getElementById('q_phien_ban_origin');

        if (!spSel.value || !vSel.value) { 
            alert("Vui lòng chọn Sản phẩm gốc và Phiên bản trước!"); 
            return; 
        }

        data = {
            type: 'SEMI',
            ma_nl: document.getElementById('s_ma_nl').value.trim(),
            ma_nhom: document.getElementById('s_ma_nhom').value.trim(),
            ten_nl: document.getElementById('s_ten_nl').value.trim(),
            ten_nl_sx: document.getElementById('s_ten_nl_sx').value.trim(),
            ghi_chu_nhom: document.getElementById('s_ghi_chu_nhom').value.trim(),
            mo_ta: document.getElementById('s_mo_ta').value.trim(),
            ma_sp_lien_ket: spSel.value,
            phien_ban_lien_ket: vSel.value,
            don_vi: 'kg',
            gia_nl: 0 // Giá sẽ được backend tự tính toán dựa trên phiên bản liên kết
        };
    }

    // Kiểm tra các trường bắt buộc
    if (!data.ma_nl || !data.ten_nl) { 
        alert("Vui lòng không để trống Mã và Tên nguyên liệu!"); 
        return; 
    }

    // Gửi dữ liệu về API
    fetch('api_quick_add_nl.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    })
    .then(res => res.json())
    .then(result => {
        if (result.success) {
            // 1. Cập nhật tất cả các Dropdown nguyên liệu hiện có trên bảng mà không load lại trang
            const allSelects = document.querySelectorAll('.select-nl');
            allSelects.forEach(select => {
                // Tạo Option mới
                const newOpt = new Option(`${data.ma_nl} - ${data.ten_nl}`, data.ma_nl);
                // Gán giá (nếu API trả về giá đã tính toán, dùng result.gia_ap_dung)
                newOpt.dataset.price = result.gia_ap_dung || data.gia_nl;
                
                // Chèn Option mới vào trước dòng cuối cùng (dòng "Thêm mới...")
                select.insertBefore(newOpt, select.lastElementChild);
            });

            // 2. Tự động chọn mã vừa tạo cho ô hiện tại
            if (currentSelectElement) {
                currentSelectElement.value = data.ma_nl;
                // Trigger event change nếu có dùng Select2
                if (window.jQuery && $(currentSelectElement).data('select2')) {
                    $(currentSelectElement).trigger('change');
                }
            }

            // 3. Đóng Modal
            const modalEl = document.getElementById('modalQuickAddNL');
            const modalInstance = bootstrap.Modal.getInstance(modalEl);
            modalInstance.hide();

            // 4. Xóa trắng form trong modal để sẵn sàng cho lần sau
            modalEl.querySelectorAll('input, textarea').forEach(i => i.value = "");
            document.getElementById('semiDetailsForm').style.display = 'none';

            // 5. Cập nhật lại tổng tỉ lệ % trên bảng chính
            calculateTotalPercent();
            
            console.log("AMIBOND: Đã tạo và áp dụng nguyên liệu mới thành công.");
        } else {
            alert("Lỗi từ hệ thống: " + result.message);
        }
    })
    .catch(err => {
        console.error(err);
        alert("Lỗi kết nối server AMIBOND!");
    });
}


// Gọi lần đầu khi trang load
$(document).ready(function() {
    initSelect2();
    updateAllBadges();
});


</script>

<?php include 'modal_add_product.php'; ?>
</body>
</html>