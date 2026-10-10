<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Chỉnh Sửa Thông Số Kỹ Thuật Danh Mục (V7.3 - MISA SME Standard)
 * Tối ưu: Bổ sung định mức quản trị Kép (Tồn tối thiểu & Tồn tối đa) phòng ngừa rủi ro đọng vốn, đồng bộ dữ liệu hạ tầng vỏ mới.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// 1. Lấy ID sản phẩm cần sửa từ URL chứng từ
$id = $_GET['id'] ?? null;
if (!$id) { header("Location: item_list.php"); exit; }

// 2. Lấy thông tin chi tiết mặt hàng hiện tại để đổ ra Form
$stmt = $pdo->prepare("SELECT * FROM danh_muc_thanh_pham WHERE id = ?");
$stmt->execute([$id]);
$item = $stmt->fetch();

if (!$item) { die("<div class='alert alert-danger m-3 fw-bold'>Lỗi hệ thống: Mặt hàng không tồn tại trên cây danh mục!</div>"); }

// 3. Lấy danh sách sản phẩm mẹ (loại trừ chính nó để tránh vòng lặp cây thư mục vô tận)
$parents = $pdo->prepare("SELECT id, ma_hang, ten_hang FROM danh_muc_thanh_pham WHERE parent_id IS NULL AND id != ? ORDER BY ma_hang ASC");
$parents->execute([$id]);
$parent_list = $parents->fetchAll();

