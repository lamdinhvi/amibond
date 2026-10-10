<?php 
require 'config.php'; 
require 'ProductController.php';
$controller = new ProductController($pdo);

$ma_sp = $_GET['ma_sp'] ?? '';

// Lấy URL trang trước đó để sau khi lưu/cập nhật sẽ quay lại đúng trang đó
$redirect_url = $_SERVER['HTTP_REFERER'] ?? 'index.php';

// 1. Lấy danh sách các phiên bản
$stmt_versions = $pdo->prepare("SELECT phien_ban, ngay_tao_ct, is_default,
                                MAX(do_nhot_muc_tieu) as visco,
                                MAX(ph_yeu_cau) as ph_muc_tieu,
                                MAX(ten_phien_ban) as ten_v 
                                FROM cong_thuc_san_pham WHERE ma_sp = ? 
                                GROUP BY phien_ban ORDER BY phien_ban DESC");
$stmt_versions->execute([$ma_sp]);
$all_versions = $stmt_versions->fetchAll();

// Xác định trạng thái is_default của phiên bản đang xem
$is_default = 0; 
$version = $_GET['v'] ?? ($all_versions[0]['phien_ban'] ?? null);

if ($version) {
    foreach ($all_versions as $v) {
        if ($v['phien_ban'] == $version) {
            $is_default = $v['is_default'];
            break;
        }
    }
    
    $sql_v = "SELECT ct.*, nl.ten_nl_sx, nl.don_vi_tinh, nl.ma_nhom,
              CASE 
                WHEN nl.ma_nhom = 'BAN_THANH_PHAM' THEN 
                    (SELECT SUM(ct2.thanh_tien) / (SUM(ct2.ti_le_phan_tram) / 100)
                     FROM cong_thuc_san_pham ct2
                     WHERE ct2.ma_sp = nl.ma_sp_lien_ket 
                     AND ct2.phien_ban = nl.phien_ban_lien_ket)
                ELSE 
                    (SELECT g.gia_nl FROM gia_nguyen_lieu g 
                     WHERE g.ma_nl = ct.ma_nl AND g.ngay_ap_dung <= CURDATE() 
                     ORDER BY g.ngay_ap_dung DESC, g.id DESC LIMIT 1)
              END as gia_hien_tai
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
    SELECT n.ma_nl, n.ten_nl_sx, n.ma_nhom,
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
    
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    
    <style>
        .card { border: none; border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .nav-pills-custom .nav-link { color: #666; font-weight: bold; border-radius: 10px; padding: 8px 20px; }
        .nav-pills-custom .nav-link.active { background-color: #0d6efd; color: white; box-shadow: 0 4px 10px rgba(13,110,253,0.3); }
        .table-recipe th { background-color: #f8f9fa; color: #555; font-size: 11px; letter-spacing: 0.5px; }
        
        .select2-container--default .select2-selection--single {
            border: 2px solid #dee2e6 !important;
            height: 38px !important;
            border-radius: 8px !important;
            display: flex;
            align-items: center;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 35px !important;
        }
        .bg-btp { background-color: #fffcf0 !important; }

        #btnSetDefault {
            transition: all 0.3s ease;
        }
        #btnSetDefault:hover {
            background-color: #ffc107;
            color: #000;
            transform: scale(1.05);
        }

        #recipeTable tr .btn-group {
            opacity: 0.3;
            transition: opacity 0.2s;
        }
        #recipeTable tr:hover .btn-group {
            opacity: 1;
        }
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
            <button class="btn btn-white border-end px-3 py-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#offcanvasHistory">
                <i class="bi bi-clock-history me-1 text-primary"></i> Lịch sử (<?= count($all_versions) ?>)
            </button>
            <a href="export_CT_excel.php?ma_sp=<?= urlencode($ma_sp) ?>" class="btn btn-white px-3 py-2">
                <i class="bi bi-file-earmark-excel me-1 text-success"></i> Xuất Excel
            </a>
        </div>
    </div>

    <div class="card shadow border-0 overflow-hidden">
        <div class="card-header bg-dark text-white py-3 border-0 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-uppercase small ls-1"><i class="bi bi-calculator me-2"></i>Chi tiết công thức pha chế</h6>
            <div class="d-flex align-items-center gap-2">
                <?php if($version): ?>
                    <span class="badge bg-primary px-3 py-2">PHIÊN BẢN v.<?= $version ?></span>
                <?php endif; ?>

                <?php if ($is_default == 1): ?>
                    <button class="btn btn-success fw-bold rounded-pill shadow-sm btn-sm px-3" disabled>
                        <i class="bi bi-check-all"></i> BẢN CHÍNH THỨC
                    </button>
                <?php else: ?>
                    <button type="button" id="btnSetDefault" class="btn btn-outline-warning fw-bold rounded-pill shadow-sm btn-sm px-3" 
                            onclick="handleSetDefault('<?= $ma_sp ?>', <?= $version ?>)">
                        <i class="bi bi-star-fill me-1"></i> SỬ DỤNG LÀM CÔNG THỨC CHÍNH
                    </button>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body p-4">
            <form id="recipeForm" action="save_recipe.php" method="POST">
                <input type="hidden" name="ma_sp" value="<?= htmlspecialchars($ma_sp) ?>">
                <!-- THÊM INPUT HIDDEN NÀY ĐỂ ĐIỀU HƯỚNG VỀ TRANG TRƯỚC ĐÓ SAU KHI LƯU -->
                <input type="hidden" name="redirect_url" value="<?= htmlspecialchars($redirect_url, ENT_QUOTES, 'UTF-8') ?>">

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
                            <th width="10%">Thao tác</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php 
                        $rows = !empty($current_recipe) ? $current_recipe : [null];
                        foreach ($rows as $item): 
                        ?>
                        <tr class="<?= ($item && $item['ma_nhom'] == 'BAN_THANH_PHAM') ? 'bg-btp' : '' ?>">
                            <td>
                                <select class="form-select select-nl select2-enable" name="ma_nl[]">
                                    <option value="">-- Chọn NL --</option>
                                    <?php foreach($nl_list as $nl): ?>
                                        <option value="<?= $nl['ma_nl'] ?>" 
                                                data-price="<?= $nl['gia_nl'] ?>" 
                                                <?= ($item && $nl['ma_nl'] == $item['ma_nl']) ? 'selected' : '' ?>>
                                            <?= $nl['ma_nl'] ?> - <?= $nl['ten_nl_sx'] ?>
                                            <?= ($nl['ma_nhom'] == 'BAN_THANH_PHAM') ? ' (BTP)' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <option value="ADD_NEW" class="fw-bold text-primary">+ THÊM MỚI...</option>
                                </select>
                            </td>
                            <td><input type="number" step="0.0001" name="ti_le[]" class="form-control text-center row-percent fw-bold" oninput="syncFromPercent(this)" value="<?= $item ? number_format($item['ti_le_phan_tram'], 4, '.', '') : '' ?>"></td>
                            <td class="col-kg" style="display: none;"><input type="number" step="0.0001" name="khoi_luong_kg[]" class="form-control text-center row-weight border-primary" oninput="syncFromWeight(this)" value="<?= $item ? number_format($item['khoi_luong_kg'], 4, '.', '') : '' ?>"></td>
                            <td><input type="text" name="ghi_chu_nl[]" class="form-control" value="<?= $item ? htmlspecialchars($item['ghi_chu_nl'] ?? '') : '' ?>"></td>
                            <td class="text-center">
                                <div class="btn-group">
                                    <button type="button" class="btn btn-outline-success btn-sm border-0" onclick="insertRow(this)" title="Chèn dòng phía dưới">
                                        <i class="bi bi-plus-square"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm border-0" onclick="removeRow(this)" title="Xóa dòng">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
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
                        <p class="text-muted small mb-0">💡 <b>Lưu phiên bản mới:</b> Tạo số v. tiếp theo.</p>
                        <p class="text-muted small">💡 <b>Cập nhật hiện tại:</b> Ghi đè vào bản v.<?= $version ?>.</p>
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

<!-- Modal Thêm nhanh nguyên liệu -->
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
                                    <div class="col-6"><label class="small fw-bold">Mã NL mới</label><input type="text" id="s_ma_nl" class="form-control form-control-sm"></div>
                                    <div class="col-6"><label class="small fw-bold">Mã nhóm</label><input type="text" id="s_ma_nhom" class="form-control form-control-sm" value="BAN_THANH_PHAM"></div>
                                    <div class="col-12"><label class="small fw-bold">Tên Nguyên Liệu</label><input type="text" id="s_ten_nl" class="form-control form-control-sm"></div>
                                    <div class="col-12"><label class="small fw-bold">Tên NL Sản xuất</label><input type="text" id="s_ten_nl_sx" class="form-control form-control-sm"></div>
                                    <div class="col-12 mt-3"><button type="button" class="btn btn-success w-100 rounded-pill fw-bold" onclick="submitQuickAdd('semi')">XÁC NHẬN TẠO BTP</button></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Lịch sử phiên bản Offcanvas -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="offcanvasHistory" style="width: 400px;">
    <div class="offcanvas-header bg-light border-bottom">
        <h5 class="offcanvas-title fw-bold text-primary"><i class="bi bi-clock-history me-2"></i>LỊCH SỬ PHIÊN BẢN</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body p-0">
        <div class="list-group list-group-flush">
            <?php foreach($all_versions as $v): ?>
                <div class="list-group-item py-3 <?= ($v['phien_ban'] == $version) ? 'bg-primary-subtle border-start border-4 border-primary' : '' ?>">
                    <div class="d-flex justify-content-between align-items-start">
                        <a href="?ma_sp=<?= urlencode($ma_sp) ?>&v=<?=$v['phien_ban'] ?>" class="text-decoration-none text-dark flex-grow-1">
                            <div class="d-flex justify-content-between">
                                <span class="fw-bold">v.<?= $v['phien_ban'] ?></span>
                                <small class="text-muted"><?= date('d/m/Y H:i', strtotime($v['ngay_tao_ct'])) ?></small>
                            </div>
                            <div class="small mt-1 text-secondary"><?= htmlspecialchars($v['ten_v'] ?: 'Phiên bản không tên') ?></div>
                        </a>
                        
                        <?php if ($v['is_default'] != 1): ?>
                            <button class="btn btn-link text-danger p-0 ms-2" 
                                    onclick="confirmDeleteVersion('<?= $ma_sp ?>', <?= $v['phien_ban'] ?>)"
                                    title="Xóa phiên bản này">
                                <i class="bi bi-trash3"></i>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
let currentSelectElement = null;

function initSelect2() {
    $('.select2-enable').select2({
        placeholder: "-- Tìm nhanh nguyên liệu --",
        allowClear: true,
        width: '100%'
    }).on('change', function() {
        if (this.value === "ADD_NEW") {
            currentSelectElement = this;
            const modal = new bootstrap.Modal(document.getElementById('modalQuickAddNL'));
            modal.show();
            $(this).val(null).trigger('change'); 
        } else {
            updateAllBadges();
        }
    });
}

$(document).ready(function() {
    initSelect2();
    updateAllBadges();
});

function addRow() {
    const lastRow = $('#recipeTable tbody tr:last');
    insertRow(lastRow.find('.btn-outline-success')); 
}

function removeRow(btn) {
    if(document.querySelectorAll('#recipeTable tbody tr').length > 1) {
        btn.closest('tr').remove();
        updateAllBadges();
    }
}

function insertRow(btn) {
    const currentRow = $(btn).closest('tr');
    const isWeightVisible = $('.col-kg').is(':visible');
    const displayStyle = isWeightVisible ? '' : 'display: none;';

    const newRow = `
        <tr>
            <td>
                <select class="form-select select-nl select2-enable" name="ma_nl[]">
                    <option value="">-- Chọn NL --</option>
                    <?php foreach($nl_list as $nl): ?>
                        <option value="<?= $nl['ma_nl'] ?>" data-price="<?= $nl['gia_nl'] ?>">
                            <?= $nl['ma_nl'] ?> - <?= $nl['ten_nl_sx'] ?>
                            <?= ($nl['ma_nhom'] == 'BAN_THANH_PHAM') ? ' (BTP)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                    <option value="ADD_NEW" class="fw-bold text-primary">+ THÊM MỚI...</option>
                </select>
            </td>
            <td><input type="number" step="0.0001" name="ti_le[]" class="form-control text-center row-percent fw-bold" oninput="syncFromPercent(this)"></td>
            <td class="col-kg" style="${displayStyle}">
                <input type="number" step="0.0001" name="khoi_luong_kg[]" class="form-control text-center row-weight border-primary" oninput="syncFromWeight(this)">
            </td>
            <td><input type="text" name="ghi_chu_nl[]" class="form-control"></td>
            <td class="text-center">
                <div class="btn-group">
                    <button type="button" class="btn btn-outline-success btn-sm border-0" onclick="insertRow(this)" title="Chèn dòng phía dưới">
                        <i class="bi bi-plus-square"></i>
                    </button>
                    <button type="button" class="btn btn-outline-danger btn-sm border-0" onclick="removeRow(this)" title="Xóa dòng">
                        <i class="bi bi-trash"></i>
                    </button>
                </div>
            </td>
        </tr>`;

    const $newRow =$(newRow);
    currentRow.after($newRow);

    $newRow.find('.select2-enable').select2({
        placeholder: "-- Tìm nhanh nguyên liệu --",
        allowClear: true,
        width: '100%'
    }).on('change', function() {
        if (this.value === "ADD_NEW") {
            currentSelectElement = this;
            const modal = new bootstrap.Modal(document.getElementById('modalQuickAddNL'));
            modal.show();
            $(this).val(null).trigger('change'); 
        } else {
            updateAllBadges();
        }
    });

    updateAllBadges();
}

function updateAllBadges() {
    let totalP = 0, totalW = 0;
    document.querySelectorAll('.row-percent').forEach(i => totalP += parseFloat(i.value) || 0);
    document.querySelectorAll('.row-weight').forEach(i => totalW += parseFloat(i.value) || 0);

    const pBadge = document.getElementById('percentBadge');
    const wBadge = document.getElementById('weightBadge');
    const saveBtn = document.getElementById('saveBtn');

    const isPercentOk = Math.abs(totalP - 100) <= 0.01;
    pBadge.innerText = `Tổng tỉ lệ: ${totalP.toFixed(4)}%`;

    if (isPercentOk) {
        pBadge.className = "badge bg-success fs-6 rounded-pill px-4 py-2 shadow-sm";
        saveBtn.disabled = false;
    } else {
        pBadge.className = "badge bg-danger fs-6 rounded-pill px-4 py-2 shadow-sm";
        saveBtn.disabled = (totalW > 0) ? false : true;
    }
    
    if(wBadge) wBadge.innerText = `Tổng mẻ: ${totalW.toFixed(4)} kg`;
}

function syncFromPercent(el) { updateAllBadges(); }

function syncFromWeight(el) {
    const rows = document.querySelectorAll('#recipeTable tbody tr');
    let totalWeight = 0;
    rows.forEach(r => totalWeight += parseFloat(r.querySelector('.row-weight').value) || 0);
    if (totalWeight > 0) {
        rows.forEach(r => {
            const w = parseFloat(r.querySelector('.row-weight').value) || 0;
            const p = r.querySelector('.row-percent');
            if (p) p.value = ((w / totalWeight) * 100).toFixed(4);
        });
    }
    updateAllBadges();
}

function toggleWeightColumn() {
    const isChecked = document.getElementById('modeFixedWeight').checked;
    document.querySelectorAll('.col-kg').forEach(col => col.style.display = isChecked ? 'table-cell' : 'none');
    updateAllBadges();
}

function fetchVersions(maSp) {
    if(!maSp) return;
    fetch('api_get_product_versions.php?ma_sp=' + maSp)
    .then(res => res.json())
    .then(data => {
        const sel = document.getElementById('q_phien_ban_origin');
        sel.innerHTML = '<option value="">-- Chọn phiên bản --</option>';
        data.forEach(v => sel.add(new Option(`v.${v.phien_ban} - ${v.ten_phien_ban || 'Không tên'}`, v.phien_ban)));
        document.getElementById('semiDetailsForm').style.display = 'block';
    });
}

function suggestSemiInfo() {
    const spSel = document.getElementById('q_ma_sp_origin');
    const vSel = document.getElementById('q_phien_ban_origin');
    if(!vSel.value) return;
    const maSp = spSel.value;
    const tenSp = spSel.options[spSel.selectedIndex].dataset.name;
    const ver = vSel.value;
    document.getElementById('s_ma_nl').value = `WIP-${maSp}-V${ver}`;
    document.getElementById('s_ten_nl').value = `${tenSp} (v.${ver})`;
    document.getElementById('s_ten_nl_sx').value = `${tenSp} (v.${ver})`;
}

function submitQuickAdd(type) {
    let data = (type === 'raw') ? {
        type: 'RAW',
        ma_nl: $('#q_ma_nl').val(),
        ma_nhom: $('#q_ma_nhom').val(),
        ten_nl: $('#q_ten_nl').val(),
        ten_nl_sx: $('#q_ten_nl_sx').val(),
        don_vi: $('#q_dvt').val() || 'kg',
        gia_nl: $('#q_gia_nl').val() || 0
    } : {
        type: 'SEMI',
        ma_nl: $('#s_ma_nl').val(),
        ma_nhom: $('#s_ma_nhom').val(),
        ten_nl: $('#s_ten_nl').val(),
        ten_nl_sx: $('#s_ten_nl_sx').val(),
        ma_sp_lien_ket: $('#q_ma_sp_origin').val(),
        phien_ban_lien_ket: $('#q_phien_ban_origin').val(),
        don_vi: 'kg', gia_nl: 0
    };

    fetch('api_quick_add_nl.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    })
    .then(res => res.json())
    .then(result => {
        if (result.success) {
            $('.select-nl').each(function() {
                const opt = new Option(`${data.ma_nl} - ${data.ten_nl}`, data.ma_nl);
                $(this).find('option:last').before(opt);
            });
            if (currentSelectElement) $(currentSelectElement).val(data.ma_nl).trigger('change');
            bootstrap.Modal.getInstance(document.getElementById('modalQuickAddNL')).hide();
        } else {
            alert(result.message);
        }
    });
}

function submitRecipe(mode) {
    document.getElementById('save_mode').value = mode;
    if (mode === 'update' && !confirm("Bạn có chắc chắn muốn GHI ĐÈ vào phiên bản v.<?= $version ?> hiện tại?")) return;
    document.getElementById('recipeForm').submit();
}

function handleSetDefault(maSp, phienBan) {
    if (!confirm("Bạn có chắc chắn muốn dùng bản v." + phienBan + " làm bản chính thức không?")) {
        return;
    }

    const btn = document.getElementById('btnSetDefault');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Đang lưu...';
    }

    $.ajax({
        url: 'api_set_default_formula.php',
        type: 'POST',
        data: {
            ma_sp: maSp,
            phien_ban: phienBan
        },
        dataType: 'json',
        success: function(res) {
            if (res.success) {
                alert(res.message);
                location.reload();
            } else {
                alert("Lỗi từ hệ thống: " + res.message);
                resetBtn(btn);
            }
        },
        error: function(xhr) {
            alert("Lỗi kết nối hoặc file API có vấn đề.");
            resetBtn(btn);
        }
    });
}

function resetBtn(btn) {
    if (btn) {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-star-fill me-1"></i> SỬ DỤNG LÀM CÔNG THỨC CHÍNH';
    }
}

function confirmDeleteVersion(maSp, version) {
    Swal.fire({
        title: `Xóa phiên bản v.${version}?`,
        text: "Hệ thống sẽ kiểm tra xem bản này đã từng lên lệnh sản xuất chưa. Hành động này không thể hoàn tác!",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#6c757d',
        confirmButtonText: '<i class="bi bi-trash3-fill me-1"></i> Đồng ý xóa',
        cancelButtonText: 'Hủy bỏ',
        reverseButtons: true
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({
                title: 'Đang kiểm tra dữ liệu...',
                html: 'Vui lòng chờ trong giây lát...',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading(); }
            });

            $.ajax({
                url: 'api_delete_version.php',
                type: 'POST',
                data: { ma_sp: maSp, version: version },
                dataType: 'json',
                success: function(res) {
                    if (res.success) {
                        Swal.fire({
                            title: 'Đã xóa!',
                            text: res.message,
                            icon: 'success',
                            confirmButtonColor: '#0d6efd'
                        }).then(() => {
                            window.location.href = `manage_recipe.php?ma_sp=${encodeURIComponent(maSp)}`;
                        });
                    } else {
                        Swal.fire({
                            title: 'Từ chối xóa!',
                            text: res.message,
                            icon: 'error',
                            confirmButtonColor: '#0d6efd'
                        });
                    }
                },
                error: function(xhr) {
                    Swal.fire({
                        title: 'Lỗi hệ thống!',
                        text: 'Không thể kết nối đến máy chủ. Vui lòng kiểm tra lại.',
                        icon: 'error'
                    });
                }
            });
        }
    });
}
</script>
<?php include 'modal_add_product.php'; ?>
</body>
</html>