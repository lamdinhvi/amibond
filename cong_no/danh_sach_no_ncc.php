<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Báo Cáo & Quản Lý Tổng Hợp Công Nợ Phải Trả Nhà Cung Cấp (TK 331 - MISA Style)
 * Cập nhật: Bổ sung thanh tìm kiếm nhanh (filter) trực tiếp trên từng cột của cả 2 bảng.
 */
require_once '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename(__FILE__);

// Tự động kiểm tra và bổ sung các cột cần thiết trong danh_muc_khach_hang nếu thiếu
try {
    $colsToCheck = ['ma_so_thue', 'dien_thoai', 'nguoi_lien_he', 'tinh_thanh_pho', 'quan_huyen', 'loai_dieu_khoan', 'so_ngay_no', 'ngay_chot_so', 'so_ngay_gia_han'];
    foreach ($colsToCheck as $col) {
        $chk = $pdo->query("SHOW COLUMNS FROM danh_muc_khach_hang LIKE '$col'");
        if ($chk->rowCount() == 0) {
            if ($col === 'loai_dieu_khoan') {
                $pdo->exec("ALTER TABLE danh_muc_khach_hang ADD COLUMN loai_dieu_khoan VARCHAR(50) DEFAULT 'THEO_NGAY'");
            } elseif (in_array($col, ['so_ngay_no', 'ngay_chot_so', 'so_ngay_gia_han'])) {
                $pdo->exec("ALTER TABLE danh_muc_khach_hang ADD COLUMN $col INT DEFAULT 0");
            } else {
                $pdo->exec("ALTER TABLE danh_muc_khach_hang ADD COLUMN $col VARCHAR(255) NULL");
            }
        }
    }
} catch (Exception $e) {
    // Bỏ qua nếu đã tồn tại
}

// ==========================================
// 1. ENDPOINT AJAX: LẤY CHI TIẾT HÓA ĐƠN / CHỨNG TỪ THEO MÃ NCC
// ==========================================
if (isset($_GET['action']) && $_GET['action'] === 'get_ncc_detail_invoices') {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $ma_ncc = trim($_GET['ma_ncc'] ?? '');
    if (empty($ma_ncc)) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        $sql = "SELECT 
                    ngay_hach_toan,
                    ngay_chung_tu,
                    so_chung_tu,
                    ngay_hoa_don,
                    so_hoa_don,
                    dien_giai,
                    ps_co AS phai_tra_theo_hd,
                    ps_no AS da_tra_giam_tru
                FROM so_chi_tiet_cong_no
                WHERE (CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4))
                  AND loai_doi_tuong = 'NCC'
                ORDER BY ngay_hach_toan ASC, id ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ma_ncc]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $running_balance = 0;
        $result = [];
        foreach ($rows as $r) {
            $phai_tra = (float)$r['phai_tra_theo_hd'];
            $da_tra = (float)$r['da_tra_giam_tru'];
            $running_balance += ($phai_tra - $da_tra);

            $result[] = [
                'ngay_hach_toan' => $r['ngay_hach_toan'] ? date('d/m/Y', strtotime($r['ngay_hach_toan'])) : '',
                'ngay_chung_tu' => $r['ngay_chung_tu'] ? date('d/m/Y', strtotime($r['ngay_chung_tu'])) : '',
                'so_chung_tu' => $r['so_chung_tu'],
                'ngay_hoa_don' => $r['ngay_hoa_don'] ? date('d/m/Y', strtotime($r['ngay_hoa_don'])) : '',
                'so_hoa_don' => $r['so_hoa_don'],
                'dien_giai' => $r['dien_giai'],
                'phai_tra_theo_hd' => $phai_tra,
                'da_tra_giam_tru' => $da_tra,
                'so_con_phai_tra' => $running_balance
            ];
        }

        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ==========================================