// 4. Gọi dữ liệu bãi vỏ từ bảng kho bao bì độc lập mới
$vattu = $pdo->query("SELECT ma_bb, ten_bb FROM `kho_bao_bi_vattu` ORDER BY ma_bb ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Chỉnh Sửa Hàng Hóa</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { 
            --ami-blue: #0284c7; 
            --ami-amber: #d97706;
            --ami-bg: #f1f5f9; 
            --ami-border: #e2e8f0;
        }
        body { background-color: var(--ami-bg); font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .form-card { border: 1px solid var(--ami-border); border-radius: 14px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); }
        .section-title { font-size: 12px; font-weight: 800; color: var(--ami-blue); text-transform: uppercase; border-bottom: 2px solid #f1f5f9; padding-bottom: 10px; margin-bottom: 25px; letter-spacing: 0.5px; }
        .misa-label { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px; display: block; }
        .input-misa { border: 1px solid #cbd5e1; border-radius: 8px; padding: 11px 14px; width: 100%; font-size: 14px; color: #1e293b; font-weight: 500; }
        .input-misa:focus { border-color: var(--ami-blue); outline: none; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15); }
        .input-misa:disabled { background-color: #f8fafc; color: #94a3b8; cursor: not-allowed; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>

    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-dark mb-1">⚙️ CHỈNH SỬA THÔNG SỐ: <?= htmlspecialchars($item['ma_hang']) ?></h4>
                <small class="text-muted fw-semibold">Thay đổi định mức kỹ thuật chất lỏng tịnh hoặc điều chỉnh biên độ trần - sàn an toàn kho bãi</small>
            </div>
            <a href="item_list.php" class="btn btn-sm btn-outline-secondary fw-bold rounded-3 px-3 py-2"><i class="bi bi-arrow-left"></i> Hủy bỏ quay lại</a>
        </div>

        <form action="item_update.php" method="POST" id="formEditItem">
            <input type="hidden" name="id" value="<?= $item['id'] ?>">

            <div class="card form-card">
                <div class="card-body p-4 p-md-5">
                    
                    <div class="section-title">Phân loại & Định danh cấu hình</div>
                    <div class="row g-4 mb-5">
                        <div class="col-md-4">
                            <label class="misa-label">Cấp bậc phân loại hàng hóa</label>
                            <select name="is_child" id="is_child" class="form-select input-misa fw-bold text-dark" onchange="toggleParentSelect()">
                                <option value="0" <?= $item['parent_id'] == null ? 'selected' : '' ?>>SẢN PHẨM GỐC / BỒN MẸ (BTP)</option>
                                <option value="1" <?= $item['parent_id'] != null ? 'selected' : '' ?>>QUY CÁCH ĐÓNG GÓI / MÃ CON (TP)</option>
                            </select>
                        </div>
                        
                        <div class="col-md-8 <?= $item['parent_id'] == null ? 'd-none' : '' ?>" id="parent_select_div">
                            <label class="misa-label text-primary">Thuộc sản phẩm gốc (Liên kết bồn chứa lỏng mẹ)</label>
                            <select name="parent_id" id="parent_id" class="form-select input-misa fw-semibold">
                                <option value="">-- Chọn sản phẩm mẹ liên kết đối ứng --</option>
                                <?php foreach($parent_list as $p): ?>
                                    <option value="<?= $p['id'] ?>" <?= $item['parent_id'] == $p['id'] ? 'selected' : '' ?>>
                                        <?= $p['ma_hang'] ?> - <?= $p['ten_hang'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="misa-label" id="lbl_ma_hang">Mã mặt hàng (Hạn chế sửa đổi)</label>
                            <input type="text" name="ma_hang" class="form-control input-misa fw-bold text-danger bg-light" value="<?= $item['ma_hang'] ?>" required style="text-transform: uppercase;">
                        </div>
                        
                        <div class="col-md-8">
                            <label class="misa-label" id="lbl_ten_hang">Tên gọi quy cách chi tiết</label>
                            <input type="text" name="ten_hang" class="form-control input-misa fw-semibold" value="<?= htmlspecialchars($item['ten_hang']) ?>" required>
                        </div>
                    </div>

                    <div class="section-title">Thông số định mức kỹ thuật kho</div>
                    <div class="row g-4">
                        <div class="col-md-2">
                            <label class="misa-label">ĐVT Cơ Sở</label>
                            <input type="text" name="don_vi_tinh" class="form-control input-misa text-center fw-bold text-secondary" value="<?= $item['don_vi_tinh'] ?>" required>
                        </div>
                        
                        <div class="col-md-3">
                            <label class="misa-label">Trọng lượng chất lỏng tịnh (KG)</label>
                            <input type="number" step="0.01" name="trong_luong" class="form-control input-misa text-center fw-bold text-success" value="<?= $item['trong_luong'] ?>" required>
                        </div>
                        
                        <div class="col-md-3">
                            <label class="misa-label">Vỏ bao bì tiêu hao đi kèm</label>
                            <select name="ma_bb" id="ma_bb" class="form-select input-misa text-primary fw-semibold">
                                <option value="">-- Không sử dụng vỏ rỗng --</option>
                                <?php foreach($vattu as $vt): ?>
                                    <option value="<?= $vt['ma_bb'] ?>" <?= $item['ma_bb'] == $vt['ma_bb'] ? 'selected' : '' ?>>
                                        <?= $vt['ma_bb'] ?> - <?= $vt['ten_bb'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-2">
                            <label class="misa-label text-warning">Tồn tối thiểu (Min)</label>
                            <input type="number" step="0.01" name="dinh_muc_ton_kho" class="form-control input-misa text-center fw-bold text-warning" value="<?= $item['dinh_muc_ton_kho'] ?>" min="0">
                        </div>

                        <div class="col-md-2">
                            <label class="misa-label text-danger">Tồn tối đa (Max)</label>
                            <input type="number" step="0.01" name="ton_kho_toi_da" class="form-control input-misa text-center fw-bold text-danger" value="<?= isset($item['ton_kho_toi_da']) ? $item['ton_kho_toi_da'] : '0.00' ?>" min="0">
                        </div>
                    </div>

                    <div class="mt-5 pt-4 border-top text-end">
                        <button type="submit" name="btn_update" class="btn btn-warning px-5 py-2.5 text-white rounded-3 fw-bold shadow-sm" style="background-color: var(--ami-amber); border:none;">
                            <i class="bi bi-cloud-check-fill me-2"></i> Xác Nhận Cập Nhật Cấu Hình
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <script>
        function toggleParentSelect() {
            const isChild = document.getElementById('is_child').value;
            const div = document.getElementById('parent_select_div');
            const pSelect = document.getElementById('parent_id');
            const maBb = document.getElementById('ma_bb');
            
            const lblMa = document.getElementById('lbl_ma_hang');
            const lblTen = document.getElementById('lbl_ten_hang');

            if (isChild === "1") {
                div.classList.remove('d-none');
                pSelect.required = true;
                maBb.disabled = false;
                
                lblMa.innerText = "Mã Quy Cách Thương Mại (TP)";
                lblTen.innerText = "Tên Gọi Quy Cách Thương Phẩm";
            } else {
                div.classList.add('d-none');
                pSelect.required = false;
                pSelect.value = "";
                maBb.value = "";
                maBb.disabled = true;
                
                lblMa.innerText = "Mã Bồn Mẹ Chất Lỏng (BTP)";
                lblTen.innerText = "Tên Loại Keo Bán Thành Phẩm";
            }
        }

        window.addEventListener('DOMContentLoaded', (event) => {
            toggleParentSelect();
        });
    </script>
</body>
</html>