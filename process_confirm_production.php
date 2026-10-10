<?php
require 'config.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $ma_lo = $_POST['ma_lo'];
    $ma_sp = $_POST['ma_sp'];
    $kl_thuc_te = $_POST['kl_thuc_te'];

    try {
        $pdo->beginTransaction();

        // 1. Lấy phiên bản công thức mới nhất của SP này
        $stmt = $pdo->prepare("SELECT ma_nl, ti_le_phan_tram, phien_ban FROM cong_thuc_san_pham 
                               WHERE ma_sp = ? AND phien_ban = (SELECT MAX(phien_ban) FROM cong_thuc_san_pham WHERE ma_sp = ?)");
        $stmt->execute([$ma_sp, $ma_sp]);
        $recipe = $stmt->fetchAll();

        foreach ($recipe as $row) {
            $ma_nl = $row['ma_nl'];
            $ti_le = $row['ti_le_phan_tram'];
            $luong_tieu_hao = ($kl_thuc_te * $ti_le) / 100;

            // 2. Trừ kho nguyên liệu
            $up_stock = $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton - ? WHERE ma_nl = ?");
            $up_stock->execute([$luong_tieu_hao, $ma_nl]);

            // 3. Ghi nhật ký kho loại XUAT_SX
            $log = $pdo->prepare("INSERT INTO nhat_ky_kho (ma_nl, loai_giao_dich, so_luong, ghi_chu) VALUES (?, 'XUAT', ?, ?)");
            $log->execute([$ma_nl, $luong_tieu_hao, "Xuất SX lô: $ma_lo"]);
        }

        // 4. Lưu báo cáo sản xuất
        $stmt_report = $pdo->prepare("INSERT INTO bao_cao_san_xuat (ma_lo, ma_sp, phien_ban, tong_kl_thuc_te) VALUES (?, ?, ?, ?)");
        $stmt_report->execute([$ma_lo, $ma_sp, $recipe[0]['phien_ban'], $kl_thuc_te]);

        $pdo->commit();
        header("Location: index.php?msg=production_confirmed");

    } catch (Exception $e) {
        $pdo->rollBack();
        die("Lỗi: " . $e->getMessage());
    }
}