<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Trung Tâm Đối Soát Vật Tư & Phê Duyệt Xuất Kho Sản Xuất (V4.6 - Auto Backdate Accounting Engine)
 * Chức năng: Hỗ trợ đối soát song song, cho phép thủ kho điều chỉnh ngày hạch toán kho theo ngày sản xuất thực tế và thêm nguyên liệu ngoài công thức.
 */
require 'config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA QUYỀN ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// 1. TRUY VẤN DANH SÁCH LÔ SẢN XUẤT (ĐỒNG BỘ HIỂN THỊ CẢ MÃ MẸ VÀ MÃ THƯƠNG MẠI CON)
$sql_active_batches = "SELECT px.id, px.ma_lo, px.ma_sp, px.trang_thai, px.ngay_tao, 
                              COALESCE(dm.ten_sp, tp.ten_hang, 'Sản phẩm mới chưa phân loại') as ten_sp 
                       FROM phieu_xuat_kho_san_xuat px
                       LEFT JOIN danh_muc_san_pham_moi dm ON px.ma_sp = dm.ma_sp
                       LEFT JOIN danh_muc_thanh_pham tp ON px.ma_sp = tp.ma_hang
                       ORDER BY CASE WHEN px.trang_thai = 'CHO_DOI_SOAT' THEN 1 ELSE 2 END, px.id DESC";
$active_batches = $pdo->query($sql_active_batches)->fetchAll(PDO::FETCH_ASSOC);

// 2. TIẾP NHẬN ID PHIẾU ĐANG THAO TÁC BÊN PANEL PHẢI
$id_phieu = isset($_GET['id_phieu']) ? (int)$_GET['id_phieu'] : 0;
if ($id_phieu === 0 && !empty($active_batches)) {
    foreach ($active_batches as $b) {
        if ($b['trang_thai'] !== 'DA_XUAT_KHO') {
            $id_phieu = $b['id'];
            break;
        }
    }
    if ($id_phieu === 0) $id_phieu = $active_batches[0]['id'];
}

$info_phieu = null;
$items = [];
$all_materials = [];
$error_msg = "";

