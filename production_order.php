<?php 
require 'config.php'; 
// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Lấy thông tin người dùng từ Session
$user_fullname =$_SESSION['fullname'] ?? 'Quản trị viên';
$user_role =$_SESSION['role'] ?? '';

require 'ProductController.php';

$controller = new ProductController($pdo);

// CẬP NHẬT SQL: Lấy đầy đủ các trường bao gồm cả ung_dung từ bảng danh_muc_san_pham_moi
$sql = "SELECT d.ma_sp, d.ma_thuong_mai, d.hang_san_ban, d.ten_sp, d.ghi_chu, d.ung_dung, 
               COUNT(c.ma_nl) as so_loai_nl, MAX(c.phien_ban) as phien_ban_moi_nhat
        FROM danh_muc_san_pham_moi d
        LEFT JOIN cong_thuc_san_pham c ON d.ma_sp = c.ma_sp
        GROUP BY d.ma_sp, d.ten_sp, d.ghi_chu, d.ung_dung, d.ma_thuong_mai, d.hang_san_ban
        ORDER BY d.ma_sp ASC";
$products = $pdo->query($sql)->fetchAll();

// 2. DỮ LIỆU NHẬT KÝ SẢN XUẤT: Lấy 8 lô hàng gần nhất
$sql_recent = "SELECT * FROM lenh_san_xuat_log ORDER BY ngay_tao DESC LIMIT 8";
$recent_batches = $pdo->query($sql_recent)->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AMIBOND ERP - Hệ Thống Điều Hành</title>
    <?php include 'head_assets.php'; ?>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        .dropdown-menu { z-index: 9999 !important; }
        .card-custom { position: relative; overflow: visible !important; border: none; border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); transition: 0.3s; }
        .card-custom:hover { transform: translateY(-5px); box-shadow: 0 8px 20px rgba(0,0,0,0.1); }
        .card-custom:focus-within { z-index: 10; }
        .select2-container--default .select2-selection--single { height: 38px; border: 2px solid #dee2e6; border-radius: 8px; }
        .search-box { background: #fff; border-radius: 10px; border: 1px solid #ddd; padding: 5px 15px; }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-bold mb-0">Lệnh Sản Xuất</h4>
        <div class="search-box d-flex align-items-center">
            <form action="production_history.php" method="GET" class="d-flex">
                <input type="text" name="ma_lo" class="form-control border-0 bg-transparent" placeholder="Tìm mã lô (Batch)...">
                <button type="submit" class="btn btn-link text-muted"><i class="bi bi-search"></i></button>
            </form>
        </div>
    </div>

    <div class="card card-custom border-0 mb-5 shadow-sm overflow-hidden border-start border-5 border-primary">
        <div class="card-header bg-white py-3 border-0">
            <h6 class="mb-0 fw-bold text-primary text-uppercase"><i class="bi bi-lightning-charge-fill me-2"></i>Lập Lệnh Sản Xuất Nhanh</h6>
        </div>
        <div class="card-body p-4 bg-white border-top">
            <div class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small fw-bold text-muted text-uppercase">Tìm mã sản phẩm</label>
                    <select id="quick_select_ma_sp" class="form-select select2-enable" onchange="loadQuickVersions(this.value)">
                        <option value="">-- Chọn mã hàng --</option>
                        <?php foreach($products as$p): ?>
                            <?php if($p['so_loai_nl'] > 0): ?>
                                <option value="<?= $p['ma_sp'] ?>"><?= $p['ma_sp'] ?> - <?= $p['ten_sp'] ?> (<?=$p['ghi_chu'] ?>)</option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold text-muted text-uppercase">Phiên bản công thức</label>
                    <select id="quick_select_version" class="form-select border-2" disabled>
                        <option value="">-- Bản --</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted text-uppercase">Khối lượng mẻ (kg)</label>
                    <input type="number" id="quick_weight" class="form-control border-2 fw-bold text-primary" placeholder="VD: 1000" required oninput="calculatePreview()">
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-primary w-100 fw-bold py-2 rounded-pill shadow" onclick="submitQuickOrder()">
                        <i class="bi bi-printer me-2"></i>TẠO LỆNH
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold text-muted text-uppercase mb-0">Danh Mục & Công Thức</h6>
                <span class="badge bg-primary rounded-pill"><?= count($products) ?> Mã hàng</span>
            </div>
            
            <div class="row row-cols-1 row-cols-md-2 g-3">
                <?php foreach ($products as$product): ?>
                <div class="col">
                    <div class="card card-custom h-100 p-3 border-start border-4 border-primary">
                        <div class="d-flex justify-content-between">
                            <h5 class="fw-bold text-dark mb-1"><?= htmlspecialchars($product['ma_sp']); ?></h5>
                            <div class="dropdown">
                                <button class="btn btn-link text-muted p-0" data-bs-toggle="dropdown"><i class="bi bi-three-dots"></i></button>
                                <ul class="dropdown-menu shadow border-0">
                                    <li>
                                        <a class="dropdown-item" href="javascript:void(0)" 
                                        onclick='openEditProductModal(<?= json_encode($product, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                            <i class="bi bi-pencil-square me-2 text-primary"></i>Chỉnh sửa thông tin
                                        </a>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="recipe_detail.php?ma_sp=<?= urlencode($product['ma_sp']); ?>"><i class="bi bi-gear me-2"></i>Chỉnh sửa công thức</a></li>
                                    <li><a class="dropdown-item" href="get_quote.php?ma_sp=<?= urlencode($product['ma_sp']); ?>"><i class="bi bi-cash me-2"></i>Xem giá báo khách</a></li>
                                </ul>
                            </div>
                        </div>
                        <p class="text-muted small mb-3 text-truncate"><?= htmlspecialchars($product['ten_sp']); ?></p>
                        
                        <div class="mt-auto">
                            <?php if ($product['so_loai_nl'] > 0): ?>
                                <button class="btn btn-outline-primary w-100 fw-bold btn-sm rounded-pill" 
                                        onclick="openOrderModal('<?= $product['ma_sp'] ?>', '<?= htmlspecialchars($product['ten_sp']) ?>')">
                                    <i class="bi bi-printer me-2"></i>IN LỆNH NHANH
                                </button>
                            <?php else: ?>
                                <a href="recipe_detail.php?ma_sp=<?= urlencode($product['ma_sp']); ?>" class="btn btn-warning w-100 fw-bold btn-sm rounded-pill text-white">
                                    <i class="bi bi-plus-lg me-2"></i>THIẾT LẬP CÔNG THỨC
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="col-lg-4">
            <h6 class="fw-bold text-muted text-uppercase mb-3">Lịch Sử In Gần Đây</h6>
            <div class="card card-custom p-0 overflow-hidden">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 table-recent text-center">
                        <thead class="table-light">
                            <tr>
                                <th>Mã Lô</th>
                                <th>Trạng Thái</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($recent_batches as$batch): ?>
                            <tr>
                                <td class="fw-bold small text-primary"><?= htmlspecialchars($batch['ma_lo']) ?></td>
                                <td>
                                    <?= ($batch['trang_thai'] == 'CHO_NAU') ? '<span class="text-success"><i class="bi bi-check-circle-fill"></i></span>' : '<span class="text-warning"><i class="bi bi-hourglass-split"></i></span>' ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-footer bg-white text-center">
                    <a href="production_history.php" class="small text-primary text-decoration-none fw-bold">Xem tất cả lịch sử sản xuất</a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalOrder" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-primary text-white border-0 py-3">
                <h5 class="modal-title fw-bold"><i class="bi bi-list-check me-2"></i>Chọn Phiên Bản Sản Xuất</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form action="view_order.php" method="GET">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted text-uppercase">Sản phẩm:</label>
                        <input type="text" id="display_ma_sp" class="form-control bg-light fw-bold border-0" readonly>
                        <input type="hidden" name="ma_sp" id="input_ma_sp">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted text-uppercase">Phiên bản công thức:</label>
                        <select name="phien_ban" id="select_version" class="form-select border-2" required></select>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="submit" class="btn btn-primary btn-lg w-100 fw-bold rounded-pill shadow">TIẾP TỤC <i class="bi bi-arrow-right"></i></button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editProductModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="formEditProduct" class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 pt-4 px-4">
                <h5 class="fw-bold text-primary mb-0"><i class="bi bi-pencil-square me-2"></i>SỬA THÔNG TIN SẢN PHẨM</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4">
                <!-- Hidden input để giữ mã SP cũ phục vụ cho WHERE clause trong SQL -->
                <input type="hidden" id="edit_old_ma_sp" name="old_ma_sp">
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="small fw-bold text-muted text-uppercase">Mã Sản Phẩm (Nội bộ)</label>
                        <input type="text" id="edit_ma_sp" name="ma_sp" class="form-control border-2 fw-bold" required 
                               style="text-transform: uppercase;" oninput="suggestTradeCodeEdit(this.value)">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="small fw-bold text-primary text-uppercase">Mã Thương Mại</label>
                        <input type="text" id="edit_ma_thuong_mai" name="ma_thuong_mai" class="form-control border-primary border-2 fw-bold">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="small fw-bold text-muted text-uppercase">Tên Sản Phẩm / Phân Loại</label>
                    <input type="text" id="edit_ten_sp" name="ten_sp" class="form-control border-2" required>
                </div>

                <!-- Bổ sung trường ứng dụng -->
                <div class="mb-3">
                    <label class="small fw-bold text-muted text-uppercase">Ứng dụng sản phẩm</label>
                    <textarea id="edit_ung_dung" name="ung_dung" class="form-control border-2" rows="2" placeholder="VD: Chạy ống giấy, dán thùng carton..."></textarea>
                </div>

                <div class="mb-3">
                    <label class="small fw-bold text-muted text-uppercase">Ghi Chú Thông Số</label>
                    <textarea id="edit_ghi_chu" name="ghi_chu" class="form-control border-2" rows="2"></textarea>
                </div>

                <!-- Trường: Hàng sẵn bán (Yes/No) -->
                <div class="mb-3">
                    <label class="small fw-bold text-muted text-uppercase">Trạng thái kinh doanh</label>
                    <select id="edit_hang_san_ban" name="hang_san_ban" class="form-select border-2 fw-bold">
                        <option value="1">YES - Sẵn sàng bán (Xuất bảng giá)</option>
                        <option value="0">NO - Ngừng bán / Lưu nội bộ</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer border-0 pb-4 px-4">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">ĐÓNG</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow">
                    <i class="bi bi-save me-1"></i> LƯU THAY ĐỔI
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Hàm gợi ý mã thương mại khi sửa mã nội bộ
function suggestTradeCodeEdit(maSp) {
    const tradeInput = document.getElementById('edit_ma_thuong_mai');
    let prefix = "";
    
    if (maSp.startsWith('3')) prefix = "AMIPOL ";
    else if (maSp.startsWith('70')) prefix = "AMIBOND ";
    else if (maSp.startsWith('79')) prefix = "AMIFIX ";
    
    if (prefix !== "") {
        tradeInput.value = prefix + maSp.toUpperCase();
    }
}
</script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script>
let editProductModal;

$(document).ready(function() {
    editProductModal = new bootstrap.Modal(document.getElementById('editProductModal'));
    
    $('#quick_select_ma_sp').select2({
        placeholder: '-- Gõ mã hoặc tên để tìm --',
        width: '100%'
    });
});

function loadQuickVersions(ma_sp) {
    const versionSelect = document.getElementById('quick_select_version');
    const weightInput = document.getElementById('quick_weight');

    if (!ma_sp) {
        versionSelect.innerHTML = '<option value="">-- Bản --</option>';
        versionSelect.disabled = true;
        return;
    }

    fetch('get_versions.php?ma_sp=' + encodeURIComponent(ma_sp))
        .then(response => response.json())
        .then(data => {
            versionSelect.innerHTML = '';
            if (data.length > 0) {
                data.sort((a, b) => b.phien_ban - a.phien_ban);

                data.forEach((v, index) => {
                    let option = new Option(`v.${v.phien_ban} (${v.ten_v ? v.ten_v : ''})`, v.phien_ban);
                    option.setAttribute('data-standard-kl', v.tong_kl_cong_thuc || 0);
                    if (index === 0) option.selected = true;
                    versionSelect.add(option);
                });
                versionSelect.disabled = false;
                handleQuickWeightFill();
            } else {
                versionSelect.innerHTML = '<option value="">Chưa có CT</option>';
                versionSelect.disabled = true;
                weightInput.value = 1000;
                weightInput.readOnly = false;
                weightInput.style.backgroundColor = "#fff";
            }
        });
}

function handleQuickWeightFill() {
    const versionSelect = document.getElementById('quick_select_version');
    const weightInput = document.getElementById('quick_weight');
    const selectedOpt = versionSelect.options[versionSelect.selectedIndex];

    if (selectedOpt) {
        const standardKl = parseFloat(selectedOpt.getAttribute('data-standard-kl'));

        if (standardKl > 105) {
            weightInput.value = standardKl;
            weightInput.readOnly = true;
            weightInput.style.backgroundColor = "#e9ecef"; 
            weightInput.classList.remove('is-invalid');
        } else {
            weightInput.value = ''; 
            weightInput.readOnly = false;
            weightInput.style.backgroundColor = "#fff";
            weightInput.placeholder = "NHẬP KG...";
            weightInput.focus();
        }
    }
}

document.getElementById('quick_select_version').addEventListener('change', handleQuickWeightFill);

function submitQuickOrder() {
    const ma_sp = $('#quick_select_ma_sp').val();
    const v = $('#quick_select_version').val();
    const weightInput = document.getElementById('quick_weight');
    const weight = weightInput.value;

    if (!ma_sp || !v) { 
        alert("Vui lòng chọn mã hàng và phiên bản trước khi tạo lệnh!"); 
        return; 
    }

    if (!weight || parseFloat(weight) <= 0) {
        alert("CHƯA NHẬP KHỐI LƯỢNG!\nĐối với dòng sản phẩm này, bạn bắt buộc phải nhập tổng khối lượng muốn sản xuất.");
        weightInput.focus();
        weightInput.style.border = "2px solid red";
        return;
    }

    window.location.href = `view_order.php?ma_sp=${encodeURIComponent(ma_sp)}&phien_ban=${v}&tong_kl=${weight}`;
}

function openOrderModal(ma_sp, ten_sp) {
    document.getElementById('display_ma_sp').value = ma_sp + " - " + ten_sp;
    document.getElementById('input_ma_sp').value = ma_sp;
    fetch('get_versions.php?ma_sp=' + encodeURIComponent(ma_sp))
        .then(res => res.json())
        .then(data => {
            let select = document.getElementById('select_version');
            select.innerHTML = '';
            data.sort((a, b) => b.phien_ban - a.phien_ban);
            data.forEach((v, i) => {
                let option = new Option(`Phiên bản ${v.phien_ban} (Solids: ${v.solids}%)`, v.phien_ban);
                if(i === 0) option.selected = true;
                select.add(option);
            });
        });
    new bootstrap.Modal(document.getElementById('modalOrder')).show();
}

function openEditProductModal(product) {
    // 1. Gán các giá trị cơ bản bao gồm cột ứng dụng
    document.getElementById('edit_old_ma_sp').value = product.ma_sp || '';
    document.getElementById('edit_ma_sp').value = product.ma_sp || '';
    document.getElementById('edit_ten_sp').value = product.ten_sp || '';
    document.getElementById('edit_ung_dung').value = product.ung_dung || '';
    document.getElementById('edit_ghi_chu').value = product.ghi_chu || '';

    // 2. Gán mã thương mại
    document.getElementById('edit_ma_thuong_mai').value = product.ma_thuong_mai || '';

    // 3. Gán trạng thái Hàng sẵn bán
    const statusSelect = document.getElementById('edit_hang_san_ban');
    if (statusSelect) {
        statusSelect.value = (product.hang_san_ban !== undefined) ? product.hang_san_ban : "1";
    }

    editProductModal.show();
}

document.getElementById('formEditProduct').addEventListener('submit', function(e) {
    e.preventDefault();
    const oldMa = document.getElementById('edit_old_ma_sp').value;
    const newMa = document.getElementById('edit_ma_sp').value;

    if (oldMa !== newMa && oldMa !== "") {
        if (!confirm(`Hệ thống sẽ đổi mã [${oldMa}] thành [${newMa}]. Tất cả công thức liên quan sẽ được cập nhật. Bạn chắc chắn chứ?`)) return;
    }

    fetch('api_edit_product.php', {
        method: 'POST',
        body: new FormData(this)
    })
    .then(res => res.json())
    .then(data => {
        if(data.success) {
            location.reload();
        } else {
            alert("Lỗi: " + data.message);
        }
    });
});
</script>
<?php include 'modal_add_product.php'; ?>
</body>
</html>