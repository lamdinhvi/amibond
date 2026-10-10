<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Lập Lịch & Điều Phối Sản Xuất - V3.2 (Dynamic Dispatching)
 * Cập nhật: Ưu tiên chọn Phiên bản chính dựa trên trường dữ liệu is_default từ API.
 */
require 'config.php'; 
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_fullname = $_SESSION['fullname'] ?? 'Quản trị viên';
$user_role = $_SESSION['role'] ?? '';

// 1. Lấy danh sách sản phẩm từ danh mục cho Form thêm mới
$products = $pdo->query("SELECT ma_sp, ten_sp FROM danh_muc_san_pham_moi ORDER BY ma_sp ASC")->fetchAll();

// 2. Sắp xếp đa tầng dữ liệu lệnh sản xuất
$sql_list = "SELECT *, 
            CASE 
                WHEN trang_thai = 'CHO_NAU' THEN 1 
                WHEN trang_thai = 'DANG_NAU' THEN 2 
                ELSE 3 
            END as thu_tu_trang_thai
            FROM lenh_san_xuat_log 
            WHERE trang_thai != 'DA_HUY' 
              AND (
                  trang_thai IN ('CHO_NAU', 'DANG_NAU', 'DA_XAC_NHAN') 
                  OR (trang_thai = 'DA_NAU_XONG' AND ngay_tao >= DATE_SUB(NOW(), INTERVAL 100 DAY))
              )
            ORDER BY 
                thu_tu_trang_thai ASC, 
                CASE WHEN trang_thai NOT IN ('DA_NAU_XONG', 'DA_XAC_NHAN') THEN uu_tien END ASC, 
                ngay_san_xuat DESC, 
                ngay_tao DESC";
