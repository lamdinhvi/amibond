<?php

/**
 * FILE: export_production_cost.php
 * MỤC ĐÍCH: Xuất chi tiết cấu trúc giá thành hệ thống (3 lớp)
 */

require '../vendor/autoload.php';
require '../config.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

try {
    // 1. LẤY DỮ LIỆU TỪ DATABASE
    // Lấy thông tin từ danh mục và join với bảng quản lý giá thành để lấy các lớp chi phí
    $sql = "SELECT 
                d.ma_sp, 
                d.ten_sp, 
                d.ghi_chu, 
                d.gia_thanh_du_kien as gia_von_nl,
                COALESCE(q.chi_phi_san_xuat, 0) as cp_sx,
                COALESCE(q.loi_the_canh_tranh, 0) as cp_canh_tranh,
                (d.gia_thanh_du_kien + COALESCE(q.chi_phi_san_xuat, 0) + COALESCE(q.loi_the_canh_tranh, 0)) as tong_gia_thanh
            FROM danh_muc_san_pham_moi d
            LEFT JOIN quan_ly_gia_thanh q ON d.ma_sp = q.ma_sp
            ORDER BY d.ma_sp ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. KHỞI TẠO EXCEL
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Gia Thanh He Thong');

    // 3. TIÊU ĐỀ CỘT
    $headers = [
        'A1' => 'Mã sản phẩm',
        'B1' => 'Tên sản phẩm',
        'C1' => 'Ghi chú SP',
        'D1' => 'Giá vốn (NL)',
        'E1' => 'Chi phí SX (Cố định)',
        'F1' => 'Lợi thế cạnh tranh',
        'G1' => 'Tổng giá thành hệ thống'
    ];

    foreach ($headers as $cell => $val) {
        $sheet->setCellValue($cell, $val);
    }

    // Định dạng tiêu đề (Màu cam chuyên nghiệp cho quản trị)
    $headerStyle = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F27121']],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]
    ];
    $sheet->getStyle('A1:G1')->applyFromArray($headerStyle);

    // 4. ĐỔ DỮ LIỆU
    $rowNum = 2;
    foreach ($data as $row) {
        $sheet->setCellValue('A' . $rowNum, $row['ma_sp']);
        $sheet->setCellValue('B' . $rowNum, $row['ten_sp']);
        $sheet->setCellValue('C' . $rowNum, $row['ghi_chu']);
        $sheet->setCellValue('D' . $rowNum, $row['gia_von_nl']);
        $sheet->setCellValue('E' . $rowNum, $row['cp_sx']);
        $sheet->setCellValue('F' . $rowNum, $row['cp_canh_tranh']);
        $sheet->setCellValue('G' . $rowNum, $row['tong_gia_thanh']);

        // Định dạng số
        $sheet->getStyle('D'.$rowNum.':G'.$rowNum)->getNumberFormat()->setFormatCode('#,##0');
        $rowNum++;
    }

    // Tự động giãn cột
    foreach (range('A', 'G') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // 5. XUẤT FILE
    $fileName = 'Bang_Gia_Thanh_He_Thong_AMIBOND_' . date('dmY_His') . '.xlsx';
    if (ob_get_length()) ob_end_clean();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $fileName . '"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;

} catch (Exception $e) {
    die("Lỗi: " . $e->getMessage());
}