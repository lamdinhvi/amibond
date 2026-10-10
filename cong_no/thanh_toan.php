<?php
/**
 * AMIBOND ERP - Chứng từ Thu tiền gửi từ khách hàng (Ghi sổ chính thức)
 * File: thanh_toan.php
 * Tích hợp liên kết tài khoản ngân hàng đối tác (khach_hang_ngan_hang)
 * Đồng bộ chuẩn CSDL với so_nhat_ky_ngan_hang & so_chi_tiet_cong_no
 * Cập nhật: Nâng cấp tính năng Phân bổ tiền thu tự động (FIFO) chuẩn MISA ERP
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

$ma_kh       = trim($_GET['ma_kh'] ?? '');
$ngay_thu    = trim($_GET['ngay'] ?? date('Y-m-d'));
$hinh_thuc   = trim($_GET['hinh_thuc'] ?? 'NH');
$ids_hoa_don = trim($_GET['ids'] ?? '');

// 1. LẤY THÔNG TIN KHÁCH HÀNG
$kh = [];
if (!empty($ma_kh)) {
    $stmt = $pdo->prepare("SELECT k.ma_kh, k.ten_khach_hang, 
                                  COALESCE(k.dia_chi_dkkd, '') AS dia_chi_dkkd, 
                                  COALESCE(s.so_du_cuoi_ky, 0) AS so_du_cuoi_ky
                           FROM danh_muc_khach_hang k
                           LEFT JOIN so_du_cong_no s 
                                  ON CONVERT(TRIM(k.ma_kh) USING utf8mb4) = CONVERT(TRIM(s.ma_doi_tuong) USING utf8mb4) 
                                 AND s.loai_doi_tuong = 'KH'
                           WHERE CONVERT(TRIM(k.ma_kh) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4)
                           LIMIT 1");
    $stmt->execute([$ma_kh]);
    $kh = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

// 2. LẤY DANH SÁCH TÀI KHOẢN NGÂN HÀNG CỦA KHÁCH HÀNG (ĐỐI TÁC)
$tk_doi_tacs = [];
if (!empty($ma_kh)) {
    try {
        $stmt_tk_kh = $pdo->prepare("SELECT id, so_tai_khoan, ten_ngan_hang, chi_nhanh_nh
                                     FROM khach_hang_ngan_hang
                                     WHERE CONVERT(TRIM(ma_kh) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4)
                                     ORDER BY is_default DESC, id ASC");
        $stmt_tk_kh->execute([$ma_kh]);
        $tk_doi_tacs = $stmt_tk_kh->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {}
}

// 3. LẤY DANH SÁCH TÀI KHOẢN NGÂN HÀNG NỘI BỘ CỦA CÔNG TY
$tk_noi_bos = [];
try {
    $stmt_tk_nb = $pdo->query("SELECT id, so_tai_khoan, ten_ngan_hang, chi_nhanh, ten_chu_tai_khoan 
                               FROM danh_muc_ngan_hang 
                               ORDER BY is_default DESC, id ASC");
    $tk_noi_bos = $stmt_tk_nb->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    $tk_noi_bos = [];
}

// 4. LẤY DANH SÁCH CÁC HÓA ĐƠN / CHỨNG TỪ BÁN HÀNG ĐƯỢC CHỌN
$hoa_dons_selected = [];
if (!empty($ids_hoa_don)) {
    $raw_arr_ids = array_filter(array_map('intval', explode(',', $ids_hoa_don)));
    
    if (!empty($raw_arr_ids)) {
        $in_clause = implode(',', array_fill(0, count($raw_arr_ids), '?'));
        
        try {
            $sql_hd = "SELECT 
                        ct.id, 
                        ct.so_chung_tu, 
                        COALESCE(NULLIF(TRIM(ct.so_hoa_don), ''), ct.so_chung_tu, '-') AS so_hoa_don, 
                        ct.ngay_hach_toan, 
                        ct.ps_no AS so_tien_phai_thu,
                        COALESCE((
                            SELECT SUM(c_co.ps_co) 
                            FROM so_chi_tiet_cong_no c_co 
                            WHERE CONVERT(TRIM(c_co.ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(ct.ma_doi_tuong) USING utf8mb4)
                              AND (
                                   CONVERT(TRIM(c_co.so_chung_tu) USING utf8mb4) = CONVERT(TRIM(ct.so_chung_tu) USING utf8mb4)
                                   OR (ct.so_hoa_don IS NOT NULL AND ct.so_hoa_don != '-' AND CONVERT(TRIM(c_co.so_hoa_don) USING utf8mb4) = CONVERT(TRIM(ct.so_hoa_don) USING utf8mb4))
                              )
                              AND c_co.ps_co > 0
                        ), 0) AS so_tien_da_thu
                       FROM so_chi_tiet_cong_no ct
                       WHERE ct.id IN ($in_clause)
                         AND ct.ps_no > 0
                       ORDER BY ct.ngay_hach_toan ASC, ct.id ASC";
            
            $stmt_hd = $pdo->prepare($sql_hd);
            $stmt_hd->execute($raw_arr_ids);
            $raw_hds = $stmt_hd->fetchAll(PDO::FETCH_ASSOC) ?: [];

            foreach ($raw_hds as $r) {
                $con_no = (float)$r['so_tien_phai_thu'] - (float)$r['so_tien_da_thu'];
                $hoa_dons_selected[] = [
                    'id'          => $r['id'],
                    'so_chung_tu' => $r['so_chung_tu'],
                    'so_hoa_don'  => ($r['so_hoa_don'] !== '' && $r['so_hoa_don'] !== '-') ? $r['so_hoa_don'] : $r['so_chung_tu'],
                    'con_no'      => $con_no > 0 ? $con_no : (float)$r['so_tien_phai_thu']
                ];
            }
        } catch (PDOException $e) {
            foreach($raw_arr_ids as $id) {
                $hoa_dons_selected[] = [
                    'id'          => $id,
                    'so_chung_tu' => 'CT' . $id,
                    'so_hoa_don'  => 'HD' . sprintf('%06d', (int)$id),
                    'con_no'      => (float)($kh['so_du_cuoi_ky'] ?? 0)
                ];
            }
        }
    }
}

// 5. LẤY DANH SÁCH TÀI KHOẢN KẾ TOÁN CHI TIẾT
try {
    $tai_khoans = $pdo->query("SELECT so_hieu_tk, ten_tai_khoan FROM danh_muc_tai_khoan WHERE la_tai_khoan_chi_tiet = 1 ORDER BY so_hieu_tk ASC")->fetchAll(PDO::FETCH_ASSOC);
    if (empty($tai_khoans)) throw new Exception("Empty");
} catch (Exception $e) {
    $tai_khoans = [
        ['so_hieu_tk' => '1121', 'ten_tai_khoan' => 'Tiền gửi ngân hàng VNĐ'],
        ['so_hieu_tk' => '1111', 'ten_tai_khoan' => 'Tiền mặt VNĐ'],
        ['so_hieu_tk' => '131',  'ten_tai_khoan' => 'Phải thu của khách hàng']
    ];
}

$so_ct = 'NTTK' . date('m', strtotime($ngay_thu)) . rand(100, 999) . '-' . date('y', strtotime($ngay_thu));
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Thu tiền gửi từ khách hàng - CÔNG TY TNHH AMIBOND</title>
    <?php include '../head_assets.php'; ?>
    <style>
        :root {
            --misa-bg: #cad4e6;
            --misa-header-bg: #1f497d;
            --misa-toolbar-bg: #e2e8f0;
            --misa-grid-head: #d9e1f2;
            --misa-border: #94a3b8;
        }
        body { background: var(--misa-bg); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 12px; color: #0f172a; margin: 0; padding: 6px; }
        .misa-window { background: #f8fafc; border: 1px solid #64748b; box-shadow: 0 10px 25px rgba(0,0,0,0.3); border-radius: 4px; overflow: hidden; }
        .misa-toolbar { background: linear-gradient(to bottom, #f1f5f9, #cbd5e1); border-bottom: 1px solid #94a3b8; padding: 4px 8px; display: flex; gap: 4px; align-items: center; }
        .misa-btn { background: transparent; border: 1px solid transparent; border-radius: 3px; padding: 3px 8px; font-size: 11px; display: flex; flex-direction: column; align-items: center; color: #1e293b; cursor: pointer; min-width: 48px; }
        .misa-btn:hover { background: #e2e8f0; border-color: #cbd5e1; }
        .misa-btn i { font-size: 15px; margin-bottom: 2px; color: #0284c7; }
        .misa-btn-danger i { color: #ef4444; }
        .misa-btn-success i { color: #16a34a; }
        .misa-sep { height: 28px; width: 1px; background: #cbd5e1; margin: 0 4px; }
        .misa-title { font-size: 16px; font-weight: 800; color: #1e3a8a; padding: 8px 14px 2px 14px; text-transform: uppercase; }
        .misa-group-box { border: 1px solid #cbd5e1; border-radius: 4px; padding: 10px; background: #ffffff; height: 100%; }
        .misa-group-title { font-weight: 700; color: #1e293b; font-size: 12px; margin-bottom: 8px; text-transform: uppercase; border-bottom: 1px solid #f1f5f9; padding-bottom: 4px; }
        .form-label-misa { font-weight: 600; color: #334155; font-size: 11.5px; padding-top: 4px; }
        .form-control-misa { font-size: 12px; padding: 3px 6px; border: 1px solid #cbd5e1; border-radius: 3px; background-color: #fff; }
        .form-control-misa:focus { border-color: #0284c7; outline: none; }
        .form-control-misa[readonly] { background-color: #f1f5f9; font-weight: 600; }
        .misa-tabs { display: flex; gap: 2px; border-bottom: 2px solid #3b82f6; margin-top: 10px; padding-left: 10px; }
        .misa-tab { padding: 4px 16px; background: #e2e8f0; border: 1px solid #cbd5e1; border-bottom: none; border-radius: 4px 4px 0 0; font-weight: 700; color: #475569; cursor: pointer; }
        .misa-tab.active { background: #3b82f6; color: #fff; border-color: #3b82f6; }
        .grid-container { background: #fff; border: 1px solid #cbd5e1; min-height: 220px; max-height: 280px; overflow-y: auto; }
        .table-misa { width: 100%; border-collapse: collapse; }
        .table-misa thead th { background: var(--misa-grid-head); color: #1e3a8a; font-weight: 700; padding: 6px 8px; border: 1px solid #b4c6e7; text-align: left; font-size: 11.5px; }
        .table-misa tbody td { padding: 3px 6px; border: 1px solid #cbd5e1; vertical-align: middle; }
        .misa-cell-input { width: 100%; border: 1px solid transparent; background: transparent; padding: 3px; font-size: 12px; }
        .misa-cell-input:focus { border-color: #0284c7; background: #fff; outline: none; }
        .misa-cell-select { width: 100%; border: 1px solid transparent; background: transparent; padding: 3px; font-size: 12px; font-weight: 700; color: #1e3a8a; cursor: pointer; }
        .misa-footer-summary { background: #e2e8f0; border: 1px solid #cbd5e1; border-top: none; padding: 4px 12px; display: flex; justify-content: space-between; font-weight: 700; color: #1e293b; }
        .text-right { text-align: right; }
        .font-mono { font-family: 'Consolas', monospace; }
        
        /* CÔNG CỤ TỰ ĐỘNG PHÂN BỔ MISA ERP */
        .misa-auto-box {
            background: #e0f2fe;
            border: 1px solid #0284c7;
            border-radius: 4px;
            padding: 2px 8px;
            display: flex;
            align-items: center;
            gap: 8px;
            margin-left: auto;
        }
    </style>
