<?php
require '../../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['user_id'])) exit("Truy cập bị từ chối");

// Thiết lập header CSV với UTF-8 và BOM để hiển thị đúng font tiếng Việt
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=danh_muc_san_pham_moi_Cong_Thuc_' . date('Ymd') . '.csv');

$output = fopen('php://output', 'w');
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM cho UTF-8

// Tiêu đề cột
fputcsv($output, ['MÃ SẢN PHẨM', 'TÊN SẢN PHẨM', 'PHIÊN BẢN', 'TÊN NGUYÊN LIỆU', 'TỈ LỆ (%)', 'GHI CHÚ']);

// Truy vấn dữ liệu
$sql = "SELECT d.ma_sp, d.ten_sp, ct.phien_ban, ct.ma_nl, nl.ten_nl_sx, ct.ti_le_phan_tram, ct.ghi_chu_nl
        FROM danh_muc_san_pham_moi d
        LEFT JOIN cong_thuc_san_pham ct ON d.ma_sp = ct.ma_sp AND ct.is_default = 1
        LEFT JOIN nguyen_lieu nl ON ct.ma_nl = nl.ma_nl
        ORDER BY d.ma_sp ASC, ct.id ASC";

$stmt = $pdo->query($sql);

$last_ma_sp = ""; // Biến để theo dõi mã sản phẩm trước đó

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    // Nếu mã sp trùng với dòng trước, để trống để không bị rối mắt
    $display_ma = ($row['ma_sp'] == $last_ma_sp) ? "" : $row['ma_sp'];
    $display_ten = ($row['ma_sp'] == $last_ma_sp) ? "" : $row['ten_sp'];
    
    fputcsv($output, [
        $display_ma,
        $display_ten,
        $row['phien_ban'],
        $row['ten_nl_sx'] ?? 'N/A',
        number_format((float)$row['ti_le_phan_tram'], 4),
        $row['ghi_chu_nl'] ?? ''
    ]);
    
    $last_ma_sp = $row['ma_sp']; // Cập nhật mã hiện tại để so sánh cho dòng kế tiếp
}

fclose($output);
exit;