<?php
require 'config.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $ma_lo = $_POST['ma_lo'];
    
    // Dữ liệu điều chỉnh nguyên liệu
    $old_ma_nl = $_POST['old_ma_nl'] ?? [];
    $old_qty = $_POST['old_qty'] ?? [];
    $new_ma_nl = $_POST['new_ma_nl'] ?? [];
    $new_qty = $_POST['new_qty'] ?? [];

    // Dữ liệu thông số kỹ thuật và tình trạng lô hàng
    $ma_sp = $_POST['ma_sp'] ?? '';
    $ten_sp = $_POST['ten_sp'] ?? '';
    $phien_ban = $_POST['phien_ban'] ?? 1;
    $tong_kl = $_POST['tong_kl'] ?? 0;
    $visco_thuc_te = $_POST['visco_actual'] ?? '';
    $solids_thuc_te = $_POST['solids_actual'] ?? 0;
    $ghi_chu_hu_hai = $_POST['ghi_chu_hu_hai'] ?? '';

    try {
        $pdo->beginTransaction();

        // --- 1. ĐIỀU CHỈNH KHO (Hoàn kho cũ & Trừ kho mới) ---
        foreach ($old_ma_nl as $i => $ma_old) {
            // Chỉ thực hiện nếu có sự thay đổi về mã nguyên liệu hoặc số lượng
            if ($ma_old != $new_ma_nl[$i] || $old_qty[$i] != $new_qty[$i]) {
                
                // A. Hoàn lại kho (Cộng lại số lượng đã trừ tự động trước đó)
                $sql_back = "UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton + ? WHERE ma_nl = ?";
                $pdo->prepare($sql_back)->execute([$old_qty[$i], $ma_old]);

                // B. Trừ kho theo thực tế đã dùng
                $sql_new = "UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton - ? WHERE ma_nl = ?";
                $pdo->prepare($sql_new)->execute([$new_qty[$i], $new_ma_nl[$i]]);

                // C. Ghi nhật ký kho (Nhập lại mã sai và Xuất lại mã đúng)
                $sql_log_in = "INSERT INTO nhat_ky_kho (ma_nl, loai_giao_dich, so_luong, ghi_chu) VALUES (?, 'NHAP', ?, ?)";
                $pdo->prepare($sql_log_in)->execute([$ma_old, $old_qty[$i], "Điều chỉnh hoàn kho lô $ma_lo"]);
                
                $sql_log_out = "INSERT INTO nhat_ky_kho (ma_nl, loai_giao_dich, so_luong, ghi_chu) VALUES (?, 'XUAT', ?, ?)";
                $pdo->prepare($sql_log_out)->execute([$new_ma_nl[$i], $new_qty[$i], "Điều chỉnh xuất thực tế lô $ma_lo"]);
            }
        }

        // --- 2. LƯU/CẬP NHẬT NHẬT KÝ SẢN XUẤT (Lưu vết hư hại) ---
        // Sử dụng ON DUPLICATE KEY UPDATE để nếu lô đã tồn tại thì cập nhật thông số mới
        $sql_upsert_log = "INSERT INTO lenh_san_xuat_log 
                            (ma_lo, ma_sp, ten_sp, phien_ban, tong_kl, visco_thuc_te, solids_thuc_te, ghi_chu_hu_hai) 
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE 
                            visco_thuc_te = VALUES(visco_thuc_te),
                            solids_thuc_te = VALUES(solids_thuc_te),
                            ghi_chu_hu_hai = VALUES(ghi_chu_hu_hai),
                            tong_kl = VALUES(tong_kl)";
        
        $stmt_log = $pdo->prepare($sql_upsert_log);
        $stmt_log->execute([
            $ma_lo, 
            $ma_sp, 
            $ten_sp, 
            $phien_ban, 
            $tong_kl, 
            $visco_thuc_te, 
            $solids_thuc_te, 
            $ghi_chu_hu_hai
        ]);

        $pdo->commit();
        header("Location: index.php?msg=adjust_success");
        exit();

    } catch (Exception $e) {
        $pdo->rollBack();
        die("Lỗi hệ thống khi điều chỉnh lô $ma_lo: " . $e->getMessage());
    }
}