$all_batches = $pdo->query($sql_list)->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Lập Lịch Sản Xuất - AMIBOND ERP</title>
    <?php include 'head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .card { border: none; border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; }
        .header-title { border-left: 5px solid #0284c7; padding-left: 15px; }
        .table-preview { font-size: 0.85rem; }
        .urgent-deadline { color: #dc3545 !important; font-weight: 800 !important; }
        .batch-row { transition: 0.2s; }
        .input-batch-edit { border: 1px dashed #ced4da !important; cursor: pointer; transition: 0.3s; }
        .input-batch-edit:focus { border: 1px solid #0284c7 !important; background-color: #fff !important; box-shadow: none; }
        .select-inline-edit { font-size: 13px; font-weight: 600; border: 1px dashed #cbd5e1; background-color: transparent; cursor: pointer; padding: 2px 4px; border-radius: 4px; }
        .select-inline-edit:focus { border: 1px solid #0284c7; background-color: #fff; outline: none; }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-bold header-title text-uppercase text-dark mb-0">🗓️ Lập lịch & điều phối sản xuất</h4>
        <div id="clock" class="badge bg-white text-dark shadow-sm p-2 px-3 rounded-pill border fw-bold font-monospace"></div>
    </div>

    <div class="row g-4 mb-5">
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-body p-4">
                    <h6 class="fw-bold text-uppercase mb-4 small text-muted border-bottom pb-2">Thiết lập lô sản xuất mới</h6>
                    <form id="scheduleForm" action="process_schedule1.php" method="POST">
                        <input type="hidden" name="is_manual" id="is_manual_hidden" value="0">

                        <div class="mb-3 p-3 border rounded bg-light">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="isManualMode" onchange="toggleManualMode(this.checked)">
                                <label class="form-check-label fw-bold text-primary" for="isManualMode">Chế độ: Trộn keo tồn (Thủ công)</label>
                            </div>
                        </div>

                        <div id="normalModeInputs">
                            <div class="mb-3">
                                <label class="form-label text-dark fw-bold small">1. Sản phẩm AMIBOND</label>
                                <select name="ma_sp" id="ma_sp" class="form-select border-2" required onchange="loadVersions(this.value)">
                                    <option value="">-- Chọn mã sản phẩm --</option>
                                    <?php foreach($products as $p): ?>
                                        <option value="<?= $p['ma_sp'] ?>"><?= $p['ma_sp'] ?> - <?= $p['ten_sp'] ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-bold">2. Phiên bản</label>
                                <select name="phien_ban" id="phien_ban" class="form-select border-2" required onchange="handleAutoFillWeight()"></select>
                            </div>
                        </div>

                        <div id="manualModeInputs" class="d-none">
                            <div class="mb-3">
                                <label class="form-label text-danger fw-bold small">Tên sản phẩm thủ công</label>
                                <input type="text" name="ten_sp_thu_cong" id="ten_sp_thu_cong" class="form-control border-2" placeholder="VD: Trộn keo tồn kho A">
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-12">
                                <label class="form-label small fw-bold">4. Mục đích sản xuất</label>
                                <select name="muc_dich" id="muc_dich" class="form-select shadow-sm border-primary border-2" onchange="toggleOtherPurpose(this.value)">
                                    <option value="Xuất bán">Xuất bán</option>
                                    <option value="Dự trữ kho">Dự trữ kho</option>
                                    <option value="Hàng mẫu (R&D)">Hàng mẫu (R&D)</option>
                                    <option value="Khác">Khác...</option>
                                </select>
                            </div>
                            <div class="col-12 mt-2 d-none" id="other_purpose_div">
                                <input type="text" name="muc_dich_khac" class="form-control border-primary" placeholder="Nhập mục đích cụ thể...">
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-7">
                                <label class="form-label text-primary small fw-bold">5. Tổng khối lượng (kg)</label>
                                <input type="number" name="tong_kl" id="tong_kl" class="form-control border-primary border-2 fw-bold text-primary" placeholder="VD: 2000" required oninput="calculatePreview()">
                            </div>
                            <div class="col-5">
                                <label class="form-label text-danger small fw-bold">6. Độ ưu tiên</label>
                                <input type="number" name="uu_tien" class="form-control border-danger border-2 fw-bold text-center" value="1" min="1">
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-bold">7. Ca sản xuất</label>
                                <select name="ca_sx" class="form-select border-2">
                                    <option value="Ca 1">Ca 1 (Sáng)</option>
                                    <option value="Ca 2">Ca 2 (Chiều)</option>
                                    <option value="Ca 3">Ca 3 (Đêm)</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold">8. Hạn hoàn thành (Deadline)</label>
                                <input type="date" name="ngay_hoan_thanh" class="form-control border-2" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label small fw-bold">9. Ghi chú điều hành</label>
                            <textarea name="ghi_chu" class="form-control border-2" rows="2" placeholder="Yêu cầu đóng gói, độ nhớt..."></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary btn-lg w-100 rounded-pill fw-bold shadow-sm">
                            <i class="bi bi-calendar-plus me-2"></i> THÊM VÀO LỊCH ĐIỀU PHỐI
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card h-100 bg-white border">
                <div class="card-header bg-transparent border-0 pt-4 px-4 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-uppercase small text-muted mb-0">Dự toán vật tư mẻ trộn (Lý thuyết)</h6>
                    <span id="batch-preview" class="badge bg-light text-primary border fw-bold px-3 py-2">DỰ TOÁN ĐỊNH MỨC</span>
                </div>
                <div class="card-body p-4">
                    <div id="previewArea" class="text-center py-5 text-muted border border-dashed rounded-3 bg-light bg-opacity-50">
                        <i class="bi bi-calculator fs-1 d-block mb-3 opacity-25 text-primary"></i>
                        <p class="small mb-0">Hệ thống tự động bốc tách công thức và tính toán số KG hóa chất cần nạp khi chọn mã sản phẩm.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white py-3 border-bottom">
            <div class="d-flex justify-content-between align-items-center">
                <h6 class="fw-bold text-uppercase mb-0 text-dark d-flex align-items-center"><i class="bi bi-list-ol me-2 text-primary fs-5"></i>Thứ tự điều phối sản xuất tại xưởng</h6>
                <div class="btn-group shadow-sm" role="group">
                    <button type="button" class="btn btn-primary btn-sm active" onclick="filterStatus('ALL', this)">Tất cả hoạt động</button>
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="filterStatus('CHO_NAU', this)">📝 Chờ SX</button>
                    <button type="button" class="btn btn-outline-warning btn-sm" onclick="filterStatus('DANG_NAU', this)">🔥 Đang SX</button>
                    <button type="button" class="btn btn-outline-success btn-sm" onclick="filterStatus('DONE_GROUP', this)">✅ Đã xong / Xác nhận</button>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="location.reload()">
                    <i class="bi bi-arrow-clockwise me-1"></i> Làm mới dữ liệu
                </button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 text-center">
                <thead class="table-light small">
                    <tr>
                        <th width="12%">NGÀY SX</th>
                        <th width="8%">ƯU TIÊN</th>
                        <th width="12%">MÃ LÔ HÀNG</th>
                        <th width="12%">SẢN PHẨM</th>
                        <th width="12%">KHỐI LƯỢNG</th>
                        <th width="14%">MỤC ĐÍCH</th>
                        <th width="10%">CA</th>
                        <th width="11%">HẠN HOÀN THÀNH</th>
                        <th width="13%">TRẠNG THÁI</th>
                        <th class="text-end pe-4" width="12%">THAO TÁC</th> 
                    </tr>
                </thead>
                <tbody>
                    <?php if(empty($all_batches)): ?>
                        <tr><td colspan="10" class="text-muted py-4 small">Không có lệnh sản xuất nào cần xử lý hoặc tồn tại trong bãi gần đây.</td></tr>
                    <?php endif; ?>
                    <?php foreach($all_batches as $row): 
                        $today_date = date('Y-m-d');
                        $row_class = '';
                        $is_done_or_confirmed = in_array($row['trang_thai'], ['DA_NAU_XONG', 'DA_XAC_NHAN']);
                        
                        if($row['trang_thai'] == 'DANG_NAU') $row_class = 'table-warning bg-warning bg-opacity-10';
                        if($is_done_or_confirmed) $row_class = 'table-success bg-success bg-opacity-10 text-muted';
                        
                        $deadline = !empty($row['ngay_hoan_thanh']) ? date('Y-m-d', strtotime($row['ngay_hoan_thanh'])) : '';
                        $is_urgent = ($row['trang_thai'] == 'CHO_NAU' && $deadline != '' && $deadline <= $today_date);
                    ?>
                    <tr id="row-<?= $row['ma_lo'] ?>" class="batch-row <?= $row_class ?>" data-status="<?= $row['trang_thai'] ?>">
                        <td>
                            <input type="date" class="form-control form-control-sm border-0 bg-transparent p-0 text-primary fw-bold text-center shadow-none" 
                                value="<?= !empty($row['ngay_san_xuat']) ? date('Y-m-d', strtotime($row['ngay_san_xuat'])) : '' ?>"
                                onchange="updateFieldInline('<?= $row['ma_lo'] ?>', 'ngay_san_xuat', this.value)">
                        </td>
                        <td>
                            <input type="number" class="form-control form-control-sm text-center fw-bold border-primary mx-auto shadow-none" 
                                value="<?= $row['uu_tien'] ?>" style="width: 52px;"
                                onchange="updatePriority('<?= $row['ma_lo'] ?>', this.value)" min="1"
                                <?= $is_done_or_confirmed ? 'disabled bg-transparent border-0' : '' ?>>
                        </td>
                        <td>
                            <?php if ($row['trang_thai'] == 'CHO_NAU'): ?>
                                <input type="text" class="form-control form-control-sm fw-bold text-danger text-center input-batch-edit shadow-sm" 
                                    value="<?= $row['ma_lo'] ?>" 
                                    onchange="updateBatchId('<?= $row['ma_lo'] ?>', this.value)">
                            <?php else: ?>
                                <span class="badge bg-light text-danger border fw-bold font-monospace fs-6"><?= $row['ma_lo'] ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="fw-bold text-dark">
                            <?php 
                                if ($row['ma_sp'] == 'THU_CONG') {
                                    echo htmlspecialchars($row['ten_sp']); // Hiển thị tên nếu là lô thủ công
                                } else {
                                    echo htmlspecialchars($row['ma_sp']); // Hiển thị mã nếu là lô thường
                                }
                            ?>
                        </td>
                        <td class="fw-bold text-primary"><?= number_format($row['tong_kl']) ?> kg</td>
                        
                        <td class="small fw-semibold text-secondary">
                            <?php if ($row['trang_thai'] == 'CHO_NAU'): ?>
                                <select class="form-select form-select-sm select-inline-edit text-secondary" onchange="updateFieldInline('<?= $row['ma_lo'] ?>', 'muc_dich', this.value)">
                                    <option value="Xuất bán" <?= $row['muc_dich'] == 'Xuất bán' ? 'selected' : '' ?>>Xuất bán</option>
                                    <option value="Dự trữ kho" <?= $row['muc_dich'] == 'Dự trữ kho' ? 'selected' : '' ?>>Dự trữ kho</option>
                                    <option value="Hàng mẫu (R&D)" <?= $row['muc_dich'] == 'Hàng mẫu (R&D)' ? 'selected' : '' ?>>Hàng mẫu (R&D)</option>
                                    <?php if (!in_array($row['muc_dich'], ['Xuất bán', 'Dự trữ kho', 'Hàng mẫu (R&D)'])): ?>
                                        <option value="<?= htmlspecialchars($row['muc_dich']) ?>" selected><?= htmlspecialchars($row['muc_dich']) ?></option>
                                    <?php endif; ?>
                                </select>
                            <?php else: ?>
                                <span><?= $row['muc_dich'] ?></span>
                            <?php endif; ?>
                        </td>

                        <td class="small fw-bold">
                            <?php if ($row['trang_thai'] == 'CHO_NAU'): ?>
                                <select class="form-select form-select-sm select-inline-edit text-dark fw-bold text-center" onchange="updateFieldInline('<?= $row['ma_lo'] ?>', 'ca_sx', this.value)">
                                    <option value="Ca 1" <?= $row['ca_sx'] == 'Ca 1' ? 'selected' : '' ?>>Ca 1</option>
                                    <option value="Ca 2" <?= $row['ca_sx'] == 'Ca 2' ? 'selected' : '' ?>>Ca 2</option>
                                    <option value="Ca 3" <?= $row['ca_sx'] == 'Ca 3' ? 'selected' : '' ?>>Ca 3</option>
                                </select>
                            <?php else: ?>
                                <span><?= $row['ca_sx'] ?></span>
                            <?php endif; ?>
                        </td>

                        <td class="<?= $is_urgent ? 'urgent-deadline' : '' ?>">
                            <input type="date" class="form-control form-control-sm border-0 bg-transparent p-0 fw-bold text-center <?= $is_urgent ? 'text-danger' : 'text-muted' ?> shadow-none" 
                                value="<?= $deadline ?>"
                                onchange="updateFieldInline('<?= $row['ma_lo'] ?>', 'ngay_hoan_thanh', this.value)">
                        </td>
                        <td>
                            <select class="form-select form-select-sm fw-bold shadow-none text-center mx-auto" style="width: 140px;" onchange="updateStatus('<?= $row['ma_lo'] ?>', this.value)">
                                <option value="CHO_NAU" <?= $row['trang_thai'] == 'CHO_NAU' ? 'selected' : '' ?>>📝 Chờ SX</option>
                                <option value="DANG_NAU" <?= $row['trang_thai'] == 'DANG_NAU' ? 'selected' : '' ?>>🔥 Đang SX</option>
                                <option value="DA_XAC_NHAN" <?= $row['trang_thai'] == 'DA_XAC_NHAN' ? 'selected' : '' ?>>📌 Đã xác nhận</option>
                                <option value="DA_NAU_XONG" <?= $row['trang_thai'] == 'DA_NAU_XONG' ? 'selected' : '' ?>>✅ Đã xong</option>
                            </select>
                        </td>
                        <td class="text-end pe-4">
                            <div class="btn-group shadow-sm rounded overflow-hidden">
                                <a href="view_order.php?ma_lo=<?= urlencode($row['ma_lo']) ?>&ma_sp=<?= urlencode($row['ma_sp']) ?>&phien_ban=<?= urlencode($row['phien_ban']) ?>&tong_kl=<?= urlencode($row['tong_kl']) ?>" 
                                   class="btn btn-sm btn-light text-primary border-end" title="In lệnh sản xuất"><i class="bi bi-printer-fill"></i></a>
                                <button type="button" class="btn btn-sm btn-light text-danger" onclick="deleteBatch('<?= $row['ma_lo'] ?>')" title="Xóa lệnh"><i class="bi bi-trash3-fill"></i></button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>

function toggleManualMode(isManual) {
    // 1. Cập nhật hidden input
    document.getElementById('is_manual_hidden').value = isManual ? "1" : "0";
    
    const normalInputs = document.getElementById('normalModeInputs');
    const manualInputs = document.getElementById('manualModeInputs');
    const maSpSelect = document.getElementById('ma_sp');
    const phienBanSelect = document.getElementById('phien_ban');
    const tenSpThuCong = document.getElementById('ten_sp_thu_cong');

    if (isManual) {
        normalInputs.classList.add('d-none');
        manualInputs.classList.remove('d-none');
        
        // Gỡ bỏ yêu cầu và vô hiệu hóa khối Normal để tránh gửi dữ liệu cũ lên server
        maSpSelect.required = false;
        maSpSelect.disabled = true; 
        phienBanSelect.required = false;
        phienBanSelect.disabled = true;
        
        // Thêm yêu cầu cho tên thủ công
        tenSpThuCong.required = true;
        tenSpThuCong.disabled = false;
    } else {
        normalInputs.classList.remove('d-none');
        manualInputs.classList.add('d-none');
        
        // Bật lại yêu cầu và kích hoạt khối Normal
        maSpSelect.required = true;
        maSpSelect.disabled = false;
        phienBanSelect.required = true;
        phienBanSelect.disabled = false;
        
        // Vô hiệu hóa tên thủ công để tránh gửi dữ liệu rác
        tenSpThuCong.required = false;
        tenSpThuCong.disabled = true;
    }
}

// Gọi hàm này ngay khi load trang để đồng bộ checkbox và các trường ẩn/hiện
document.addEventListener("DOMContentLoaded", function() {
    const checkbox = document.getElementById('isManualMode');
    if (checkbox) {
        toggleManualMode(checkbox.checked);
    }
});



function updateBatchId(oldId, newId) {
    var nid = newId.trim();
    if (!nid) { Swal.fire('Lỗi', 'Mã lô không được để trống', 'error').then(() => location.reload()); return; }
    if (oldId === nid) return;

    fetch('api_update_batch_id.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ 'old_ma_lo': oldId, 'new_ma_lo': nid })
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) Swal.fire({ icon: 'success', title: 'Đã cập nhật mã lô mới', timer: 800, showConfirmButton: false }).then(() => location.reload());
        else Swal.fire('Thất bại', data.message, 'error').then(() => location.reload());
    });
}

// 🌟 DÂN ĐIỀU HÀNH CẬP NHẬT: Tự động bắt đúng bản ghi có `is_default == 1` từ CSDL Keo Amibond
function loadVersions(ma_sp) {
    const vSelect = document.getElementById('phien_ban');
    if (!ma_sp) { vSelect.innerHTML = ''; return; }

    fetch('get_versions.php?ma_sp=' + encodeURIComponent(ma_sp))
        .then(res => res.json())
        .then(data => {
            vSelect.innerHTML = '';
            if(!data || data.length === 0) return;
            
            // Tìm bản ghi được chỉ định làm phiên bản chính (is_default == 1)
            let hasDefaultVersion = data.some(v => parseInt(v.is_default) === 1);
            
            data.forEach((v, index) => {
                let opt = document.createElement('option');
                opt.value = v.phien_ban;
                opt.setAttribute('data-standard-kl', v.tong_kl_cong_thuc || 0);
                
                // Hiển thị thêm nhãn "[Mặc định]" trực quan trên giao diện quản trị
                let suffix = parseInt(v.is_default) === 1 ? ' [Bản chính]' : '';
                opt.text = `v.${v.phien_ban}${v.ten_v ? ' - ' + v.ten_v : ''}${suffix}`;
                
                // Logic gán thuộc tính selected:
                if (hasDefaultVersion) {
                    if (parseInt(v.is_default) === 1) opt.selected = true;
                } else {
                    if (index === 0) opt.selected = true;
                }
                
                vSelect.appendChild(opt);
            });
            handleAutoFillWeight();
        });
}

function handleAutoFillWeight() {
    const vSelect = document.getElementById('phien_ban');
    const tongKlInput = document.getElementById('tong_kl');
    const selectedOpt = vSelect.options[vSelect.selectedIndex];

    if (selectedOpt) {
        const standardKl = parseFloat(selectedOpt.getAttribute('data-standard-kl'));
        if (standardKl > 105) {
            tongKlInput.value = standardKl;
            tongKlInput.readOnly = true; 
            tongKlInput.style.backgroundColor = "#e9ecef";
        } else {
            tongKlInput.value = ""; 
            tongKlInput.readOnly = false;
            tongKlInput.style.backgroundColor = "#fff";
        }
    }
    calculatePreview();
}

function calculatePreview() {
    const ma_sp = document.getElementById('ma_sp').value;
    const v = document.getElementById('phien_ban').value;
    const kl = document.getElementById('tong_kl').value;
    const previewArea = document.getElementById('previewArea');

    if (!ma_sp || !kl || kl <= 0) return;

    fetch(`get_recipe_preview.php?ma_sp=${ma_sp}&v=${v}&kl=${kl}`)
        .then(res => res.json())
        .then(data => {
            if(!data.length) { previewArea.innerHTML = '<p class="text-danger small fw-bold">Chưa cấu hình bảng định mức cho phiên bản này!</p>'; return; }
            let html = '<table class="table table-sm table-preview table-bordered mb-0"><thead><tr class="table-light"><th>Tên Hóa Chất / Nguyên Liệu</th><th class="text-end pe-3">Khối Lượng Cân (KG)</th></tr></thead><tbody>';
            data.forEach(item => {
                html += `<tr><td class="text-start ps-3 fw-semibold text-secondary">${item.ten_nl}</td><td class="fw-bold text-end pe-3 text-dark">${parseFloat(item.kl_can).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})} kg</td></tr>`;
            });
            html += '</tbody></table>';
            previewArea.innerHTML = html;
        });
}

function updateStatus(ma_lo, status) {
    fetch('api_update_status.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ 'ma_lo': ma_lo, 'status': status })
    }).then(() => location.reload());
}

function deleteBatch(ma_lo) {
    Swal.fire({
        title: 'Xóa lô sản xuất?',
        text: `Bạn có chắc chắn muốn hủy mẻ lô ${ma_lo} khỏi lịch điều phối?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        confirmButtonText: 'Đồng ý xóa'
    }).then((res) => {
        if(res.isConfirmed) {
            fetch('api_delete_batch.php?ma_lo=' + encodeURIComponent(ma_lo))
                .then(res => res.json()).then(data => { if(data.success) location.reload(); });
        }
    });
}

function updateFieldInline(ma_lo, field, val) {
    fetch('api_update_date_inline.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ 'ma_lo': ma_lo, 'field': field, 'value': val })
    }).then(res => {
        if(field === 'muc_dich' || field === 'ca_sx') {
            const Toast = Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 1000 });
            Toast.fire({ icon: 'success', title: 'Đã lưu thay đổi điều phối' });
        }
    });
}

function updatePriority(ma_lo, val) {
    fetch('api_update_priority.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ 'ma_lo': ma_lo, 'value': val })
    }).then(() => location.reload());
}

function toggleOtherPurpose(val) {
    const div = document.getElementById('other_purpose_div');
    if(val === 'Khác') div.classList.remove('d-none');
    else div.classList.add('d-none');
}

function filterStatus(status, btn) {
    document.querySelectorAll('.btn-group .btn').forEach(b => b.classList.replace('btn-primary', 'btn-outline-primary'));
    btn.classList.replace('btn-outline-primary', 'btn-primary');
    
    document.querySelectorAll('.batch-row').forEach(row => {
        const rowStatus = row.getAttribute('data-status');
        if (status === 'ALL') {
            row.style.display = '';
        } else if (status === 'DONE_GROUP') {
            row.style.display = (rowStatus === 'DA_NAU_XONG' || rowStatus === 'DA_XAC_NHAN') ? '' : 'none';
        } else {
            row.style.display = (rowStatus === status) ? '' : 'none';
        }
    });
}

setInterval(() => { document.getElementById('clock').innerText = new Date().toLocaleString('vi-VN'); }, 1000);
</script>

<?php include 'modal_add_product.php'; ?>
</body>
</html>