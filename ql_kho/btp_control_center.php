<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Phân hệ: Trung Tâm Điều Phối Bán Thành Phẩm (Bồn Lỏng) - V9.7.0 (ERP Enterprise Flat Structure)
 * Cập nhật trọng tâm: Bổ sung chọn loại và định mức bao bì PE phụ (1 hoặc 2 lớp) khi Rót BTP sang TP, 
 * tự động kiểm tra tồn kho bao PE phụ và khấu trừ song song kho vật tư.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$current_page = basename(__FILE__);

// --- 1. AJAX: TẢI CHI TIẾT TỒN BỒN VÀ DANH MỤC VẬT TƯ BAO BÌ PHỤ (BAO PE) ---
if (isset($_GET['get_btp_detail'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    $ma_btp = trim($_GET['get_btp_detail']);
    
    // Lấy tồn kho bồn lỏng
    $stmt_ton = $pdo->prepare("SELECT so_luong_ton FROM ton_kho_btp WHERE ma_btp = ?");
    $stmt_ton->execute([$ma_btp]);
    $ton = $stmt_ton->fetchColumn() ?: 0;

    // Lấy quy cách thành phẩm con
    $stmt_con = $pdo->prepare("
        SELECT d.ma_hang, d.ten_hang, d.don_vi_tinh, d.trong_luong, d.ma_bb, d.ma_nl_goc,
               COALESCE(v.so_luong_ton, 0) as ton_vo_rong
        FROM danh_muc_thanh_pham d
        LEFT JOIN kho_bao_bi_vattu v ON d.ma_bb = v.ma_bb
        WHERE d.ma_hang = ? OR d.ma_hang LIKE CONCAT(?, '-%') OR d.parent_id = (SELECT id FROM danh_muc_thanh_pham WHERE ma_hang = ? LIMIT 1)
    ");
    $stmt_con->execute([$ma_btp, $ma_btp, $ma_btp]);
    $quy_cach_con = $stmt_con->fetchAll(PDO::FETCH_ASSOC);

    // [BỔ SUNG]: Lấy danh sách vật tư bao bì phụ / bao PE từ kho vật tư (lọc các mã có chữ PE hoặc BAO hoặc từ kho bao bì)
    $stmt_pe = $pdo->query("SELECT ma_bb, ten_bb, don_vi_tinh, so_luong_ton FROM kho_bao_bi_vattu WHERE ma_bb LIKE '%PE%' OR ten_bb LIKE '%PE%' OR ten_bb LIKE '%bao%' ORDER BY ten_bb ASC");
    $danh_sach_bao_pe = $stmt_pe->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'ton_kho_kg' => $ton, 
        'quy_cach' => $quy_cach_con,
        'bao_pe_list' => $danh_sach_bao_pe
    ]);
    exit;
}

// --- 2. XỬ LÝ LƯU CHỨNG TỪ BIẾN ĐỘNG / CHIẾT RÓT / HẠ BÃI LỖI (POST) ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action_btp'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->beginTransaction();

        $loai_gd = $_POST['loai_gd'] ?? ''; 
        $ma_btp  = trim($_POST['ma_btp'] ?? '');
        $ma_phieu = "BTP-" . date('ymdHis');
        $nguoi_thuc_hien = $_SESSION['fullname'] ?? $_SESSION['user_fullname'] ?? 'Thủ kho BTP AMIBOND';

        if (empty($ma_btp) || empty($loai_gd)) {
            throw new Exception("Thông tin chứng từ bồn lỏng không đầy đủ!");
        }

        if ($loai_gd === 'NHAP_SX') {
            $so_luong_kg = (float)$_POST['so_luong_kg'];
            $ma_lo       = trim($_POST['ma_lo_nhap'] ?? '');
            $ghi_chu     = trim($_POST['ghi_chu'] ?? 'Nhập kho từ mẻ nấu sản xuất');

            if ($so_luong_kg <= 0) throw new Exception("Số lượng khối lượng nhập vào phải lớn hơn 0!");

            $stmt = $pdo->prepare("INSERT INTO ton_kho_btp (ma_btp, so_luong_ton) VALUES (?, ?) ON DUPLICATE KEY UPDATE so_luong_ton = so_luong_ton + ?");
            $stmt->execute([$ma_btp, $so_luong_kg, $so_luong_kg]);

            $pdo->prepare("INSERT INTO nhat_ky_btp (ma_phieu, ma_btp, ma_lo, loai_gd, so_luong, ghi_chu) VALUES (?, ?, ?, 'NHAP_SX', ?, ?)")
                ->execute([$ma_phieu, $ma_btp, $ma_lo, $so_luong_kg, $ghi_chu]);

        } elseif ($loai_gd === 'XUAT_SX') {
            $so_luong_kg = (float)$_POST['so_luong_kg'];
            $ma_lo       = trim($_POST['ma_lo_xuat'] ?? '');
            $ghi_chu     = trim($_POST['ghi_chu'] ?? 'Xuất tái sử dụng cho mẻ nấu khác');

            if ($so_luong_kg <= 0) throw new Exception("Số lượng khối lượng xuất ra phải lớn hơn 0!");

            $stmt_check = $pdo->prepare("SELECT so_luong_ton FROM ton_kho_btp WHERE ma_btp = ? FOR UPDATE");
            $stmt_check->execute([$ma_btp]);
            $ton_hien_tai = $stmt_check->fetchColumn() ?: 0;
            if ($ton_hien_tai < $so_luong_kg) throw new Exception("Khối lượng bồn lỏng không đủ để xuất! (Hiện còn: " . number_format($ton_hien_tai, 2) . " kg)");

            $pdo->prepare("UPDATE ton_kho_btp SET so_luong_ton = so_luong_ton - ? WHERE ma_btp = ?")->execute([$so_luong_kg, $ma_btp]);

            $pdo->prepare("INSERT INTO nhat_ky_btp (ma_phieu, ma_btp, ma_lo, loai_gd, so_luong, ghi_chu) VALUES (?, ?, ?, 'XUAT_SX', ?, ?)")
                ->execute([$ma_phieu, $ma_btp, $ma_lo, $so_luong_kg, $ghi_chu]);

        } elseif ($loai_gd === 'HA_BAI_LOI_BTP') {
            $so_luong_kg = (float)$_POST['so_luong_kg_loi'];
            $ma_lo_loi   = trim($_POST['ma_lo_loi'] ?? '');
            $loai_loi    = trim($_POST['loai_loi'] ?? 'Lỗi chỉ số vật lý (QC Failed)');
            $ghi_chu     = trim($_POST['ghi_chu_loi'] ?? 'Trích xuất chất lỏng hỏng từ bồn chứa');

            if ($so_luong_kg <= 0) throw new Exception("Khối lượng chất lỏng hạ bãi lỗi phải lớn hơn 0!");
            if (empty($ma_lo_loi)) throw new Exception("Bắt buộc phải nhập Số Lô quản trị của mẻ lỏng bị lỗi!");

            $stmt_check = $pdo->prepare("SELECT so_luong_ton FROM ton_kho_btp WHERE ma_btp = ? FOR UPDATE");
            $stmt_check->execute([$ma_btp]);
            $ton_hien_tai = $stmt_check->fetchColumn() ?: 0;
            if ($ton_hien_tai < $so_luong_kg) throw new Exception("Khối lượng bồn lỏng không đủ để hạ bãi! Hiện còn: " . number_format($ton_hien_tai, 2) . " kg");

            // 1. Trừ bồn lỏng BTP
            $pdo->prepare("UPDATE ton_kho_btp SET so_luong_ton = so_luong_ton - ? WHERE ma_btp = ?")->execute([$so_luong_kg, $ma_btp]);

            // 2. Ghi log nhat_ky_btp
            $pdo->prepare("INSERT INTO nhat_ky_btp (ma_phieu, ma_btp, ma_lo, loai_gd, so_luong, ghi_chu) VALUES (?, ?, ?, 'XUAT_CÁCH_LY', ?, ?)")
                ->execute([$ma_phieu, $ma_btp, $ma_lo_loi, $so_luong_kg, "Hạ bãi cách ly sang kho lỗi: " . $ghi_chu]);

            // 3. Chèn kho_can_xu_ly
            $pdo->query("SET FOREIGN_KEY_CHECKS = 0");
            $sql_insert_loi = "INSERT INTO kho_can_xu_ly (ma_sp, ma_lo, so_kien, don_vi_tinh, loai_loi, nguon_goc, ghi_chu) 
                               VALUES (?, ?, ?, ?, ?, ?, ?)";
            $pdo->prepare($sql_insert_loi)->execute([$ma_btp, $ma_lo_loi, $so_luong_kg, 'kg', $loai_loi, "Trích xuất trực tiếp từ bồn chứa BTP", $ghi_chu]);
            $pdo->query("SET FOREIGN_KEY_CHECKS = 1");

            // 4. Trừ kho Nguyên liệu thô đối ứng
            $target_ma_nl = null;
            $stmt_goc = $pdo->prepare("SELECT ma_nl_goc FROM danh_muc_thanh_pham WHERE ma_hang = ? AND ma_nl_goc IS NOT NULL AND ma_nl_goc != '' LIMIT 1");
            $stmt_goc->execute([$ma_btp]);
            $target_ma_nl = $stmt_goc->fetchColumn();

            if (!$target_ma_nl) {
                $stmt_check_nl = $pdo->prepare("SELECT ma_nl FROM nguyen_lieu WHERE ma_nl = ? FOR UPDATE");
                $stmt_check_nl->execute([$ma_btp]);
                $target_ma_nl = $stmt_check_nl->fetchColumn();
            }

            if ($target_ma_nl) {
                $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = GREATEST(0, so_luong_ton - ?) WHERE ma_nl = ?")
                    ->execute([$so_luong_kg, $target_ma_nl]);
                
                $sql_ins_nk_nl = "INSERT INTO nhat_ky_nguyen_lieu (ma_nl, ma_giao_dich, ngay_giao_dich, loai_giao_dich, ma_lo_sx, so_luong, nguoi_thuc_hien, ghi_chu) 
                                  VALUES (?, ?, NOW(), 'XUAT_HA_BAI_LOI', ?, ?, ?, ?)";
                $pdo->prepare($sql_ins_nk_nl)->execute([
                    $target_ma_nl,
                    "PXV-LOI-" . date('ymdHis'),
                    $ma_lo_loi,
                    $so_luong_kg,
                    $nguoi_thuc_hien,
                    "Liên thông: Tự động trừ kho thô do trích xuất hạ bãi BTP lỗi ({$so_luong_kg} kg)."
                ]);
            }

        } elseif ($loai_gd === 'DONG_GOI') {
            $ma_tp_con     = trim($_POST['ma_tp_con'] ?? ''); 
            $so_luong_dong = (float)($_POST['so_luong_dong'] ?? 0); 
            $ma_lo_tp      = trim($_POST['ma_lo_tp'] ?? ''); 

            // [BỔ SUNG NHẬN DỮ LIỆU BAO PE PHỤ]:
            $ma_bao_pe     = trim($_POST['ma_bao_pe'] ?? '');
            $so_lop_pe     = intval($_POST['so_lop_pe'] ?? 0);

            if (empty($ma_lo_tp)) throw new Exception("Bắt buộc phải nhập Số Lô đóng gói để truy vết sản phẩm!");
            if (empty($ma_tp_con)) throw new Exception("Vui lòng chọn một quy cách thành phẩm con!");
            if ($so_luong_dong <= 0) throw new Exception("Số lượng đóng gói chiết rót phải lớn hơn 0!");

            $stmt_tp = $pdo->prepare("SELECT ten_hang, don_vi_tinh, trong_luong, ma_bb, ma_nl_goc FROM danh_muc_thanh_pham WHERE ma_hang = ?");
            $stmt_tp->execute([$ma_tp_con]);
            $tp_info = $stmt_tp->fetch();
            if (!$tp_info) throw new Exception("Không tìm thấy cấu hình quy cách sản phẩm phẳng đã chọn!");

            $kg_can_thiet = round($so_luong_dong * (float)$tp_info['trong_luong'], 2);
            $ma_vohop = $tp_info['ma_bb'];

            // 1. Kiểm tra và trừ tồn kho BTP
            $stmt_check = $pdo->prepare("SELECT so_luong_ton FROM ton_kho_btp WHERE ma_btp = ? FOR UPDATE");
            $stmt_check->execute([$ma_btp]);
            $ton_hien_tai = $stmt_check->fetchColumn() ?: 0;
            if ($ton_hien_tai < $kg_can_thiet) throw new Exception("Khối lượng chất lỏng trong bồn không đủ! Cần: " . number_format($kg_can_thiet, 2) . " kg, Hiện có: " . number_format($ton_hien_tai, 2) . " kg");

            $pdo->prepare("UPDATE ton_kho_btp SET so_luong_ton = so_luong_ton - ? WHERE ma_btp = ?")->execute([$kg_can_thiet, $ma_btp]);

            // 2. Trừ vỏ bao bì chính (thùng/can/phuy)
            if (!empty($ma_vohop)) {
                $stmt_bb = $pdo->prepare("SELECT so_luong_ton FROM kho_bao_bi_vattu WHERE ma_bb = ? FOR UPDATE");
                $stmt_bb->execute([$ma_vohop]);
                $ton_vo = $stmt_bb->fetchColumn() ?: 0;
                if ($ton_vo < $so_luong_dong) throw new Exception("Kho vật tư không đủ vỏ bao bì rỗng [$ma_vohop]! Hiện còn: $ton_vo cái");
                
                $pdo->prepare("UPDATE kho_bao_bi_vattu SET so_luong_ton = so_luong_ton - ? WHERE ma_bb = ?")->execute([$so_luong_dong, $ma_vohop]);
                $pdo->prepare("INSERT INTO nhat_ky_bao_bi_vattu (ma_phieu, ma_bb, loai_giao_dich, so_luong, ma_tham_chieu, ghi_chu) VALUES (?, ?, 'XUAT_SAN_XUAT', ?, ?, ?)")
                    ->execute([$ma_phieu, $ma_vohop, $so_luong_dong, $ma_lo_tp, "Xuất đóng gói chính mã hàng $ma_tp_con"]);
            }

            // 3. [BỔ SUNG XỬ LÝ & TRỪ KHO BAO PE PHỤ]: Nếu khách chọn đóng 1 hoặc 2 lớp bao nilong bên trong
            $tong_so_luong_pe = 0;
            if (!empty($ma_bao_pe) && $so_lop_pe > 0) {
                $tong_so_luong_pe = $so_luong_dong * $so_lop_pe;

                $stmt_pe_check = $pdo->prepare("SELECT so_luong_ton FROM kho_bao_bi_vattu WHERE ma_bb = ? FOR UPDATE");
                $stmt_pe_check->execute([$ma_bao_pe]);
                $ton_pe = $stmt_pe_check->fetchColumn() ?: 0;

                if ($ton_pe < $tong_so_luong_pe) {
                    throw new Exception("Kho vật tư không đủ bao PE phụ [$ma_bao_pe]! Cần: $tong_so_luong_pe cái ($so_luong_dong can x $so_lop_pe lớp), Hiện tồn: $ton_pe cái");
                }

                $pdo->prepare("UPDATE kho_bao_bi_vattu SET so_luong_ton = so_luong_ton - ? WHERE ma_bb = ?")->execute([$tong_so_luong_pe, $ma_bao_pe]);
                $pdo->prepare("INSERT INTO nhat_ky_bao_bi_vattu (ma_phieu, ma_bb, loai_giao_dich, so_luong, ma_tham_chieu, ghi_chu) VALUES (?, ?, 'XUAT_SAN_XUAT', ?, ?, ?)")
                    ->execute([$ma_phieu, $ma_bao_pe, $tong_so_luong_pe, $ma_lo_tp, "Xuất bao PE phụ ($so_lop_pe lớp/can) cho lô TP $ma_lo_tp"]);
            }

            // 4. Tăng kho Thành phẩm
            $pdo->prepare("INSERT INTO ton_kho_hien_tai (ma_hang, so_luong_ton, gia_tri_ton) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE so_luong_ton = so_luong_ton + ?")
                ->execute([$ma_tp_con, $so_luong_dong, $so_luong_dong]);

            $stmt_ct = $pdo->prepare("SELECT id FROM kho_thanh_pham_chi_tiet WHERE ma_sp = ? AND ma_lo = ?");
            $stmt_ct->execute([$ma_tp_con, $ma_lo_tp]);
            $has_ct = $stmt_ct->fetch();

            if ($has_ct) {
                $pdo->prepare("UPDATE kho_thanh_pham_chi_tiet SET so_kien = so_kien + ?, ngay_cap_nhat = NOW() WHERE id = ?")
                    ->execute([$so_luong_dong, $has_ct['id']]);
            } else {
                $pdo->prepare("INSERT INTO kho_thanh_pham_chi_tiet (ma_sp, ma_lo, quy_cach, so_kien, ngay_cap_nhat) VALUES (?, ?, ?, ?, NOW())")
                    ->execute([$ma_tp_con, $ma_lo_tp, $tp_info['don_vi_tinh'], $so_luong_dong]);
            }

            // 5. Ghi nhật ký BTP & Thành phẩm (Ghi chú rõ số lớp bao PE phụ để thủ kho kiểm tra khi giao hàng)
            $ghi_chu_dong_goi = "Đóng gói sang thành phẩm quy cách $ma_tp_con";
            if (!empty($ma_bao_pe) && $so_lop_pe > 0) {
                $ghi_chu_dong_goi .= " (Kèm phụ gia đóng gói: $so_lop_pe lớp bao PE phụ [$ma_bao_pe])";
            }

            $pdo->prepare("INSERT INTO nhat_ky_btp (ma_phieu, ma_btp, ma_lo, loai_gd, so_luong, ghi_chu) VALUES (?, ?, ?, 'DONG_GOI', ?, ?)")
                ->execute([$ma_phieu, $ma_btp, $ma_lo_tp, $kg_can_thiet, $ghi_chu_dong_goi]);

            $pdo->prepare("INSERT INTO nhat_ky_thanh_pham (ma_phieu, ma_sp, ma_lo, loai_giao_dich, so_luong, ghi_chu) VALUES (?, ?, ?, 'NHAP_CHIET_ROT', ?, ?)")
                ->execute([$ma_phieu, $ma_tp_con, $ma_lo_tp, $so_luong_dong, $ghi_chu_dong_goi]);

            // 6. Trừ tồn kho Nguyên liệu thô đối ứng
            $target_ma_nl = null;
            if (!empty($tp_info['ma_nl_goc'])) {
                $target_ma_nl = $tp_info['ma_nl_goc'];
            } else {
                $stmt_goc = $pdo->prepare("SELECT ma_nl_goc FROM danh_muc_thanh_pham WHERE ma_hang = ? AND ma_nl_goc IS NOT NULL AND ma_nl_goc != '' LIMIT 1");
                $stmt_goc->execute([$ma_btp]);
                $target_ma_nl = $stmt_goc->fetchColumn();
            }

            if (!$target_ma_nl) {
                $stmt_direct = $pdo->prepare("SELECT ma_nl FROM nguyen_lieu WHERE ma_nl = ? FOR UPDATE");
                $stmt_direct->execute([$ma_btp]);
                $target_ma_nl = $stmt_direct->fetchColumn();
            }

            if (!$target_ma_nl) {
                $stmt_indirect = $pdo->prepare("
                    SELECT nl.ma_nl 
                    FROM nguyen_lieu nl
                    JOIN danh_muc_thanh_pham dm ON (dm.ma_hang = nl.ma_nl OR nl.ma_nl LIKE CONCAT(dm.ma_hang, '%'))
                    WHERE dm.ma_hang = ? OR dm.parent_id = (SELECT id FROM danh_muc_thanh_pham WHERE ma_hang = ? LIMIT 1)
                    LIMIT 1
                    FOR UPDATE
                ");
                $stmt_indirect->execute([$ma_btp, $ma_btp]);
                $target_ma_nl = $stmt_indirect->fetchColumn();
            }

            if ($target_ma_nl) {
                $pdo->prepare("UPDATE nguyen_lieu SET so_luong_ton = GREATEST(0, so_luong_ton - ?) WHERE ma_nl = ?")
                    ->execute([$kg_can_thiet, $target_ma_nl]);

                $ma_phieu_nl = "PXV-CHIETROT-" . date('ymdHis');
                $ghi_chu_nl = "Đồng bộ tự động: Trừ kho thô do chiết rót BTP [{$ma_btp}] sang thành phẩm [{$ma_tp_con}] ({$kg_can_thiet} kg).";

                $sql_ins_nk_nl = "INSERT INTO nhat_ky_nguyen_lieu (ma_nl, ma_giao_dich, ngay_giao_dich, loai_giao_dich, ma_lo_sx, so_luong, nguoi_thuc_hien, ghi_chu) 
                                  VALUES (?, ?, NOW(), 'XUAT_CHIET_ROT_TP', ?, ?, ?, ?)";
                $pdo->prepare($sql_ins_nk_nl)->execute([
                    $target_ma_nl,
                    $ma_phieu_nl,
                    $ma_lo_tp,
                    $kg_can_thiet,
                    $nguoi_thuc_hien,
                    $ghi_chu_nl
                ]);
            }
        }

        $pdo->commit();
        echo json_encode(['status' => 'success', 'msg' => "Thực hiện lệnh hạch toán điều phối bồn và đồng bộ kho nguyên liệu, bao bì thành công!"]);
        exit;
    } catch (Exception $e) {
        $pdo->query("SET FOREIGN_KEY_CHECKS = 1");
        if ($pdo->inTransaction()) $pdo->rollBack();
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
        exit;
    }
}

