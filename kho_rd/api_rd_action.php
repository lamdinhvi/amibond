<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: api_rd_action.php
 * PHÂN HỆ: R&D - Xử lý Nhập / Xuất kho thí nghiệm biến động theo quy cách độc lập
 * CẬP NHẬT: Quản lý theo cặp (Tên + Quy cách) và đồng bộ hạn sử dụng chi tiết đợt mẫu
 */
require '../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die('Phương thức truy cập không hợp lệ.');
}

try {
    // 1. Tiếp nhận và làm sạch dữ liệu đầu vào từ Form giao dịch R&D
    $loai_giao_dich     = $_POST['loai_giao_dich'] ?? '';
    $ten_nl_thu_nghiem  = trim($_POST['ten_nl_thu_nghiem'] ?? '');
    $so_luong           = (float)($_POST['so_luong'] ?? 0);
    $don_vi_tinh        = trim($_POST['don_vi_tinh'] ?? 'kg');
    $quy_cach           = trim($_POST['quy_cach'] ?? 'Hàng mẫu lẻ'); // Tiếp nhận quy cách (Chai 1kg, can 25kg, phuy...)
    $nha_cung_cap       = trim($_POST['nha_cung_cap'] ?? '');
    $han_su_dung        = trim($_POST['han_su_dung'] ?? ''); // Định dạng Y-m-d từ input date (nếu có)
    $ghi_chu            = trim($_POST['ghi_chu'] ?? '');

    if (empty($ten_nl_thu_nghiem) || $so_luong <= 0) {
        throw new Exception("Tên nguyên liệu thử nghiệm và số lượng biến động bắt buộc phải hợp lệ!");
    }

    $pdo->beginTransaction();

    // 2. [CORE LOGIC] Kiểm tra trùng lặp dựa trên cả TÊN và QUY CÁCH đóng gói
    $sql_check = "SELECT id, so_luong_ton FROM nguyen_lieu_thu_nghiem WHERE ten_nl_thu_nghiem = ? AND quy_cach = ? FOR UPDATE";
    $stmt = $pdo->prepare($sql_check);
    $stmt->execute([$ten_nl_thu_nghiem, $quy_cach]);
    $existing = $stmt->fetch();

    if ($existing) {
        // Tồn tại hóa chất có cùng quy cách -> Tiến hành cập nhật số dư kho bãi
        $id_nl_thu_nghiem = $existing['id'];
        
        if ($loai_giao_dich === 'NHAP_MAU') {
            $pdo->prepare("UPDATE nguyen_lieu_thu_nghiem SET so_luong_ton = so_luong_ton + ? WHERE id = ?")
                ->execute([$so_luong, $id_nl_thu_nghiem]);
        } else { // XUAT_TEST
            if ((float)$existing['so_luong_ton'] < $so_luong) {
                throw new Exception("Lỗi định lượng: Lượng tồn hiện tại của quy cách [{$quy_cach}] không đủ để xuất test phá mẫu!");
            }
            $pdo->prepare("UPDATE nguyen_lieu_thu_nghiem SET so_luong_ton = so_luong_ton - ? WHERE id = ?")
                ->execute([$so_luong, $id_nl_thu_nghiem]);
        }
    } else {
        // Chưa từng tồn tại hóa chất đi kèm quy cách này
        if ($loai_giao_dich === 'XUAT_TEST') {
            throw new Exception("Nguyên liệu mẫu đi kèm quy cách [{$quy_cach}] chưa từng tồn tại trong kho phòng Lab, không thể xuất!");
        }
        
        // Thực hiện chèn mới danh mục nguyên liệu thử nghiệm R&D kèm trường Quy cách
        $sql_ins_nl = "INSERT INTO nguyen_lieu_thu_nghiem (ten_nl_thu_nghiem, nha_cung_cap, so_luong_ton, don_vi_tinh, quy_cach, ghi_chu) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt_ins = $pdo->prepare($sql_ins_nl);
        $stmt_ins->execute([$ten_nl_thu_nghiem, $nha_cung_cap, $so_luong, $don_vi_tinh, $quy_cach, $ghi_chu]);
        $id_nl_thu_nghiem = $pdo->lastInsertId();
    }

    // 3. GHI NHẬT KÝ CHI TIẾT (Theo dõi vết Ngày nhập và Hạn sử dụng của từng đợt hàng)
    $ma_phieu = "TN-" . date('ymdHis');
    
    // Nếu có nhập hạn sử dụng thì lưu, không thì gán NULL
    $hsd_value = !empty($han_su_dung) ? $han_su_dung : null;

    // LƯU Ý: Đảm bảo bảng nhat_ky_kho_thi_nghiem đã được cấu hình thêm cột `han_su_dung` DATE NULL
    $sql_log = "INSERT INTO nhat_ky_kho_thi_nghiem 
                    (id_nl_thu_nghiem, ma_phieu, loai_giao_dich, so_luong, ngay_giao_dich, han_su_dung, nguoi_thuc_hien, ghi_chu) 
                VALUES (?, ?, ?, ?, NOW(), ?, ?, ?)";
    $stmt_log = $pdo->prepare($sql_log);
    $stmt_log->execute([
        $id_nl_thu_nghiem, 
        $ma_phieu, 
        $loai_giao_dich, 
        $so_luong, 
        $hsd_value, 
        'Phòng Kỹ Thuật / R&D Lab', 
        $ghi_chu
    ]);

    $pdo->commit();
    
    // Điều hướng an toàn về dashboard kèm tín hiệu thành công
    header("Location: dashboard_rd.php?success=1");
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    die("<div style='padding:20px; color:#991b1b; background:#fee2e2; border:1px solid #fca5a5; font-family:sans-serif; border-radius:8px;'>
            <strong>❌ LỖI THAO TÁC KHO THÍ NGHIỆM AMIBOND:</strong><br>" . htmlspecialchars($e->getMessage()) . "
            <br><br><a href='dashboard_rd.php' style='color:#0284c7; font-weight:bold; text-decoration:none;'>➔ Quay trở lại giao diện bãi mẫu</a>
         </div>");
}