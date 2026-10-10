<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Quản Lý Kho Nguyên Liệu & Định Mức Kép (V6.8.2 - Đồng bộ linh hoạt dựa theo ma_nl_goc)
 * Tối ưu vận hành: Cho phép đổi Mã & Tên BTP độc lập, đồng bộ số dư ton_kho_btp chính xác qua ma_nl_goc.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$current_page = basename(__FILE__);

// --- 1. AJAX: LẤY THÔNG TIN CHI TIẾT NGUYÊN LIỆU ---
if (isset($_GET['get_nl_detail'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    $ma_nl = trim($_GET['get_nl_detail']);
    
    // Tìm tồn kho BTP tương ứng thông qua ánh xạ ma_nl_goc trong danh_muc_thanh_pham
    $stmt = $pdo->prepare("
        SELECT nl.*, COALESCE(btp.so_luong_ton, 0) as ton_btp_hien_tai, dm.ma_hang as ma_btp_lien_ket
        FROM nguyen_lieu nl
        LEFT JOIN danh_muc_thanh_pham dm ON nl.ma_nl = dm.ma_nl_goc
        LEFT JOIN ton_kho_btp btp ON dm.ma_hang = btp.ma_btp
        WHERE nl.ma_nl = ?
    ");
    $stmt->execute([$ma_nl]);
    echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
    exit;
}

// --- 2. AJAX: CẬP NHẬT CẤU HÌNH ĐỊNH MỨC KHO NGUYÊN LIỆU ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action_update_limit'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $ma_nl = trim($_POST['limit_ma_nl']);
        $min = (float)$_POST['ton_kho_toi_thieu'];
        $max = (float)$_POST['ton_kho_toi_da'];

        if ($max > 0 && $min > $max) {
            throw new Exception("Ngưỡng an toàn tối thiểu không được lớn hơn ngưỡng lưu trữ tối đa!");
        }

        $stmt = $pdo->prepare("UPDATE nguyen_lieu SET ton_kho_toi_thieu = ?, ton_kho_toi_da = ? WHERE ma_nl = ?");
        $stmt->execute([$min, $max, $ma_nl]);

        echo json_encode(['status' => 'success', 'msg' => "Đã cập nhật định mức thành công!"]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}

// --- 3. AJAX: XỬ LÝ HỦY CHỨNG TỪ SAI SÓT ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action_huy_phieu'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();
        
        if (!isset($_POST['id_nhat_ky']) || empty($_POST['id_nhat_ky'])) {
            throw new Exception("Không nhận được định danh chứng từ cần xử lý!");
        }

        $id_nhat_ky = (int)$_POST['id_nhat_ky'];
        $nguoi_huy = $_SESSION['fullname'] ?? $_SESSION['user_fullname'] ?? 'Quản trị hệ thống';

        $stmt = $pdo->prepare("SELECT * FROM nhat_ky_nguyen_lieu WHERE id = ? FOR UPDATE");
        $stmt->execute([$id_nhat_ky]);
        $ct_goc = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$ct_goc) throw new Exception("Không tìm thấy chứng từ gốc trên hệ thống!");
        if (strpos($ct_goc['loai_giao_dich'], 'HUY_') === 0) throw new Exception("Chứng từ này vốn là chứng từ hủy, không thể tiếp tục hủy!");
        if (strpos($ct_goc['ghi_chu'], '(ĐÃ BỊ HỦY') !== false) throw new Exception("Chứng từ này đã được xử lý hủy trước đó!");

        $ma_nl = $ct_goc['ma_nl'];
        $so_luong_goc = (float)$ct_goc['so_luong'];
        $loai_gd_goc = $ct_goc['loai_giao_dich'];
        $ma_lo_sx_goc = !empty($ct_goc['ma_lo_sx']) ? $ct_goc['ma_lo_sx'] : null;

        // Lấy danh mục để kiểm tra tính chất kép
        $stmt_check_dm = $pdo->prepare("SELECT danh_muc_nl FROM nguyen_lieu WHERE ma_nl = ?");
        $stmt_check_dm->execute([$ma_nl]);
        $danh_muc_nl = $stmt_check_dm->fetchColumn();

        $is_goc_la_nhap = (strpos($loai_gd_goc, 'NHAP_') === 0);

        if ($is_goc_la_nhap) {
            $stmt_check = $pdo->prepare("SELECT so_luong_ton FROM nguyen_lieu WHERE ma_nl = ?");
            $stmt_check->execute([$ma_nl]);
            $ton_hien_tai = (float)($stmt_check->fetchColumn() ?: 0);
            
            if ($ton_hien_tai < $so_luong_goc) {
                throw new Exception("Không thể hủy phiếu nhập! Lượng tồn hiện tại trong kho (" . number_format($ton_hien_tai, 2) . " kg) nhỏ hơn lượng muốn khấu trừ quay đầu (" . number_format($so_luong_goc, 2) . " kg).");
            }
            
            // Trừ lại kho thô
            $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton - ? WHERE ma_nl = ?")->execute([$so_luong_goc, $ma_nl]);
            
            // ĐỒNG BỘ NGƯỢC LẠI BTP THEO ma_nl_goc NẾU LÀ SX_THUONG_MAI
            if ($danh_muc_nl === 'SX_THUONG_MAI') {
                $stmt_btp = $pdo->prepare("SELECT ma_hang FROM danh_muc_thanh_pham WHERE ma_nl_goc = ?");
                $stmt_btp->execute([$ma_nl]);
                $ma_btp_found = $stmt_btp->fetchColumn();

                if ($ma_btp_found) {
                    $pdo->prepare("UPDATE ton_kho_btp SET so_luong_ton = so_luong_ton - ?, cap_nhat_cuoi = NOW() WHERE ma_btp = ?")->execute([$so_luong_goc, $ma_btp_found]);
                }
            }
        } else {
            // Cộng lại kho thô
            $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton + ? WHERE ma_nl = ?")->execute([$so_luong_goc, $ma_nl]);
            
            // ĐỒNG BỘ NGƯỢC LẠI BTP THEO ma_nl_goc NẾU LÀ SX_THUONG_MAI
            if ($danh_muc_nl === 'SX_THUONG_MAI') {
                $stmt_btp = $pdo->prepare("SELECT ma_hang FROM danh_muc_thanh_pham WHERE ma_nl_goc = ?");
                $stmt_btp->execute([$ma_nl]);
                $ma_btp_found = $stmt_btp->fetchColumn();

                if ($ma_btp_found) {
                    $pdo->prepare("UPDATE ton_kho_btp SET so_luong_ton = so_luong_ton + ?, cap_nhat_cuoi = NOW() WHERE ma_btp = ?")->execute([$so_luong_goc, $ma_btp_found]);
                }
            }
        }

        $ma_chong_tu_huy = "VOID" . date('YmdHis');
        $loai_gd_moi = "HUY_" . $loai_gd_goc;
        $ghi_chu_moi = "Chứng từ đảo kho tự động cho phiếu nhầm lẫn: " . $ct_goc['ma_giao_dich'];

        $sql_ins_huy = "INSERT INTO nhat_ky_nguyen_lieu (ma_nl, ma_giao_dich, ngay_giao_dich, loai_giao_dich, ma_lo_sx, so_luong, nguoi_thuc_hien, ghi_chu) VALUES (?, ?, NOW(), ?, ?, ?, ?, ?)";
        $pdo->prepare($sql_ins_huy)->execute([$ma_nl, $ma_chong_tu_huy, $loai_gd_moi, $ma_lo_sx_goc, $so_luong_goc, $nguoi_huy, $ghi_chu_moi]);

        $ghi_chu_goc_moi = $ct_goc['ghi_chu'] . " (ĐÃ BỊ HỦY BỞI PHIẾU ĐỐI ỨNG VÀO NGÀY " . date('d/m/Y H:i') . ")";
        $pdo->prepare("UPDATE nhat_ky_nguyen_lieu SET ghi_chu = ? WHERE id = ?")->execute([$ghi_chu_goc_moi, $id_nhat_ky]);

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Đã hủy chứng từ {$ct_goc['ma_giao_dich']}. Hệ thống đã nạp lệnh đảo kho cân đối số dư thành công!"]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}

// --- 4. XỬ LÝ LƯU PHIẾU BIẾN ĐỘNG KHO ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action_kho'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();

        $loai_giao_dich = $_POST['loai_giao_dich'] ?? ''; 
        $ma_nl          = trim($_POST['ma_nl'] ?? '');
        $so_luong       = (float)($_POST['so_luong'] ?? 0);
        $ma_lo_sx       = trim($_POST['ma_lo_sx'] ?? '');
        $ghi_chu        = trim($_POST['ghi_chu'] ?? '');
        $nguoi_ky       = $_SESSION['fullname'] ?? $_SESSION['user_fullname'] ?? 'Thủ kho AMIBOND';

        $input_date     = $_POST['ngay_giao_dich'] ?? date('Y-m-d');
        if (empty($input_date)) { $input_date = date('Y-m-d'); }
        $timestamp_giao_dich = $input_date . ' ' . date('H:i:s');

        if (empty($ma_nl) || empty($loai_giao_dich)) {
            throw new Exception("Thông tin chứng từ không đầy đủ!");
        }

        $stmt = $pdo->prepare("SELECT * FROM nguyen_lieu WHERE ma_nl = ? FOR UPDATE");
        $stmt->execute([$ma_nl]);
        $nl = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$nl) throw new Exception("Không tìm thấy mã vật tư [$ma_nl] trong hệ thống!");

        $prefix = in_array($loai_giao_dich, ['NHAP_MUA', 'NHAP_HOAN_TRA_NCC', 'NHAP_CHUYEN_DOI_RD']) ? "PNV-" : "PXV-";
        $ma_chong_tu = $prefix . date('ymdHis');

        $ma_btp   = strtoupper(trim($_POST['ma_tp'] ?? '')); 
        $ten_tp   = trim($_POST['ten_tp'] ?? '');

        if (empty($ma_btp)) $ma_btp = $nl['ma_nl'];
        if (empty($ten_tp)) $ten_tp = $nl['ten_nl'];

        // ─── PHÂN LUỒNG 1: ĐIỀU CHUYỂN HÀNG THƯƠNG MẠI THUẦN ───
        if ($loai_giao_dich === 'XUAT_CHUYEN_KHO_TP' && $nl['danh_muc_nl'] === 'THUONG_MAI_THUAN') {
            $sl_ton_goc_kg = (float)$nl['so_luong_ton'];
            if ($sl_ton_goc_kg <= 0) {
                throw new Exception("Mặt hàng thương mại [$ma_nl] đã hết tồn kho, không thể điều chuyển!");
            }

            // Đồng bộ danh mục thành phẩm + Ánh xạ ma_nl_goc
            $stmt_dm = $pdo->prepare("SELECT ma_hang FROM danh_muc_thanh_pham WHERE ma_hang = ?");
            $stmt_dm->execute([$ma_btp]);

            if (!$stmt_dm->fetch()) {
                $sql_ins_dm = "INSERT INTO danh_muc_thanh_pham (ma_hang, ten_hang, parent_id, don_vi_tinh, trong_luong, tinh_chat, dinh_muc_ton_kho, trang_thai, ngay_tao, ma_nl_goc) VALUES (?, ?, NULL, 'kg', 1.00, 'Bán thành phẩm', 10.00, 1, NOW(), ?)";
                $pdo->prepare($sql_ins_dm)->execute([$ma_btp, $ten_tp, $ma_nl]);
            } else {
                $pdo->prepare("UPDATE danh_muc_thanh_pham SET ma_nl_goc = ? WHERE ma_hang = ?")->execute([$ma_nl, $ma_btp]);
            }

            $stmt_tkbtp = $pdo->prepare("SELECT ma_btp FROM ton_kho_btp WHERE ma_btp = ?");
            $stmt_tkbtp->execute([$ma_btp]);
            if ($stmt_tkbtp->fetch()) {
                $pdo->prepare("UPDATE ton_kho_btp SET so_luong_ton = so_luong_ton + ?, cap_nhat_cuoi = NOW() WHERE ma_btp = ?")->execute([$sl_ton_goc_kg, $ma_btp]);
            } else {
                $pdo->prepare("INSERT INTO ton_kho_btp (ma_btp, so_luong_ton, cap_nhat_cuoi) VALUES (?, ?, NOW())")->execute([$ma_btp, $sl_ton_goc_kg]);
            }

            $sql_ledger = "INSERT INTO nhat_ky_nguyen_lieu (ma_nl, ma_giao_dich, ngay_giao_dich, loai_giao_dich, so_luong, nguoi_thuc_hien, ghi_chu) VALUES (?, ?, ?, 'XUAT_CHUYEN_KHO_TP_DUT_DIEM', ?, ?, ?)";
            $pdo->prepare($sql_ledger)->execute([$ma_nl, $ma_chong_tu, $timestamp_giao_dich, $sl_ton_goc_kg, $nguoi_ky, "Xuất dứt điểm toàn bộ $sl_ton_goc_kg kg thô quy đổi sang kho bán thành phẩm ton_kho_btp."]);

            $pdo->prepare("DELETE FROM nguyen_lieu WHERE ma_nl = ?")->execute([$ma_nl]);

        } else {
            // ─── PHÂN LUỒNG 2: HÀNG THƯỜNG VÀ HÀNG ĐỊNH MỨC KÉP (SX_THUONG_MAI) ───
            $is_nhap = in_array($loai_giao_dich, ['NHAP_MUA', 'NHAP_HOAN_TRA_NCC', 'NHAP_CHUYEN_DOI_RD']);

            if ($loai_giao_dich === 'XUAT_SAN_XUAT' && empty($ma_lo_sx)) {
                throw new Exception("Nghiệp vụ xuất phân xưởng nấu mẻ keo bắt buộc phải khai báo Số lô sản xuất!");
            }

            if ($loai_giao_dich === 'XUAT_CHUYEN_KHO_TP' && $nl['danh_muc_nl'] === 'SX_THUONG_MAI') {
                $sl_ton_goc_kg = (float)$nl['so_luong_ton'];

                // Đồng bộ danh mục thành phẩm + Khởi tạo/Ánh xạ ma_nl_goc
                $stmt_dm = $pdo->prepare("SELECT ma_hang FROM danh_muc_thanh_pham WHERE ma_hang = ?");
                $stmt_dm->execute([$ma_btp]);

                if (!$stmt_dm->fetch()) {
                    $sql_ins_dm = "INSERT INTO danh_muc_thanh_pham (ma_hang, ten_hang, parent_id, don_vi_tinh, trong_luong, tinh_chat, dinh_muc_ton_kho, trang_thai, ngay_tao, ma_nl_goc) VALUES (?, ?, NULL, 'kg', 1.00, 'Bán thành phẩm', 10.00, 1, NOW(), ?)";
                    $pdo->prepare($sql_ins_dm)->execute([$ma_btp, $ten_tp, $ma_nl]);
                } else {
                    $pdo->prepare("UPDATE danh_muc_thanh_pham SET ma_nl_goc = ? WHERE ma_hang = ?")->execute([$ma_nl, $ma_btp]);
                }

                $stmt_check_con = $pdo->prepare("SELECT ma_btp FROM ton_kho_btp WHERE ma_btp = ?");
                $stmt_check_con->execute([$ma_btp]);
                
                if ($stmt_check_con->fetch()) {
                    $pdo->prepare("UPDATE ton_kho_btp SET so_luong_ton = ?, cap_nhat_cuoi = NOW() WHERE ma_btp = ?")->execute([$sl_ton_goc_kg, $ma_btp]);
                } else {
                    $pdo->prepare("INSERT INTO ton_kho_btp (ma_btp, so_luong_ton, cap_nhat_cuoi) VALUES (?, ?, NOW())")->execute([$ma_btp, $sl_ton_goc_kg]);
                }

                $sql_ledger = "INSERT INTO nhat_ky_nguyen_lieu (ma_nl, ma_giao_dich, ngay_giao_dich, loai_giao_dich, so_luong, nguoi_thuc_hien, ghi_chu) VALUES (?, ?, ?, ?, ?, ?, ?)";
                $pdo->prepare($sql_ledger)->execute([$ma_nl, $ma_chong_tu, $timestamp_giao_dich, 'SAO_LUU_SANG_KHO_TP', $sl_ton_goc_kg, $nguoi_ky, "Liên thông kép: Đồng bộ phẳng số dư {$sl_ton_goc_kg} kg sang kho BTP ton_kho_btp [{$ma_btp}]."]);
                
            } else {
                if ($so_luong <= 0) throw new Exception("Số lượng hạch toán phải lớn hơn 0!");

                // 🎯 TÌM MÃ BTP ĐỐI ỨNG QUA ÁNH XẠ ma_nl_goc TRONG danh_muc_thanh_pham
                $stmt_find_btp = $pdo->prepare("SELECT ma_hang, ten_hang FROM danh_muc_thanh_pham WHERE ma_nl_goc = ?");
                $stmt_find_btp->execute([$ma_nl]);
                $btp_mapped = $stmt_find_btp->fetch(PDO::FETCH_ASSOC);

                $target_ma_btp = $btp_mapped['ma_hang'] ?? $ma_nl;
                $target_ten_btp = $btp_mapped['ten_hang'] ?? $nl['ten_nl'];

                if (!$is_nhap) {
                    if ((float)$nl['so_luong_ton'] < $so_luong) {
                        throw new Exception("Lượng tồn kho thô không đủ để xuất (Hiện còn: " . number_format($nl['so_luong_ton'], 2) . ")!");
                    }
                    // 1. Trừ tồn kho nguyên liệu
                    $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton - ? WHERE ma_nl = ?")->execute([$so_luong, $ma_nl]);

                    // 2. ĐỒNG BỘ TRỪ SANG BTP (NẾU LÀ HÀNG SX_THUONG_MAI)
                    if ($nl['danh_muc_nl'] === 'SX_THUONG_MAI') {
                        $pdo->prepare("UPDATE ton_kho_btp SET so_luong_ton = so_luong_ton - ?, cap_nhat_cuoi = NOW() WHERE ma_btp = ?")->execute([$so_luong, $target_ma_btp]);
                    }
                } else {
                    // 1. Cộng tồn kho nguyên liệu
                    $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = so_luong_ton + ? WHERE ma_nl = ?")->execute([$so_luong, $ma_nl]);

                    // 2. ĐỒNG BỘ CỘNG SANG BTP (NẾU LÀ HÀNG SX_THUONG_MAI)
                    if ($nl['danh_muc_nl'] === 'SX_THUONG_MAI') {
                        // Tự động kiểm tra để tạo bản ghi trong danh_muc_thanh_pham nếu chưa có
                        $stmt_dm = $pdo->prepare("SELECT ma_hang FROM danh_muc_thanh_pham WHERE ma_hang = ?");
                        $stmt_dm->execute([$target_ma_btp]);
                        if (!$stmt_dm->fetch()) {
                            $sql_ins_dm = "INSERT INTO danh_muc_thanh_pham (ma_hang, ten_hang, parent_id, don_vi_tinh, trong_luong, tinh_chat, dinh_muc_ton_kho, trang_thai, ngay_tao, ma_nl_goc) VALUES (?, ?, NULL, 'kg', 1.00, 'Bán thành phẩm', 10.00, 1, NOW(), ?)";
                            $pdo->prepare($sql_ins_dm)->execute([$target_ma_btp, $target_ten_btp, $ma_nl]);
                        }

                        // Cập nhật hoặc chèn mới vào tồn kho BTP
                        $stmt_check_btp = $pdo->prepare("SELECT ma_btp FROM ton_kho_btp WHERE ma_btp = ?");
                        $stmt_check_btp->execute([$target_ma_btp]);
                        if ($stmt_check_btp->fetch()) {
                            $pdo->prepare("UPDATE ton_kho_btp SET so_luong_ton = so_luong_ton + ?, cap_nhat_cuoi = NOW() WHERE ma_btp = ?")->execute([$so_luong, $target_ma_btp]);
                        } else {
                            $pdo->prepare("INSERT INTO ton_kho_btp (ma_btp, so_luong_ton, cap_nhat_cuoi) VALUES (?, ?, NOW())")->execute([$target_ma_btp, $so_luong]);
                        }
                    }
                }

                $sql_ledger = "INSERT INTO nhat_ky_nguyen_lieu (ma_nl, ma_giao_dich, ngay_giao_dich, ma_lo_sx, loai_giao_dich, so_luong, nguoi_thuc_hien, ghi_chu) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $pdo->prepare($sql_ledger)->execute([$ma_nl, $ma_chong_tu, $timestamp_giao_dich, !empty($ma_lo_sx) ? $ma_lo_sx : null, $loai_giao_dich, $so_luong, $nguoi_ky, $ghi_chu]);
            }
        }

        if ($loai_giao_dich === 'XUAT_CHO_RD' && isset($so_luong) && $so_luong > 0) {
            $stmt_rd = $pdo->prepare("SELECT id FROM nguyen_lieu_thu_nghiem WHERE ten_nl_thu_nghiem = ? AND quy_cach = 'Bốc từ xưởng chính'");
            $stmt_rd->execute([$nl['ten_nl']]);
            $existing_rd = $stmt_rd->fetch(PDO::FETCH_ASSOC);

            if ($existing_rd) {
                $pdo->prepare("UPDATE nguyen_lieu_thu_nghiem SET so_luong_ton = so_luong_ton + ? WHERE id = ?")->execute([$so_luong, $existing_rd['id']]);
            } else {
                $pdo->prepare("INSERT INTO nguyen_lieu_thu_nghiem (ten_nl_thu_nghiem, nha_cung_cap, so_luong_ton, don_vi_tinh, quy_cach, ghi_chu) VALUES (?, 'Nội bộ AMIBOND', ?, ?, 'Bốc từ xưởng chính', 'Điều chuyển nghiên cứu từ kho thô')")
                    ->execute([$nl['ten_nl'], $so_luong, $nl['don_vi_tinh']]);
            }
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Chứng từ {$ma_chong_tu} hạch toán liên thông thành công vào ngày " . date('d/m/Y', strtotime($input_date))]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}

// Truy vấn danh sách nguyên liệu đồng thời lấy tồn kho BTP tương ứng thông qua ma_nl_goc
$sql_list = "
    SELECT nl.*, COALESCE(btp.so_luong_ton, 0) as ton_btp, dm.ma_hang as ma_btp_lien_ket
    FROM nguyen_lieu nl
    LEFT JOIN danh_muc_thanh_pham dm ON nl.ma_nl = dm.ma_nl_goc
    LEFT JOIN ton_kho_btp btp ON dm.ma_hang = btp.ma_btp
    ORDER BY nl.ma_nl ASC
";
$nguyen_lieu_list = $pdo->query($sql_list)->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Quản Lý Kho Nguyên Liệu</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .misa-card { border: none; border-radius: 12px; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; overflow: hidden; }
        .misa-header { background: #1e293b; color: white; padding: 15px 25px; }
        .misa-label { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 5px; display: block; }
        .input-misa { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; width: 100%; transition: 0.2s; font-size: 14px; }
        .input-misa:focus { border-color: #0284c7; outline: none; }
        .badge-sx { background-color: #e0f2fe; color: #0369a1; font-weight: 600; }
        .badge-lai { background-color: #fef3c7; color: #b45309; font-weight: 600; }
        .badge-tm { background-color: #f0fdf4; color: #166534; font-weight: 700; border: 1px solid #bbf7d0; }
        .search-container { background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.01); margin-bottom: 20px; border: 1px solid #e2e8f0; }
        .search-input { padding-left: 40px; border-radius: 8px; }
        .search-icon-wrapper { position: relative; }
        .search-icon-wrapper i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 16px; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h3 class="fw-bold mb-0 text-dark">📦 QUẢN LÝ KHO NGUYÊN LIỆU THÔ</h3>
                <small class="text-muted">Hệ thống hạch toán Master Data dựa trên trọng lượng danh mục</small>
            </div>
            <div class="d-flex gap-2">
                <a href="lich_su_nguyen_lieu.php" class="btn btn-outline-dark px-3 fw-bold rounded-3">
                    <i class="bi bi-clock-history me-1.5"></i> XEM LỊCH SỬ THẺ KHO
                </a>
                <button class="btn btn-primary px-4 fw-bold rounded-3" data-bs-toggle="modal" data-bs-target="#modalGiaoDich" onclick="resetGiaoDichModal()">
                    <i class="bi bi-arrow-left-right me-2"></i> NHẬP / XUẤT VẬT TƯ
                </button>
            </div>
        </div>

        <div class="search-container">
            <div class="row align-items-center">
                <div class="col-md-6 col-lg-4">
                    <label class="misa-label"><i class="bi bi-search me-1"></i> Tìm nhanh hóa chất</label>
                    <div class="search-icon-wrapper">
                        <i class="bi bi-search"></i>
                        <input type="text" id="tableSearch" onkeyup="filterTable()" class="form-control input-misa search-input" placeholder="Nhập mã hoặc tên nguyên liệu...">
                    </div>
                </div>
                <div class="col-md-6 col-lg-8 text-md-end mt-3 mt-md-0">
                    <span class="text-muted small fw-semibold">Bộ lọc khả dụng: <b id="visible_count" class="text-primary"><?= count($nguyen_lieu_list) ?></b> / <?= count($nguyen_lieu_list) ?> chủng loại</span>
                </div>
            </div>
        </div>

        <div class="misa-card">
            <div class="misa-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0 text-white fw-bold"><i class="bi bi-box-seam me-2"></i>Trạng thái cân đối định mức kho nguyên liệu đầu vào</h6>
                <span class="badge bg-white text-dark font-monospace fw-bold">ERP Enterprise V6.8.2</span>
            </div>
            <div class="p-0 table-responsive">
                <table class="table table-hover align-middle mb-0 text-center" id="nlTable">
                    <thead class="table-light text-secondary small text-uppercase">
                        <tr>
                            <th>Mã Vật Tư</th>
                            <th class="text-start" style="width:25%;">Tên Nguyên Liệu</th>
                            <th>ĐVT</th>
                            <th class="text-end">Tồn Kho Thô</th>
                            <th class="text-end">Tồn BTP Tương Ứng</th>
                            <th class="text-end">Định Mức Sàn (Min)</th>
                            <th class="text-end">Ngưỡng Trần (Max)</th>
                            <th>Trạng Thái Kho</th>
                            <th>Tác Vụ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($nguyen_lieu_list as $row): 
                            $stock = (float)$row['so_luong_ton'];
                            $ton_btp = (float)$row['ton_btp'];
                            $min = (float)$row['ton_kho_toi_thieu'];
                            $max = (float)$row['ton_kho_toi_da'];

                            if ($stock < $min) {
                                $status_badge = '<span class="badge bg-danger rounded-pill px-2">⚠️ Cạn kiệt (Dưới Min)</span>';
                                $stock_class = 'text-danger font-weight-bold';
                            } elseif ($max > 0 && $stock > $max) {
                                $status_badge = '<span class="badge bg-warning text-dark rounded-pill px-2">💥 Quá tải (Vượt Max)</span>';
                                $stock_class = 'text-warning';
                            } else {
                                $status_badge = '<span class="badge bg-success rounded-pill px-2">✅ An toàn</span>';
                                $stock_class = 'text-success';
                            }
                        ?>
                        <tr class="nl-row">
                            <td class="fw-bold text-dark font-monospace nl-code"><?= $row['ma_nl'] ?></td>
                            <td class="text-start fw-semibold nl-name">
                                <span class="d-block text-dark"><?= htmlspecialchars($row['ten_nl']) ?></span>
                                <?php 
                                    if($row['danh_muc_nl'] == 'SX_THUAN') echo '<span class="badge badge-sx text-xs">Phục Vụ Sản Xuất</span>';
                                    elseif($row['danh_muc_nl'] == 'SX_THUONG_MAI') echo '<span class="badge badge-lai text-xs">Sản Xuất + Thương Mại</span>';
                                    elseif($row['danh_muc_nl'] == 'THUONG_MAI_THUAN') echo '<span class="badge badge-tm text-xs"><i class="bi bi-cart-check me-1"></i>Hàng Thương Mại Thuần</span>';
                                ?>
                            </td>
                            <td><span class="badge bg-light text-dark border font-monospace"><?= $row['don_vi_tinh'] ?></span></td>
                            <td class="text-end fw-bold fs-5 <?= $stock_class ?>"><?= number_format($stock, 2) ?></td>
                            <td class="text-end fw-bold font-monospace text-primary">
                                <?php if ($row['danh_muc_nl'] == 'SX_THUONG_MAI'): ?>
                                    <?= number_format($ton_btp, 2) . ' kg' ?>
                                    <?php if (!empty($row['ma_btp_lien_ket']) && $row['ma_btp_lien_ket'] !== $row['ma_nl']): ?>
                                        <br><small class="text-muted fw-normal" style="font-size:10px;">[<?= $row['ma_btp_lien_ket'] ?>]</small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    ---
                                <?php endif; ?>
                            </td>
                            <td class="text-end font-monospace text-secondary"><?= number_format($min, 2) ?></td>
                            <td class="text-end font-monospace text-secondary"><?= $max > 0 ? number_format($max, 2) : '---' ?></td>
                            <td><?= $status_badge ?></td>
                            <td>
                                <div class="d-flex justify-content-center gap-2">
                                    <button class="btn btn-sm btn-outline-dark fw-bold px-2 rounded" onclick="openQuickAction('<?= $row['ma_nl'] ?>')">
                                        <i class="bi bi-pencil-square"></i> Phiếu kho
                                    </button>
                                    <button class="btn btn-sm btn-outline-primary fw-bold px-2 rounded" onclick="openLimitModal('<?= $row['ma_nl'] ?>', <?= $min ?>, <?= $max ?>)">
                                        <i class="bi bi-gear-fill"></i> Định mức
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <tr id="noResultsRow" class="d-none">
                            <td colspan="9" class="p-5 text-muted fw-semibold">
                                <i class="bi bi-search-heart fs-3 d-block mb-2 text-warning"></i>
                                Không tìm thấy bất kỳ mã hóa chất nào phù hợp với từ khóa!
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL LẬP PHIẾU KHO -->
    <div class="modal fade" id="modalGiaoDich" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content" style="border-radius: 12px; border:none;">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-arrow-left-right me-2 text-warning"></i>Lập Phiếu Biến Động Thẻ Kho Nguyên Liệu</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="formGiaoDich">
                    <input type="hidden" name="action_kho" value="1">
                    <div class="modal-body p-4">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="misa-label text-primary fw-bold"><i class="bi bi-calendar-event me-1"></i> Ngày hạch toán thực tế</label>
                                <input type="date" name="ngay_giao_dich" id="ngay_giao_dich" class="form-control input-misa fw-bold border-primary shadow-sm" value="<?= date('Y-m-d') ?>" required>
                            </div>
                            <div class="col-md-8">
                                <label class="misa-label">Hình thức nghiệp vụ thực tế</label>
                                <select name="loai_giao_dich" id="loai_giao_dich" class="form-select input-misa fw-bold text-primary" onchange="handleGiaoDichChange()">
                                    <optgroup label="--- NGHIỆP VỤ NHẬP KHO HÓA CHẤT ---">
                                        <option value="NHAP_MUA">📥 NHẬP KHO MUA MỚI TỪ HÃNG (NCC)</option>
                                        <option value="NHAP_HOAN_TRA_NCC">🔄 NHẬP HOÀN TRẢ KHÁCH HÀNG / NCC ĐỔI TRẢ</option>
                                    </optgroup>
                                    <optgroup label="--- NGHIỆP VỤ XUẤT KHO HÓA CHẤT ---">
                                        <option value="XUAT_SAN_XUAT">🏭 XUẤT PHÂN XƯỞNG NẤU KEO (BẮT BUỘC SỐ LÔ)</option>
                                        <option value="XUAT_CHUYEN_KHO_TP">📦 XUẤT ĐIỀU CHUYỂN SANG KHO BÁN THÀNH PHẨM BTP</option>
                                        <option value="XUAT_DOI_HANG">🔄 XUẤT KHO ĐỔI TRẢ MÃ HÀNG LỖI</option>
                                        <option value="XUAT_TRA_HANG_NCC">❌ XUẤT TRẢ LẠI HÀNG HOÀN VỐN CHO NCC</option>
                                        <option value="XUAT_CHO_XU_LY">☣️ XUẤT CÁCH LY CHỜ XỬ LÝ (HÀNG HẾT DATE)</option>
                                        <option value="XUAT_SD_NOI_BO">🏢 XUẤT SỬ DỤNG NỘI BỘ VĂN PHÒNG / XƯỞNG</option>
                                        <option value="XUAT_CHO_RD">🧪 XUẤT CẤP PHÁT PHÒNG THÍ NGHIỆM R&D LAB</option>
                                    </optgroup>
                                </select>
                            </div>
                            <div class="col-md-12">
                                <label class="misa-label">Chọn nguyên liệu tác động</label>
                                <select name="ma_nl" id="ma_nl" class="form-select input-misa fw-bold" onchange="checkNlNature(this.value)" required>
                                    <option value="">-- Chọn vật tư thô cần hạch toán --</option>
                                    <?php foreach($nguyen_lieu_list as $row): ?>
                                        <option value="<?= $row['ma_nl'] ?>"><?= $row['ma_nl'] ?> - <?= htmlspecialchars($row['ten_nl']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-12 d-none" id="block_ma_lo_sx">
                                <label class="misa-label text-danger fw-bold"><i class="bi bi-qr-code-scan me-1"></i> Số lô sản xuất thô (Batch Number) (*)</label>
                                <input type="text" name="ma_lo_sx" id="ma_lo_sx" class="form-control input-misa border-danger fw-bold text-danger font-monospace" placeholder="Gõ số lô mẻ nấu keo tại xưởng...">
                            </div>

                            <div id="alert_nature" class="col-12 d-none">
                                <div class="alert alert-warning border-warning mb-0 d-flex align-items-center rounded-3">
                                    <i class="bi bi-exclamation-triangle-fill fs-4 me-3 text-warning"></i>
                                    <div class="small" id="alert_nature_text"></div>
                                </div>
                            </div>

                            <div class="col-md-4" id="block_so_luong">
                                <label class="misa-label" id="label_so_luong">Số lượng biến động (kg)</label>
                                <input type="number" step="0.01" name="so_luong" id="input_so_luong" class="input-misa fw-bold fs-5 text-center text-success" value="100" min="0.01" required>
                            </div>
                            <div class="col-md-8" id="block_ghi_chu">
                                <label class="misa-label">Diễn giải chứng từ / Nội dung vết</label>
                                <input type="text" name="ghi_chu" class="input-misa" placeholder="Nhập lý do chi tiết để ghi nhận thẻ kho lưu vết...">
                            </div>

                            <div id="thuong_mai_block" class="col-12 p-3 rounded-3 d-none border mt-3" style="background: #f0fdf4; border-color: #bbf7d0 !important;">
                                <h6 class="fw-bold text-success mb-3" id="title_dong_bo"><i class="bi bi-box-arrow-up-right me-2"></i>ĐỒNG BỘ THÔNG TIN SANG PHÂN HỆ BÁN THÀNH PHẨM (BTP)</h6>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="misa-label text-success">Mã bán thành phẩm đối ứng</label>
                                        <input type="text" name="ma_tp" id="ma_tp" class="input-misa fw-bold border-success font-monospace" placeholder="Ví dụ: BTP-KEO-A">
                                    </div>
                                    <div class="col-md-8">
                                        <label class="misa-label text-success">Tên nhãn hiệu bán thành phẩm</label>
                                        <input type="text" name="ten_tp" id="ten_tp" class="input-misa fw-bold border-success" placeholder="Ví dụ: Keo Amibond Dạng Lỏng">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light p-2 px-4">
                        <button type="button" class="btn btn-secondary btn-sm px-3 rounded-pill" data-bs-dismiss="modal">Hủy</button>
                        <button type="button" onclick="executeKhoAction()" class="btn btn-success btn-sm px-4 rounded-pill fw-bold shadow">Ghi sổ chứng từ thẻ kho</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL ĐỊNH MỨC -->
    <div class="modal fade" id="modalLimitConfig" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius: 12px; border:none;">
                <div class="modal-header bg-light">
                    <h6 class="modal-title fw-bold text-dark"><i class="bi bi-gear-fill me-2 text-primary"></i>Cấu Hình Ngưỡng Lưu Trữ Vật Tư An Toàn</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="formLimitConfig">
                    <input type="hidden" name="action_update_limit" value="1">
                    <input type="hidden" name="limit_ma_nl" id="limit_ma_nl">
                    <div class="modal-body p-4">
                        <div class="mb-3">
                            <label class="misa-label">Mã nguyên liệu cấu hình</label>
                            <input type="text" id="display_ma_nl" class="form-control input-misa fw-bold text-secondary" readonly style="background:#f1f5f9;">
                        </div>
                        <div class="row g-3">
                            <div class="col-6">
                                <label class="misa-label text-danger">Tồn tối thiểu (Min)</label>
                                <input type="number" step="0.01" name="ton_kho_toi_thieu" id="limit_min" class="input-misa text-center fw-bold text-danger" required>
                            </div>
                            <div class="col-6">
                                <label class="misa-label text-warning">Tồn tối đa (Max)</label>
                                <input type="number" step="0.01" name="ton_kho_toi_da" id="limit_max" class="input-misa text-center fw-bold text-warning" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light p-2 px-4">
                        <button type="button" class="btn btn-secondary btn-sm px-3 rounded-pill" data-bs-dismiss="modal">Đóng</button>
                        <button type="button" onclick="executeUpdateLimit()" class="btn btn-primary btn-sm px-4 rounded-pill fw-bold">Áp dụng định mức</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        function filterTable() {
            const input = document.getElementById('tableSearch');
            const filter = input.value.toLowerCase().trim();
            const rows = document.getElementsByClassName('nl-row');
            const noResults = document.getElementById('noResultsRow');
            let visibleCount = 0;

            for (let i = 0; i < rows.length; i++) {
                const codeText = rows[i].getElementsByClassName('nl-code')[0].textContent.toLowerCase();
                const nameText = rows[i].getElementsByClassName('nl-name')[0].textContent.toLowerCase();
                if (codeText.includes(filter) || nameText.includes(filter)) {
                    rows[i].classList.remove('d-none');
                    visibleCount++;
                } else {
                    rows[i].classList.add('d-none');
                }
            }
            document.getElementById('visible_count').innerText = visibleCount;
            if (visibleCount === 0) noResults.classList.remove('d-none');
            else noResults.classList.add('d-none');
        }

        let currentNlNature = '';
        let currentNlStock = 0;
        let selectedNlCode = '';
        let selectedNlName = '';

        function resetGiaoDichModal() {
            document.getElementById('formGiaoDich').reset();
            document.getElementById('ma_nl').value = "";
            document.getElementById('ngay_giao_dich').value = new Date().toISOString().split('T')[0];
            currentNlNature = '';
            currentNlStock = 0;
            selectedNlCode = '';
            selectedNlName = '';
            document.getElementById('alert_nature').classList.add('d-none');
            document.getElementById('block_ma_lo_sx').classList.add('d-none');
            document.getElementById('thuong_mai_block').classList.add('d-none');
            document.getElementById('block_so_luong').classList.remove('d-none');
            document.getElementById('input_so_luong').required = true;
        }

        function checkNlNature(ma_nl) {
            if(!ma_nl) {
                resetGiaoDichModal();
                return;
            }
            fetch('<?= $current_page ?>?get_nl_detail=' + encodeURIComponent(ma_nl))
            .then(r => r.json())
            .then(data => {
                currentNlNature = data.danh_muc_nl;
                currentNlStock = parseFloat(data.so_luong_ton) || 0;
                selectedNlCode = data.ma_nl;
                selectedNlName = data.ten_nl;
                
                const alertBox = document.getElementById('alert_nature');
                const alertText = document.getElementById('alert_nature_text');
                
                if(currentNlNature === 'THUONG_MAI_THUAN') {
                    alertBox.classList.remove('d-none');
                    alertText.innerHTML = `<strong>Hàng Thương Mại Thuần:</strong> Nghiệp vụ chuyển kho sẽ tự động bốc 100% tồn kho thô (<strong>${currentNlStock} kg</strong>) sang bảng bán thành phẩm <strong>ton_kho_btp</strong> và giải phóng mã khỏi kho thô.`;
                } else if(currentNlNature === 'SX_THUONG_MAI') {
                    alertBox.classList.remove('d-none');
                    alertText.innerHTML = `<strong>Hàng Kép (Sản Xuất + Thương Mại):</strong> Thực hiện liên kết thông tin phẳng. Mọi nghiệp vụ Nhập/Xuất ở đây sẽ tự động đồng bộ 2 chiều sang bảng <strong>ton_kho_btp</strong>.`;
                } else {
                    alertBox.classList.add('d-none');
                }

                document.getElementById('ma_tp').value = data.ma_btp_lien_ket || selectedNlCode;
                document.getElementById('ten_tp').value = selectedNlName;

                toggleThuongMaiFields();
            });
        }

        function handleGiaoDichChange() {
            const actionType = document.getElementById('loai_giao_dich').value;
            const blockLo = document.getElementById('block_ma_lo_sx');
            const txtLo = document.getElementById('ma_lo_sx');

            if(actionType === 'XUAT_SAN_XUAT') {
                blockLo.classList.remove('d-none');
                txtLo.required = true;
            } else {
                blockLo.classList.add('d-none');
                txtLo.required = false;
                txtLo.value = '';
            }
            toggleThuongMaiFields();
        }

        function toggleThuongMaiFields() {
            const actionType = document.getElementById('loai_giao_dich').value;
            const block = document.getElementById('thuong_mai_block');
            const maTp = document.getElementById('ma_tp');
            const tenTp = document.getElementById('ten_tp');
            
            const blockQty = document.getElementById('block_so_luong');
            const inputQty = document.getElementById('input_so_luong');
            const titleDongBo = document.getElementById('title_dong_bo');

            const validActions = ['XUAT_CHUYEN_KHO_TP', 'XUAT_SAN_XUAT'];
            const validNatures = ['THUONG_MAI_THUAN', 'SX_THUONG_MAI'];

            if(validActions.includes(actionType) && validNatures.includes(currentNlNature)) {
                block.classList.remove('d-none');
                
                maTp.disabled = false;
                tenTp.disabled = false;

                if (actionType === 'XUAT_CHUYEN_KHO_TP' && currentNlNature === 'THUONG_MAI_THUAN') {
                    titleDongBo.innerHTML = `<i class="bi bi-calculator me-2"></i>DỊCH CHUYỂN DỨT ĐIỂM SANG KHO BÁN THÀNH PHẨM BTP`;
                    blockQty.classList.add('d-none');
                    inputQty.value = currentNlStock; 
                    inputQty.required = false;
                    maTp.required = true;
                    tenTp.required = true;
                } else if (currentNlNature === 'SX_THUONG_MAI') {
                    titleDongBo.innerHTML = `<i class="bi bi-shield-check me-2"></i>KÍCH HOẠT HẠCH TOÁN PHẲNG SANG KHO BÁN THÀNH PHẨM (BTP) MÃ ĐỘC LẬP`;
                    blockQty.classList.add('d-none'); 
                    inputQty.value = currentNlStock;
                    inputQty.required = false;
                    maTp.required = false;
                    tenTp.required = false;
                } else {
                    titleDongBo.innerHTML = `<i class="bi bi-box-arrow-up-right me-2"></i>ĐỒNG BỘ THÔNG TIN SANG KHO THÀNH PHẨM CHI TIẾT`;
                    blockQty.classList.remove('d-none');
                    inputQty.required = true;
                    maTp.required = true;
                    tenTp.required = true;
                }
            } else {
                block.classList.add('d-none');
                blockQty.classList.remove('d-none');
                inputQty.required = true;
                
                maTp.disabled = true;
                tenTp.disabled = true;
            }
        }

        function openQuickAction(ma_nl) {
            resetGiaoDichModal();
            document.getElementById('ma_nl').value = ma_nl;
            checkNlNature(ma_nl);
            handleGiaoDichChange();
            const modalEl = new bootstrap.Modal(document.getElementById('modalGiaoDich'));
            modalEl.show();
        }

        function openLimitModal(ma_nl, min, max) {
            document.getElementById('limit_ma_nl').value = ma_nl;
            document.getElementById('display_ma_nl').value = ma_nl;
            document.getElementById('limit_min').value = min;
            document.getElementById('limit_max').value = max;
            const modalEl = new bootstrap.Modal(document.getElementById('modalLimitConfig'));
            modalEl.show();
        }

        function executeKhoAction() {
            const form = document.getElementById('formGiaoDich');
            if(!form.checkValidity()) { form.reportValidity(); return; }

            let confirmText = "Số liệu hệ thống kho thô và phân hệ bán thành phẩm liên thông sẽ cập nhật đối ứng ngay lập tức!";
            if (document.getElementById('loai_giao_dich').value === 'XUAT_CHUYEN_KHO_TP') {
                if (currentNlNature === 'THUONG_MAI_THUAN') {
                    confirmText = `Xác nhận chuyển dứt điểm TOÀN BỘ ${currentNlStock} kg sang kho Bán thành phẩm BTP?`;
                } else if (currentNlNature === 'SX_THUONG_MAI') {
                    confirmText = `Xác nhận kích hoạt hạch toán liên thông phẳng: Số kg kho thô đồng bộ sang ton_kho_btp và sẽ tự động trừ lùi khi rót thành phẩm!`;
                }
            }

            Swal.fire({
                title: 'Xác nhận thực thi chứng từ?',
                text: confirmText,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#0284c7',
                confirmButtonText: 'Xác nhận ghi sổ'
            }).then((result) => {
                if(result.isConfirmed) {
                    const dataPayload = new FormData(form);

                    fetch('<?= $current_page ?>', { method: 'POST', body: dataPayload })
                    .then(r => r.json())
                    .then(data => {
                        if(data.status === 'success') {
                            Swal.fire('Thành công', data.msg, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Lỗi vận hành', data.msg, 'error');
                        }
                    }).catch(() => Swal.fire('Lỗi kết nối', 'Không thể kết nối tới máy chủ hạch toán!', 'error'));
                }
            });
        }

        function executeUpdateLimit() {
            const form = document.getElementById('formLimitConfig');
            if(!form.checkValidity()) { form.reportValidity(); return; }

            fetch('<?= $current_page ?>', { method: 'POST', body: new FormData(form) })
            .then(r => r.json())
            .then(data => {
                if(data.status === 'success') {
                    Swal.fire('Đã áp dụng', data.msg, 'success').then(() => location.reload());
                } else {
                    Swal.fire('Lỗi cấu hình', data.msg, 'error');
                }
            });
        }
    </script>
</body>
</html>