<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: api_save_stocktake.php
 * CHỨC NĂNG: Khóa sổ, gán thẳng tồn thực tế vào kho và lưu vết chênh lệch lùi ngày (Bản V8.7 - Fix Chuẩn Mã Bù)
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Phương thức tác nghiệp không hợp lệ.']);
    exit;
}

/**
 * Hàm làm sạch số lượng gửi lên từ Form (Chuyển "3,000.00" -> 3000)
 */
function cleanNumber($val) {
    if (is_numeric($val)) return (float)$val;
    if (empty($val)) return 0.0;
    return (float)str_replace([',', ' '], '', trim($val));
}

try {
    $thang_chot = $_POST['thang_chot'] ?? '';
    $ma_nls     = $_POST['ma_nl'] ?? [];

    if (empty($thang_chot) || empty($ma_nls)) {
        throw new Exception("Dữ liệu khóa sổ trống, không thể thực thi đóng kỳ kế toán!");
    }

    // Tiếp nhận mã nguyên liệu nếu người dùng bấm chốt riêng từng dòng (để trống nếu chốt toàn bộ)
    $single_ma_nl = $_POST['single_ma_nl'] ?? '';

    $pdo->beginTransaction();
    $nguoi_chot = $_SESSION['fullname'] ?? ($_SESSION['user_fullname'] ?? 'Thủ kho hệ thống');

    // TÍNH TOÁN MỐC THỜI GIAN ĐẦU VÀ CUỐI THÁNG CẦN CHỐT
    $date_obj = new DateTime($thang_chot . '-01');
    $dau_thang_chot = $thang_chot . '-01 00:00:00';
    $ngay_cuoi_thang_chot = $date_obj->format('Y-m-t 23:59:59');
    $thang_comment_text = $date_obj->format('m/Y');

    // Chuẩn bị các câu lệnh SQL
    $sql_upsert = "INSERT INTO chot_kho_dinh_ky 
                        (thang_chot, ma_nl, ton_dau_ky, tong_nhap, tong_xuat, ton_cuoi_he_thong, ton_cuoi_thuc_te, nguoi_chot, ngay_chot) 
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE 
                        ton_dau_ky = VALUES(ton_dau_ky),
                        tong_nhap = VALUES(tong_nhap),
                        tong_xuat = VALUES(tong_xuat),
                        ton_cuoi_he_thong = VALUES(ton_cuoi_he_thong),
                        ton_cuoi_thuc_te = VALUES(ton_cuoi_thuc_te),
                        nguoi_chot = VALUES(nguoi_chot),
                        ngay_chot = VALUES(ngay_chot)";
    $stmt_upsert = $pdo->prepare($sql_upsert);

    // GÁN THẲNG GIÁ TRỊ TỒN THỰC TẾ VÀO KHO TỔNG
    $sql_update_stock = "UPDATE nguyen_lieu SET so_luong_ton = ? WHERE ma_nl = ?";
    $stmt_update_stock = $pdo->prepare($sql_update_stock);

    $sql_log_bu = "INSERT INTO nhat_ky_nguyen_lieu (ma_nl, ma_giao_dich, loai_giao_dich, so_luong, nguoi_thuc_hien, ghi_chu, ngay_giao_dich) 
                   VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt_log_bu = $pdo->prepare($sql_log_bu);

    foreach ($ma_nls as $i => $ma_nl) {
        // Nếu có chỉ định chốt riêng 1 mã mà mã hiện tại không khớp thì bỏ qua vòng lặp này
        if (!empty($single_ma_nl) && $single_ma_nl !== $ma_nl) {
            continue;
        }

        $ton_dau            = cleanNumber($_POST['ton_dau_ky'][$i] ?? 0);
        $tong_nhap          = cleanNumber($_POST['tong_nhap'][$i] ?? 0);
        $tong_xuat          = cleanNumber($_POST['tong_xuat'][$i] ?? 0);
        $ton_cuoi_he_thong  = cleanNumber($_POST['ton_cuoi_he_thong'][$i] ?? 0);
        $ton_cuoi_thuc_te   = cleanNumber($_POST['ton_cuoi_thuc_te'][$i] ?? 0);

        // =========================================================================
        // BƯỚC 1: XÓA BỎ BÚT TOÁN BÙ CŨ CỦA RIÊNG MÃ NÀY TRONG THÁNG (NẾU CHỐT LẠI)
        // Sử dụng cú pháp wildcard tương thích với cấu trúc mã giao dịch kiểm kê
        // =========================================================================
        $clean_ma_nl = str_replace('-', '', $ma_nl);
        $stmt_clear_old = $pdo->prepare("DELETE FROM nhat_ky_nguyen_lieu WHERE ma_giao_dich LIKE ? AND ma_nl = ? AND ngay_giao_dich >= ? AND ngay_giao_dich <= ?");
        $stmt_clear_old->execute(["KK-%-" . $clean_ma_nl, $ma_nl, $dau_thang_chot, $ngay_cuoi_thang_chot]);

        // =========================================================================
        // BƯỚC 2: GHI VẾT HỒ SƠ CHỐT KHO VÀ GÁN THẲNG KHO TỔNG
        // =========================================================================
        
        // 2.1 Lưu lịch sử chốt vào bảng chot_kho_dinh_ky
        $stmt_upsert->execute([
            $thang_chot, 
            $ma_nl, 
            $ton_dau, 
            $tong_nhap, 
            $tong_xuat, 
            $ton_cuoi_he_thong, 
            $ton_cuoi_thuc_te, 
            $nguoi_chot, 
            $ngay_cuoi_thang_chot
        ]);

        // 2.2 Gán thẳng tồn thực tế vào nguyen_lieu.so_luong_ton
        $stmt_update_stock->execute([$ton_cuoi_thuc_te, $ma_nl]);

        // 2.3 Tính chênh lệch để sinh bút toán nhật ký thống kê/theo dõi
        $chenh_lech = $ton_cuoi_thuc_te - $ton_cuoi_he_thong;
        if (abs($chenh_lech) >= 0.001) {
            // Định dạng mã phiếu bù độc bản chứa mã nguyên liệu để dễ dàng dọn dẹp khi chốt lại
            $ma_phieu_bu = "KK-" . date('ymdHis') . "-" . $i . "-" . $clean_ma_nl;
            
            if ($chenh_lech > 0) {
                $loai_giao_dich_bu = 'NHAP_KIEM_KE_BU';
                $trang_thai_text = "Thừa bãi so với sổ sách";
            } else {
                $loai_giao_dich_bu = 'XUAT_KIEM_KE_BU';
                $trang_thai_text = "Hao hụt so với sổ sách";
            }

            $dien_giai_bu = "Bút toán điều chỉnh kiểm kê cuối tháng " . $thang_comment_text . ". Lệch: " . $trang_thai_text . " " . number_format(abs($chenh_lech), 2);
            
            $stmt_log_bu->execute([
                $ma_nl,
                $ma_phieu_bu,
                $loai_giao_dich_bu,
                abs($chenh_lech),
                $nguoi_chot,
                $dien_giai_bu,
                $ngay_cuoi_thang_chot
            ]);
        }
    }

    $pdo->commit();
    echo json_encode([
        'success' => true, 
        'message' => 'Hệ thống AMIBOND đã cập nhật tồn thực tế trực tiếp vào kho và khóa sổ thành công!'
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode([
        'success' => false, 
        'message' => 'Lỗi hệ thống tác nghiệp khóa sổ: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
exit;