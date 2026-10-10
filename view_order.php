<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Lệnh Sản Xuất & Phiếu Quy Trình Kỹ Thuật (V8.4 - Thêm ghi chú phiên bản)
 */
require 'config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// 1. NHẬN DỮ LIỆU ĐẦU VÀO
$ma_sp = $_GET['ma_sp'] ?? '';
$phien_ban = $_GET['phien_ban'] ?? '';
$tong_kl_init = (float)($_GET['tong_kl'] ?? 0);
$ma_lo_url = $_GET['ma_lo'] ?? ''; 

// 2. LOGIC HIỂN THỊ MÃ LÔ HÀNG
if (!empty($ma_lo_url)) {
    $batch_number = $ma_lo_url;
} else {
    $yymm = date('ym');
    $batch_number = $yymm . " TEMP"; 
}

try {
    $mode = $_GET['mode'] ?? 'edit';

    // 2.1 TRUY VẤN DANH SÁCH BAO BÌ
    $sql_packaging = "SELECT ma_bb, ten_bb FROM kho_bao_bi_vattu ORDER BY ten_bb ASC";
    $stmt_pack = $pdo->query($sql_packaging);
    $pack_list = $stmt_pack->fetchAll(PDO::FETCH_ASSOC);

    // 2.2 Truy vấn thông tin từ Log
    $sql_log = "SELECT * FROM lenh_san_xuat_log WHERE ma_lo = ? LIMIT 1";
    $stmt_log = $pdo->prepare($sql_log);
    $stmt_log->execute([$batch_number]);
    $log_data = $stmt_log->fetch(PDO::FETCH_ASSOC);

    // 2.3 Truy vấn thông tin công thức Master (Bổ sung lấy ghi chú phiên bản nếu có)
    $sql_info = "SELECT ct.*, dm.ten_sp 
                 FROM cong_thuc_san_pham ct 
                 LEFT JOIN danh_muc_san_pham_moi dm ON ct.ma_sp = dm.ma_sp
                 WHERE ct.ma_sp = ? AND ct.phien_ban = ? LIMIT 1";
    $stmt_info = $pdo->prepare($sql_info);
    $stmt_info->execute([$ma_sp, $phien_ban]);
    $info = $stmt_info->fetch(PDO::FETCH_ASSOC);

    // Trạng thái khóa form
    $is_readonly = ($mode === 'view' || ($log_data && in_array($log_data['trang_thai'], ['DA_NAU_XONG', 'DA_XAC_NHAN'])));
    $is_locked = $is_readonly; 
    $is_closed_stock = ($mode === 'view' || ($log_data && $log_data['trang_thai'] === 'DA_XAC_NHAN'));

    if ($log_data) {
        $tong_kl_init = (float)$log_data['tong_kl'];
        $info['ghi_chu_phieu'] = $log_data['ghi_chu_phieu'] ?? '';
        $info['quy_cach_bao_bi'] = $log_data['quy_cach_bao_bi'] ?? ''; 
        $info['loai_sx'] = $log_data['loai_sx'] ?? 'NORMAL';
    }

    if (!$info) {
        die("<div class='container mt-4'><div class='alert alert-danger fw-bold'>⚠️ Lỗi: Không tìm thấy định mức công thức mã hàng " . htmlspecialchars($ma_sp) . " trên hệ thống.</div></div>");
    }

    // 2.4 Truy vấn chi tiết công thức chuẩn
    $sql_detail = "SELECT ct.*, nl.ten_nl_sx
                   FROM cong_thuc_san_pham ct 
                   JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl 
                   WHERE ct.ma_sp = ? AND ct.phien_ban = ? 
                   ORDER BY ct.id ASC";
    $stmt_detail = $pdo->prepare($sql_detail);
    $stmt_detail->execute([$ma_sp, $phien_ban]);
    $details = $stmt_detail->fetchAll(PDO::FETCH_ASSOC);

    // 2.5 Truy vấn dữ liệu chi tiết nạp liệu đã lưu từ bảng lenh_san_xuat_nguyen_lieu_chi_tiet
    $saved_standard = [];
    $saved_rework = [];
    if ($log_data || !empty($ma_lo_url)) {
        $stmt_saved = $pdo->prepare("SELECT * FROM lenh_san_xuat_nguyen_lieu_chi_tiet WHERE ma_lo = ?");
        $stmt_saved->execute([$batch_number]);
        $all_saved = $stmt_saved->fetchAll(PDO::FETCH_ASSOC);
        foreach ($all_saved as $item) {
            if ($item['loai_nguyen_lieu'] === 'REWORK') {
                $saved_rework[] = $item;
            } else {
                $saved_standard[$item['ma_nl_or_ten_keo']] = $item;
            }
        }
    }

} catch (Exception $e) {
    die("<div class='container mt-4'><div class='alert alert-danger'>Lỗi hệ thống phân hệ: " . $e->getMessage() . "</div></div>");
}

$is_fixed_recipe = false;
$total_recipe_weight = 0;
foreach($details as $row) { 
    $total_recipe_weight += (float)($row['khoi_luong_kg'] ?? 0); 
}
if ($total_recipe_weight > 10) { 
    $is_fixed_recipe = true;
    if ($tong_kl_init <= 0) $tong_kl_init = $total_recipe_weight; 
}

