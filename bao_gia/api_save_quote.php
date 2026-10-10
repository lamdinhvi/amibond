<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: api_save_quote.php
 * PHÂN HỆ: Thương mại - Báo giá thông minh (Bản V6.6 - Hỗ trợ Số Báo Giá & Upsert An Toàn)
 * Tối ưu:
 * 1. Tiếp nhận và lưu trữ so_bao_gia (cho phép upsert đè nếu trùng số báo giá).
 * 2. Lưu chính xác trạng thái thu_hoi_bb (0/1), quy cách, ghi chú và nguoi_lap vào CSDL.
 * 3. Tối ưu Prepared Statements chống lỗi trùng lặp Unique Key (Err 1062).
 */

error_reporting(0);
ini_set('display_errors', 0);

require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Phương thức gửi dữ liệu không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $ma_kh      = trim($_POST['ma_kh'] ?? '');
    $ten_kh     = trim($_POST['ten_kh'] ?? '');
    $so_bao_gia = trim($_POST['so_bao_gia'] ?? ''); // Tiếp nhận Số báo giá từ giao diện
    $ma_sps     = $_POST['ma_sp'] ?? []; 
    $row_ids    = $_POST['row_db_id'] ?? []; // Lấy mảng ID dòng CSDL
    $only_costs = isset($_POST['only_costs']) && $_POST['only_costs'] == '1';

    // TIẾP NHẬN THÔNG TIN NGƯỜI LẬP / NGƯỜI LIÊN HỆ
    $nguoi_lap  = trim($_POST['nguoi_lap'] ?? ($_POST['n5'] ?? ($_SESSION['fullname'] ?? ($_SESSION['user_fullname'] ?? '---'))));

    if (empty($ma_kh) || empty($ma_sps)) {
        throw new Exception("Thiếu mã khách hàng hoặc danh sách sản phẩm!");
    }

    // Nếu người dùng không nhập số báo giá, tự động sinh mã theo thời gian thực
    if (empty($so_bao_gia)) {
        $so_bao_gia = 'BG-' . date('ymd-His');
    }

    $pdo->beginTransaction();

    // Lấy thông tin NVBH
    $stmt_get_nv = $pdo->prepare("SELECT nvbh, ten_khach_hang FROM danh_muc_khach_hang WHERE ma_kh = ? LIMIT 1");
    $stmt_get_nv->execute([$ma_kh]);
    $kh_meta = $stmt_get_nv->fetch(PDO::FETCH_ASSOC);
    
    $nvbh = isset($kh_meta['nvbh']) ? trim($kh_meta['nvbh']) : '---';
    if (empty($ten_kh) && !empty($kh_meta['ten_khach_hang'])) {
        $ten_kh = trim($kh_meta['ten_khach_hang']);
    }

    // --- 1. PREPARED STATEMENTS UPDATE THEO ID CỤ THỂ ---
    $sql_update_cost_by_id = "UPDATE khach_hang_san_pham SET 
            ten_khach_hang     = ?,
            nvbh               = ?,
            ma_ban             = ?,
            gia_bao_bi_cu      = ?,
            gia_van_chuyen_cu  = ?,
            hoa_hong           = ?,
            chi_phi_khac       = ?,
            gia_chenh_lech_cu  = ?,
            gia_goc            = ?,
            quy_cach           = ?,
            thu_hoi_bb         = ?,
            ghi_chu_cu         = ?,
            ngay_cap_nhat      = NOW()
        WHERE id = ? AND ma_kh = ?";
    $stmt_update_cost_by_id = $pdo->prepare($sql_update_cost_by_id);

    $sql_update_profile_by_id = "UPDATE khach_hang_san_pham SET 
            ten_khach_hang     = ?,
            nvbh               = ?,
            ma_ban             = ?,
            gia_ban_cu         = ?,
            gia_bao_bi_cu      = ?,
            gia_van_chuyen_cu  = ?,
            hoa_hong           = ?,
            chi_phi_khac       = ?,
            gia_chenh_lech_cu  = ?,
            gia_goc            = ?,
            quy_cach           = ?,
            thu_hoi_bb         = ?,
            ghi_chu_cu         = ?,
            ngay_cap_nhat      = NOW()
        WHERE id = ? AND ma_kh = ?";
    $stmt_update_profile_by_id = $pdo->prepare($sql_update_profile_by_id);

    // --- 2. PREPARED STATEMENT INSERT DÒNG MỚI (CHỐNG LỖI TRÙNG MÃ UNIQUE KEY) ---
    $sql_insert_profile = "INSERT INTO khach_hang_san_pham 
        (ma_kh, ten_khach_hang, nvbh, ma_sp, ma_ban, gia_ban_cu, gia_bao_bi_cu, gia_van_chuyen_cu, hoa_hong, chi_phi_khac, gia_chenh_lech_cu, gia_goc, quy_cach, thu_hoi_bb, ghi_chu_cu, ngay_cap_nhat) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW()) 
        ON DUPLICATE KEY UPDATE 
            ten_khach_hang     = VALUES(ten_khach_hang),
            nvbh               = VALUES(nvbh),
            ma_ban             = VALUES(ma_ban),
            gia_ban_cu         = IF(VALUES(gia_ban_cu) > 0, VALUES(gia_ban_cu), gia_ban_cu),
            gia_bao_bi_cu      = VALUES(gia_bao_bi_cu),
            gia_van_chuyen_cu  = VALUES(gia_van_chuyen_cu),
            hoa_hong           = VALUES(hoa_hong),
            chi_phi_khac       = VALUES(chi_phi_khac),
            gia_chenh_lech_cu  = VALUES(gia_chenh_lech_cu),
            gia_goc            = VALUES(gia_goc),
            quy_cach           = VALUES(quy_cach),
            thu_hoi_bb         = VALUES(thu_hoi_bb),
            ghi_chu_cu         = VALUES(ghi_chu_cu),
            ngay_cap_nhat      = NOW()";
    $stmt_insert_profile = $pdo->prepare($sql_insert_profile);

    // --- 3. GHI VÀO BẢNG LỊCH SỬ BÁO GIÁ (HỖ TRỢ UPSERT THEO SO_BAO_GIA) ---
    if (!$only_costs) {
        // Kiểm tra xem số báo giá đã tồn tại trong lịch sử chưa
        $stmt_chk_bg = $pdo->prepare("SELECT id FROM lich_su_bao_gia WHERE so_bao_gia = ? LIMIT 1");
        $stmt_chk_bg->execute([$so_bao_gia]);
        $existing_bg = $stmt_chk_bg->fetch(PDO::FETCH_ASSOC);

        if ($existing_bg) {
            $id_bao_gia = $existing_bg['id'];
            // Cập nhật lại thông tin tổng của báo giá cũ
            $stmt_up_bg = $pdo->prepare("UPDATE lich_su_bao_gia SET ma_kh = ?, ten_khach_hang = ?, nguoi_lap = ?, ngay_lap = NOW() WHERE id = ?");
            $stmt_up_bg->execute([$ma_kh, $ten_kh, $nguoi_lap, $id_bao_gia]);

            // Xóa chi tiết cũ để ghi nhận danh sách sản phẩm mới nhất từ giao diện
            $pdo->prepare("DELETE FROM lich_su_bao_gia_chi_tiet WHERE id_bao_gia = ?")->execute([$id_bao_gia]);
        } else {
            // Tạo mới bản ghi tổng ở bảng lich_su_bao_gia (có lưu kèm so_bao_gia)
            $stmt_log = $pdo->prepare("INSERT INTO lich_su_bao_gia (so_bao_gia, ma_kh, ten_khach_hang, nguoi_lap, ngay_lap) VALUES (?, ?, ?, ?, NOW())");
            $stmt_log->execute([$so_bao_gia, $ma_kh, $ten_kh, $nguoi_lap]);
            $id_bao_gia = $pdo->lastInsertId();
        }

        $sql_detail = "INSERT INTO lich_su_bao_gia_chi_tiet 
            (id_bao_gia, ma_sp, ma_ban, gia_von_luc_bao, bao_bi_moi, van_chuyen_moi, khac_moi, hoa_hong_moi, chenh_lech_moi, gia_moi_cuoi_cung, quy_cach, thu_hoi_bb, ghi_chu) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt_detail = $pdo->prepare($sql_detail);
    }

    // --- 4. VÒNG LẶP XỬ LÝ THEO TỪNG DÒNG HÀNG ---
    foreach ($ma_sps as $i => $ma_sp) {
        $row_id     = (int)($row_ids[$i] ?? 0);
        $ma_sp      = trim($ma_sp);
        $ma_ban     = trim($_POST['ma_ban'][$i] ?? $ma_sp); 
        $gia_von    = round((float)($_POST['gia_von'][$i] ?? 0));
        $bao_bi     = round((float)($_POST['bao_bi_moi'][$i] ?? 0));
        $van_chuyen = round((float)($_POST['van_chuyen_moi'][$i] ?? 0));
        $hoa_hong   = round((float)($_POST['hoa_hong_moi'][$i] ?? 0));
        $khac       = round((float)($_POST['khac_moi'][$i] ?? 0));
        $chenh_lech = round((float)($_POST['chenh_lech_moi'][$i] ?? 0));
        $gia_moi    = round((float)($_POST['gia_moi_cuoi_cung'][$i] ?? 0));
        $quy_cach   = trim($_POST['quy_cach'][$i] ?? '');
        $thu_hoi_bb = (int)($_POST['thu_hoi_bb'][$i] ?? 0); // Nhận cờ Thu hồi vỏ bao bì (0 hoặc 1)
        $ghi_chu    = trim($_POST['ghi_chu'][$i] ?? '');

        // Ghi chi tiết lịch sử báo giá
        if (!$only_costs && isset($stmt_detail)) {
            $stmt_detail->execute([
                $id_bao_gia, $ma_sp, $ma_ban, $gia_von, $bao_bi, 
                $van_chuyen, $khac, $hoa_hong, $chenh_lech, $gia_moi, 
                $quy_cach, $thu_hoi_bb, $ghi_chu 
            ]);
        }

        // Phân định UPDATE DÒNG CŨ vs INSERT DÒNG MỚI
        if ($only_costs) {
            // NÚT 1: CẬP NHẬT PHỤ PHÍ (GIỮ GIÁ BÁN)
            if ($row_id > 0) {
                $stmt_update_cost_by_id->execute([
                    $ten_kh, $nvbh, $ma_ban, $bao_bi, $van_chuyen, 
                    $hoa_hong, $khac, $chenh_lech, $gia_von, $quy_cach, 
                    $thu_hoi_bb, $ghi_chu, $row_id, $ma_kh
                ]);
            } else {
                $stmt_insert_profile->execute([
                    $ma_kh, $ten_kh, $nvbh, $ma_sp, $ma_ban, 0, 
                    $bao_bi, $van_chuyen, $hoa_hong, $khac, $chenh_lech, 
                    $gia_von, $quy_cach, $thu_hoi_bb, $ghi_chu
                ]);
            }
        } else {
            // NÚT 2: LƯU BÁO GIÁ MỚI (LƯU VÀO HỒ SƠ GIÁ)
            if ($row_id > 0) {
                $stmt_update_profile_by_id->execute([
                    $ten_kh, $nvbh, $ma_ban, $gia_moi, $bao_bi, 
                    $van_chuyen, $hoa_hong, $khac, $chenh_lech, $gia_von, 
                    $quy_cach, $thu_hoi_bb, $ghi_chu, $row_id, $ma_kh
                ]);
            } else {
                $stmt_insert_profile->execute([
                    $ma_kh, $ten_kh, $nvbh, $ma_sp, $ma_ban, $gia_moi, 
                    $bao_bi, $van_chuyen, $hoa_hong, $khac, $chenh_lech, 
                    $gia_von, $quy_cach, $thu_hoi_bb, $ghi_chu
                ]);
            }
        }
    }

    $pdo->commit();

    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success'    => true,
        'so_bao_gia' => $so_bao_gia,
        'message'    => $only_costs 
            ? "✅ Đã cập nhật xong Cơ cấu phụ phí, Quy cách & Ghi chú vào hệ thống!" 
            : "✅ AMIBOND đã lưu thành công Báo giá số [$so_bao_gia]!",
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'message' => '❌ Lỗi hệ thống: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
?>