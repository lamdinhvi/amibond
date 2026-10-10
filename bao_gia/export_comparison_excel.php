<?php
/**
 * FILE: export_comparison_excel.php
 * HỆ THỐNG AMIBOND - ĐỐI SOÁT GIÁ BÁN VÀ GIÁ THÀNH HỆ THỐNG
 * Công thức: (Giá thành SX gốc x Hệ số KH) + Tổng các chi phí phụ
 * Cập nhật: Loại bỏ cột chênh lệch theo yêu cầu của Vũ.
 */

require 'vendor/autoload.php';
require '../config.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

try {
    // 1. LẤY DỮ LIỆU ĐỐI SOÁT TỪ DATABASE
    $sql = "SELECT 
                kh.ten_khach_hang,
                kh.nvbh, 
                kh.ma_sp, 
                kh.gia_ban_cu, 
                kh.hoa_hong, 
                kh.gia_van_chuyen_cu, 
                kh.gia_bao_bi_cu, 
                kh.gia_chenh_lech_cu,
                COALESCE(n.he_so_loi_nhuan, 1.2) as he_so_kh,
                COALESCE(q.gia_thanh_tong, d.gia_thanh_du_kien, 0) as gia_thanh_san_xuat
            FROM khach_hang_san_pham kh
            LEFT JOIN danh_muc_khach_hang dmk 
                ON kh.ten_khach_hang COLLATE utf8mb4_unicode_ci = dmk.ten_khach_hang COLLATE utf8mb4_unicode_ci
            LEFT JOIN danh_muc_nhom_khach n 
                ON dmk.id_nhom_kh = n.id
            LEFT JOIN danh_muc_san_pham_moi d 
                ON UPPER(TRIM(kh.ma_sp)) COLLATE utf8mb4_unicode_ci = UPPER(TRIM(d.ma_sp)) COLLATE utf8mb4_unicode_ci
            LEFT JOIN quan_ly_gia_thanh q 
                ON d.ma_sp COLLATE utf8mb4_unicode_ci = q.ma_sp COLLATE utf8mb4_unicode_ci
            ORDER BY kh.ten_khach_hang ASC, kh.ma_sp ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. KHỞI TẠO EXCEL
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Bao gia he thong AMIBOND');

    // 3. TẠO TIÊU ĐỀ CỘT (Đã bỏ cột K)
    $headers = [
        'A1' => 'Tên khách hàng',
        'B1' => 'Hệ số KH',
        'C1' => 'Mã sản phẩm',
        'D1' => 'Giá đang bán',
        'E1' => 'Hoa hồng',
        'F1' => 'Vận chuyển',
        'G1' => 'Bao bì',
        'H1' => 'Lợi nhuận khác',
        'I1' => 'Giá thành SX gốc',
        'J1' => 'GIÁ BÁO MỚI (DỰ KIẾN)'
    ];

    foreach ($headers as $cell => $val) {
        $sheet->setCellValue($cell, $val);
    }

    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0D6EFD']],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
    ];
    $sheet->getStyle('A1:J1')->applyFromArray($headerStyle);

    // 4. ĐỔ DỮ LIỆU VÀ TÍNH TOÁN
    $rowNum = 2;
    foreach ($data as $row) {
        $he_so = (float)$row['he_so_kh'];
        $gia_sx = (float)$row['gia_thanh_san_xuat'];
        
        // Làm đẹp hệ số: từ 1.2000000476837 thành 1.20
        $he_so_display = number_format($he_so, 2, '.', '');

        $tong_cp_phu = (float)$row['hoa_hong'] + 
                    (float)$row['gia_van_chuyen_cu'] + 
                    (float)$row['gia_bao_bi_cu'] + 
                    (float)$row['gia_chenh_lech_cu'];

        // CÔNG THỨC: (Giá thành gốc x Hệ số nhóm) + Phụ phí
        $gia_bao_moi_raw = ($gia_sx * $he_so) + $tong_cp_phu;
        $gia_bao_moi = round($gia_bao_moi_raw / 100) * 100;

        $sheet->setCellValue('A' . $rowNum, $row['ten_khach_hang']);
        
        // Hiển thị hệ số ngắn gọn (Ví dụ: x1.20)
        $sheet->setCellValue('B' . $rowNum, 'x' . $he_so_display);
        
        $sheet->setCellValue('C' . $rowNum, $row['ma_sp']);
        $sheet->setCellValue('D' . $rowNum, $row['gia_ban_cu']);
        $sheet->setCellValue('E' . $rowNum, $row['hoa_hong']);
        $sheet->setCellValue('F' . $rowNum, $row['gia_van_chuyen_cu']);
        $sheet->setCellValue('G' . $rowNum, $row['gia_bao_bi_cu']);
        $sheet->setCellValue('H' . $rowNum, $row['gia_chenh_lech_cu']);
        $sheet->setCellValue('I' . $rowNum, $gia_sx);
        $sheet->setCellValue('J' . $rowNum, $gia_bao_moi);

        // Định dạng số và căn lề cho cột Hệ số
        $sheet->getStyle('B' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('D'.$rowNum.':J'.$rowNum)->getNumberFormat()->setFormatCode('#,##0');
        
        $rowNum++;
    }

    // Tự động giãn cột
    foreach (range('A', 'J') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // 5. XUẤT FILE
    $fileName = 'Bang_gia_du_kien_AMIBOND_' . date('dmY') . '.xlsx';
    if (ob_get_length()) ob_end_clean();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $fileName . '"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;

} catch (Exception $e) {
    die("Lỗi hệ thống AMIBOND: " . $e->getMessage());
}