<?php
require 'config.php';

// Lấy danh sách sản phẩm để người dùng chọn
$products = $pdo->query("SELECT ma_sp, ten_sp FROM danh_muc_san_pham_moi ORDER BY ma_sp ASC")->fetchAll();

$selected_ma_sp = $_GET['ma_sp'] ?? '';
$quote_data = null;
$final_price = 0;

if ($selected_ma_sp) {
    // Lấy phiên bản mới nhất và tính giá theo giá NL mới nhất hiện nay
    $sql = "SELECT ct.ma_nl, nl.ten_nl, ct.ti_le_phan_tram, 
                   (SELECT gia_nl FROM nguyen_lieu n2 
                    WHERE n2.ma_nl = ct.ma_nl AND n2.ngay_ap_dung <= CURDATE() 
                    ORDER BY n2.ngay_ap_dung DESC LIMIT 1) as gia_hien_tai
            FROM cong_thuc_san_pham ct
            JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl
            WHERE ct.ma_sp = ? AND ct.phien_ban = (
                SELECT MAX(phien_ban) FROM cong_thuc_san_pham WHERE ma_sp = ?
            )";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$selected_ma_sp, $selected_ma_sp]);
    $quote_data = $stmt->fetchAll();

    // Tính tổng giá vật liệu
    foreach ($quote_data as $item) {
        $final_price += ($item['gia_hien_tai'] * $item['ti_le_phan_tram'] / 100);
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Báo giá nhanh - Amibond</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        .price-card { border-left: 5px solid #198754; background: #fff; }
        .price-value { font-size: 2.5rem; color: #198754; font-weight: 800; }
    </style>
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-sm mb-4">
                <div class="card-body">
                    <h4 class="mb-4 text-primary fw-bold"><i class="bi bi-search me-2"></i>TRA CỨU GIÁ BÁO KHÁCH</h4>
                    <form action="" method="GET" class="row g-3">
                        <div class="col-md-9">
                            <select name="ma_sp" class="form-select form-select-lg">
                                <option value="">-- Chọn mã sản phẩm --</option>
                                <?php foreach($products as $p): ?>
                                    <option value="<?= $p['ma_sp'] ?>" <?= ($selected_ma_sp == $p['ma_sp']) ? 'selected' : '' ?>>
                                        <?= $p['ma_sp'] ?> - <?= $p['ten_sp'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-primary btn-lg w-100">XEM GIÁ</button>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($selected_ma_sp && $quote_data): ?>
                <div class="card shadow price-card mb-4">
                    <div class="card-body text-center py-5">
                        <p class="text-muted mb-1 text-uppercase fw-bold">Giá vốn ước tính (Phiên bản mới nhất)</p>
                        <div class="price-value mb-2"><?= number_format($final_price, 0, ',', '.') ?> <span class="fs-4">VNĐ</span></div>
                        <p class="text-muted small">Dựa trên giá nguyên liệu cập nhật nhất hôm nay: <?= date('d/m/Y') ?></p>
                        
                        <div class="mt-4 border-top pt-4 text-start">
                            <h6 class="fw-bold mb-3">Chi tiết công thức tính:</h6>
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Nguyên liệu</th>
                                        <th class="text-center">Tỷ lệ</th>
                                        <th class="text-end">Giá NL</th>
                                        <th class="text-end">Thành tiền</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($quote_data as $item): ?>
                                    <tr>
                                        <td><?= $item['ten_nl'] ?></td>
                                        <td class="text-center"><?= $item['ti_le_phan_tram'] ?>%</td>
                                        <td class="text-end text-muted"><?= number_format($item['gia_hien_tai'], 0, ',', '.') ?></td>
                                        <td class="text-end fw-bold"><?= number_format($item['gia_hien_tai'] * $item['ti_le_phan_tram'] / 100, 0, ',', '.') ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php elseif($selected_ma_sp): ?>
                <div class="alert alert-warning">Mã hàng này chưa có công thức. Vui lòng tạo công thức trước.</div>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>