<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Trung Tâm Quản Lý Kho Vật Tư & Bao Bì Độc Lập (V8.2 - Đầy đủ bảng tồn kho và Nhật ký lịch sử)
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$current_page = basename(__FILE__);

// --- 1. AJAX: LẤY CHI TIẾT BAO BÌ ĐỂ ĐỔ VÀO MODAL SỬA ---
if (isset($_GET['get_pkg_detail'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    $ma_bb = trim($_GET['get_pkg_detail']);
    
    $stmt = $pdo->prepare("SELECT * FROM kho_bao_bi_vattu WHERE ma_bb = ?");
    $stmt->execute([$ma_bb]);
    $pkg = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($pkg) {
        $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM nhat_ky_bao_bi_vattu WHERE ma_bb = ?");
        $stmt_check->execute([$ma_bb]);
        $pkg['has_history'] = ($stmt_check->fetchColumn() > 0) ? 1 : 0;
        echo json_encode($pkg);
    } else {
        echo json_encode(['status' => 'error']);
    }
    exit;
}

// --- 2. NGHIỆP VỤ 1: THÊM MỚI BAO BÌ (HỖ TRỢ CỜ TÚI PE VÀ SỐ LƯỢNG TỒN BAN ĐẦU) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_create_new_packaging'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $ma_bb = strtoupper(trim($_POST['ma_bb']));
        $ten_bb = trim($_POST['ten_bb']);
        $don_vi_tinh = trim($_POST['don_vi_tinh'] ?? 'Cái');
        $ton_kho_toi_thieu = (float)($_POST['ton_kho_toi_thieu'] ?? 0); 
        $gia_nhap_bao_bi = (float)($_POST['gia_nhap_bao_bi'] ?? 0);
        $trong_luong_vo = (float)($_POST['trong_luong_vo'] ?? 0);
        $la_tui_pe = isset($_POST['la_tui_pe']) ? 1 : 0;
        $so_cai_tren_kg = $la_tui_pe ? (float)($_POST['so_cai_tren_kg'] ?? 0) : 0;
        $so_luong_ban_dau = (float)($_POST['so_luong_ban_dau'] ?? 0);
        $ghi_chu = trim($_POST['ghi_chu'] ?? '');

        if (empty($ma_bb) || empty($ten_bb)) {
            throw new Exception("Bắt buộc phải nhập Mã bao bì và Tên gọi chi tiết!");
        }

        $stmt_check = $pdo->prepare("SELECT ma_bb FROM kho_bao_bi_vattu WHERE ma_bb = ?");
        $stmt_check->execute([$ma_bb]);
        if ($stmt_check->fetch()) {
            throw new Exception("Mã bao bì [$ma_bb] đã tồn tại sẵn trong hệ thống!");
        }

        $pdo->beginTransaction();

        $sql_insert = "INSERT INTO kho_bao_bi_vattu (ma_bb, ten_bb, so_luong_ton, ton_kho_toi_thieu, gia_nhap_bao_bi, trong_luong_vo, la_tui_pe, so_cai_tren_kg, don_vi_tinh, ghi_chu) 
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $pdo->prepare($sql_insert)->execute([$ma_bb, $ten_bb, $so_luong_ban_dau, $ton_kho_toi_thieu, $gia_nhap_bao_bi, $trong_luong_vo, $la_tui_pe, $so_cai_tren_kg, $don_vi_tinh, $ghi_chu]);

        // Nếu có nhập số lượng tồn ban đầu, ghi nhận vào nhật ký
        if ($so_luong_ban_dau > 0) {
            $ma_phieu = "BB-INIT-" . date('ymdHis');
            $sql_log = "INSERT INTO nhat_ky_bao_bi_vattu (ma_phieu, ma_bb, loai_giao_dich, so_luong, ma_tham_chieu, ghi_chu) VALUES (?, ?, 'NHAP_MUA', ?, 'KHO_BAN_DAU', ?)";
            $pdo->prepare($sql_log)->execute([$ma_phieu, $ma_bb, $so_luong_ban_dau, "Khởi tạo tồn kho ban đầu khi thiết lập danh mục"]);
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Đã khởi tạo thành công mã bao bì $ma_bb!"]);
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
        exit;
    }
}

// --- 3. NGHIỆP VỤ 2: CẬP NHẬT CẤU HÌNH BAO BÌ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_update_packaging_config'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $ma_bb_cu = trim($_POST['edit_ma_bb_cu']);
        $ma_bb_moi = strtoupper(trim($_POST['edit_ma_bb_moi']));
        $ten_bb = trim($_POST['edit_ten_bb']);
        $ton_kho_toi_thieu = (float)$_POST['edit_ton_kho_toi_thieu'];
        $gia_nhap_bao_bi = (float)$_POST['edit_gia_nhap_bao_bi'];
        $trong_luong_vo = (float)$_POST['edit_trong_luong_vo'];
        $la_tui_pe = isset($_POST['edit_la_tui_pe']) ? 1 : 0;
        $so_cai_tren_kg = $la_tui_pe ? (float)$_POST['edit_so_cai_tren_kg'] : 0;
        $ghi_chu = trim($_POST['edit_ghi_chu']);

        if (empty($ma_bb_cu) || empty($ma_bb_moi)) throw new Exception("Không xác định được mã vật tư chỉnh sửa!");

        $pdo->beginTransaction();

        if ($ma_bb_cu !== $ma_bb_moi) {
            $stmt_check_hist = $pdo->prepare("SELECT COUNT(*) FROM nhat_ky_bao_bi_vattu WHERE ma_bb = ?");
            $stmt_check_hist->execute([$ma_bb_cu]);
            if ($stmt_check_hist->fetchColumn() > 0) {
                throw new Exception("Không thể đổi mã vỏ này vì đã phát sinh lịch sử giao dịch kho!");
            }

            $stmt_check_dup = $pdo->prepare("SELECT ma_bb FROM kho_bao_bi_vattu WHERE ma_bb = ?");
            $stmt_check_dup->execute([$ma_bb_moi]);
            if ($stmt_check_dup->fetch()) {
                throw new Exception("Mã bao bì mới [$ma_bb_moi] đã trùng với loại vật tư khác!");
            }

            $sql_update = "UPDATE kho_bao_bi_vattu SET ma_bb = ?, ten_bb = ?, ton_kho_toi_thieu = ?, gia_nhap_bao_bi = ?, trong_luong_vo = ?, la_tui_pe = ?, so_cai_tren_kg = ?, ghi_chu = ? WHERE ma_bb = ?";
            $pdo->prepare($sql_update)->execute([$ma_bb_moi, $ten_bb, $ton_kho_toi_thieu, $gia_nhap_bao_bi, $trong_luong_vo, $la_tui_pe, $so_cai_tren_kg, $ghi_chu, $ma_bb_cu]);
        } else {
            $sql_update = "UPDATE kho_bao_bi_vattu SET ten_bb = ?, ton_kho_toi_thieu = ?, gia_nhap_bao_bi = ?, trong_luong_vo = ?, la_tui_pe = ?, so_cai_tren_kg = ?, ghi_chu = ? WHERE ma_bb = ?";
            $pdo->prepare($sql_update)->execute([$ten_bb, $ton_kho_toi_thieu, $gia_nhap_bao_bi, $trong_luong_vo, $la_tui_pe, $so_cai_tren_kg, $ghi_chu, $ma_bb_cu]);
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Đã cập nhật cấu hình danh mục bao bì thành công!"]);
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
        exit;
    }
}

