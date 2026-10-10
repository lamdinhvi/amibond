<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Tổng Danh Mục Hàng Hóa & Cân Đối Kho Kép - V11.0 (Bổ sung Kỹ thuật Xóa An Toàn ERP)
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$current_page = basename(__FILE__);

// --- [ENDPOINT AJAX 1]: KIỂM TRA & THỰC THI XÓA MẶT HÀNG AN TOÀN ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_delete_item'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $id_delete = (int)($_POST['id'] ?? 0);
        if ($id_delete <= 0) throw new Exception("ID mặt hàng không hợp lệ!");

        // 1. Lấy thông tin mặt hàng
        $stmt = $pdo->prepare("SELECT id, ma_hang, ten_hang, parent_id FROM danh_muc_thanh_pham WHERE id = ?");
        $stmt->execute([$id_delete]);
        $item = $stmt->fetch();
        if (!$item) throw new Exception("Không tìm thấy mặt hàng cần xóa!");

        $ma_hang = $item['ma_hang'];

        // 2. Kiểm tra nếu là BTP Mẹ: Có quy cách con đang thuộc về nó không?
        if ($item['parent_id'] === null) {
            $stmt_child = $pdo->prepare("SELECT COUNT(*) FROM danh_muc_thanh_pham WHERE parent_id = ?");
            $stmt_child->execute([$id_delete]);
            if ($stmt_child->fetchColumn() > 0) {
                throw new Exception("Không thể xóa Mã BTP Mẹ [{$ma_hang}] vì đang chứa các Quy cách đóng gói con! Vui lòng xóa hoặc di chuyển các mã con trước.");
            }
        }

        // 3. RÀNG BUỘC ERP: Kiểm tra lịch sử giao dịch & Tồn kho
        // a. Tồn kho chi tiết bãi
        $stmt_tk = $pdo->prepare("SELECT SUM(so_kien) FROM kho_thanh_pham_chi_tiet WHERE ma_sp = ?");
        $stmt_tk->execute([$ma_hang]);
        $ton_bai = (float)$stmt_tk->fetchColumn();

        // b. Nhật ký xuất kho
        $stmt_nk_xuat = $pdo->prepare("SELECT COUNT(*) FROM nhat_ky_xuat_kho WHERE ma_sp = ?");
        $stmt_nk_xuat->execute([$ma_hang]);
        $has_xuat = $stmt_nk_xuat->fetchColumn();

        // c. Nhật ký nhập/sản xuất thành phẩm
        $stmt_nk_tp = $pdo->prepare("SELECT COUNT(*) FROM nhat_ky_thanh_pham WHERE ma_sp = ?");
        $stmt_nk_tp->execute([$ma_hang]);
        $has_nhap = $stmt_nk_tp->fetchColumn();

        if ($ton_bai > 0 || $has_xuat > 0 || $has_nhap > 0) {
            // Nếu đã phát sinh giao dịch -> Không được xóa DB -> Khuyên đổi trạng thái
            echo json_encode([
                'status' => 'has_history',
                'msg' => "Mặt hàng [{$ma_hang}] ĐÃ PHÁT SINH GIAO DỊCH (Tồn bãi: {$ton_bai}, Số lần xuất: {$has_xuat}, Số lần nhập: {$has_nhap}).\n\nĐể bảo toàn sổ sách kế toán, hệ thống KHÔNG XÓA VẬT LÝ mà khuyến nghị bạn chuyển trạng thái sang 'TẠM NGƯNG'.",
                'ma_hang' => $ma_hang,
                'id' => $id_delete
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 4. Nếu là hàng hoàn toàn RÁC / MỚI TẠO CHƯA DÙNG -> Cho phép Xóa sạch (DELETE)
        $pdo->beginTransaction();
        
        // Xóa cấu hình công thức sản phẩm liên quan (nếu có)
        $pdo->prepare("DELETE FROM cong_thuc_san_pham WHERE ma_sp = ?")->execute([$ma_hang]);
        // Xóa bảng giá khách hàng liên quan (nếu có)
        $pdo->prepare("DELETE FROM khach_hang_san_pham WHERE ma_sp = ?")->execute([$ma_hang]);
        // Xóa danh mục chính
        $pdo->prepare("DELETE FROM danh_muc_thanh_pham WHERE id = ?")->execute([$id_delete]);

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Đã xóa hoàn toàn mặt hàng [{$ma_hang}] khỏi hệ thống!"], JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- [ENDPOINT AJAX 2]: CHUYỂN TRẠNG THÁI TẠM NGƯNG KHI KHÔNG ĐƯỢC XÓA ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_disable_item'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $id_disable = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE danh_muc_thanh_pham SET trang_thai = 0 WHERE id = ?");
        $stmt->execute([$id_disable]);
        echo json_encode(['status' => 'success', 'msg' => "Đã chuyển trạng thái mặt hàng sang TẠM NGƯNG vận hành!"], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- [ENDPOINT AJAX 3]: LỆNH HOÀN NGUYÊN TỪ DASHBOARD ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_hoan_nguyen'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();

        $ma_tp = trim($_POST['ma_sp'] ?? ''); 
        $ma_lo = trim($_POST['ma_lo'] ?? '');
        $so_luong_xa = (float)($_POST['so_luong'] ?? 0); 
        $ma_phieu = "HN-" . date('ymdHis');

        if (empty($ma_tp) || empty($ma_lo)) throw new Exception("Thông tin chứng từ hoàn nguyên không đầy đủ!");
        if ($so_luong_xa <= 0) throw new Exception("Số lượng xuất xả hoàn nguyên phải lớn hơn 0!");

        $stmt = $pdo->prepare("
            SELECT d.parent_id, p.ma_hang as ma_btp, d.trong_luong, d.ma_bb, ct.so_kien, d.don_vi_tinh
            FROM danh_muc_thanh_pham d
            JOIN kho_thanh_pham_chi_tiet ct ON d.ma_hang = ct.ma_sp
            LEFT JOIN danh_muc_thanh_pham p ON d.parent_id = p.id
            WHERE d.ma_hang = ? AND ct.ma_lo = ? FOR UPDATE
        ");
        $stmt->execute([$ma_tp, $ma_lo]);
        $item = $stmt->fetch();

        if (!$item || (float)$item['so_kien'] < $so_luong_xa) {
            throw new Exception("Số dư tồn bãi pallet của mã [$ma_tp] tại lô [$ma_lo] không đủ để xả!");
        }

        $tong_kg_hoan_nguyen = round($so_luong_xa * (float)$item['trong_luong'], 2);
        $ma_btp_me = $item['ma_btp'];
        $ma_vohop = $item['ma_bb'];

        if (empty($ma_btp_me)) {
            throw new Exception("Mặt hàng quy cách này chưa được gán liên kết bồn lỏng BTP Mẹ!");
        }

        $pdo->prepare("UPDATE kho_thanh_pham_chi_tiet SET so_kien = so_kien - ? WHERE ma_sp = ? AND ma_lo = ?")
            ->execute([$so_luong_xa, $ma_tp, $ma_lo]);

        $pdo->prepare("INSERT INTO ton_kho_btp (ma_btp, so_luong_ton) VALUES (?, ?) ON DUPLICATE KEY UPDATE so_luong_ton = so_luong_ton + ?")
            ->execute([$ma_btp_me, $tong_kg_hoan_nguyen, $tong_kg_hoan_nguyen]);

        if (!empty($ma_vohop)) {
            $pdo->prepare("INSERT INTO kho_bao_bi_vattu (ma_bb, so_luong_ton) VALUES (?, ?) ON DUPLICATE KEY UPDATE so_luong_ton = so_luong_ton + ?")
                ->execute([$ma_vohop, $so_luong_xa, $so_luong_xa]);
            
            $pdo->prepare("INSERT INTO nhat_ky_bao_bi_vattu (ma_phieu, ma_bb, loai_giao_dich, so_luong, ma_tham_chieu, ghi_chu) VALUES (?, ?, 'NHAP_THU_HOI', ?, ?, ?)")
                ->execute([$ma_phieu, $ma_vohop, $so_luong_xa, $ma_lo, "Thu hồi vỏ trống từ lệnh xả hoàn nguyên mã $ma_tp"]);
        }

        $pdo->prepare("INSERT INTO nhat_ky_btp (ma_phieu, ma_btp, ma_lo, loai_gd, so_luong, ghi_chu) VALUES (?, ?, ?, 'HOAN_NGUYEN', ?, ?)")
            ->execute([$ma_phieu, $ma_btp_me, $ma_lo, $tong_kg_hoan_nguyen, "Xả bồn nấu lại từ quy cách thương mại $ma_tp"]);

        $pdo->prepare("INSERT INTO nhat_ky_thanh_pham (ma_phieu, ma_sp, ma_lo, loai_giao_dich, so_luong, ghi_chu) VALUES (?, ?, ?, 'XUAT_XA_BON', ?, ?)")
            ->execute([$ma_phieu, $ma_tp, $ma_lo, $so_luong_xa, "Xuất hủy xả bồn hoàn nguyên keo lỏng"]);

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Hoàn nguyên thành công! Đã bơm ngược $tong_kg_hoan_nguyen KG lỏng về bồn gốc [$ma_btp_me] và thu hồi $so_luong_xa vỏ can rỗng."]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}

// --- SQL TRUY VẤN DỮ LIỆU ---
$sql = "SELECT 
            m.*, 
            COALESCE(m.ton_kho_toi_da, 0.00) AS ton_kho_toi_da,
            CASE 
                WHEN m.parent_id IS NULL THEN m.id
                ELSE m.parent_id
            END as id_nhom_cay,
            
            CASE 
                WHEN (SELECT COUNT(*) FROM ton_kho_btp WHERE ma_btp = m.ma_hang) > 0 THEN 1
                ELSE 0
            END as la_bon_me,
            
            CASE 
                WHEN (SELECT COUNT(*) FROM ton_kho_btp WHERE ma_btp = m.ma_hang) > 0 
                    THEN COALESCE((SELECT so_luong_ton FROM ton_kho_btp WHERE ma_btp = m.ma_hang), 0.00)
                ELSE COALESCE((
                    SELECT SUM(ct.so_kien * m.trong_luong) 
                    FROM kho_thanh_pham_chi_tiet ct 
                    WHERE ct.ma_sp = m.ma_hang
                ), 0.00)
            END as so_luong_ton,
            
            COALESCE((SELECT SUM(ct.so_kien) FROM kho_thanh_pham_chi_tiet ct WHERE ct.ma_sp = m.ma_hang), 0.0) as so_kien_tho,
            (SELECT COUNT(*) FROM danh_muc_thanh_pham WHERE parent_id = m.id) as has_children
        FROM danh_muc_thanh_pham m
        ORDER BY id_nhom_cay ASC, (m.parent_id IS NOT NULL) ASC, m.ma_hang ASC";

$items = $pdo->query($sql)->fetchAll();

$stats = ['total_btp' => 0, 'warning' => 0, 'out' => 0, 'overmax' => 0];

foreach ($items as $item) {
    if ($item['la_bon_me'] == 1) {
        $stats['total_btp']++;
    } else { 
        $stock = (float)$item['so_luong_ton'];
        $min_limit = (float)$item['dinh_muc_ton_kho'];
        $max_limit = (float)$item['ton_kho_toi_da'];

        if ($stock <= 0) $stats['out']++;
        elseif ($stock < $min_limit) $stats['warning']++;
        elseif ($max_limit > 0 && $stock > $max_limit) $stats['overmax']++; 
    }
}

$all_batches = $pdo->query("SELECT ma_sp, ma_lo, so_kien FROM kho_thanh_pham_chi_tiet WHERE so_kien > 0")->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Quản lý hàng hóa</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --misa-blue: #0284c7; --misa-teal: #0d9488; --misa-green: #10b981; --misa-bg: #f1f5f9; --misa-border: #e2e8f0; }
        body { background: var(--misa-bg); font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; transition: 0.3s; }
        .stat-box { border: 1px solid var(--misa-border); border-radius: 12px; padding: 22px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); transition: 0.3s; border-left: 5px solid transparent; cursor: pointer; }
        .stat-box:hover { transform: translateY(-2px); box-shadow: 0 10px 15px -3px rgba(0,0,0,0.05); }
        .stat-box.primary { border-left-color: var(--misa-blue); }
        .stat-box.warning { border-left-color: #f59e0b; }
        .stat-box.danger { border-left-color: #ef4444; }
        .stat-box.overmax { border-left-color: #8b5cf6; } 
        .stat-number { font-size: 2.2rem; font-weight: 800; line-height: 1; }
        .misa-table-container { background: #fff; border: 1px solid var(--misa-border); border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.02); overflow: hidden; }
        .table-misa thead th { background: #f8fafc; color: #64748b; font-weight: 700; text-transform: uppercase; font-size: 11px; padding: 16px; border-bottom: 2px solid var(--misa-border); text-align: center; }
        .table-misa tbody tr { isolation: isolate; } 
        .table-misa tbody tr:hover { background-color: #f8fafc !important; }
        .table-misa tbody td { padding: 14px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; font-size: 13.5px; }
        
        .row-parent { background: #ffffff; font-weight: 700; color: #1e293b; }
        .row-child { background: #fcfcfd; color: #475569; }
        
        .tree-node { padding-left: 45px !important; position: relative; text-align: left !important; }
        .tree-node::before { 
            content: ""; position: absolute; left: 22px; top: -15px; bottom: 50%; width: 14px; 
            border-left: 2px solid #cbd5e1; border-bottom: 2px solid #cbd5e1; border-bottom-left-radius: 4px; 
            z-index: 10; pointer-events: none;
        }
        .badge-nature { padding: 4px 8px; border-radius: 6px; font-weight: 700; font-size: 10px; text-transform: uppercase; }
        .nature-btp { background: #ccfbf1; color: #0f766e; }
        .nature-tp { background: #e0f2fe; color: #0369a1; }
        
        .stock-negative { color: #ef4444; font-weight: 800; background: #fef2f2; padding: 2px 6px; border-radius: 4px; }
        .stock-warning { color: #d97706; font-weight: 700; background: #fffbeb; padding: 2px 6px; border-radius: 4px; }
        .stock-overmax { color: #6d28d9; font-weight: 800; background: #f5f3ff; padding: 2px 6px; border-radius: 4px; } 
        .stock-normal { color: #10b981; font-weight: 700; }
        .action-link { color: var(--misa-blue); font-weight: 600; text-decoration: none; font-size: 13px; cursor: pointer; }
        .action-link:hover { text-decoration: underline; color: #0369a1; }
        .btn-filter-misa.active { background: #0f172a !important; color: #fff !important; border-color: #0f172a !important; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>

    <div class="main-content">
        <!-- STATS DASHBOARD -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="stat-box primary d-flex align-items-center justify-content-between" onclick="filterByUrgency('ALL')">
                    <div>
                        <span class="text-muted small fw-bold text-uppercase d-block mb-1">Mã Bồn BTP</span>
                        <h3 class="stat-number text-primary mb-0"><?= $stats['total_btp'] ?> <small class="fs-6 text-muted font-normal">mã</small></h3>
                    </div>
                    <div class="p-3 rounded-3 text-primary" style="background:#f1f5f9;"><i class="bi bi-moisture fs-3"></i></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-box warning d-flex align-items-center justify-content-between" onclick="filterByUrgency('WARNING')">
                    <div>
                        <span class="text-muted small fw-bold text-uppercase d-block mb-1">Dưới Tồn Tối Thiểu</span>
                        <h3 class="stat-number text-warning mb-0"><?= $stats['warning'] ?> <small class="fs-6 text-muted font-normal">mã hụt</small></h3>
                    </div>
                    <div class="p-3 rounded-3 text-warning" style="background:#fffbeb;"><i class="bi bi-exclamation-circle fs-3"></i></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-box danger d-flex align-items-center justify-content-between" onclick="filterByUrgency('OUT')">
                    <div>
                        <span class="text-muted small fw-bold text-uppercase d-block mb-1">Quy Cách Cạn Kho</span>
                        <h3 class="stat-number text-danger mb-0"><?= $stats['out'] ?> <small class="fs-6 text-muted font-normal">mã rỗng</small></h3>
                    </div>
                    <div class="p-3 rounded-3 text-danger" style="background:#fef2f2;"><i class="bi bi-slash-circle fs-3"></i></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-box overmax d-flex align-items-center justify-content-between" onclick="filterByUrgency('OVERMAX')">
                    <div>
                        <span class="text-muted small fw-bold text-uppercase d-block mb-1">Vượt Tồn Tối Đa</span>
                        <h3 class="stat-number mb-0" style="color:#8b5cf6;"><?= $stats['overmax'] ?> <small class="fs-6 text-muted font-normal">mã tràn</small></h3>
                    </div>
                    <div class="p-3 rounded-3" style="background:#f5f3ff; color:#8b5cf6;"><i class="bi bi-graph-up-arrow fs-3"></i></div>
                </div>
            </div>
        </div>

        <!-- TOOLBAR & SEARCH -->
        <div class="d-flex justify-content-between align-items-center mb-4 bg-white p-3 rounded-3 border flex-wrap gap-3">
            <div class="d-flex gap-2 align-items-center">
                <div class="input-group" style="width: 260px;">
                    <span class="input-group-text bg-light border-0"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="misaSearch" class="form-control bg-light border-0 shadow-none ps-1" placeholder="Tìm mã hàng, tên keo...">
                </div>
                <button class="btn btn-sm btn-outline-secondary btn-filter-misa active px-2 rounded-2" id="filter-all" onclick="filterByUrgency('ALL')">Tất cả</button>
                <button class="btn btn-sm btn-outline-warning btn-filter-misa px-2 rounded-2" id="filter-warning" onclick="filterByUrgency('WARNING')">⚠️ Thiếu tồn (<?= $stats['warning'] ?>)</button>
                <button class="btn btn-sm btn-outline-danger btn-filter-misa px-2 rounded-2" id="filter-out" onclick="filterByUrgency('OUT')">🚨 Cạn kho (<?= $stats['out'] ?>)</button>
                <button class="btn btn-sm btn-outline-info btn-filter-misa px-2 rounded-2" id="filter-overmax" onclick="filterByUrgency('OVERMAX')" style="color:#7c3aed; border-color:#c084fc;">📈 Vượt trần (<?= $stats['overmax'] ?>)</button>
            </div>
            
            <div class="d-flex gap-2">
                <button class="btn btn-light rounded-3 px-3 fw-bold border text-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i> In danh mục</button>
                <div class="btn-group">
                    <a href="item_add.php" class="btn btn-success rounded-start-3 px-4 fw-bold" style="background-color: var(--misa-teal); border:none;">
                        <i class="bi bi-plus-lg me-1"></i> THÊM HÀNG HÓA
                    </a>
                    <button type="button" class="btn btn-teal dropdown-toggle dropdown-toggle-split rounded-end-3 text-white border-0" data-bs-toggle="dropdown" aria-expanded="false" style="background-color: #0b7a70;">
                        <span class="visually-hidden">Toggle Dropdown</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 mt-2 p-1">
                        <li><a class="dropdown-item py-2 fw-semibold" href="item_add.php?type=parent"><i class="bi bi-droplet-fill text-teal me-2" style="color:var(--misa-teal);"></i>Khởi tạo mã BTP</a></li>
                        <li><a class="dropdown-item py-2 fw-semibold" href="item_add.php?type=child"><i class="bi bi-box-seam text-primary me-2" style="color:var(--misa-blue);"></i>Khởi tạo Quy cách đóng gói (TP)</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- BẢNG DANH MỤC HÀNG HÓA -->
        <div class="misa-table-container">
            <table class="table table-misa align-middle mb-0 text-center" id="itemTable">
                <thead>
                    <tr>
                        <th class="text-start" style="padding-left:24px; width: 28%;">Tên mặt hàng sản xuất</th>
                        <th>Mã hàng</th>
                        <th>Tính Chất</th>
                        <th>ĐVT</th>
                        <th class="text-end">Khối Lượng Tồn</th>
                        <th class="text-end">Tồn Tối Thiểu</th>
                        <th class="text-end" style="padding-right:20px;">Tồn Tối Đa</th>
                        <th>Trạng Thái</th>
                        <th>Tác Vụ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($items as $row): 
                        $is_child = ($row['parent_id'] != null);
                        $stock = (float)$row['so_luong_ton'];
                        $min_limit = (float)$row['dinh_muc_ton_kho'];
                        $max_limit = (float)$row['ton_kho_toi_da'];
                        $so_kien_tho = (float)$row['so_kien_tho'];
                        
                        $urgency_type = "NORMAL";
                        $stock_class = "stock-normal";
                        
                        if ($is_child) { 
                            if ($stock <= 0) {
                                $stock_class = "stock-negative";
                                $urgency_type = "OUT";
                            } elseif ($stock < $min_limit) {
                                $stock_class = "stock-warning";
                                $urgency_type = "WARNING";
                            } elseif ($max_limit > 0 && $stock > $max_limit) {
                                $stock_class = "stock-overmax"; 
                                $urgency_type = "OVERMAX";
                            }
                        }
                        
                        $json_batches = isset($all_batches[$row['ma_hang']]) ? json_encode($all_batches[$row['ma_hang']]) : '[]';
                    ?>
                    <tr class="item-misa-row <?= $is_child ? 'row-child' : 'row-parent' ?>" data-urgency="<?= $urgency_type ?>">
                        <td class="text-start <?= $is_child ? 'tree-node' : 'fw-bold text-dark' ?>" style="<?= !$is_child ? 'padding-left:24px;' : '' ?>">
                            <?= htmlspecialchars($row['ten_hang']) ?>
                            <?php if(!$is_child && $row['has_children'] > 0): ?>
                                <span class="badge bg-light text-secondary border ms-2" style="font-size: 10px; font-weight:normal;"><?= $row['has_children'] ?> Quy cách con</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge bg-light text-dark border font-monospace fw-bold"><?= $row['ma_hang'] ?></span></td>
                        <td>
                            <span class="badge-nature <?= !$is_child ? 'nature-btp' : 'nature-tp' ?>">
                                <?= !$is_child ? 'Keo Lỏng (BTP)' : 'Đóng Gói (TP)' ?>
                            </span>
                        </td>
                        <td><span class="text-dark fw-bold">kg</span></td>
                        <td class="text-end fw-bold">
                            <span class="<?= $stock_class ?>"><?= number_format($stock, 2) ?></span>
                            <?php if($is_child && $stock > 0): ?>
                                <div class="text-muted font-normal font-monospace" style="font-size:10px; font-weight:400;">~ <?= number_format($so_kien_tho, 1) ?> <?= htmlspecialchars($row['don_vi_tinh']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-secondary font-monospace"><?= number_format($min_limit, 2) ?> kg</td>
                        <td class="text-end pe-4 text-secondary font-monospace"><?= $max_limit > 0 ? number_format($max_limit, 2) . ' kg' : '---' ?></td>
                        <td>
                            <?php if($row['trang_thai'] == 1): ?>
                                <span class="text-success small fw-semibold"><i class="bi bi-circle-fill me-1" style="font-size:8px;"></i> Hoạt động</span>
                            <?php else: ?>
                                <span class="text-muted small fw-semibold"><i class="bi bi-circle-fill me-1" style="font-size:8px;"></i> Tạm ngưng</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="d-flex align-items-center justify-content-center gap-2">
                                <a href="item_edit.php?id=<?= $row['id'] ?>" class="action-link" title="Sửa cấu hình định mức"><i class="bi bi-pencil-square"></i> Sửa</a>
                                <span class="text-muted opacity-50">|</span>
                                <?php if(!$is_child): ?>
                                    <a href="btp_control_center.php" class="action-link text-teal" title="Điều hướng đi rót bồn"><i class="bi bi-funnel-fill"></i> Rót</a>
                                <?php else: ?>
                                    <a onclick='triggerHoanNguyen("<?= $row['ma_hang'] ?>", <?= $json_batches ?>, "<?= htmlspecialchars($row['don_vi_tinh']) ?>")' class="action-link text-danger" title="Xả hoàn nguyên chất lỏng về bồn Mẹ"><i class="bi bi-arrow-counterclockwise"></i> Xả</a>
                                <?php endif; ?>
                                <span class="text-muted opacity-50">|</span>
                                <!-- NÚT XÓA AN TOÀN ERP -->
                                <a onclick="deleteItem(<?= $row['id'] ?>, '<?= htmlspecialchars($row['ma_hang']) ?>')" class="action-link text-secondary" title="Xóa mặt hàng khỏi hệ thống"><i class="bi bi-trash text-danger"></i></a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    // --- NGHỆ THUẬT XÓA HÀNG HÓA CHUẨN ERP ---
    function deleteItem(id, maHang) {
        Swal.fire({
            title: 'Xác nhận xóa mặt hàng?',
            html: `Bạn đang yêu cầu xóa mã hàng <b class="text-danger">[${maHang}]</b>.<br><small class="text-muted">Hệ thống sẽ kiểm tra toàn bộ dữ liệu lịch sử trước khi xử lý.</small>`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Kiểm tra & Xóa',
            cancelButtonText: 'Hủy bỏ'
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.showLoading();
                fetch('<?= $current_page ?>', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action_delete_item=1&id=${id}`
                })
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'success') {
                        Swal.fire('Đã xóa!', data.msg, 'success').then(() => location.reload());
                    } else if (data.status === 'has_history') {
                        // Trường hợp có lịch sử giao dịch -> Đề nghị Tạm ngưng
                        Swal.fire({
                            title: 'Không thể xóa vật lý!',
                            text: data.msg,
                            icon: 'info',
                            showCancelButton: true,
                            confirmButtonColor: '#f59e0b',
                            cancelButtonColor: '#6c757d',
                            confirmButtonText: 'Chuyển sang TẠM NGƯNG',
                            cancelButtonText: 'Giữ nguyên'
                        }).then((resDisable) => {
                            if (resDisable.isConfirmed) {
                                fetch('<?= $current_page ?>', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                                    body: `action_disable_item=1&id=${data.id}`
                                })
                                .then(r => r.json())
                                .then(resDis => {
                                    Swal.fire('Thành công!', resDis.msg, 'success').then(() => location.reload());
                                });
                            }
                        });
                    } else {
                        Swal.fire('Lỗi ràng buộc!', data.msg, 'error');
                    }
                })
                .catch(() => {
                    Swal.fire('Lỗi kết nối', 'Không thể hoàn tất tác vụ xóa!', 'error');
                });
            }
        });
    }

    // --- CÁC TÁC VỤ KHÁC GIỮ NGUYÊN ---
    document.addEventListener("DOMContentLoaded", function() {
        const warningCount = <?= $stats['warning'] ?>;
        const outCount = <?= $stats['out'] ?>;
        const overmaxCount = <?= $stats['overmax'] ?>;
        
        if (warningCount > 0 || outCount > 0 || overmaxCount > 0) {
            let toastHtml = `Hiện có <b class="text-danger">${outCount}</b> mã cạn sạch kho và <b class="text-warning">${warningCount}</b> mã dưới định mức an toàn.`;
            if (overmaxCount > 0) {
                toastHtml += `<br><i class="bi bi-shield-exclamation text-purple"></i> Phát hiện thêm <b style="color:#7c3aed;">${overmaxCount}</b> mã hàng đóng gói **vượt quá sức chứa tối đa** của bãi bốc.`;
            }

            Swal.fire({
                icon: 'warning',
                title: 'Hệ thống kiểm soát kho kép AMIBOND phát hiện rủi ro!',
                html: toastHtml,
                toast: true,
                position: 'top-end',
                showConfirmButton: true,
                confirmButtonText: 'Kiểm tra bãi',
                confirmButtonColor: '#f59e0b',
                timer: 10000
            }).then((res) => {
                if(res.isConfirmed) {
                    filterByUrgency(overmaxCount > 0 ? 'OVERMAX' : 'WARNING');
                }
            });
        }

        const searchInput = document.getElementById('misaSearch');
        if (searchInput) {
            let searchCache = [];
            let debounceTimer = null;

            const rows = document.querySelectorAll('#itemTable tbody .item-misa-row');
            rows.forEach(row => {
                const nameCell = row.querySelector('td:first-child');
                const codeCell = row.querySelector('.font-monospace');
                
                const nameText = nameCell ? nameCell.textContent.toLowerCase().trim() : '';
                const codeText = codeCell ? codeCell.textContent.toLowerCase().trim() : '';
                
                searchCache.push({
                    element: row,
                    searchString: nameText + ' ' + codeText
                });
            });

            searchInput.addEventListener('input', function() {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => {
                    const value = searchInput.value.toLowerCase().trim();
                    searchCache.forEach(item => {
                        if (value === "" || item.searchString.includes(value)) {
                            item.element.style.display = ""; 
                        } else {
                            item.element.style.display = "none"; 
                        }
                    });
                }, 150); 
            });
        }
    });

    function filterByUrgency(mode) {
        document.querySelectorAll('.btn-filter-misa').forEach(btn => btn.classList.remove('active'));
        if(mode === 'ALL') document.getElementById('filter-all').classList.add('active');
        if(mode === 'WARNING') document.getElementById('filter-warning').classList.add('active');
        if(mode === 'OUT') document.getElementById('filter-out').classList.add('active');
        if(mode === 'OVERMAX') document.getElementById('filter-overmax').classList.add('active');

        let rows = document.querySelectorAll('#itemTable tbody .item-misa-row');
        rows.forEach(row => {
            let rowUrgency = row.dataset.urgency;
            if (mode === 'ALL') row.style.display = "";
            else if (mode === 'WARNING') row.style.display = (rowUrgency === 'WARNING' || rowUrgency === 'OUT') ? "" : "none";
            else if (mode === 'OUT') row.style.display = (rowUrgency === 'OUT') ? "" : "none";
            else if (mode === 'OVERMAX') row.style.display = (rowUrgency === 'OVERMAX') ? "" : "none";
        });
    }

    function triggerHoanNguyen(maSp, batches, dvt) {
        if (!batches || batches.length === 0) {
            Swal.fire('Hủy tác vụ', 'Quy cách hàng này hiện tại không có lô hàng nào để hoàn nguyên!', 'info');
            return;
        }

        let optionsHtml = '';
        batches.forEach(b => {
            optionsHtml += `<option value="${b.ma_lo}" data-max="${b.so_kien}">Lô: ${b.ma_lo} (Tồn bãi: ${b.so_kien} ${dvt})</option>`;
        });

        Swal.fire({
            title: 'LỆNH XUẤT XẢ BỒN HOÀN NGUYÊN',
            html: `<div class="text-start small p-1">
                    <p class="mb-2 text-danger fw-bold"><i class="bi bi-shield-exclamation me-1"></i> Luồng hạch toán tự động ERP:</p>
                    <div class="mb-3 p-2 bg-light rounded text-muted" style="font-size:11px;">
                        • Hệ thống khấu trừ sản lượng can bãi lô con.<br>
                        • Quy đổi khối lượng KG tịnh bơm hoàn trả bồn BTP.<br>
                        • Thu hồi hoàn trả vỏ rỗng về kho bao bì.
                    </div>
                    <label class="misa-label fw-bold mb-1">Bước 1: Chọn số lô bãi thực tế muốn xả</label>
                    <select id="swal_ma_lo" class="form-select form-control mb-3" style="font-size:13.5px; padding:10px;">
                        ${optionsHtml}
                    </select>
                    <label class="misa-label fw-bold mb-1">Bước 2: Nhập số lượng xuất xả (${dvt})</label>
                    <input type="number" id="swal_so_luong" class="form-control text-center fw-bold text-danger fs-5" value="1" min="0.1" step="0.1">
                   </div>`,
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'Thực thi xả bồn',
            cancelButtonText: 'Hủy lệnh',
            preConfirm: () => {
                const selectEl = document.getElementById('swal_ma_lo');
                const selectedOpt = selectEl.selectedOptions[0];
                const maLo = selectEl.value;
                const qty = parseFloat(document.getElementById('swal_so_luong').value) || 0;
                const maxQty = parseFloat(selectedOpt.dataset.max) || 0;

                if (qty <= 0 || qty > maxQty) {
                    Swal.showValidationMessage(`Số lượng nhập vào không hợp lệ hoặc vượt quá tồn bãi của lô này (Tối đa: ${maxQty} ${dvt})!`);
                    return false;
                }
                return { maLo: maLo, qty: qty };
            }
        }).then((result) => {
            if (result.isConfirmed) {
                fetch('<?= $current_page ?>', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action_hoan_nguyen=1&ma_sp=${encodeURIComponent(maSp)}&ma_lo=${encodeURIComponent(result.value.maLo)}&so_luong=${result.value.qty}`
                })
                .then(r => r.json()).then(data => {
                    if (data.status === 'success') {
                        Swal.fire('Thành công!', data.msg, 'success').then(() => location.reload());
                    } else {
                        Swal.fire('Lỗi tác nghiệp', data.msg, 'error');
                    }
                })
                .catch(() => {
                    Swal.fire('Lỗi hệ thống', 'Không thể đồng bộ dữ liệu với máy chủ!', 'error');
                });
            }
        });
    }
    </script>
</body>
</html>