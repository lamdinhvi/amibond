<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Khởi Tạo Hàng Hóa & Quy Cách Đóng Gói (V7.7 - MISA SME Standard)
 * Khắc phục: Sửa triệt để lỗi PDOException dựa trên cấu trúc chuẩn xác (id, parent_id, ton_kho_toi_da) từ phpMyAdmin.
 * Tính năng: Mở rộng định mức quản trị Kép (Tồn tối thiểu & Tồn tối đa) kiểm soát tối ưu không gian bãi kho và dòng vốn lưu động.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// 1. Nhận tham số loại hàng từ URL (type = parent: Bồn Mẹ | type = child: Quy Cách Con)
$type = $_GET['type'] ?? ''; 

// 2. [CHUẨN HÓA V7.7]: Sử dụng đúng trường 'id' vật lý và lọc bồn mẹ dựa trên comment quy hoạch của database
$parents = $pdo->query("SELECT id, ma_hang, ten_hang FROM danh_muc_thanh_pham WHERE parent_id IS NULL OR tinh_chat = 'BTP' ORDER BY ma_hang ASC")->fetchAll();

// 3. Gọi danh sách vỏ từ bảng kho bao bì độc lập
$vattu = $pdo->query("SELECT ma_bb, ten_bb FROM `kho_bao_bi_vattu` ORDER BY ma_bb ASC")->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Thêm Mới Hàng Hóa Danh Mục</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { 
            --ami-blue: #0284c7; 
            --ami-bg: #f1f5f9; 
            --ami-border: #e2e8f0;
        }
        body { background-color: var(--ami-bg); font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .form-card { border: 1px solid var(--ami-border); border-radius: 14px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); }
        .misa-label { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px; display: block; letter-spacing: 0.5px; }
        .input-misa { border: 1px solid #cbd5e1; border-radius: 8px; padding: 11px 14px; width: 100%; font-size: 14px; color: #1e293b; font-weight: 500; }
        .input-misa:focus { border-color: var(--ami-blue); outline: none; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15); }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>

    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-dark mb-1">📝 KHỞI TẠO MẶT HÀNG DANH MỤC MỚI</h4>
                <small class="text-muted fw-semibold">Thiết lập thông số kỹ thuật, định mức an toàn tối thiểu và trần quản trị tối đa</small>
            </div>
            <a href="item_list.php" class="btn btn-sm btn-outline-secondary fw-bold rounded-3 px-3 py-2"><i class="bi bi-arrow-left"></i> Quay lại danh sách</a>
        </div>

        <form action="item_process.php" method="POST" id="formAddItem">
            <div class="card form-card p-4 p-md-5">
                <div class="row g-4">
                    
                    <div class="col-md-4">
                        <label class="misa-label">Cấp độ danh mục phân loại</label>
                        <select name="is_child" id="is_child" class="form-select input-misa fw-bold text-dark" onchange="toggleParentSelect()">
                            <option value="0" <?= $type === 'parent' ? 'selected' : '' ?>>SẢN PHẨM GỐC / BỒN MẸ (BTP)</option>
                            <option value="1" <?= $type === 'child' ? 'selected' : '' ?>>QUY CÁCH ĐÓNG GÓI / MÃ CON (TP)</option>
                        </select>
                    </div>

                    <div class="col-md-8 <?= $type === 'child' ? '' : 'd-none' ?>" id="parent_select_div">
                        <label class="misa-label text-primary">Liên kết bồn mẹ đối ứng</label>
                        <select name="parent_id" id="parent_id" class="form-select input-misa fw-semibold">
                            <option value="">-- Chọn bồn mẹ liên kết đối ứng --</option>
                            <?php foreach($parents as $p): ?>
                                <option value="<?= $p['id'] ?>"><?= $p['ma_hang'] ?> - <?= $p['ten_hang'] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="misa-label" id="lbl_ma_hang">Mã Mặt Hàng</label>
                        <input type="text" name="ma_hang" class="form-control input-misa fw-bold text-primary" placeholder="Ví dụ: A3200A0200PS" required style="text-transform: uppercase;">
                    </div>
                    <div class="col-md-8">
                        <label class="misa-label" id="lbl_ten_hang">Tên Gọi Chi Tiết</label>
                        <input type="text" name="ten_hang" class="form-control input-misa fw-semibold" placeholder="Ví dụ: AMIPOL 3200A (Phuy 200kg)" required>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-md-2">
                            <label class="misa-label">ĐVT Hệ Thống</label>
                            <input type="text" name="don_vi_tinh" id="don_vi_tinh" class="form-control input-misa text-center fw-bold text-secondary" value="kg" required placeholder="kg, Can, Phuy...">
                        </div>
                        
                        <div class="col-md-3">
                            <label class="misa-label">Trọng lượng tịnh khối lỏng (KG)</label>
                            <input type="number" step="0.01" name="trong_luong" class="form-control input-misa text-center fw-bold text-success" value="1.00" min="0.01" required>
                        </div>
                        
                        <div class="col-md-3">
                            <label class="misa-label">Khung vỏ bao bì đi kèm</label>
                            <select name="ma_bb" id="ma_bb" class="form-select input-misa text-primary fw-semibold">
                                <option value="">-- Không sử dụng vỏ rỗng --</option>
                                <?php foreach($vattu as $vt): ?>
                                    <option value="<?= $vt['ma_bb'] ?>"><?= $vt['ma_bb'] ?> - <?= $vt['ten_bb'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-2">
                            <label class="misa-label text-warning">Tồn kho tối thiểu (Min)</label>
                            <input type="number" step="0.01" name="dinh_muc_ton_kho" class="form-control input-misa text-center fw-bold text-warning" value="0.00" min="0">
                        </div>

                        <div class="col-md-2">
                            <label class="misa-label text-danger">Tồn kho tối đa (Max)</label>
                            <input type="number" step="0.01" name="ton_kho_toi_da" class="form-control input-misa text-center fw-bold text-danger" value="0.00" min="0">
                        </div>
                    </div>

                    <div class="mt-5 pt-4 border-top text-end">
                        <button type="submit" name="btn_save" class="btn btn-primary px-5 py-2.5 rounded-3 fw-bold shadow-sm" style="background-color: var(--ami-blue); border:none;">
                            <i class="bi bi-cloud-arrow-up-fill me-2"></i> Xác Nhận Lưu Hàng Hóa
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
            const dvt = document.getElementById('don_vi_tinh');
            
            const lblMa = document.getElementById('lbl_ma_hang');
            const lblTen = document.getElementById('lbl_ten_hang');

            if (isChild === "1") {
                div.classList.remove('d-none');
                pSelect.required = true;
                maBb.disabled = false;
                dvt.value = "Can"; 
                
                lblMa.innerText = "Mã Quy Cách Thương Mại (TP)";
                lblTen.innerText = "Tên Gọi Quy Cách Thương Phẩm";
            } else {
                div.classList.add('d-none');
                pSelect.required = false;
                pSelect.value = "";
                maBb.value = "";
                maBb.disabled = true; 
                dvt.value = "kg"; 
                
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