</head>
<body>

<div class="misa-window">
    <!-- TOOLBAR THANH TÁC NGHIỆP ERP MISA -->
    <div class="misa-toolbar">
        <button type="button" class="misa-btn" onclick="history.back()"><i class="fa fa-arrow-left"></i>Quay lại</button>
        <div class="misa-sep"></div>
        <button type="button" class="misa-btn misa-btn-success" id="btnGhiSo" onclick="thucHienGhiSo()"><i class="fa fa-check-circle"></i>Ghi sổ</button>
        <div class="misa-sep"></div>
        <button type="button" class="misa-btn" onclick="location.reload()"><i class="fa fa-sync"></i>Nạp</button>
        <button type="button" class="misa-btn"><i class="fa fa-print"></i>In</button>
        <button type="button" class="misa-btn misa-btn-danger" onclick="window.location.href='danh_sach_no.php'"><i class="fa fa-power-off"></i>Đóng</button>

        <!-- NÚT PHÂN BỔ TỰ ĐỘNG THEO CHUẨN FIFO -->
        <div class="misa-auto-box">
            <span class="fw-bold text-primary"><i class="fa-solid fa-bolt me-1"></i>Số tiền thực nhận:</span>
            <input type="text" id="txtTongTienThucNhan" class="form-control-misa font-mono fw-bold text-success text-right" style="width: 150px; font-size: 13px;" placeholder="Gõ số tiền..." onkeyup="formatInputNumber(this)">
            <button type="button" class="btn btn-sm btn-primary fw-bold px-2 py-1" onclick="chayPhanBoFIFO()"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>Phân bổ FIFO</button>
        </div>
    </div>

    <!-- TIÊU ĐỀ PHIẾU THU -->
    <div class="misa-title">Thu tiền gửi từ khách hàng</div>

    <form id="formGhiSoChinhThuc" class="p-2">
        <input type="hidden" id="txtMaKh" value="<?= htmlspecialchars($kh['ma_kh'] ?? '') ?>">
        
        <div class="row g-2">
            <!-- 1. KHUNG THÔNG TIN CHUNG -->
            <div class="col-md-8">
                <div class="misa-group-box">
                    <div class="misa-group-title"><i class="fa fa-info-circle me-1 text-primary"></i> Thông tin chung</div>
                    
                    <div class="row mb-1 align-items-center">
                        <label class="col-sm-2 form-label-misa">Khách hàng</label>
                        <div class="col-sm-3">
                            <input type="text" class="form-control-misa w-100 fw-bold text-primary" value="<?= htmlspecialchars($kh['ma_kh'] ?? '') ?>" readonly>
                        </div>
                        <div class="col-sm-7">
                            <input type="text" class="form-control-misa w-100 fw-bold" value="<?= htmlspecialchars($kh['ten_khach_hang'] ?? 'Chưa chọn khách hàng') ?>" readonly>
                        </div>
                    </div>

                    <!-- ĐỊA CHỈ KHÁCH HÀNG -->
                    <div class="row mb-1 align-items-center">
                        <label class="col-sm-2 form-label-misa">Địa chỉ</label>
                        <div class="col-sm-10">
                            <input type="text" class="form-control-misa w-100" value="<?= htmlspecialchars(!empty($kh['dia_chi_dkkd']) ? $kh['dia_chi_dkkd'] : 'Chưa cập nhật địa chỉ ĐKKD') ?>">
                        </div>
                    </div>

                    <!-- TÀI KHOẢN NGÂN HÀNG KHÁCH HÀNG (ĐỐI TÁC) -->
                    <div class="row mb-1 align-items-center">
                        <label class="col-sm-2 form-label-misa">TK Khách hàng</label>
                        <div class="col-sm-10">
                            <select id="selectTkDoiTac" class="form-control-misa w-100 fw-semibold text-primary">
                                <?php if (!empty($tk_doi_tacs)): ?>
                                    <?php foreach($tk_doi_tacs as $tk_dt): ?>
                                        <option value="<?= $tk_dt['id'] ?>">
                                            <?= htmlspecialchars($tk_dt['so_tai_khoan']) ?> - <?= htmlspecialchars($tk_dt['ten_ngan_hang']) ?> (<?= htmlspecialchars($tk_dt['chi_nhanh_nh'] ?? 'Chi nhánh chính') ?>)
                                        </option>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <option value="">-- Chưa khai báo tài khoản ngân hàng khách hàng --</option>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>

                    <!-- TÀI KHOẢN NGÂN HÀNG NỘI BỘ NỘP VÀO -->
                    <div class="row mb-1 align-items-center">
                        <label class="col-sm-2 form-label-misa">Nộp vào TK</label>
                        <div class="col-sm-4">
                            <select id="selectNopVaoTk" class="form-control-misa w-100 fw-semibold" onchange="capNhatTenNganHangNoiBo(this)">
                                <?php if (!empty($tk_noi_bos)): ?>
                                    <?php foreach($tk_noi_bos as $tk_nb): ?>
                                        <option value="<?= htmlspecialchars($tk_nb['so_tai_khoan']) ?>" data-bankname="<?= htmlspecialchars($tk_nb['ten_ngan_hang'] . ' - ' . $tk_nb['chi_nhanh']) ?>">
                                            <?= htmlspecialchars($tk_nb['so_tai_khoan']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <option value="1102017572_TCB" data-bankname="Ngân hàng TMCP Kỹ thương Việt Nam (TCB)">1102017572_TCB</option>
                                    <option value="1903388221_VCB" data-bankname="Ngân hàng TMCP Ngoại thương Việt Nam (VCB)">1903388221_VCB</option>
                                    <option value="TIEN_MAT_Q" data-bankname="Quỹ tiền mặt Công ty">TIEN_MAT_Q</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <input type="text" id="txtTenNganHangNoiBo" class="form-control-misa w-100 text-muted" value="Ngân hàng TMCP Kỹ thương Việt Nam" readonly>
                        </div>
                    </div>

                    <div class="row mb-1 align-items-center">
                        <label class="col-sm-2 form-label-misa">Lý do thu</label>
                        <div class="col-sm-10">
                            <input type="text" id="txtLyDoThu" class="form-control-misa w-100" value="Thu tiền công nợ khách hàng <?= htmlspecialchars($kh['ten_khach_hang'] ?? '') ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. KHUNG THÔNG TIN CHỨNG TỪ -->
            <div class="col-md-4">
                <div class="misa-group-box">
                    <div class="misa-group-title"><i class="fa fa-calendar-check me-1 text-primary"></i> Chứng từ</div>
                    
                    <div class="row mb-2 align-items-center">
                        <label class="col-sm-5 form-label-misa">Ngày hạch toán</label>
                        <div class="col-sm-7">
                            <input type="date" id="txtNgayThu" class="form-control-misa w-100 font-mono" value="<?= $ngay_thu ?>">
                        </div>
                    </div>

                    <div class="row mb-2 align-items-center">
                        <label class="col-sm-5 form-label-misa">Số chứng từ</label>
                        <div class="col-sm-7">
                            <input type="text" id="txtSoChungTu" class="form-control-misa w-100 font-mono fw-bold text-danger" value="<?= $so_ct ?>" readonly>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB LƯỚI HẠCH TOÁN CHI TIẾT -->
        <div class="misa-tabs">
            <div class="misa-tab active">1. Hạch toán chi tiết</div>
        </div>

        <div class="grid-container">
            <table class="table-misa">
                <thead>
                    <tr>
                        <th width="32%">Diễn giải</th>
                        <th width="10%">TK Nợ</th>
                        <th width="10%">TK Có</th>
                        <th width="16%" class="text-right">Số tiền thực thu</th>
                        <th width="12%">Khoản mục CP</th>
                        <th width="10%">Mục thu/chi</th>
                        <th width="10%">Đơn vị</th>
                    </tr>
                </thead>
                <tbody id="gridChiTietThu">
                    <?php 
                    $tong_tien_du_kien = 0;
                    if (!empty($hoa_dons_selected)): 
                        foreach($hoa_dons_selected as $hd):
                            $so_tien_line = floatval($hd['con_no'] ?? 0);
                            $tong_tien_du_kien += $so_tien_line;
                    ?>
                    <tr data-hd-id="<?= $hd['id'] ?>" data-so-ct-goc="<?= htmlspecialchars($hd['so_chung_tu']) ?>" data-so-hd="<?= htmlspecialchars($hd['so_hoa_don']) ?>">
                        <td>
                            <input type="text" class="misa-cell-input grid-diengiai" value="Thu tiền hạch toán hóa đơn <?= htmlspecialchars($hd['so_hoa_don']) ?> - <?= htmlspecialchars($kh['ten_khach_hang'] ?? '') ?>">
                        </td>
                        <td>
                            <select class="misa-cell-select grid-tk-no">
                                <?php foreach($tai_khoans as $tk): ?>
                                    <option value="<?= $tk['so_hieu_tk'] ?>" <?= $tk['so_hieu_tk'] == ($hinh_thuc == 'NH' ? '1121' : '1111') ? 'selected' : '' ?>><?= $tk['so_hieu_tk'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <select class="misa-cell-select grid-tk-co">
                                <?php foreach($tai_khoans as $tk): ?>
                                    <option value="<?= $tk['so_hieu_tk'] ?>" <?= $tk['so_hieu_tk'] == '131' ? 'selected' : '' ?>><?= $tk['so_hieu_tk'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td class="text-right">
                            <input type="text" class="misa-cell-input text-right font-mono fw-bold grid-sotien text-dark" 
                                   value="<?= number_format($so_tien_line, 0, ',', '.') ?>" 
                                   data-raw="<?= $so_tien_line ?>" 
                                   data-max-no="<?= $so_tien_line ?>" 
                                   onchange="capNhatSoTienFormat(this)">
                        </td>
                        <td><input type="text" class="misa-cell-input grid-kmcp" placeholder="..."></td>
                        <td><input type="text" class="misa-cell-input grid-mucthuchi" value="Thu tiền bán hàng"></td>
                        <td><input type="text" class="misa-cell-input grid-donvi" value="AMIBOND"></td>
                    </tr>
                    <?php 
                        endforeach; 
                    else:
                    ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Chưa có dòng hóa đơn nào được chọn</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- FOOTER TỔNG CỘNG CHUẨN MISA -->
        <div class="misa-footer-summary">
            <div>Số dòng = <span id="lblSoDong"><?= count($hoa_dons_selected) ?></span></div>
            <div class="text-right">
                Tổng cộng thực thu: <span id="lblTongTien" class="font-mono fs-6 text-primary"><?= number_format($tong_tien_du_kien, 0, ',', '.') ?></span> VNĐ
            </div>
        </div>
    </form>
</div>

<script>
    const fmt = new Intl.NumberFormat('vi-VN');

    document.addEventListener('DOMContentLoaded', function() {
        const selNopVao = document.getElementById('selectNopVaoTk');
        if (selNopVao) capNhatTenNganHangNoiBo(selNopVao);
    });

    function capNhatTenNganHangNoiBo(selectEl) {
        const selectedOpt = selectEl.options[selectEl.selectedIndex];
        const bankName = selectedOpt ? selectedOpt.getAttribute('data-bankname') : '';
        document.getElementById('txtTenNganHangNoiBo').value = bankName || 'Ngân hàng thương mại';
    }

    function formatInputNumber(input) {
        let val = input.value.replace(/[^0-9]/g, '');
        let num = parseFloat(val) || 0;
        input.value = fmt.format(num);
    }

    // THUẬT TOÁN TỰ ĐỘNG PHÂN BỔ TIỀN THU FIFO
    function chayPhanBoFIFO() {
        let txtVal = document.getElementById('txtTongTienThucNhan').value.replace(/[^0-9]/g, '');
        let soTienConLai = parseFloat(txtVal) || 0;

        if (soTienConLai <= 0) return alert('Vui lòng nhập Số tiền thực nhận lớn hơn 0 đ!');

        document.querySelectorAll('#gridChiTietThu tr[data-hd-id]').forEach(tr => {
            let inputSoTien = tr.querySelector('.grid-sotien');
            let maxNoOfRow = parseFloat(inputSoTien.getAttribute('data-max-no')) || 0;

            if (soTienConLai >= maxNoOfRow) {
                inputSoTien.setAttribute('data-raw', maxNoOfRow);
                inputSoTien.value = fmt.format(maxNoOfRow);
                soTienConLai -= maxNoOfRow;
            } else if (soTienConLai > 0) {
                inputSoTien.setAttribute('data-raw', soTienConLai);
                inputSoTien.value = fmt.format(soTienConLai);
                soTienConLai = 0;
            } else {
                inputSoTien.setAttribute('data-raw', 0);
                inputSoTien.value = '0';
            }
        });

        capNhatTongFooter();
    }

    function capNhatSoTienFormat(input) {
        let val = input.value.replace(/[^0-9]/g, '');
        let num = parseFloat(val) || 0;
        let maxNo = parseFloat(input.getAttribute('data-max-no')) || num;

        if (num > maxNo) {
            alert(`Số tiền thu không được vượt quá số dư nợ của hóa đơn (${fmt.format(maxNo)} đ)!`);
            num = maxNo;
        }

        input.setAttribute('data-raw', num);
        input.value = fmt.format(num);
        capNhatTongFooter();
    }

    function capNhatTongFooter() {
        let tong = 0;
        document.querySelectorAll('.grid-sotien').forEach(inp => {
            tong += parseFloat(inp.getAttribute('data-raw')) || 0;
        });
        document.getElementById('lblTongTien').innerText = fmt.format(tong);
    }

    function thucHienGhiSo() {
        const rows = document.querySelectorAll('#gridChiTietThu tr[data-hd-id]');
        if(rows.length === 0) return alert('Chưa có hóa đơn nào để ghi sổ!');

        let payloadDetails = [];
        rows.forEach(tr => {
            let st = parseFloat(tr.querySelector('.grid-sotien').getAttribute('data-raw')) || 0;
            if (st > 0) {
                payloadDetails.push({
                    hoa_don_id: tr.getAttribute('data-hd-id'),
                    so_chung_tu_goc: tr.getAttribute('data-so-ct-goc') || '',
                    so_hoa_don: tr.getAttribute('data-so-hd') || '',
                    dien_giai: tr.querySelector('.grid-diengiai').value,
                    tk_no: tr.querySelector('.grid-tk-no').value,
                    tk_co: tr.querySelector('.grid-tk-co').value,
                    so_tien: st,
                    khoan_muc_cp: tr.querySelector('.grid-kmcp').value,
                    muc_thu_chi: tr.querySelector('.grid-mucthuchi').value,
                    don_vi: tr.querySelector('.grid-donvi').value
                });
            }
        });

        if (payloadDetails.length === 0) return alert('Tổng số tiền thu phân bổ đang bằng 0 đ! Vui lòng nhập hoặc phân bổ tiền thu.');

        const postData = {
            ma_kh: document.getElementById('txtMaKh').value,
            so_chung_tu: document.getElementById('txtSoChungTu').value,
            ngay_thu: document.getElementById('txtNgayThu').value,
            ly_do_thu: document.getElementById('txtLyDoThu').value,
            tk_ngan_hang_doi_tac: document.getElementById('selectTkDoiTac').value,
            tk_ngan_hang_nop_vao: document.getElementById('selectNopVaoTk').value,
            chi_tiet: payloadDetails
        };

        if(!confirm(`Xác nhận ghi sổ hạch toán thu tiền cho chứng từ này?`)) return;

        const btn = document.getElementById('btnGhiSo');
        btn.disabled = true;

        fetch('api_luu_phieu_thu.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(postData)
        })
        .then(async response => {
            const text = await response.text();
            try { return JSON.parse(text); } 
            catch (err) { throw new Error("Lỗi Server:\n" + text); }
        })
        .then(res => {
            if(res.success) {
                alert('Ghi sổ thu tiền thành công! Đã lưu nhật ký chứng từ và cập nhật trừ nợ công nợ.');
                window.location.href = 'danh_sach_no.php';
            } else {
                alert('Lỗi ghi sổ: ' + res.message);
                btn.disabled = false;
            }
        })
        .catch(err => {
            alert("Lỗi kết nối máy chủ hạch toán!\n" + err.message);
            btn.disabled = false;
        });
    }
</script>
</body>
</html>