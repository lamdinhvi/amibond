<?php
require 'config.php';

// 1. Thiết lập Header để trình duyệt tải về file Excel
$filename = "Bang_Gia_Nguyen_Lieu_AMIBOND_" . date('d-m-Y') . ".xls";
header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=$filename");
header("Pragma: no-cache");
header("Expires: 0");

// 2. Lấy dữ liệu nguyên liệu
// Sử dụng SQL để lấy giá gốc (để Vũ dễ dùng hàm VLOOKUP trong Excel)
$sql = "SELECT ma_nl, ten_nl, ten_nl_sx, ma_nhom, gia_nl, don_vi_tinh 
        FROM nguyen_lieu 
        ORDER BY ma_nl ASC";
$materials = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// 3. Bắt đầu xuất nội dung bảng Excel
echo '<table border="1">';
echo '<thead>
        <tr style="background-color: #0d6efd; color: white; font-weight: bold;">
            <th>STT</th>
            <th>Ma Nguyen Lieu</th>
            <th>Ten Nguyen Lieu (KT)</th>
            <th>Ten San Xuat</th>
            <th>Nhom</th>
            <th>Gia Niem Yet (VND)</th>
            <th>Don Vi</th>
        </tr>
      </thead>';
echo '<tbody>';

$stt = 1;
foreach ($materials as $m) {
    echo '<tr>';
    echo '<td>' . $stt++ . '</td>';
    echo '<td>' . $m['ma_nl'] . '</td>';
    echo '<td>' . htmlspecialchars($m['ten_nl']) . '</td>';
    echo '<td>' . htmlspecialchars($m['ten_nl_sx']) . '</td>';
    echo '<td>' . htmlspecialchars($m['ma_nhom']) . '</td>';
    // Xuất số thuần túy để Vũ dễ làm phép tính trong Excel
    echo '<td>' . $m['gia_nl'] . '</td>';
    echo '<td>' . $m['don_vi_tinh'] . '</td>';
    echo '</tr>';
}

echo '</tbody>';
echo '</table>';
exit;