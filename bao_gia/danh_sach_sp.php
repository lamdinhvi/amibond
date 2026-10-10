<?php
/**
 * AMIBOND ERP - Export Product Cost (Minimal)
 * Xuất danh sách Mã, Tên và Giá vốn NL
 */
require '../config.php';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=danh_sach_gia_von_amibond_' . date('Ymd') . '.csv');
echo "\xEF\xBB\xBF"; // Đảm bảo Excel đọc đúng định dạng tiếng Việt

$output = fopen('php://output', 'w');

// Ghi tiêu đề 3 cột chính
fputcsv($output, array('Mã Sản Phẩm', 'Tên Sản Phẩm', 'Giá Vốn NL (Hệ 100)'));

try {
    /**
     * SQL lấy giá vốn từ phiên bản công thức mới nhất
     */
    $sql = "SELECT 
                s.ma_sp, 
                s.ten_sp,
                (SELECT SUM(thanh_tien) / (NULLIF(SUM(ti_le_phan_tram), 0) / 100)
                 FROM cong_thuc_san_pham 
                 WHERE ma_sp = s.ma_sp 
                 AND phien_ban = (SELECT MAX(phien_ban) FROM cong_thuc_san_pham WHERE ma_sp = s.ma_sp)
                ) as gia_von_nl
            FROM danh_muc_san_pham_moi s
            ORDER BY s.ma_sp ASC";

    $stmt = $pdo->query($sql);

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, array(
            $row['ma_sp'],
            $row['ten_sp'],
            round($row['gia_von_nl'], 2) // Làm tròn để dữ liệu sạch sẽ
        ));
    }

    fclose($output);
    exit;

} catch (PDOException $e) {
    die("Lỗi: " . $e->getMessage());
}