// --- 3.1 XÓA BAO BÌ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_delete_packaging'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $ma_bb = trim($_POST['ma_bb']);
        if (empty($ma_bb)) throw new Exception("Không xác định được mã vỏ cần xóa!");

        $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM nhat_ky_bao_bi_vattu WHERE ma_bb = ?");
        $stmt_check->execute([$ma_bb]);
        if ($stmt_check->fetchColumn() > 0) {
            throw new Exception("Không được phép xóa! Mã vỏ [$ma_bb] đã phát sinh dữ liệu giao dịch.");
        }

        $pdo->prepare("DELETE FROM kho_bao_bi_vattu WHERE ma_bb = ?")->execute([$ma_bb]);
        echo json_encode(['status' => 'success', 'msg' => "Đã xóa hoàn toàn mã bao bì $ma_bb khỏi hệ thống."]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
        exit;
    }
}

// --- 4. NGHIỆP VỤ 3: LẬP PHIẾU NHẬP / XUẤT KHO VỎ (HỖ TRỢ NHẬP THEO KG CHO TÚI PE) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btn_save_packaging'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();

        $ma_bb = trim($_POST['ma_bb_action']);
        $loai_giao_dich = $_POST['loai_giao_dich']; 
        $nhap_theo = $_POST['nhap_theo'] ?? 'CAI'; 
        $so_luong_nhap = (float)$_POST['so_luong'];
        $ma_tham_chieu = strtoupper(trim($_POST['ma_tham_chieu'] ?? ''));
        $ghi_chu = trim($_POST['ghi_chu_action'] ?? '');
        $ma_phieu = "BB-" . date('ymdHis');

        if (empty($ma_bb) || $so_luong_nhap <= 0) {
            throw new Exception("Vui lòng chọn loại bao bì và nhập số lượng biến động hợp lệ!");
        }

        $so_luong_thuc_te = $so_luong_nhap;
        if ($nhap_theo === 'KG') {
            $stmt_rate = $pdo->prepare("SELECT so_cai_tren_kg, ten_bb FROM kho_bao_bi_vattu WHERE ma_bb = ?");
            $stmt_rate->execute([$ma_bb]);
            $pkg_info = $stmt_rate->fetch(PDO::FETCH_ASSOC);
            
            $rate = (float)($pkg_info['so_cai_tren_kg'] ?? 0);
            if ($rate <= 0) {
                throw new Exception("Loại bao bì [{$pkg_info['ten_bb']}] chưa được cấu hình hệ số quy đổi số cái trên 1 kg!");
            }
            $so_luong_thuc_te = round($so_luong_nhap * $rate, 2);
            $ghi_chu = "[Nhập theo {$so_luong_nhap} kg x Hệ số {$rate} cái/kg] " . $ghi_chu;
        }

        if (in_array($loai_giao_dich, ['XUAT_SAN_XUAT', 'XUAT_HUY'])) {
            $stmt_check = $pdo->prepare("SELECT so_luong_ton FROM kho_bao_bi_vattu WHERE ma_bb = ? FOR UPDATE");
            $stmt_check->execute([$ma_bb]);
            $ton_hien_tai = $stmt_check->fetchColumn() ?: 0;
            
            if ($ton_hien_tai < $so_luong_thuc_te) {
                throw new Exception("Kho không đủ vỏ rỗng để xuất! (Yêu cầu: " . number_format($so_luong_thuc_te, 0) . " cái, Hiện tồn: " . number_format($ton_hien_tai, 0) . ")");
            }
            $pdo->prepare("UPDATE kho_bao_bi_vattu SET so_luong_ton = so_luong_ton - ? WHERE ma_bb = ?")->execute([$so_luong_thuc_te, $ma_bb]);
        } else {
            $pdo->prepare("UPDATE kho_bao_bi_vattu SET so_luong_ton = so_luong_ton + ? WHERE ma_bb = ?")->execute([$so_luong_thuc_te, $ma_bb]);
        }

        $sql_log = "INSERT INTO nhat_ky_bao_bi_vattu (ma_phieu, ma_bb, loai_giao_dich, so_luong, ma_tham_chieu, ghi_chu) VALUES (?, ?, ?, ?, ?, ?)";
        $pdo->prepare($sql_log)->execute([$ma_phieu, $ma_bb, $loai_giao_dich, $so_luong_thuc_te, $ma_tham_chieu, $ghi_chu]);

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => 'Ghi sổ kho thành công phiếu ' . $ma_phieu . ' (Thực tế: ' . number_format($so_luong_thuc_te, 0) . ' cái)']);
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
        exit;
    }
}

