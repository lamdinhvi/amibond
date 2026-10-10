<?php
// Đảm bảo không có khoảng trắng trước thẻ mở PHP
require 'config.php';

header('Content-Type: application/json; charset=utf-8');

// Đọc dữ liệu từ luồng input JSON hoặc POST
$json = file_get_contents('php://input');
$data = json_decode($json, true) ?: $_POST;

if ($data && !empty($data['ma_nl'])) {
    $ma_nl = strtoupper(trim($data['ma_nl']));
    $ma_sp_lien_ket = !empty($data['ma_sp_lien_ket']) ? $data['ma_sp_lien_ket'] : null;
    $phien_ban_lien_ket = !empty($data['phien_ban_lien_ket']) ? (int)$data['phien_ban_lien_ket'] : null;
    
    try {
        $pdo->beginTransaction();

        // 1. Kiểm tra mã nguyên liệu đã tồn tại chưa
        $check = $pdo->prepare("SELECT ma_nl FROM nguyen_lieu WHERE ma_nl = ?");
        $check->execute([$ma_nl]);
        if ($check->fetch()) {
            throw new Exception("Mã nguyên liệu [$ma_nl] đã tồn tại trong hệ thống AMIBOND!");
        }

        // --- LOGIC TÍNH GIÁ TỰ ĐỘNG ---
        $gia_moi = (float)($data['gia_nl'] ?? 0);
        $nguon_gia = "Nhập tay";

        if ($ma_sp_lien_ket) {
            if ($phien_ban_lien_ket) {
                // Ưu tiên 1: Lấy tổng tiền từ bảng công thức của phiên bản cụ thể
                $sql_price = "SELECT SUM(thanh_tien) FROM cong_thuc_san_pham WHERE ma_sp = ? AND phien_ban = ?";
                $stmt_price = $pdo->prepare($sql_price);
                $stmt_price->execute([$ma_sp_lien_ket, $phien_ban_lien_ket]);
                $gia_tu_dong = $stmt_price->fetchColumn();

                if ($gia_tu_dong > 0) {
                    $gia_moi = (float)$gia_tu_dong;
                    $nguon_gia = "Tự động từ công thức SP: $ma_sp_lien_ket v.$phien_ban_lien_ket";
                }
            }

            // Ưu tiên 2: Nếu công thức chưa có tiền (bằng 0), lấy giá dự kiến từ danh mục sản phẩm làm backup
            if ($gia_moi <= 0) {
                $sql_backup = "SELECT gia_thanh_du_kien FROM danh_muc_san_pham_moi WHERE ma_sp = ?";
                $stmt_backup = $pdo->prepare($sql_backup);
                $stmt_backup->execute([$ma_sp_lien_ket]);
                $gia_moi = (float)$stmt_backup->fetchColumn();
                $nguon_gia = "Tự động từ giá dự kiến SP: $ma_sp_lien_ket";
            }
        }

        // 2. Thêm vào danh mục nguyên liệu (nguyen_lieu)
        $sql1 = "INSERT INTO nguyen_lieu (ma_nl, ten_nl, ma_nhom, ghi_chu_nhom, ten_nl_sx, mo_ta, don_vi_tinh, ma_sp_lien_ket, phien_ban_lien_ket, gia_nl, ngay_ap_dung) 
                 VALUES (:ma_nl, :ten_nl, :ma_nhom, :ghi_chu_nhom, :ten_nl_sx, :mo_ta, :don_vi_tinh, :ma_sp_lien_ket, :phien_ban_lien_ket, :gia_nl, CURDATE())";
        
        $stmt1 = $pdo->prepare($sql1);
        $stmt1->execute([
            ':ma_nl'             => $ma_nl, 
            ':ten_nl'            => $data['ten_nl'], 
            ':ma_nhom'           => strtoupper($data['ma_nhom'] ?? 'BTP'), 
            ':ghi_chu_nhom'      => $data['ghi_chu_nhom'] ?? '', 
            ':ten_nl_sx'         => $data['ten_nl_sx'] ?? $data['ten_nl'], 
            ':mo_ta'             => $data['mo_ta'] ?? $nguon_gia, 
            ':don_vi_tinh'       => $data['don_vi'] ?? 'kg',
            ':ma_sp_lien_ket'    => $ma_sp_lien_ket,
            ':phien_ban_lien_ket' => $phien_ban_lien_ket,
            ':gia_nl'            => $gia_moi
        ]);

        // 3. Thêm vào bảng giá nguyên liệu (gia_nguyen_lieu)
        $sql2 = "INSERT INTO gia_nguyen_lieu (ma_nl, gia_nl, ngay_ap_dung, ghi_chu) 
                 VALUES (?, ?, CURDATE(), ?)";
        $stmt2 = $pdo->prepare($sql2);
        $stmt2->execute([$ma_nl, $gia_moi, $nguon_gia]);

        // 4. Ghi nhật ký vào lịch sử giá (lich_su_gia)
        $sql3 = "INSERT INTO lich_su_gia (ma_nl, gia_cu, gia_moi, ngay_thay_doi) 
                 VALUES (?, 0, ?, NOW())";
        $stmt3 = $pdo->prepare($sql3);
        $stmt3->execute([$ma_nl, $gia_moi]);

        $pdo->commit();
        echo json_encode(['success' => true, 'gia_ap_dung' => $gia_moi, 'source' => $nguon_gia]);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Dữ liệu không hợp lệ']);
}