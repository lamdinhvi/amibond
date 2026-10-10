<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * File: process.php (Hạch toán xử lý lõi nghiệp vụ vật tư & cấu hình kho bãi)
 * Tối ưu: Đồng bộ biến danh_muc_nl kích hoạt liên thông gương soi thời gian thực & Quản lý Session Alert
 */
require 'config.php'; // File này đã có session_start() và ob_start()

// --- KIỂM TRA ĐĂNG NHẬP ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Lấy thông tin người dùng từ Session
$user_fullname = $_SESSION['fullname'] ?? 'Quản trị viên';
$user_role     = $_SESSION['role'] ?? '';
$redirect_url  = $_SERVER['HTTP_REFERER'] ?? 'index.php';

// --- 1. XỬ LÝ CẬP NHẬT GIÁ VÀ MÔ TẢ CHO NGUYÊN LIỆU ĐANG CÓ ---
if (isset($_POST['update_price'])) {
    $ma_nl  = trim($_POST['ma_nl'] ?? '');
    $gia_nl = (isset($_POST['gia_nl']) && $_POST['gia_nl'] !== '') ? (float)$_POST['gia_nl'] : 0.0;
    $mo_ta  = trim($_POST['mo_ta'] ?? ''); 
    $ngay   = !empty($_POST['ngay_ap_dung']) ? $_POST['ngay_ap_dung'] : date('Y-m-d');

    try {
        $pdo->beginTransaction();

        // Bước A: Cập nhật thông tin mô tả ở bảng gốc (nguyen_lieu)
        $stmt_update_info = $pdo->prepare("UPDATE nguyen_lieu SET mo_ta = ? WHERE ma_nl = ?");
        $stmt_update_info->execute([$mo_ta, $ma_nl]);

        // Bước B: Lấy giá gần nhất để so sánh
        $stmt_old_price = $pdo->prepare("SELECT gia_nl FROM gia_nguyen_lieu WHERE ma_nl = ? ORDER BY ngay_ap_dung DESC, id DESC LIMIT 1");
        $stmt_old_price->execute([$ma_nl]);
        $old_price = $stmt_old_price->fetchColumn() ?: 0;

        // Bước C: Ghi lịch sử biến động nếu giá thay đổi
        if (abs($old_price - $gia_nl) > 0.001) { 
            $stmt_hist = $pdo->prepare("INSERT INTO lich_su_gia (ma_nl, gia_cu, gia_moi, ngay_thay_doi) VALUES (?, ?, ?, NOW())");
            $stmt_hist->execute([$ma_nl, $old_price, $gia_nl]);
        }

        // Bước D: Chèn/Cập nhật giá mới vào bảng gia_nguyen_lieu
        $sql_price = "INSERT INTO gia_nguyen_lieu (ma_nl, gia_nl, ngay_ap_dung) 
                      VALUES (?, ?, ?) 
                      ON DUPLICATE KEY UPDATE gia_nl = VALUES(gia_nl)";
        $stmt_price = $pdo->prepare($sql_price);
        $stmt_price->execute([$ma_nl, $gia_nl, $ngay]);

        // Bước E: ĐỒNG BỘ GIÁ VÀO CÔNG THỨC
        try {
            $sql_sync = "UPDATE cong_thuc_san_pham SET thanh_tien = (? * ti_le_phan_tram / 100) WHERE ma_nl = ?";
            $stmt_sync = $pdo->prepare($sql_sync);
            $stmt_sync->execute([$gia_nl, $ma_nl]);
        } catch (PDOException $e_sync) {
            error_log("Cảnh báo: Lỗi đồng bộ thanh_tien vào công thức.");
        }

        $pdo->commit();
        $_SESSION['success_msg'] = "Cập nhật giá nguyên liệu '{$ma_nl}' thành công!";
        header("Location: input.php?msg=success");
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['error_msg'] = "LỖI CẬP NHẬT GIÁ: " . $e->getMessage();
        header("Location: " . $redirect_url);
        exit();
    }
}

