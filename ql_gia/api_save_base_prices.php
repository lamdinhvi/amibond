<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND ERP
 * API: Lưu phê duyệt giá thành dựa trên Tổng tiền mẻ danh mục
 * Tối ưu V3.6.1: Sửa lỗi cú pháp gọi hàm Math.round() nhầm của JS sang hàm round() của PHP, dứt điểm lỗi "Unexpected end of JSON input".
 */

ini_set('display_errors', 0);
error_reporting(0);

require '../config.php';
header('Content-Type: application/json; charset=utf-8');

// Tiếp nhận mảng dữ liệu JSON từ giao diện Front-end truyền sang
$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !is_array($data)) {
    echo json_encode(['success' => false, 'message' => 'Dữ liệu không hợp lệ hoặc dữ liệu trống.']);
    exit;
}

try {
    $pdo->beginTransaction();

    /**
     * SQL 1: Ghi sổ trực tiếp vào bảng phẳng Quản lý giá thành
     */
    $sql_upsert = "INSERT INTO quan_ly_gia_thanh 
            (ma_sp, chi_phi_co_dinh, chi_phi_canh_tranh, gia_von_sandbox, gia_thanh_tong, gia_thanh_tong_da_chot, ngay_cap_nhat, nguoi_cap_nhat) 
            VALUES (?, ?, ?, ?, ?, ?, NOW(), 'Hệ thống ERP') 
            ON DUPLICATE KEY UPDATE 
                chi_phi_co_dinh = VALUES(chi_phi_co_dinh),
                chi_phi_canh_tranh = VALUES(chi_phi_canh_tranh),
                gia_von_sandbox = VALUES(gia_von_sandbox),
                gia_thanh_tong = VALUES(gia_thanh_tong),
                gia_thanh_tong_da_chot = VALUES(gia_thanh_tong_da_chot),
                ngay_cap_nhat = NOW()";
    
    $stmt_upsert = $pdo->prepare($sql_upsert);

    foreach ($data as $row) {
        $ma_sp = trim($row['ma_sp']);
        
        // [FIXED V3.6.1]: Sửa đổi hàm làm tròn về đúng cú pháp round() của PHP thay vì Math.round()
        $von_nl = round((float)($row['von_sx'] ?? 0));
        $cp_cd  = round((float)($row['co_dinh'] ?? 0));
        $cp_ct_percent = (float)($row['canh_tranh'] ?? 0);

        // Tái thi triển hệ thức hạch toán phẳng AMIBOND số nguyên chuẩn
        $tien_canh_tranh = round($von_nl * ($cp_ct_percent / 100));
        $tong_gia_thanh = $von_nl + $cp_cd + $tien_canh_tranh;
        
        $final_price = round($tong_gia_thanh);

        // Thực thi ghi sổ hạch toán đồng bộ
        $stmt_upsert->execute([
            $ma_sp,
            $cp_cd,
            $cp_ct_percent,
            $von_nl,        // Ghi số vốn sạch đồng bộ từ Danh mục vào trường gia_von_sandbox
            $final_price,   // Cột gia_thanh_tong
            $final_price    // Cột gia_thanh_tong_da_chot
        ]);
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Hệ thống đã phê duyệt và hạch toán chốt giá thành công!']);

} catch (Exception $e) {
    if ($pdo->inTransaction()) { 
        $pdo->rollBack(); 
    }
    echo json_encode(['success' => false, 'message' => 'Lỗi hạch toán chốt giá: ' . $e->getMessage()]);
}