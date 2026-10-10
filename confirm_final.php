<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang xử lý: Xác Nhận Hoàn Tất Mẻ NẤU & Lưu Chi Tiết Nạp Liệu (V8.6 - Chuẩn hóa điều kiện lưu bảng chi tiết)
 */
error_reporting(0);
ini_set('display_errors', 0);

require 'config.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $ma_lo = trim($_POST['ma_lo'] ?? ''); 
    $loai_sx = $_POST['loai_sx'] ?? 'NORMAL'; 
    $ghi_chu_phieu = trim($_POST['ghi_chu_phieu'] ?? ''); 
    $quy_cach_bao_bi = trim($_POST['quy_cach_bao_bi'] ?? ''); 
    $tong_kl_form = (float)($_POST['tong_kl'] ?? 0);
    
    // Nhận mảng chi tiết nạp liệu từ JS
    $chi_tiet_json = $_POST['chi_tiet_nguyen_lieu'] ?? '[]';
    $chi_tiet_nap_lieu = json_decode($chi_tiet_json, true) ?: [];

    // Nhận mảng rework dự phòng
    $rework_json = $_POST['rework_data'] ?? '[]';
    $rework_data = json_decode($rework_json, true) ?: [];

    try {
        if (empty($ma_lo) || strpos($ma_lo, 'TEMP') !== false) {
            throw new Exception("Mã lô không hợp lệ. Vui lòng nhấn IN PHIẾU để lấy mã chính thức trước.");
        }

        $pdo->beginTransaction();

        // 1. CẬP NHẬT TRẠNG THÁI NHẬT KÝ SẢN XUẤT CHÍNH
        $sql_log_update = "UPDATE lenh_san_xuat_log 
                           SET trang_thai = 'DA_XAC_NHAN', 
                               tong_kl = ?, 
                               loai_sx = ?, 
                               ghi_chu_phieu = ?, 
                               quy_cach_bao_bi = ?
                           WHERE ma_lo = ?";
        $pdo->prepare($sql_log_update)->execute([$tong_kl_form, $loai_sx, $ghi_chu_phieu, $quy_cach_bao_bi, $ma_lo]);

        // 2. LỌC VÀ LƯU CHI TIẾT NẠP LIỆU VÀO BẢNG lenh_san_xuat_nguyen_lieu_chi_tiet THEO ĐIỀU KIỆN
        $pdo->prepare("DELETE FROM lenh_san_xuat_nguyen_lieu_chi_tiet WHERE ma_lo = ?")->execute([$ma_lo]);
        
        // Đồng bộ dữ liệu rework nếu mảng chi tiết nạp liệu chưa có nhưng mảng rework có dữ liệu
        if (empty($chi_tiet_nap_lieu) && $loai_sx === 'REWORK' && !empty($rework_data)) {
            foreach ($rework_data as $rw) {
                $chi_tiet_nap_lieu[] = [
                    'ma_nl_or_ten_keo' => $rw['ma_lo_cu'] ?? '',
                    'loai_nguyen_lieu' => 'REWORK',
                    'khoi_luong_thuc_te' => $rw['kl'] ?? 0,
                    'nguon_goc' => $rw['ghi_chu'] ?? '',
                    'nv_nap' => '',
                    'gio_nap' => '',
                    'nhiet_do' => ''
                ];
            }
        }

        $items_to_save = [];

        if ($loai_sx === 'REWORK') {
            // Điều kiện Rework: Bắt buộc có tên keo và khối lượng thực tế > 0
            foreach ($chi_tiet_nap_lieu as $item) {
                $ten_keo = trim($item['ma_nl_or_ten_keo'] ?? '');
                $kl = (float)($item['khoi_luong_thuc_te'] ?? 0);
                if (!empty($ten_keo) && $kl > 0) {
                    $items_to_save[] = [
                        'ma_nl_or_ten_keo' => $ten_keo,
                        'loai_nguyen_lieu' => 'REWORK',
                        'khoi_luong_thuc_te' => $kl,
                        'nguon_goc' => $item['nguon_goc'] ?? '',
                        'nv_nap' => '',
                        'gio_nap' => '',
                        'nhiet_do' => ''
                    ];
                }
            }
        } else {
            // Điều kiện Phiếu bình thường (NORMAL): CHỈ LƯU KHI CÓ NHẬP LIỆU Ở PHẦN IV
            foreach ($chi_tiet_nap_lieu as $item) {
                $ten_nl = trim($item['ma_nl_or_ten_keo'] ?? '');
                $kl_tt = $item['khoi_luong_thuc_te'] ?? '';
                $nguon_goc = trim($item['nguon_goc'] ?? '');
                $nv_nap = trim($item['nv_nap'] ?? '');
                $gio_nap = trim($item['gio_nap'] ?? '');
                $nhiet_do = trim($item['nhiet_do'] ?? '');

                $has_input_iv = (
                    ($kl_tt !== '' && (float)$kl_tt > 0) ||
                    $nguon_goc !== '' ||
                    $nv_nap !== '' ||
                    $gio_nap !== '' ||
                    $nhiet_do !== ''
                );

                if (!empty($ten_nl) && $has_input_iv) {
                    $items_to_save[] = [
                        'ma_nl_or_ten_keo' => $ten_nl,
                        'loai_nguyen_lieu' => 'STANDARD',
                        'khoi_luong_thuc_te' => ($kl_tt !== '' && (float)$kl_tt > 0) ? (float)$kl_tt : null,
                        'nguon_goc' => $nguon_goc,
                        'nv_nap' => $nv_nap,
                        'gio_nap' => $gio_nap,
                        'nhiet_do' => $nhiet_do
                    ];
                }
            }
        }

        // Tiến hành thực hiện lệnh INSERT nếu danh sách lọc có dữ liệu
        if (!empty($items_to_save)) {
            $stmt_ins = $pdo->prepare("INSERT INTO lenh_san_xuat_nguyen_lieu_chi_tiet 
                (ma_lo, ma_nl_or_ten_keo, loai_nguyen_lieu, khoi_luong_thuc_te, nguon_goc, nv_nap, gio_nap, nhiet_do) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

            foreach ($items_to_save as $item) {
                $stmt_ins->execute([
                    $ma_lo,
                    $item['ma_nl_or_ten_keo'],
                    $item['loai_nguyen_lieu'],
                    $item['khoi_luong_thuc_te'],
                    $item['nguon_goc'],
                    $item['nv_nap'],
                    $item['gio_nap'],
                    $item['nhiet_do']
                ]);
            }
        }

        // 3. TRUY VẤN LẠI DỮ LIỆU GỐC TỪ lenh_san_xuat_log
        $stmt_get_log = $pdo->prepare("SELECT ma_sp, phien_ban, tong_kl, ngay_san_xuat, ngay_tao FROM lenh_san_xuat_log WHERE ma_lo = ? LIMIT 1");
        $stmt_get_log->execute([$ma_lo]);
        $log_data = $stmt_get_log->fetch(PDO::FETCH_ASSOC);

        if (!$log_data) {
            throw new Exception("Lỗi hệ thống: Không tìm thấy lệnh sản xuất của lô $ma_lo trong nhật ký log.");
        }

        $ma_sp_goc_phieu = $log_data['ma_sp'];
        $phien_ban_chinh_xac = $log_data['phien_ban'];
        $tong_kl_chinh_xac = (float)$log_data['tong_kl'];
        
        $ngay_sx_chuan = !empty($log_data['ngay_san_xuat']) 
            ? $log_data['ngay_san_xuat'] 
            : (!empty($log_data['ngay_tao']) ? $log_data['ngay_tao'] : date('Y-m-d H:i:s'));

        // 4. LƯU/CẬP NHẬT CHI TIẾT NGUỒN GỐC REWORK VÀO BẢNG PHỤ (chi_tiet_lo_xuly)
        if ($loai_sx === 'REWORK' && !empty($rework_data)) {
            $pdo->prepare("DELETE FROM chi_tiet_lo_xuly WHERE ma_lo_moi = ?")->execute([$ma_lo]);
            
            foreach ($rework_data as $item) {
                $kl_xuat = (float)($item['kl'] ?? 0);
                $ma_lo_cu = trim($item['ma_lo_cu'] ?? '');
                if ($kl_xuat > 0 && $ma_lo_cu !== '') {
                    $sql_rw = "INSERT INTO chi_tiet_lo_xuly (ma_lo_moi, ma_lo_thanh_phan, khoi_luong, ghi_chu) VALUES (?, ?, ?, ?)";
                    $pdo->prepare($sql_rw)->execute([
                        $ma_lo, 
                        $ma_lo_cu, 
                        $kl_xuat, 
                        "Rework: " . ($item['ghi_chu'] ?? '')
                    ]);
                }
            }
        }

        // 5. KIỂM TRA & XỬ LÝ PHIẾU XUẤT KHO SẢN XUẤT (ĐỐI SOÁT)
        $check_phieu = $pdo->prepare("SELECT id, trang_thai FROM phieu_xuat_kho_san_xuat WHERE ma_lo = ?");
        $check_phieu->execute([$ma_lo]);
        $existing_phieu = $check_phieu->fetch(PDO::FETCH_ASSOC);

        if ($existing_phieu) {
            if ($existing_phieu['trang_thai'] !== 'CHO_DOI_SOAT') {
                throw new Exception("Phiếu xuất kho của lô $ma_lo đã được thủ kho đối soát trừ kho xong, không thể ghi đè!");
            }
            $id_phieu = $existing_phieu['id'];
            $pdo->prepare("UPDATE phieu_xuat_kho_san_xuat SET ma_sp = ?, ngay_tao = ? WHERE id = ?")
                ->execute([$ma_sp_goc_phieu, $ngay_sx_chuan, $id_phieu]);
            $pdo->prepare("DELETE FROM phieu_xuat_kho_san_xuat_chi_tiet WHERE id_phieu = ?")->execute([$id_phieu]);
        } else {
            $sql_phieu = "INSERT INTO phieu_xuat_kho_san_xuat (ma_lo, ma_sp, ngay_tao, trang_thai) VALUES (?, ?, ?, 'CHO_DOI_SOAT')";
            $pdo->prepare($sql_phieu)->execute([$ma_lo, $ma_sp_goc_phieu, $ngay_sx_chuan]);
            $id_phieu = $pdo->lastInsertId();
        }

        // 6. NẠP CHI TIẾT ĐỊNH MỨC HOẶC REWORK VÀO PHIẾU XUẤT KHO
        if ($loai_sx === 'REWORK') {
            if (!empty($chi_tiet_nap_lieu)) {
                $stmt_phieu_ct = $pdo->prepare("INSERT INTO phieu_xuat_kho_san_xuat_chi_tiet (id_phieu, ma_nl, kl_ly_thuyet, kl_thuc_te) VALUES (?, ?, ?, ?)");
                foreach ($chi_tiet_nap_lieu as $rw_item) {
                    if ($rw_item['loai_nguyen_lieu'] === 'REWORK' && (float)$rw_item['khoi_luong_thuc_te'] > 0) {
                        $ten_keo = $rw_item['ma_nl_or_ten_keo'];
                        $kl_val = (float)$rw_item['khoi_luong_thuc_te'];
                        $stmt_phieu_ct->execute([$id_phieu, $ten_keo, $kl_val, $kl_val]);
                    }
                }
            }
        } else {
            $ma_sp_tra_cuu = $ma_sp_goc_phieu;
            if (strpos($ma_sp_goc_phieu, 'A') === 0 && strlen($ma_sp_goc_phieu) >= 12) {
                $ma_sp_tra_cuu = substr($ma_sp_goc_phieu, 1, -6); 
            }

            $sql_recipe = "SELECT ma_nl, khoi_luong_kg, ti_le_phan_tram FROM cong_thuc_san_pham WHERE ma_sp = ? AND phien_ban = ? ORDER BY id ASC";
            $stmt_recipe = $pdo->prepare($sql_recipe);
            $stmt_recipe->execute([$ma_sp_tra_cuu, $phien_ban_chinh_xac]);
            $materials = $stmt_recipe->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($materials)) {
                $stmt_phieu_ct = $pdo->prepare("INSERT INTO phieu_xuat_kho_san_xuat_chi_tiet (id_phieu, ma_nl, kl_ly_thuyet, kl_thuc_te) VALUES (?, ?, ?, ?)");
                foreach ($materials as $mat) {
                    $ti_le = (float)$mat['ti_le_phan_tram'];
                    $kl_dinh_muc = ($ti_le > 0) ? (($ti_le / 100) * $tong_kl_chinh_xac) : (float)$mat['khoi_luong_kg'];
                    if ($kl_dinh_muc > 0) {
                        $kl_lam_tron = round($kl_dinh_muc, 2);
                        $stmt_phieu_ct->execute([$id_phieu, $mat['ma_nl'], $kl_lam_tron, $kl_lam_tron]);
                    }
                }
            }
        }

        $pdo->commit();
        
        echo json_encode([
            'status' => 'success',
            'batch' => $ma_lo,
            'message' => "Mẻ nấu lô hàng $ma_lo đã hoàn tất! Dữ liệu đã được chốt và đồng bộ thành công."
        ], JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
}
exit;
?>