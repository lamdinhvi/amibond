<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Quản Lý & Kiểm Soát Xuất Mẫu Cho Khách Hàng (R&D / Kinh Doanh) - Chuẩn MISA
 * File: manage_customer_samples.php
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename(__FILE__);
$user_id   = $_SESSION['user_id'] ?? 0;
$user_name = $_SESSION['user_name'] ?? $_SESSION['full_name'] ?? 'Kinh doanh / R&D';

// --- [BƯỚC CHUẨN HÓA]: TỰ ĐỘNG TẠO BẢNG HOẶC BỔ SUNG CỘT NẾU THIẾU ---
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS nhat_ky_xuat_mau (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ma_phieu_mau VARCHAR(50) NOT NULL,
        ngay_xuat DATE NOT NULL,
        ngay_chung_tu DATE NULL,
        ma_kh VARCHAR(50),
        ten_khach_hang VARCHAR(255) NOT NULL,
        nguoi_nhan VARCHAR(150),
        sdt_lien_he VARCHAR(50),
        dia_chi_giao TEXT,
        ma_sp VARCHAR(100) NOT NULL,
        ten_sp VARCHAR(255),
        ma_lo VARCHAR(100),
        quy_cach_mau VARCHAR(100),
        so_luong_mau DECIMAL(10,2) DEFAULT 0.00,
        do_nhot VARCHAR(50),
        do_ph VARCHAR(20),
        ham_luong_ran VARCHAR(50),
        muc_dich_test VARCHAR(255),
        nguoi_lap_phieu VARCHAR(100),
        trang_thai TINYINT(1) DEFAULT 0, -- 0: Đã tạo phiếu/Chờ gửi, 1: Đã gửi, 2: Khách đã phản hồi test
        ket_qua_test TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Kiểm tra bổ sung cột ngay_chung_tu nếu phiên bản cũ chưa có
    $chkCt = $pdo->query("SHOW COLUMNS FROM nhat_ky_xuat_mau LIKE 'ngay_chung_tu'");
    if ($chkCt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE nhat_ky_xuat_mau ADD COLUMN ngay_chung_tu DATE NULL AFTER ngay_xuat");
    }
} catch (Exception $e) {
    die("Lỗi khởi tạo bảng xuất mẫu cho khách hàng: " . $e->getMessage());
}

