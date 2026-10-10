<?php
require 'config.php';

// Nhận dữ liệu từ form gửi qua
$ma_sp = $_POST['ma_sp'] ?? '';
$phien_ban = $_POST['phien_ban'] ?? '';
$tong_kl = (float)($_POST['tong_kl'] ?? 0);

// Thiết lập tên file và header để xuất Excel
$filename = "Lenh_SX_" . $ma_sp . "_v" . $phien_ban . "_" . date('dmY_Hi') . ".xls";
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Content-Type: application/vnd.ms-excel; charset=utf-8");

// Truy vấn lấy chi tiết công thức
$sql = "SELECT ct.*, nl.ten_nl FROM cong_thuc_san_pham ct 
        JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl 
        WHERE ct.ma_sp = ? AND ct.phien_ban = ? ORDER BY ct.id ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute([$ma_sp, $phien_ban]);
$details = $stmt->fetchAll();

// Xuất bảng HTML để Excel tự đọc thành các cột
echo "<table border='1' style='font-family:Arial, sans-serif;'>";
    // 1. Tiêu đề chính
    echo "<tr><th colspan='9' style='background:#0046ad; color:#ffffff; font-size:20px; height:40px;'>AMIBOND - LENH SAN XUAT NGUYEN LIEU</th></tr>";
    
    // 2. Thông tin chung
    echo "<tr>
            <td colspan='2' style='background:#f2f2f2;'><b>MA SAN PHAM:</b></td>
            <td colspan='2' style='color:red; font-weight:bold;'>$ma_sp</td>
            <td colspan='2' style='background:#f2f2f2;'><b>PHIEN BAN:</b></td>
            <td>v$phien_ban</td>
            <td style='background:#f2f2f2;'><b>NGAY LAP:</b></td>
            <td>" . date('d/m/Y') . "</td>
          </tr>";

    // 3. Ô TỔNG KHỐI LƯỢNG (Ô quan trọng để cài công thức)
    echo "<tr>
            <td colspan='2' style='background:#ffff00; font-weight:bold;'>TONG KHOI LUONG (kg):</td>
            <td style='background:#ffff00; font-weight:bold; border:2px solid #000;'>$tong_kl</td>
            <td colspan='6' style='color:blue;'><i><- Sua so o day (o C3) de toan bo cot KL Du Kien tu dong tinh lai</i></td>
          </tr>";

    echo "<tr><td colspan='9' style='height:10px; border:none;'></td></tr>";

    // 4. Tiêu đề bảng dữ liệu (9 cột)
    echo "<tr style='background:#000000; color:#ffffff; font-weight:bold;'>
            <th width='50'>STT</th>
            <th width='250'>Thanh Phan Nguyen Lieu</th>
            <th width='100'>Ti le (%)</th>
            <th width='120'>KL Du Kien (kg)</th>
            <th width='120'>KL Thuc Te (kg)</th>
            <th width='150'>Nguon Goc (Ma Lo)</th>
            <th width='80'>Gio Nap</th>
            <th width='80'>NV Nap</th>
            <th width='200'>Ghi chu / Sai lech</th>
          </tr>";

    // 5. Nội dung các dòng nguyên liệu
    $start_row = 6; // Dòng đầu tiên của dữ liệu NVL trong Excel
    $i = 1;
    foreach ($details as $row) {
        $current_row = $start_row + $i;
        
        // CÔNG THỨC EXCEL TỰ ĐỘNG: =(Cột C tỉ lệ * Ô C3 tổng khối lượng) / 100
        // Ô C3 là ô chứa Tổng khối lượng sản xuất
        $formula = "=C$current_row * \$C\$3 / 100";
        
        echo "<tr>
                <td align='center'>$i</td>
                <td style='font-weight:bold;'>{$row['ten_nl']}</td>
                <td align='center' style='color:#0046ad;'>{$row['ti_le_phan_tram']}</td>
                <td style='font-weight:bold; color:red; background:#fff2f2;'>$formula</td>
                <td style='border:2px solid #000;'></td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
              </tr>";
        $i++;
    }

    // 6. Dòng tổng cộng cuối bảng
    $last_row = $start_row + $i;
    echo "<tr style='background:#f2f2f2; font-weight:bold;'>
            <td colspan='2' align='right'>TONG CONG ME NAU:</td>
            <td align='center'>100%</td>
            <td style='color:red;'>=\$C\$3</td>
            <td colspan='5'></td>
          </tr>";

echo "</table>";