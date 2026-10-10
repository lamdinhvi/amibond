<?php
require 'config.php';

if (isset($_POST['add_new_product'])) {
    $ma_sp = strtoupper(trim($_POST['ma_sp']));
    $ten_sp = trim($_POST['ten_sp']);

    try {
        // 1. Kiểm tra tồn tại trong bảng DANH MỤC
        $check = $pdo->prepare("SELECT COUNT(*) FROM danh_muc_san_pham_moi WHERE ma_sp = ?");
        $check->execute([$ma_sp]);
        
        if ($check->fetchColumn() > 0) {
            header("Location: index.php?error=exists");
            exit;
        }

        // 2. CHỈ chèn vào bảng danh mục sản phẩm
        $sql = "INSERT INTO danh_muc_san_pham_moi (ma_sp, ten_sp) VALUES (?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ma_sp, $ten_sp]);

        // Dẫn thẳng sang trang thiết lập công thức (lúc này vẫn chưa có v1)
        header("Location: recipe_detail.php?ma_sp=" . urlencode($ma_sp));
    } catch (Exception $e) {
        die("Lỗi: " . $e->getMessage());
    }
}