// --- [ENDPOINT 1]: AJAX LIVE SEARCH TÌM KHÁCH HÀNG ---
if (isset($_GET['search_khach_hang'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $term = trim($_GET['search_khach_hang']);
    try {
        $sql = "SELECT kh.ma_kh, kh.ten_khach_hang, kh.dia_chi_dkkd, kh.ma_so_thue,
                    COALESCE(
                        (SELECT dc.dia_chi_chi_tiet FROM khach_hang_dia_chi dc WHERE dc.ma_kh COLLATE utf8mb4_unicode_ci = kh.ma_kh COLLATE utf8mb4_unicode_ci ORDER BY dc.is_default DESC, dc.id DESC LIMIT 1),
                        kh.dia_chi_dkkd, ''
                    ) as dia_chi_giao,
                    (SELECT lh.ho_ten FROM khach_hang_lien_he lh WHERE lh.ma_kh COLLATE utf8mb4_unicode_ci = kh.ma_kh COLLATE utf8mb4_unicode_ci ORDER BY lh.id DESC LIMIT 1) as nguoi_nhan,
                    (SELECT lh.so_dien_thoai FROM khach_hang_lien_he lh WHERE lh.ma_kh COLLATE utf8mb4_unicode_ci = kh.ma_kh COLLATE utf8mb4_unicode_ci ORDER BY lh.id DESC LIMIT 1) as sdt_lien_he
                FROM danh_muc_khach_hang kh
                WHERE kh.ma_kh LIKE ? OR kh.ten_khach_hang LIKE ?
                LIMIT 15";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(["%$term%", "%$term%"]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- [ENDPOINT 2]: AJAX TẢI DANH MỤC THÀNH PHẨM / SẢN PHẨM ---
if (isset($_GET['get_thanh_pham'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $stmt = $pdo->query("SELECT ma_hang, ten_hang FROM danh_muc_thanh_pham WHERE ma_hang IS NOT NULL AND ma_hang != '' ORDER BY ten_hang ASC");
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- [ENDPOINT 3]: AJAX LẤY CHI TIẾT PHIẾU XUẤT MẪU ĐỂ XEM/SỬA ---
if (isset($_GET['get_detail_phieu'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    $ma_phieu = trim($_GET['get_detail_phieu']);
    try {
        $stmt = $pdo->prepare("SELECT * FROM nhat_ky_xuat_mau WHERE ma_phieu_mau = ? ORDER BY id ASC");
        $stmt->execute([$ma_phieu]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- SINH MÃ PHIẾU XUẤT MẪU (XM2608-001) ---
$prefix = "XM" . date('ym');
$stmt_phieu = $pdo->prepare("SELECT ma_phieu_mau FROM nhat_ky_xuat_mau WHERE ma_phieu_mau LIKE ? ORDER BY id DESC LIMIT 1");
$stmt_phieu->execute([$prefix . '%']);
$last_phieu = $stmt_phieu->fetchColumn();
$num = ($last_phieu) ? (int)substr($last_phieu, -3) + 1 : 1;
$ma_phieu_moi = $prefix . "-" . str_pad($num, 3, '0', STR_PAD_LEFT);

// --- LƯU HOẶC CẬP NHẬT PHIẾU XUẤT MẪU (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_save_xuat_mau'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();
        
        $is_edit       = isset($_POST['is_edit']) && $_POST['is_edit'] === '1';
        $ma_phieu_mau  = trim($_POST['ma_phieu_mau'] ?? '');
        $ngay_xuat     = trim($_POST['ngay_xuat'] ?? date('Y-m-d'));
        $ngay_chung_tu = trim($_POST['ngay_chung_tu'] ?? $ngay_xuat);
        $ma_kh         = trim($_POST['ma_kh'] ?? '');
        $ten_khach_hang= trim($_POST['ten_khach_hang'] ?? '');
        $nguoi_nhan    = trim($_POST['nguoi_nhan'] ?? '');
        $sdt_lien_he   = trim($_POST['sdt_lien_he'] ?? '');
        $dia_chi_giao  = trim($_POST['dia_chi_giao'] ?? '');
        $nguoi_lap     = trim($_POST['nguoi_lap_phieu'] ?? $user_name);

        if (empty($ten_khach_hang)) throw new Exception("Vui lòng nhập tên Khách hàng nhận mẫu!");
        if (empty($_POST['items']) || !is_array($_POST['items'])) throw new Exception("Vui lòng nhập ít nhất một sản phẩm mẫu xuất!");

        if ($is_edit) {
            $pdo->prepare("DELETE FROM nhat_ky_xuat_mau WHERE ma_phieu_mau = ?")->execute([$ma_phieu_mau]);
        }

        $sql_insert = "INSERT INTO nhat_ky_xuat_mau 
            (ma_phieu_mau, ngay_xuat, ngay_chung_tu, ma_kh, ten_khach_hang, nguoi_nhan, sdt_lien_he, dia_chi_giao, ma_sp, ten_sp, ma_lo, quy_cach_mau, so_luong_mau, do_nhot, do_ph, ham_luong_ran, muc_dich_test, nguoi_lap_phieu, trang_thai) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)";
        $stmt_ins = $pdo->prepare($sql_insert);

        foreach ($_POST['items'] as $index => $row) {
            $ma_sp         = trim($row['ma_sp'] ?? '');
            $ten_sp        = trim($row['ten_sp'] ?? '');
            $ma_lo         = trim($row['ma_lo'] ?? '');
            $quy_cach_mau  = trim($row['quy_cach_mau'] ?? 'Hũ 1 KG');
            $so_luong_mau  = (float)($row['so_luong_mau'] ?? 0);
            $do_nhot       = trim($row['do_nhot'] ?? '');
            $do_ph         = trim($row['do_ph'] ?? '');
            $ham_luong_ran = trim($row['ham_luong_ran'] ?? '');
            $muc_dich_test = trim($row['muc_dich_test'] ?? 'Test đánh giá chất lượng sản phẩm mẫu');

            if (empty($ma_sp)) throw new Exception("Dòng số " . ($index + 1) . ": Chưa chọn Mã sản phẩm mẫu!");
            if ($so_luong_mau <= 0) throw new Exception("Dòng số " . ($index + 1) . ": Số lượng mẫu xuất phải lớn hơn 0!");

            $stmt_ins->execute([
                $ma_phieu_mau, $ngay_xuat, $ngay_chung_tu, $ma_kh, $ten_khach_hang,
                $nguoi_nhan, $sdt_lien_he, $dia_chi_giao,
                $ma_sp, $ten_sp, $ma_lo, $quy_cach_mau, $so_luong_mau,
                $do_nhot, $do_ph, $ham_luong_ran, $muc_dich_test, $nguoi_lap
            ]);
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Lưu phiếu xuất mẫu [$ma_phieu_mau] thành công!", 'ma_phieu' => $ma_phieu_mau], JSON_UNESCAPED_UNICODE);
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

if ($from_date) { $where[] = "ngay_xuat >= ?"; $params[] = $from_date; }
if ($to_date)   { $where[] = "ngay_xuat <= ?"; $params[] = $to_date; }
$where_clause = implode(" AND ", $where);

$sql_list = "SELECT ma_phieu_mau, ngay_xuat, ngay_chung_tu, ma_kh, ten_khach_hang, nguoi_nhan, sdt_lien_he, dia_chi_giao, nguoi_lap_phieu,
                COUNT(id) as tong_so_dong,
                SUM(so_luong_mau) as tong_so_luong,
                GROUP_CONCAT(DISTINCT ten_sp SEPARATOR ', ') as danh_sach_sp,
                MAX(trang_thai) as trang_thai_phieu
            FROM nhat_ky_xuat_mau 
            WHERE $where_clause
            GROUP BY ma_phieu_mau, ngay_xuat, ngay_chung_tu, ma_kh, ten_khach_hang, nguoi_nhan, sdt_lien_he, dia_chi_giao, nguoi_lap_phieu
            ORDER BY ngay_xuat DESC, id DESC";
$stmt_list = $pdo->prepare($sql_list);
$stmt_list->execute($params);
$list_phieu = $stmt_list->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Quản Lý Xuất Mẫu Gửi Khách Hàng</title>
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
        .misa-table { width: 100%; border-collapse: collapse; min-width: 1350px; }
        .misa-table th { background: linear-gradient(to bottom, #f0f5fc, #d5e4f7); border: 1px solid #99bbe8; padding: 4px 6px; font-weight: bold; text-align: center; font-size: 11px; color: #00264d; white-space: nowrap; position: sticky; top: 0; z-index: 2; }
        .misa-table td { border: 1px solid #d0d0d0; padding: 2px 3px; vertical-align: middle; }
        .misa-table tr:hover { background: #eef6ff; }

        .search-results { z-index: 1050; max-height: 200px; overflow-y: auto; border-radius: 3px; background: white; border: 1px solid #003366; display: none; box-shadow: 0 4px 8px rgba(0,0,0,0.15); }
        .kh-item-option { padding: 4px 8px; cursor: pointer; border-bottom: 1px solid #f0f0f0; font-size: 11.5px; }
        .kh-item-option:hover { background-color: #ffe8a6; font-weight: bold; }
        .misa-stamp-badge { position: absolute; right: 15px; top: 10px; border: 2px solid #2563eb; color: #2563eb; font-weight: 900; padding: 2px 8px; border-radius: 3px; font-size: 11.5px; text-transform: uppercase; background: #fff; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>
        
        <!-- TIÊU ĐỀ & NÚT THÊM MỚI -->
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div>
                <h4 class="fw-bold text-dark mb-0"><i class="fa-solid fa-box-open text-primary me-2"></i>QUẢN LÝ XUẤT MẪU GỬI KHÁCH HÀNG</h4>
                <p class="text-muted small mb-0">Theo dõi lịch sử phát lệnh xuất mẫu sản phẩm/keo cho khách hàng test thử - Tiêu chuẩn MISA</p>
            </div>
            <div>
                <button onclick="moModalThemMoi()" class="btn btn-sm btn-primary fw-bold px-3"><i class="fa-solid fa-plus me-1"></i> + Lập phiếu xuất mẫu (F2)</button>
            </div>
        </div>

        <!-- BỘ LỌC THỜI GIAN -->
        <div class="bg-white p-2 border rounded mb-2 shadow-sm">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Từ ngày xuất</label>
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?= htmlspecialchars($from_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1">Đến ngày xuất</label>
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?= htmlspecialchars($to_date, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-dark btn-sm w-100 fw-semibold"><i class="fa-solid fa-filter me-1"></i> Lọc dữ liệu</button>
                    <a href="manage_customer_samples.php" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-rotate-left"></i></a>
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
                <table class="table table-hover table-custom align-middle mb-0" id="tableXuatMauList" style="width:100%;">
                    <thead>
                        <tr>
                            <th class="text-center">STT</th>
                            <th>Ngày Xuất</th>
                            <th>Số Phiếu Xuất</th>
                            <th>Mã KH</th>
                            <th>Tên Khách Hàng</th>
                            <th>Người Nhận</th>
                            <th>SĐT Nhận</th>
                            <th class="text-end">Tổng SL Mẫu</th>
                            <th>Danh Sách Sản Phẩm Mẫu</th>
                            <th>Người Lập</th>
                            <th class="text-center">Trạng Thái</th>
                            <th class="text-center">Thao Tác</th>
                        </tr>
                        <tr class="bg-light">
                            <th></th>
                            <th><input type="text" class="column-search-input" placeholder="Ngày..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Số phiếu..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Mã KH..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Tên KH..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Người nhận..."></th>
                            <th><input type="text" class="column-search-input" placeholder="SĐT..."></th>
                            <th><input type="text" class="column-search-input text-end" placeholder="SL..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Sản phẩm..."></th>
                            <th><input type="text" class="column-search-input" placeholder="Người lập..."></th>
                            <th></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($list_phieu as $stt => $row): ?>
                            <tr data-ma-phieu="<?= htmlspecialchars($row['ma_phieu_mau'], ENT_QUOTES, 'UTF-8') ?>">
                                <td class="text-center fw-bold text-muted"><?= $stt + 1 ?></td>
                                <td class="font-monospace"><?= date('d/m/Y', strtotime($row['ngay_xuat'])) ?></td>
                                <td class="fw-bold text-primary font-monospace"><?= htmlspecialchars($row['ma_phieu_mau'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-monospace"><?= htmlspecialchars($row['ma_kh'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($row['ten_khach_hang'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($row['nguoi_nhan'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="font-monospace"><?= htmlspecialchars($row['sdt_lien_he'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-end fw-bold font-monospace text-success"><?= number_format($row['tong_so_luong'], 2) ?></td>
                                <td><?= htmlspecialchars($row['danh_sach_sp'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($row['nguoi_lap_phieu'] ?: '---', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="text-center">
                                    <?php if ($row['trang_thai_phieu'] == 1): ?>
                                        <span class="badge bg-primary">Đã gửi</span>
                                    <?php elseif ($row['trang_thai_phieu'] == 2): ?>
                                        <span class="badge bg-success">Khách đã phản hồi</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Chờ gửi mẫu</span>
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

    <!-- MODAL POPUP MISA XUẤT MẪU -->
    <div class="modal fade" id="modalMisaDocument" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-fullscreen p-2">
            <div class="modal-content border-0 bg-transparent">
                <div class="misa-window">
                    
                    <!-- TITLE BAR -->
                    <div class="misa-titlebar">
                        <span id="modalMisaTitle"><i class="fa-solid fa-box-open me-2"></i>Lập Phiếu Xuất Mẫu Gửi Khách Hàng - Kinh Doanh / R&D</span>
                        <div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    </div>

                    <!-- TOOLBAR -->
                    <div class="misa-toolbar">
                        <button type="button" class="misa-btn" onclick="moModalThemMoi()"><i class="fa-solid fa-file-circle-plus"></i>Thêm mới</button>
                        <button type="button" class="misa-btn" id="btnModalSave" onclick="submitForm()"><i class="fa-solid fa-floppy-disk text-primary"></i>Cất phiếu</button>
                        <button type="button" class="misa-btn" onclick="location.reload()"><i class="fa-solid fa-rotate-left"></i>Hoàn</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn" id="btnModalAddRow" onclick="addNewRow()"><i class="fa-solid fa-plus text-success"></i>Thêm dòng</button>
                        <div class="misa-btn-sep"></div>
                        <button type="button" class="misa-btn" onclick="location.reload()"><i class="fa-solid fa-arrows-rotate"></i>Nạp lại</button>
                        <button type="button" class="misa-btn" data-bs-dismiss="modal"><i class="fa-solid fa-power-off text-danger"></i>Đóng</button>
                    </div>

                    <form id="formXuatMau">
                        <input type="hidden" name="action_save_xuat_mau" value="1">
                        <input type="hidden" name="is_edit" id="is_edit" value="0">
                        <input type="hidden" name="ma_phieu_mau" id="modal_ma_phieu_mau" value="<?= htmlspecialchars($ma_phieu_moi) ?>">
                        <input type="hidden" name="ma_kh" id="ma_kh">

                        <!-- TOP FORM HEADER -->
                        <div class="misa-form-header position-relative">
                            <div class="misa-stamp-badge"><i class="fa-solid fa-paper-plane me-1"></i>XUẤT MẪU KH</div>

                            <!-- SUB TABS MISA -->
                            <div class="misa-sub-tabs">
                                <div class="misa-sub-tab active" id="subTab1" onclick="switchTab(1)">1. Thông tin chung & Khách hàng</div>
                                <div class="misa-sub-tab" id="subTab2" onclick="switchTab(2)">2. Địa chỉ giao hàng & Diễn giải</div>
                            </div>

                            <!-- TAB CONTENT 1 -->
                            <div id="subTabContent1" class="pt-2">
                                <div class="row g-2">
                                    <div class="col-md-7">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Khách hàng nhận mẫu</span>
                                            <div class="misa-field mt-1 position-relative">
                                                <label>Khách hàng (*)</label>
                                                <input type="text" id="kh_search" name="ten_khach_hang" class="misa-input fw-bold text-primary" placeholder="Gõ tìm mã hoặc tên khách hàng..." autocomplete="off" required oninput="searchKhachHang(this.value)">
                                                <div id="kh_results" class="list-group position-absolute w-100 shadow-lg search-results" style="top: 23px; left: 110px; right: 0;"></div>
                                            </div>
                                            <div class="misa-field">
                                                <label>Người nhận mẫu</label>
                                                <input type="text" id="nguoi_nhan" name="nguoi_nhan" class="misa-input" placeholder="Tên người nhận đại diện...">
                                            </div>
                                            <div class="misa-field">
                                                <label>Điện thoại</label>
                                                <input type="text" id="sdt_lien_he" name="sdt_lien_he" class="misa-input" placeholder="SĐT người nhận...">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-5">
                                        <div class="misa-box h-100">
                                            <span class="misa-box-title">Chứng từ xuất mẫu</span>
                                            <div class="misa-field mt-1">
                                                <label>Ngày xuất mẫu</label>
                                                <input type="date" name="ngay_xuat" id="ngay_xuat" class="misa-input" value="<?= date('Y-m-d') ?>" required>
                                            </div>
                                            <div class="misa-field">
                                                <label>Ngày chứng từ</label>
                                                <input type="date" name="ngay_chung_tu" id="ngay_chung_tu" class="misa-input" value="<?= date('Y-m-d') ?>">
                                            </div>
                                            <div class="misa-field">
                                                <label>Người lập phiếu</label>
                                                <input type="text" name="nguoi_lap_phieu" class="misa-input bg-light fw-bold" value="<?= htmlspecialchars($user_name) ?>" readonly>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- TAB CONTENT 2 -->
                            <div id="subTabContent2" class="pt-2 d-none">
                                <div class="misa-box">
                                    <span class="misa-box-title">Địa chỉ & Ghi chú giao hàng</span>
                                    <div class="misa-field mt-1">
                                        <label>Địa chỉ giao</label>
                                        <input type="text" id="dia_chi_giao" name="dia_chi_giao" class="misa-input" placeholder="Địa chỉ chi tiết giao mẫu cho khách...">
                                    </div>
                                    <div class="misa-field">
                                        <label>Diễn giải chung</label>
                                        <input type="text" class="misa-input" value="Xuất mẫu sản phẩm/keo cho khách hàng chạy thử máy và đánh giá">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- BẢNG GRID DỮ LIỆU CHI TIẾT SẢN PHẨM MẪU -->
                        <div class="grid-wrapper">
                            <table class="misa-table" id="gridProducts">
                                <thead>
                                    <tr>
                                        <th style="width: 30px;">#</th>
                                        <th style="width: 140px;">Mã sản phẩm</th>
                                        <th style="width: 200px;">Tên sản phẩm mẫu</th>
                                        <th style="width: 100px;">Số lô mẫu</th>
                                        <th style="width: 100px;">Quy cách</th>
                                        <th style="width: 80px;">Số lượng</th>
                                        <th style="width: 80px;">Độ nhớt</th>
                                        <th style="width: 60px;">pH</th>
                                        <th style="width: 70px;">Hàm lượng %</th>
                                        <th style="width: 180px;">Mục đích test</th>
                                        <th style="width: 40px;">Xóa</th>
                                    </tr>
                                </thead>
                                <tbody id="gridBody"></tbody>
                            </table>
                        </div>

                        <!-- BOTTOM SUMMARY / ACTIONS -->
                        <div class="p-2 bg-light border-top d-flex justify-content-between align-items-center" style="font-size: 11.5px;">
                            <div>
                                <button type="button" class="btn btn-sm btn-outline-primary fw-bold px-2 py-1" id="btnModalAddRowBottom" onclick="addNewRow()">
                                    <i class="fa-solid fa-plus me-1"></i> Thêm dòng sản phẩm (F4)
                                </button>
                            </div>
                            <div class="fw-bold text-danger">
                                * Kiểm tra kỹ thông số kỹ thuật (Độ nhớt, pH, hàm lượng rắn) trước khi bấm Cất phiếu.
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
    let thanhPhamList = [];
    let rowIndex = 0;
    let selectedMaPhieuGlobal = '';
    let isViewOnlyMode = false;
    const modalMisaObj = new bootstrap.Modal(document.getElementById('modalMisaDocument'));

    $(document).ready(function() {
        var table = $('#tableXuatMauList').DataTable({
            "scrollX": true,
            "scrollCollapse": true,
            "language": {
                "sProcessing": "Đang xử lý...", "sLengthMenu": "Hiển thị _MENU_ dòng",
                "sZeroRecords": "Không tìm thấy dữ liệu", "sInfo": "Hiển thị _START_ đến _END_ trong tổng số _TOTAL_ dòng",
                "sSearch": "Tìm kiếm:", "oPaginate": { "sFirst": "Đầu", "sPrevious": "Trước", "sNext": "Tiếp", "sLast": "Cuối" }
            },
            "pageLength": 15, "order": []
        });

        var clickTimer = null;
        $('#tableXuatMauList').on('click', 'tbody tr', function(e) {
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
                    $('#tableXuatMauList tbody tr').removeClass('selected-row');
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

        // Tải danh mục thành phẩm
        fetch("?get_thanh_pham=1")
            .then(r => r.json())
            .then(data => { thanhPhamList = data || []; });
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

    function searchKhachHang(keyword) {
        if (isViewOnlyMode) return;
        const khResults = document.getElementById('kh_results');
        if (!keyword || keyword.length < 1) { khResults.style.display = 'none'; return; }

        fetch(`?search_khach_hang=${encodeURIComponent(keyword)}`)
            .then(r => r.json())
            .then(data => {
                khResults.innerHTML = '';
                if (data && data.length > 0) {
                    data.forEach(kh => {
                        let div = document.createElement('div');
                        div.className = 'kh-item-option';
                        div.innerHTML = `<strong class="text-primary">${kh.ma_kh}</strong> - ${kh.ten_khach_hang}`;
                        div.onclick = (e) => {
                            e.stopPropagation();
                            document.getElementById('kh_search').value = kh.ten_khach_hang;
                            document.getElementById('ma_kh').value = kh.ma_kh;
                            document.getElementById('nguoi_nhan').value = kh.nguoi_nhan || '';
                            document.getElementById('sdt_lien_he').value = kh.sdt_lien_he || '';
                            document.getElementById('dia_chi_giao').value = kh.dia_chi_giao || kh.dia_chi_dkkd || '';
                            khResults.style.display = 'none';
                        };
                        khResults.appendChild(div);
                    });
                    khResults.style.display = 'block';
                } else {
                    khResults.innerHTML = '<div class="p-2 text-muted small">Không tìm thấy KH (Sẽ lưu tên tự do)</div>';
                    khResults.style.display = 'block';
                }
            });
    }

    document.addEventListener('click', function(e) {
        if (!e.target.closest('#kh_search') && !e.target.closest('#kh_results')) {
            document.getElementById('kh_results').style.display = 'none';
        }
    });

    function moModalThemMoi() {
        isViewOnlyMode = false;
        document.getElementById('formXuatMau').reset();
        document.getElementById('is_edit').value = '0';
        document.getElementById('btnModalSave').style.display = 'flex';
        document.getElementById('btnModalAddRow').style.display = 'flex';
        document.getElementById('btnModalAddRowBottom').style.display = 'inline-block';
        document.getElementById('gridBody').innerHTML = '';
        rowIndex = 0;

        document.getElementById('modal_ma_phieu_mau').value = '<?= htmlspecialchars($ma_phieu_moi) ?>';
        addNewRow();
        modalMisaObj.show();
    }

    function suaPhieuChon() {
        if (!selectedMaPhieuGlobal) {
            Swal.fire('Thông báo', 'Vui lòng chọn một phiếu xuất mẫu trong danh sách phía trên để sửa!', 'warning');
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
                    Swal.fire('Lỗi', 'Không tìm thấy dữ liệu phiếu xuất mẫu!', 'error');
                    return;
                }

                let first = data[0];
                document.getElementById('is_edit').value = isView ? '0' : '1';
                document.getElementById('modal_ma_phieu_mau').value = first.ma_phieu_mau;
                document.getElementById('ngay_xuat').value = first.ngay_xuat;
                if(first.ngay_chung_tu) document.getElementById('ngay_chung_tu').value = first.ngay_chung_tu;
                document.getElementById('kh_search').value = first.ten_khach_hang;
                document.getElementById('ma_kh').value = first.ma_kh || '';
                document.getElementById('nguoi_nhan').value = first.nguoi_nhan || '';
                document.getElementById('sdt_lien_he').value = first.sdt_lien_he || '';
                document.getElementById('dia_chi_giao').value = first.dia_chi_giao || '';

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

    function addNewRow() {
        if (isViewOnlyMode) return;
        addNewRowWithData(null, false);
    }

    function addNewRowWithData(itemData, isView) {
        const tbody = document.getElementById('gridBody');
        const tr = document.createElement('tr');
        tr.id = `row_${rowIndex}`;
        
        let dis = isView ? 'readonly disabled' : '';
        let maSp = itemData ? (itemData.ma_sp || '') : '';
        let tenSp = itemData ? (itemData.ten_sp || '') : '';
        let maLo = itemData ? (itemData.ma_lo || '') : '';
        let quyCach = itemData ? (itemData.quy_cach_mau || 'Hũ 1 KG') : 'Hũ 1 KG';
        let soLuong = itemData ? (itemData.so_luong_mau || 1.0) : 1.0;
        let doNhot = itemData ? (itemData.do_nhot || '') : '';
        let doPh = itemData ? (itemData.do_ph || '') : '';
        let hamLuong = itemData ? (itemData.ham_luong_ran || '') : '';
        let mucDich = itemData ? (itemData.muc_dich_test || 'Test đánh giá chất lượng sản phẩm mẫu') : 'Test đánh giá chất lượng sản phẩm mẫu';

        let optionsHtml = '<option value="">-- Chọn sản phẩm --</option>';
        thanhPhamList.forEach(tp => {
            let sel = (tp.ma_hang === maSp) ? 'selected' : '';
            optionsHtml += `<option value="${escapeHtml(tp.ma_hang)}" data-ten="${escapeHtml(tp.ten_hang)}" ${sel}>${escapeHtml(tp.ma_hang)} - ${escapeHtml(tp.ten_hang)}</option>`;
        });

        tr.innerHTML = `
            <td class="text-center bg-light fw-bold text-muted">${tbody.children.length + 1}</td>
            <td>
                <select name="items[${rowIndex}][ma_sp]" class="misa-input fw-bold text-primary" ${dis} onchange="chonSanPham(this, ${rowIndex})">
                    ${optionsHtml}
                </select>
            </td>
            <td>
                <input type="text" name="items[${rowIndex}][ten_sp]" class="misa-input input-tensp" value="${escapeHtml(tenSp)}" placeholder="Tên sản phẩm mẫu..." ${dis}>
            </td>
            <td>
                <input type="text" name="items[${rowIndex}][ma_lo]" class="misa-input text-center font-monospace text-danger" value="${escapeHtml(maLo)}" placeholder="Số lô" ${dis}>
            </td>
            <td>
                <select name="items[${rowIndex}][quy_cach_mau]" class="misa-input" ${dis}>
                    <option value="Hũ 1 KG" ${quyCach==='Hũ 1 KG'?'selected':''}>Hũ 1 KG</option>
                    <option value="Hũ 2 KG" ${quyCach==='Hũ 2 KG'?'selected':''}>Hũ 2 KG</option>
                    <option value="Can 5 KG" ${quyCach==='Can 5 KG'?'selected':''}>Can 5 KG</option>
                    <option value="Chai 0.5 KG" ${quyCach==='Chai 0.5 KG'?'selected':''}>Chai 0.5 KG</option>
                    <option value="Thùng 20 KG" ${quyCach==='Thùng 20 KG'?'selected':''}>Thùng 20 KG</option>
                    <option value="Túi mẫu" ${quyCach==='Túi mẫu'?'selected':''}>Túi mẫu</option>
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
            <td>
                <input type="text" name="items[${rowIndex}][muc_dich_test]" class="misa-input" value="${escapeHtml(mucDich)}" placeholder="Mục đích test..." ${dis}>
            </td>
            <td class="text-center">
                ${!isView ? `<button type="button" class="btn btn-sm btn-link text-danger p-0" onclick="removeRow(${rowIndex})"><i class="fa-solid fa-xmark"></i></button>` : '---'}
            </td>
        `;
        
        tbody.appendChild(tr);
        rowIndex++;
    }

    function chonSanPham(selectEl, idx) {
        let opt = selectEl.options[selectEl.selectedIndex];
        let tenHang = opt.getAttribute('data-ten') || '';
        const tr = document.getElementById(`row_${idx}`);
        if (tr) {
            tr.querySelector('.input-tensp').value = tenHang;
        }
    }

    function escapeHtml(text) {
        if (!text) return '';
        return String(text).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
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
        const form = document.getElementById('formXuatMau');
        if(!form.checkValidity()) { form.reportValidity(); return; }

        Swal.fire({
            title: 'Xác nhận cất phiếu xuất mẫu?',
            text: "Hệ thống sẽ ghi nhận lịch sử xuất mẫu sản phẩm gửi cho khách hàng.",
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