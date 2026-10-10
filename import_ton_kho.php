<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Công cụ flat: Nạp số lượng tồn đầu kỳ tháng 6 từ file kiểm kho vào bảng nguyen_lieu
 */
require 'config.php';

// Tên file CSV đã được xuất từ Excel kiểm kho của bạn
$csv_file = 'kiem_kho_t6.csv';

if (!file_exists($csv_file)) {
    die("Lỗi: Không tìm thấy file dữ liệu kiểm kho '$csv_file' trong thư mục.");
}

try {
    $pdo->beginTransaction();
    
    $file = fopen($csv_file, 'r');
    
    // Bỏ qua 3 dòng tiêu đề đầu tiên của file (Dòng tiêu đề, dòng trống, dòng tên cột)
    fgetcsv($file);
    fgetcsv($file);
    fgetcsv($file);
    
    $success_count = 0;
    $error_count = 0;
    
    // Chuẩn bị sẵn câu lệnh SQL UPDATE tối ưu hiệu năng
    $stmt = $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = ? WHERE ma_nl = ?");
    
    while (($row = fgetcsv($file)) !== FALSE) {
        // Cột 0 là Mã nguyên vật liệu (VD: 10001)
        // Cột 4 là Số lượng tồn (VD: 6650)
        $ma_nl = trim($row[0] ?? '');
        $so_luong_ton = isset($row[4]) ? (float)str_replace(',', '', $row[4]) : 0;
        
        // Chỉ xử lý nếu dòng đó có Mã nguyên liệu
        if (!empty($ma_nl) && is_numeric($ma_nl)) {
            $stmt->execute([$so_luong_ton, $ma_nl]);
            
            if ($stmt->rowCount() > 0) {
                $success_count++;
            } else {
                // Trường hợp mã có trong file nhưng không tồn tại trong bảng nguyen_lieu
                $error_count++;
            }
        }
    }
    
    fclose($file);
    $pdo->commit();
    
    echo "<h3>KẾT QUẢ ĐỒNG BỘ FLAT ERP AMIBOND:</h3>";
    echo "• Đã cập nhật thành công: <b style='color:green;'>$success_count</b> mã nguyên liệu.<br>";
    if ($error_count > 0) {
        echo "• Không tìm thấy để cập nhật: <b style='color:orange;'>$error_count</b> mã (Mã lệch giữa danh mục và file kho).<br>";
    }
    
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    die("Lỗi thực thi nạp kho: " . $e->getMessage());
}