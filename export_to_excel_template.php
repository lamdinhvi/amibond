<?php
require 'config.php';
$ma_sp = $_POST['ma_sp'];
$phien_ban = $_POST['phien_ban'];
$tong_kl = $_POST['tong_kl'];

$filename = "Lenh_San_Xuat_" . $ma_sp . ".xls";
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel; charset=utf-8");

$sql = "SELECT ct.*, nl.ten_nl FROM cong_thuc_san_pham ct 
        JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl 
        WHERE ct.ma_sp = ? AND ct.phien_ban = ? ORDER BY ct.id ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute([$ma_sp, $phien_ban]);
$details = $stmt->fetchAll();

echo "<table border='1'>";
echo "<tr><th colspan='4' style='font-size:16px;'>LENH SAN XUAT - AMIBOND</th></tr>";
echo "<tr><td>MA SAN PHAM:</td><td>$ma_sp</td><td>PHIEU BAN:</td><td>$phien_ban</td></tr>";
echo "<tr><td>TONG KHOI LUONG:</td><td style='background:#ffff00; font-weight:bold;'>$tong_kl</td><td colspan='2'>(O nay co the sua lai so luong trong Excel)</td></tr>";
echo "<tr></tr>";
echo "<tr style='background:#cccccc;'>
        <th>STT</th>
        <th>Ten Nguyen Lieu</th>
        <th>Ti le (%)</th>
        <th>KL Du Kien (kg)</th>
      </tr>";

$start_row = 7; // Dòng bắt đầu của dữ liệu NVL trong Excel
$total_kl_cell = "B3"; // Ô chứa tổng khối lượng (ô màu vàng)

$i = 1;
foreach ($details as $row) {
    $current_row = $start_row + ($i - 1);
    $rate = $row['ti_le_phan_tram'] / 100;
    
    // CÔNG THỨC EXCEL TỰ ĐỘNG: = (Ti le * Ô Tổng khối lượng)
    $formula = "=C$current_row * $total_kl_cell / 100";
    
    echo "<tr>
            <td>$i</td>
            <td>{$row['ten_nl']}</td>
            <td>{$row['ti_le_phan_tram']}</td>
            <td style='font-weight:bold; color:red;'>$formula</td>
          </tr>";
    $i++;
}
echo "</table>";