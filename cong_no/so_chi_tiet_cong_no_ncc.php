<?php
/**
 * AMIBOND ERP - Phân hệ Kế toán Công nợ Phải Trả
 * File: so_chi_tiet_cong_no_ncc.php
 * Chức năng: Sổ Chi Tiết Công Nợ Phải Trả Nhà Cung Cấp (TK 331)
 * Cập nhật: Tính dư nợ lũy kế dòng tiền realtime, xem chi tiết chứng từ & hỗ trợ in ấn A4
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }

// ==========================================
// API AJAX NỘI BỘ: LẤY CHI TIẾT LỊCH SỬ CHI TIỀN CỦA CHỨNG TỪ
// ==========================================
if (isset($_GET['action']) && $_GET['action'] === 'get_payment_history_ncc') {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $so_chung_tu = trim($_GET['so_chung_tu'] ?? '');
    $ma_ncc      = trim($_GET['ma_ncc'] ?? '');

    if (empty($so_chung_tu) || empty($ma_ncc)) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        // SQL Lọc tất cả các phiếu CHI TIỀN / UNC liên quan đến chứng từ mua hàng này
        $sql = "SELECT 
                    ct.id,
                    ct.ngay_hach_toan,
                    ct.so_chung_tu AS so_phieu_chi,
                    ct.dien_giai,
                    ct.ps_no AS so_tien_chi,
                    COALESCE(nk.tk_ngan_hang, '1121') AS tk_ngan_hang
                FROM so_chi_tiet_cong_no ct
                LEFT JOIN so_nhat_ky_ngan_hang nk ON ct.so_chung_tu = nk.so_chung_tu
                WHERE ct.ps_no > 0 
                  AND ct.loai_doi_tuong = 'NCC'
                  AND CONVERT(TRIM(ct.ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4)
                  AND (ct.so_chung_tu = ? OR ct.dien_giai LIKE ?)
                ORDER BY ct.ngay_hach_toan ASC, ct.id ASC";

        $stmt = $pdo->prepare($sql);
        $key = "%" . $so_chung_tu . "%";
        $stmt->execute([$ma_ncc, $so_chung_tu, $key]);
        $history = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        echo json_encode($history, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 1. KHỞI TẠO BỘ LỌC TÌM KIẾM
// ==========================================
$ma_ncc     = trim($_GET['ma_ncc'] ?? '');
$from_date  = $_GET['from_date'] ?? date('Y-01-01'); // Mặc định đầu năm
$to_date    = $_GET['to_date'] ?? date('Y-m-d');

// Lấy danh sách toàn bộ Nhà Cung Cấp để render vào Dropdown Select2
$sql_ncc_list = "SELECT ma_kh AS ma_ncc, ten_khach_hang AS ten_ncc 
                 FROM danh_muc_khach_hang 
                 WHERE (is_nha_cung_cap = 1 OR ma_kh LIKE 'NCC%') 
                 ORDER BY ten_khach_hang ASC";
$ncc_list = $pdo->query($sql_ncc_list)->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Thông tin Nhà Cung Cấp hiện tại được chọn (Đã bỏ các cột không tồn tại)
$info_ncc = null;
if (!empty($ma_ncc)) {
    $stmt_info = $pdo->prepare("SELECT 
                                    ma_kh AS ma_ncc, 
                                    ten_khach_hang AS ten_ncc, 
                                    dia_chi_dkkd, 
                                    COALESCE(loai_dieu_khoan, 'THEO_NGAY') AS loai_dieu_khoan, 
                                    COALESCE(so_ngay_no, 30) AS so_ngay_no 
                                FROM danh_muc_khach_hang 
                                WHERE CONVERT(TRIM(ma_kh) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) 
                                LIMIT 1");
    $stmt_info->execute([$ma_ncc]);
    $info_ncc = $stmt_info->fetch(PDO::FETCH_ASSOC);

    // Gán mã số thuế mặc định nếu bảng chưa có cột mst
    if ($info_ncc) {
        $info_ncc['mst'] = $info_ncc['mst'] ?? '---';
    }
}

// ==========================================
// 2. TÍNH SỐ DƯ ĐẦU KỲ VÀ TẢI PHÁT SINH TRONG KỲ
// ==========================================
$no_dau_ky_goc = 0;
$ps_co_truoc_ky = 0;
$ps_no_truoc_ky = 0;
$so_du_dau_ky_calc = 0;
$phat_sinh_rows = [];

if (!empty($ma_ncc)) {
    // A. Lấy số dư đầu kỳ hệ thống từ so_du_cong_no
    $stmt_sd = $pdo->prepare("SELECT COALESCE(SUM(so_du_dau_ky), 0) FROM so_du_cong_no WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) AND loai_doi_tuong = 'NCC'");
    $stmt_sd->execute([$ma_ncc]);
    $no_dau_ky_goc = (float)($stmt_sd->fetchColumn() ?: 0);

    // B. Tính tổng phát sinh trước khoảng thời gian lọc (để lũy kế số dư đầu kỳ)
    if (!empty($from_date)) {
        $stmt_pre = $pdo->prepare("SELECT SUM(ps_co) AS tong_co, SUM(ps_no) AS tong_no FROM so_chi_tiet_cong_no WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) AND loai_doi_tuong = 'NCC' AND ngay_hach_toan < ?");
        $stmt_pre->execute([$ma_ncc, $from_date]);
        $pre_row = $stmt_pre->fetch(PDO::FETCH_ASSOC);
        $ps_co_truoc_ky = (float)($pre_row['tong_co'] ?? 0);
        $ps_no_truoc_ky = (float)($pre_row['tong_no'] ?? 0);
    }

    $so_du_dau_ky_calc = $no_dau_ky_goc + $ps_co_truoc_ky - $ps_no_truoc_ky;

    // C. Truy vấn tất cả phát sinh CÓ (Mua hàng) & NỢ (Thanh toán) trong khoảng thời gian lọc
    $sql_ps = "SELECT 
                    id, 
                    ngay_hach_toan, 
                    ngay_chung_tu, 
                    so_chung_tu, 
                    dien_giai, 
                    ps_no, 
                    ps_co 
               FROM so_chi_tiet_cong_no 
               WHERE CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4) 
                 AND loai_doi_tuong = 'NCC'";

    $params_ps = [$ma_ncc];
    if (!empty($from_date)) {
        $sql_ps .= " AND ngay_hach_toan >= ?";
        $params_ps[] = $from_date;
    }
    if (!empty($to_date)) {
        $sql_ps .= " AND ngay_hach_toan <= ?";
        $params_ps[] = $to_date;
    }

    $sql_ps .= " ORDER BY ngay_hach_toan ASC, id ASC";
    $stmt_ps = $pdo->prepare($sql_ps);
    $stmt_ps->execute($params_ps);
    $phat_sinh_rows = $stmt_ps->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sổ Chi Tiết Công Nợ NCC (TK 331) | AMIBOND ERP</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- CSS Select2 -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />

    <style>
        :root { --ami-navy: #1e293b; --ami-blue: #0284c7; --ami-green: #059669; --ami-red: #dc2626; }
        body { background: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 25px; }
        
        .toolbar-box { background: #fff; padding: 18px 22px; border-radius: 12px; border: 1px solid #e2e8f0; margin-bottom: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .card-kpi { background: #fff; border-radius: 10px; border: 1px solid #e2e8f0; padding: 14px 18px; transition: all 0.2s; }
        .card-kpi:hover { transform: translateY(-2px); box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); }
        
        .main-card { background: #fff; border: 1px solid #cbd5e1; border-radius: 10px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); overflow: hidden; }
        .card-header-bar { background: var(--ami-navy); color: #fff; padding: 15px 20px; display: flex; justify-content: space-between; align-items: center; }
        
        table.table-so { width: 100%; border-collapse: collapse; font-size: 13px; }
        table.table-so thead th { background: #f1f5f9; color: #475569; font-weight: 800; text-transform: uppercase; border: 1px solid #cbd5e1; padding: 10px; font-size: 11.5px; }
        table.table-so td { border: 1px solid #e2e8f0; padding: 8px 10px; vertical-align: middle; }
        
        .font-mono { font-family: 'Consolas', 'Monaco', monospace; }
        .bg-subtotal { background-color: #f8fafc; font-weight: 700; }
        .bg-total { background-color: #f1f5f9; font-weight: 800; font-size: 13.5px; }

        /* Style Print khổ A4 Ngang */
        @media print {
            .no-print, .sidebar, header { display: none !important; }
            .main-content { margin-left: 0 !important; padding: 0 !important; }
            body { background: #fff; font-size: 12px; }
            .main-card { border: none !important; box-shadow: none !important; }
            .card-header-bar { background: none !important; color: #000 !important; padding: 0 !important; margin-bottom: 15px; }
            .table-so th { background: #eee !important; color: #000 !important; }
        }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        
        <!-- HEADER TRANG & TÁC VỤ -->
        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <div>
                <h4 class="fw-bold text-dark mb-0"><i class="fa-solid fa-book-bookmark text-primary me-2"></i>SỔ CHI TIẾT CÔNG NỢ PHẢI TRẢ NCC (TK 331)</h4>
                <small class="text-muted">Theo dõi lịch sử phát sinh mua hàng, chi trả tiền và số dư nợ lũy kế theo từng chứng từ</small>
            </div>
            <div class="d-flex gap-2">
                <button onclick="window.print()" class="btn btn-outline-secondary btn-sm fw-bold px-3">
                    <i class="fa-solid fa-print me-1"></i> In báo cáo A4
                </button>
                <a href="danh_sach_no_ncc.php" class="btn btn-outline-primary btn-sm fw-bold px-3">
                    <i class="fa-solid fa-list me-1"></i> Bảng tổng hợp công nợ
                </a>
            </div>
        </div>

        <!-- BỘ LỌC TÌM KIẾM NHÀ CUNG CẤP & THỜI GIAN -->
        <div class="toolbar-box no-print">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label fw-bold small text-muted mb-1"><i class="fa-solid fa-building me-1"></i> Chọn Nhà Cung Cấp (TK 331):</label>
                    <select name="ma_ncc" class="form-select select2-ncc" required>
                        <option value="">-- Gõ tên hoặc Mã NCC để tìm kiếm --</option>
                        <?php foreach ($ncc_list as $n): ?>
                            <option value="<?= htmlspecialchars($n['ma_ncc']) ?>" <?= $ma_ncc === $n['ma_ncc'] ? 'selected' : '' ?>>
                                [<?= htmlspecialchars($n['ma_ncc']) ?>] - <?= htmlspecialchars($n['ten_ncc']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted mb-1"><i class="fa-solid fa-calendar-day me-1"></i> Từ ngày:</label>
                    <input type="date" name="from_date" class="form-control form-control-sm" value="<?= htmlspecialchars($from_date) ?>">
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted mb-1"><i class="fa-solid fa-calendar-check me-1"></i> Đến ngày:</label>
                    <input type="date" name="to_date" class="form-control form-control-sm" value="<?= htmlspecialchars($to_date) ?>">
                </div>

                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold"><i class="fa-solid fa-filter me-1"></i> Xem sổ chi tiết</button>
                    <a href="so_chi_tiet_cong_no_ncc.php" class="btn btn-light btn-sm fw-bold border"><i class="fa-solid fa-rotate-left"></i></a>
                </div>
            </form>
        </div>

        <?php if (!empty($ma_ncc) && $info_ncc): ?>
            <!-- KHU VỰC THỐNG KÊ KPI CÔNG NỢ CHI TIẾT -->
            <?php 
                $tong_ps_co_trong_ky = 0;
                $tong_ps_no_trong_ky = 0;
                foreach ($phat_sinh_rows as $r) {
                    $tong_ps_co_trong_ky += (float)$r['ps_co'];
                    $tong_ps_no_trong_ky += (float)$r['ps_no'];
                }
                $so_du_cuoi_ky_calc = $so_du_dau_ky_calc + $tong_ps_co_trong_ky - $tong_ps_no_trong_ky;
            ?>
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="card-kpi border-start border-4 border-secondary">
                        <small class="text-muted fw-bold text-uppercase">Dư nợ đầu kỳ</small>
                        <div class="fs-5 fw-bold text-dark font-mono mt-1"><?= number_format($so_du_dau_ky_calc) ?> đ</div>
                        <small class="text-muted">Tính đến <?= date('d/m/Y', strtotime($from_date)) ?></small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card-kpi border-start border-4 border-primary">
                        <small class="text-muted fw-bold text-uppercase">Mua trong kỳ (CÓ 331)</small>
                        <div class="fs-5 fw-bold text-primary font-mono mt-1">+<?= number_format($tong_ps_co_trong_ky) ?> đ</div>
                        <small class="text-muted">Phát sinh tăng nợ NCC</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card-kpi border-start border-4 border-success">
                        <small class="text-muted fw-bold text-uppercase">Đã trả trong kỳ (NỢ 331)</small>
                        <div class="fs-5 fw-bold text-success font-mono mt-1">-<?= number_format($tong_ps_no_trong_ky) ?> đ</div>
                        <small class="text-muted">Phát sinh giảm nợ NCC</small>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card-kpi border-start border-4 border-danger">
                        <small class="text-danger fw-bold text-uppercase">Dư nợ cuối kỳ phải trả</small>
                        <div class="fs-5 fw-bold text-danger font-mono mt-1"><?= number_format($so_du_cuoi_ky_calc) ?> đ</div>
                        <small class="text-danger fw-semibold">Tính đến <?= date('d/m/Y', strtotime($to_date)) ?></small>
                    </div>
                </div>
            </div>

            <!-- BẢNG SỔ CHI TIẾT CÔNG NỢ PHẢI TRẢ (MASTER GRID) -->
            <div class="main-card">
                <div class="card-header-bar">
                    <div>
                        <h6 class="fw-bold text-white mb-0 text-uppercase"><i class="fa-solid fa-file-invoice me-2"></i>SỔ CHI TIẾT CÔNG NỢ THỜI GIAN từ <?= date('d/m/Y', strtotime($from_date)) ?> ĐẾN <?= date('d/m/Y', strtotime($to_date)) ?></h6>
                        <small class="opacity-75">Đối tác: [<?= htmlspecialchars($info_ncc['ma_ncc']) ?>] - <?= htmlspecialchars($info_ncc['ten_ncc']) ?></small>
                    </div>
                    <a href="thanh_toan_ncc.php?ma_ncc=<?= urlencode($ma_ncc) ?>" class="btn btn-success btn-sm fw-bold no-print">
                        <i class="fa-solid fa-hand-holding-dollar me-1"></i> Lập phiếu chi trả tiền
                    </a>
                </div>

                <div class="p-3 bg-light border-bottom">
                    <div class="row text-sm">
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Nhà cung cấp:</strong> <?= htmlspecialchars($info_ncc['ten_ncc']) ?></p>
                            <p class="mb-0"><strong>Địa chỉ ĐKKD:</strong> <?= htmlspecialchars($info_ncc['dia_chi_dkkd'] ?: 'Chưa cập nhật') ?></p>
                        </div>
                        <div class="col-md-6 text-md-end">
                            <p class="mb-1"><strong>Mã số thuế:</strong> <?= htmlspecialchars($info_ncc['mst'] ?: '---') ?></p>
                            <p class="mb-0"><strong>Điều khoản công nợ:</strong> <span class="badge bg-info text-dark"><?= htmlspecialchars($info_ncc['loai_dieu_khoan']) ?> (<?= (int)$info_ncc['so_ngay_no'] ?> ngày)</span></p>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table-so text-center mb-0">
                        <thead>
                            <tr>
                                <th style="width: 10%;">Ngày HT</th>
                                <th style="width: 10%;">Ngày CT</th>
                                <th style="width: 13%;">Số Chứng Từ</th>
                                <th>Diễn Giải Nội Dung Giao Dịch</th>
                                <th style="width: 14%;" class="text-end">Phát Sinh Mua (CÓ)</th>
                                <th style="width: 14%;" class="text-end">Phát Sinh Trả (NỢ)</th>
                                <th style="width: 15%;" class="text-end">Số Dư Nợ Lũy Kế</th>
                                <th style="width: 7%;" class="no-print">Tác vụ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- DÒNG SỐ DƯ ĐẦU KỲ -->
                            <tr class="bg-subtotal">
                                <td class="font-mono text-muted"><?= date('d/m/Y', strtotime($from_date)) ?></td>
                                <td class="font-mono text-muted">-</td>
                                <td class="font-mono text-muted">-</td>
                                <td class="text-start fw-bold text-dark">SỐ DƯ ĐẦU KỲ TÍNH ĐẾN NGÀY <?= date('d/m/Y', strtotime($from_date)) ?></td>
                                <td class="text-end font-mono text-muted">-</td>
                                <td class="text-end font-mono text-muted">-</td>
                                <td class="text-end font-mono fw-bold text-dark"><?= number_format($so_du_dau_ky_calc) ?> đ</td>
                                <td class="no-print">-</td>
                            </tr>

                            <!-- DÒNG PHÁT SINH TRONG KỲ -->
                            <?php 
                            if (empty($phat_sinh_rows)): 
                            ?>
                                <tr>
                                    <td colspan="8" class="text-muted py-4">Không có phát sinh giao dịch công nợ nào trong khoảng thời gian được chọn.</td>
                                </tr>
                            <?php 
                            else: 
                                $du_no_luy_ke = $so_du_dau_ky_calc;
                                foreach ($phat_sinh_rows as $row):
                                    $ps_co = (float)$row['ps_co'];
                                    $ps_no = (float)$row['ps_no'];
                                    $du_no_luy_ke += ($ps_co - $ps_no);
                                    
                                    $isPurchase = $ps_co > 0;
                            ?>
                                <tr>
                                    <td class="font-mono text-muted"><?= date('d/m/Y', strtotime($row['ngay_hach_toan'])) ?></td>
                                    <td class="font-mono text-muted"><?= date('d/m/Y', strtotime($row['ngay_chung_tu'])) ?></td>
                                    <td class="fw-bold font-mono <?= $isPurchase ? 'text-primary' : 'text-success' ?>">
                                        <?= htmlspecialchars($row['so_chung_tu']) ?>
                                    </td>
                                    <td class="text-start"><?= htmlspecialchars($row['dien_giai']) ?></td>
                                    <td class="text-end font-mono fw-bold text-primary">
                                        <?= $ps_co > 0 ? '+' . number_format($ps_co) : '-' ?>
                                    </td>
                                    <td class="text-end font-mono fw-bold text-success">
                                        <?= $ps_no > 0 ? '-' . number_format($ps_no) : '-' ?>
                                    </td>
                                    <td class="text-end font-mono fw-bold <?= $du_no_luy_ke > 0 ? 'text-danger' : 'text-dark' ?>">
                                        <?= number_format($du_no_luy_ke) ?> đ
                                    </td>
                                    <td class="no-print">
                                        <?php if ($isPurchase): ?>
                                            <button type="button" class="btn btn-sm btn-outline-info py-0 px-2 fw-bold" 
                                                    title="Xem các đợt đã thanh toán cho chứng từ này"
                                                    onclick="xemLichSuChiTien('<?= htmlspecialchars($row['so_chung_tu']) ?>', '<?= htmlspecialchars($ma_ncc) ?>', <?= $ps_co ?>)">
                                                <i class="fa-solid fa-clock-rotate-left"></i>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php 
                                endforeach; 
                            endif; 
                            ?>

                            <!-- DÒNG TỔNG CỘNG PHÁT SINH VÀ CỦA KỲ -->
                            <tr class="bg-total">
                                <td colspan="4" class="text-end text-uppercase">TỔNG PHÁT SINH TRONG KỲ & CỦA KỲ:</td>
                                <td class="text-end font-mono text-primary">+<?= number_format($tong_ps_co_trong_ky) ?> đ</td>
                                <td class="text-end font-mono text-success">-<?= number_format($tong_ps_no_trong_ky) ?> đ</td>
                                <td class="text-end font-mono text-danger fs-6"><?= number_format($so_du_cuoi_ky_calc) ?> đ</td>
                                <td class="no-print"></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="main-card p-5 text-center text-muted">
                <i class="fa-solid fa-file-invoice fa-3x mb-3 text-secondary"></i>
                <h5>Vui lòng chọn Nhà Cung Cấp phía trên để xem Sổ chi tiết công nợ</h5>
                <p class="small text-muted mb-0">Hệ thống sẽ tổng hợp dòng tiền lũy kế, chi tiết các hóa đơn và các lượt thanh toán theo thời gian realtime.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- MODAL POPUP XEM LỊCH SỬ CHI TIỀN CHỨNG TỪ MUA HÀNG -->
    <div class="modal fade" id="modalLichSuChi" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 12px; overflow: hidden;">
                <div class="modal-header bg-dark text-white py-3">
                    <h6 class="modal-title fw-bold" id="modalTitleChi"><i class="fa-solid fa-receipt me-2 text-warning"></i>LỊCH SỬ THANH TOÁN CHỨNG TỪ MUA HÀNG</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="table-responsive border rounded-3">
                        <table class="table table-hover table-striped align-middle text-center mb-0" style="font-size: 13px;">
                            <thead class="bg-secondary-subtle">
                                <tr>
                                    <th style="width: 8%;">Lần</th>
                                    <th style="width: 18%;">Ngày chi</th>
                                    <th style="width: 20%;">Số Phiếu chi / UNC</th>
                                    <th style="width: 16%;">Hình thức</th>
                                    <th class="text-start">Diễn giải / Ghi chú</th>
                                    <th style="width: 20%;" class="text-end">Số tiền chi</th>
                                </tr>
                            </thead>
                            <tbody id="modalHistoryBodyChi">
                                <!-- Render Dữ liệu AJAX -->
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm fw-bold px-3" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        const fmt = new Intl.NumberFormat('vi-VN');

        $(document).ready(function() {
            $('.select2-ncc').select2({
                theme: 'bootstrap-5',
                placeholder: '-- Gõ tên hoặc Mã NCC để tìm kiếm --',
                allowClear: true,
                width: '100%'
            });
        });

        function xemLichSuChiTien(soChungTu, maNcc, giatriGoc) {
            document.getElementById('modalTitleChi').innerHTML = `<i class="fa-solid fa-receipt me-2 text-warning"></i> LỊCH SỬ CHI TIỀN CHỨNG TỪ MUA HÀNG: ${soChungTu}`;
            const tbody = document.getElementById('modalHistoryBodyChi');
            tbody.innerHTML = '<tr><td colspan="6" class="py-3 text-center text-primary"><i class="fa-solid fa-spinner fa-spin me-2"></i> Đang tải danh sách các đợt chi trả...</td></tr>';

            let myModal = new bootstrap.Modal(document.getElementById('modalLichSuChi'));
            myModal.show();

            fetch(`?action=get_payment_history_ncc&so_chung_tu=${encodeURIComponent(soChungTu)}&ma_ncc=${encodeURIComponent(maNcc)}`)
                .then(r => r.json())
                .then(data => {
                    tbody.innerHTML = '';
                    if (!Array.isArray(data) || data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="6" class="py-3 text-muted">Chưa có giao dịch chi trả tiền nào cho chứng từ này. (Hiện đang còn nợ đủ)</td></tr>';
                        return;
                    }

                    let lanChi = 1;
                    data.forEach(item => {
                        let soTienChi = parseFloat(item.so_tien_chi) || 0;
                        let hinhThucBadges = (item.tk_ngan_hang === '1121') 
                            ? '<span class="badge bg-primary-subtle text-primary">🏦 Chuyển khoản</span>' 
                            : '<span class="badge bg-success-subtle text-success">💵 Tiền mặt</span>';

                        tbody.innerHTML += `
                            <tr>
                                <td class="fw-bold text-muted">${lanChi++}</td>
                                <td class="font-mono text-muted">${item.ngay_hach_toan}</td>
                                <td class="fw-bold font-mono text-primary">${item.so_phieu_chi}</td>
                                <td>${hinhThucBadges}</td>
                                <td class="text-start">${item.dien_giai || 'Chi trả tiền nhà cung cấp'}</td>
                                <td class="text-end font-mono fw-bold text-success">-${fmt.format(soTienChi)} đ</td>
                            </tr>
                        `;
                    });
                })
                .catch(err => {
                    tbody.innerHTML = '<tr><td colspan="6" class="py-3 text-danger">Lỗi không thể tải lịch sử thanh toán!</td></tr>';
                });
        }
    </script>
</body>
</html>