<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Trạm Điều Phối & Phê Duyệt Xuất Bãi - V14.0 (Tích hợp Sổ Chi Tiết Công Nợ)
 * Cập nhật: Chuẩn hóa hạch toán Nợ 131 (Tổng sau thuế), Có 5111 (Doanh thu trước thuế) & Có 33311 (Thuế GTGT đầu ra)
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// ==========================================
// 1. XỬ LÝ AJAX KHI BẤM XÁC NHẬN BỐC XE & GHI SỔ CÔNG NỢ
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_confirm_ajax'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    
    $ma_phieu_duyet = trim($_POST['ma_phieu'] ?? '');

    if (empty($ma_phieu_duyet)) {
        echo json_encode(['success' => false, 'message' => 'Mã phiếu xuất kho không hợp lệ!'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        $pdo->beginTransaction();
        
        // 1. Kiểm tra trạng thái phiếu và khóa dòng tránh trùng lặp thao tác
        $stmt_check = $pdo->prepare("SELECT trang_thai FROM nhat_ky_xuat_kho WHERE CONVERT(ma_phieu USING utf8mb4) = CONVERT(? USING utf8mb4) FOR UPDATE");
        $stmt_check->execute([$ma_phieu_duyet]);
        $status_curr = $stmt_check->fetchColumn();

        if ($status_curr === false) {
            throw new Exception("Không tìm thấy dữ liệu phiếu [{$ma_phieu_duyet}] trên hệ thống!");
        }
        if ((int)$status_curr === 1) {
            throw new Exception("Phiếu [{$ma_phieu_duyet}] này đã được phê duyệt xuất bãi & ghi sổ công nợ trước đó!");
        }

        // 2. Lấy chi tiết hàng xuất để tiến hành trừ tồn kho
        $stmt_items = $pdo->prepare("SELECT * FROM nhat_ky_xuat_kho WHERE CONVERT(ma_phieu USING utf8mb4) = CONVERT(? USING utf8mb4)");
        $stmt_items->execute([$ma_phieu_duyet]);
        $items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($items)) {
            throw new Exception("Phiếu xuất kho này chưa có dòng sản phẩm nào!");
        }

        $tong_tien_chua_vat = 0;
        $tong_tien_vat = 0;
        $tong_tien_sau_vat = 0;

        foreach ($items as $item) {
            // 2a. Trừ tồn kho bãi chi tiết theo Lô
            $stmt_sub_lo = $pdo->prepare("UPDATE kho_thanh_pham_chi_tiet 
                                          SET so_kien = GREATEST(0, so_kien - ?) 
                                          WHERE CONVERT(ma_sp USING utf8mb4) = CONVERT(? USING utf8mb4) 
                                            AND CONVERT(ma_lo USING utf8mb4) = CONVERT(? USING utf8mb4)");
            $stmt_sub_lo->execute([$item['so_kien'], $item['ma_sp'], $item['ma_lo']]);

            // 2b. Trừ tồn kho tổng hợp hiện tại (theo KG)
            $stmt_sub_ton = $pdo->prepare("UPDATE ton_kho_hien_tai 
                                           SET so_luong_ton = GREATEST(0, so_luong_ton - ?) 
                                           WHERE CONVERT(ma_hang USING utf8mb4) = CONVERT(? USING utf8mb4)");
            $stmt_sub_ton->execute([$item['khoi_luong_kg'], $item['ma_sp']]);

            // Tính toán dòng tiền chuẩn xác bao gồm VAT
            $tien_dong_chua_vat = (float)($item['tong_tien_phieu'] ?? 0);
            $tien_dong_vat      = (float)($item['tien_thue_vat'] ?? 0);
            $tien_dong_co_vat   = (float)($item['tong_tien_co_vat'] ?? ($tien_dong_chua_vat + $tien_dong_vat));

            $tong_tien_chua_vat += $tien_dong_chua_vat;
            $tong_tien_vat      += $tien_dong_vat;
            $tong_tien_sau_vat  += $tien_dong_co_vat;
        }

        // 3. Lấy ma_kh và thông tin đối tác chính xác
        $stmt_kh = $pdo->prepare("SELECT ma_kh, ten_khach_hang FROM nhat_ky_gia_xuat_ban WHERE CONVERT(ma_phieu USING utf8mb4) = CONVERT(? USING utf8mb4) LIMIT 1");
        $stmt_kh->execute([$ma_phieu_duyet]);
        $kh_info = $stmt_kh->fetch(PDO::FETCH_ASSOC);

        $ma_kh_duyet = $kh_info['ma_kh'] ?? '';
        $ten_kh_duyet = $kh_info['ten_khach_hang'] ?? ($items[0]['khach_hang'] ?? '');
        
        // Thiết lập giá trị mặc định cho hóa đơn VAT/Chứng từ
        $so_hd_duyet = $items[0]['so_hoa_don'] ?? $ma_phieu_duyet;
        $ky_hieu_hd  = 'BH';
        $mau_so_hd   = '1';

        if (empty($ma_kh_duyet)) {
            $stmt_find_kh = $pdo->prepare("SELECT ma_kh FROM danh_muc_khach_hang WHERE CONVERT(ten_khach_hang USING utf8mb4) = CONVERT(? USING utf8mb4) LIMIT 1");
            $stmt_find_kh->execute([$ten_kh_duyet]);
            $ma_kh_duyet = $stmt_find_kh->fetchColumn() ?: '';
        }

        // 4. Cập nhật trạng thái phiếu đã hoàn thành xuất bãi (trang_thai = 1)
        $pdo->prepare("UPDATE nhat_ky_xuat_kho SET trang_thai = 1 WHERE CONVERT(ma_phieu USING utf8mb4) = CONVERT(? USING utf8mb4)")->execute([$ma_phieu_duyet]);
        $pdo->prepare("UPDATE nhat_ky_gia_xuat_ban SET trang_thai = 1 WHERE CONVERT(ma_phieu USING utf8mb4) = CONVERT(? USING utf8mb4)")->execute([$ma_phieu_duyet]);
        
        // 5. GHI SỔ NHẬT KÝ MASTER & DETAIL (so_nhat_ky_ngan_hang & so_nhat_ky_ngan_hang_chi_tiet)
        $sql_master = "INSERT INTO so_nhat_ky_ngan_hang 
                       (ngay_hach_toan, ngay_chung_tu, so_chung_tu, tk_ngan_hang, loai_chung_tu, ma_kh, ten_doi_tuong, ly_do_thu_chi, tong_tien, tien_thue_vat, tong_tien_sau_thue, mau_so_hd, ky_hieu_hd, so_hoa_don, ngay_hoa_don, trang_thai, ngay_tao) 
                       VALUES (CURRENT_DATE, CURRENT_DATE, ?, '131', 'BAN_HANG', ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_DATE, 1, NOW())
                       ON DUPLICATE KEY UPDATE trang_thai = 1, tong_tien = VALUES(tong_tien), tien_thue_vat = VALUES(tien_thue_vat), tong_tien_sau_thue = VALUES(tong_tien_sau_thue)";
        
        $ly_do_xuat = "Xuất kho bán hàng thương mại cho " . $ten_kh_duyet;
        $stmt_m = $pdo->prepare($sql_master);
        $stmt_m->execute([
            $ma_phieu_duyet, 
            $ma_kh_duyet, 
            $ten_kh_duyet, 
            $ly_do_xuat, 
            $tong_tien_chua_vat,
            $tong_tien_vat,
            $tong_tien_sau_vat, 
            $mau_so_hd, 
            $ky_hieu_hd, 
            $so_hd_duyet
        ]);
        
        // Lấy ID chứng từ master vừa INSERT/UPDATE
        $stmt_get_id = $pdo->prepare("SELECT id FROM so_nhat_ky_ngan_hang WHERE CONVERT(so_chung_tu USING utf8mb4) = CONVERT(? USING utf8mb4)");
        $stmt_get_id->execute([$ma_phieu_duyet]);
        $nk_id = $stmt_get_id->fetchColumn();

        if ($nk_id) {
            // Xóa chi tiết cũ nếu có để làm sạch dữ liệu
            $pdo->prepare("DELETE FROM so_nhat_ky_ngan_hang_chi_tiet WHERE chung_tu_id = ?")->execute([$nk_id]);

            // 5a. Ghi nhận Doanh thu bán hàng (Có TK 5111) theo tiền hàng chưa VAT
            $sql_dt = "INSERT INTO so_nhat_ky_ngan_hang_chi_tiet 
                       (chung_tu_id, dien_giai, ma_sp, tk_no, tk_co, so_tien, khoan_muc_cp) 
                       VALUES (?, ?, ?, '131', '5111', ?, 'Doanh thu bán hàng thương mại')";
            $stmt_dt = $pdo->prepare($sql_dt);

            foreach ($items as $it) {
                $dien_giai_sp = "Xuất bán mã hàng " . $it['ma_sp'] . " - Lô " . $it['ma_lo'] . " (SL: " . number_format($it['so_kien']) . " kiện)";
                $stmt_dt->execute([$nk_id, $dien_giai_sp, $it['ma_sp'], (float)$it['tong_tien_phieu']]);
            }

            // 5b. Ghi nhận Thuế GTGT đầu ra (Có TK 33311) nếu có thuế
            if ($tong_tien_vat > 0) {
                $sql_vat = "INSERT INTO so_nhat_ky_ngan_hang_chi_tiet 
                            (chung_tu_id, dien_giai, ma_sp, tk_no, tk_co, so_tien, khoan_muc_cp) 
                            VALUES (?, ?, ?, '131', '33311', ?, 'Thuế GTGT đầu ra')";
                $pdo->prepare($sql_vat)->execute([
                    $nk_id,
                    "Thuế GTGT đầu ra - " . $ma_phieu_duyet,
                    $items[0]['ma_sp'] ?? '',
                    $tong_tien_vat
                ]);
            }
        }

        // 6. GHI SỔ CÔNG NỢ CHI TIẾT (so_chi_tiet_cong_no) & SỔ DƯ TỔNG HỢP (so_du_cong_no) theo GIÁ TRỊ SAU THUẾ
        if (!empty($ma_kh_duyet) && $tong_tien_sau_vat > 0) {
            
            // 6a. Ghi nhận Phát Sinh Nợ vào Sổ Chi Tiết Công Nợ (SAU THUẾ)
            $stmt_check_cn = $pdo->prepare("SELECT COUNT(*) FROM so_chi_tiet_cong_no WHERE CONVERT(so_chung_tu USING utf8mb4) = CONVERT(? USING utf8mb4)");
            $stmt_check_cn->execute([$ma_phieu_duyet]);
            
            if ($stmt_check_cn->fetchColumn() == 0) {
                $sql_ct_cn = "INSERT INTO so_chi_tiet_cong_no 
                              (ngay_hach_toan, ngay_chung_tu, so_chung_tu, ma_doi_tuong, ten_doi_tuong, dien_giai, ps_no, ps_co, loai_doi_tuong, tk_cong_no, so_hoa_don, trang_thai, created_at) 
                              VALUES (CURRENT_DATE, CURRENT_DATE, ?, ?, ?, ?, ?, 0.00, 'KH', '131', ?, 1, NOW())";
                $pdo->prepare($sql_ct_cn)->execute([
                    $ma_phieu_duyet,
                    $ma_kh_duyet,
                    $ten_kh_duyet,
                    "Xuất hàng bán thương mại theo phiếu " . $ma_phieu_duyet . " (Đã bao gồm VAT)",
                    $tong_tien_sau_vat, // Bắt buộc ghi sổ công nợ SAU THUẾ
                    $so_hd_duyet
                ]);
            }

            // 6b. Cập nhật Sổ Dư Công Nợ Tổng Hợp (Ghi nhận phát sinh Nợ SAU THUẾ)
            $sql_tong_cn = "INSERT INTO so_du_cong_no (ma_doi_tuong, ten_doi_tuong, loai_doi_tuong, so_du_dau_ky, tong_phat_sinh_no, tong_phat_sinh_co, ngay_cap_nhat) 
                            VALUES (?, ?, 'KH', 0.00, ?, 0.00, NOW()) 
                            ON DUPLICATE KEY UPDATE 
                                tong_phat_sinh_no = IFNULL(tong_phat_sinh_no, 0) + VALUES(tong_phat_sinh_no),
                                ngay_cap_nhat = NOW()";
            $pdo->prepare($sql_tong_cn)->execute([
                $ma_kh_duyet,
                $ten_kh_duyet,
                $tong_tien_sau_vat
            ]);
        }

        $pdo->commit();
        echo json_encode([
            'success' => true, 
            'message' => "Đã duyệt xuất bãi phiếu [{$ma_phieu_duyet}]! Hệ thống đã trừ kho và tự động ghi sổ công nợ SAU THUẾ (NỢ +".number_format($tong_tien_sau_vat)." VNĐ) cho khách hàng {$ten_kh_duyet}."
        ], JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 2. TẢI DỮ LIỆU TRANG HIỂN THỊ
// ==========================================
$filter_status = $_GET['status'] ?? 'all';
$ma_phieu_active = $_GET['ma_phieu'] ?? '';

// Truy vấn danh sách tổng hợp
$sql = "SELECT DISTINCT ma_phieu, khach_hang, ngay_xuat, trang_thai, 
        SUM(so_kien) as tong_so_kien, SUM(khoi_luong_kg) as tong_khoi_luong,
        SUM(COALESCE(tong_tien_co_vat, tong_tien_phieu)) as tong_gia_tri
        FROM nhat_ky_xuat_kho ";

if ($filter_status === '0') {
    $sql .= " WHERE trang_thai = 0 ";
} elseif ($filter_status === '1') {
    $sql .= " WHERE trang_thai = 1 ";
}
$sql .= " GROUP BY ma_phieu, khach_hang, ngay_xuat, trang_thai ORDER BY ngay_xuat DESC, id DESC";
$orders = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// Tự động chọn phiếu đầu tiên nếu chưa chọn
if (empty($ma_phieu_active) && !empty($orders)) {
    $ma_phieu_active = $orders[0]['ma_phieu'];
}

// Lấy chi tiết phiếu được chọn
$active_master = null;
$active_details = [];
if (!empty($ma_phieu_active)) {
    $stmt_m = $pdo->prepare("SELECT * FROM nhat_ky_xuat_kho WHERE CONVERT(ma_phieu USING utf8mb4) = CONVERT(? USING utf8mb4)");
    $stmt_m->execute([$ma_phieu_active]);
    $active_details = $stmt_m->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($active_details)) {
        $active_master = $active_details[0];
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AMIBOND | Trạm Điều Phối Xuất Kho Bãi</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --ami-navy: #1e293b; --ami-green: #059669; --ami-orange: #ea580c; }
        body { background-color: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .main-card { border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); overflow: hidden; }
        .card-title-bar { background: var(--ami-navy); color: white; padding: 16px 20px; }
        .nav-tabs .nav-link { color: #64748b; font-weight: 600; border: none; padding: 10px 18px; border-bottom: 3px solid transparent; }
        .nav-tabs .nav-link.active { color: #0f172a; font-weight: 800; border-bottom-color: var(--ami-green); background: #eb520b; }
        .list-order-item { border-left: 4px solid transparent; transition: all 0.2s; cursor: pointer; }
        .list-order-item:hover { background-color: #f8fafc; }
        .list-order-item.active { background-color: #f0fdf4; border-left-color: var(--ami-green); }
        .font-mono { font-family: 'Consolas', monospace; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        
        <!-- HEADER TRẠM ĐIỀU PHỐI -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h4 class="fw-bold text-dark mb-0"><i class="fa-solid fa-truck-ramp-box text-success me-2"></i>TRẠM ĐIỀU PHỐI XUẤT KHO BÃI & CHỐT CÔNG NỢ</h4>
                <small class="text-muted">Phê duyệt lệnh bốc xe, tự động giảm tồn kho chi tiết và chốt sổ dư nợ đối tác</small>
            </div>
            <a href="../index.php" class="btn btn-outline-secondary btn-sm fw-semibold">
                <i class="fa-solid fa-house me-1"></i> Trang chủ
            </a>
        </div>

        <!-- TABS BỘ LỌC TRẠNG THÁI -->
        <ul class="nav nav-tabs mb-3 border-bottom">
            <li class="nav-item">
                <a class="nav-link <?= $filter_status === 'all' ? 'active' : '' ?>" href="?status=all">
                    📦 Tất cả phiếu (<?= count($orders) ?>)
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $filter_status === '0' ? 'active' : '' ?>" href="?status=0">
                    ⏳ Chờ bốc xe xuất bãi
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $filter_status === '1' ? 'active' : '' ?>" href="?status=1">
                    ✅ Đã ghi sổ công nợ
                </a>
            </li>
        </ul>

        <!-- KHU VỰC GIAO DIỆN 2 CỘT -->
        <div class="row g-3">
            
            <!-- CỘT TRÁI: DANH SÁCH LỆNH XUẤT KHO -->
            <div class="col-lg-5">
                <div class="main-card">
                    <div class="card-title-bar fw-bold fs-6">
                        <i class="fa-solid fa-list me-2"></i> DANH SÁCH LỆNH BỐC XE
                    </div>
                    <div class="list-group list-group-flush" style="max-height: 680px; overflow-y: auto;">
                        <?php if (empty($orders)): ?>
                            <div class="p-4 text-center text-muted">Không tìm thấy lệnh xuất kho nào.</div>
                        <?php else: ?>
                            <?php foreach ($orders as $row): 
                                $isActive = ($row['ma_phieu'] === $ma_phieu_active);
                            ?>
                                <a href="?status=<?= $filter_status ?>&ma_phieu=<?= urlencode($row['ma_phieu']) ?>" 
                                class="list-group-item list-group-item-action list-order-item p-3 <?= $isActive ? 'active' : '' ?>">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <strong class="text-dark font-mono fs-6"><?= htmlspecialchars($row['ma_phieu']) ?></strong>
                                        <?php if ($row['trang_thai'] == 1): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                <i class="fa-solid fa-check me-1"></i> Đã ghi sổ công nợ
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                                                <i class="fa-solid fa-clock me-1"></i> Chờ bốc xe
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="fw-semibold text-primary mb-1"><?= htmlspecialchars($row['khach_hang']) ?></div>
                                    <div class="d-flex justify-content-between text-muted small">
                                        <span><i class="fa-regular fa-clock me-1"></i><?= date('d/m/Y', strtotime($row['ngay_xuat'])) ?></span>
                                        <span class="fw-bold text-dark"><?= number_format($row['tong_so_kien']) ?> kiện | <?= number_format($row['tong_khoi_luong'], 1) ?> KG</span>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- CỘT PHẢI: CHI TIẾT & PHÊ DUYỆT XUẤT BÃI -->
            <div class="col-lg-7">
                <div class="main-card">
                    <div class="card-title-bar d-flex justify-content-between align-items-center">
                        <span class="fw-bold fs-6"><i class="fa-solid fa-file-invoice me-2"></i> CHI TIẾT LỆNH ĐIỀU ĐỘNG</span>
                        <?php if ($active_master): ?>
                            <span class="badge bg-light text-dark font-mono fs-6"><?= htmlspecialchars($active_master['ma_phieu']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="p-4">
                        <?php if (!$active_master): ?>
                            <div class="text-center text-muted py-5">Vui lòng chọn một phiếu xuất kho ở danh sách bên trái.</div>
                        <?php else: ?>
                            <!-- THÔNG TIN CHUNG PHIẾU -->
                            <div class="p-3 bg-light rounded-3 border mb-3">
                                <div class="row g-2">
                                    <div class="col-sm-7">
                                        <small class="text-muted d-block">Đối tác nhận hàng & Tính công nợ:</small>
                                        <strong class="fs-6 text-primary"><?= htmlspecialchars($active_master['khach_hang']) ?></strong>
                                    </div>
                                    <div class="col-sm-5 text-sm-end">
                                        <small class="text-muted d-block">Thời gian tạo lệnh:</small>
                                        <strong class="font-mono"><?= date('d/m/Y', strtotime($active_master['ngay_xuat'])) ?></strong>
                                    </div>
                                </div>
                            </div>

                            <!-- BẢNG BỐC HÀNG CHI TIẾT -->
                            <div class="table-responsive mb-4">
                                <table class="table table-bordered align-middle text-center mb-0">
                                    <thead class="table-light small text-uppercase">
                                        <tr>
                                            <th>Mã sản phẩm</th>
                                            <th>Mã lô bãi</th>
                                            <th>Số kiện</th>
                                            <th>Tổng tịnh (KG)</th>
                                            <th>Thành tiền (+VAT)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $sum_kien = 0; $sum_kg = 0; $sum_tien_co_vat = 0;
                                        foreach($active_details as $d): 
                                            $val_co_vat = (float)($d['tong_tien_co_vat'] ?? ($d['tong_tien_phieu'] + ($d['tien_thue_vat'] ?? 0)));
                                            $sum_kien += $d['so_kien'];
                                            $sum_kg += $d['khoi_luong_kg'];
                                            $sum_tien_co_vat += $val_co_vat;
                                        ?>
                                        <tr>
                                            <td class="fw-bold text-start text-dark"><?= htmlspecialchars($d['ma_sp']) ?></td>
                                            <td><span class="badge bg-secondary-subtle text-secondary font-mono"><?= htmlspecialchars($d['ma_lo']) ?></span></td>
                                            <td class="fw-bold"><?= number_format($d['so_kien']) ?></td>
                                            <td class="fw-bold font-mono"><?= number_format($d['khoi_luong_kg'], 2) ?></td>
                                            <td class="fw-bold text-end font-mono text-primary"><?= number_format($val_co_vat) ?> đ</td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot class="table-light fw-bold">
                                        <tr>
                                            <td colspan="2" class="text-end">TỔNG CỘNG HÓA ĐƠN:</td>
                                            <td class="text-danger fs-6"><?= number_format($sum_kien) ?></td>
                                            <td class="text-danger fs-6 font-mono"><?= number_format($sum_kg, 2) ?> KG</td>
                                            <td class="text-danger fs-6 font-mono text-end"><?= number_format($sum_tien_co_vat) ?> đ</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>

                            <!-- TÁC VỤ PHÊ DUYỆT BỐC XE -->
                            <div class="border-top pt-3 text-end">
                                <?php if ($active_master['trang_thai'] == 0): ?>
                                    <button type="button" class="btn btn-success btn-lg fw-bold px-4 shadow-sm" id="btnThucXuat" onclick="xacNhanXuatBai('<?= htmlspecialchars($active_master['ma_phieu']) ?>')">
                                        <i class="fa-solid fa-truck-moving me-2"></i> XÁC NHẬN XUẤT BÃI & GHI SỔ CÔNG NỢ
                                    </button>
                                <?php else: ?>
                                    <div class="alert alert-success d-inline-block mb-0 py-2 px-3 fw-bold">
                                        <i class="fa-solid fa-circle-check me-2"></i> Phiếu này đã xuất bãi & được ghi nhận Nợ vào sổ công nợ khách hàng.
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    function xacNhanXuatBai(maPhieu) {
        Swal.fire({
            title: 'Xác nhận xuất bãi & Ghi sổ nợ?',
            html: `Hệ thống sẽ thực xuất bãi cho phiếu <b>[${maPhieu}]</b>, tự động trừ kho thành phẩm và hạch toán tăng Nợ công nợ khách hàng (Đã bao gồm VAT).`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#059669',
            cancelButtonColor: '#64748b',
            confirmButtonText: 'Đồng ý duyệt xuất bãi',
            cancelButtonText: 'Hủy bỏ'
        }).then((result) => {
            if (result.isConfirmed) {
                const btn = document.getElementById('btnThucXuat');
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i> Đang trừ kho & ghi sổ...';

                const formData = new FormData();
                formData.append('action_confirm_ajax', '1');
                formData.append('ma_phieu', maPhieu);

                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if(data.success) {
                        Swal.fire({
                            title: 'Thành công!',
                            text: data.message,
                            icon: 'success'
                        }).then(() => {
                            location.reload();
                        });
                    } else {
                        Swal.fire('Lỗi hạch toán', data.message, 'error');
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fa-solid fa-truck-moving me-2"></i> XÁC NHẬN XUẤT BÃI & GHI SỔ CÔNG NỢ';
                    }
                })
                .catch(err => {
                    Swal.fire('Lỗi kết nối', 'Không thể kết nối với máy chủ!', 'error');
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fa-solid fa-truck-moving me-2"></i> XÁC NHẬN XUẤT BÃI & GHI SỔ CÔNG NỢ';
                });
            }
        });
    }
    </script>
</body>
</html>