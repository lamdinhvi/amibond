<?php
require '../config.php';
$ma_sp = $_GET['ma_sp'] ?? '';

// Lấy giá vốn hiện tại từ Sandbox hoặc bảng tính giá vốn
$sql = "SELECT s.ma_sp, s.ten_sp, 
        (SELECT du_lieu_json FROM cong_thuc_sandbox WHERE ma_sp = s.ma_sp ORDER BY ngay_tao DESC LIMIT 1) as sandbox_json
        FROM danh_muc_san_pham_moi s WHERE s.ma_sp = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$ma_sp]);
$res = $stmt->fetch();

$gia_von = 0;
if ($res && $res['sandbox_json']) {
    $data = json_decode($res['sandbox_json'], true);
    // Tính tổng giá từ JSON sandbox
    foreach($data as $item) {
        $gia_von += ($item['gia'] * $item['ti_le'] / 100);
    }
}

echo json_encode([
    'ma_sp' => $res['ma_sp'],
    'ten_sp' => $res['ten_sp'],
    'gia_von_hien_tai' => $gia_von
]);