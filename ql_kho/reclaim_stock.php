<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Xử lý: Thu hồi hàng lẻ về bồn & Hoàn trả vỏ bao bì (V4.5)
 * Logic: Trừ mã Con/Hàng lẻ -> Cộng lại mã Mẹ (Hàng lỏng) -> Thu hồi vỏ vật tư
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    header('Content-Type: application/json');
    
    $ma_sp_root  = trim($_POST['ma_sp'] ?? ''); // Mã sản phẩm mẹ (Ví dụ: A3200A)
    $ma_lo_nguon = trim($_POST['ma_lo'] ?? ''); 
    $so_luong    = (float)($_POST['so_luong'] ?? 0);
    $ma_lo_dich  = trim($_POST['ma_lo_moi'] ?? $ma_lo_nguon); 

    try {
        $pdo->beginTransaction();

        // --- BƯỚC 1: KIỂM TRA TỒN TẠI HÀNG LẺ ---
        $stmt_check = $pdo->prepare("SELECT id FROM kho_thanh_pham_chi_tiet 
                                     WHERE ma_sp = ? AND ma_lo = ? AND quy_cach = 'Hàng lẻ' AND so_kien >= ?");
        $stmt_check->execute([$ma_sp_root, $ma_lo_nguon, $so_luong]);
        
        if (!$stmt_check->fetch()) {
            throw new Exception("Lỗi: Lô $ma_lo_nguon không đủ $so_luong kg hàng lẻ để thu hồi.");
        }

        // --- BƯỚC 2: TRỪ HÀNG LẺ Ở KHO CHI TIẾT ---
        $pdo->prepare("UPDATE kho_thanh_pham_chi_tiet 
                       SET so_kien = so_kien - ? 
                       WHERE ma_sp = ? AND ma_lo = ? AND quy_cach = 'Hàng lẻ'")
            ->execute([$so_luong, $ma_sp_root, $ma_lo_nguon]);

        // --- BƯỚC 3: CỘP LẠI VÀO KHO TỔNG (HÀNG MẸ) ---
        // Cập nhật bảng ton_kho_hien_tai để trang item_list.php hiển thị đúng
        $pdo->prepare("UPDATE ton_kho_hien_tai SET so_luong_ton = so_luong_ton + ? WHERE ma_hang = ?")
            ->execute([$so_luong, $ma_sp_root]);

        // Đẩy ngược vào kho chờ đóng gói (Trạng thái lỏng trong bồn)
        $pdo->prepare("INSERT INTO kho_cho_dong_goi (ma_sp, ma_lo, so_luong_ton) 
                       VALUES (?, ?, ?) 
                       ON DUPLICATE KEY UPDATE so_luong_ton = so_luong_ton + VALUES(so_luong_ton)")
            ->execute([$ma_sp_root, $ma_lo_dich, $so_luong]);

        // --- BƯỚC 4: THU HỒI VỎ BAO BÌ (VẬT TƯ) ---
        // Tìm quy cách đóng gói chính gần nhất của lô này để biết loại vỏ cần thu hồi
        $stmt_vattu = $pdo->prepare("SELECT quy_cach FROM kho_thanh_pham_chi_tiet 
                                     WHERE ma_sp = ? AND ma_lo = ? AND quy_cach != 'Hàng lẻ' 
                                     ORDER BY id DESC LIMIT 1");
        $stmt_vattu->execute([$ma_sp_root, $ma_lo_nguon]);
        $ten_quy_cach = $stmt_vattu->fetchColumn();

        if ($ten_quy_cach) {
            // Truy vấn mã bao bì từ danh mục (Khớp tên quy cách)
            $stmt_bb = $pdo->prepare("SELECT ma_bb FROM danh_muc_bao_bi WHERE ten_bb = ? LIMIT 1");
            $stmt_bb->execute([$ten_quy_cach]); 
            $ma_bb_reclaim = $stmt_bb->fetchColumn();

            if ($ma_bb_reclaim) {
                // Cộng lại 1 vỏ trống vào kho bao bì (Giả định thu hồi bồn/phuy lẻ)
                $pdo->prepare("UPDATE kho_bao_bi SET so_luong_ton = so_luong_ton + 1 WHERE ma_bb = ?")
                    ->execute([$ma_bb_reclaim]);

                // Ghi nhật ký vật tư
                $pdo->prepare("INSERT INTO nhat_ky_kho_bao_bi (ma_bb, loai_giao_dich, so_luong, ma_tham_chieu, ghi_chu, ngay_thuc_hien) 
                               VALUES (?, 'NHAP_THU_HOI', 1, ?, ?, NOW())")
                    ->execute([$ma_bb_reclaim, $ma_lo_nguon, "Thu hồi vỏ trống từ hàng lẻ lô $ma_lo_nguon"]);
            }
        }

        // --- BƯỚC 5: GHI NHẬT KÝ BIẾN ĐỘNG THÀNH PHẨM ---
        $pdo->prepare("INSERT INTO nhat_ky_kho_thanh_pham (ma_lo, ma_sp, loai_giao_dich, so_luong, ghi_chu) 
                       VALUES (?, ?, 'RECLAIM', ?, ?)")
            ->execute([$ma_lo_nguon, $ma_sp_root, $so_luong, "Thu hồi về bồn phối trộn cho lô $ma_lo_dich"]);

        $pdo->commit();
        echo json_encode([
            'status' => 'success', 
            'msg' => "✅ Thu hồi thành công $so_luong kg!\n- Đã chuyển về kho lỏng mã: $ma_sp_root\n- Đã thu hồi vỏ trống quy cách: $ten_quy_cach"
        ]);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
}