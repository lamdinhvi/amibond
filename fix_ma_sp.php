<?php
require 'config.php'; // Đảm bảo đường dẫn đúng đến file kết nối của Vũ

try {
    $pdo->beginTransaction();

    // Bước 1: Tạm thời vô hiệu hóa kiểm tra khóa ngoại để tránh lỗi 1451
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

    // Danh sách các bảng cần cập nhật mã SP
    // Vũ liệt kê tất cả các bảng đang dùng ma_sp ở đây
    $tables = [
        'danh_muc_san_pham_moi',
        'quan_ly_gia_thanh',
        'cong_thuc_san_pham',
    ];

    $count = 0;
    foreach ($tables as $table) {
        // Lệnh này lấy phần sau dấu cách cuối cùng: "AMIPOL 3100A" -> "3100A"
        $sql = "UPDATE `$table` 
                SET ma_sp = SUBSTRING_INDEX(ma_sp, ' ', -1) 
                WHERE ma_sp LIKE '% %'";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
        $count += $stmt->rowCount();
        echo "Đã cập nhật bảng: $table <br>";
    }

    // Bước 2: Bật lại kiểm tra khóa ngoại
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

    $pdo->commit();
    echo "---<br>Cập nhật thành công! Tổng cộng có $count dòng đã thay đổi.";

} catch (Exception $e) {
    $pdo->rollBack();
    echo "Lỗi nghiêm trọng: " . $e->getMessage();
}