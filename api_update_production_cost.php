<?php
require 'config.php';
header('Content-Type: application/json');

$data = json_decode(file_get_contents('php://input'), true);
$ma_sp = $data['ma_sp'] ?? '';
$percent = (float)($data['percent'] ?? 0);
$ngay_ap_dung = $data['ngay_ap_dung'] ?? date('Y-m-d'); // Nếu trống thì lấy ngày hiện tại

if ($ma_sp) {
    try {
        $stmt = $pdo->prepare("UPDATE danh_muc_san_pham_moi SET chi_phi_sx_percent = ?, ngay_cap_nhat_chi_phi = ? WHERE ma_sp = ?");
        $stmt->execute([$percent, $ngay_ap_dung, $ma_sp]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}