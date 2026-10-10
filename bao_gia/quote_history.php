<?php 
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: lich_su_bao_gia_view.php
 * PHÂN HỆ: Thương Mại & Quản Lý Giá Bán (Bản V5.6 - Hỗ trợ Click Đúp Sửa Phụ Phí theo Số Báo Giá)
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// --- XỬ LÝ XÓA BẢN GHI ---
$msg_success = '';
$msg_error = '';
if (isset($_POST['action']) && $_POST['action'] === 'delete' && !empty($_POST['id_xoa'])) {
    $id_xoa = (int)$_POST['id_xoa'];
    try {
        $stmt_del = $pdo->prepare("DELETE FROM lich_su_bao_gia_chi_tiet WHERE id = :id");
        $stmt_del->execute(['id' => $id_xoa]);
        if ($stmt_del->rowCount() > 0) {
            $msg_success = "Đã xóa thành công bản ghi lịch sử #{$id_xoa}!";
        } else {
            $msg_error = "Không tìm thấy bản ghi hoặc bản ghi đã bị xóa trước đó.";
        }
    } catch (PDOException $e) {
        $msg_error = "Lỗi hệ thống không thể xóa: " . $e->getMessage();
    }
}

// Tiếp nhận bộ lọc nâng cao từ Giao diện
$filter_ma_kh = isset($_GET['ma_kh']) ? trim($_GET['ma_kh']) : '';
$filter_tu_ngay = isset($_GET['tu_ngay']) ? trim($_GET['tu_ngay']) : '';
$filter_den_ngay = isset($_GET['den_ngay']) ? trim($_GET['den_ngay']) : '';

// 1. Xây dựng câu lệnh SQL quét kèm điều kiện lọc động và lấy thêm so_bao_gia
$params = [];
$where_clauses = [];

if (!empty($filter_ma_kh)) {
    $where_clauses[] = "b.ma_kh = :ma_kh";
    $params['ma_kh'] = $filter_ma_kh;
}
if (!empty($filter_tu_ngay)) {
    $where_clauses[] = "b.ngay_lap >= :tu_ngay";
    $params['tu_ngay'] = $filter_tu_ngay . " 00:00:00";
}
if (!empty($filter_den_ngay)) {
    $where_clauses[] = "b.ngay_lap <= :den_ngay";
    $params['den_ngay'] = $filter_den_ngay . " 23:59:59";
}

$where_sql = !empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "";

$sql = "SELECT h.*, d.ten_sp, COALESCE(q.gia_thanh_tong, 0) AS gia_thanh_da_chot,
               b.ma_kh, b.ten_khach_hang, b.ngay_lap AS ngay_bao_gia, b.nguoi_lap, b.so_bao_gia
        FROM lich_su_bao_gia_chi_tiet h
        INNER JOIN lich_su_bao_gia b ON h.id_bao_gia = b.id
        LEFT JOIN danh_muc_san_pham_moi d ON h.ma_sp = d.ma_sp
        LEFT JOIN quan_ly_gia_thanh q ON h.ma_sp = q.ma_sp
        $where_sql
        ORDER BY h.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$history =$stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Lấy danh sách khách hàng để đổ vào thanh bộ lọc nhanh