// --- 2. XỬ LÝ ĐĂNG KÝ MÃ NGUYÊN LIỆU MỚI HOÀN TOÀN ---
if (isset($_POST['add_new_material'])) {
    $ma_nl       = strtoupper(trim($_POST['ma_nl'] ?? ''));
    $ma_nhom     = strtoupper(trim($_POST['ma_nhom'] ?? ''));
    $ghi_chu_nhom = trim($_POST['ghi_chu_nhom'] ?? ''); 
    $danh_muc_nl  = trim($_POST['danh_muc_nl'] ?? 'SX_THUAN');
    $ten_nl       = trim($_POST['ten_nl'] ?? '');
    $ten_nl_sx    = trim($_POST['ten_nl_sx'] ?? ''); 
    $mo_ta        = trim($_POST['mo_ta'] ?? '');    
    $gia_nl       = (isset($_POST['gia_nl']) && $_POST['gia_nl'] !== '') ? (float)$_POST['gia_nl'] : 0.0;
    $dvt          = !empty($_POST['don_vi_tinh']) ? trim($_POST['don_vi_tinh']) : 'kg';
    $ngay_ad      = !empty($_POST['ngay_ap_dung']) ? $_POST['ngay_ap_dung'] : date('Y-m-d'); 

    if (empty($ten_nl_sx)) $ten_nl_sx = $ten_nl;

    try {
        if (empty($ma_nl) || empty($ten_nl)) {
            throw new Exception("Mã nguyên liệu và tên nguyên liệu không được để trống!");
        }

        $pdo->beginTransaction();

        // Kiểm tra trùng mã NL
        $check = $pdo->prepare("SELECT COUNT(*) FROM nguyen_lieu WHERE UPPER(TRIM(ma_nl)) = UPPER(TRIM(?))");
        $check->execute([$ma_nl]);
        if ($check->fetchColumn() > 0) throw new Exception("Mã nguyên liệu '{$ma_nl}' đã tồn tại trên hệ thống.");

        // A. Chèn vào bảng danh mục nguyên liệu gốc
        $sql_nl = "INSERT INTO nguyen_lieu (ma_nl, ma_nhom, ghi_chu_nhom, danh_muc_nl, ten_nl, ten_nl_sx, mo_ta, don_vi_tinh) 
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $pdo->prepare($sql_nl)->execute([$ma_nl, $ma_nhom, $ghi_chu_nhom, $danh_muc_nl, $ten_nl, $ten_nl_sx, $mo_ta, $dvt]);

        // B. Chèn giá khởi tạo vào bảng giá
        $sql_gia = "INSERT INTO gia_nguyen_lieu (ma_nl, gia_nl, ngay_ap_dung) VALUES (?, ?, ?)";
        $pdo->prepare($sql_gia)->execute([$ma_nl, $gia_nl, $ngay_ad]);

        $pdo->commit();
        $_SESSION['success_msg'] = "Tạo mới nguyên liệu '{$ma_nl}' thành công!";
        header("Location: add_material.php?msg=success");
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['error_msg'] = "LỖI ĐĂNG KÝ NGUYÊN LIỆU: " . $e->getMessage();
        header("Location: " . $redirect_url);
        exit();
    }
}

// --- 3. XỬ LÝ LƯU TẠO MÃ SẢN PHẨM MỚI (TRẢ VỀ JSON CHO AJAX) ---
if (isset($_POST['add_new_product_ajax']) || isset($_POST['add_new_product'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $ma_sp         = strtoupper(trim($_POST['ma_sp'] ?? ''));
    $ma_thuong_mai = trim($_POST['ma_thuong_mai'] ?? ''); 
    $ten_sp        = trim($_POST['ten_sp'] ?? '');
    $ung_dung      = trim($_POST['ung_dung'] ?? ''); // <--- Bổ sung nhận biến ứng dụng sản phẩm
    $ghi_chu       = trim($_POST['ghi_chu'] ?? '');
    $hang_san_ban  = 1; 

    try {
        if (empty($ma_sp)) {
            echo json_encode(['status' => 'error', 'message' => 'Mã sản phẩm không được để trống!'], JSON_UNESCAPED_UNICODE);
            exit();
        }

        // BƯỚC 1: KIỂM TRA MÃ SẢN PHẨM ĐÃ TỒN TẠI TRONG CSDL CHƯA
        $check = $pdo->prepare("SELECT COUNT(*) FROM danh_muc_san_pham_moi WHERE UPPER(TRIM(ma_sp)) = UPPER(TRIM(?))");
        $check->execute([$ma_sp]);
        
        if ($check->fetchColumn() > 0) {
            // Trả về lỗi trùng mã để Modal giữ nguyên màn hình và báo lỗi
            echo json_encode([
                'status'  => 'error', 
                'message' => "⚠️ Mã sản phẩm '{$ma_sp}' đã tồn tại trong hệ thống! Vui lòng đặt mã khác."
            ], JSON_UNESCAPED_UNICODE);
            exit();
        }

        // BƯỚC 2: NẾU CHƯA TỒN TẠI -> THỰC HIỆN THÊM MỚI (Bao gồm cột ung_dung)
        $sql = "INSERT INTO danh_muc_san_pham_moi (ma_sp, ma_thuong_mai, hang_san_ban, ten_sp, ung_dung, ghi_chu) 
                VALUES (?, ?, ?, ?, ?, ?)";
        $pdo->prepare($sql)->execute([$ma_sp, $ma_thuong_mai, $hang_san_ban, $ten_sp, $ung_dung, $ghi_chu]);

        // Trả về tín hiệu thành công để Modal tự đóng và chuyển hướng
        echo json_encode([
            'status'   => 'success',
            'message'  => "Tạo mới sản phẩm '{$ma_sp}' thành công!",
            'redirect' => "manage_recipe.php?ma_sp=" . urlencode($ma_sp)
        ], JSON_UNESCAPED_UNICODE);
        exit();

    } catch (Exception $e) {
        echo json_encode([
            'status'  => 'error', 
            'message' => "LỖI TẠO MÃ HÀNG: " . $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }
}
?>