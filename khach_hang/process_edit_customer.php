<?php
/**
 * FILE: process_edit_customer.php
 * HỆ THỐNG AMIBOND - XỬ LÝ CẬP NHẬT THÔNG TIN ĐỐI TÁC ĐA TẦNG (V7.3 - Hỗ trợ phân quyền KH/NCC linh hoạt)
 * Chức năng: Tiếp nhận request AJAX từ edit_customer.php, xử lý đổi mã KH, upsert full repeater 
 *           (ngân hàng, kho, liên hệ) và cờ vai trò đối tác, trả về phản hồi JSON.
 */

// Bắt buộc thiết lập Header JSON cho AJAX
header('Content-Type: application/json; charset=utf-8');

// Tắt hiển thị lỗi dạng HTML để tránh hỏng chuỗi JSON trả về client
ini_set('display_errors', 0);
error_reporting(E_ALL);

require '../config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

try {
    // 1. KIỂM TRA PHƯƠNG THỨC VÀ DỮ LIỆU CƠ BẢN
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['old_ma_kh']) || empty($_POST['new_ma_kh'])) {
        throw new Exception("Phương thức truy cập hoặc mã định danh đối tác không hợp lệ!");
    }

    // Lấy mã cũ và mã mới do người dùng nhập trên giao diện
    $old_ma_kh = strtoupper(trim($_POST['old_ma_kh']));
    $new_ma_kh = strtoupper(trim($_POST['new_ma_kh']));

    // 2. TIẾP NHẬN & CHUẨN HÓA DỮ LIỆU CHÍNH
    $ten_khach_hang = mb_strtoupper(trim($_POST['ten_khach_hang'] ?? ''), 'UTF-8'); 
    $ma_so_thue     = trim($_POST['ma_so_thue'] ?? '');
    $dien_thoai_cty = trim($_POST['dien_thoai_cty'] ?? '');
    $fax            = trim($_POST['fax'] ?? '');
    $website        = trim($_POST['website'] ?? '');

    // Xử lý mảng Email gộp thành chuỗi dấu phẩy
    $danh_sach_emails = $_POST['email_KH'] ?? [];
    $email_KH_string = "";
    if (is_array($danh_sach_emails)) {
        $email_KH_string = implode(',', array_filter(array_map('trim', $danh_sach_emails)));
    }

    $dia_chi_dkkd   = trim($_POST['dia_chi_dkkd'] ?? '');
    $nvbh           = trim($_POST['nvbh'] ?? '');
    $id_nhom_kh     = !empty($_POST['id_nhom_kh']) ? intval($_POST['id_nhom_kh']) : null;
    $ghi_chu        = trim($_POST['ghi_chu'] ?? '');

    // Phân loại tiến độ & Vai trò hệ thống (Bổ sung tiếp nhận linh hoạt cờ KH/NCC)
    $loai_kh        = $_POST['radio_loai'] ?? 'TIEM_NANG'; 
    $is_khach_hang  = isset($_POST['is_khach_hang']) ? 1 : 0;
    $is_nha_cung_cap = isset($_POST['is_nha_cung_cap']) ? 1 : 0;

    // Điều khoản tài chính & Hạn mức nợ
    $dieu_khoan_tt  = $_POST['dieu_khoan_tt'] ?? 'TM_CK';
    $loai_dieu_khoan = $_POST['loai_dieu_khoan'] ?? 'THEO_NGAY';
    $so_ngay_no     = intval($_POST['so_ngay_no'] ?? 0);
    $ngay_chot_so   = !empty($_POST['ngay_chot_so']) ? intval($_POST['ngay_chot_so']) : null;
    $so_ngay_gia_han = intval($_POST['so_ngay_gia_han'] ?? 0);
    $no_toi_da      = floatval(str_replace([',', '.'], '', $_POST['no_toi_da'] ?? 0)); 

    // 3. TIẾP NHẬN DỮ LIỆU MẢNG ĐỘNG (REPEATER)
    $danh_sach_ngan_hang = $_POST['ngan_hang'] ?? [];
    $danh_sach_dia_chi   = $_POST['dia_chi'] ?? [];
    $danh_sach_lien_he   = $_POST['lien_he'] ?? [];

    if (empty($new_ma_kh) || empty($ten_khach_hang)) {
        throw new Exception("Mã đối tác mới và Tên đối tác/khách hàng không được để trống!");
    }

    if (!isset($pdo) || !$pdo) {
        throw new Exception("Không thể kết nối Cơ sở dữ liệu!");
    }

    // Bắt đầu giao dịch an toàn dữ liệu
    $pdo->beginTransaction();

    // --- BƯỚC 0: XỬ LÝ ĐỔI MÃ KHÁCH HÀNG (NẾU CÓ THAY ĐỔI) ---
    $target_ma_kh = $old_ma_kh;
    if ($old_ma_kh !== $new_ma_kh) {
        // Kiểm tra xem mã mới đã tồn tại ở bản ghi khác chưa
        $check_exist = $pdo->prepare("SELECT COUNT(*) FROM danh_muc_khach_hang WHERE ma_kh = ?");
        $check_exist->execute([$new_ma_kh]);
        if ($check_exist->fetchColumn() > 0) {
            throw new Exception("Mã đối tác mới [$new_ma_kh] đã tồn tại trên hệ thống. Vui lòng chọn mã khác!");
        }

        // Cập nhật khóa chính ở bảng chính trước
        $update_pk = $pdo->prepare("UPDATE danh_muc_khach_hang SET ma_kh = ? WHERE ma_kh = ?");
        $update_pk->execute([$new_ma_kh, $old_ma_kh]);

        // Cập nhật đồng bộ mã mới sang các bảng phụ liên thông
        $pdo->prepare("UPDATE khach_hang_ngan_hang SET ma_kh = ? WHERE ma_kh = ?")->execute([$new_ma_kh, $old_ma_kh]);
        $pdo->prepare("UPDATE khach_hang_dia_chi SET ma_kh = ? WHERE ma_kh = ?")->execute([$new_ma_kh, $old_ma_kh]);
        $pdo->prepare("UPDATE khach_hang_lien_he SET ma_kh = ? WHERE ma_kh = ?")->execute([$new_ma_kh, $old_ma_kh]);

        // Chuyển target sang mã mới để các bước tiếp theo update đúng bản ghi
        $target_ma_kh = $new_ma_kh;
    }

    // --- BƯỚC 1: UPDATE THÔNG TIN CHI TIẾT BẢNG CHÍNH (Đã bao gồm is_khach_hang & is_nha_cung_cap) ---
    $sql_main = "UPDATE danh_muc_khach_hang SET 
                    ten_khach_hang = ?, ma_so_thue = ?, email_KH = ?, dien_thoai_cty = ?, 
                    fax = ?, website = ?, dia_chi_dkkd = ?, nvbh = ?, id_nhom_kh = ?, 
                    loai_kh = ?, ghi_chu = ?, is_khach_hang = ?, is_nha_cung_cap = ?, 
                    dieu_khoan_tt = ?, loai_dieu_khoan = ?, so_ngay_no = ?, 
                    ngay_chot_so = ?, so_ngay_gia_han = ?, no_toi_da = ? 
                 WHERE ma_kh = ?";

    $stmt_main = $pdo->prepare($sql_main);
    $stmt_main->execute([
        $ten_khach_hang, 
        $ma_so_thue, 
        $email_KH_string, 
        $dien_thoai_cty,
        $fax,
        $website,
        $dia_chi_dkkd, 
        $nvbh, 
        $id_nhom_kh, 
        $loai_kh, 
        $ghi_chu, 
        $is_khach_hang, 
        $is_nha_cung_cap, 
        $dieu_khoan_tt, 
        $loai_dieu_khoan,
        $so_ngay_no, 
        $ngay_chot_so,
        $so_ngay_gia_han,
        $no_toi_da, 
        $target_ma_kh
    ]);

    // --- BƯỚC 2: UPSERT THÔNG MINH DANH SÁCH TÀI KHOẢN NGÂN HÀNG ---
    $kept_bank_ids = [];
    $is_first_bank = true;

    if (!empty($danh_sach_ngan_hang)) {
        foreach ($danh_sach_ngan_hang as $bank) {
            if (empty(trim($bank['so_tai_khoan'] ?? '')) || empty(trim($bank['ten_ngan_hang'] ?? ''))) continue;

            $bank_id       = !empty($bank['id_dong']) ? intval($bank['id_dong']) : (!empty($bank['id']) ? intval($bank['id']) : null);
            $so_tai_khoan  = trim($bank['so_tai_khoan']);
            $ten_ngan_hang = trim($bank['ten_ngan_hang']);
            $chi_nhanh     = !empty(trim($bank['chi_nhanh_nh'] ?? '')) ? trim($bank['chi_nhanh_nh']) : null;
            $tinh_thanh    = !empty(trim($bank['tinh_thanh_nh'] ?? '')) ? trim($bank['tinh_thanh_nh']) : null;
            $is_default    = $is_first_bank ? 1 : 0;

            if ($bank_id) {
                // Cập nhật dòng cũ
                $sql_update_bank = "UPDATE khach_hang_ngan_hang 
                                    SET so_tai_khoan = ?, ten_ngan_hang = ?, chi_nhanh_nh = ?, 
                                        tinh_thanh_nh = ?, is_default = ? 
                                    WHERE id = ? AND ma_kh = ?";
                $pdo->prepare($sql_update_bank)->execute([$so_tai_khoan, $ten_ngan_hang, $chi_nhanh, $tinh_thanh, $is_default, $bank_id, $target_ma_kh]);
                $kept_bank_ids[] = $bank_id;
            } else {
                // Thêm dòng mới
                $sql_insert_bank = "INSERT INTO khach_hang_ngan_hang 
                                    (ma_kh, so_tai_khoan, ten_ngan_hang, chi_nhanh_nh, tinh_thanh_nh, is_default) 
                                    VALUES (?, ?, ?, ?, ?, ?)";
                $stmt_ins_bank = $pdo->prepare($sql_insert_bank);
                $stmt_ins_bank->execute([$target_ma_kh, $so_tai_khoan, $ten_ngan_hang, $chi_nhanh, $tinh_thanh, $is_default]);
                $kept_bank_ids[] = $pdo->lastInsertId();
            }
            $is_first_bank = false;
        }
    }

    // Xóa những dòng ngân hàng đã gỡ trên UI
    if (!empty($kept_bank_ids)) {
        $in_clause_bank = implode(',', array_fill(0, count($kept_bank_ids), '?'));
        $sql_del_bank = "DELETE FROM khach_hang_ngan_hang WHERE ma_kh = ? AND id NOT IN ($in_clause_bank)";
        $pdo->prepare($sql_del_bank)->execute(array_merge([$target_ma_kh], $kept_bank_ids));
    } else {
        $pdo->prepare("DELETE FROM khach_hang_ngan_hang WHERE ma_kh = ?")->execute([$target_ma_kh]);
    }

    // --- BƯỚC 3: UPSERT THÔNG MINH DANH SÁCH ĐỊA CHỈ KHO HÀNG ---
    $kept_dc_ids = [];
    $is_first_dc = true;

    if (!empty($danh_sach_dia_chi)) {
        foreach ($danh_sach_dia_chi as $dc) {
            if (empty(trim($dc['chi_tiet'] ?? ''))) continue;

            $dc_id      = !empty($dc['id_dong']) ? intval($dc['id_dong']) : (!empty($dc['id']) ? intval($dc['id']) : null);
            $ten_kho    = !empty(trim($dc['ten_kho'] ?? '')) ? trim($dc['ten_kho']) : 'Kho chính';
            $chi_tiet   = trim($dc['chi_tiet']);
            $dinh_vi    = !empty(trim($dc['dinh_vi_chi_tiet'] ?? '')) ? trim($dc['dinh_vi_chi_tiet']) : null;
            $nguoi_nhan = trim($dc['nguoi_nhan'] ?? '');
            $sdt        = trim($dc['sdt'] ?? '');
            $is_default = $is_first_dc ? 1 : 0;

            if ($dc_id) {
                // Cập nhật địa chỉ cũ
                $sql_update_dc = "UPDATE khach_hang_dia_chi 
                                  SET ten_kho_nhanh = ?, dia_chi_chi_tiet = ?, dinh_vi_chi_tiet = ?, 
                                      nguoi_nhan_tai_kho = ?, sdt_nhan_tai_kho = ?, is_default = ? 
                                  WHERE id = ? AND ma_kh = ?";
                $pdo->prepare($sql_update_dc)->execute([$ten_kho, $chi_tiet, $dinh_vi, $nguoi_nhan, $sdt, $is_default, $dc_id, $target_ma_kh]);
                $kept_dc_ids[] = $dc_id;
            } else {
                // Thêm mới địa chỉ
                $sql_insert_dc = "INSERT INTO khach_hang_dia_chi 
                                  (ma_kh, ten_kho_nhanh, dia_chi_chi_tiet, dinh_vi_chi_tiet, nguoi_nhan_tai_kho, sdt_nhan_tai_kho, is_default) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?)";
                $stmt_ins_dc = $pdo->prepare($sql_insert_dc);
                $stmt_ins_dc->execute([$target_ma_kh, $ten_kho, $chi_tiet, $dinh_vi, $nguoi_nhan, $sdt, $is_default]);
                $kept_dc_ids[] = $pdo->lastInsertId();
            }
            $is_first_dc = false;
        }
    }
    
    // Xóa địa chỉ đã gỡ khỏi UI
    if (!empty($kept_dc_ids)) {
        $in_clause_dc = implode(',', array_fill(0, count($kept_dc_ids), '?'));
        $sql_del_dc = "DELETE FROM khach_hang_dia_chi WHERE ma_kh = ? AND id NOT IN ($in_clause_dc)";
        $pdo->prepare($sql_del_dc)->execute(array_merge([$target_ma_kh], $kept_dc_ids));
    } else {
        $pdo->prepare("DELETE FROM khach_hang_dia_chi WHERE ma_kh = ?")->execute([$target_ma_kh]);
    }

    // --- BƯỚC 4: UPSERT THÔNG MINH DANH SÁCH NHÂN SỰ LIÊN HỆ ---
    $kept_lh_ids = [];

    if (!empty($danh_sach_lien_he)) {
        foreach ($danh_sach_lien_he as $lh) {
            if (empty(trim($lh['ho_ten'] ?? ''))) continue;

            $lh_id   = !empty($lh['id_dong']) ? intval($lh['id_dong']) : (!empty($lh['id']) ? intval($lh['id']) : null);
            $ho_ten  = trim($lh['ho_ten']);
            $chuc_vu = $lh['chuc_vu'] ?? 'MUA_HANG';
            $sdt_lh  = trim($lh['sdt'] ?? '');

            if ($lh_id) {
                // Cập nhật nhân sự cũ
                $sql_update_lh = "UPDATE khach_hang_lien_he 
                                  SET ho_ten = ?, chuc_vu = ?, so_dien_thoai = ? 
                                  WHERE id = ? AND ma_kh = ?";
                $pdo->prepare($sql_update_lh)->execute([$ho_ten, $chuc_vu, $sdt_lh, $lh_id, $target_ma_kh]);
                $kept_lh_ids[] = $lh_id;
            } else {
                // Thêm mới nhân sự
                $sql_insert_lh = "INSERT INTO khach_hang_lien_he (ma_kh, ho_ten, chuc_vu, so_dien_thoai) VALUES (?, ?, ?, ?)";
                $pdo->prepare($sql_insert_lh)->execute([$target_ma_kh, $ho_ten, $chuc_vu, $sdt_lh]);
                $kept_lh_ids[] = $pdo->lastInsertId();
            }
        }
    }

    // Xóa nhân sự đã gỡ khỏi UI
    if (!empty($kept_lh_ids)) {
        $in_clause_lh = implode(',', array_fill(0, count($kept_lh_ids), '?'));
        $sql_del_lh = "DELETE FROM khach_hang_lien_he WHERE ma_kh = ? AND id NOT IN ($in_clause_lh)";
        $pdo->prepare($sql_del_lh)->execute(array_merge([$target_ma_kh], $kept_lh_ids));
    } else {
        $pdo->prepare("DELETE FROM khach_hang_lien_he WHERE ma_kh = ?")->execute([$target_ma_kh]);
    }

    // Commit lưu toàn bộ thay đổi thành công
    $pdo->commit();

    // TRẢ VỀ PHẢN HỒI JSON THÀNH CÔNG CHO AJAX
    echo json_encode([
        'success' => true,
        'new_ma_kh' => $target_ma_kh,
        'message' => 'Đã cập nhật thành công hồ sơ đối tác [' . $target_ma_kh . '] !'
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    
    // TRẢ VỀ PHẢN HỒI JSON LỖI CHO AJAX
    echo json_encode([
        'success' => false,
        'message' => 'Lỗi hệ thống: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
?>