// 2. BỘ LỌC TÌM KIẾM & TỔNG HỢP DANH SÁCH NCC
// ==========================================
$search_keyword = trim($_GET['search'] ?? '');
$filter_status  = $_GET['status'] ?? 'all';
$from_date      = $_GET['from_date'] ?? '';
$to_date        = $_GET['to_date'] ?? date('Y-m-d');

// Truy vấn quét toàn bộ danh sách nhà cung cấp trực tiếp từ sổ chi tiết công nợ và lấy đúng tên từ danh mục
$sql_ncc = "SELECT DISTINCT 
                sc.ma_doi_tuong AS ma_ncc, 
                COALESCE(NULLIF(kh.ten_khach_hang, ''), sc.ma_doi_tuong) AS ten_ncc, 
                kh.dia_chi_dkkd AS dia_chi,
                kh.ma_so_thue,
                kh.dien_thoai,
                kh.nguoi_lien_he,
                kh.tinh_thanh_pho,
                kh.quan_huyen,
                COALESCE(kh.loai_dieu_khoan, 'THEO_NGAY') AS loai_dieu_khoan,
                COALESCE(kh.so_ngay_no, 30) AS so_ngay_no,
                COALESCE(kh.ngay_chot_so, 25) AS ngay_chot_so,
                COALESCE(kh.so_ngay_gia_han, 0) AS so_ngay_gia_han
            FROM so_chi_tiet_cong_no sc
            LEFT JOIN danh_muc_khach_hang kh ON CONVERT(TRIM(sc.ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(kh.ma_kh) USING utf8mb4) 
                 OR CONVERT(TRIM(sc.ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(kh.ten_khach_hang) USING utf8mb4)
            WHERE sc.loai_doi_tuong = 'NCC' AND sc.ma_doi_tuong IS NOT NULL AND sc.ma_doi_tuong != ''";

$params_ncc = [];
if (!empty($search_keyword)) {
    $sql_ncc .= " AND (sc.ma_doi_tuong LIKE ? OR kh.ten_khach_hang LIKE ? OR kh.ma_so_thue LIKE ?)";
    $params_ncc[] = "%{$search_keyword}%";
    $params_ncc[] = "%{$search_keyword}%";
    $params_ncc[] = "%{$search_keyword}%";
}
$sql_ncc .= " GROUP BY sc.ma_doi_tuong ORDER BY sc.ma_doi_tuong ASC";

$stmt_ncc = $pdo->prepare($sql_ncc);
$stmt_ncc->execute($params_ncc);
$raw_suppliers = $stmt_ncc->fetchAll(PDO::FETCH_ASSOC) ?: [];

$suppliers_data = [];
$sum_phai_tra_hd = 0;
$sum_tra_truoc = 0;
$sum_con_phai_tra = 0;

foreach ($raw_suppliers as $ncc) {
    $ma_ncc = $ncc['ma_ncc'];
    if (empty($ma_ncc)) continue;

    // Lấy số dư đầu kỳ từ bảng so_du_cong_no
    $sql_sd = "SELECT COALESCE(SUM(so_du_dau_ky), 0) FROM so_du_cong_no 
               WHERE (CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4))
                 AND loai_doi_tuong = 'NCC'";
    $stmt_sd = $pdo->prepare($sql_sd);
    $stmt_sd->execute([$ma_ncc]);
    $no_dau_ky = (float)($stmt_sd->fetchColumn() ?: 0);

    // Lấy phát sinh trong kỳ từ bảng so_chi_tiet_cong_no
    $sql_ps = "SELECT SUM(ps_co) AS ps_co, SUM(ps_no) AS ps_no 
               FROM so_chi_tiet_cong_no 
               WHERE (CONVERT(TRIM(ma_doi_tuong) USING utf8mb4) = CONVERT(TRIM(?) USING utf8mb4))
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

    $stmt_ps = $pdo->prepare($sql_ps);
    $stmt_ps->execute($params_ps);
    $ps_row = $stmt_ps->fetch(PDO::FETCH_ASSOC);

    $tong_ps_co = (float)($ps_row['ps_co'] ?? 0); // Mua hàng tăng nợ (Có 331)
    $tong_ps_no = (float)($ps_row['ps_no'] ?? 0); // Trả tiền giảm nợ (Nợ 331)

    $du_no_cuoi_ky = $no_dau_ky + $tong_ps_co - $tong_ps_no;

    $so_con_phai_tra_hd = $du_no_cuoi_ky > 0 ? $du_no_cuoi_ky : 0;
    $so_tra_truoc = $du_no_cuoi_ky < 0 ? abs($du_no_cuoi_ky) : 0;

    if ($filter_status === 'has_balance' && abs($du_no_cuoi_ky) <= 1000) continue;

    $sum_phai_tra_hd += $so_con_phai_tra_hd;
    $sum_tra_truoc += $so_tra_truoc;
    $sum_con_phai_tra += $du_no_cuoi_ky;

    $suppliers_data[] = [
        'ma_ncc' => $ma_ncc,
        'ten_ncc' => $ncc['ten_ncc'] ?? '',
        'dia_chi' => $ncc['dia_chi'] ?? '',
        'ma_so_thue' => $ncc['ma_so_thue'] ?? '',
        'dien_thoai' => $ncc['dien_thoai'] ?? '',
        'nguoi_lien_he' => $ncc['nguoi_lien_he'] ?? '',
        'tinh_thanh_pho' => $ncc['tinh_thanh_pho'] ?? '',
        'quan_huyen' => $ncc['quan_huyen'] ?? '',
        'so_con_phai_tra_hd' => $so_con_phai_tra_hd,
        'so_tra_truoc' => $so_tra_truoc,
        'so_con_phai_tra' => $du_no_cuoi_ky
    ];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AMIBOND | Tổng Hợp Công Nợ Phải Trả Nhà Cung Cấp - MISA Style</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background-color: #e2e8f0; font-family: 'Inter', sans-serif; color: #1e293b; font-size: 13px; margin: 0; }
        .main-content { margin-left: 260px; padding: 15px; }
        .misa-toolbar { background: #f8fafc; border: 1px solid #cbd5e1; padding: 10px 15px; border-radius: 6px; display: flex; gap: 15px; align-items: center; flex-wrap: wrap; margin-bottom: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .misa-toolbar label { font-weight: 600; font-size: 12px; color: #475569; margin-right: 5px; }
        .misa-input { border: 1px solid #94a3b8; border-radius: 4px; padding: 4px 8px; font-size: 12.5px; background: #fff; }
        .misa-btn { background: linear-gradient(135deg, #0284c7, #2563eb); border: none; color: white; font-weight: 600; padding: 5px 15px; border-radius: 4px; font-size: 12.5px; cursor: pointer; }
        .misa-btn:hover { background: linear-gradient(135deg, #0369a1, #1d4ed8); }
        .grid-container { display: flex; flex-direction: column; gap: 10px; }
        .misa-card { background: #fff; border: 1px solid #cbd5e1; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); overflow: hidden; }
        .misa-grid-header { background: #e2e8f0; padding: 8px 12px; font-weight: 700; font-size: 12px; color: #334155; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #cbd5e1; }
        .table-misa { width: 100%; border-collapse: collapse; white-space: nowrap; }
        .table-misa th { background: #f1f5f9; color: #334155; font-size: 11.5px; font-weight: 700; text-transform: uppercase; padding: 7px 10px; border: 1px solid #cbd5e1; text-align: left; }
        .table-misa td { padding: 6px 10px; border: 1px solid #e2e8f0; font-size: 12.5px; }
        .table-misa tbody tr { cursor: pointer; }
        .table-misa tbody tr:hover { background: #e0f2fe !important; }
        .table-misa tbody tr.selected { background: #bae6fd !important; font-weight: 600; }
        .column-filter { width: 100%; padding: 2px 5px; font-size: 11px; border: 1px solid #cbd5e1; border-radius: 3px; background: #fff; font-weight: normal; }
        .font-mono { font-family: 'Consolas', monospace; }
        .table-scroll { max-height: 380px; overflow-y: auto; overflow-x: auto; background: #fff; }
        .table-scroll-bottom { max-height: 250px; overflow-y: auto; overflow-x: auto; background: #fff; }
        .misa-footer-row { background: #f8fafc; font-weight: 700; border-top: 2px solid #94a3b8; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>
        <?php if(file_exists('../top_subnav.php')) include_once '../top_subnav.php'; ?>

        <div class="misa-toolbar">
            <form method="GET" class="d-flex align-items-center gap-3 w-100 flex-wrap">
                <div>
                    <label>Đến ngày:</label>
                    <input type="date" name="to_date" class="misa-input" value="<?= htmlspecialchars($to_date) ?>">
                </div>
                <div>
                    <label>Chọn tài khoản:</label>
                    <input type="text" class="misa-input" value="331" readonly style="width: 70px; background: #f1f5f9;">
                </div>
                <div>
                    <label>Tìm kiếm chung:</label>
                    <input type="text" name="search" class="misa-input" placeholder="Mã, tên NCC, MST..." value="<?= htmlspecialchars($search_keyword) ?>" style="width: 200px;">
                </div>
                <button type="submit" class="misa-btn"><i class="bi bi-arrow-repeat me-1"></i> Lấy dữ liệu</button>
                <div class="ms-auto d-flex gap-2">
                    <a href="thanh_toan_ncc.php" class="btn btn-sm btn-success fw-bold"><i class="bi bi-cash-coin me-1"></i> Chi trả tiền NCC</a>
                </div>
            </form>
        </div>

        <div class="grid-container">
            <div class="misa-card">
                <div class="misa-grid-header">
                    <span><i class="bi bi-people-fill me-1 text-primary"></i> DANH SÁCH NHÀ CUNG CẤP & SỐ DƯ CÔNG NỢ (TK 331)</span>
                    <span class="badge bg-secondary font-mono" id="countSuppliersBadge">Tổng số: <?= count($suppliers_data) ?> đối tác</span>
                </div>
                <div class="table-scroll">
                    <table class="table-misa" id="tableSuppliers">
                        <thead>
                            <tr>
                                <th style="width: 4%;">STT</th>
                                <th style="width: 9%;">Mã nhà cung cấp</th>
                                <th style="width: 18%;">Tên nhà cung cấp</th>
                                <th style="width: 10%;" class="text-end">Số còn phải trả theo HĐ</th>
                                <th style="width: 10%;" class="text-end">Số trả trước/Giảm trừ</th>
                                <th style="width: 10%;" class="text-end">Số còn phải trả</th>
                                <th style="width: 18%;">Địa chỉ</th>
                                <th style="width: 9%;">Mã số thuế</th>
                                <th style="width: 8%;">Điện thoại</th>
                                <th style="width: 14%;">Người liên hệ</th>
                                <th style="width: 9%;">Tỉnh/Thành phố</th>
                                <th style="width: 9%;">Quận/Huyện</th>
                            </tr>
                            <tr class="filter-row bg-light">
                                <th></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc mã..." onkeyup="filterTable('tableSuppliers', 1, this.value)"></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc tên..." onkeyup="filterTable('tableSuppliers', 2, this.value)"></th>
                                <th></th>
                                <th></th>
                                <th></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc địa chỉ..." onkeyup="filterTable('tableSuppliers', 6, this.value)"></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc MST..." onkeyup="filterTable('tableSuppliers', 7, this.value)"></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc ĐT..." onkeyup="filterTable('tableSuppliers', 8, this.value)"></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc người LH..." onkeyup="filterTable('tableSuppliers', 9, this.value)"></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc Tỉnh..." onkeyup="filterTable('tableSuppliers', 10, this.value)"></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc Huyện..." onkeyup="filterTable('tableSuppliers', 11, this.value)"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($suppliers_data)): ?>
                                <tr><td colspan="12" class="text-center py-4 text-muted">Không có dữ liệu công nợ phù hợp. Vui lòng kiểm tra lại việc nạp file Excel Công nợ phải trả ở Trạm nạp dữ liệu.</td></tr>
                            <?php else: ?>
                                <?php $stt = 1; foreach ($suppliers_data as $row): ?>
                                    <tr onclick="chonNhaCungCap('<?= htmlspecialchars($row['ma_ncc']) ?>', '<?= htmlspecialchars($row['ten_ncc']) ?>', this)">
                                        <td class="text-center text-muted"><?= $stt++ ?></td>
                                        <td class="font-mono fw-bold text-primary"><?= htmlspecialchars($row['ma_ncc']) ?></td>
                                        <td class="fw-semibold"><?= htmlspecialchars($row['ten_ncc']) ?></td>
                                        <td class="text-end font-mono"><?= number_format($row['so_con_phai_tra_hd'], 2) ?></td>
                                        <td class="text-end font-mono"><?= number_format($row['so_tra_truoc'], 2) ?></td>
                                        <td class="text-end font-mono fw-bold <?= $row['so_con_phai_tra'] > 0 ? 'text-danger' : 'text-dark' ?>">
                                            <?= number_format($row['so_con_phai_tra'], 2) ?>
                                        </td>
                                        <td><?= htmlspecialchars($row['dia_chi']) ?></td>
                                        <td class="font-mono"><?= htmlspecialchars($row['ma_so_thue']) ?></td>
                                        <td class="font-mono"><?= htmlspecialchars($row['dien_thoai']) ?></td>
                                        <td><?= htmlspecialchars($row['nguoi_lien_he']) ?></td>
                                        <td><?= htmlspecialchars($row['tinh_thanh_pho']) ?></td>
                                        <td><?= htmlspecialchars($row['quan_huyen']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <?php if (!empty($suppliers_data)): ?>
                            <tfoot>
                                <tr class="misa-footer-row">
                                    <td colspan="3" class="text-end text-uppercase">Tổng cộng:</td>
                                    <td class="text-end font-mono"><?= number_format($sum_phai_tra_hd, 2) ?></td>
                                    <td class="text-end font-mono"><?= number_format($sum_tra_truoc, 2) ?></td>
                                    <td class="text-end font-mono text-danger"><?= number_format($sum_con_phai_tra, 2) ?></td>
                                    <td colspan="6"></td>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <div class="misa-card">
                <div class="misa-grid-header bg-light">
                    <span id="detailHeaderTitle"><i class="bi bi-file-earmark-text-fill me-1 text-success"></i> Chi tiết phát sinh công nợ theo hóa đơn / chứng từ (Vui lòng chọn Nhà cung cấp ở trên)</span>
                    <span class="badge bg-success font-mono" id="detailCountBadge">0 dòng</span>
                </div>
                <div class="table-scroll-bottom">
                    <table class="table-misa" id="tableDetailInvoices">
                        <thead>
                            <tr>
                                <th style="width: 9%;">Ngày hạch toán</th>
                                <th style="width: 9%;">Ngày chứng từ</th>
                                <th style="width: 10%;">Số chứng từ</th>
                                <th style="width: 9%;">Ngày hóa đơn</th>
                                <th style="width: 10%;">Số hóa đơn</th>
                                <th class="text-start">Diễn giải</th>
                                <th style="width: 11%;" class="text-end">Phải trả theo HĐ</th>
                                <th style="width: 11%;" class="text-end">Đã trả / Giảm trừ</th>
                                <th style="width: 12%;" class="text-end">Số còn phải trả</th>
                            </tr>
                            <tr class="filter-row bg-light">
                                <th><input type="text" class="column-filter" placeholder="Lọc ngày HT..." onkeyup="filterTable('tableDetailInvoices', 0, this.value)"></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc ngày CT..." onkeyup="filterTable('tableDetailInvoices', 1, this.value)"></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc số CT..." onkeyup="filterTable('tableDetailInvoices', 2, this.value)"></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc ngày HĐ..." onkeyup="filterTable('tableDetailInvoices', 3, this.value)"></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc số HĐ..." onkeyup="filterTable('tableDetailInvoices', 4, this.value)"></th>
                                <th><input type="text" class="column-filter" placeholder="Lọc diễn giải..." onkeyup="filterTable('tableDetailInvoices', 5, this.value)"></th>
                                <th></th>
                                <th></th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="detailInvoicesBody">
                            <tr><td colspan="9" class="text-center py-3 text-muted">Chưa chọn Nhà cung cấp nào. Click vào dòng bất kỳ ở bảng trên để xem chi tiết.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        const fmtNum = new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function filterTable(tableId, colIndex, query) {
            const table = document.getElementById(tableId);
            const trs = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
            query = query.toLowerCase().trim();

            for (let i = 0; i < trs.length; i++) {
                // Bỏ qua dòng thông báo "Không có dữ liệu..."
                if (trs[i].cells.length <= 1) continue;
                const td = trs[i].getElementsByTagName('td')[colIndex];
                if (td) {
                    const text = td.textContent || td.innerText;
                    if (text.toLowerCase().indexOf(query) > -1) {
                        trs[i].style.display = "";
                    } else {
                        trs[i].style.display = "none";
                    }
                }
            }
        }

        function chonNhaCungCap(maNcc, tenNcc, trElement) {
            document.querySelectorAll('#tableSuppliers tbody tr').forEach(tr => tr.classList.remove('selected'));
            trElement.classList.add('selected');

            document.getElementById('detailHeaderTitle').innerHTML = `<i class="bi bi-file-earmark-text-fill me-1 text-success"></i> Chi tiết phát sinh công nợ của: <strong class="text-primary">[${maNcc}] ${tenNcc}</strong>`;
            const tbody = document.getElementById('detailInvoicesBody');
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3 text-primary"><div class="spinner-border spinner-border-sm me-2"></div> Đang tải chi tiết hóa đơn...</td></tr>';

            fetch(`?action=get_ncc_detail_invoices&ma_ncc=${encodeURIComponent(maNcc)}`)
                .then(r => r.json())
                .then(data => {
                    tbody.innerHTML = '';
                    if (!Array.isArray(data) || data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3 text-muted">Không có phát sinh chi tiết nào cho nhà cung cấp này.</td></tr>';
                        document.getElementById('detailCountBadge').innerText = '0 dòng';
                        return;
                    }

                    let stt = 0;
                    data.forEach(item => {
                        stt++;
                        let pt = parseFloat(item.phai_tra_theo_hd) || 0;
                        let dt = parseFloat(item.da_tra_giam_tru) || 0;
                        let cn = parseFloat(item.so_con_phai_tra) || 0;

                        tbody.innerHTML += `
                            <tr>
                                <td class="text-center font-mono">${item.ngay_hach_toan}</td>
                                <td class="text-center font-mono">${item.ngay_chung_tu}</td>
                                <td class="font-mono fw-bold text-primary">${item.so_chung_tu}</td>
                                <td class="text-center font-mono">${item.ngay_hoa_don}</td>
                                <td class="font-mono">${item.so_hoa_don || ''}</td>
                                <td class="text-start">${item.dien_giai}</td>
                                <td class="text-end font-mono">${pt > 0 ? fmtNum.format(pt) : ''}</td>
                                <td class="text-end font-mono text-success">${dt > 0 ? fmtNum.format(dt) : ''}</td>
                                <td class="text-end font-mono fw-bold ${cn > 0 ? 'text-danger' : 'text-dark'}">${fmtNum.format(cn)}</td>
                            </tr>
                        `;
                    });
                    document.getElementById('detailCountBadge').innerText = stt + ' dòng';
                })
                .catch(err => {
                    tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3 text-danger">Lỗi kết nối máy chủ!</td></tr>';
                });
        }
    </script>
</body>
</html>