if ($id_phieu > 0) {
    try {
        // Truy vấn thông tin tổng quan đầu phiếu sản xuất đang chọn (Bổ sung cột ngay_xuat_kho và nguoi_duyet)
        $sql_phieu = "SELECT px.*, COALESCE(dm.ten_sp, tp.ten_hang, 'Mã thương mại') as ten_sp 
                      FROM phieu_xuat_kho_san_xuat px
                      LEFT JOIN danh_muc_san_pham_moi dm ON px.ma_sp = dm.ma_sp
                      LEFT JOIN danh_muc_thanh_pham tp ON px.ma_sp = tp.ma_hang
                      WHERE px.id = ? LIMIT 1";
        $stmt_phieu = $pdo->prepare($sql_phieu);
        $stmt_phieu->execute([$id_phieu]);
        $info_phieu = $stmt_phieu->fetch(PDO::FETCH_ASSOC);

        if ($info_phieu) {
            $is_locked = ($info_phieu['trang_thai'] === 'DA_XUAT_KHO');

            // Mặc định Ngày hạch toán = ngay_xuat_kho nếu có, hoặc lấy theo ngay_tao mẻ nấu
            $date_hach_toan = !empty($info_phieu['ngay_xuat_kho']) 
                ? date('Y-m-d\TH:i', strtotime($info_phieu['ngay_xuat_kho']))
                : date('Y-m-d\TH:i', strtotime($info_phieu['ngay_tao']));

            // Lấy cấu trúc thành phần nguyên liệu
            $sql_details = "SELECT ct.id, ct.id_phieu, ct.ma_nl, ct.kl_ly_thuyet, ct.kl_thuc_te, 
                                   COALESCE(nl.ten_nl_sx, dm_tp.ten_hang, 'Thành phần cấu thành mẻ') as ten_nl_sx 
                            FROM phieu_xuat_kho_san_xuat_chi_tiet ct
                            LEFT JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl
                            LEFT JOIN danh_muc_thanh_pham dm_tp ON ct.ma_nl = dm_tp.ma_hang
                            WHERE ct.id_phieu = ?
                            ORDER BY ct.id ASC";
            $stmt_details = $pdo->prepare($sql_details);
            $stmt_details->execute([$id_phieu]);
            $items = $stmt_details->fetchAll(PDO::FETCH_ASSOC);

            // Truy vấn danh mục nguyên liệu kho tổng để làm mảng tìm kiếm
            $all_materials = $pdo->query("SELECT ma_nl, ten_nl_sx, so_luong_ton FROM nguyen_lieu ORDER BY ma_nl ASC")->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Exception $e) {
        $error_msg = "Lỗi truy vấn dữ liệu lệnh mẻ nấu: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Đối Soát Sản Xuất Mẻ Keo</title>
    <?php include 'head_assets.php'; ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { background-color: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-layout { display: flex; gap: 20px; margin-top: 25px; }
        .misa-card { border: none; border-radius: 12px; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; height: fit-content; }
        
        .batch-sidebar { max-height: 750px; overflow-y: auto; }
        .table-sidebar-batch tbody tr { cursor: pointer; transition: 0.1s; }
        .table-sidebar-batch tbody tr:hover { background-color: #f8fafc !important; }
        .table-sidebar-batch tbody tr.active-batch-row { background-color: #e0f2fe !important; border-left: 4px solid #0284c7 !important; }
        
        .table-review { overflow: visible !important; }
        .table-review thead th { font-size: 11px; vertical-align: middle; text-align: center; background: #1e293b; color: white; white-space: nowrap; padding: 10px 4px; text-transform: uppercase; }
        .table-review tbody td { font-size: 13px; color: #334155; padding: 8px 6px; position: relative; overflow: visible; }
        .font-monospace { font-family: 'JetBrains Mono', monospace; }
        .input-real { border: 1px solid #0d6efd !important; font-weight: 700; color: #0d6efd; background-color: #f0f9ff; text-align: right; }
        
        .combo-container { position: relative; width: 100%; }
        .combo-input { font-weight: 600; font-size: 13px; cursor: pointer; background-color: #fff; border: 1px solid #cbd5e1; padding-right: 25px; }
        .combo-input:focus { border-color: #0284c7; box-shadow: 0 0 0 0.25rem rgba(2,132,199,0.1); }
        .combo-dropdown { position: absolute; top: 100%; left: 0; width: 100%; max-height: 220px; overflow-y: auto; background: white; border: 1px solid #cbd5e1; border-radius: 6px; box-shadow: 0 10px 25px rgba(0,0,0,0.1); z-index: 9999; display: none; padding: 4px 0; }
        .combo-item { padding: 8px 12px; font-size: 12.5px; cursor: pointer; color: #334155; display: flex; justify-content: space-between; border-bottom: 1px solid #f8fafc; }
        .combo-item:hover { background-color: #f0f9ff; color: #0284c7; }
        .combo-item strong { color: #dc3545; font-family: 'JetBrains Mono', monospace; }
        .combo-item span.stock { font-size: 11px; background: #f1f5f9; padding: 1px 6px; border-radius: 10px; color: #475569; font-weight: bold; }
    </style>
</head>
<body>
<?php include 'sidebar.php'; ?>
<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mt-4 mb-2">
        <div>
            <h4 class="fw-bold text-dark text-uppercase mb-0">🏭 TRẠM ĐỐI SOÁT VẬT TƯ & DUYỆT MẺ SẢN XUẤT KEO</h4>
            <small class="text-muted">Ghi nhận khối lượng thực tế và chốt lệnh khấu trừ thẻ kho tự động</small>
        </div>
        <button class="btn btn-sm btn-white border bg-white rounded-pill shadow-sm fw-bold px-3" onclick="location.reload()">
            <i class="bi bi-arrow-clockwise me-1"></i> Làm mới danh sách lô
        </button>
    </div>

    <div class="row main-layout">
        
        <div class="col-lg-4">
            <div class="card misa-card overflow-hidden shadow-sm" style="max-height: 750px; display: flex; flex-direction: column;">
                <div class="card-header bg-dark text-white py-2 px-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-uppercase small" style="font-size: 11px;"><i class="bi bi-layer-forward me-2 text-warning"></i>Nhật ký lệnh mẻ nấu tại xưởng</h6>
                    <span class="badge bg-secondary font-monospace" style="font-size: 10px;"><?= count($active_batches) ?> Lô</span>
                </div>
                
                <div class="batch-sidebar" style="overflow-y: auto; flex-grow: 1;">
                    <?php if (empty($active_batches)): ?>
                        <div class="p-4 text-center text-muted small">Hiện tại không tồn tại lệnh mẻ nấu nào trên hệ thống.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-sidebar-batch table-striped align-middle m-0">
                                <tbody>
                                    <?php foreach ($active_batches as $batch): 
                                        $is_active_item = ($batch['id'] === $id_phieu);
                                        $is_item_locked = ($batch['trang_thai'] === 'DA_XUAT_KHO');
                                        $row_class = $is_active_item ? 'active-batch-row' : '';
                                    ?>
                                        <tr class="<?= $row_class ?>" onclick="window.location.href='?id_phieu=<?= $batch['id'] ?>'">
                                            <td class="p-2" style="width: 65%;">
                                                <div class="d-flex align-items-center gap-2">
                                                    <strong class="font-monospace text-danger" style="font-size: 13.5px;"><?= htmlspecialchars($batch['ma_lo']) ?></strong>
                                                    <span class="badge bg-light text-secondary border font-monospace" style="font-size: 10px;"><?= htmlspecialchars($batch['ma_sp']) ?></span>
                                                </div>
                                                <div class="text-truncate text-muted mt-0.5" style="max-width: 210px; font-size: 11.5px;" title="<?= htmlspecialchars($batch['ten_sp']) ?>">
                                                    <?= htmlspecialchars($batch['ten_sp']) ?>
                                                </div>
                                            </td>
                                            <td class="p-2 text-end" style="width: 35%;">
                                                <?php if ($is_item_locked): ?>
                                                    <span class="fw-bold text-success d-block" style="font-size: 11px;">
                                                        <i class="bi bi-circle-fill me-1" style="font-size: 7px;"></i>Đã trừ
                                                    </span>
                                                <?php else: ?>
                                                    <span class="fw-bold text-warning d-block" style="font-size: 11px;">
                                                        <i class="bi bi-circle-fill me-1" style="font-size: 7px;"></i>Chờ duyệt
                                                    </span>
                                                <?php endif; ?>
                                                <small class="text-muted font-monospace d-block" style="font-size: 10px; margin-top: 2px;">
                                                    <?= date('d/m/Y', strtotime($batch['ngay_tao'])) ?>
                                                </small>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <?php if (!empty($error_msg)): ?>
                <div class="alert alert-danger fw-bold"><i class="bi bi-x-circle me-2"></i><?= $error_msg ?></div>
            <?php elseif (!$info_phieu): ?>
                <div class="card misa-card p-5 text-center text-muted shadow-sm">
                    <i class="bi bi-funnel display-4 d-block mb-3 opacity-25 text-primary"></i>
                    <h5>HỆ THỐNG PHÂN HỆ ĐÃ SẴN SÀNG</h5>
                    <p class="small mb-0">Vui lòng lựa chọn mẻ lô nấu keo cần duyệt ở danh mục bên trái.</p>
                </div>
            <?php else: ?>
                
                <div class="card misa-card mb-4 overflow-hidden shadow-sm">
                    <div class="card-header bg-secondary bg-opacity-10 py-3 px-4 d-flex justify-content-between align-items-center border-bottom">
                        <div>
                            <span class="text-muted small fw-bold text-uppercase d-block" style="font-size:10px;">Lệnh sản xuất mẻ keo bồn trộn</span>
                            <h5 class="mb-0 fw-bold text-dark font-monospace">SỐ LÔ: <?= htmlspecialchars($info_phieu['ma_lo']) ?></h5>
                        </div>
                        <div>
                            <?php if ($is_locked): ?>
                                <span class="badge bg-success px-3 py-2 rounded-pill fw-bold"><i class="bi bi-lock-fill me-1"></i> THẺ KHO ĐÃ KHÓA SỔ</span>
                            <?php else: ?>
                                <span class="badge bg-primary px-3 py-2 rounded-pill fw-bold"><i class="bi bi-pencil-square me-1"></i> ĐANG ĐỐI SOÁT PHÂN XƯỞNG</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="card-body p-3 bg-white">
                        <div class="row text-start small g-3 align-items-center">
                            <div class="col-sm-5 border-end">
                                <span class="text-muted d-block">Mã nhãn hiệu keo:</span>
                                <strong class="text-dark fs-6">[<?= htmlspecialchars($info_phieu['ma_sp']) ?>] - <?= htmlspecialchars($info_phieu['ten_sp']) ?></strong>
                            </div>
                            <div class="col-sm-3 border-end ps-3">
                                <span class="text-muted d-block">Ngày nấu tại xưởng:</span>
                                <strong class="text-dark font-monospace"><?= date('d/m/Y H:i', strtotime($info_phieu['ngay_tao'])) ?></strong>
                            </div>
                            <div class="col-sm-4 ps-3">
                                <?php if ($is_locked): ?>
                                    <span class="text-muted d-block">Duyệt xuất kho bởi:</span>
                                    <strong class="text-success font-monospace"><?= htmlspecialchars($info_phieu['nguoi_duyet'] ?? 'Thủ kho') ?></strong>
                                    <small class="text-muted d-block" style="font-size:10px;">Vào lúc: <?= !empty($info_phieu['ngay_xuat_thuc_te']) ? date('d/m/Y H:i', strtotime($info_phieu['ngay_xuat_thuc_te'])) : '--' ?></small>
                                <?php else: ?>
                                    <span class="text-muted d-block fw-bold text-danger">Mã lệnh tạm: #<?= $info_phieu['id'] ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card misa-card overflow-visible shadow-sm">
                    <form id="form_post_stock">
                        <input type="hidden" name="id_phieu" value="<?= $id_phieu ?>">
                        
                        <!-- BỔ SUNG Ô CẤU HÌNH NGÀY HẠCH TOÁN KHO SẢN XUẤT -->
                        <div class="p-3 bg-light border-bottom d-flex justify-content-between align-items-center">
                            <div class="d-flex align-items-center gap-2">
                                <i class="bi bi-calendar-check-fill text-danger fs-5"></i>
                                <div>
                                    <strong class="d-block text-dark small">NGÀY HẠCH TOÁN THẺ KHO SẢN XUẤT:</strong>
                                    <small class="text-muted" style="font-size: 11px;">Mặc định ghi nhận theo ngày nấu mẻ tại xưởng để đảm bảo báo cáo XNT và giá thành chuẩn kỳ</small>
                                </div>
                            </div>
                            <div style="width: 220px;">
                                <input type="datetime-local" 
                                       name="ngay_xuat_kho" 
                                       class="form-control form-control-sm font-monospace fw-bold text-danger border-danger" 
                                       value="<?= $date_hach_toan ?>" 
                                       <?= $is_locked ? 'disabled' : '' ?>>
                            </div>
                        </div>

                        <div class="table-responsive" style="overflow: visible;">
                            <table class="table table-bordered table-striped table-hover align-middle table-review mb-0" id="reviewTable">
                                <thead>
                                    <tr>
                                        <th width="6%">STT</th>
                                        <th width="50%" style="text-align: left;">Danh Sách Hóa Chất / Thành Phần Nạp Bồn Phản Ứng</th>
                                        <th width="22%">KL Định Mức Chuẩn (kg)</th>
                                        <th width="22%">KL Thực Cân Của Xưởng (kg)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $materials_json = json_encode($all_materials, JSON_HEX_APOS | JSON_HEX_QUOT);
                                    $stt = 1; 
                                    foreach($items as $row): 
                                    ?>
                                    <tr>
                                        <td class="text-center font-monospace text-muted stt-number"><?= $stt++ ?></td>
                                        <td style="overflow: visible;">
                                            <?php if ($is_locked): ?>
                                                <span class="fw-bold text-dark">[<?= $row['ma_nl'] ?>] - <?= htmlspecialchars($row['ten_nl_sx']) ?></span>
                                            <?php else: ?>
                                                <div class="combo-container">
                                                    <input type="text" 
                                                           class="form-control form-control-sm combo-input" 
                                                           value="[<?= $row['ma_nl'] ?>] - <?= htmlspecialchars($row['ten_nl_sx']) ?>" 
                                                           placeholder="Gõ mã hoặc tên nguyên liệu để tìm kiếm..."
                                                           onfocus="openCombo(this)" 
                                                           oninput="filterCombo(this)" 
                                                           autocomplete="off">
                                                    <input type="hidden" class="hidden-ma-nl" name="ma_nl[]" value="<?= htmlspecialchars($row['ma_nl']) ?>">
                                                    <div class="combo-dropdown"></div>
                                                </div>
                                                <input type="hidden" name="id_chi_tiet[]" value="<?= $row['id'] ?>">
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end font-monospace fw-bold text-secondary pe-3">
                                            <?= number_format((float)$row['kl_ly_thuyet'], 2, '.', '') ?> kg
                                        </td>
                                        <td>
                                            <input type="number" step="any" min="0" 
                                                   name="kl_thuc_te[]" 
                                                   class="form-control form-control-sm input-real font-monospace" 
                                                   value="<?= number_format((float)$row['kl_thuc_te'], 2, '.', '') ?>"
                                                   <?= $is_locked ? 'readonly' : '' ?>>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="card-footer bg-light py-3 px-4 d-flex justify-content-between align-items-center border-top">
                            <div>
                                <?php if (!$is_locked): ?>
                                    <button type="button" class="btn btn-outline-primary btn-sm fw-bold rounded-pill px-3" onclick="addCustomMaterialRow()">
                                        <i class="bi bi-plus-circle-fill me-1"></i> THÊM NGUYÊN LIỆU PHÁT SINH
                                    </button>
                                <?php endif; ?>
                            </div>
                            
                            <div>
                                <?php if (!$is_locked): ?>
                                    <button type="submit" id="btn_submit_post" class="btn btn-danger btn-sm fw-bold rounded-pill px-5 shadow">
                                        <i class="bi bi-shield-fill-check me-1.5"></i> PHÊ DUYỆT & XUẤT KHO CHÍNH THỨC
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary btn-sm fw-bold rounded-pill px-4 text-uppercase" disabled>
                                        <i class="bi bi-lock-fill me-1"></i> Thẻ kho mẻ nấu đã đóng vết vĩnh viễn
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<script>
const allMaterials = <?= $materials_json ?>;

function openCombo(input) {
    document.querySelectorAll('.combo-dropdown').forEach(d => d.style.display = 'none');
    const container = input.closest('.combo-container');
    const dropdown = container.querySelector('.combo-dropdown');
    renderDropdownItems(dropdown, allMaterials, input);
    dropdown.style.display = 'block';
}

function renderDropdownItems(dropdown, list, input) {
    dropdown.innerHTML = '';
    const container = input.closest('.combo-container');
    const hiddenInput = container.querySelector('.hidden-ma-nl');

    if(list.length === 0) {
        dropdown.innerHTML = '<div class="p-2 text-muted text-center small">Không tìm thấy vật tư khớp từ khóa</div>';
        return;
    }

    list.forEach(item => {
        const div = document.createElement('div');
        div.className = 'combo-item';
        div.innerHTML = `<div><strong>[${item.ma_nl}]</strong> - ${item.ten_nl_sx}</div> <span class="stock">Tồn: ${parseFloat(item.so_luong_ton).toLocaleString('vi-VN', {maximumFractionDigits:1})} kg</span>`;
        
        div.addEventListener('click', function() {
            input.value = `[${item.ma_nl}] - ${item.ten_nl_sx}`;
            hiddenInput.value = item.ma_nl;
            dropdown.style.display = 'none';
        });
        dropdown.appendChild(div);
    });
}

function filterCombo(input) {
    const keyword = input.value.toLowerCase().trim();
    const dropdown = input.closest('.combo-container').querySelector('.combo-dropdown');
    
    if(keyword === '') {
        input.closest('.combo-container').querySelector('.hidden-ma-nl').value = '';
    }

    const filtered = allMaterials.filter(item => 
        item.ma_nl.toLowerCase().includes(keyword) || 
        item.ten_nl_sx.toLowerCase().includes(keyword) ||
        `[${item.ma_nl}] - ${item.ten_nl_sx}`.toLowerCase().includes(keyword)
    );

    renderDropdownItems(dropdown, filtered, input);
    dropdown.style.display = 'block';
}

function addCustomMaterialRow() {
    const tbody = document.querySelector('#reviewTable tbody');
    const rowCount = tbody.querySelectorAll('tr').length;
    const nextStt = rowCount + 1;

    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td class="text-center font-monospace text-muted stt-number">${nextStt}</td>
        <td style="overflow: visible;">
            <div class="combo-container">
                <input type="text" 
                       class="form-control form-control-sm combo-input" 
                       value="" 
                       placeholder="Gõ mã hoặc phụ gia điều chỉnh phát sinh..."
                       onfocus="openCombo(this)" 
                       oninput="filterCombo(this)" 
                       autocomplete="off">
                <input type="hidden" class="hidden-ma-nl" name="ma_nl[]" value="">
                <div class="combo-dropdown"></div>
            </div>
            <input type="hidden" name="id_chi_tiet[]" value="0">
        </td>
        <td class="text-end font-monospace fw-bold text-danger pe-3">
            0.00 kg <span class="badge bg-danger-soft text-danger p-1" style="font-size: 9px;">Phát sinh</span>
        </td>
        <td>
            <div class="input-group input-group-sm">
                <input type="number" step="any" min="0" 
                       name="kl_thuc_te[]" 
                       class="form-control form-control-sm input-real font-monospace" 
                       value="0.00">
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeCustomMaterialRow(this)" title="Xóa dòng phát sinh này">
                    <i class="bi bi-trash3-fill"></i>
                </button>
            </div>
        </td>
    `;
    tbody.appendChild(tr);
}

function removeCustomMaterialRow(button) {
    const tr = button.closest('tr');
    tr.remove();
    document.querySelectorAll('#reviewTable tbody tr').forEach((row, index) => {
        row.querySelector('.stt-number').innerText = index + 1;
    });
}

document.addEventListener('click', function(e) {
    if (!e.target.classList.contains('combo-input') && !e.target.closest('.combo-dropdown')) {
        document.querySelectorAll('.combo-dropdown').forEach(d => d.style.display = 'none');
    }
});

document.getElementById('form_post_stock')?.addEventListener('submit', function(e) {
    e.preventDefault(); 

    let valid = true;
    document.querySelectorAll('.input-real').forEach(input => {
        if (input.value === "" || parseFloat(input.value) < 0) {
            alert("⚠️ Hệ thống yêu cầu: Khối lượng thực tế cân nạp bồn không được bỏ trống hoặc nhỏ hơn 0!");
            input.focus();
            valid = false;
        }
    });
    if (!valid) return;

    document.querySelectorAll('.hidden-ma-nl').forEach(input => {
        if (input.value.trim() === "") {
            alert("⚠️ Lỗi nghiệp vụ: Tên nguyên liệu chưa khớp mã danh mục hệ thống. Vui lòng click chọn đích danh dòng vật tư hiển thị trong hộp tìm kiếm!");
            const comboInput = input.closest('.combo-container').querySelector('.combo-input');
            comboInput.focus();
            valid = false;
        }
    });
    if (!valid) return;

    if (confirm("🚀 XÁC NHẬN CHỐT SỐ LIỆU MẺ NẤU AMIBOND:\nBạn chắc chắn khối lượng hóa chất thực cân đã khớp chính xác với nhật ký phân xưởng?\nSau khi bấm OK, hệ thống sẽ thực thi luồng trừ kho và khóa vĩnh viễn chứng từ.")) {
        const btn = document.getElementById('btn_submit_post');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>ĐANG TRỪ KHO VẬT LÝ...';

        let formData = new FormData(this);

        fetch('api_post_final_stock.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                alert("✅ THÀNH CÔNG:\n" + data.message);
                window.location.reload(); 
            } else {
                alert("❌ LỖI TÁC NGHIỆP:\n" + data.message);
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-shield-fill-check me-1.5"></i> PHÊ DUYỆT & XUẤT KHO CHÍNH THỨC';
            }
        })
        .catch(err => {
            alert("❌ Lỗi kết nối máy chủ hoặc vỡ chuỗi dữ liệu: " + err);
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-shield-fill-check me-1.5"></i> PHÊ DUYỆT & XUẤT KHO CHÍNH THỨC';
        });
    }
});
</script>
</body>
</html>