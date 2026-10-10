<?php 
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Tệp xử lý: Thêm Mới Hồ Sơ Đối Tác Hợp Nhất - V13.1 (Đồng bộ vai trò KH/NCC linh hoạt)
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (!file_exists('../config.php')) {
    die("Lỗi: Không tìm thấy file config.php tại đường dẫn ../config.php");
}
require '../config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['btnSave']) || isset($_POST['action_customer']))) {
    
    // A. Thu thập & làm sạch thông tin cơ bản pháp nhân
    $ma_kh            = strtoupper(trim($_POST['ma_kh'] ?? ''));
    $ten_khach_hang   = mb_strtoupper(trim($_POST['ten_khach_hang'] ?? ''), 'UTF-8');
    $dia_chi_dkkd     = trim($_POST['dia_chi_dkkd'] ?? '');
    $ma_so_thue       = trim($_POST['ma_so_thue'] ?? '');
    $dien_thoai_cty   = trim($_POST['dien_thoai_cty'] ?? '');
    $fax              = trim($_POST['fax'] ?? '');
    $website          = trim($_POST['website'] ?? '');

    // B. Logic gộp chuỗi Email
    $danh_sach_emails = $_POST['email_KH'] ?? [];
    $email_KH_string = "";
    if (is_array($danh_sach_emails)) {
        $filtered = array_filter(array_map('trim', $danh_sach_emails));
        $email_KH_string = implode(',', $filtered);
    } else {
        $email_KH_string = strtolower(trim($_POST['email_KH'] ?? ''));
    }
    
    // C. Cờ vai trò đối tác (0 hoặc 1) - Nhận diện đúng từ form động cả 2 chiều
    $is_khach_hang   = isset($_POST['is_khach_hang']) ? 1 : 0;
    $is_nha_cung_cap = isset($_POST['is_nha_cung_cap']) ? 1 : 0;

    // D. Cấu hình điều khoản công nợ kế toán nâng cao
    $dieu_khoan_tt   = $_POST['dieu_khoan_tt'] ?? 'TM_CK';
    $loai_dieu_khoan = $_POST['loai_dieu_khoan'] ?? 'THEO_NGAY';
    $so_ngay_no      = intval($_POST['so_ngay_no'] ?? 30);
    $ngay_chot_so    = !empty($_POST['ngay_chot_so']) ? intval($_POST['ngay_chot_so']) : null;
    $so_ngay_gia_han = intval($_POST['so_ngay_gia_han'] ?? 0);
    $no_toi_da       = floatval(str_replace([',', '.'], '', $_POST['no_toi_da'] ?? 0));

    // E. Điều phối & phân loại tiến độ hồ sơ
    $nvbh            = trim($_POST['nvbh'] ?? '');
    $id_nhom_kh      = !empty($_POST['id_nhom_kh']) ? intval($_POST['id_nhom_kh']) : null;
    $loai_kh         = $_POST['radio_loai'] ?? 'TIEM_NANG';
    $ghi_chu         = trim($_POST['ghi_chu'] ?? '');

    // F. Mảng dữ liệu Repeater động từ Form
    $danh_sach_ngan_hang = $_POST['ngan_hang'] ?? [];
    $danh_sach_dia_chi   = $_POST['dia_chi'] ?? [];
    $danh_sach_lien_he   = $_POST['lien_he'] ?? [];

    if (empty($ma_kh)) {
        die("Lỗi: Không được để trống Mã Đối Tác / KH!");
    }

    try {
        if (!isset($pdo) || !$pdo) {
            throw new Exception("Hệ thống không thể kết nối Database.");
        }

        $pdo->beginTransaction();

        // 1. Kiểm tra trùng lặp Mã đối tác
        $check_duplicate = $pdo->prepare("SELECT COUNT(*) FROM danh_muc_khach_hang WHERE ma_kh = ?");
        $check_duplicate->execute([$ma_kh]);
        if ($check_duplicate->fetchColumn() > 0) {
            throw new Exception("Mã đối tác [$ma_kh] đã tồn tại trên hệ thống. Không thể thêm mới trùng lặp.");
        }

        // 2. Chèn dữ liệu vào bảng danh_muc_khach_hang
        $sql_main = "INSERT INTO danh_muc_khach_hang 
                     (ma_kh, loai_kh, ten_khach_hang, id_nhom_kh, ghi_chu, nvbh, ma_so_thue, 
                      email_KH, dien_thoai_cty, fax, website, dieu_khoan_tt, loai_dieu_khoan, 
                      so_ngay_no, ngay_chot_so, so_ngay_gia_han, no_toi_da, dia_chi_dkkd, 
                      is_khach_hang, is_nha_cung_cap) 
                     VALUES 
                     (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt_main = $pdo->prepare($sql_main);
        $stmt_main->execute([
            $ma_kh, 
            $loai_kh, 
            $ten_khach_hang, 
            $id_nhom_kh, 
            $ghi_chu, 
            $nvbh, 
            $ma_so_thue,
            $email_KH_string, 
            $dien_thoai_cty, 
            $fax, 
            $website, 
            $dieu_khoan_tt,
            $loai_dieu_khoan,
            $so_ngay_no, 
            $ngay_chot_so,
            $so_ngay_gia_han,
            $no_toi_da, 
            $dia_chi_dkkd, 
            $is_khach_hang, 
            $is_nha_cung_cap
        ]);

        // 3. Đẩy mảng dữ liệu Tài khoản ngân hàng giao dịch
        if (!empty($danh_sach_ngan_hang) && is_array($danh_sach_ngan_hang)) {
            $sql_bank = "INSERT INTO khach_hang_ngan_hang 
                         (ma_kh, so_tai_khoan, ten_ngan_hang, chi_nhanh_nh, tinh_thanh_nh, is_default) 
                         VALUES (?, ?, ?, ?, ?, ?)";
            $stmt_bank = $pdo->prepare($sql_bank);
            
            $is_first_bank = true;
            foreach ($danh_sach_ngan_hang as $bank) {
                if (!empty(trim($bank['so_tai_khoan'] ?? '')) && !empty(trim($bank['ten_ngan_hang'] ?? ''))) {
                    $default_bank_status = $is_first_bank ? 1 : 0;

                    $stmt_bank->execute([
                        $ma_kh,
                        trim($bank['so_tai_khoan']),
                        trim($bank['ten_ngan_hang']),
                        !empty(trim($bank['chi_nhanh_nh'] ?? '')) ? trim($bank['chi_nhanh_nh']) : null,
                        !empty(trim($bank['tinh_thanh_nh'] ?? '')) ? trim($bank['tinh_thanh_nh']) : null,
                        $default_bank_status
                    ]);
                    $is_first_bank = false;
                }
            }
        }

        // 4. Đẩy mảng dữ liệu Kho hàng / Địa chỉ giao nhận
        if (!empty($danh_sach_dia_chi) && is_array($danh_sach_dia_chi)) {
            $sql_dc = "INSERT INTO khach_hang_dia_chi 
                      (ma_kh, ten_kho_nhanh, dia_chi_chi_tiet, dinh_vi_chi_tiet, nguoi_nhan_tai_kho, sdt_nhan_tai_kho, is_default) 
                      VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt_dc = $pdo->prepare($sql_dc);
            
            $is_first_dc = true;
            foreach ($danh_sach_dia_chi as $dc) {
                if (!empty(trim($dc['chi_tiet'] ?? ''))) {
                    $dinh_vi = !empty(trim($dc['dinh_vi_chi_tiet'] ?? '')) ? trim($dc['dinh_vi_chi_tiet']) : null;

                    $stmt_dc->execute([
                        $ma_kh, 
                        !empty(trim($dc['ten_kho'] ?? '')) ? trim($dc['ten_kho']) : 'Kho chính', 
                        trim($dc['chi_tiet']), 
                        $dinh_vi,
                        trim($dc['nguoi_nhan'] ?? ''), 
                        trim($dc['sdt'] ?? ''),
                        ($is_first_dc ? 1 : 0)
                    ]);
                    $is_first_dc = false;
                }
            }
        }

        // 5. Đẩy mảng dữ liệu Nhân sự liên hệ phòng ban
        if (!empty($danh_sach_lien_he) && is_array($danh_sach_lien_he)) {
            $sql_lh = "INSERT INTO khach_hang_lien_he 
                      (ma_kh, ho_ten, so_dien_thoai, chuc_vu) 
                      VALUES (?, ?, ?, ?)";
            $stmt_lh = $pdo->prepare($sql_lh);
            
            foreach ($danh_sach_lien_he as $lh) {
                if (!empty(trim($lh['ho_ten'] ?? ''))) {
                    $stmt_lh->execute([
                        $ma_kh, 
                        trim($lh['ho_ten']), 
                        trim($lh['sdt'] ?? ''), 
                        trim($lh['chuc_vu'] ?? 'MUA_HANG')
                    ]);
                }
            }
        }

        $pdo->commit();

        $target_page = ($loai_kh === 'TIEM_NANG') ? 'potential_customers.php' : 'customers.php';
        header("Location: $target_page?success=1");
        exit();

    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        
        echo "<div style='margin:50px auto; max-width:600px; background:#fff5f5; border:1px solid #fc8181; padding:20px; border-radius:8px; font-family:sans-serif;'>
                <h2 style='color:#c53030; margin-top:0;'>❌ Lỗi Nghiệp Vụ Đồng Bộ ERP AMIBOND</h2>
                <p style='color:#2d3748;'><b>Chi tiết thông báo từ MySQL:</b> " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</p>
                <hr style='border:0; border-top:1px solid #feb2b2; margin:15px 0;'>
                <p style='font-size:13px; color:#718096;'>Hệ thống đã tự động rollback dữ liệu để đảm bảo an toàn.</p>
                <button onclick='history.back()' style='background:#f56565; color:white; border:none; padding:10px 20px; border-radius:6px; cursor:pointer; font-weight:bold;'>Quay lại sửa Form</button>
              </div>";
        exit();
    }
} else {
    echo "Yêu cầu truy cập không hợp lệ!";
}
exit;