<?php
/**
 * HỆ THỐNG AMIBOND - XỬ LÝ LƯU NHÁP LỆNH SẢN XUẤT
 * Chức năng: Lưu ngày lập, bao bì, ghi chú và lọc điều kiện lưu chi tiết nạp liệu (Hỗ trợ Rework & Chuẩn hóa dữ liệu)
 */
require 'config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. TIẾP NHẬN DỮ LIỆU
    $ma_sp = trim($_POST['ma_sp'] ?? '');
    $phien_ban = trim($_POST['phien_ban'] ?? '');
    $tong_kl = (float)($_POST['tong_kl'] ?? 0);
    
    $loai_sx = $_POST['loai_sx'] ?? 'NORMAL';
    $ghi_chu_phieu = trim($_POST['ghi_chu_phieu'] ?? '');
    $quy_cach_bao_bi = trim($_POST['quy_cach_bao_bi'] ?? '');

    // Nhận dữ liệu chi tiết nguyên liệu/rework dạng JSON từ giao diện gửi lên
    $chi_tiet_json = $_POST['chi_tiet_nguyen_lieu'] ?? '[]';
    $chi_tiet_arr = json_decode($chi_tiet_json, true) ?: [];

    // Nhận mã lô update nếu in lại phiếu đã có số
    $ma_lo_update = $_POST['ma_lo_update'] ?? '';

    try {
        if (empty($ma_sp)) throw new Exception("Thiếu mã sản phẩm.");

        $pdo->beginTransaction();

        $target_batch = '';

        // --- BƯỚC 1: XỬ LÝ CẬP NHẬT (NẾU ĐÃ CÓ SỐ LÔ) ---
        if (!empty($ma_lo_update) && !str_contains($ma_lo_update, 'TEMP')) {
            $sql_update = "UPDATE lenh_san_xuat_log 
                           SET ghi_chu_phieu = ?, 
                               quy_cach_bao_bi = ?, 
                               tong_kl = ?, 
                               loai_sx = ? 
                           WHERE ma_lo = ?";
            $pdo->prepare($sql_update)->execute([
                $ghi_chu_phieu, 
                $quy_cach_bao_bi, 
                $tong_kl, 
                $loai_sx, 
                $ma_lo_update
            ]);
            
            $target_batch = $ma_lo_update;
        } else {
            // --- BƯỚC 2: KIỂM TRA LÔ NHÁP TRONG NGÀY (TRÁNH NHẢY SỐ) ---
            $stmt_check = $pdo->prepare("
                SELECT ma_lo FROM lenh_san_xuat_log 
                WHERE ma_sp = ? AND phien_ban = ? 
                AND DATE(ngay_tao) = CURDATE() 
                AND trang_thai = 'CHO_NAU' 
                ORDER BY id DESC LIMIT 1
            ");
            $stmt_check->execute([$ma_sp, $phien_ban]);
            $existing_batch = $stmt_check->fetchColumn();

            if ($existing_batch) {
                $sql_fix = "UPDATE lenh_san_xuat_log 
                             SET ghi_chu_phieu = ?, quy_cach_bao_bi = ?, tong_kl = ?, loai_sx = ? 
                             WHERE ma_lo = ?";
                $pdo->prepare($sql_fix)->execute([
                    $ghi_chu_phieu, 
                    $quy_cach_bao_bi, 
                    $tong_kl, 
                    $loai_sx, 
                    $existing_batch
                ]);
                
                $target_batch = $existing_batch;
            } else {
                // --- BƯỚC 3: TẠO MÃ LÔ MỚI (ĐỊNH DẠNG YYMM XXXX) ---
                $year_short = date('y'); 
                $month = date('m'); 
                $prefix = $year_short . $month; 

                $stmt_max = $pdo->prepare("SELECT MAX(SUBSTRING(ma_lo, 6)) FROM lenh_san_xuat_log WHERE ma_lo LIKE ?");
                $stmt_max->execute([$year_short . '%']);
                $max_stt = (int)$stmt_max->fetchColumn();
                
                $stt_xxxx = str_pad($max_stt + 1, 4, '0', STR_PAD_LEFT);
                $batch_number = $prefix . " " . $stt_xxxx;

                $stmt_name = $pdo->prepare("SELECT ten_sp FROM danh_muc_san_pham_moi WHERE ma_sp = ? LIMIT 1");
                $stmt_name->execute([$ma_sp]);
                $ten_sp = $stmt_name->fetchColumn() ?: 'Sản phẩm mới';

                $sql_insert = "INSERT INTO lenh_san_xuat_log 
                               (ma_lo, ma_sp, ten_sp, phien_ban, tong_kl, ngay_tao, trang_thai, loai_sx, ghi_chu_phieu, quy_cach_bao_bi) 
                               VALUES (?, ?, ?, ?, ?, NOW(), 'CHO_NAU', ?, ?, ?)";
                
                $pdo->prepare($sql_insert)->execute([
                    $batch_number, 
                    $ma_sp, 
                    $ten_sp, 
                    $phien_ban, 
                    $tong_kl, 
                    $loai_sx, 
                    $ghi_chu_phieu, 
                    $quy_cach_bao_bi
                ]);

                $target_batch = $batch_number;
            }
        }

        // --- BƯỚC 4: LỌC VÀ LƯU CHI TIẾT NẠP LIỆU THEO ĐIỀU KIỆN NGHIỆP VỤ ---
        $stmt_del = $pdo->prepare("DELETE FROM lenh_san_xuat_nguyen_lieu_chi_tiet WHERE ma_lo = ?");
        $stmt_del->execute([$target_batch]);

        $items_to_save = [];

        if ($loai_sx === 'REWORK') {
            // Điều kiện cho phiếu Xử lý keo (REWORK): Bắt buộc có tên và khối lượng > 0
            foreach ($chi_tiet_arr as $item) {
                $ten_keo = trim($item['ma_nl_or_ten_keo'] ?? '');
                $kl = (float)($item['khoi_luong_thuc_te'] ?? 0);
                if (!empty($ten_keo) && $kl > 0) {
                    $items_to_save[] = $item;
                }
            }
        } else {
            // Điều kiện cho phiếu Sản xuất bình thường (NORMAL): Chỉ lưu khi có phát sinh nhập liệu ở phần IV
            foreach ($chi_tiet_arr as $item) {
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

                if ($has_input_iv) {
                    $items_to_save[] = $item;
                }
            }
        }

        // Tiến hành ghi vào bảng chi tiết nếu mảng lọc có dữ liệu
        if (!empty($items_to_save)) {
            $stmt_ins = $pdo->prepare("INSERT INTO lenh_san_xuat_nguyen_lieu_chi_tiet 
                (ma_lo, ma_nl_or_ten_keo, loai_nguyen_lieu, khoi_luong_thuc_te, nguon_goc, nv_nap, gio_nap, nhiet_do) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

            foreach ($items_to_save as $item) {
                $kl_thuc_te = $item['khoi_luong_thuc_te'] ?? '';
                $kl_val = ($kl_thuc_te !== '' && (float)$kl_thuc_te > 0) ? (float)$kl_thuc_te : null;

                $stmt_ins->execute([
                    $target_batch,
                    $item['ma_nl_or_ten_keo'],
                    $item['loai_nguyen_lieu'] ?? $loai_sx,
                    $kl_val,
                    $item['nguon_goc'] ?? '',
                    $item['nv_nap'] ?? '',
                    $item['gio_nap'] ?? '',
                    $item['nhiet_do'] ?? ''
                ]);
            }
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'batch' => $target_batch]);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => "Lỗi: " . $e->getMessage()]);
    }
}
?>