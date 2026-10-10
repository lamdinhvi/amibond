<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Quản Lý & Kiểm Soát Mẫu Thử Từ Nhà Cung Cấp (R&D / Mua Hàng) - Chuẩn MISA
 * File: manage_supplier_samples.php
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename(__FILE__);

// --- [BƯỚC CHUẨN HÓA]: TỰ ĐỘNG TẠO BẢNG NẾU CHƯA TỒN TẠI ---
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS nhat_ky_mau_ncc (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ma_phieu_mau VARCHAR(50) NOT NULL,
        ngay_nhan DATE NOT NULL,
        ma_ncc VARCHAR(50),
        ten_ncc VARCHAR(255) NOT NULL,
        nguoi_gui_ncc VARCHAR(100),
        sdt_lien_he VARCHAR(50),
        ten_mau_ncc VARCHAR(255) NOT NULL,
        ten_nvl_tuong_duong VARCHAR(255),
        ma_lo_ncc VARCHAR(100),
        quy_cach_mau VARCHAR(100),
        so_luong_mau DECIMAL(10,2) DEFAULT 1.0,
        do_nhot VARCHAR(50),
        do_ph VARCHAR(50),
        ham_luong_ran VARCHAR(50),
        muc_dich_test VARCHAR(255),
        nguoi_nhan_mau VARCHAR(100),
        ket_qua_test INT DEFAULT 0, -- 0: Đang test, 1: Đạt, 2: Không đạt
        ghi_chu_lab TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
} catch (Exception $e) {
    die("Lỗi khởi tạo bảng mẫu thử NCC: " . $e->getMessage());
}

