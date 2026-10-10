<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: api_save_supplier_prices.php
 * PHÂN HỆ: Cung ứng - Lưu Bảng Giá Vật Tư / Sản Phẩm Mua Từ Nhà Cung Cấp
 * Tính năng: Dùng chung bảng khach_hang_san_pham, định danh xử lý theo row_db_id.
 */

error_reporting(0);
ini_set('display_errors', 0);

require '../config.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Phương thức gửi dữ liệu không hợp lệ.']);
    exit;
}

try {
    $ma_ncc     = trim($_POST['ma_kh'] ?? $_POST['ma_ncc'] ?? '');
    $ten_ncc    = trim($_POST['ten_kh'] ?? $_POST['ten_ncc'] ?? '');
    $ma_vattus  = $_POST['ma_sp'] ?? $_POST['ma_vattu'] ?? [];
    $row_db_ids = $_POST['row_db_id'] ?? [];
    $only_costs = isset($_POST['only_costs']) && $_POST['only_costs'] == '1';

    if (empty($ma_ncc) || empty($ma_vattus)) {
        throw new Exception("Thiếu mã Nhà cung cấp hoặc danh sách vật tư/mặt hàng!");
    }

    $pdo->beginTransaction();

    // Prepared Statement cho việc UPDATE dòng dữ liệu đã tồn tại
    $sql_update = "UPDATE khach_hang_san_pham SET 
                    ma_ban = ?,
                    gia_van_chuyen_cu = ?,
                    chi_phi_khac = ?,
                    gia_goc = ?,
                    " . ($only_costs ? "" : "gia_ban = ?,") . "
                    ghi_chu_cu = ?,
                    ngay_cap_nhat = NOW()
                   WHERE id = ? AND ma_kh = ?";
    $stmt_update = $pdo->prepare($sql_update);

    // Prepared Statement cho việc INSERT dòng vật tư/sản phẩm mới
    $sql_insert = "INSERT INTO khach_hang_san_pham 
                    (ma_kh, ma_sp, ma_ban, gia_ban, gia_goc, gia_van_chuyen_cu, chi_phi_khac, ghi_chu_cu, ngay_cap_nhat) 
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
    $stmt_insert = $pdo->prepare($sql_insert);

    // Prepared Statement ghi vết lịch sử biến động giá (nếu có bảng)
    $sql_log = "INSERT INTO lich_su_gia_nha_cung_cap 
                    (ma_ncc, ma_vattu, gia_mua_moi, gia_goc_ncc, gia_van_chuyen, chi_phi_khac, ghi_chu, ngay_tao, user_id) 
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)";
    $stmt_log = null;
    try {
        $stmt_log = $pdo->prepare($sql_log);
    } catch (Exception $e) {
        // Bỏ qua nếu chưa khởi tạo bảng lịch sử riêng
    }

    foreach ($ma_vattus as $i => $ma_vt) {
        $ma_vt          = trim($ma_vt);
        $db_id          = (int)($row_db_ids[$i] ?? 0);
        $ten_goi_rieng  = trim($_POST['ten_goi_rieng'][$i] ?? $_POST['ma_ban'][$i] ?? $ma_vt);
        $van_chuyen     = round((float)($_POST['van_chuyen_moi'][$i] ?? 0));
        $chi_phi_khac   = round((float)($_POST['chi_phi_khac_moi'][$i] ?? $_POST['khac_moi'][$i] ?? 0));
        $gia_goc_ncc    = round((float)($_POST['gia_goc_ncc_moi'][$i] ?? $_POST['gia_goc_moi'][$i] ?? 0));
        $gia_mua_moi    = round((float)($_POST['gia_mua_moi_cuoi_cung'][$i] ?? $_POST['gia_moi_cuoi_cung'][$i] ?? 0));
        $ghi_chu        = trim($_POST['ghi_chu'][$i] ?? '');

        if ($db_id > 0) {
            // 1A. Cập nhật dòng cũ theo ID
            if ($only_costs) {
                $stmt_update->execute([
                    $ten_goi_rieng,
                    $van_chuyen,
                    $chi_phi_khac,
                    $gia_goc_ncc,
                    $ghi_chu,
                    $db_id,
                    $ma_ncc
                ]);
            } else {
                $stmt_update->execute([
                    $ten_goi_rieng,
                    $van_chuyen,
                    $chi_phi_khac,
                    $gia_goc_ncc,
                    $gia_mua_moi,
                    $ghi_chu,
                    $db_id,
                    $ma_ncc
                ]);
            }
        } else {
            // 1B. Thêm mới dòng vật tư/sản phẩm cho NCC
            $stmt_insert->execute([
                $ma_ncc,
                $ma_vt,
                $ten_goi_rieng,
                $gia_mua_moi,
                $gia_goc_ncc,
                $van_chuyen,
                $chi_phi_khac,
                $ghi_chu
            ]);
        }

        // 2. Nếu là lưu giá mới, ghi lại nhật ký & cập nhật giá gốc vật tư
        if (!$only_costs) {
            $user_id = $_SESSION['user_id'] ?? 0;
            if ($stmt_log) {
                try {
                    $stmt_log->execute([
                        $ma_ncc, $ma_vt, $gia_mua_moi, $gia_goc_ncc, $van_chuyen, $chi_phi_khac, $ghi_chu, $user_id
                    ]);
                } catch (Exception $e) {}
            }

            // Cập nhật giá mua mới nhất vào Bảng danh mục sản phẩm/vật tư
            try {
                $sql_update_vt = "UPDATE danh_muc_vattu_nguyenlieu SET gia_nhap_gan_nhat = ? WHERE ma_vattu = ?";
                $pdo->prepare($sql_update_vt)->execute([$gia_mua_moi, $ma_vt]);
            } catch (Exception $e) {
                // Fallback nếu dùng bảng danh_muc_san_pham_moi
                try {
                    $sql_update_sp = "UPDATE danh_muc_san_pham_moi SET gia_thanh_du_kien = ? WHERE ma_sp = ?";
                    $pdo->prepare($sql_update_sp)->execute([$gia_mua_moi, $ma_vt]);
                } catch (Exception $ex) {}
            }
        }
    }

    $pdo->commit();

    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => true, 
        'message' => $only_costs ? '✅ Đã cập nhật xong cấu trúc phụ phí mua hàng!' : '✅ Đã cập nhật thành công Bảng giá mua mới và Hồ sơ Nhà cung cấp!',
    ]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'message' => '❌ Lỗi hệ thống: ' . $e->getMessage()]);
}