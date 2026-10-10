<?php
require 'config.php';
$ma_nl = $_GET['ma_nl'] ?? '';
if ($ma_nl) {
    // Lấy 15 lần thay đổi giá gần nhất của mã này
    $sql = "SELECT gia_moi, ngay_thay_doi FROM lich_su_gia WHERE ma_nl = ? ORDER BY ngay_thay_doi DESC LIMIT 15";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ma_nl]);
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(array_reverse($history)); // Đảo ngược để vẽ từ cũ đến mới
}