// --- [ENDPOINT 1]: AJAX LIVE SEARCH TÌM NHÀ CUNG CẤP ---
if (isset($_GET['search_ncc'])) {
    while (ob_get_level()) { ob_end_clean(); } 
    header('Content-Type: application/json; charset=utf-8');
    
    $search_raw = trim($_GET['search_ncc']);
    if ($search_raw === '') {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $key = "%" . $search_raw . "%";
    try {
        $sql = "SELECT 
                kh.ma_kh as ma_ncc, 
                kh.ten_khach_hang as ten_ncc, 
                COALESCE(
                    (SELECT dc.dia_chi_chi_tiet FROM khach_hang_dia_chi dc WHERE dc.ma_kh COLLATE utf8mb4_unicode_ci = kh.ma_kh COLLATE utf8mb4_unicode_ci ORDER BY dc.is_default DESC, dc.id DESC LIMIT 1),
                    kh.dia_chi_dkkd, ''
                ) as dia_chi_chi_tiet,
                (SELECT lh.ho_ten FROM khach_hang_lien_he lh WHERE lh.ma_kh COLLATE utf8mb4_unicode_ci = kh.ma_kh COLLATE utf8mb4_unicode_ci ORDER BY lh.id DESC LIMIT 1) as nguoi_lien_he,
                (SELECT lh.so_dien_thoai FROM khach_hang_lien_he lh WHERE lh.ma_kh COLLATE utf8mb4_unicode_ci = kh.ma_kh COLLATE utf8mb4_unicode_ci ORDER BY lh.id DESC LIMIT 1) as sdt_lien_he
            FROM danh_muc_khach_hang kh
            WHERE (kh.ten_khach_hang LIKE ? OR kh.ma_kh LIKE ?)
              AND (kh.is_nha_cung_cap = 1 OR kh.ma_kh LIKE 'NCC%')
            ORDER BY kh.ma_kh DESC LIMIT 10";
            
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$key, $key]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- [ENDPOINT 2]: AJAX TẢI NGUYÊN LIỆU GỐC ---
if (isset($_GET['get_materials'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $sql = "SELECT MaterialID as id_nl, MaterialName as ten_nl FROM rawmaterials WHERE MaterialName IS NOT NULL AND MaterialName != '' ORDER BY MaterialName ASC";
        $stmt = $pdo->query($sql);
        $materials = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode($materials, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode([]);
    }
    exit;
}

// --- [ENDPOINT 3]: AJAX LẤY CHI TIẾT PHIẾU ĐỂ XEM/SỬA ---
if (isset($_GET['get_detail_phieu'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    $ma_phieu = trim($_GET['get_detail_phieu']);
    try {
        $stmt = $pdo->prepare("SELECT * FROM nhat_ky_mau_ncc WHERE ma_phieu_mau = ? ORDER BY id ASC");
        $stmt->execute([$ma_phieu]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        echo json_encode($rows, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- SINH MÃ MẪU THỬ NCC (SMP2608-001) ---
$prefix = "SMP" . date('ym');
$stmt_phieu = $pdo->prepare("SELECT ma_phieu_mau FROM nhat_ky_mau_ncc WHERE ma_phieu_mau LIKE ? ORDER BY id DESC LIMIT 1");
$stmt_phieu->execute([$prefix . '%']);
$last_phieu = $stmt_phieu->fetchColumn();
$num = ($last_phieu) ? (int)substr($last_phieu, -3) + 1 : 1;
$ma_phieu_mau_moi = $prefix . "-" . str_pad($num, 3, '0', STR_PAD_LEFT);

// --- LƯU PHIẾU NHẬP MẪU THỬ NCC (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_import_sample_ncc'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();
        
        $is_edit         = isset($_POST['is_edit']) && $_POST['is_edit'] === '1';
        $ma_phieu_mau    = trim($_POST['ma_phieu_mau'] ?? '');
        $ngay_nhan       = trim($_POST['ngay_nhan'] ?? date('Y-m-d'));
        $ma_ncc          = trim($_POST['ma_ncc_hidden'] ?? '');
        $ten_ncc         = trim($_POST['ten_ncc'] ?? '');
        $nguoi_gui_ncc   = trim($_POST['nguoi_gui_ncc'] ?? '');
        $sdt_lien_he     = trim($_POST['sdt_lien_he'] ?? '');
        $nguoi_nhan_mau  = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? 'R&D Admin';

        if (empty($ten_ncc)) throw new Exception("Vui lòng nhập tên Nhà cung cấp gửi mẫu!");
        if (empty($_POST['items']) || !is_array($_POST['items'])) throw new Exception("Vui lòng nhập ít nhất một nguyên liệu mẫu thử!");

        if ($is_edit) {
            $pdo->prepare("DELETE FROM nhat_ky_mau_ncc WHERE ma_phieu_mau = ?")->execute([$ma_phieu_mau]);
        }

        $sql_insert = "INSERT INTO nhat_ky_mau_ncc 
            (ma_phieu_mau, ngay_nhan, ma_ncc, ten_ncc, nguoi_gui_ncc, sdt_lien_he, ten_mau_ncc, ten_nvl_tuong_duong, ma_lo_ncc, quy_cach_mau, so_luong_mau, do_nhot, do_ph, ham_luong_ran, muc_dich_test, nguoi_nhan_mau, ket_qua_test) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)";
        $stmt_ins = $pdo->prepare($sql_insert);

        foreach ($_POST['items'] as $index => $row) {
            $ten_mau_ncc         = trim($row['ten_mau_ncc'] ?? '');
            $ten_nvl_tuong_duong = trim($row['ten_nvl_tuong_duong'] ?? '');
            $ma_lo_ncc           = trim($row['ma_lo_ncc'] ?? '');
            $quy_cach_mau        = trim($row['quy_cach_mau'] ?? 'Hũ 1 KG');
            $so_luong_mau        = (float)($row['so_luong_mau'] ?? 0);
            $do_nhot             = trim($row['do_nhot'] ?? '');
            $do_ph               = trim($row['do_ph'] ?? '');
            $ham_luong_ran       = trim($row['ham_luong_ran'] ?? '');
            $muc_dich_test       = trim($row['muc_dich_test'] ?? 'Test thay thế NVL cũ / Chạy thử keo mới');

            if (empty($ten_mau_ncc)) {
                throw new Exception("Dòng số " . ($index + 1) . ": Chưa nhập Tên mẫu nguyên liệu thử!");
            }
            if ($so_luong_mau <= 0) {
                throw new Exception("Dòng số " . ($index + 1) . ": Khối lượng mẫu nhận phải lớn hơn 0!");
            }

            $stmt_ins->execute([
                $ma_phieu_mau, $ngay_nhan, $ma_ncc, $ten_ncc, 
                $nguoi_gui_ncc, $sdt_lien_he,
                $ten_mau_ncc, $ten_nvl_tuong_duong, $ma_lo_ncc, $quy_cach_mau, $so_luong_mau,
                $do_nhot, $do_ph, $ham_luong_ran, $muc_dich_test, $nguoi_nhan_mau
            ]);
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => 'Lưu thông tin mẫu thử NCC thành công!', 'ma_phieu' => $ma_phieu_mau], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- TRUY VẤN DANH SÁCH TỔNG QUAN (MASTER GRID) ---
$from_date = $_GET['from_date'] ?? date('Y-m-01');
$to_date   = $_GET['to_date'] ?? date('Y-m-d');
$where     = ["1=1"];
$params    = [];

if ($from_date) { $where[] = "ngay_nhan >= ?"; $params[] = $from_date; }
if ($to_date)   { $where[] = "ngay_nhan <= ?"; $params[] = $to_date; }
$where_clause = implode(" AND ", $where);

$sql_list = "SELECT ma_phieu_mau, ngay_nhan, ten_ncc, nguoi_gui_ncc, sdt_lien_he, nguoi_nhan_mau,
                COUNT(id) as tong_so_mau,
                SUM(so_luong_mau) as tong_khoi_luong,
                GROUP_CONCAT(DISTINCT ten_mau_ncc SEPARATOR ', ') as danh_sach_mau,
                MAX(ket_qua_test) as trang_thai_chung
            FROM nhat_ky_mau_ncc 
            WHERE $where_clause
            GROUP BY ma_phieu_mau, ngay_nhan, ten_ncc, nguoi_gui_ncc, sdt_lien_he, nguoi_nhan_mau
            ORDER BY ngay_nhan DESC, id DESC";
$stmt_list = $pdo->prepare($sql_list);
$stmt_list->execute($params);
$list_phieu = $stmt_list->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Quản Lý Mẫu Thử Từ Nhà Cung Cấp (R&D)</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Segoe+UI:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <style>
        :root { --ami-navy: #1e293b; --ami-blue: #2563eb; }
        body { background: #f8fafc; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .main-content { margin-left: 260px; padding: 15px; }

        .misa-toolbar-grid { background: #e2e8f0; padding: 6px 12px; border: 1px solid #cbd5e1; border-radius: 6px 6px 0 0; display: flex; gap: 8px; align-items: center; }
        .btn-misa-grid { background: #fff; border: 1px solid #94a3b8; padding: 4px 12px; font-weight: 700; font-size: 12px; border-radius: 4px; cursor: pointer; }
        .btn-misa-grid:hover { background: #e0e7ff; border-color: #6366f1; color: #4338ca; }

        .table-custom th { background: #f1f5f9; color: #475569; font-size: 11px; font-weight: 800; text-transform: uppercase; border-bottom: 2px solid #e2e8f0; white-space: nowrap; }
        .table-custom td { vertical-align: middle; font-size: 12px; white-space: nowrap; }
        .table-custom tr.selected-row { background-color: #fef08a !important; }
        .table-custom tbody tr { cursor: pointer; }
        .column-search-input { width: 100%; min-width: 60px; padding: 2px 4px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; outline: none; }
        div.dataTables_wrapper div.dataTables_filter { display: none; }

        /* MISA POPUP MODAL STYLING */
        .misa-window { border: 1px solid #003366; background: #c2d9f3; box-shadow: 0 4px 10px rgba(0,0,0,0.15); border-radius: 3px; overflow: hidden; }
        .misa-titlebar { background: linear-gradient(to bottom, #2b5895, #123362); color: #fff; padding: 4px 10px; font-weight: bold; font-size: 12px; display: flex; justify-content: space-between; align-items: center; }
        .misa-toolbar { background: linear-gradient(to bottom, #f2f7fe, #d8e5f6); border-bottom: 1px solid #99bbe8; padding: 4px 8px; display: flex; gap: 2px; flex-wrap: wrap; align-items: center; }
        .misa-btn { background: transparent; border: 1px solid transparent; padding: 2px 8px; border-radius: 2px; cursor: pointer; font-size: 11px; display: flex; flex-direction: column; align-items: center; color: #000; text-decoration: none; }
        .misa-btn:hover:not(:disabled) { background: #ffe8a6; border-color: #e6a100; }
        .misa-btn i { font-size: 14px; margin-bottom: 2px; color: #004080; }
        .misa-btn-sep { width: 1px; background: #a0b8d7; margin: 2px 4px; height: 28px; }

        .misa-form-header { padding: 8px 12px; background: #eef4fb; border-bottom: 1px solid #b5cde8; }
        .misa-box { border: 1px solid #a3bad9; background: #fff; padding: 8px; border-radius: 3px; position: relative; margin-bottom: 4px; }
        .misa-box-title { position: absolute; top: -8px; left: 8px; background: #fff; padding: 0 4px; font-size: 10.5px; font-weight: bold; color: #003366; }
        
        .misa-field { display: flex; align-items: center; margin-bottom: 4px; position: relative; }
        .misa-field label { width: 110px; font-size: 11px; color: #000; flex-shrink: 0; }
        .misa-input { border: 1px solid #99bbe8; height: 22px; padding: 1px 5px; font-size: 11.5px; width: 100%; box-sizing: border-box; background: #fff; border-radius: 2px; }
        .misa-input:focus { border-color: #000; outline: none; background: #ffffd9; }
        
        .misa-sub-tabs { display: flex; background: #c2d9f3; border-bottom: 1px solid #99bbe8; padding-left: 2px; margin-top: 6px; }
        .misa-sub-tab { padding: 3px 12px; border: 1px solid #99bbe8; border-bottom: none; background: #dceafb; cursor: pointer; border-top-left-radius: 3px; border-top-right-radius: 3px; margin-right: 2px; font-weight: 600; font-size: 11px; color: #003366; }
        .misa-sub-tab.active { background: #fff; border-top: 2px solid #2563eb; color: #000; border-bottom: 1px solid #fff; }

        .grid-wrapper { background: #fff; border: 1px solid #99bbe8; min-height: 220px; max-height: 320px; overflow-y: auto; overflow-x: auto; position: relative; }
        .misa-table { width: 100%; border-collapse: collapse; min-width: 1200px; }
        .misa-table th { background: linear-gradient(to bottom, #f0f5fc, #d5e4f7); border: 1px solid #99bbe8; padding: 4px 6px; font-weight: bold; text-align: center; font-size: 11px; color: #00264d; white-space: nowrap; position: sticky; top: 0; z-index: 2; }
        .misa-table td { border: 1px solid #d0d0d0; padding: 2px 3px; vertical-align: middle; }
        .misa-table tr:hover { background: #eef6ff; }

        .search-results { z-index: 1050; max-height: 200px; overflow-y: auto; border-radius: 3px; background: white; border: 1px solid #003366; display: none; box-shadow: 0 4px 8px rgba(0,0,0,0.15); }
        .mat-search-wrapper { position: relative; }
        .mat-search-results { 
            position: absolute; top: 100%; left: 0; right: 0; 
            z-index: 1060; max-height: 180px; overflow-y: auto; 
            background: #ffffff; border: 1px solid #003366; 
            border-radius: 3px; box-shadow: 0 4px 8px rgba(0,0,0,0.15); 
            display: none;
        }
        .mat-item-option { padding: 4px 8px; cursor: pointer; border-bottom: 1px solid #f0f0f0; font-size: 11.5px; }
        .mat-item-option:hover { background-color: #ffe8a6; font-weight: bold; }
        .misa-stamp-badge { position: absolute; right: 15px; top: 10px; border: 2px solid #0284c7; color: #0284c7; font-weight: 900; padding: 2px 8px; border-radius: 3px; font-size: 11.5px; text-transform: uppercase; background: #fff; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>
        
        <!-- TIÊU ĐỀ & NÚT THÊM MỚI -->
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <h4 class="fw-bold text-dark mb-0"><i class="fa-solid fa-flask-vial text-primary me-2"></i>QUẢN LÝ MẪU THỬ TỪ NHÀ CUNG CẤP (R&D)</h4>
                <p class="text-muted small mb-0">Theo dõi, tiếp nhận và kiểm nghiệm mẫu nguyên liệu mới từ NCC - Tiêu chuẩn MISA</p>
            </div>
            <div>
                <button onclick="moModalThemMoi()" class="btn btn-sm btn-primary fw-bold px-3"><i class="fa-solid fa-plus me-1"></i> + Lập phiếu nhận mẫu (F2)</button>
            </div>
        </div>

        <!-- BỘ LỌC THỜI GIAN -->
        <div class="bg-white p-2 border rounded mb-2 shadow-sm">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Từ ngày nhận</label>
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?= htmlspecialchars($from_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Đến ngày nhận</label>
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?= htmlspecialchars($to_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-dark btn-sm w-100 fw-semibold"><i class="fa-solid fa-filter me-1"></i> Lọc dữ liệu</button>
                    <a href="manage_supplier_samples.php" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-rotate-left"></i></a>
                </div>
            </form>
        </div>

        <!-- TOOLBAR MASTER -->
        <div class="misa-toolbar-grid">
            <button class="btn-misa-grid text-primary" onclick="moModalThemMoi()"><i class="fa-solid fa-plus me-1"></i> Thêm mới (F2)</button>
            <button class="btn-misa-grid text-warning" onclick="suaPhieuChon()"><i class="fa-solid fa-pen-to-square me-1"></i> Sửa</button>
            <button class="btn-misa-grid text-secondary" onclick="location.reload()"><i class="fa-solid fa-rotate me-1"></i> Nạp lại</button>
        </div>

        <!-- MASTER GRID TABLE -->
        <div class="card border border-top-0 rounded-0 rounded-bottom shadow-sm overflow-hidden mb-3">
            <div class="card-body p-2">
                <table class="table table-hover table-custom align-middle mb-0" id="tableSampleList" style="width:100%;">
                    <thead>
                        <tr>
                            <th class="text-center">STT</th>
                            <th>Ngày Nhận</th>
                            <th>Số Phiếu Mẫu</th>
                            <th>Tên Nhà Cung Cấp</th>
                            <th>Người Gửi NCC</th>
                            <th>SĐT Gửi</th>
                            <th class="text-center">Tổng Số Mẫu</th>
                            <th class="text-end">Tổng KL (KG)</th>
                            <th>Danh Sách Mẫu Thử</th>
                            <th>Người Tiếp Nhận</th>
                            <th class="text-center">Trạng Thái Test</th>
                            <th class="text-center">Thao Tác</th>
                        </tr>
                        <tr class="bg-light">
                            <th></th>
                            <th><input type="text" class="column-search-input" placeholder="Ngày..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Số phiếu..."></th>
                            <th><input type="text" class="column-search-input" placeholder="NCC..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Người gửi..."></th>
                            <th><input type="text" class="column-search-input" placeholder="SĐT..."></th>
                            <th><input type="text" class="column-search-input text-center" placeholder="SL..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="KL..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Tên mẫu..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Tiếp nhận..."></th>
                            <th></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($list_phieu as $stt => $row): ?>
                            <tr data-ma-phieu="<?= htmlspecialchars($row['ma_phieu_mau'], ENT_QUOTES, 'UTF-8') ?>">
                                <td class="text-center fw-bold text-muted"><?= $stt + 1 ?></td>
                                <td class="font-monospace"><?= date('d/m/Y', strtotime($row['ngay_nhan'])) ?></td>
                                <td class="fw-bold text-primary font-monospace"><?= htmlspecialchars($row['ma_phieu_mau'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($row['ten_ncc'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($row['nguoi_gui_ncc'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-monospace"><?= htmlspecialchars($row['sdt_lien_he'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center fw-bold font-monospace"><?= number_format($row['tong_so_mau']) ?></td>
                                <td class="text-end fw-bold font-monospace text-success"><?= number_format($row['tong_khoi_luong'], 2) ?></td>
                                <td><?= htmlspecialchars($row['danh_sach_mau'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($row['nguoi_nhan_mau'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center">
                                    <?php if ($row['trang_thai_chung'] == 1): ?>
                                        <span class="badge bg-success">Đạt</span>
                                    <?php elseif ($row['trang_thai_chung'] == 2): ?>
                                        <span class="badge bg-danger">Không đạt</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Đang test Lab</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-outline-warning btn-sm rounded-circle p-1 px-2 me-1 shadow-sm" onclick="suaPhieuModal('<?= htmlspecialchars($row['ma_phieu_mau'], ENT_QUOTES, 'UTF-8') ?>')" title="Sửa"><i class="fa-solid fa-pen-to-square"></i></button>
                                    <button type="button" class="btn btn-outline-primary btn-sm rounded-circle p-1 px-2 shadow-sm" onclick="xemPhieuModal('<?= htmlspecialchars($row['ma_phieu_mau'], ENT_QUOTES, 'UTF-8') ?>')" title="Xem chi tiết"><i class="fa-solid fa-eye"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL POPUP MISA NHẬP MẪU THỬ -->
    <div class="modal fade" id="modalMisaDocument" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-fullscreen p-2">
            <div class="modal-content border-0 bg-transparent">
                <div class="misa-window">
                    
                    <!-- TITLE BAR -->
                    <div class="misa-titlebar">
                        <span id="modalMisaTitle"><i class="fa-solid fa-flask-vial me-2"></i>Nhận mẫu thử nguyên liệu từ Nhà Cung Cấp - Phòng R&D / Mua Hàng</span>
                        <div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    </div>

                    <!-- TOOLBAR -->
                    <div class="misa-toolbar">
                        <button type="button" class="misa-btn" onclick="moModalThemMoi()"><i class="fa-solid fa-file-circle-plus"></i>Thêm mới</button>
                        <button type="button" class="misa-btn" id="btnModalSave" onclick="submitForm()"><i class="fa-solid fa-floppy-disk text-primary"></i>Cất & Chuyển Lab</button>
                        <button type="button" class="misa-btn" onclick="location.reload()"><i class="fa-solid fa-rotate-left"></i>Hoàn</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn" id="btnModalAddRow" onclick="addNewRow()"><i class="fa-solid fa-plus text-success"></i>Thêm dòng mẫu</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn" onclick="location.reload()"><i class="fa-solid fa-arrows-rotate"></i>Nạp lại</button>
                        <button type="button" class="misa-btn" data-bs-dismiss="modal"><i class="fa-solid fa-power-off text-danger"></i>Đóng</button>
                    </div>

                    <form id="formImportSampleNCC">
                        <input type="hidden" name="action_import_sample_ncc" value="1">
                        <input type="hidden" name="is_edit" id="is_edit" value="0">
                        <input type="hidden" name="ma_phieu_mau" id="modal_ma_phieu_mau" value="<?= htmlspecialchars($ma_phieu_mau_moi) ?>">
                        <input type="hidden" name="ma_ncc_hidden" id="ma_ncc_hidden">

                        <!-- TOP FORM HEADER -->
                        <div class="misa-form-header position-relative">
                            <div class="misa-stamp-badge"><i class="fa-solid fa-vial me-1"></i>MẪU THỬ NCC</div>

                            <!-- SUB TABS MISA -->
                            <div class="misa-sub-tabs">
                                <div class="misa-sub-tab active" id="subTab1" onclick="switchTab(1)">1. Thông tin chung & Nhà cung cấp</div>
                                <div class="misa-sub-tab" id="subTab2" onclick="switchTab(2)">2. Ghi chú & Đánh giá R&D</div>
                            </div>

                            <!-- TAB CONTENT 1 -->
                            <div id="subTabContent1" class="pt-2">
                                <div class="row g-2">
                                    <div class="col-md-7">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Nhà cung cấp gửi mẫu</span>
                                            <div class="misa-field mt-1 position-relative">
                                                <label>Nhà cung cấp (*)</label>
                                                <input type="text" id="ncc_search" name="ten_ncc" class="misa-input fw-bold text-primary" placeholder="Gõ tìm NCC hoặc nhập tên mới..." autocomplete="off" required>
                                                <div id="ncc_results" class="list-group position-absolute w-100 shadow-lg search-results" style="top: 23px; left: 110px; right: 0;"></div>
                                            </div>
                                            <div class="misa-field">
                                                <label>Người gửi mẫu</label>
                                                <input type="text" id="nguoi_gui_ncc" name="nguoi_gui_ncc" class="misa-input" placeholder="Tên Sale / Đại diện NCC...">
                                            </div>
                                            <div class="misa-field">
                                                <label>Điện thoại liên hệ</label>
                                                <input type="text" id="sdt_lien_he" name="sdt_lien_he" class="misa-input" placeholder="SĐT liên hệ...">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-5">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Chứng từ tiếp nhận</span>
                                            <div class="misa-field mt-1">
                                                <label>Ngày nhận mẫu</label>
                                                <input type="date" name="ngay_nhan" id="ngay_nhan" class="misa-input" value="<?= date('Y-m-d') ?>" required>
                                            </div>
                                            <div class="misa-field">
                                                <label>Người tiếp nhận</label>
                                                <input type="text" class="misa-input bg-light fw-bold" value="<?= htmlspecialchars($_SESSION['user_name'] ?? $_SESSION['full_name'] ?? 'R&D Admin') ?>" readonly>
                                            </div>
                                            <div class="misa-field">
                                                <label>Mục đích test</label>
                                                <input type="text" name="muc_dich_chung" class="misa-input" value="Phòng R&D - Test đánh giá chất lượng nguyên liệu mới">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- TAB CONTENT 2 -->
                            <div id="subTabContent2" class="pt-2 d-none">
                                <div class="misa-box">
                                    <span class="misa-box-title">Thông tin bổ sung Lab R&D</span>
                                    <div class="misa-field mt-1">
                                        <label>Quy trình xử lý</label>
                                        <input type="text" class="misa-input bg-light" value="Tự động kiểm tra chỉ số độ nhớt, pH, hàm lượng rắn và phản hồi kết quả cho Mua hàng." readonly>
                                    </div>
                                    <div class="misa-field">
                                        <label>Ghi chú chung</label>
                                        <input type="text" class="misa-input" placeholder="Nhập ghi chú chi tiết nếu có...">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- BẢNG GRID DỮ LIỆU CHI TIẾT MẪU THỬ -->
                        <div class="grid-wrapper">
                            <table class="misa-table" id="gridProducts">
                                <thead>
                                    <tr>
                                        <th style="width: 30px;">#</th>
                                        <th style="width: 22%;">Tên mẫu thử từ NCC (*)</th>
                                        <th style="width: 20%;">NVL tương đương (Đối chiếu)</th>
                                        <th style="width: 10%;">Mã lô NCC</th>
                                        <th style="width: 11%;">Quy cách</th>
                                        <th style="width: 8%;">SL (KG)</th>
                                        <th style="width: 9%;">Độ nhớt</th>
                                        <th style="width: 6%;">pH</th>
                                        <th style="width: 8%;">Hàm lượng %</th>
                                        <th style="width: 4%;">Xóa</th>
                                    </tr>
                                </thead>
                                <tbody id="gridBody"></tbody>
                            </table>
                        </div>

                        <!-- BOTTOM SUMMARY / ACTIONS -->
                        <div class="p-2 bg-light border-top d-flex justify-content-between align-items-center" style="font-size: 11.5px;">
                            <div>
                                <button type="button" class="btn btn-sm btn-outline-primary fw-bold px-2 py-1" id="btnModalAddRowBottom" onclick="addNewRow()">
                                    <i class="fa-solid fa-plus me-1"></i> Thêm dòng mẫu (F4)
                                </button>
                            </div>
                            <div class="fw-bold text-danger">
                                * Dữ liệu mẫu thử sau khi Cất sẽ tự động đồng bộ vào hệ thống theo dõi kiểm nghiệm của R&D.
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/datatables.net/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/datatables.net-bs5/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
    let materialList = [];
    let rowIndex = 0;
    let selectedMaPhieuGlobal = '';
    let isViewOnlyMode = false;
    const modalMisaObj = new bootstrap.Modal(document.getElementById('modalMisaDocument'));

    // Khởi tạo DataTables cho Master Grid
    $(document).ready(function() {
        var table = $('#tableSampleList').DataTable({
            "scrollX": true,
            "scrollCollapse": true,
            "language": {
                "sProcessing": "Đang xử lý...", "sLengthMenu": "Hiển thị _MENU_ dòng",
                "sZeroRecords": "Không tìm thấy dữ liệu", "sInfo": "Hiển thị _START_ đến _END_ trong tổng số _TOTAL_ dòng",
                "sSearch": "Tìm kiếm:", "oPaginate": { "sFirst": "Đầu", "sPrevious": "Trước", "sNext": "Tiếp", "sLast": "Cuối" }
            },
            "pageLength": 15, "order": []
        });

        // Nhấp đúp / nhấp chọn dòng
        var clickTimer = null;
        $('#tableSampleList').on('click', 'tbody tr', function(e) {
            if ($(e.target).closest('button, a, i, input').length) return;
            var tr = this;
            if (clickTimer) {
                clearTimeout(clickTimer);
                clickTimer = null;
                var maPhieu = $(tr).attr('data-ma-phieu');
                if (maPhieu) xemPhieuModal(maPhieu);
            } else {
                clickTimer = setTimeout(() => {
                    clickTimer = null;
                    $('#tableSampleList tbody tr').removeClass('selected-row');
                    tr.classList.add('selected-row');
                    selectedMaPhieuGlobal = $(tr).attr('data-ma-phieu');
                }, 250);
            }
        });

        $('.column-search-input').on('keyup change clear', function() {
            var colIndex = $(this).closest('th').index();
            if (table.column(colIndex).search() !== this.value) {
                table.column(colIndex).search(this.value).draw();
            }
        });

        // Tải danh mục nguyên liệu đối chiếu
        fetch("?get_materials=1")
            .then(r => r.json())
            .then(data => { materialList = data || []; });
    });

    function switchTab(tabNum) {
        document.querySelectorAll('.misa-sub-tab').forEach(t => t.classList.remove('active'));
        document.getElementById(`subTab${tabNum}`).classList.add('active');
        if (tabNum === 1) {
            document.getElementById('subTabContent1').classList.remove('d-none');
            document.getElementById('subTabContent2').classList.add('d-none');
        } else {
            document.getElementById('subTabContent1').classList.add('d-none');
            document.getElementById('subTabContent2').classList.remove('d-none');
        }
    }

    function moModalThemMoi() {
        isViewOnlyMode = false;
        document.getElementById('formImportSampleNCC').reset();
        document.getElementById('is_edit').value = '0';
        document.getElementById('btnModalSave').style.display = 'flex';
        document.getElementById('btnModalAddRow').style.display = 'flex';
        document.getElementById('btnModalAddRowBottom').style.display = 'inline-block';
        document.getElementById('gridBody').innerHTML = '';
        rowIndex = 0;

        // Lấy mã phiếu mới từ PHP (hoặc dùng mặc định)
        document.getElementById('modal_ma_phieu_mau').value = '<?= htmlspecialchars($ma_phieu_mau_moi) ?>';
        addNewRow();
        modalMisaObj.show();
    }

    function suaPhieuChon() {
        if (!selectedMaPhieuGlobal) {
            Swal.fire('Thông báo', 'Vui lòng chọn một phiếu mẫu trong danh sách phía trên để sửa!', 'warning');
            return;
        }
        suaPhieuModal(selectedMaPhieuGlobal);
    }

    function suaPhieuModal(maPhieu) {
        isViewOnlyMode = false;
        loadPhieuDataToModal(maPhieu, false);
    }

    function xemPhieuModal(maPhieu) {
        isViewOnlyMode = true;
        loadPhieuDataToModal(maPhieu, true);
    }

    function loadPhieuDataToModal(maPhieu, isView) {
        fetch(`?get_detail_phieu=${encodeURIComponent(maPhieu)}`)
            .then(r => r.json())
            .then(data => {
                if (!data || data.length === 0) {
                    Swal.fire('Lỗi', 'Không tìm thấy dữ liệu phiếu mẫu!', 'error');
                    return;
                }

                let first = data[0];
                document.getElementById('is_edit').value = isView ? '0' : '1';
                document.getElementById('modal_ma_phieu_mau').value = first.ma_phieu_mau;
                document.getElementById('ngay_nhan').value = first.ngay_nhan;
                document.getElementById('ncc_search').value = first.ten_ncc;
                document.getElementById('ma_ncc_hidden').value = first.ma_ncc || '';
                document.getElementById('nguoi_gui_ncc').value = first.nguoi_gui_ncc || '';
                document.getElementById('sdt_lien_he').value = first.sdt_lien_he || '';

                if (isView) {
                    document.getElementById('btnModalSave').style.display = 'none';
                    document.getElementById('btnModalAddRow').style.display = 'none';
                    document.getElementById('btnModalAddRowBottom').style.display = 'none';
                } else {
                    document.getElementById('btnModalSave').style.display = 'flex';
                    document.getElementById('btnModalAddRow').style.display = 'flex';
                    document.getElementById('btnModalAddRowBottom').style.display = 'inline-block';
                }

                const tbody = document.getElementById('gridBody');
                tbody.innerHTML = '';
                rowIndex = 0;

                data.forEach(item => {
                    addNewRowWithData(item, isView);
                });

                modalMisaObj.show();
            });
    }

    // --- TÌM KIẾM NHÀ CUNG CẤP ---
    const nccInput = document.getElementById('ncc_search');
    const nccResults = document.getElementById('ncc_results');

    nccInput.addEventListener('input', function() {
        if (isViewOnlyMode) return;
        let val = this.value.trim();
        if (val.length < 1) { nccResults.style.display = 'none'; return; }

        fetch("?search_ncc=" + encodeURIComponent(val))
        .then(r => r.json())
        .then(data => {
            nccResults.innerHTML = '';
            if (data && data.length > 0) {
                data.forEach(ncc => {
                    let a = document.createElement('a');
                    a.className = 'list-group-item list-group-item-action py-1 px-2';
                    a.style.cursor = 'pointer';
                    a.style.fontSize = '11.5px';
                    a.innerHTML = `<strong class="text-primary">${ncc.ma_ncc}</strong> - ${ncc.ten_ncc}`;
                    a.onclick = (e) => {
                        e.stopPropagation();
                        e.preventDefault();
                        nccInput.value = ncc.ten_ncc;
                        document.getElementById('ma_ncc_hidden').value = ncc.ma_ncc;
                        document.getElementById('nguoi_gui_ncc').value = ncc.nguoi_lien_he || '';
                        document.getElementById('sdt_lien_he').value = ncc.sdt_lien_he || '';
                        nccResults.style.display = 'none';
                    };
                    nccResults.appendChild(a);
                });
                nccResults.style.display = 'block';
            } else {
                nccResults.innerHTML = '<div class="p-2 text-muted small">Không tìm thấy NCC (Sẽ lưu tên mới)</div>';
                nccResults.style.display = 'block';
            }
        });
    });

    document.addEventListener('click', function(e) {
        if (!e.target.closest('#ncc_search') && !e.target.closest('#ncc_results')) {
            nccResults.style.display = 'none';
        }
        if (!e.target.closest('.mat-search-wrapper')) {
            document.querySelectorAll('.mat-search-results').forEach(box => box.style.display = 'none');
        }
    });

    function addNewRow() {
        if (isViewOnlyMode) return;
        addNewRowWithData(null, false);
    }

    function addNewRowWithData(itemData, isView) {
        const tbody = document.getElementById('gridBody');
        const tr = document.createElement('tr');
        tr.id = `row_${rowIndex}`;
        
        let dis = isView ? 'readonly disabled' : '';
        let tenMau = itemData ? (itemData.ten_mau_ncc || '') : '';
        let tenNvlEq = itemData ? (itemData.ten_nvl_tuong_duong || '') : '';
        let maLo = itemData ? (itemData.ma_lo_ncc || '') : '';
        let quyCach = itemData ? (itemData.quy_cach_mau || 'Hũ 1 KG') : 'Hũ 1 KG';
        let soLuong = itemData ? (itemData.so_luong_mau || 1.0) : 1.0;
        let doNhot = itemData ? (itemData.do_nhot || '') : '';
        let doPh = itemData ? (itemData.do_ph || '') : '';
        let hamLuong = itemData ? (itemData.ham_luong_ran || '') : '';

        tr.innerHTML = `
            <td class="text-center bg-light fw-bold text-muted">${tbody.children.length + 1}</td>
            <td>
                <input type="text" name="items[${rowIndex}][ten_mau_ncc]" class="misa-input fw-bold text-primary" value="${escapeHtml(tenMau)}" placeholder="Tên mẫu từ NCC..." ${dis} required>
            </td>
            <td>
                <div class="mat-search-wrapper">
                    <input type="text" name="items[${rowIndex}][ten_nvl_tuong_duong]" class="misa-input input-mat-search" value="${escapeHtml(tenNvlEq)}" placeholder="🔍 Tìm NVL cũ đối chiếu..." ${dis} onkeyup="filterMaterial(${rowIndex}, this.value)" onfocus="filterMaterial(${rowIndex}, this.value)">
                    <div class="mat-search-results" id="mat_res_${rowIndex}"></div>
                </div>
            </td>
            <td>
                <input type="text" name="items[${rowIndex}][ma_lo_ncc]" class="misa-input text-center font-monospace" value="${escapeHtml(maLo)}" placeholder="Mã lô NCC" ${dis}>
            </td>
            <td>
                <select name="items[${rowIndex}][quy_cach_mau]" class="misa-input" ${dis}>
                    <option value="Hũ 1 KG" ${quyCach==='Hũ 1 KG'?'selected':''}>Hũ 1 KG</option>
                    <option value="Hũ 2 KG" ${quyCach==='Hũ 2 KG'?'selected':''}>Hũ 2 KG</option>
                    <option value="Can 5 KG" ${quyCach==='Can 5 KG'?'selected':''}>Can 5 KG</option>
                    <option value="Chai 0.5 KG" ${quyCach==='Chai 0.5 KG'?'selected':''}>Chai 0.5 KG</option>
                    <option value="Túi mẫu" ${quyCach==='Túi mẫu'?'selected':''}>Túi mẫu</option>
                    <option value="Thùng 20 KG" ${quyCach==='Thùng 20 KG'?'selected':''}>Thùng 20 KG</option>
                </select>
            </td>
            <td>
                <input type="number" step="0.1" name="items[${rowIndex}][so_luong_mau]" class="misa-input text-center fw-bold text-success" value="${soLuong}" min="0.1" ${dis} required>
            </td>
            <td>
                <input type="text" name="items[${rowIndex}][do_nhot]" class="misa-input font-monospace text-center" value="${escapeHtml(doNhot)}" placeholder="mPa.s" ${dis}>
            </td>
            <td>
                <input type="text" name="items[${rowIndex}][do_ph]" class="misa-input font-monospace text-center" value="${escapeHtml(doPh)}" placeholder="pH" ${dis}>
            </td>
            <td>
                <input type="text" name="items[${rowIndex}][ham_luong_ran]" class="misa-input font-monospace text-center" value="${escapeHtml(hamLuong)}" placeholder="%" ${dis}>
            </td>
            <td class="text-center">
                ${!isView ? `<button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="removeRow(${rowIndex})"><i class="fa-solid fa-xmark"></i></button>` : '---'}
            </td>
        `;
        
        tbody.appendChild(tr);
        rowIndex++;
    }

    function escapeHtml(text) {
        if (!text) return '';
        return String(text).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }

    function filterMaterial(idx, key) {
        if (isViewOnlyMode) return;
        const resBox = document.getElementById(`mat_res_${idx}`);
        if (!resBox) return;

        const searchKey = String(key || '').toLowerCase().trim();
        resBox.innerHTML = '';

        if (!materialList || materialList.length === 0) {
            resBox.innerHTML = '<div class="p-2 text-muted small">Chưa có danh mục NVL</div>';
            resBox.style.display = 'block';
            return;
        }

        const filtered = materialList.filter(m => {
            const ten = String(m.ten_nl || '').toLowerCase();
            return ten.includes(searchKey);
        });

        if (filtered.length > 0) {
            filtered.forEach(m => {
                const div = document.createElement('div');
                div.className = 'mat-item-option';
                let tenNlStr = String(m.ten_nl || '').trim();
                div.innerHTML = `<strong class="text-primary">${tenNlStr}</strong>`;
                div.onclick = (e) => {
                    e.stopPropagation();
                    const row = document.getElementById(`row_${idx}`);
                    if (row) { row.querySelector('.input-mat-search').value = tenNlStr; }
                    resBox.style.display = 'none';
                };
                resBox.appendChild(div);
            });
            resBox.style.display = 'block';
        } else {
            resBox.innerHTML = '<div class="p-2 text-muted small">Không tìm thấy NVL tương đương</div>';
            resBox.style.display = 'block';
        }
    }

    function removeRow(idx) {
        if (isViewOnlyMode) return;
        const row = document.getElementById(`row_${idx}`);
        if (row) {
            row.remove();
            document.querySelectorAll('#gridBody tr').forEach((tr, index) => {
                tr.querySelector('td').innerText = index + 1;
            });
        }
    }

    function submitForm() {
        if (isViewOnlyMode) return;
        const form = document.getElementById('formImportSampleNCC');
        if(!form.checkValidity()) { form.reportValidity(); return; }

        Swal.fire({
            title: 'Xác nhận cất phiếu mẫu thử?',
            text: "Dữ liệu mẫu thử NCC sẽ được lưu và chuyển sang danh sách kiểm nghiệm Lab R&D.",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#2563eb',
            confirmButtonText: 'Đồng ý cất'
        }).then((res) => {
            if(res.isConfirmed) {
                fetch("", { method: 'POST', body: new FormData(form) })
                .then(r => r.json()).then(data => {
                    if(data.status === 'success') {
                        Swal.fire({ title: 'Thành công!', text: data.msg, icon: 'success', timer: 1500, showConfirmButton: false }).then(() => {
                            location.reload();
                        });
                    } else {
                        Swal.fire('Lỗi', data.msg, 'error');
                    }
                });
            }
        });
    }
    </script>
</body>
</html>