<?php
require 'config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ma_lo = $_POST['ma_lo'] ?? '';
    $uu_tien = (int)($_POST['uu_tien'] ?? 1);

    if (empty($ma_lo)) {
        echo json_encode(['success' => false, 'message' => 'Mã lô không hợp lệ']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE lenh_san_xuat_log SET uu_tien = ? WHERE ma_lo = ?");
        $stmt->execute([$uu_tien, $ma_lo]);
        
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}