$customers =$pdo->query("SELECT DISTINCT ma_kh, ten_khach_hang FROM lich_su_bao_gia ORDER BY ten_khach_hang ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Tổng Kho Lịch Sử Báo Giá</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { background: #f8fafc; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .table-custom th { font-size: 11px; text-transform: uppercase; background: #0f172a !important; color: white !important; padding: 12px 8px; vertical-align: middle; text-align: center; white-space: nowrap; }
        .table-custom td { font-size: 13px; vertical-align: middle; }
        .date-mono { font-family: 'JetBrains Mono', monospace; font-weight: 600; color: #475569; font-size: 11.5px !important; }
        .price-final { font-weight: 800; color: #1e40af; background-color: #eff6ff !important; }
        
        .margin-badge { font-size: 10px; font-weight: 700; padding: 3px 6px; border-radius: 4px; font-family: 'JetBrains Mono', monospace; display: inline-block; }
        .margin-danger { background: #fef2f2; color: #991b1b; border: 1px solid #fee2e2; }
        .margin-warning { background: #fffbeb; color: #92400e; border: 1px solid #fef3c7; }
        .margin-success { background: #f0fdf4; color: #166534; border: 1px solid #dcfce7; }
        .btn-delete-row { padding: 2px 6px; font-size: 13px; border-radius: 4px; transition: all 0.2s; background: transparent; border: none; }
        .btn-delete-row:hover { background-color: #dc3545; color: white !important; }
        .search-container { position: relative; }
        .search-container .bi-search { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: #94a3b8; }
        .input-quick-search { padding-left: 32px !important; border: 2px solid #e2e8f0 !important; font-weight: 500; }
        .input-quick-search:focus { border-color: #3b82f6 !important; box-shadow: none !important; }
        .data-row { cursor: pointer; transition: 0.15s ease; }
        .data-row:hover { background-color: #f1f5f9 !important; }
    </style>
</head>
<body>

<?php include '../sidebar.php'; ?>

<form id="deleteForm" method="POST" action="">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id_xoa" id="id_xoa_input" value="">
</form>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-dark mb-1"><i class="bi bi-clock-history me-2 text-primary"></i>TRUNG TÂM PHÂN TÍCH LỊCH SỬ BÁO GIÁ</h4>
            <small class="text-muted">Mẹo: <b class="text-primary">Click đúp chuột</b> vào bất kỳ dòng nào để mở phiếu chỉnh sửa lại cơ cấu phụ phí!</small>
        </div>
        <button class="btn btn-success rounded-pill px-4 fw-bold shadow-sm btn-sm" onclick="exportExcel()">
            <i class="bi bi-file-earmark-excel me-1.5"></i> XUẤT EXCEL BIẾN ĐỘNG
        </button>
    </div>

    <?php if(!empty($msg_success)): ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-3 mb-4" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?= $msg_success ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
    <?php if(!empty($msg_error)): ?>
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3 mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= $msg_error ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm rounded-3 mb-4 no-print">
        <div class="card-body p-3 bg-white">
            <form method="GET" action="" id="filterForm" class="row g-2 align-items-end mb-3">
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-muted mb-1">Đối tác / Khách hàng:</label>
                    <select name="ma_kh" class="form-select form-select-sm border-2">
                        <option value="">-- Tất cả khách hàng hệ thống --</option>
                        <?php foreach($customers as$c): ?>
                            <option value="<?= $c['ma_kh'] ?>" <?= $filter_ma_kh ===$c['ma_kh'] ? 'selected' : '' ?>>
                                [<?= $c['ma_kh'] ?>] - <?= htmlspecialchars($c['ten_khach_hang']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted mb-1">Từ ngày:</label>
                    <input type="date" name="tu_ngay" class="form-select form-select-sm border-2" value="<?= $filter_tu_ngay ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-muted mb-1">Đến ngày:</label>
                    <input type="date" name="den_ngay" class="form-select form-select-sm border-2" value="<?= $filter_den_ngay ?>">
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm fw-bold w-100 rounded-3"><i class="bi bi-funnel-fill me-1"></i> LỌC HỒ SƠ</button>
                    <a href="?" class="btn btn-outline-secondary btn-sm fw-semibold w-100 rounded-3">XÓA BỘ LỌC</a>
                </div>
            </form>
            
            <hr class="text-muted my-2">

            <div class="row">
                <div class="col-md-12 search-container">
                    <i class="bi bi-search"></i>
                    <input type="text" id="live_search_input" class="form-control form-control-sm input-quick-search" placeholder="🔍 Gõ nhanh tên đối tác, số báo giá, nhãn bán thương mại hoặc mã kỹ thuật để lọc dữ liệu...">
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-custom text-center" id="history_table">
                <thead>
                    <tr>
                        <th width="60">ID</th>
                        <th width="110">Số Báo Giá</th>
                        <th width="120">Ngày Báo Giá</th>
                        <th class="text-start" style="width: 15%;">Đối Tác / Khách Hàng</th>
                        <th class="text-start" style="width: 15%;">Sản Phẩm Thương Mại</th>
                        <th class="text-end" style="width: 105px; color: #ffedd5;">Giá Thành Chốt</th>
                        <th class="text-end" style="width: 100px;">Tổng Phụ Phí</th>
                        <th class="bg-primary text-white text-end" style="width: 110px;">GIÁ CUỐI CÙNG</th>
                        <th width="115">Biên Lợi Nhuận</th>
                        <th width="120">Quy Cách Đóng Gói</th>
                        <th class="text-start" style="width: 13%;">Ghi Chú dòng</th>
                        <th width="90">Người Lập</th>
                        <th width="45" class="no-print">Xóa</th>
                    </tr>
                </thead>
                <tbody id="history_tbody">
                    <?php if(empty($history)): ?>
                        <tr class="no-data-row"><td colspan="13" class="text-center py-5 text-muted fw-semibold">Không tìm thấy dữ liệu báo giá phù hợp với bộ lọc!</td></tr>
                    <?php else: ?>
                        <?php foreach ($history as $row):$gia_thanh_chot = (float)$row['gia_thanh_da_chot'];$gia_ban        = (float)$row['gia_moi_cuoi_cung'];$so_bao_gia     = $row['so_bao_gia'] ?? '';$lai_gop = $gia_ban -$gia_thanh_chot;
                            $percent_margin =$gia_ban > 0 ? ($lai_gop / $gia_ban) * 100 : 0;
                            
                            if ($percent_margin < 15) {$margin_class = "margin-danger";
                                $alert_icon = "⚠️ ";
                            } elseif ($percent_margin < 25) {$margin_class = "margin-warning";
                                $alert_icon = "⚡ ";
                            } else {
                                $margin_class = "margin-success";
                                $alert_icon = "✅ ";
                            }
                            
                            $tong_phu_phi = (float)$row['bao_bi_moi'] + (float)$row['van_chuyen_moi'] + (float)$row['hoa_hong_moi'] + (float)$row['chenh_lech_moi'] + (float)$row['khac_moi'];
                        ?>
                        <tr class="data-row" title="Click đúp chuột để mở sửa phiếu báo giá này" ondblclick="editQuoteByNumber('<?= htmlspecialchars($so_bao_gia) ?>', '<?=$row['ma_kh'] ?>')">
                            <td class="text-muted small">#<?= $row['id'] ?></td>
                            <td>
                                <span class="badge bg-light text-dark font-monospace border" style="font-size:11px;"><?= !empty($so_bao_gia) ? htmlspecialchars($so_bao_gia) : '---' ?></span>
                            </td>
                            <td class="date-mono"><?= date('d/m/Y H:i', strtotime($row['ngay_bao_gia'])) ?></td>
                            
                            <td class="text-start target-customer">
                                <div class="fw-bold text-dark text-uppercase search-field" style="font-size:12px;"><?= htmlspecialchars($row['ten_khach_hang']) ?></div>
                                <small class="text-muted font-monospace search-field" style="font-size:10px;">Mã ĐT: <?= $row['ma_kh'] ?></small>
                            </td>
                            
                            <td class="text-start target-product">
                                <div class="fw-bold text-primary search-field"><?= htmlspecialchars($row['ma_ban']) ?></div>
                                <div class="small text-muted" style="font-size: 10.5px;">Mã KT: <b class="search-field"><?= htmlspecialchars($row['ma_sp']) ?></b></div>
                            </td>
                            
                            <td class="text-end font-monospace text-danger fw-bold bg-orange-subtle pe-2">
                                <?= $gia_thanh_chot > 0 ? number_format($gia_thanh_chot, 0, ',', '.') . 'đ' : '<span class="text-muted fw-normal" style="font-size:11px;">Chưa chốt</span>' ?>
                            </td>
                            
                            <td class="text-end font-monospace text-dark pe-2">
                                <?= number_format($tong_phu_phi, 0, ',', '.') ?>đ
                            </td>
                            <td class="text-end price-final font-monospace pe-2"><?= number_format($gia_ban, 0, ',', '.') ?>đ</td>
                            
                            <td>
                                <span class="margin-badge <?= $margin_class ?>" title="Tiền lãi gộp thực tế: <?= number_format($lai_gop, 0, ',', '.') ?> đ/kg">
                                    <?= $alert_icon . number_format($percent_margin, 1) ?>%
                                </span>
                            </td>
                            
                            <td class="small fw-semibold text-secondary"><?= !empty($row['quy_cach']) ? htmlspecialchars($row['quy_cach']) : '--' ?></td>
                            
                            <td class="small text-muted text-start">
                                <?= !empty($row['ghi_chu']) ? htmlspecialchars($row['ghi_chu']) : '--' ?>
                            </td>
                            
                            <td class="fw-semibold text-secondary search-field" style="font-size:12px;"><?= htmlspecialchars($row['nguoi_lap'] ?? 'Kinh doanh') ?></td>
                            
                            <td class="no-print" onclick="event.stopPropagation();">
                                <button type="button" class="btn text-danger btn-delete-row" 
                                        onclick="xacNhanXoa(<?= $row['id'] ?>, '<?= htmlspecialchars($row['ma_ban']) ?>', '<?= htmlspecialchars($row['ten_khach_hang']) ?>')">
                                    <i class="bi bi-trash3-fill"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function exportExcel() {
    const urlParams = new URLSearchParams(window.location.search);
    window.location.href = 'export_quote_history.php?' + urlParams.toString();
}

function editQuoteByNumber(soBaoGia, maKh) {
    if (!soBaoGia || soBaoGia.trim() === '') {
        alert("⚠️️ Phiếu báo giá cũ này chưa có số định danh. Hệ thống sẽ mở form lập báo giá mặc định cho khách hàng này.");
        window.location.href = `create_quote.php?ma_kh=${encodeURIComponent(maKh)}`;
        return;
    }
    // Chuyển hướng sang trang lập báo giá kèm tham số so_bao_gia để nạp dữ liệu cũ và khóa giá bán
    window.location.href = `create_quote.php?so_bao_gia=${encodeURIComponent(soBaoGia)}&ma_kh=${encodeURIComponent(maKh)}`;
}

function xacNhanXoa(id, maBan, tenKhach) {
    const message = `Bạn có chắc chắn muốn xóa lịch sử báo giá #${id}?\nSản phẩm: ${maBan}\nKhách hàng: ${tenKhach}\nHành động này không thể hoàn tác!`;
    if (confirm(message)) {
        document.getElementById('id_xoa_input').value = id;
        document.getElementById('deleteForm').submit();
    }
}

// 🌟 SCRIPT XỬ LÝ LIVE TÌM KIẾM NHANH (KHÔNG REFRESH TRANG)
$(document).ready(function() {$("#live_search_input").on("keyup", function() {
        let value = $(this).val().toLowerCase().trim();
        let visibleCount = 0;

        $("#history_tbody .data-row").each(function() {
            let textToSearch = $(this).find(".search-field").map(function() {
                return $(this).text().toLowerCase();
            }).get().join(" ");

            // Kiểm tra thêm cả text Số báo giá (nằm ở cột badge)
            let soBaoGiaText = $(this).find("td:nth-child(2)").text().toLowerCase();
            textToSearch += " " + soBaoGiaText;

            if (textToSearch.indexOf(value) > -1) {
                $(this).show();
                visibleCount++;
            } else {
                $(this).hide();
            }
        });

        $(".temp-no-data").remove();
        if (visibleCount === 0 && $("#history_tbody .no-data-row").length === 0) {
            $("#history_tbody").append('<tr class="temp-no-data"><td colspan="13" class="text-center py-5 text-muted italic">❌ Không có kết quả lịch sử khớp với từ khóa tìm kiếm nhanh!</td></tr>');
        }
    });
});
</script>

</body>
</html>