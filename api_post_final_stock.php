<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Tệp API: Phê Duyệt Chốt Kho & Trừ Tồn Kho Thực Tế Vật Tư (V1.8 - Fallback Production Date Standard)
 * Xử lý: Khi hạch toán trừ kho, nếu không chọn ngày mới thì mặc định lấy ngay_san_xuat của mẻ nấu.
 */
error_reporting(0);
ini_set('display_errors', 0);

require 'config.php';
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Phương thức truy vấn không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$id_phieu        = isset($_POST['id_phieu']) ? (int)$_POST['id_phieu'] : 0;
$ids_chi_tiet    = $_POST['id_chi_tiet'] ?? [];
$ma_nls          = $_POST['ma_nl'] ?? [];
$kl_thuc_tes     = $_POST['kl_thuc_te'] ?? [];
$ngay_xuat_input = trim($_POST['ngay_xuat_kho'] ?? '');

$nguoi_thuc_hien = $_SESSION['fullname'] ?? ($_SESSION['user_fullname'] ?? 'Quản trị viên');

try {
    if ($id_phieu <= 0) {
        throw new Exception("Mã định danh phiếu xuất kho nháp không hợp lệ.");
    }

    // 1. KIỂM TRA PHIẾU VÀ TRUY VẤN THÊM CỘT ngay_san_xuat BÊN LOG LỆNH SẢN XUẤT
    $sql_check = "SELECT px.trang_thai, px.ma_lo, px.ngay_tao, log.ngay_san_xuat 
                  FROM phieu_xuat_kho_san_xuat px
                  LEFT JOIN lenh_san_xuat_log log ON px.ma_lo = log.ma_lo
                  WHERE px.id = ? LIMIT 1";
    $stmt_check = $pdo->prepare($sql_check);
    $stmt_check->execute([$id_phieu]);
    $phieu_status = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if (!$phieu_status) {
        throw new Exception("Không tìm thấy phiếu xuất tương ứng trên máy chủ.");
    }

    if ($phieu_status['trang_thai'] === 'DA_XUAT_KHO') {
        throw new Exception("Lỗi nghiêm trọng: Phiếu này đã được chốt trừ kho vật lý trước đó rồi!");
    }

    // 🌟 XÁC ĐỊNH NGÀY HẠCH TOÁN:
    // 1. Ưu tiên Ngày do thủ kho chọn trên giao diện đối soát.
    // 2. Nếu trống, ưu tiên lấy ngay_san_xuat từ lenh_san_xuat_log.
    // 3. Cuối cùng mới lấy ngay_tao của phiếu hoặc thời gian hiện tại.
    if (!empty($ngay_xuat_input)) {
        $ngay_hach_toan = date('Y-m-d H:i:s', strtotime($ngay_xuat_input));
    } elseif (!empty($phieu_status['ngay_san_xuat'])) {
        $ngay_hach_toan = $phieu_status['ngay_san_xuat'];
    } else {
        $ngay_hach_toan = !empty($phieu_status['ngay_tao']) ? $phieu_status['ngay_tao'] : date('Y-m-d H:i:s');
    }

    // Sinh mã giao dịch chuẩn ERP (Ví dụ: PXV-20260805-15)
    $ma_giao_dich = "PXV-" . date('Ymd', strtotime($ngay_hach_toan)) . "-" . $id_phieu;

    $pdo->beginTransaction();

    // 2. CHUẨN BỊ CÁC CÂU LỆNH SQL
    $stmt_update_ct = $pdo->prepare("UPDATE phieu_xuat_kho_san_xuat_chi_tiet SET ma_nl = ?, kl_thuc_te = ? WHERE id = ?");
    $stmt_insert_ct = $pdo->prepare("INSERT INTO phieu_xuat_kho_san_xuat_chi_tiet (id_phieu, ma_nl, kl_ly_thuyet, kl_thuc_te) VALUES (?, ?, 0.00, ?)");
    $stmt_minus_stock = $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton - ? WHERE ma_nl = ?");
    
    $sql_nhat_ky = "INSERT INTO nhat_ky_nguyen_lieu (ma_nl, ma_giao_dich, ma_lo_sx, loai_giao_dich, so_luong, ngay_giao_dich, nguoi_thuc_hien, ghi_chu) 
                    VALUES (?, ?, ?, 'XUAT_SAN_XUAT', ?, ?, ?, ?)";
    $stmt_nhat_ky = $pdo->prepare($sql_nhat_ky);

    // 3. DUYỆT CÁC DÒNG VẬT TƯ ĐỂ KHẤU TRỪ KHO
    foreach ($ids_chi_tiet as $index => $id_ct) {
        $ma_nl_chot = trim($ma_nls[$index] ?? '');
        $kl_thuc_te_chot = (float)($kl_thuc_tes[$index] ?? 0);
        $id_ct = (int)$id_ct;

        if (empty($ma_nl_chot)) {
            throw new Exception("Có dòng vật tư bị để trống mã nguyên liệu.");
        }

        if ($id_ct > 0) {
            $stmt_update_ct->execute([$ma_nl_chot, $kl_thuc_te_chot, $id_ct]);
        } else {
            $stmt_insert_ct->execute([$id_phieu, $ma_nl_chot, $kl_thuc_te_chot]);
        }

        if ($kl_thuc_te_chot > 0) {
            $stmt_minus_stock->execute([$kl_thuc_te_chot, $ma_nl_chot]);
            
            $ghi_chu_he_thong = "Hệ thống khấu trừ kho mẻ sản xuất số lô: " . $phieu_status['ma_lo'];
            if ($id_ct === 0) {
                $ghi_chu_he_thong .= " (Hóa chất phát sinh thêm ngoài công thức)";
            }
            
            $stmt_nhat_ky->execute([
                $ma_nl_chot, 
                $ma_giao_dich, 
                $phieu_status['ma_lo'], 
                $kl_thuc_te_chot, 
                $ngay_hach_toan,
                $nguoi_thuc_hien, 
                $ghi_chu_he_thong
            ]);
        }
    }

    // 4. CẬP NHẬT TRẠNG THÁI PHIẾU XUẤT KHO SẢN XUẤT & LƯU NGÀY HẠCH TOÁN
    $sql_close_phieu = "UPDATE phieu_xuat_kho_san_xuat 
                        SET trang_thai = 'DA_XUAT_KHO', 
                            ngay_xuat_thuc_te = NOW(), 
                            ngay_xuat_kho = ?, 
                            nguoi_duyet = ? 
                        WHERE id = ?";
    $pdo->prepare($sql_close_phieu)->execute([$ngay_hach_toan, $nguoi_thuc_hien, $id_phieu]);

    // 5. ĐỔI TRẠNG THÁI SANG 'DA_HOAN_THANH' BÊN LOG LỆNH SẢN XUẤT
    $sql_close_log = "UPDATE lenh_san_xuat_log SET trang_thai = 'DA_HOAN_THANH' WHERE ma_lo = ?";
    $pdo->prepare($sql_close_log)->execute([$phieu_status['ma_lo']]);

    $pdo->commit();

    echo json_encode([
        'status' => 'success',
        'message' => "Tồn kho nguyên liệu lô {$phieu_status['ma_lo']} đã khấu trừ thành công (Hạch toán ngày SX: " . date('d/m/Y H:i', strtotime($ngay_hach_toan)) . ")."
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    
    echo json_encode([
        'status' => 'error',
        'message' => "Lỗi tác nghiệp kho: " . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}