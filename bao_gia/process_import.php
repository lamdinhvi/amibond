<?php
/**
 * HỆ THỐNG AMIBOND - XỬ LÝ IMPORT EXCEL TOÀN DIỆN
 * Cập nhật: Lưu đầy đủ các cột từ file Excel DS KH 2026
 */

require 'vendor/autoload.php';
require '../config.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

if (isset($_POST['import'])) {
    $file = $_FILES['excel_file']['tmp_name'];
    
    if (empty($file)) {
        die("⚠️ Hãy chọn file Excel trước khi bấm Tải lên nhé.");
    }

    try {
        $spreadsheet = IOFactory::load($file);
        $sheet = $spreadsheet->getSheet(0); 
        $data = $sheet->toArray();

        $pdo->beginTransaction();
        
        // 1. Làm sạch dữ liệu tiêu đề nếu lỡ bị dính vào DB
        $pdo->exec("DELETE FROM khach_hang_san_pham WHERE ma_kh = 'Mã KH' OR ma_kh = 'Mã khách hàng'");

        /**
         * 2. SQL MỞ RỘNG ĐẦY ĐỦ CÁC CỘT:
         * Đảm bảo bảng Database của Vũ đã có đủ các cột: nvbh, gia_goc, gia_chenh_lech_cu, chi_phi_khac_cu, hinh_thuc_bao_bi
         */
        $sql = "INSERT INTO khach_hang_san_pham (
            ma_kh, ten_khach_hang, dia_chi, nvbh, ma_ban, ma_sp, quy_cach, 
            gia_ban_cu, gia_goc, gia_bao_bi_cu, gia_van_chuyen_cu, hoa_hong, 
            gia_chenh_lech_cu, chi_phi_khac_cu, ghi_chu_cu, hinh_thuc_bao_bi
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE 
            ten_khach_hang = VALUES(ten_khach_hang), 
            dia_chi = VALUES(dia_chi),
            nvbh = VALUES(nvbh),
            ma_sp = VALUES(ma_sp),
            quy_cach = VALUES(quy_cach),
            gia_ban_cu = VALUES(gia_ban_cu),
            gia_goc = VALUES(gia_goc),
            gia_bao_bi_cu = VALUES(gia_bao_bi_cu),
            gia_van_chuyen_cu = VALUES(gia_van_chuyen_cu),
            hoa_hong = VALUES(hoa_hong),
            gia_chenh_lech_cu = VALUES(gia_chenh_lech_cu),
            chi_phi_khac_cu = VALUES(chi_phi_khac_cu),
            ghi_chu_cu = VALUES(ghi_chu_cu),
            hinh_thuc_bao_bi = VALUES(hinh_thuc_bao_bi)";
        
        $stmt = $pdo->prepare($sql);

        foreach ($data as $index => $row) {
            // Bỏ qua 1 dòng tiêu đề đầu tiên và kiểm tra cột Mã KH (Cột A)
            if ($index < 1 || empty($row[0]) || trim($row[0]) == 'Mã KH') continue;

            // 3. ÁNH XẠ DỮ LIỆU CHÍNH XÁC THEO CỘT EXCEL (A=0, B=1,...)
            $ma_kh          = trim($row[0] ?? '');
            $ten_kh         = trim($row[1] ?? '');
            $dia_chi        = trim($row[2] ?? '');
            $nvbh           = trim($row[3] ?? '');
            $ma_ban         = trim($row[4] ?? '');
            // Mã SP lấy cột F, nếu trống lấy cột E
            $ma_sp          = !empty($row[5]) ? trim($row[5]) : $ma_ban;
            $quy_cach       = trim($row[6] ?? '');

            // Xử lý số liệu (Loại bỏ dấu phẩy/khoảng trắng để ép kiểu float an toàn)
            $gia_ban_cu     = (float)str_replace([',', ' '], '', $row[7] ?? 0);   // Cột H
            $gia_goc        = (float)str_replace([',', ' '], '', $row[8] ?? 0);   // Cột I
            $phi_bao_bi     = (float)str_replace([',', ' '], '', $row[9] ?? 0);   // Cột J
            $phi_van_chuyen = (float)str_replace([',', ' '], '', $row[10] ?? 0);  // Cột K
            $hoa_hong       = (float)str_replace([',', ' '], '', $row[11] ?? 0);  // Cột L
            $chenh_lech     = (float)str_replace([',', ' '], '', $row[12] ?? 0);  // Cột M
            $khac           = (float)str_replace([',', ' '], '', $row[13] ?? 0);  // Cột N
            $ghi_chu        = trim($row[14] ?? '');                               // Cột O
            $hinh_thuc_bb   = trim($row[15] ?? '');                               // Cột P: Bao Bì

            // 4. Thực thi lưu mảng 16 tham số
            $stmt->execute([
                $ma_kh, $ten_kh, $dia_chi, $nvbh, $ma_ban, $ma_sp, $quy_cach,
                $gia_ban_cu, $gia_goc, $phi_bao_bi, $phi_van_chuyen, $hoa_hong,
                $chenh_lech, $khac, $ghi_chu, $hinh_thuc_bb
            ]);
        }
        
        $pdo->commit();
        header("Location: import_excel.php?status=success");
        exit;

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        die("<div style='color:red; padding:20px; font-family:sans-serif; border:1px solid red; background:#fff5f5;'>
                <h4 style='margin-top:0;'>⚠️ LỖI ĐỐI SOÁT CỘT EXCEL:</h4>
                <p>Chi tiết: " . htmlspecialchars($e->getMessage()) . "</p>
                <small>Kiểm tra: Bảng 'khach_hang_san_pham' phải có đủ 16 cột như trong câu lệnh SQL.</small>
            </div>");
    }
}