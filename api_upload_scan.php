<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Quản Lý Lịch Sử Sản Xuất - API UPLOAD BATCH CARD - V2.5.5
 * Nâng cấp: 
 * 1. Phân tách cấu trúc thư mục lưu trữ động theo Năm/Tháng để chống lag hệ điều hành.
 * 2. Kiểm tra mã MIME bảo mật tuyệt đối, chống upload mã độc thực thi (.php).
 * 3. Tự động tối ưu, nén dung lượng ảnh chụp từ phân xưởng để tiết kiệm ổ cứng.
 */
require 'config.php';
header('Content-Type: text/html; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['scan_file'])) {
    $ma_lo = trim($_POST['ma_lo']);
    $file = $_FILES['scan_file'];
    
    // --- 1. KIỂM TRA LỖI UPLOAD TỪ TRÌNH DUYỆT ---
    if ($file['error'] !== UPLOAD_ERR_OK) {
        die("Lỗi Upload từ trình duyệt: Mã lỗi " . $file['error'] . " (Có thể file quá lớn so với cấu hình post_max_size trong php.ini)");
    }

    // --- 2. KIỂM TRA ĐỊNH DẠNG ĐUÔI FILE (BƯỚC VÒNG NGOÀI) ---
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed_ext = ['jpg', 'jpeg', 'png', 'pdf'];
    if (!in_array($ext, $allowed_ext)) {
        die("Lỗi: Hệ thống chỉ cho phép tải file ảnh (JPG, PNG) hoặc tập tin định dạng PDF.");
    }

    // --- 3. BẢO MẬT KHÁCH QUAN: KIỂM TRA MÈ MIME THỰC TẾ (CHỐNG PHẦN MỀM ĐỘC HẠI) ---
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $real_mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowed_mimes = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
    if (!in_array($real_mime, $allowed_mimes)) {
        die("Lỗi bảo mật: Cấu trúc tệp tin thực tế không khớp với phần mở rộng. Nghi ngờ tệp tin giả mạo!");
    }

    // --- 4. THIẾT LẬP THƯ MỤC ĐỘNG THEO NĂM/THÁNG (CHỐNG LAG HỆ THỐNG FILE) ---
    $year = date('Y');
    $month = date('m');
    $target_dir = "uploads_scan/" . $year . "/" . $month . "/";
    
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true); // Tạo thư mục phân cấp, quyền 755 an toàn hơn 777
    }

    // --- 5. TẠO TÊN FILE PHẲNG AN TOÀN ---
    $safe_ma_lo = preg_replace('/[^A-Za-z0-9\-]/', '_', $ma_lo);
    $new_filename = "batch_" . $safe_ma_lo . "_" . time() . "." . $ext;
    $target_path = $target_dir . $new_filename;

    // --- 6. XỬ LÝ NÉN VÀ DI CHUYỂN TỆP TIN TỐI ƯU ---
    $upload_success = false;

    if ($ext !== 'pdf' && function_exists('imagecreatefromjpeg')) {
        // Nếu là FILE ẢNH và máy chủ có hỗ trợ thư viện GD: Tiến hành nén ảnh chủ động
        list($width, $height) = getimagesize($file['tmp_name']);
        
        // Khởi tạo đối tượng ảnh tùy theo đuôi file ban đầu
        if ($ext === 'png') {
            $image = @imagecreatefrompng($file['tmp_name']);
        } else {
            $image = @imagecreatefromjpeg($file['tmp_name']);
        }

        if ($image) {
            // Thực hiện chuyển đổi và lưu nén chất lượng về mức 75% dạng JPEG để dung lượng siêu nhẹ
            // Đổi đuôi lưu trữ thực tế sang .jpg để đồng bộ
            if ($ext === 'png') {
                $target_path = str_replace('.png', '.jpg', $target_path);
            }
            
            if (imagejpeg($image, $target_path, 75)) {
                $upload_success = true;
            }
            imagedestroy($image); // Giải phóng bộ nhớ RAM máy chủ ngay lập tức
        }
    }

    // Nếu là file PDF hoặc luồng nén ảnh thô thất bại -> Sử dụng phương thức di chuyển file vật lý mặc định
    if (!$upload_success) {
        if (move_uploaded_file($file['tmp_name'], $target_path)) {
            $upload_success = true;
        }
    }

    // --- 7. GHI SỔ CẬP NHẬT ĐƯỜNG DẪN VÀO CƠ SỞ DỮ LIỆU ---
    if ($upload_success) {
        try {
            $stmt = $pdo->prepare("UPDATE lenh_san_xuat_log SET file_scan = ? WHERE ma_lo = ?");
            $stmt->execute([$target_path, $ma_lo]);
            
            echo "<script>alert('Ghi sổ hồ sơ lô sản xuất thành công!'); window.location.href='production_history.php';</script>";
            exit();
        } catch (Exception $e) {
            // Nếu lỗi DB, thực hiện xóa file vật lý vừa lưu để tránh rác ổ cứng
            if (file_exists($target_path)) { @unlink($target_path); }
            die("Lỗi hạch toán cơ sở dữ liệu AMIBOND: " . $e->getMessage());
        }
    } else {
        die("Lỗi: Không thể hạch toán lưu file. Vui lòng kiểm tra lại quyền cấu hình ghi thư mục của máy chủ.");
    }
} else {
    die("Yêu cầu tác nghiệp không hợp lệ.");
}