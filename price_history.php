<?php
require 'config.php';
$ma_nl = $_GET['ma_nl'] ?? '';

$sql = "SELECT * FROM lich_su_gia WHERE ma_nl = ? ORDER BY ngay_thay_doi DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute([$ma_nl]);
$history = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Lịch sử giá: <?= htmlspecialchars($ma_nl) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light p-4">
    <div class="container card shadow-sm p-4">
        <h3 class="mb-4">Biến động giá nguyên liệu: <span class="text-primary"><?= $ma_nl ?></span></h3>
        
        <table class="table table-striped">
            <thead class="table-dark">
                <tr>
                    <th>Ngày thay đổi</th>
                    <th class="text-end">Giá cũ (VNĐ)</th>
                    <th class="text-end">Giá mới (VNĐ)</th>
                    <th class="text-center">Biến động</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($history as $row): 
                    $diff = $row['gia_moi'] - $row['gia_cu'];
                    $color = $diff > 0 ? 'text-danger' : 'text-success';
                    $icon = $diff > 0 ? '↑' : '↓';
                ?>
                <tr>
                    <td><?= date('d/m/Y H:i', strtotime($row['ngay_thay_doi'])) ?></td>
                    <td class="text-end"><?= number_format($row['gia_cu'], 0, ',', '.') ?></td>
                    <td class="text-end fw-bold"><?= number_format($row['gia_moi'], 0, ',', '.') ?></td>
                    <td class="text-center <?= $color ?>">
                        <?= $icon ?> <?= number_format(abs($diff), 0, ',', '.') ?> VNĐ
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <a href="index.php" class="btn btn-secondary">Quay lại</a>
    </div>
</body>
</html>