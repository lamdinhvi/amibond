<?php
require 'config.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $ma_lo = $_POST['ma_lo'];
    $actual_ma_nl = $_POST['actual_ma_nl'];
    $actual_kl = $_POST['actual_kl'];

    try {
        $pdo->beginTransaction();

        foreach ($actual_ma_nl as $index => $ma_nl) {
            $kl = $actual_kl[$index];

            // 1. Trừ kho đúng mã NVL thực tế đã dùng
            $sql = "UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton - ? WHERE ma_nl = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$kl, $ma_nl]);

            // 2. Ghi nhật ký kho chi tiết
            $log = "INSERT INTO nhat_ky_kho (ma_nl, loai_giao_dich, so_luong, ghi_chu) 
                    VALUES (?, 'XUAT', ?, ?)";
            $pdo->prepare($log)->execute([$ma_nl, $kl, "Sản xuất lô: $ma_lo"]);
        }

        $pdo->commit();
        header("Location: index.php?msg=sync_success");
    } catch (Exception $e) {
        $pdo->rollBack();
        die("Lỗi đồng bộ: " . $e->getMessage());
    }
}