$current_loai_sx = $info['loai_sx'] ?? 'NORMAL';
$is_rework_mode = ($current_loai_sx === 'REWORK' || !empty($saved_rework));
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <title>Lệnh Sản Xuất - <?= htmlspecialchars($ma_sp) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        body { font-size: 13px; color: #000; background: #fff; line-height: 1.1; }
        .order-container { max-width: 1050px; margin: 0 auto; padding: 10px 20px; background: #fff; border: 1px solid #eee; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 5px; table-layout: auto !important; }
        .edit-before-print { display: block; min-height: 1.2em; min-width: 20px; padding: 2px; border-bottom: 1px dashed #ddd; outline: none; }
        .edit-before-print:focus { background-color: #fff8e1; border-bottom: 1px solid #ffc107; }
        .locked-data { border-bottom: none !important; cursor: default; background: transparent !important; }
        th, td { border: 1px solid #000 !important; padding: 2px 4px !important; text-align: center; vertical-align: middle !important; }
        .title { text-align: center; font-weight: bold; font-size: 20px; text-transform: uppercase; margin-bottom: 5px; color: #000; }
        .info-label { background-color: #fff !important; font-weight: bold; text-align: left; width: 80px !important; white-space: nowrap; font-size: 10px; }
        .info-value { text-align: left; width: auto !important; font-size: 12px; border-right: 1px solid #000; }
        .header-III, .header-IV { background-color: #fff !important; color: #000; font-weight: bold; text-align: left !important; padding: 3px 8px !important; }
        .recipe-row td { height: 22px !important; }
        .input-qty-main { font-size: 1.1rem; font-weight: bold; border: 2px solid #0d6efd; color: #0d6efd; text-align: center; width: 120px; height: 32px; }
        .rework-highlight { color: #d63384 !important; font-weight: bold; }
        .print-only-text { display: none; }
        .table-input-text { width: 100%; border: none; background: transparent; text-align: left; outline: none; font-weight: bold; }
        .table-input-text:focus { background: #fff8e1; }
        .table-input-num { width: 100%; border: none; background: transparent; text-align: center; font-weight: bold; outline: none; }
        .table-input-num:focus { background: #fff8e1; }

        @media print {
            .no-print { display: none !important; }
            .edit-before-print, .table-input-text, .table-input-num { border: none !important; background: transparent !important; }
            .order-container { border: none !important; padding: 0 !important; max-width: 100% !important; margin: 0 !important; }
            th { background-color: #f2f2f2 !important; -webkit-print-color-adjust: exact; }
            select.info-bao-bi { display: none !important; }
            .print-only-text { display: inline-block !important; font-weight: bold; color: #000 !important; }
        }
    </style>
</head>
<body>

<div class="order-container shadow-none">
    <div class="no-print d-flex justify-content-between mb-2 align-items-center bg-light p-2 rounded border">
        <a href="javascript:history.back()" class="btn btn-outline-secondary btn-sm rounded-pill px-3"><i class="bi bi-arrow-left"></i> Quay lại</a>
        
        <div class="form-check form-switch border-end pe-3">
            <input class="form-check-input" type="checkbox" id="mode_rework" onchange="toggleRework()" <?= $is_rework_mode ? 'checked' : '' ?> <?= $is_readonly ? 'disabled' : '' ?>>
            <label class="form-check-label fw-bold text-danger small" for="mode_rework">CHẾ ĐỘ XỬ LÝ KEO</label>
        </div>

        <div class="d-flex align-items-center gap-3">
            <div class="fw-bold text-primary small">TỔNG KHỐI LƯỢNG (kg): 
                <input type="number" id="input_tong_kl" 
                    class="form-control input-qty-main shadow-sm <?= ($is_readonly) ? 'bg-light text-danger' : '' ?>" 
                    value="<?= $tong_kl_init ?>" 
                    oninput="updateCalculations()" 
                    <?= ($is_readonly) ? 'readonly' : '' ?>>
            </div>

            <button class="btn btn-outline-dark btn-sm fw-bold rounded-pill px-3 shadow-sm" onclick="printTest()">
                <i class="bi bi-eyeglasses me-1"></i> IN TEST
            </button>
            
            <?php if ($is_readonly): ?>
                <button class="btn btn-success btn-sm fw-bold rounded-pill px-4 shadow-sm" onclick="window.print()">
                    <i class="bi bi-printer me-2"></i> IN LẠI PHIẾU
                </button>
            <?php else: ?>
                <button class="btn btn-primary btn-sm fw-bold rounded-pill px-4 shadow-sm" onclick="printAndSave()">
                    <i class="bi bi-printer me-2"></i> IN LỆNH SX & CẤP LÔ
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="title" id="phiếu_title">
        <?= $is_rework_mode ? 'PHIẾU XỬ LÝ KEO' : 'PHIẾU SẢN XUẤT' ?>
    </div>

    <div class="d-flex align-items-start gap-2 mb-1">
        <div style="flex: 0 0 520px;">
            <h6 class="fw-bold text-uppercase small mb-1">I. THÔNG TIN KỸ THUẬT</h6>
            <table class="table-sm m-0">    
                <tr>
                    <td class="info-label">MÃ HÀNG:</td>
                    <td class="info-value fw-bold text-primary"><?= htmlspecialchars($ma_sp) ?></td>
                    <td class="info-label ps-2">SỐ LÔ:</td>
                    <td id="batch_id" class="info-value fw-bold text-danger"><?= htmlspecialchars($batch_number) ?></td>
                </tr>
                <tr>
                    <td class="info-label">PHIÊN BẢN:</td>
                    <td class="info-value">
                        v<?= htmlspecialchars($phien_ban) ?>
                        <?php if (!empty($info['ten_phien_ban'] ?? '')): ?>
                            <span class="text-muted fw-normal">(<?= htmlspecialchars($info['ten_phien_ban']) ?>)</span>
                        <?php endif; ?>
                    </td>
                    <td class="info-label ps-2">NGÀY LẬP:</td>
                    <td class="info-value">
                        <?php 
                            $ngay_lap_phieu = !empty($log_data['ngay_san_xuat']) ? strtotime($log_data['ngay_san_xuat']) : time();
                            echo date('d/m/Y', $ngay_lap_phieu);
                        ?>
                    </td>
                </tr>
                <tr>
                    <td class="info-label text-muted">SOLIDS (MT):</td>
                    <td class="info-value fw-bold"><span id="target_solid" class="edit-before-print locked-data"><?= htmlspecialchars($info['ham_luong_ran_muc_tieu'] ?? '') ?></span></td>
                    <td class="info-label ps-2 text-muted">VISCO (MT):</td>
                    <td class="info-value fw-bold"><span id="target_visco" class="edit-before-print locked-data"><?= htmlspecialchars($info['do_nhot_muc_tieu'] ?? 'N/A') ?></span></td>
                </tr>
                <tr>
                    <td class="info-label text-muted">PH (MT):</td>
                    <td class="info-value fw-bold"><span id="target_ph" class="edit-before-print locked-data"><?= htmlspecialchars($info['ph_yeu_cau'] ?? 'N/A') ?></span></td>
                    <td class="info-label ps-2">TỔNG KL:</td>
                    <td class="info-value fw-bold"><span id="display_total"><?= number_format($tong_kl_init, 2, '.', '') ?></span> kg</td>
                </tr>
            </table>
        </div>
        
        <div class="flex-grow-1">
            <h6 class="fw-bold text-uppercase small mb-1">II. LƯU Ý ĐẶC BIỆT</h6>
            <table class="table-sm m-0 w-100 border">
                <tbody>
                    <tr>
                        <td class="p-0">
                            <div class="d-flex w-100">
                                <div class="flex-grow-1 border-end" style="width: 85%;">
                                    <div class="d-flex align-items-center border-bottom px-1" style="min-height: 25px;">
                                        <label class="fw-bold mb-0 flex-shrink-0" style="width: 75px; font-size: 12px; text-align: left;">BAO BÌ:</label>
                                        <?php if ($is_readonly): ?>
                                            <div class="info-bao-bi-display fw-bold text-primary px-1" style="font-size: 11px;">
                                                <?php 
                                                    $selected_pack_name = "Chưa chọn bao bì";
                                                    foreach ($pack_list as $pack) {
                                                        if ($pack['ma_bb'] === ($info['quy_cach_bao_bi'] ?? '')) {
                                                            $selected_pack_name = $pack['ten_bb'];
                                                            break;
                                                        }
                                                    }
                                                    echo htmlspecialchars($selected_pack_name); 
                                                ?>
                                            </div>
                                            <input type="hidden" id="select_bao_bi" class="info-bao-bi" value="<?= htmlspecialchars($info['quy_cach_bao_bi'] ?? '') ?>">
                                        <?php else: ?>
                                            <select id="select_bao_bi" class="form-select form-select-sm border-0 p-0 info-bao-bi fw-bold text-primary" 
                                                    style="font-size: 11px; background: transparent; outline: none; cursor: pointer;"
                                                    onchange="syncBaoBiToPrint(this)">
                                                <option value="">-- Chọn loại bao bì trong kho --</option>
                                                <?php foreach ($pack_list as $pack): ?>
                                                    <option value="<?= htmlspecialchars($pack['ma_bb']) ?>" <?= ($info['quy_cach_bao_bi'] ?? '') === $pack['ma_bb'] ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($pack['ten_bb']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <span id="bao_bi_print_text" class="print-only-text px-1" style="font-size: 11px;">
                                                <?php 
                                                    $init_pack_name = "";
                                                    foreach ($pack_list as $pack) {
                                                        if ($pack['ma_bb'] === ($info['quy_cach_bao_bi'] ?? '')) {
                                                            $init_pack_name = $pack['ten_bb'];
                                                            break;
                                                        }
                                                    }
                                                    echo htmlspecialchars($init_pack_name);
                                                ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="d-flex align-items-start px-1" style="min-height: 50px; margin-top: 5px;">
                                        <label class="fw-bold mb-0 flex-shrink-0" style="width: 85px; font-size: 12px; text-align: left; padding-top: 5px;">GHI CHÚ:</label>
                                        <div contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print info-ghi-chu w-100 <?= $is_readonly ? 'locked-data' : '' ?>" style="font-size: 11px; min-height: 40px;"><?= htmlspecialchars($info['ghi_chu_phieu'] ?? '') ?></div>
                                    </div>
                                </div>
                                <div class="flex-shrink-0 d-flex flex-column align-items-center justify-content-center px-1" style="width: 15%; border-left: 1px solid #000000;">
                                    <label class="fw-bold mb-0 text-center" style="font-size: 12px; width: 100%;">BỒN</label>
                                    <div contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print info-bon-nau fw-bold text-primary text-center w-100 <?= $is_readonly ? 'locked-data' : '' ?>" style="font-size: 16px; min-height: 30px; outline: none;"></div>
                                </div>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- BẢNG CÔNG THỨC & NẠP LIỆU -->
    <table class="table-combined w-100" id="formulaTable">
        <thead>
            <tr class="text-uppercase small">
                <th colspan="4" class="header-III ps-2">III. CÔNG THỨC & QUY TRÌNH</th>
                <th colspan="5" class="header-IV ps-2">IV. GHI NHẬN CỦA SẢN XUẤT</th>
            </tr>
            <tr class="small text-uppercase bg-light">
                <th style="width: 3%;">STT</th>
                <th style="width: 22%;">Tên nguyên liệu SX</th>
                <th style="width: 18%;">Mô tả (Ghi chú NL)</th>
                <th style="width: 11%;">KL NẤU</th>
                <th style="width: 9%;">KL T.Tế</th>
                <th style="width: 22%;">NGUỒN GỐC</th>
                <th style="width: 7%;">NV NẠP</th>
                <th style="width: 4%;">GIỜ</th>
                <th style="width: 4%;">N.ĐỘ</th>
            </tr>
        </thead>
        <tbody id="recipe_body">
            <!-- 1. CÁC DÒNG NGUYÊN LIỆU CHUẨN (STANDARD) -->
            <?php $stt = 1; foreach($details as $row): 
                $kl = ($is_fixed_recipe) ? (float)$row['khoi_luong_kg'] : (($row['ti_le_phan_tram'] / 100) * $tong_kl_init);
                $s_item = $saved_standard[$row['ten_nl_sx']] ?? null;
            ?>
            <tr class="recipe-row <?= $is_rework_mode ? 'd-none' : '' ?>" data-rate="<?= $is_fixed_recipe ? '' : $row['ti_le_phan_tram'] ?>" data-fixed="<?= $is_fixed_recipe ? $row['khoi_luong_kg'] : '' ?>">
                <td><?= $stt++ ?></td>
                <td class="text-start ps-1"><span class="recipe-name edit-before-print locked-data"><?= htmlspecialchars($row['ten_nl_sx']) ?></span></td>
                <td class="text-start ps-1 small"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print <?= $is_readonly ? 'locked-data' : '' ?>"><?= htmlspecialchars($row['ghi_chu_nl'] ?? '') ?></span></td>
                <td class="fw-bold text-primary kl-du-kien" <?= ($is_locked) ? '' : 'contenteditable="true" oninput="manualKL(this)"' ?>><?= number_format($kl, 2, '.', '') ?></td>
                <td class="hand-write-area">
                    <span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print">
                        <?php 
                            $kl_tt = $s_item['khoi_luong_thuc_te'] ?? '';
                            echo ($kl_tt !== '' && (float)$kl_tt > 0) ? htmlspecialchars($kl_tt) : ''; 
                        ?>
                    </span>
                </td>
                <td class="hand-write-area"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"><?= htmlspecialchars($s_item['nguon_goc'] ?? '') ?></span></td>
                <td class="hand-write-area"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"><?= htmlspecialchars($s_item['nv_nap'] ?? '') ?></span></td>
                <td class="hand-write-area"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"><?= htmlspecialchars($s_item['gio_nap'] ?? '') ?></span></td>
                <td class="hand-write-area"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"><?= htmlspecialchars($s_item['nhiet_do'] ?? '') ?></span></td>
            </tr>
            <?php endforeach; ?>

            <!-- 2. CÁC DÒNG REWORK (10 DÒNG) -->
            <?php 
            $rework_rows_count = max(10, count($saved_rework));
            for($i = 0; $i < $rework_rows_count; $i++): 
                $r_item = $saved_rework[$i] ?? null;
                $show_row = $is_rework_mode || ($i < 10 && !empty($saved_rework));
            ?>
            <tr class="rework-row <?= $show_row ? '' : 'd-none' ?>">
                <td><?= $stt++ ?></td>
                <td class="text-start ps-1 fw-bold rework-highlight">
                    <input type="text" class="table-input-text rework-name-val" value="<?= htmlspecialchars($r_item['ma_nl_or_ten_keo'] ?? '') ?>" <?= $is_readonly ? 'readonly' : '' ?>>
                </td>
                <td class="text-start ps-1 small">
                    <input type="text" class="table-input-text rework-ghi-chu-val" value="<?= htmlspecialchars($r_item['nguon_goc'] ?? '') ?>" <?= $is_readonly ? 'readonly' : '' ?>>
                </td>
                <td>
                    <input type="number" step="0.01" class="table-input-num text-danger kl-rework-val" 
                           value="<?= (!empty($r_item['khoi_luong_thuc_te']) && (float)$r_item['khoi_luong_thuc_te'] > 0) ? htmlspecialchars($r_item['khoi_luong_thuc_te']) : '' ?>" 
                           placeholder="0.00"
                           oninput="refreshFooter()" 
                           <?= $is_readonly ? 'readonly' : '' ?>>
                </td>
                <td colspan="5" class="bg-light text-muted small text-center"></td>
            </tr>
            <?php endfor; ?> 

            <tr style="font-weight: bold;">
                <td colspan="3" class="text-center">TỔNG KHỐI LƯỢNG MẺ:</td>
                <td class="text-primary" id="footer_total"><?= number_format($tong_kl_init, 2, '.', '') ?> kg</td>
                <td colspan="5" class="bg-light"></td>
            </tr>
        </tbody>
    </table>

    <div class="row g-3"> 
        <div class="col-md-3">
            <h6 class="fw-bold text-uppercase small mb-1">V. XỬ LÝ KEO</h6>
            <table class="table-sm border-dark w-100 mb-2">
                <thead><tr class="small text-center"><th width="35%" style="border: 1px solid #000; background: #f8f9fa;">MÃ HÀNG</th><th width="35%" style="border: 1px solid #000; background: #f8f9fa;">SỐ LÔ</th><th width="30%" style="border: 1px solid #000; background: #f8f9fa;">S.LƯỢNG</th></tr></thead>
                <tbody>
                    <?php for($i=0;$i<5;$i++): ?><tr><td style="height:20px;"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td><td><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td><td><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td></tr><?php endfor; ?>
                </tbody>
            </table>
        </div>
        <div class="col-md-3">
            <h6 class="fw-bold text-uppercase small mb-1">VI. BÁO CÁO CHẤT LƯỢNG</h6>
            <table class="table-sm border-dark w-100 mb-2">
                <tr class="small"><th width="55%" style="text-align: left; border: 1px solid #000;">NHIỆT ĐỘ Đ.HÀNG:</th><td style="border: 1px solid #000;"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td></tr>
                <tr class="small"><th style="text-align: left; border: 1px solid #000;">SOLID:</th><td style="border: 1px solid #000;"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td></tr>
                <tr class="small"><th style="text-align: left; border: 1px solid #000;">VISCO:</th><td style="border: 1px solid #000;"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td></tr>
                <tr class="small"><th style="text-align: left; border: 1px solid #000;">PH:</th><td style="border: 1px solid #000;"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td></tr>
                <tr class="small"><th style="text-align: left; border: 1px solid #000;">Đ.GIÁ MÀNG:</th><td style="border: 1px solid #000;"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td></tr>
                <tr class="small"><th style="text-align: left; border: 1px solid #000;">N.VIÊN LAB:</th><td style="border: 1px solid #000;"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td></tr>
            </table>
        </div>
        <div class="col-md-3">
            <h6 class="fw-bold text-uppercase small mb-1">VII. PHÒNG QC PHÊ DUYỆT</h6>
            <table class="table-sm border-dark w-100 mb-2" style="table-layout: fixed;">
                <tr class="small text-center">
                    <th style="border: 1px solid #000; background: #f8f9fa; width: 40%;">Đ.GIÁ CL:</th>
                    <th style="border: 1px solid #000; background: #f8f9fa;">ĐẠT <span style="font-size: 20px;">&#9633;</span> K.ĐẠT <span style="font-size: 20px;">&#9633;</span></th>
                </tr>               
                <tr class="small"><th style="text-align: left; border: 1px solid #000; background: #f8f9fa; padding-left: 6px;">LÝ DO KĐ:</th><td style="border: 1px solid #000; height: 15px;"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print d-block w-100 h-100"></span></td></tr>
                <tr class="small"><th style="text-align: left; border: 1px solid #000; background: #f8f9fa; padding-left: 6px; font-size: 11px;">Đ.XUẤT X.LÝ HÀNG K.ĐẠT:</th><td style="border: 1px solid #000; height: 35px;"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print d-block w-100 h-100"></span></td></tr>      
                <tr class="small"><th style="text-align: left; border: 1px solid #000; background: #f8f9fa; padding-left: 6px;">KÝ TÊN:</th><td style="border: 1px solid #000; height: 15px;"></td></tr>
                <tr class="small"><th style="text-align: left; border: 1px solid #000; background: #f8f9fa; padding-left: 6px;">PHÊ DUYỆT:</th><td style="border: 1px solid #000; height: 15px;"></td></tr>
            </table>
        </div>
        <div class="col-md-3">
            <h6 class="fw-bold text-uppercase small mb-1">VIII. ĐÓNG GÓI THÀNH PHẨM</h6>
            <table class="table-sm border-dark w-100 mb-2">
                <thead><tr class="small text-center"><th style="border: 1px solid #000; background: #f8f9fa;">QUY CÁCH</th><th style="border: 1px solid #000; background: #f8f9fa;">KHỐI LƯỢNG</th><th style="border: 1px solid #000; background: #f8f9fa;">S.LƯỢNG</th></tr></thead>
                <tbody>
                    <?php for($i=0;$i<3;$i++): ?><tr><td style="height:20px;"><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td><td><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td><td><span contenteditable="<?= $is_readonly ? 'false' : 'true' ?>" class="edit-before-print"></span></td></tr><?php endfor; ?>
                    <tr style="font-weight: bold;"><td class="text-center">TỔNG:</td><td colspan="2"></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="no-print text-center mt-3 mb-5">
    <div id="status-alert" class="alert alert-success d-none mb-3"><span id="alert-message"></span></div>
    <form id="confirmForm" class="d-inline">
        <input type="hidden" name="ma_lo" id="hidden_ma_lo" value="<?= htmlspecialchars($batch_number) ?>">
        <input type="hidden" name="ma_sp" value="<?= htmlspecialchars($ma_sp) ?>">
        <input type="hidden" name="phien_ban" value="<?= htmlspecialchars($phien_ban) ?>">
        <input type="hidden" name="tong_kl" id="final_kl" value="<?= $tong_kl_init ?>">
        
        <?php if (!$is_closed_stock): ?>
            <button type="button" id="btn-confirm" class="btn btn-danger fw-bold rounded-pill px-5 shadow-lg py-2" onclick="submitFinal()">
                XÁC NHẬN HOÀN TẤT MẺ NẤU <i class="bi bi-check2-all ms-2"></i>
            </button>
        <?php else: ?>
            <button type="button" class="btn btn-secondary fw-bold rounded-pill px-5 py-2" disabled>
                LỆNH SẢN XUẤT ĐÃ CHỐT ĐÓNG KHO <i class="bi bi-lock-fill ms-2"></i>
            </button>
        <?php endif; ?>
    </form>
</div>

<script>
function syncBaoBiToPrint(selectElement) {
    const printTextSpan = document.getElementById('bao_bi_print_text');
    if (printTextSpan) {
        const selectedText = selectElement.options[selectElement.selectedIndex].text;
        printTextSpan.innerText = selectElement.value !== "" ? selectedText : "";
    }
}

function toggleRework() {
    const isRework = document.getElementById('mode_rework').checked;
    const title = document.getElementById('phiếu_title');
    const recipeRows = document.querySelectorAll('.recipe-row');
    const reworkRows = document.querySelectorAll('.rework-row');

    if (isRework) {
        title.innerText = "PHIẾU XỬ LÝ KEO (REWORK)";
        title.classList.add('rework-highlight');
        recipeRows.forEach(r => r.classList.add('d-none'));
        reworkRows.forEach(r => r.classList.remove('d-none'));
        refreshFooter();
    } else {
        if(confirm("Chuyển về Sản xuất mới sẽ ẩn các dòng xử lý keo. Tiếp tục?")) {
            title.innerText = "PHIẾU SẢN XUẤT";
            title.classList.remove('rework-highlight');
            recipeRows.forEach(r => r.classList.remove('d-none'));
            reworkRows.forEach(r => r.classList.add('d-none'));
            updateCalculations();
        } else {
            document.getElementById('mode_rework').checked = true;
        }
    }
}

function updateCalculations() {
    const isRework = document.getElementById('mode_rework').checked;
    if (!isRework) {
        const total = parseFloat(document.getElementById('input_tong_kl').value) || 0;
        document.getElementById('display_total').innerText = total.toFixed(2);
        document.getElementById('final_kl').value = total;

        document.querySelectorAll('.recipe-row').forEach(row => {
            const fixed = row.getAttribute('data-fixed');
            const rate = row.getAttribute('data-rate');
            const cell = row.querySelector('.kl-du-kien');
            if (fixed !== "") { 
                cell.innerText = parseFloat(fixed).toFixed(2); 
            } else if (rate !== "") { 
                cell.innerText = ((parseFloat(rate) / 100) * total).toFixed(2); 
            }
        });
    } else {
        const total = parseFloat(document.getElementById('input_tong_kl').value) || 0;
        document.getElementById('display_total').innerText = total.toFixed(2);
        document.getElementById('footer_total').innerText = total.toFixed(2) + " kg";
        document.getElementById('final_kl').value = total;
    }
    refreshFooter();
}

function manualKL(el) { refreshFooter(); }

function refreshFooter() {
    const isRework = document.getElementById('mode_rework').checked;
    
    if (isRework) {
        let sumDetail = 0;
        let hasDetailInput = false;
        document.querySelectorAll('.rework-row:not(.d-none)').forEach(row => {
            let inputEl = row.querySelector('.kl-rework-val');
            let nameInput = row.querySelector('.rework-name-val');
            if (inputEl && inputEl.value !== "") {
                let val = parseFloat(inputEl.value) || 0;
                sumDetail += val;
                if(val > 0 || (nameInput && nameInput.value.trim() !== "")) {
                    hasDetailInput = true;
                }
            }
        });

        if (hasDetailInput && sumDetail > 0) {
            document.getElementById('footer_total').innerText = sumDetail.toFixed(2) + " kg";
            document.getElementById('display_total').innerText = sumDetail.toFixed(2);
            document.getElementById('final_kl').value = sumDetail.toFixed(2);
            document.getElementById('input_tong_kl').value = sumDetail.toFixed(2);
        } else {
            let manualTotal = parseFloat(document.getElementById('input_tong_kl').value) || 0;
            document.getElementById('footer_total').innerText = manualTotal.toFixed(2) + " kg";
            document.getElementById('display_total').innerText = manualTotal.toFixed(2);
            document.getElementById('final_kl').value = manualTotal.toFixed(2);
        }
    } else {
        let sum = 0;
        document.querySelectorAll('.recipe-row:not(.d-none)').forEach(row => {
            let cell = row.querySelector('.kl-du-kien');
            if (cell) {
                sum += parseFloat(cell.innerText.replace(/,/g, '')) || 0;
            }
        });
        document.getElementById('footer_total').innerText = sum.toFixed(2) + " kg";
        document.getElementById('display_total').innerText = sum.toFixed(2);
        document.getElementById('final_kl').value = sum.toFixed(2);
    }
}

function printTest() {
    const batchIdEl = document.getElementById('batch_id');
    const originalColor = batchIdEl.style.color;
    batchIdEl.style.color = "#6c757d"; 
    window.print();
    setTimeout(() => { batchIdEl.style.color = originalColor; }, 1000);
}

function printAndSave() {
    const currentBatch = document.getElementById('batch_id').innerText;
    const isRework = document.getElementById('mode_rework').checked;
    const baoBiEl = document.getElementById('select_bao_bi');
    const baoBi = baoBiEl ? (baoBiEl.value || "") : ""; 
    const ghiChuPhieu = document.querySelector('.info-ghi-chu')?.innerText.trim() || "";
    const ma_sp = "<?= $ma_sp ?>";
    const phien_ban = "<?= $phien_ban ?>";
    const tong_kl = document.getElementById('input_tong_kl').value;
    const loai_sx = isRework ? 'REWORK' : 'NORMAL';

    refreshFooter();

    let chiTietNguyenLieu = [];
    if (!isRework) {
        document.querySelectorAll('#recipe_body .recipe-row').forEach(row => {
            let tenNL = row.querySelector('.recipe-name')?.innerText.trim() || "";
            let klThucTe = parseFloat(row.querySelector('td:nth-child(5) span')?.innerText.replace(/,/g, '')) || 0;
            let nguonGoc = row.querySelector('td:nth-child(6) span')?.innerText.trim() || "";
            let nvNap = row.querySelector('td:nth-child(7) span')?.innerText.trim() || "";
            let gioNap = row.querySelector('td:nth-child(8) span')?.innerText.trim() || "";
            let nhietDo = row.querySelector('td:nth-child(9) span')?.innerText.trim() || "";

            if (tenNL !== "") {
                chiTietNguyenLieu.push({
                    ma_nl_or_ten_keo: tenNL,
                    loai_nguyen_lieu: 'STANDARD',
                    khoi_luong_thuc_te: klThucTe > 0 ? klThucTe : null,
                    nguon_goc: nguonGoc,
                    nv_nap: nvNap,
                    gio_nap: gioNap,
                    nhiet_do: nhietDo
                });
            }
        });
    } else {
        document.querySelectorAll('#recipe_body .rework-row').forEach(row => {
            if(!row.classList.contains('d-none')) {
                let nameInput = row.querySelector('.rework-name-val');
                let noteInput = row.querySelector('.rework-ghi-chu-val');
                let klInput = row.querySelector('.kl-rework-val');

                let tenKeo = nameInput ? nameInput.value.trim() : "";
                let kl = klInput ? (parseFloat(klInput.value) || 0) : 0;
                let ghiChu = noteInput ? noteInput.value.trim() : ""; 
                
                if (tenKeo !== "" || kl > 0) {
                    chiTietNguyenLieu.push({
                        ma_nl_or_ten_keo: tenKeo !== "" ? tenKeo : 'GHI_TAY_SAN_XUAT',
                        loai_nguyen_lieu: 'REWORK',
                        khoi_luong_thuc_te: kl > 0 ? kl : null,
                        nguon_goc: ghiChu,
                        nv_nap: '',
                        gio_nap: '',
                        nhiet_do: ''
                    });
                }
            }
        });
    }

    const params = new URLSearchParams({
        'ma_sp': ma_sp,
        'phien_ban': phien_ban,
        'tong_kl': tong_kl,
        'loai_sx': loai_sx,
        'quy_cach_bao_bi': baoBi,
        'ghi_chu_phieu': ghiChuPhieu,
        'chi_tiet_nguyen_lieu': JSON.stringify(chiTietNguyenLieu)
    });

    if (currentBatch.includes("TEMP")) {
        fetch('save_draft_order.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params.toString()
        })
        .then(res => res.json())
        .then(data => {
            if(data.status === 'success') {
                document.getElementById('batch_id').innerText = data.batch;
                document.getElementById('hidden_ma_lo').value = data.batch;
                setTimeout(() => { window.print(); location.reload(); }, 500);
            } else {
                alert("Lỗi cấp lô: " + data.message);
            }
        });
    } else { 
        fetch('save_draft_order.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: params.toString() + `&ma_lo_update=${encodeURIComponent(currentBatch)}`
        }).then(() => { window.print(); });
    }
}

function submitFinal() {
    const currentBatch = document.getElementById('hidden_ma_lo').value;
    if(currentBatch.includes("TEMP")) {
        alert("Vui lòng nhấn nút 'IN LỆNH SX & CẤP LÔ' trước khi xác nhận hoàn tất mẻ nấu!");
        return;
    }

    if(!confirm("Xác nhận mẻ nấu đã hoàn tất đối soát? Hệ thống sẽ chốt kho và lưu trữ dữ liệu.")) return;
    
    const btn = document.getElementById('btn-confirm');
    const isRework = document.getElementById('mode_rework').checked;
    const baoBiEl = document.getElementById('select_bao_bi');
    const baoBi = baoBiEl ? (baoBiEl.value || "") : ""; 
    const ghiChuPhieu = document.querySelector('.info-ghi-chu')?.innerText.trim() || "";

    refreshFooter();

    let chiTietNguyenLieu = [];
    let reworkItems = [];

    if (!isRework) {
        document.querySelectorAll('#recipe_body .recipe-row').forEach(row => {
            let tenNL = row.querySelector('.recipe-name')?.innerText.trim() || "";
            let klThucTe = parseFloat(row.querySelector('td:nth-child(5) span')?.innerText.replace(/,/g, '')) || 0;
            let nguonGoc = row.querySelector('td:nth-child(6) span')?.innerText.trim() || "";
            let nvNap = row.querySelector('td:nth-child(7) span')?.innerText.trim() || "";
            let gioNap = row.querySelector('td:nth-child(8) span')?.innerText.trim() || "";
            let nhietDo = row.querySelector('td:nth-child(9) span')?.innerText.trim() || "";

            if (tenNL !== "") {
                chiTietNguyenLieu.push({
                    ma_nl_or_ten_keo: tenNL,
                    loai_nguyen_lieu: 'STANDARD',
                    khoi_luong_thuc_te: klThucTe > 0 ? klThucTe : null,
                    nguon_goc: nguonGoc,
                    nv_nap: nvNap,
                    gio_nap: gioNap,
                    nhiet_do: nhietDo
                });
            }
        });
    } else {
        document.querySelectorAll('#recipe_body .rework-row').forEach(row => {
            if(!row.classList.contains('d-none')) {
                let nameInput = row.querySelector('.rework-name-val');
                let noteInput = row.querySelector('.rework-ghi-chu-val');
                let klInput = row.querySelector('.kl-rework-val');

                let tenKeo = nameInput ? nameInput.value.trim() : "";
                let kl = klInput ? (parseFloat(klInput.value) || 0) : 0;
                let ghiChu = noteInput ? noteInput.value.trim() : ""; 
                
                if (tenKeo !== "" || kl > 0) {
                    chiTietNguyenLieu.push({
                        ma_nl_or_ten_keo: tenKeo !== "" ? tenKeo : 'GHI_TAY_SAN_XUAT',
                        loai_nguyen_lieu: 'REWORK',
                        khoi_luong_thuc_te: kl > 0 ? kl : null,
                        nguon_goc: ghiChu,
                        nv_nap: '',
                        gio_nap: '',
                        nhiet_do: ''
                    });
                    reworkItems.push({ ma_lo_cu: tenKeo, kl: kl, ghi_chu: ghiChu });
                }
            }
        });
    }

    let formData = new FormData(document.getElementById('confirmForm'));
    formData.append('loai_sx', isRework ? 'REWORK' : 'NORMAL');
    formData.append('rework_data', JSON.stringify(reworkItems));
    formData.append('chi_tiet_nguyen_lieu', JSON.stringify(chiTietNguyenLieu));
    formData.append('quy_cach_bao_bi', baoBi);
    formData.append('ghi_chu_phieu', ghiChuPhieu);
    formData.append('is_fixed_recipe', '1');

    btn.disabled = true; 
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>ĐANG KẾT CHUYỂN KHO...';

    fetch('confirm_final.php', { method: 'POST', body: formData })
    .then(res => res.json())
    .then(data => {
        if(data.status === 'success') {
            const alertBox = document.getElementById('status-alert');
            const alertMsg = document.getElementById('alert-message');
            if(alertBox) alertBox.classList.remove('d-none');
            if(alertMsg) alertMsg.innerHTML = data.message;
            
            btn.className = 'btn btn-secondary fw-bold rounded-pill px-5 py-2'; 
            btn.innerHTML = 'ĐÃ CHỐT KHO <i class="bi bi-check-circle-fill ms-1"></i>';
            
            setTimeout(() => { location.reload(); }, 1500);
        } else { 
            throw new Error(data.message); 
        }
    })
    .catch(err => { 
        alert("Lỗi: " + err.message); 
        btn.disabled = false; 
        btn.innerHTML = 'XÁC NHẬN LẠI <i class="bi bi-exclamation-triangle ms-1"></i>'; 
    });
}

window.onload = updateCalculations;
</script>
</body>
</html>ghi_chu_phien_ban