// Truy vấn dữ liệu
$inventory = $pdo->query("SELECT * FROM kho_bao_bi_vattu ORDER BY ma_bb ASC")->fetchAll();
$total_types = count($inventory);
$total_qty = array_sum(array_column($inventory, 'so_luong_ton'));

$alert_count = 0;
foreach($inventory as $i) { 
    if((float)$i['so_luong_ton'] < (float)$i['ton_kho_toi_thieu']) {
        $alert_count++; 
    }
}

$history = $pdo->query("SELECT h.*, b.ten_bb FROM nhat_ky_bao_bi_vattu h JOIN kho_bao_bi_vattu b ON h.ma_bb = b.ma_bb ORDER BY h.id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Quản Lý Thiết Lập Kho Bao Bì</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 35px; }
        .stat-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); }
        .erp-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.02); margin-bottom: 30px; overflow: hidden; }
        .erp-header { background: #fff; border-bottom: 1px solid #e2e8f0; padding: 18px 24px; }
        .table-misa thead th { background: #f8fafc; color: #64748b; font-weight: 600; font-size: 11px; text-transform: uppercase; padding: 14px 15px; border-bottom: 2px solid #e2e8f0; }
        .table-misa tbody td { padding: 12px 15px; font-size: 13px; border-bottom: 1px solid #e2e8f0; vertical-align: middle; }
        .misa-label { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 6px; display: block; }
        .input-misa { border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 14px; width: 100%; font-size: 14px; color: #1e293b; font-weight: 500; }
        .input-misa:focus { border-color: #0284c7; outline: none; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15); }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>

    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-dark mb-1">🏢 QUẢN LÝ & THIẾT LẬP KHO BAO BÌ ĐỘC LẬP</h4>
                <small class="text-muted fw-semibold">Quản lý chủng loại bao bì, phân loại túi PE quy đổi KG và kiểm soát tồn kho</small>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-dark fw-bold rounded-3 px-3" data-bs-toggle="modal" data-bs-target="#modalCreateNew">
                    <i class="bi bi-plus-lg me-1"></i> Thiết lập vỏ mới
                </button>
                <button class="btn btn-primary fw-bold rounded-3 px-4" data-bs-toggle="modal" data-bs-target="#modalAction">
                    <i class="bi bi-pencil-square me-1"></i> Nhập / Xuất kho vỏ
                </button>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="stat-card d-flex align-items-center justify-content-between">
                    <div><span class="text-muted small fw-bold text-uppercase d-block mb-1">Chủng loại vỏ hiện có</span><h3 class="fw-bold text-dark mb-0"><?= number_format($total_types) ?> <small class="fs-6 text-muted">mã vật tư</small></h3></div>
                    <div class="bg-light p-3 rounded-3 text-primary"><i class="bi bi-tags fs-3"></i></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card d-flex align-items-center justify-content-between">
                    <div><span class="text-muted small fw-bold text-uppercase d-block mb-1">Tổng số lượng tồn bãi</span><h3 class="fw-bold text-success mb-0"><?= number_format($total_qty, 0) ?> <small class="fs-6 text-muted">Cái/Bộ</small></h3></div>
                    <div class="bg-light p-3 rounded-3 text-success"><i class="bi bi-box-seam-fill fs-3"></i></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card d-flex align-items-center justify-content-between">
                    <div><span class="text-muted small fw-bold text-uppercase d-block mb-1">Cảnh báo chạm sàn định mức</span><h3 class="fw-bold <?= $alert_count > 0 ? 'text-danger' : 'text-muted' ?> mb-0"><?= number_format($alert_count) ?> <small class="fs-6 text-muted">loại thiếu hụt</small></h3></div>
                    <div class="p-3 rounded-3 <?= $alert_count > 0 ? 'bg-danger-subtle text-danger' : 'bg-light text-secondary' ?>"><i class="bi bi-exclamation-triangle fs-3"></i></div>
                </div>
            </div>
        </div>

        <!-- BẢNG DANH SÁCH TỒN KHO -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="erp-card">
                    <div class="erp-header d-flex justify-content-between align-items-center">
                        <h6 class="fw-bold text-dark mb-0"><i class="bi bi-list-check me-2 text-primary"></i> Danh sách trạng thái lưu trữ thực tế</h6>
                        <input type="text" id="searchInput" onkeyup="realtimeFilter()" class="form-control form-control-sm w-25" placeholder="Gõ tìm nhanh mã/tên vỏ...">
                    </div>
                    <div class="table-responsive">
                        <table class="table table-misa align-middle text-center" id="pkgTable">
                            <thead>
                                <tr>
                                    <th>Mã Vật Tư</th>
                                    <th class="text-start" style="width: 25%;">Tên Gọi Quy Cách</th>
                                    <th>Phân Loại</th>
                                    <th class="text-end">Quy Ước 1 KG = ? Cái</th>
                                    <th class="text-end">Giá Nhập Gốc</th>
                                    <th class="text-end">Tồn Thực Tế (Cái)</th>
                                    <th style="width: 155px;">Tác Vụ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($inventory as $i): 
                                    $is_low = ((float)$i['so_luong_ton'] < (float)$i['ton_kho_toi_thieu']); 
                                    $max_bar = max((float)$i['ton_kho_toi_thieu'] * 2, 100); 
                                ?>
                                <tr class="pkg-row">
                                    <td class="fw-bold text-dark t-code"><?= $i['ma_bb'] ?></td>
                                    <td class="text-start t-name">
                                        <span class="fw-semibold text-dark d-block"><?= $i['ten_bb'] ?></span>
                                        <?php if($i['ghi_chu']): ?><small class="text-muted d-block font-monospace" style="font-size:11px;">(<?= $i['ghi_chu'] ?>)</small><?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if(!empty($i['la_tui_pe']) && $i['la_tui_pe'] == 1): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">🛍️ Túi PE</span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-secondary border px-2 py-1">📦 Bao Bì Cứng</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end font-monospace text-success fw-bold">
                                        <?= (!empty($i['la_tui_pe']) && (float)($i['so_cai_tren_kg'] ?? 0) > 0) ? number_format($i['so_cai_tren_kg'], 1) . ' cái/kg' : '<span class="text-muted fw-normal">---</span>' ?>
                                    </td>
                                    <td class="text-end font-monospace fw-bold text-primary"><?= number_format($i['gia_nhap_bao_bi'], 0) ?> đ</td>
                                    <td class="text-end">
                                        <span class="fw-bold fs-5 <?= $is_low ? 'text-danger' : 'text-dark' ?>"><?= number_format($i['so_luong_ton'], 0) ?></span>
                                        <small class="text-muted"><?= $i['don_vi_tinh'] ?></small>
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1 justify-content-center">
                                            <button class="btn btn-sm btn-light text-primary border rounded-pill px-2.5 fw-bold" onclick="openEditModal('<?= $i['ma_bb'] ?>')">
                                                <i class="bi bi-gear-fill"></i> Sửa
                                            </button>
                                            <button class="btn btn-sm btn-outline-danger rounded-pill px-2.5 fw-bold" onclick="deletePackaging('<?= $i['ma_bb'] ?>')">
                                                <i class="bi bi-trash3-fill"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- BẢNG NHẬT KÝ CHỨNG TỪ BIẾN ĐỘNG KHO (ĐÃ ĐƯỢC BỔ SUNG TRỞ LẠI) -->
        <div class="row">
            <div class="col-12">
                <div class="erp-card">
                    <div class="erp-header d-flex justify-content-between align-items-center">
                        <h6 class="fw-bold text-dark mb-0"><i class="bi bi-clock-history me-2 text-secondary"></i> Nhật ký chứng từ biến động kho bao bì toàn diện</h6>
                        <span class="badge bg-secondary font-monospace"><?= number_format(count($history)) ?> bản ghi</span>
                    </div>
                    <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
                        <table class="table table-misa align-middle text-center table-hover">
                            <thead>
                                <tr>
                                    <th width="120">Mã Phiếu</th>
                                    <th width="120">Mã Bao Bì</th>
                                    <th class="text-start" style="width: 25%;">Tên Quy Cách Bao Bì</th>
                                    <th>Loại Giao Dịch</th>
                                    <th class="text-end" width="130">Số Lượng Biến Động</th>
                                    <th width="150">Mã Tham Chiếu</th>
                                    <th class="text-start" style="width: 25%;">Nội Dung Ghi Chú / Diễn Giải</th>
                                    <th width="140">Thời Gian Ghi Sổ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(empty($history)): ?>
                                    <tr><td colspan="8" class="text-center py-4 text-muted">Hệ thống chưa ghi nhận bất kỳ chứng từ xuất nhập kho nào.</td></tr>
                                <?php else: ?>
                                    <?php foreach($history as $h): 
                                        $is_in = in_array($h['loai_giao_dich'], ['NHAP_MUA', 'NHAP_THU_HOI']); 
                                    ?>
                                    <tr>
                                        <td class="font-monospace text-muted small fw-bold"><?= $h['ma_phieu'] ?></td>
                                        <td class="fw-bold text-dark"><?= $h['ma_bb'] ?></td>
                                        <td class="text-start fw-semibold text-secondary"><?= htmlspecialchars($h['ten_bb']) ?></td>
                                        <td>
                                            <?php if($h['loai_giao_dich'] === 'NHAP_MUA'): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle">📥 Nhập Mua</span>
                                            <?php elseif($h['loai_giao_dich'] === 'NHAP_THU_HOI'): ?>
                                                <span class="badge bg-info-subtle text-info border border-info-subtle">🔄 Thu Hồi</span>
                                            <?php elseif($h['loai_giao_dich'] === 'XUAT_SAN_XUAT'): ?>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">⚙️ Sản Xuất</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">🗑️ Xuất Hủy</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end font-monospace fw-bold <?= $is_in ? 'text-success' : 'text-danger' ?>">
                                            <?= $is_in ? '+' : '-' ?> <?= number_format($h['so_luong'], 0) ?> Cái
                                        </td>
                                        <td class="font-monospace text-uppercase small"><?= $h['ma_tham_chieu'] ?: '--' ?></td>
                                        <td class="text-start text-muted small"><?= htmlspecialchars($h['ghi_chu'] ?? '--') ?></td>
                                        <td class="font-monospace text-secondary small"><?= date('H:i:s d/m/Y', strtotime($h['ngay_thuc_hien'])) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL THIẾT LẬP VỎ MỚI -->
    <div class="modal fade" id="modalCreateNew" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:12px; border:none;">
                <div class="modal-header bg-light">
                    <h6 class="modal-title fw-bold text-dark"><i class="bi bi-folder-plus me-2 text-success"></i> Thiết lập chủng loại bao bì mới</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="formCreateNew">
                    <input type="hidden" name="action_create_new_packaging" value="1">
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="misa-label">Mã số bao bì</label>
                            <input type="text" name="ma_bb" class="input-misa fw-bold text-primary" placeholder="Ví dụ: TUIPE-01" required style="text-transform: uppercase;">
                        </div>
                        <div class="mb-3">
                            <label class="misa-label">Tên gọi kỹ thuật chi tiết</label>
                            <input type="text" name="ten_bb" class="input-misa fw-semibold" placeholder="Ví dụ: Túi PE lót trong 50x70cm" required>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <label class="misa-label">Đơn vị tính (ĐVT)</label>
                                <input type="text" name="don_vi_tinh" class="input-misa text-center fw-bold" value="Cái" required>
                            </div>
                            <div class="col-6">
                                <label class="misa-label text-danger">Định mức tồn tối thiểu</label>
                                <input type="number" name="ton_kho_toi_thieu" class="input-misa text-center fw-bold text-danger" value="50" min="0">
                            </div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <label class="misa-label text-primary">Giá nhập định mức (VND)</label>
                                <input type="number" name="gia_nhap_bao_bi" class="input-misa fw-bold text-primary text-end" value="0" min="0" placeholder="0">
                            </div>
                            <div class="col-6">
                                <label class="misa-label text-dark">Trọng lượng cái (kg)</label>
                                <input type="number" step="0.001" name="trong_luong_vo" class="input-misa fw-bold text-dark text-end" value="0.000" min="0" placeholder="0.000">
                            </div>
                        </div>

                        <!-- PHÂN LOẠI TÚI PE VÀ HỆ SỐ QUY ĐỔI -->
                        <div class="mb-3 p-3 border rounded bg-light">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="la_tui_pe" id="create_la_tui_pe" value="1" onchange="toggleCreatePeConfig()">
                                <label class="form-check-label fw-bold text-success" for="create_la_tui_pe">
                                    🛍️ Đây là loại Túi PE (Cho phép nhập kho theo KG và quy đổi ra cái)
                                </label>
                            </div>
                            <div id="create_pe_config_box" class="mt-2" style="display: none;">
                                <label class="misa-label text-success">Hệ số quy đổi (1 KG = ? Cái)</label>
                                <input type="number" step="0.1" name="so_cai_tren_kg" class="input-misa fw-bold text-success text-center" value="0" placeholder="VD: 55">
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12">
                                <label class="misa-label text-primary">Số lượng tồn kho ban đầu (Cái)</label>
                                <input type="number" name="so_luong_ban_dau" class="input-misa text-center fw-bold text-primary fs-5" value="0" min="0">
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="misa-label font-normal text-muted">Ghi chú / Mô tả nhà cung cấp</label>
                            <input type="text" name="ghi_chu" class="input-misa" placeholder="Nhà cung cấp bao bì Thuận Phát...">
                        </div>
                    </div>
                    <div class="modal-footer bg-light p-2 px-4">
                        <button type="button" class="btn btn-secondary btn-sm px-3 rounded-pill" data-bs-dismiss="modal">Đóng</button>
                        <button type="button" onclick="submitCreateNew()" class="btn btn-success btn-sm px-4 rounded-pill fw-bold">Khởi tạo mã vỏ</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL SỬA CẤU HÌNH -->
    <div class="modal fade" id="modalEditConfig" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:12px; border:none; box-shadow: 0 10px 30px rgba(0,0,0,0.1);">
                <div class="modal-header bg-dark text-white">
                    <h6 class="modal-title fw-bold"><i class="bi bi-sliders me-2 text-warning"></i> Điều chỉnh thông số danh mục bao bì</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="formEditConfig">
                    <input type="hidden" name="action_update_packaging_config" value="1">
                    <input type="hidden" name="edit_ma_bb_cu" id="edit_ma_bb_cu">
                    
                    <div class="modal-body p-4">
                        <div class="mb-3 bg-light p-2.5 rounded border">
                            <label class="misa-label mb-1 text-secondary">Mã vật tư bao bì</label>
                            <input type="text" name="edit_ma_bb_moi" id="edit_ma_bb_moi" class="input-misa fw-bold text-dark font-monospace" style="text-transform: uppercase;" required>
                            <small id="edit_code_warning" class="text-danger mt-1 d-none"><i class="bi bi-shield-lock-fill"></i> Đã bị khóa đổi mã do đã phát sinh chứng từ giao dịch.</small>
                        </div>
                        <div class="mb-3">
                            <label class="misa-label">Tên gọi quy cách bao bì</label>
                            <input type="text" name="edit_ten_bb" id="edit_ten_bb" class="input-misa fw-semibold" required>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-4">
                                <label class="misa-label text-danger">Định mức sàn</label>
                                <input type="number" name="edit_ton_kho_toi_thieu" id="edit_ton_kho_toi_thieu" class="input-misa text-center fw-bold text-danger" required>
                            </div>
                            <div class="col-4">
                                <label class="misa-label text-primary">Giá nhập (đ)</label>
                                <input type="number" name="edit_gia_nhap_bao_bi" id="edit_gia_nhap_bao_bi" class="input-misa text-end fw-bold text-primary" required>
                            </div>
                            <div class="col-4">
                                <label class="misa-label text-dark">Trọng lượng (kg)</label>
                                <input type="number" step="0.001" name="edit_trong_luong_vo" id="edit_trong_luong_vo" class="input-misa text-end fw-bold text-dark" required>
                            </div>
                        </div>

                        <!-- PHÂN LOẠI TÚI PE VÀ HỆ SỐ TRONG MODAL SỬA -->
                        <div class="mb-3 p-3 border rounded bg-light">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="edit_la_tui_pe" id="edit_la_tui_pe" value="1" onchange="toggleEditPeConfig()">
                                <label class="form-check-label fw-bold text-success" for="edit_la_tui_pe">
                                    🛍️ Đây là loại Túi PE (Kích hoạt quy đổi KG sang Cái)
                                </label>
                            </div>
                            <div id="edit_pe_config_box" class="mt-2" style="display: none;">
                                <label class="misa-label text-success">Hệ số quy đổi (1 KG = ? Cái)</label>
                                <input type="number" step="0.1" name="edit_so_cai_tren_kg" id="edit_so_cai_tren_kg" class="input-misa fw-bold text-success text-center" placeholder="VD: 55">
                            </div>
                        </div>

                        <div class="mb-0">
                            <label class="misa-label">Diễn giải nội bộ</label>
                            <input type="text" name="edit_ghi_chu" id="edit_ghi_chu" class="input-misa">
                        </div>
                    </div>
                    <div class="modal-footer bg-light p-2 px-4">
                        <button type="button" class="btn btn-secondary btn-sm px-3 rounded-pill" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="button" onclick="submitUpdateConfig()" class="btn btn-dark btn-sm px-4 rounded-pill fw-bold text-warning">Cập nhật thay đổi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL NHẬP XUẤT KHO VỎ -->
    <div class="modal fade" id="modalAction" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:12px; border:none;">
                <div class="modal-header bg-light">
                    <h6 class="modal-title fw-bold text-dark"><i class="bi bi-file-earmark-diff me-2 text-primary"></i> Chứng từ nghiệp vụ kho bao bì</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="formActionPackaging">
                    <input type="hidden" name="btn_save_packaging" value="1">
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="misa-label">Chọn loại vỏ bao bì tác nghiệp</label>
                            <select name="ma_bb_action" id="ma_bb_action" class="form-select input-misa fw-bold" onchange="checkItemType(this)" required>
                                <option value="">-- Chọn mã bao bì hiện có --</option>
                                <?php foreach($inventory as $b): ?>
                                    <option value="<?= $b['ma_bb'] ?>" data-pe="<?= $b['la_tui_pe'] ?? 0 ?>" data-rate="<?= $b['so_cai_tren_kg'] ?? 0 ?>"><?= $b['ma_bb'] ?> - <?= $b['ten_bb'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="misa-label">Loại giao dịch biến động</label>
                            <select name="loai_giao_dich" class="form-select input-misa fw-bold text-primary">
                                <option value="NHAP_MUA">Nhập mua vật tư mới từ nhà cung cấp</option>
                                <option value="NHAP_THU_HOI">Nhập thu hồi vỏ cũ từ tổ sản xuất</option>
                                <option value="XUAT_SAN_XUAT">Xuất cấp cho xưởng chiết rót</option>
                                <option value="XUAT_HUY">Xuất hủy vỏ lỗi / hỏng bãi</option>
                            </select>
                        </div>

                        <div class="row g-3 mb-3" id="unitSelectionBox" style="display: none;">
                            <div class="col-12">
                                <label class="misa-label text-success">Hình thức nhập kho cho túi PE này</label>
                                <div class="btn-group w-100" role="group">
                                    <input type="radio" class="btn-check" name="nhap_theo" id="nhap_theo_cai" value="CAI" checked autocomplete="off" onchange="toggleUnitMode()">
                                    <label class="btn btn-outline-success fw-bold" for="nhap_theo_cai">Nhập trực tiếp theo SỐ CÁI</label>

                                    <input type="radio" class="btn-check" name="nhap_theo" id="nhap_theo_kg" value="KG" autocomplete="off" onchange="toggleUnitMode()">
                                    <label class="btn btn-outline-primary fw-bold" for="nhap_theo_kg">Nhập theo KG (Tự quy đổi)</label>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <label class="misa-label" id="qtyLabel">Số lượng (Cái/Bộ)</label>
                                <input type="number" step="0.01" name="so_luong" id="so_luong_input" class="input-misa text-center fw-bold text-success fs-5" value="100" min="0.1" required oninput="previewConversion()">
                                <small id="conversionPreview" class="text-primary d-none fw-bold mt-1 text-center d-block" style="font-size: 11px;"></small>
                            </div>
                            <div class="col-6">
                                <label class="misa-label">Số hóa đơn / Batch tham chiếu</label>
                                <input type="text" name="ma_tham_chieu" class="input-misa" placeholder="Số hóa đơn...">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="misa-label">Nội dung diễn giải chi tiết</label>
                            <input type="text" name="ghi_chu_action" class="input-misa" placeholder="Diễn giải lý do phát sinh phiếu...">
                        </div>
                    </div>
                    <div class="modal-footer bg-light p-2 px-4">
                        <button type="button" class="btn btn-secondary btn-sm px-3 rounded-pill" data-bs-dismiss="modal">Đóng</button>
                        <button type="button" onclick="submitAction()" class="btn btn-primary btn-sm px-4 rounded-pill fw-bold">Ghi sổ chứng từ</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        let editModalObj;

        function realtimeFilter() {
            let q = document.getElementById('searchInput').value.toLowerCase().trim();
            document.querySelectorAll('#pkgTable .pkg-row').forEach(r => {
                let text = r.querySelector('.t-code').innerText.toLowerCase() + r.querySelector('.t-name').innerText.toLowerCase();
                r.style.display = text.includes(q) ? "" : "none";
            });
        }

        function toggleCreatePeConfig() {
            const isChecked = document.getElementById('create_la_tui_pe').checked;
            document.getElementById('create_pe_config_box').style.display = isChecked ? "block" : "none";
        }

        function toggleEditPeConfig() {
            const isChecked = document.getElementById('edit_la_tui_pe').checked;
            document.getElementById('edit_pe_config_box').style.display = isChecked ? "block" : "none";
        }

        function checkItemType(selectElement) {
            const opt = selectElement.selectedOptions[0];
            const isPe = parseInt(opt.dataset.pe) === 1;
            const unitBox = document.getElementById('unitSelectionBox');

            if (isPe) {
                unitBox.style.display = "block";
                document.getElementById('nhap_theo_cai').checked = true;
                toggleUnitMode();
            } else {
                unitBox.style.display = "none";
                document.getElementById('nhap_theo_cai').checked = true;
                toggleUnitMode();
            }
        }

        function toggleUnitMode() {
            const isKg = document.getElementById('nhap_theo_kg').checked;
            const qtyLabel = document.getElementById('qtyLabel');
            const preview = document.getElementById('conversionPreview');
            
            if (isKg) {
                qtyLabel.innerText = "Nhập số lượng (KG)";
                preview.classList.remove('d-none');
                previewConversion();
            } else {
                qtyLabel.innerText = "Số lượng (Cái/Bộ)";
                preview.classList.add('d-none');
            }
        }

        function previewConversion() {
            const isKg = document.getElementById('nhap_theo_kg').checked;
            if (!isKg) return;

            const sel = document.getElementById('ma_bb_action');
            const opt = sel.selectedOptions[0];
            const rate = parseFloat(opt.dataset.rate) || 0;
            const val = parseFloat(document.getElementById('so_luong_input').value) || 0;
            
            const preview = document.getElementById('conversionPreview');
            const totalCai = Math.round(val * rate);
            preview.innerText = `≈ Quy đổi ra: ${totalCai.toLocaleString()} cái`;
        }

        function openEditModal(ma_bb) {
            fetch(`?get_pkg_detail=${encodeURIComponent(ma_bb)}`)
            .then(r => r.json())
            .then(data => {
                if(data.ma_bb) {
                    document.getElementById('edit_ma_bb_cu').value = data.ma_bb;
                    document.getElementById('edit_ma_bb_moi').value = data.ma_bb;
                    document.getElementById('edit_ten_bb').value = data.ten_bb;
                    document.getElementById('edit_ton_kho_toi_thieu').value = parseFloat(data.ton_kho_toi_thieu);
                    document.getElementById('edit_gia_nhap_bao_bi').value = parseFloat(data.gia_nhap_bao_bi || 0);
                    document.getElementById('edit_trong_luong_vo').value = parseFloat(data.trong_luong_vo || 0);
                    
                    const isPe = parseInt(data.la_tui_pe || 0) === 1;
                    document.getElementById('edit_la_tui_pe').checked = isPe;
                    document.getElementById('edit_so_cai_tren_kg').value = parseFloat(data.so_cai_tren_kg || 0);
                    toggleEditPeConfig();

                    document.getElementById('edit_ghi_chu').value = data.ghi_chu || '';
                    
                    let codeInput = document.getElementById('edit_ma_bb_moi');
                    let warningText = document.getElementById('edit_code_warning');
                    if (parseInt(data.has_history) === 1) {
                        codeInput.readOnly = true;
                        warningText.classList.remove('d-none');
                    } else {
                        codeInput.readOnly = false;
                        warningText.classList.add('d-none');
                    }

                    if(!editModalObj) editModalObj = new bootstrap.Modal(document.getElementById('modalEditConfig'));
                    editModalObj.show();
                } else {
                    Swal.fire('Lỗi', 'Không thể nạp dữ liệu bao bì!', 'error');
                }
            });
        }

        function deletePackaging(ma_bb) {
            Swal.fire({
                title: `Xóa mã bao bì ${ma_bb}?`,
                text: "Lưu ý: Chỉ xóa được chủng loại vỏ tạo sai hoặc chưa phát sinh dữ liệu ghi sổ kho!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Xác nhận xóa bỏ',
                cancelButtonText: 'Hủy'
            }).then((res) => {
                if (res.isConfirmed) {
                    let fd = new FormData();
                    fd.append('action_delete_packaging', '1');
                    fd.append('ma_bb', ma_bb);

                    fetch("", { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(data => {
                        if (data.status === 'success') {
                            Swal.fire('Đã xóa', data.msg, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Chặn thao tác', data.msg, 'error');
                        }
                    });
                }
            });
        }

        function submitCreateNew() {
            const form = document.getElementById('formCreateNew');
            if(!form.checkValidity()) { form.reportValidity(); return; }

            fetch("", { method: 'POST', body: new FormData(form) })
            .then(r => r.json()).then(data => {
                if(data.status === 'success') {
                    Swal.fire('Thành công', data.msg, 'success').then(() => location.reload());
                } else {
                    Swal.fire('Thao tác lỗi', data.msg, 'error');
                }
            });
        }

        function submitUpdateConfig() {
            const form = document.getElementById('formEditConfig');
            if(!form.checkValidity()) { form.reportValidity(); return; }

            fetch("", { method: 'POST', body: new FormData(form) })
            .then(r => r.json()).then(data => {
                if(data.status === 'success') {
                    if(editModalObj) editModalObj.hide();
                    Swal.fire('Đã cập nhật', data.msg, 'success').then(() => location.reload());
                } else {
                    Swal.fire('Lỗi lưu trữ', data.msg, 'error');
                }
            });
        }

        function submitAction() {
            const form = document.getElementById('formActionPackaging');
            if(!form.checkValidity()) { form.reportValidity(); return; }

            Swal.fire({
                title: 'Ghi sổ chứng từ kho?',
                text: "Hệ thống sẽ tự động quy đổi (nếu nhập theo kg) và cập nhật tồn bãi vỏ rỗng!",
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#0284c7',
                confirmButtonText: 'Đồng ý ghi sổ'
            }).then((res) => {
                if(res.isConfirmed) {
                    fetch("", { method: 'POST', body: new FormData(form) })
                    .then(r => r.json()).then(data => {
                        if(data.status === 'success') {
                            Swal.fire('Thành công', data.msg, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Lỗi vận hành', data.msg, 'error');
                        }
                    });
                }
            });
        }
    </script>
</body>
</html>