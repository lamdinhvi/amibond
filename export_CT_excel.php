<?php
require 'config.php';
$ma_sp = $_GET['ma_sp'] ?? '';

header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=Gia_Cost_$ma_sp.xls");

$sql = "SELECT ct.*, nl.ten_nl, nl.gia_nl, (nl.gia_nl * ct.ti_le_phan_tram / 100) as thanh_tien
        FROM cong_thuc_san_pham ct
        JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl
        WHERE ct.ma_sp = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$ma_sp]);
$rows = $stmt->fetchAll();

echo "<table border='1'>";
echo "<tr><th colspan='2'>BANG CONG THUC: $ma_sp</th></tr>";
echo "<tr><th>Ten NL</th><th>Ti le (%)</th></tr>";

$total = 0;
foreach ($rows as $row) {
    echo "<tr>
            <td>{$row['ten_nl']}</td>
            <td>{$row['ti_le_phan_tram']}%</td>
          </tr>";
//     $total += $row['thanh_tien'];
}
// echo "<tr><th colspan='3'>TONG CONG:</th><th>" . number_format($total, 0) . " VND</th></tr>";
echo "</table>";
?>