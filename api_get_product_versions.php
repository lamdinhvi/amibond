<?php
require 'config.php';
header('Content-Type: application/json');

$ma_sp = $_GET['ma_sp'] ?? '';

if (!empty($ma_sp)) {
    // Lấy danh sách phiên bản + TÍNH LUÔN TỔNG GIÁ THÀNH của phiên bản đó
    $stmt = $pdo->prepare("SELECT phien_ban, MAX(ten_phien_ban) as ten_phien_ban, 
                                  SUM(thanh_tien) as gia_thanh 
                           FROM cong_thuc_san_pham 
                           WHERE ma_sp = ? 
                           GROUP BY phien_ban 
                           ORDER BY phien_ban DESC");
    $stmt->execute([$ma_sp]);
    $versions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($versions);
} else {
    echo json_encode([]);
}