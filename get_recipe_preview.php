<?php
require 'config.php';

$ma_sp = $_GET['ma_sp'] ?? '';
$v = $_GET['v'] ?? '';
$kl_tong = (float)($_GET['kl'] ?? 0);

$sql = "SELECT ct.ma_nl, nl.ten_nl_sx as ten_nl, ct.ti_le_phan_tram 
        FROM cong_thuc_san_pham ct
        JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl
        WHERE ct.ma_sp = ? AND ct.phien_ban = ?";

$stmt = $pdo->prepare($sql);
$stmt->execute([$ma_sp, $v]);
$recipe = $stmt->fetchAll();

$results = [];
foreach ($recipe as $row) {
    $results[] = [
        'ten_nl' => $row['ten_nl'],
        'ti_le' => $row['ti_le_phan_tram'],
        'kl_can' => number_format(($row['ti_le_phan_tram'] * $kl_tong / 100), 2, '.', '')
    ];
}

header('Content-Type: application/json');
echo json_encode($results);