// Truy vấn danh sách bồn
$sql_get_tanks = "
    SELECT b.ma_btp as ma_hang, 
           COALESCE(s.ten_sp, m.ten_hang, 'Keo lỏng bán thành phẩm chưa đặt tên') as ten_hang, 
           COALESCE(b.so_luong_ton, 0) as so_luong_ton,
           COALESCE(m.dinh_muc_ton_kho, 0.00) as dinh_muc_ton_kho,
           COALESCE(m.ton_kho_toi_da, 0.00) as ton_kho_toi_da
    FROM ton_kho_btp b
    LEFT JOIN danh_muc_san_pham_moi s ON b.ma_btp = s.ma_sp
    LEFT JOIN danh_muc_thanh_pham m ON b.ma_btp = m.ma_hang
    ORDER BY b.ma_btp ASC
";
$btp_list = $pdo->query($sql_get_tanks)->fetchAll();

$total_tanks = count($btp_list);
$empty_tanks = 0;
$under_limit_tanks = 0;
$over_max_tanks = 0; 

foreach($btp_list as $t) { 
    $stock = (float)$t['so_luong_ton'];
    $min_limit = (float)$t['dinh_muc_ton_kho'];
    $max_limit = (float)$t['ton_kho_toi_da'];
    
    if($stock <= 0) {
        $empty_tanks++;
    } elseif($stock < $min_limit) {
        $under_limit_tanks++;
    } elseif($max_limit > 0 && $stock > $max_limit) {
        $over_max_tanks++;
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Trung Tâm Điều Hành BTP</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --misa-blue: #0284c7; --misa-teal: #0d9488; --misa-bg: #f1f5f9; --misa-border: #e2e8f0; }
        body { background: var(--misa-bg); font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .misa-card { background: #fff; border: 1px solid var(--misa-border); border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.02); overflow: hidden; }
        .misa-header { background: #1e293b; color: #fff; padding: 16px 24px; font-weight: 700; font-size: 14px; }
        .table-misa thead th { background: #f8fafc; color: #64748b; font-weight: 700; text-transform: uppercase; font-size: 11px; padding: 15px; border-bottom: 2px solid var(--misa-border); }
        .table-misa tbody td { padding: 14px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; font-size: 13.5px; }
        .stat-card { background: #fff; border: 1px solid var(--misa-border); border-radius: 12px; padding: 20px; transition: 0.2s; border-left: 5px solid transparent; cursor: pointer; }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 10px 15px -3px rgba(0,0,0,0.04); }
        .stat-card.primary { border-left-color: var(--misa-blue); }
        .stat-card.warning { border-left-color: #f59e0b; }
        .stat-card.danger { border-left-color: #ef4444; }
        .stat-card.overmax { border-left-color: #8b5cf6; } 
        .misa-label { font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 5px; display: block; }
        .input-misa { border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 14px; width: 100%; font-size: 14px; color: #1e293b; }
        .input-misa:focus { border-color: var(--misa-blue); outline: none; }
        .progress-misa { height: 8px; background-color: #e2e8f0; border-radius: 10px; overflow: hidden; width: 110px; margin-left: auto; }
        .btn-filter.active { background: #1e293b !important; color: #fff !important; border-color: #1e293b !important; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>

    <div class="main-content">
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="stat-card primary d-flex align-items-center justify-content-between" onclick="filterTankStatus('ALL')">
                    <div><span class="text-muted small fw-bold text-uppercase d-block mb-1">Mã bồn hạch toán</span><h3 class="fw-bold text-dark mb-0"><?= $total_tanks ?> <small class="fs-6 text-muted font-normal">mã</small></h3></div>
                    <div class="p-3 bg-light rounded-3 text-primary"><i class="bi bi-pie-chart-fill fs-3"></i></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card warning d-flex align-items-center justify-content-between" onclick="filterTankStatus('UNDER_LIMIT')">
                    <div><span class="text-muted small fw-bold text-uppercase d-block mb-1">Dưới mức an toàn</span><h3 class="fw-bold text-warning mb-0"><?= $under_limit_tanks ?> <small class="fs-6 text-muted font-normal">bồn hụt</small></h3></div>
                    <div class="p-3 bg-amber-50 rounded-3 text-warning"><i class="bi bi-exclamation-triangle fs-3"></i></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card danger d-flex align-items-center justify-content-between" onclick="filterTankStatus('EMPTY')">
                    <div><span class="text-muted small fw-bold text-uppercase d-block mb-1">Đã cạn hàng (0 KG)</span><h3 class="fw-bold <?= $empty_tanks > 0 ? 'text-danger' : 'text-muted' ?> mb-0"><?= $empty_tanks ?> <small class="fs-6 text-muted font-normal">bồn trống</small></h3></div>
                    <div class="p-3 bg-red-50 rounded-3 text-danger"><i class="bi bi-droplet-slash fs-3"></i></div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card overmax d-flex align-items-center justify-content-between" onclick="filterTankStatus('OVERMAX')">
                    <div><span class="text-muted small fw-bold text-uppercase d-block mb-1">Quá tải / Đầy bồn</span><h3 class="fw-bold mb-0" style="color: #8b5cf6;"><?= $over_max_tanks ?> <small class="fs-6 text-muted font-normal">bồn tràn</small></h3></div>
                    <div class="p-3 bg-purple-50 rounded-3" style="color: #8b5cf6;"><i class="bi bi-graph-up-arrow fs-3"></i></div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold text-dark mb-1">🎛️ TRUNG TÂM ĐIỀU PHỐI BỒN BÁN THÀNH PHẨM</h4>
                <small class="text-muted">ERP V9.7.0 - Hỗ trợ tích hợp chọn bao PE phụ đa lớp & tự động trừ kho nguyên liệu thô</small>
            </div>
            <a href="../hang_xu_ly/quanly_canxuly.php" class="btn btn-sm btn-danger fw-bold px-3 py-2 rounded-3"><i class="bi bi-shield-exclamation me-1"></i> Truy cập bãi kiểm lỗi</a>
        </div>

        <div class="bg-white p-3 border rounded-3 mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div class="input-group" style="width: 280px;">
                <span class="input-group-text bg-light border-0"><i class="bi bi-search text-muted"></i></span>
                <input type="text" id="btpSearch" onkeyup="searchBtp()" class="form-control bg-light border-0 shadow-none ps-1" placeholder="Tìm nhanh mã bồn hoặc tên sản phẩm...">
            </div>
            <div class="d-flex gap-1">
                <button class="btn btn-sm btn-outline-secondary fw-semibold px-2 py-2 rounded-2 btn-filter active" id="filter-btn-all" onclick="filterTankStatus('ALL')">Tất cả</button>
                <button class="btn btn-sm btn-outline-warning fw-semibold px-2 py-2 rounded-2 btn-filter" id="filter-btn-under-limit" onclick="filterTankStatus('UNDER_LIMIT')">⚠️ Thiếu hụt (<?= $under_limit_tanks ?>)</button>
                <button class="btn btn-sm btn-outline-danger fw-semibold px-2 py-2 rounded-2 btn-filter" id="filter-btn-empty" onclick="filterTankStatus('EMPTY')">🚨 Cạn đáy (<?= $empty_tanks ?>)</button>
                <button class="btn btn-sm btn-outline-info fw-semibold px-2 py-2 rounded-2 btn-filter" id="filter-btn-overmax" onclick="filterTankStatus('OVERMAX')" style="color:#7c3aed; border-color:#cbd5e1;">📈 Đầy tràn (<?= $over_max_tanks ?>)</button>
            </div>
        </div>

        <div class="misa-card">
            <div class="misa-header"><i class="bi bi-hdd-rack-fill me-2"></i> Trạng thái khối lượng vật lý thực tế tại phân xưởng bồn chứa lỏng</div>
            <div class="table-responsive">
                <table class="table table-misa table-hover align-middle mb-0 text-center" id="btpMainTable">
                    <thead>
                        <tr>
                            <th width="15%">Mã Bồn BTP</th>
                            <th class="text-start" style="width: 25%;">Tên BTP</th>
                            <th class="text-end">Khối Lượng Hiện Tại</th>
                            <th class="text-end">Tồn Tối Thiểu</th>
                            <th class="text-end">Tồn Tối Đa</th>
                            <th width="18%">Trạng Thái An Toàn</th>
                            <th width="18%">Nghiệp Vụ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($btp_list as $tank): 
                            $qty = (float)$tank['so_luong_ton'];
                            $min_limit = (float)$tank['dinh_muc_ton_kho'];
                            $max_limit = (float)$tank['ton_kho_toi_da'];
                            
                            if ($qty <= 0) {
                                $status_flag = 'EMPTY';
                            } elseif ($qty < $min_limit) {
                                $status_flag = 'UNDER_LIMIT';
                            } elseif ($max_limit > 0 && $qty > $max_limit) {
                                $status_flag = 'OVERMAX';
                            } else {
                                $status_flag = 'SAFE';
                            }
                        ?>
                        <tr class="btp-row-item" data-stock-status="<?= $status_flag ?>" data-stock-qty="<?= $qty ?>" data-min-limit="<?= $min_limit ?>" data-max-limit="<?= $max_limit ?>">
                            <td><span class="badge bg-light text-dark border font-monospace fw-bold fs-6 px-3 py-2 target-code"><?= $tank['ma_hang'] ?></span></td>
                            <td class="text-start fw-bold text-slate-800 target-name"><?= htmlspecialchars($tank['ten_hang']) ?></td>
                            <td class="text-end fw-bold fs-5 <?= $qty <= 0 ? 'text-danger' : ($qty < $min_limit ? 'text-warning' : ($status_flag === 'OVERMAX' ? 'text-purple' : 'text-teal')) ?>" style="<?= $status_flag === 'OVERMAX' ? 'color:#6d28d9;' : '' ?>"><?= number_format($qty, 2) ?> kg</td>
                            <td class="text-end text-secondary font-monospace"><?= number_format($min_limit, 2) ?> kg</td>
                            <td class="text-end text-secondary font-monospace pe-4"><?= $max_limit > 0 ? number_format($max_limit, 2) . ' kg' : '---' ?></td>
                            <td>
                                <div class="d-flex align-items-center justify-content-end gap-2">
                                    <?php if($qty <= 0): ?>
                                        <span class="badge bg-danger-subtle text-danger px-2 py-1" style="font-size:11px;">🚨 CẠN SẠCH</span>
                                    <?php elseif($qty < $min_limit): ?>
                                        <span class="badge bg-warning-subtle text-warning px-2 py-1" style="font-size:11px;">⚠️ DƯỚI MIN</span>
                                    <?php elseif($status_flag === 'OVERMAX'): ?>
                                        <span class="badge px-2 py-1" style="font-size:11px; background-color:#f5f3ff; color:#6d28d9;">📈 TRÀN BỒN</span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success px-2 py-1" style="font-size:11px;">✅ AN TOÀN</span>
                                    <?php endif; ?>
                                    
                                    <div class="progress progress-misa">
                                        <div class="progress-bar <?= ($qty < $min_limit) ? 'bg-danger' : ($status_flag === 'OVERMAX' ? 'bg-purple' : 'bg-success') ?>" style="width: <?= ($qty == 0) ? 0 : (($qty >= $min_limit && $status_flag !== 'OVERMAX') ? 100 : ($status_flag === 'OVERMAX' ? 100 : round(($qty / $min_limit) * 100, 0))) ?>%; <?= $status_flag === 'OVERMAX' ? 'background-color:#7c3aed;' : '' ?>"></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="btn-group shadow-sm rounded-pill overflow-hidden">
                                    <button class="btn btn-sm btn-primary fw-bold px-2" onclick="openBtpModal('<?= $tank['ma_hang'] ?>', 'DONG_GOI')">Rót</button>
                                    <button class="btn btn-sm btn-light text-warning border-end fw-bold px-2" onclick="openBtpModal('<?= $tank['ma_hang'] ?>', 'HA_BAI_LOI_BTP')">Xử lý</button>
                                    <button class="btn btn-sm btn-light border text-success fw-semibold" onclick="openBtpModal('<?= $tank['ma_hang'] ?>', 'NHAP_SX')">Nhập</button>
                                    <button class="btn btn-sm btn-light border text-danger fw-semibold" onclick="openBtpModal('<?= $tank['ma_hang'] ?>', 'XUAT_SX')">Xuất</button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <tr id="emptyTankRow" class="d-none">
                            <td colspan="7" class="p-5 text-muted fw-semibold">
                                <i class="bi bi-hdd-zero fs-3 d-block mb-2 text-secondary"></i>
                                Không tìm thấy bồn lỏng nào phù hợp với điều kiện lọc hiện tại!
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL ĐIỀU PHỐI BỒN BTP -->
    <div class="modal fade" id="modalBtp" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content" style="border-radius: 14px; border: none;">
                <div class="modal-header bg-light">
                    <h6 class="modal-title fw-bold text-dark" id="modalTitle">Chứng từ điều phối bồn</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="formBtp">
                    <input type="hidden" name="action_btp" value="1">
                    <input type="hidden" name="ma_btp" id="modal_ma_btp">
                    <input type="hidden" name="loai_gd" id="modal_loai_gd">

                    <div class="modal-body p-4">
                        <div class="alert alert-secondary border-0 d-flex justify-content-between align-items-center mb-4" style="background:#f1f5f9;">
                            <span class="small fw-bold text-muted">KHỐI LƯỢNG CHẤT LỎNG TRONG BỒN HIỆN TẠI:</span>
                            <span class="fw-bold fs-4 text-dark" id="modal_stock">0 KG</span>
                        </div>

                        <div id="block_standard" class="row g-3 d-none">
                            <div class="col-md-6">
                                <label class="misa-label">Mã số Lô quản trị</label>
                                <input type="text" name="ma_lo_nhap" id="ma_lo_input" class="input-misa fw-bold" placeholder="Ví dụ: BATCH-2026">
                            </div>
                            <div class="col-md-6">
                                <label class="misa-label">Số khối lượng (KG)</label>
                                <input type="number" step="0.01" name="so_luong_kg" class="input-misa text-center fw-bold text-primary fs-5" value="500">
                            </div>
                            <div class="col-12">
                                <label class="misa-label">Diễn giải chứng từ / Lưu vết</label>
                                <input type="text" name="ghi_chu" class="input-misa" placeholder="Lý do chi tiết phục vụ lưu thẻ kho bồn...">
                            </div>
                        </div>

                        <!-- BLOCK CHIẾT RÓT ĐÓNG GÓI (ĐÃ BỔ SUNG CHỌN BAO PE PHỤ) -->
                        <div id="block_packaging" class="row g-3 d-none">
                            <div class="col-md-6">
                                <label class="misa-label">1. Chọn mã quy cách thành phẩm phẳng kết nối</label>
                                <select name="ma_tp_con" id="ma_tp_con" class="form-select input-misa fw-bold text-primary" onchange="calcRequired()"></select>
                            </div>
                            <div class="col-md-6">
                                <label class="misa-label">2. Cấp mã số lô thành phẩm xuất xưởng (*)</label>
                                <input type="text" name="ma_lo_tp" id="ma_lo_tp" class="input-misa fw-bold text-danger font-monospace" placeholder="Gõ mã số lô đóng gói chiết rót...">
                            </div>
                            <div class="col-md-4">
                                <label class="misa-label">3. Số lượng đóng gói (Can/Thùng)</label>
                                <input type="number" name="so_luong_dong" id="so_luong_dong" class="input-misa text-center fw-bold text-success fs-4" value="20" min="1" oninput="calcRequired()">
                            </div>
                            <div class="col-md-4">
                                <label class="misa-label">Tổng tải trọng quy đổi</label>
                                <div class="input-group">
                                    <input type="text" id="kg_display" class="form-control input-misa fw-bold bg-light text-center text-muted fs-4" readonly value="0">
                                    <span class="input-group-text bg-light fw-bold text-secondary">KG</span>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="misa-label">Tồn kho vỏ chính chéo</label>
                                <div class="input-group">
                                    <input type="text" id="vo_display" class="form-control input-misa fw-bold bg-light text-center fs-4" readonly value="0">
                                    <span class="input-group-text bg-light fw-bold text-secondary">Cái</span>
                                </div>
                            </div>

                            <!-- [PHẦN MỚI BỔ SUNG]: KHU VỰC CẤU HÌNH BAO PE PHỤ BÊN TRONG -->
                            <div class="col-12 mt-3 p-3 border rounded-3 bg-light">
                                <h6 class="fw-bold text-dark small mb-2"><i class="bi bi-layers-fill text-primary me-1"></i> TÙY CHỌN BAO PE PHỤ BÊN TRONG (HỖ TRỢ VẬN CHUYỂN XA)</h6>
                                <div class="row g-2 align-items-center">
                                    <div class="col-md-6">
                                        <label class="misa-label">Chọn mã vật tư bao PE phụ</label>
                                        <select name="ma_bao_pe" id="ma_bao_pe" class="form-select form-select-sm fw-bold" onchange="calcRequired()">
                                            <option value="">-- Không dùng thêm bao PE phụ --</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="misa-label">Số lớp PE / can</label>
                                        <select name="so_lop_pe" id="so_lop_pe" class="form-select form-select-sm fw-bold text-danger" onchange="calcRequired()">
                                            <option value="1">1 Lớp bao PE</option>
                                            <option value="2" selected>2 Lớp bao PE (Vận chuyển xa)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="misa-label">Tổng số lượng PE cần</label>
                                        <input type="text" id="tong_pe_display" class="form-control form-control-sm fw-bold bg-white text-center text-primary" readonly value="0 cái">
                                    </div>
                                </div>
                            </div>

                            <div class="col-12 mt-2" id="alertBoxVo"></div>
                        </div>

                        <div id="block_report_error" class="row g-3 d-none">
                            <div class="col-md-6">
                                <label class="misa-label text-danger">Số lô chất lỏng bị lỗi / hết hạn sử dụng</label>
                                <input type="text" name="ma_lo_loi" class="input-misa fw-bold font-monospace" placeholder="Gõ số lô cần trích xuất cách ly...">
                            </div>
                            <div class="col-md-6">
                                <label class="misa-label">Khối lượng chất lỏng trích xuất (KG)</label>
                                <input type="number" step="0.1" name="so_luong_kg_loi" class="input-misa text-center fw-bold text-danger fs-4" value="100">
                            </div>
                            <div class="col-md-12">
                                <label class="misa-label">Nhóm nguyên nhân hạ bãi</label>
                                <select name="loai_loi" class="form-select input-misa fw-bold">
                                    <option value="Hết hạn sử dụng (Expired)">📅 Bán thành phẩm hết hạn sử dụng (Expired)</option>
                                    <option value="Lỗi chỉ số vật lý (QC Failed)">⚠️ QC kiểm tra lệch độ nhớt/pH (QC Failed)</option>
                                    <option value="Cặn bẩn cơ học / Biến tính">💧 Chất lỏng đóng cặn cơ học / Biến tính bồn</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="misa-label">Diễn giải lý do chi tiết</label>
                                <textarea name="ghi_chu_loi" class="form-control text-muted" placeholder="Nhập diễn giải cho Hội đồng kỹ thuật..." rows="2"></textarea>
                            </div>
                        </div>

                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm px-4 rounded-pill" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="button" onclick="submitBtp()" class="btn btn-success btn-sm px-4 rounded-pill fw-bold" id="btnSubmitForm">Xác nhận thực hiện</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        function filterTankStatus(mode) {
            document.querySelectorAll('.btn-filter').forEach(b => b.classList.remove('active'));
            if(mode === 'ALL') document.getElementById('filter-btn-all').classList.add('active');
            if(mode === 'UNDER_LIMIT') document.getElementById('filter-btn-under-limit').classList.add('active');
            if(mode === 'EMPTY') document.getElementById('filter-btn-empty').classList.add('active');
            if(mode === 'OVERMAX') document.getElementById('filter-btn-overmax').classList.add('active');

            let rows = document.querySelectorAll('#btpMainTable .btp-row-item');
            let q = document.getElementById('btpSearch').value.toLowerCase().trim();
            let emptyRow = document.getElementById('emptyTankRow');
            let visibleCount = 0;

            rows.forEach(row => {
                let code = row.querySelector('.target-code').innerText.toLowerCase();
                let name = row.querySelector('.target-name').innerText.toLowerCase();
                let statusFlag = row.dataset.stockStatus;

                let matchSearch = (code.includes(q) || name.includes(q));
                
                let matchMode = false;
                if (mode === 'ALL') matchMode = true;
                else if (mode === 'UNDER_LIMIT') matchMode = (statusFlag === 'UNDER_LIMIT' || statusFlag === 'EMPTY');
                else if (mode === 'EMPTY') matchMode = (statusFlag === 'EMPTY');
                else if (mode === 'OVERMAX') matchMode = (statusFlag === 'OVERMAX');

                if(matchSearch && matchMode) {
                    row.style.display = "";
                    visibleCount++;
                } else {
                    row.style.display = "none";
                }
            });

            if(visibleCount === 0) emptyRow.classList.remove('d-none');
            else emptyRow.classList.add('d-none');
        }

        function searchBtp() {
            let activeFilter = 'ALL';
            if(document.getElementById('filter-btn-under-limit').classList.contains('active')) activeFilter = 'UNDER_LIMIT';
            if(document.getElementById('filter-btn-empty').classList.contains('active')) activeFilter = 'EMPTY';
            if(document.getElementById('filter-btn-overmax').classList.contains('active')) activeFilter = 'OVERMAX';
            filterTankStatus(activeFilter);
        }

        function openBtpModal(ma_btp, loai_gd) {
            document.getElementById('modal_ma_btp').value = ma_btp;
            document.getElementById('modal_loai_gd').value = loai_gd;
            
            const std = document.getElementById('block_standard');
            const pkg = document.getElementById('block_packaging');
            const err = document.getElementById('block_report_error');
            
            std.classList.add('d-none'); pkg.classList.add('d-none'); err.classList.add('d-none');
            document.getElementById('alertBoxVo').innerHTML = "";
            document.getElementById('btnSubmitForm').disabled = false;

            fetch('<?= $current_page ?>?get_btp_detail=' + encodeURIComponent(ma_btp))
            .then(r => r.json()).then(data => {
                document.getElementById('modal_stock').innerText = parseFloat(data.ton_kho_kg).toLocaleString('vi-VN') + " KG";
                window.currentQuyCach = data.quy_cach;
                window.currentBaoPeList = data.bao_pe_list;

                if(loai_gd === 'DONG_GOI') {
                    document.getElementById('modalTitle').innerText = "🏢 THỰC THI CHIẾT RÓT ĐÓNG GÓI THÀNH PHẨM (KÈM BAO PE PHỤ)";
                    pkg.classList.remove('d-none');
                    
                    // Đổ dữ liệu quy cách sản phẩm
                    const sel = document.getElementById('ma_tp_con');
                    sel.innerHTML = '<option value="">-- Chọn quy cách thành phẩm phẳng kết nối --</option>';
                    window.currentQuyCach.forEach(q => {
                        sel.innerHTML += `<option value="${q.ma_hang}" data-weight="${q.trong_luong}" data-vo="${q.ton_vo_rong}">${q.ma_hang} - ${q.ten_hang} (${q.trong_luong} kg)</option>`;
                    });

                    // [ĐỔ DỮ LIỆU SELECT BAO PE PHỤ]:
                    const selPe = document.getElementById('ma_bao_pe');
                    selPe.innerHTML = '<option value="">-- Không dùng thêm bao PE phụ --</option>';
                    if(window.currentBaoPeList) {
                        window.currentBaoPeList.forEach(pe => {
                            selPe.innerHTML += `<option value="${pe.ma_bb}" data-ton="${pe.so_luong_ton}">${pe.ma_bb} - ${pe.ten_hang ?? pe.ten_bb} (Tồn: ${parseFloat(pe.so_luong_ton).toLocaleString()} ${pe.don_vi_tinh})</option>`;
                        });
                    }

                    calcRequired();
                } else if(loai_gd === 'HA_BAI_LOI_BTP') {
                    document.getElementById('modalTitle').innerText = "⚠️ LỆNH TRÍCH XUẤT CÁCH LY CHẤT LỎNG LỖI / HẾT HẠN";
                    err.classList.remove('d-none');
                    document.getElementById('btnSubmitForm').className = "btn btn-danger btn-sm px-4 rounded-pill fw-bold";
                } else {
                    document.getElementById('modalTitle').innerText = loai_gd === 'NHAP_SX' ? "🧪 NHẬP KHO CHẤT LỎNG THÔ (MẺ NẤU MỚI)" : "🛠️ XUẤT CHẤT LỎNG RE-COOK (TÁI SẢN XUẤT)";
                    std.classList.remove('d-none');
                    document.getElementById('ma_lo_input').name = loai_gd === 'NHAP_SX' ? 'ma_lo_nhap' : 'ma_lo_xuat';
                    document.getElementById('btnSubmitForm').className = "btn btn-success btn-sm px-4 rounded-pill fw-bold";
                }
                new bootstrap.Modal(document.getElementById('modalBtp')).show();
            });
        }

        function calcRequired() {
            const sel = document.getElementById('ma_tp_con');
            const qty = parseFloat(document.getElementById('so_luong_dong').value) || 0;
            const opt = sel.selectedOptions[0];
            
            const kgDisp = document.getElementById('kg_display');
            const voDisp = document.getElementById('vo_display');
            const alertBox = document.getElementById('alertBoxVo');
            const btnSubmit = document.getElementById('btnSubmitForm');

            // Lấy thông tin bao PE phụ
            const selPe = document.getElementById('ma_bao_pe');
            const optPe = selPe.selectedOptions[0];
            const soLopPe = parseInt(document.getElementById('so_lop_pe').value) || 0;
            const tongPeDisp = document.getElementById('tong_pe_display');

            if(!opt || !opt.value) { 
                kgDisp.value = 0; voDisp.value = 0; 
                voDisp.className = "form-control input-misa fw-bold bg-light text-center fs-4 text-muted";
                alertBox.innerHTML = ""; return; 
            }
            
            const w = parseFloat(opt.dataset.weight) || 0;
            const tonVoKho = parseFloat(opt.dataset.vo) || 0;

            kgDisp.value = (qty * w).toFixed(2);
            voDisp.value = tonVoKho.toLocaleString('vi-VN');

            let errMessages = [];
            let isError = false;

            // 1. Kiểm tra tồn vỏ chính
            if(tonVoKho < qty) {
                voDisp.className = "form-control input-misa fw-bold text-center fs-4 bg-danger-subtle text-danger";
                errMessages.push(`Kho vật tư không đủ vỏ bao bì chính! (Thiếu: ${qty - tonVoKho} cái).`);
                isError = true;
            } else {
                voDisp.className = "form-control input-misa fw-bold text-center fs-4 bg-success-subtle text-success";
            }

            // 2. Kiểm tra tồn kho bao PE phụ nếu có chọn
            let tongPeCanDung = 0;
            if(selPe.value && soLopPe > 0) {
                tongPeCanDung = qty * soLopPe;
                tongPeDisp.value = tongPeCanDung.toLocaleString() + " cái";
                
                const tonPeKho = parseFloat(optPe.dataset.ton) || 0;
                if(tonPeKho < tongPeCanDung) {
                    tongPeDisp.className = "form-control form-control-sm fw-bold bg-danger-subtle text-danger text-center";
                    errMessages.push(`Kho không đủ bao PE phụ [${selPe.value}]! (Cần: ${tongPeCanDung}, Tồn: ${tonPeKho}).`);
                    isError = true;
                } else {
                    tongPeDisp.className = "form-control form-control-sm fw-bold bg-success-subtle text-success text-center";
                }
            } else {
                tongPeDisp.value = "0 cái";
                tongPeDisp.className = "form-control form-control-sm fw-bold bg-white text-center text-muted";
            }

            // Hiển thị cảnh báo hoặc khóa nút submit
            if(isError) {
                alertBox.innerHTML = `<div class="alert alert-danger border-0 p-2 fw-semibold small mb-0"><i class="bi bi-x-circle-fill me-1"></i> Nguy cơ đình trệ: ${errMessages.join(' ')} Hệ thống chặn ghi sổ chứng từ.</div>`;
                btnSubmit.disabled = true;
            } else {
                alertBox.innerHTML = `<div class="alert alert-success border-0 p-2 fw-semibold small mb-0"><i class="bi bi-check-circle-fill me-1"></i> Điều kiện kho vỏ và bao PE an toàn: Đáp ứng hoàn hảo lệnh chiết rót phân xưởng.</div>`;
                btnSubmit.disabled = false;
            }
        }

        function submitBtp() {
            const form = document.getElementById('formBtp');
            if(!form.checkValidity()) { form.reportValidity(); return; }

            Swal.fire({
                title: 'Xác nhận ghi sổ chứng từ?',
                text: "Lệnh chiết rót sẽ tự động khấu trừ BTP, Vỏ bao bì, Bao PE phụ, Tồn kho Nguyên liệu thô và tăng Thành phẩm đồng bộ!",
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#0284c7',
                confirmButtonText: 'Ghi sổ ngay'
            }).then((res) => {
                if(res.isConfirmed) {
                    fetch('<?= $current_page ?>', { method: 'POST', body: new FormData(form) })
                    .then(r => r.json()).then(data => {
                        if(data.status === 'success') {
                            Swal.fire('Thành công', data.msg, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Lỗi tác nghiệp', data.msg, 'error');
                        }
                    });
                }
            });
        }
    </script>
</body>
</html>