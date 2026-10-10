<?php
require 'config.php';

// Thiết lập header trả về JSON
header('Content-Type: application/json');

$ma_sp = $_GET['ma_sp'] ?? '';
$version = $_GET['v'] ?? '';

if (empty($ma_sp) || empty($version)) {
    echo json_encode(['success' => false, 'message' => 'Thiếu tham số sản phẩm hoặc phiên bản']);
    exit;
}

try {
    // Truy vấn lấy chi tiết công thức kèm giá mới nhất của từng nguyên liệu
    $sql = "SELECT 
                ct.ma_nl, 
                ct.ti_le_phan_tram,
                -- Lấy giá mới nhất của nguyên liệu tại thời điểm hiện tại
                (SELECT g.gia_nl 
                 FROM gia_nguyen_lieu g 
                 WHERE g.ma_nl = ct.ma_nl AND g.ngay_ap_dung <= CURDATE() 
                 ORDER BY g.ngay_ap_dung DESC, g.id DESC LIMIT 1) as gia_hien_tai
            FROM cong_thuc_san_pham ct
            WHERE ct.ma_sp = ? AND ct.phien_ban = ?
            ORDER BY ct.id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$ma_sp, $version]);
    $details = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($details) {
        // Chuyển đổi kiểu dữ liệu số trước khi trả về
        foreach ($details as &$item) {
            $item['ti_le_phan_tram'] = (float)$item['ti_le_phan_tram'];
            $item['gia_hien_tai'] = (float)($item['gia_hien_tai'] ?? 0);
        }
        echo json_encode($details);
    } else {
        echo json_encode([]);
    }

} catch (PDOException $e) {
    // Trả về lỗi nếu có vấn đề về Database
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}