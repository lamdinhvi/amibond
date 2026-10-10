<?php
require 'config.php';

// 1. Lấy danh sách items từ URL (định dạng ma_sp:phien_ban,ma_sp:phien_ban)
$items_raw = $_GET['items'] ?? '';
if (empty($items_raw)) {
    die("<div class='alert alert-danger'>Không có sản phẩm nào được chọn để hiển thị.</div>");
}

$item_list = explode(',', $items_raw);
$final_data = [];

try {
    foreach ($item_list as $item) {
        $parts = explode(':', $item);
        if (count($parts) !== 2) continue;
        
        $ma_sp = $parts[0];
        $v = $parts[1];

        // CẬP NHẬT SQL: Lấy giá từ bảng gia_nguyen_lieu và lấy thêm ten_phien_ban
        $sql = "SELECT d.ten_sp, ct.*, nl.ten_nl, 
                (SELECT gia_nl FROM gia_nguyen_lieu g 
                 WHERE g.ma_nl = ct.ma_nl AND g.ngay_ap_dung <= CURDATE() 
                 ORDER BY g.ngay_ap_dung DESC, g.id DESC LIMIT 1) as gia_hien_tai,
                (SELECT ngay_ap_dung FROM gia_nguyen_lieu g2 
                 WHERE g2.ma_nl = ct.ma_nl AND g2.ngay_ap_dung <= CURDATE() 
                 ORDER BY g2.ngay_ap_dung DESC, g2.id DESC LIMIT 1) as ngay_gia
                FROM danh_muc_san_pham_moi d
                JOIN cong_thuc_san_pham ct ON d.ma_sp = ct.ma_sp
                JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl
                WHERE d.ma_sp = ? AND ct.phien_ban = ?
                ORDER BY ct.id ASC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ma_sp, $v]);
        $details = $stmt->fetchAll();
        
        if ($details) {
            $final_data[] = [
                'ma_sp' => $ma_sp,
                'ten_sp' => $details[0]['ten_sp'],
                'phien_ban' => $v,
                'ghi_chu_v' => $details[0]['ten_phien_ban'], // Lấy ghi chú phiên bản
                'details' => $details
            ];
        }
    }
} catch (Exception $e) {
    die("<div class='alert alert-danger'>Lỗi hệ thống: " . $e->getMessage() . "</div>");
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Báo giá chi tiết hàng loạt - AMIBOND</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        body { background-color: #f8f9fa; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color: #333; }
        .page-break { page-break-after: always; }
        .report-container { max-width: 950px; margin: 20px auto; }
        .card-report { 
            border: none; 
            border-radius: 15px; 
            box-shadow: 0 0 20px rgba(0,0,0,0.05); 
            background: #fff; 
            padding: 30px; 
            margin-bottom: 30px; 
            border: 1px solid #eee;
        }
        .table-custom { font-size: 0.95rem; }
        .table-custom th { background-color: #fcfcfc; border-bottom: 2px solid #dee2e6; color: #555; font-size: 0.8rem; letter-spacing: 0.5px; }
        .total-box { 
            background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); 
            border-radius: 12px; 
            padding: 25px; 
            border: 1px solid #bbf7d0; 
        }
        .watermark { position: absolute; top: 10px; right: 30px; opacity: 0.1; font-size: 3rem; transform: rotate(-15deg); font-weight: 900; pointer-events: none; }
        
        @media print {
            body { background-color: #fff; padding: 0; }
            .no-print { display: none !important; }
            .report-container { margin: 0; max-width: 100%; }
            .card-report { box-shadow: none; border: 1px solid #000; margin-bottom: 0; border-radius: 0; padding: 20px; }
            .total-box { border: 2px solid #28a745 !important; -webkit-print-color-adjust: exact; }
        }
    </style>
</head>
<body>

<div class="container report-container">
    <div class="no-print d-flex justify-content-between mb-4 align-items-center bg-white p-3 rounded-4 shadow-sm">
        <a href="get_quote.php" class="btn btn-outline-secondary rounded-pill px-4 btn-sm"><i class="bi bi-arrow-left"></i> Quay lại</a>
        <div class="fw-bold">BÁO GIÁ NHÓM (<?= count($final_data) ?> SẢN PHẨM)</div>
        <button class="btn btn-success rounded-pill px-4 fw-bold btn-sm shadow-sm" onclick="window.print()">
            <i class="bi bi-printer me-2"></i> IN TẤT CẢ BÁO GIÁ
        </button>
    </div>

    <?php foreach ($final_data as $data): 
        $total_price = 0;
    ?>
    <div class="card-report page-break position-relative">
        <div class="watermark no-print">AMIBOND</div>
        
        <div class="d-flex justify-content-between align-items-start mb-4 border-bottom pb-3">
            <div>
                <h5 class="text-success fw-bold mb-0">AMIBOND INDUSTRIAL CO., LTD</h5>
                <p class="text-muted small mb-0">Hệ thống tính toán giá vốn tự động</p>
            </div>
            <div class="text-end">
                <div class="h3 fw-bold mb-0 text-dark"><?= $data['ma_sp'] ?></div>
                <div class="badge bg-dark rounded-pill">
                    Phiên bản: v<?= $data['phien_ban'] ?> <?= $data['ghi_chu_v'] ? " - " . htmlspecialchars($data['ghi_chu_v']) : "" ?>
                </div>
            </div>
        </div>

        <h4 class="fw-bold mb-1 text-uppercase text-center mb-4">Bảng Phân Tích Giá Thành Nguyên Liệu</h4>
        <p class="mb-4"><strong>Sản phẩm:</strong> <?= htmlspecialchars($data['ten_sp']) ?></p>

        <table class="table table-custom align-middle mb-4">
            <thead>
                <tr class="text-center text-uppercase">
                    <th class="text-start">Thành phần nguyên liệu</th>
                    <th width="15%">Tỷ lệ</th>
                    <th width="20%" class="text-end">Giá đơn vị (VNĐ)</th>
                    <th width="20%" class="text-end">Thành tiền</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($data['details'] as $row): 
                    $cost = ($row['gia_hien_tai'] * $row['ti_le_phan_tram'] / 100);
                    $total_price += $cost;
                ?>
                <tr>
                    <td>
                        <div class="fw-bold"><?= htmlspecialchars($row['ten_nl']) ?></div>
                        <div class="text-muted small" style="font-size: 10px;">Cập nhật: <?= $row['ngay_gia'] ? date('d/m/Y', strtotime($row['ngay_gia'])) : '-' ?></div>
                    </td>
                    <td class="text-center fw-bold"><?= number_format($row['ti_le_phan_tram'], 2) ?>%</td>
                    <td class="text-end text-muted"><?= number_format($row['gia_hien_tai'], 0, ',', '.') ?></td>
                    <td class="text-end fw-bold text-dark"><?= number_format($cost, 0, ',', '.') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="table-light">
                    <td colspan="3" class="text-end fw-bold text-uppercase small">Tổng tỷ lệ:</td>
                    <td class="text-end fw-bold">100.00%</td>
                </tr>
            </tfoot>
        </table>

        <div class="total-box d-flex justify-content-between align-items-center shadow-sm">
            <span class="fw-bold text-success text-uppercase">Giá vốn sản xuất dự kiến:</span>
            <span class="h2 fw-bold text-success mb-0"><?= number_format($total_price, 0, ',', '.') ?> <small class="fs-6">VNĐ/kg</small></span>
        </div>

        <div class="mt-5 row">
            <div class="col-7 small text-muted italic">
                <i class="bi bi-info-circle me-1"></i> Ghi chú:<br>
                - Giá vốn được tính toán dựa trên đơn giá nguyên liệu tại thời điểm: <?= date('d/m/Y H:i') ?>.<br>
                - Báo cáo này chỉ bao gồm giá vốn nguyên liệu (Raw Material Cost).<br>
                - Chưa bao gồm chi phí nhân công, điện nước và bao bì.
            </div>
            <div class="col-5 text-end">
                <div class="mb-5">Người phê duyệt</div>
                <div class="fw-bold text-uppercase border-top d-inline-block pt-2" style="min-width: 150px;">IT Administration</div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

</body>
</html>