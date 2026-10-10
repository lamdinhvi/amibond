<?php
/**
 * HỆ THỐNG AMIBOND - XỬ LÝ LƯU CÔNG THỨC V2.6
 * CẬP NHẬT: Hỗ trợ điều hướng trả lại trang trước đó (redirect_url) sau khi lưu thành công.
 */
require 'config.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['ma_sp'])) {
    // Nhận URL trang trước đó (nếu không có thì mặc định về index.php)
    $redirect_url = $_POST['redirect_url'] ?? 'index.php';
    
    $ma_sp = strtoupper(trim($_POST['ma_sp']));
    $ma_nl_array = $_POST['ma_nl'] ?? []; 
    $ti_le_array = $_POST['ti_le'] ?? []; 
    $khoi_luong_kg_array = $_POST['khoi_luong_kg'] ?? []; 
    $ghi_chu_nl_array = $_POST['ghi_chu_nl'] ?? [];

    $do_nhot = trim($_POST['do_nhot'] ?? '');
    $ham_luong_ran = trim($_POST['ham_luong_ran'] ?? '');
    $ph_yeu_cau = trim($_POST['ph_yeu_cau'] ?? ''); 

    $save_mode = $_POST['save_mode'] ?? 'new';
    $current_v = (int)($_POST['current_version'] ?? 0);
    $ten_phien_ban = trim($_POST['ten_phien_ban'] ?? '');

    try {
        $pdo->beginTransaction();

        // 1. Kiểm tra tồn tại sản phẩm
        $stmt_name = $pdo->prepare("SELECT ten_sp FROM danh_muc_san_pham_moi WHERE ma_sp = ?");
        $stmt_name->execute([$ma_sp]);
        $ten_sp = $stmt_name->fetchColumn();

        if (!$ten_sp) throw new Exception("Mã sản phẩm $ma_sp không tồn tại.");

        $is_default_status = 0; // Mặc định là 0

        // 2. Xác định phiên bản và Trạng thái chính thức
        if ($save_mode === 'update' && $current_v > 0) {
            $applied_version = $current_v;

            // BƯỚC QUAN TRỌNG: Lấy trạng thái is_default hiện tại trước khi xóa
            $stmt_check = $pdo->prepare("SELECT is_default FROM cong_thuc_san_pham WHERE ma_sp = ? AND phien_ban = ? LIMIT 1");
            $stmt_check->execute([$ma_sp, $applied_version]);
            $is_default_status = $stmt_check->fetchColumn() ?: 0;

            // Xóa bản cũ để ghi đè
            $pdo->prepare("DELETE FROM cong_thuc_san_pham WHERE ma_sp = ? AND phien_ban = ?")
                ->execute([$ma_sp, $applied_version]);
        } else {
            // Nếu lưu bản mới, tìm version tiếp theo
            $stmtMax = $pdo->prepare("SELECT MAX(phien_ban) FROM cong_thuc_san_pham WHERE ma_sp = ?");
            $stmtMax->execute([$ma_sp]);
            $max_v = $stmtMax->fetchColumn();
            $applied_version = ($max_v !== null) ? ($max_v + 1) : 1;
            $is_default_status = 0; // Bản mới luôn mặc định là nháp (0)
        }

        if (empty($ten_phien_ban)) {
            $ten_phien_ban = ($save_mode === 'update') ? "Cập nhật bản v.$applied_version" : "Bản tạo mới " . date('d/m/Y H:i');
        }

        $tong_gia_von_cho_1kg = 0; 
        $tong_ti_le_phieu = 0;
        $temp_rows = [];

        // 3. Tính toán giá vốn và chuẩn bị dữ liệu
        foreach ($ma_nl_array as $index => $ma_nl) {
            if (empty($ma_nl) || $ma_nl == 'ADD_NEW') continue;

            $ti_le = (float)($ti_le_array[$index] ?? 0);
            $kl_kg = (float)($khoi_luong_kg_array[$index] ?? 0);
            $ghi_chu = trim($ghi_chu_nl_array[$index] ?? '');

            // Lấy giá nguyên liệu tức thời
            $check_nl = $pdo->prepare("SELECT ma_sp_lien_ket, phien_ban_lien_ket, ma_nhom, gia_nl FROM nguyen_lieu WHERE ma_nl = ?");
            $check_nl->execute([$ma_nl]);
            $nl_info = $check_nl->fetch(PDO::FETCH_ASSOC);

            $gia_1kg_nl = 0;
            if ($nl_info) {
                if ($nl_info['ma_nhom'] === 'BAN_THANH_PHAM' && !empty($nl_info['ma_sp_lien_ket'])) {
                    $v_btp = $nl_info['phien_ban_lien_ket'] ?: 1;
                    $stmt_calc = $pdo->prepare("SELECT SUM(thanh_tien) / (SUM(ti_le_phan_tram) / 100) FROM cong_thuc_san_pham WHERE ma_sp = ? AND phien_ban = ?");
                    $stmt_calc->execute([$nl_info['ma_sp_lien_ket'], $v_btp]);
                    $gia_1kg_nl = (float)$stmt_calc->fetchColumn();
                }
                if ($gia_1kg_nl <= 0) {
                    $stmt_p = $pdo->prepare("SELECT gia_nl FROM gia_nguyen_lieu WHERE ma_nl = ? AND ngay_ap_dung <= CURDATE() ORDER BY ngay_ap_dung DESC, id DESC LIMIT 1");
                    $stmt_p->execute([$ma_nl]);
                    $gia_1kg_nl = (float)$stmt_p->fetchColumn() ?: (float)$nl_info['gia_nl'];
                }
            }

            $thanh_tien_dong = ($gia_1kg_nl * $ti_le) / 100;
            $tong_gia_von_cho_1kg += $thanh_tien_dong;
            $tong_ti_le_phieu += $ti_le;

            // Đưa is_default_status vào mảng dữ liệu
            $temp_rows[] = [
                $ma_sp, $ten_sp, $ma_nl, $ti_le, $kl_kg, $ghi_chu, $applied_version, 
                $do_nhot, $ham_luong_ran, $ph_yeu_cau, $ten_phien_ban, $thanh_tien_dong, $is_default_status
            ];
        }

        // 4. Lưu dữ liệu vào bảng công thức
        $sqlInsert = "INSERT INTO cong_thuc_san_pham (ma_sp, ten_sp, ma_nl, ti_le_phan_tram, khoi_luong_kg, ghi_chu_nl, phien_ban, do_nhot_muc_tieu, ham_luong_ran_muc_tieu, ph_yeu_cau, ten_phien_ban, ngay_tao_ct, thanh_tien, is_default) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?)";
        $stmtIns = $pdo->prepare($sqlInsert);
        foreach ($temp_rows as $row) {
            $stmtIns->execute($row);
        }

        // 5. Cập nhật giá vốn vào danh mục sản phẩm
        $gia_final_1kg = ($tong_ti_le_phieu > 0) ? ($tong_gia_von_cho_1kg / ($tong_ti_le_phieu / 100)) : 0;
        $pdo->prepare("UPDATE danh_muc_san_pham_moi SET gia_thanh_du_kien = ? WHERE ma_sp = ?")
            ->execute([$gia_final_1kg, $ma_sp]);

        // 6. Đồng bộ Cascading cho các sản phẩm liên kết (WIP)
        $stmtWips = $pdo->prepare("SELECT ma_nl FROM nguyen_lieu WHERE ma_sp_lien_ket = ?");
        $stmtWips->execute([$ma_sp]);
        while ($wip = $stmtWips->fetch(PDO::FETCH_ASSOC)) {
            $m_wip = $wip['ma_nl'];
            $pdo->prepare("UPDATE nguyen_lieu SET gia_nl = ? WHERE ma_nl = ?")->execute([$gia_final_1kg, $m_wip]);
            $pdo->prepare("INSERT INTO gia_nguyen_lieu (ma_nl, gia_nl, ngay_ap_dung, ghi_chu) VALUES (?, ?, CURDATE(), ?) ON DUPLICATE KEY UPDATE gia_nl = VALUES(gia_nl)")
                ->execute([$m_wip, $gia_final_1kg, "Auto-update v.$applied_version"]);
        }

        $pdo->commit();
        
        // Điều hướng thông minh quay trở về trang trước kèm theo tín hiệu thành công
        $separator = (parse_url($redirect_url, PHP_URL_QUERY) == NULL) ? '?' : '&';
        header("Location: " . $redirect_url . $separator . "update_success=1&v=" . $applied_version);
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        die("<div style='color:red; padding:20px; font-family:sans-serif;'><b>⚠️ LỖI HỆ THỐNG AMIBOND:</b> " . $e->getMessage() . "</div>");
    }
} else {
    header("Location: index.php");
    exit();
}