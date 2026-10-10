<?php
require 'config.php';
$ma_nl = $_GET['ma_nl'] ?? '';

$sql = "SELECT DISTINCT c.ma_sp, d.ten_sp, c.phien_ban 
        FROM cong_thuc_san_pham c
        JOIN danh_muc_san_pham_moi d ON c.ma_sp = d.ma_sp
        WHERE c.ma_nl = ? 
        GROUP BY c.ma_sp";
$stmt = $pdo->prepare($sql);
$stmt->execute([$ma_nl]);
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));