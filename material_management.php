<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Quản Lý Nguyên Liệu Đầu Vào - Master Data (V6.7.6 - Triệt tiêu hoàn toàn lỗi 1452)
 * Vận hành: Cấu trúc lại phương thức truyền nạp dữ liệu chỉnh sửa Form tránh sai lệch mã khóa ngoại.
 */
require 'config.php'; 

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Lấy thông tin người dùng từ Session
$user_fullname = $_SESSION['fullname'] ?? 'Quản trị viên';
$user_role = $_SESSION['role'] ?? '';

// SQL CẬP NHẬT: Thêm cột danh_muc_nl vào câu SELECT và đếm số lượng mã hàng sử dụng NL
$sql = "SELECT id, ma_nl, ten_nl, ten_nl_sx, mo_ta, ma_nhom, ghi_chu_nhom, don_vi_tinh, danh_muc_nl,
        FORMAT(gia_nl, 0, 'vi_VN') as gia_formatted,
        gia_nl,
        (SELECT COUNT(DISTINCT ma_sp) FROM cong_thuc_san_pham WHERE ma_nl = nguyen_lieu.ma_nl) as so_ma_hang
        FROM nguyen_lieu 
        ORDER BY ma_nl ASC";

$materials = $pdo->query($sql)->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <title>Quản Lý Nguyên Liệu - AMIBOND</title>
    <?php include 'head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f1f5f9; color: #334155; }
        #sticky-header {
            background-color: #f8f9fa !important; 
            border-bottom: 1px solid #e2e8f0;
            margin-left: -20px;
            margin-right: -20px;
            padding-left: 20px;
            padding-right: 20px;
            position: sticky; 
            top: 0; 
            z-index: 1020;
        }
        .card-material { border: none; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.02); margin-top: 20px; border: 1px solid #e2e8f0; background: #fff; }
        .table-material thead th { background-color: #f8fafc; font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700; padding: 14px; border-bottom: 2px solid #e2e8f0; text-align: center; }
        .table-material tbody tr:hover { background-color: #f8fafc !important; }
        .table-material tbody td { padding: 14px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; font-size: 13.5px; }
        .italic { font-style: italic; }
        .badge-usage { cursor: pointer; transition: 0.2s; font-size: 10px !important; font-weight: 700; }
        .badge-usage:hover { transform: scale(1.05); filter: brightness(0.9); }
        
        /* Đồng bộ Stylesheet Misa ERP */
        .select-nature { font-weight: 600; padding: 10px 14px; border-radius: 6px; }
        .nature-sx { color: #0369a1 !important; background-color: #f0f9ff !important; }
        .nature-kep { color: #b45309 !important; background-color: #fffbeb !important; }
        .nature-tm { color: #166534 !important; background-color: #f0fdf4 !important; }
        .misa-label { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 5px; display: block; }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div id="sticky-header" class="bg-light pb-3 pt-2">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-uppercase mb-0 text-dark">📦 Danh Mục Nguyên Liệu Gốc</h4>
                <small class="text-muted">Master Data phân hệ kiểm soát vật tư đầu vào</small>
            </div>
            <div>
                <a href="export_material_excel.php" class="btn btn-success px-4 fw-bold me-2" style="border-radius: 8px;">
                    <i class="bi bi-file-earmark-excel me-2"></i>XUẤT EXCEL
                </a>
                <button class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm" onclick="openAddModal()">
                    <i class="bi bi-plus-circle me-2"></i>THÊM NGUYÊN LIỆU
                </button>
            </div>
        </div>

        <div class="row align-items-center">
            <div class="col-md-6 col-lg-4">
                <div class="input-group shadow-sm rounded-pill overflow-hidden border">
                    <span class="input-group-text bg-white border-0 ps-3">
                        <i class="bi bi-search text-muted"></i>
                    </span>
                    <input type="text" id="searchInput" class="form-control border-0 py-2" 
                        placeholder="Tìm nhanh mã hoặc tên hóa chất...">
                </div>
            </div>
            <div class="col-md-6 col-lg-8 text-md-end mt-2 mt-md-0">
                <span class="text-muted small fw-semibold">Danh mục hiển thị: <b id="visible_count" class="text-primary"><?= count($materials) ?></b> / <?= count($materials) ?> loại vật tư</span>
            </div>
        </div>
    </div>

    <div class="card card-material overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-material text-center" id="nlMasterTable">
                <thead>
                    <tr>
                        <th class="text-start ps-4" style="width: 15%;">Mã NL</th>
                        <th class="text-start" style="width: 30%;">Tên (Kinh doanh / Phân xưởng sản xuất)</th>
                        <th style="width: 15%;">Nhóm NL</th>
                        <th style="width: 20%;">Tính Chất Điều Tiết</th>
                        <th style="width: 8%;">ĐVT</th>
                        <th style="width: 10%;">Giá Nhập Cơ Sở</th>
                        <th class="pe-4 text-end" style="width: 7%;">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($materials as $m): 
                        // Encode an toàn dữ liệu hàng hóa tránh lỗi ký tự đặc biệt phá vỡ cấu trúc HTML/JS
                        $m_json = htmlspecialchars(json_encode($m, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr id="row-<?= $m['ma_nl'] ?>" class="material-data-row">
                        <td class="text-start ps-4">
                            <div class="fw-bold text-primary font-monospace m-code"><?= $m['ma_nl'] ?></div>
                            <?php if($m['so_ma_hang'] > 0): ?>
                                <span class="badge bg-info badge-usage" onclick="viewUsage('<?= $m['ma_nl'] ?>', '<?= htmlspecialchars($m['ten_nl']) ?>')">
                                    <i class="bi bi-cpu me-1"></i>Dùng cho <?= $m['so_ma_hang'] ?> mã
                                </span>
                            <?php else: ?>
                                <span class="badge bg-light text-muted border" style="font-size: 10px;">Chưa dùng</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-start m-name-block">
                            <div class="fw-bold text-dark m-name"><?= htmlspecialchars($m['ten_nl']) ?></div>
                            <div class="text-muted small italic m-sx-name">SX: <?= htmlspecialchars($m['ten_nl_sx'] ?: '---') ?></div>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border"><?= htmlspecialchars($m['ma_nhom'] ?: 'N/A') ?></span>
                            <div class="text-muted small" style="font-size: 10px;"><?= htmlspecialchars($m['ghi_chu_nhom'] ?: '') ?></div>
                        </td>
                        <td>
                            <?php 
                                $badge_class = 'bg-secondary text-white';
                                $display_name = 'Chưa thiết lập';
                                if ($m['danh_muc_nl'] === 'SX_THUAN') {
                                    $badge_class = 'bg-info-subtle text-info-emphasis border border-info';
                                    $display_name = '🏭 SẢN XUẤT THUẦN';
                                } elseif ($m['danh_muc_nl'] === 'SX_THUONG_MAI') {
                                    $badge_class = 'bg-warning-subtle text-warning-emphasis border border-warning';
                                    $display_name = '🔄 ĐỊNH MỨC KÉP';
                                } elseif ($m['danh_muc_nl'] === 'THUONG_MAI_THUAN') {
                                    $badge_class = 'bg-success-subtle text-success-emphasis border border-success';
                                    $display_name = '🛒 THƯƠNG MẠI THUẦN';
                                }
                            ?>
                            <span class="badge <?= $badge_class ?>"><?= $display_name ?></span>
                        </td>
                        <td><span class="badge bg-light text-dark border font-monospace"><?= htmlspecialchars($m['don_vi_tinh']) ?></span></td>
                        <td class="fw-bold text-danger text-end pe-3 font-monospace">
                            <?= $m['gia_formatted'] ?> <small class="text-muted" style="font-weight:normal; font-size:10px;">đ</small>
                        </td>
                        <td class="pe-4 text-end">
                            <div class="btn-group shadow-sm">
                                <button class="btn btn-sm btn-white border btn-edit-misa" data-material="<?= $m_json ?>" title="Sửa cấu hình">
                                    <i class="bi bi-pencil-square text-primary"></i>
                                </button>
                                <button class="btn btn-sm btn-white border" onclick="deleteMaterial('<?= $m['ma_nl'] ?>')" title="Xóa vĩnh viễn">
                                    <i class="bi bi-trash text-danger"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <tr id="noResultsRow" class="d-none">
                        <td colspan="7" class="p-5 text-muted fw-semibold bg-white">
                            <i class="bi bi-search-heart fs-3 d-block mb-2 text-warning"></i>
                            Không tìm thấy bất kỳ mã hóa chất nào phù hợp với từ khóa!
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- FORM MODAL THÊM / SỬA HỒ SƠ -->
<div class="modal fade" id="materialModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form id="materialForm" class="modal-content border-0 shadow-lg" autocomplete="off">
            <div class="modal-header border-0 pt-4 px-4">
                <h5 class="modal-title fw-bold text-primary" id="modalTitle">Nguyên Liệu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4">
                <input type="hidden" name="action" id="modalAction" value="add">
                <input type="hidden" name="old_ma_nl" id="m_old_ma_nl">

                <div class="row g-3">
                    <!-- LOẠI HÌNH ĐIỀU TIẾT VẬT TƯ -->
                    <div class="col-12">
                        <label class="misa-label"><i class="bi bi-tags-fill me-1 text-primary"></i> Tính Chất Nghiệp Vụ Kho (*)</label>
                        <select name="danh_muc_nl" id="m_loai_hinh_dieu_tiet" class="form-select border-2 select-nature border-primary" onchange="updateSelectColor(this)" required>
                            <option value="" class="text-secondary">-- Chọn loại hình điều tiết vật tư --</option>
                            <option value="SX_THUAN" class="nature-sx">🏭 PHỤC VỤ SẢN XUẤT THUẦN (Chỉ nằm ở kho thô)</option>
                            <option value="SX_THUONG_MAI" class="nature-kep">🔄 ĐỊNH MỨC KÉP (Vừa Sản Xuất + Vừa Thương Mại Gương Soi)</option>
                            <option value="THUONG_MAI_THUAN" class="nature-tm">🛒 HÀNG THƯƠNG MẠI THUẦN (Xuất dịch chuyển dứt điểm)</option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-primary">Mã Nguyên Liệu / Hóa Chất (*)</label>
                        <input type="text" name="ma_nl" id="m_ma_nl" class="form-control border-2 fw-bold" required style="text-transform: uppercase;">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Tên NL (KT / Hóa đơn) (*)</label>
                        <input type="text" name="ten_nl" id="m_ten_nl" class="form-control border-2 fw-semibold" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Tên Sản Xuất (Tên tại xưởng):</label>
                        <input type="text" name="ten_nl_sx" id="m_ten_nl_sx" class="form-control border-2">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Thuộc Mã Nhóm:</label>
                        <input type="text" name="ma_nhom" id="m_ma_nhom" class="form-control border-2" style="text-transform: uppercase;">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Diễn giải tên nhóm vật tư:</label>
                        <input type="text" name="ghi_chu_nhom" id="m_ghi_chu_nhom" class="form-control border-2">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label text-danger fw-bold">Giá Nhập Cơ Sở (VNĐ / kg)</label>
                        <input type="number" name="gia_nl" id="m_gia_nl" class="form-control form-control-lg border-2 border-danger text-danger fw-bold" placeholder="0" min="0">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Đơn Vị Tính Mặc Định:</label>
                        <input type="text" name="don_vi_tinh" id="m_don_vi_tinh" class="form-control border-2 text-center font-monospace fw-bold" value="kg" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold">Thông Số Kỹ Thuật & Hướng Dẫn Lưu Kho:</label>
                        <textarea name="mo_ta" id="m_mo_ta" class="form-control border-2" rows="3" placeholder="Nhập pH tiêu chuẩn, độ nhớt, hạn sử dụng..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pb-4 px-4">
                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Hủy</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow">XÁC NHẬN LƯU</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL XEM CHI TIẾT SỬ DỤNG KEO -->
<div class="modal fade" id="usageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0 pt-4 px-4">
                <h5 class="modal-title fw-bold text-primary"><i class="bi bi-search-heart me-2"></i>Danh sách mã hàng sử dụng</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body px-4 pb-4">
                <p class="small text-muted mb-3">Nguyên liệu: <b id="usage_name" class="text-dark"></b></p>
                <div id="usage_list" class="list-group list-group-flush border rounded-3 overflow-hidden"></div>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
var mModal;
var uModal;

// --- ĐỒNG BỘ CƠ CHẾ CACHE TEXT SEARCH CHỐNG TREO BỘ NHỚ ---
document.addEventListener("DOMContentLoaded", function() {
    var modalElement = document.getElementById('materialModal');
    if (modalElement) mModal = new bootstrap.Modal(modalElement);

    var usageElement = document.getElementById('usageModal');
    if (usageElement) uModal = new bootstrap.Modal(usageElement);

    // Ủy quyền sự kiện (Event Delegation) tránh lỗi rò rỉ dữ liệu qua thuộc tính inline HTML
    document.querySelectorAll('.btn-edit-misa').forEach(btn => {
        btn.addEventListener('click', function() {
            try {
                const rawData = this.getAttribute('data-material');
                const data = JSON.parse(rawData);
                editMaterial(data);
            } catch (error) {
                alert("Lỗi tải thông tin nguyên liệu chỉnh sửa!");
            }
        });
    });

    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        let searchCache = [];
        let debounceTimer = null;

        const rows = document.querySelectorAll('#nlMasterTable tbody .material-data-row');
        rows.forEach(row => {
            const codeEl = row.querySelector('.m-code');
            const nameEl = row.querySelector('.m-name');
            const sxNameEl = row.querySelector('.m-sx-name');

            const codeText = codeEl ? codeEl.textContent.toLowerCase().trim() : '';
            const nameText = nameEl ? nameEl.textContent.toLowerCase().trim() : '';
            const sxNameText = sxNameEl ? sxNameEl.textContent.toLowerCase().trim() : '';

            searchCache.push({
                element: row,
                searchString: codeText + ' ' + nameText + ' ' + sxNameText
            });
        });

        searchInput.addEventListener('input', function() {
            clearTimeout(debounceTimer);
            
            debounceTimer = setTimeout(() => {
                const value = searchInput.value.toLowerCase().trim();
                let visibleCount = 0;
                const noResults = document.getElementById('noResultsRow');

                searchCache.forEach(item => {
                    if (value === "" || item.searchString.includes(value)) {
                        item.element.classList.remove('d-none');
                        visibleCount++;
                    } else {
                        item.element.classList.add('d-none');
                    }
                });

                document.getElementById('visible_count').innerText = visibleCount;
                if (visibleCount === 0) {
                    if (noResults) noResults.classList.remove('d-none');
                } else {
                    if (noResults) noResults.classList.add('d-none');
                }
            }, 150);
        });
    }
});

// Hàm thay đổi màu nền ô Select động theo phong cách ERP
function updateSelectColor(selectElement) {
    const value = selectElement.value;
    selectElement.classList.remove('border-primary', 'text-primary', 'nature-sx', 'nature-kep', 'nature-tm');
    
    if (value === 'SX_THUAN') {
        selectElement.classList.add('nature-sx');
    } else if (value === 'SX_THUONG_MAI') {
        selectElement.classList.add('nature-kep');
    } else if (value === 'THUONG_MAI_THUAN') {
        selectElement.classList.add('nature-tm');
    } else {
        selectElement.classList.add('border-primary', 'text-primary');
    }
}

function viewUsage(ma_nl, ten_nl) {
    document.getElementById('usage_name').innerText = ma_nl + " - " + ten_nl;
    const usageList = document.getElementById('usage_list');
    usageList.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary"></div></div>';
    uModal.show();

    fetch('api_get_material_usage.php?ma_nl=' + encodeURIComponent(ma_nl))
    .then(res => res.json())
    .then(data => {
        let html = '';
        if(data.length > 0) {
            data.forEach(item => {
                html += `
                <a href="recipe_detail.php?ma_sp=${item.ma_sp}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <div>
                        <div class="fw-bold text-dark">${item.ma_sp}</div>
                        <small class="text-muted" style="font-size:11px;">${item.ten_sp}</small>
                    </div>
                    <span class="badge bg-primary rounded-pill">v.${item.phien_ban}</span>
                </a>`;
            });
        } else {
            html = '<div class="list-group-item text-center text-muted py-3">Không có dữ liệu sử dụng.</div>';
        }
        usageList.innerHTML = html;
    });
}

document.getElementById('materialForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    const action = document.getElementById('modalAction').value;
    const oldMa = document.getElementById('m_old_ma_nl').value;
    const newMa = document.getElementById('m_ma_nl').value;

    if (action === 'edit' && oldMa !== newMa && oldMa !== "") {
        if (!confirm(`Bạn đang thay đổi mã NL từ [${oldMa}] sang [${newMa}]. Tất cả công thức liên quan sẽ bị ảnh hưởng. Tiếp tục?`)) {
            return;
        }
    }

    fetch('api_material_action.php', { method: 'POST', body: formData })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert("Lỗi hạch toán: " + data.message);
        }
    })
    .catch(err => alert("Lỗi kết nối server!"));
});

function openAddModal() {
    document.getElementById('modalTitle').innerText = "Thêm Nguyên Liệu Mới";
    document.getElementById('modalAction').value = "add";
    document.getElementById('m_old_ma_nl').value = "";
    document.getElementById('materialForm').reset();
    document.getElementById('m_ma_nl').readOnly = false;
    document.getElementById('m_don_vi_tinh').value = "kg";
    
    const selectType = document.getElementById('m_loai_hinh_dieu_tiet');
    selectType.value = "";
    updateSelectColor(selectType);
    
    if(mModal) mModal.show();
}

function editMaterial(data) {
    document.getElementById('modalTitle').innerText = "Chỉnh Sửa Nguyên Liệu";
    document.getElementById('modalAction').value = "edit";
    document.getElementById('m_old_ma_nl').value = data.ma_nl;
    document.getElementById('m_ma_nl').value = data.ma_nl;
    document.getElementById('m_ma_nl').readOnly = false;
    document.getElementById('m_ten_nl').value = data.ten_nl || '';
    document.getElementById('m_ten_nl_sx').value = data.ten_nl_sx || '';
    document.getElementById('m_mo_ta').value = data.mo_ta || '';
    
    document.getElementById('m_ma_nhom').value = data.ma_nhom || '';
    document.getElementById('m_ghi_chu_nhom').value = data.ghi_chu_nhom || '';
    document.getElementById('m_don_vi_tinh').value = data.don_vi_tinh || 'kg';

    const selectType = document.getElementById('m_loai_hinh_dieu_tiet');
    if (data.danh_muc_nl === 'SX_THUAN' || data.danh_muc_nl === 'SX_THUONG_MAI' || data.danh_muc_nl === 'THUONG_MAI_THUAN') {
        selectType.value = data.danh_muc_nl;
    } else {
        selectType.value = "";
    }
    updateSelectColor(selectType);

    if (data.gia_nl) {
        document.getElementById('m_gia_nl').value = Math.round(data.gia_nl);
    } else {
        document.getElementById('m_gia_nl').value = 0;
    }
    if(mModal) mModal.show();
}

function deleteMaterial(ma) {
    if(!confirm('Xác nhận xóa vĩnh viễn mã nguyên liệu: ' + ma + '?')) return;
    const params = new URLSearchParams();
    params.append('action', 'delete');
    params.append('ma_nl', ma);
    
    fetch('api_material_action.php', { method: 'POST', body: params })
    .then(res => res.json())
    .then(data => {
        if(data.success) {
            var row = document.getElementById('row-' + ma);
            if(row) row.remove();
            const visibleCountEl = document.getElementById('visible_count');
            if(visibleCountEl) {
                let currentCount = parseInt(visibleCountEl.innerText) || 0;
                if(currentCount > 0) visibleCountEl.innerText = currentCount - 1;
            }
        } else {
            alert(data.message);
        }
    })
    .catch(err => alert("Lỗi kết nối!"));
}
</script>
<?php include 'modal_add_product.php'; ?>
</body>
</html>