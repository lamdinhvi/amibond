<?php
/**
 * FILE: export_word.php
 * HỆ THỐNG AMIBOND - XỬ LÝ TÁCH BIỆT BÁO GIÁ MỚI & ĐIỀU CHỈNH GIÁ
 * Cập nhật: Sửa lỗi ưu tiên Mã bán, làm sạch dữ liệu tiền tệ và ép CHỮ HOA Quy cách chống lỗi phông chữ Word
 */

error_reporting(0);
ini_set('display_errors', 0);
ob_start();

require 'vendor/autoload.php';
require '../config.php';

use PhpOffice\PhpWord\TemplateProcessor;

// 1. NHẬN DỮ LIỆU TỪ FORM
$ma_kh = $_POST['ma_kh'] ?? '';
$ten_kh = $_POST['ten_kh'] ?? 'Khach_hang';
$export_type = $_POST['type'] ?? ''; // 'ADJUST' hoặc 'NEW'

$ma_sps    = $_POST['ma_sp'] ?? [];
$ma_bans   = $_POST['ma_ban'] ?? []; 
$quy_cachs = $_POST['quy_cach'] ?? []; 
$gia_cus   = $_POST['gia_cu_hidden'] ?? []; 
$gia_mois  = $_POST['gia_moi_cuoi_cung'] ?? [];

if (empty($ma_kh) || empty($ma_sps)) {
    if (ob_get_length()) ob_end_clean();
    die("⚠️ Dữ liệu rỗng. Vũ hãy quay lại trang báo giá chọn khách hàng nhé.");
}

// 2. PHÂN LOẠI DỮ LIỆU SẢN PHẨM
$adjust_data = [];
$new_quote_data = [];

// Bảng tra cứu quy cách AMIBOND
$mapping_quy_cach = [
    'PN'          => 'Phuy nhựa 200kg',
    'PS'          => 'Phuy sắt 200kg',
    'BN'          => 'Bồn nhựa 1000kg',
    'BN1100'      => 'Bồn nhựa 1100kg',
    'XN'          => 'Xô nhựa 20kg',
    'XN25'        => 'Xô nhựa 25kg',
    'CN'          => 'Can nhựa 30kg',
    'TG'          => 'Thùng giấy 20kg',
    'BN,PS'       => 'Bồn nhựa 1000kg, Phuy sắt 200kg',
    'PS, BN'      => 'Bồn nhựa 1000kg, Phuy sắt 200kg',
    'PN,PS,TG,XN' => 'Phuy nhựa 200kg, Phuy sắt 200kg, Thùng giấy 20kg, Xô nhựa 25kg',
    'CN,PS,TG,XN' => 'Can nhựa 30kg, Phuy sắt 200kg, Thùng giấy 20kg, Xô nhựa 25kg',
    'PS,TG'       => 'Phuy sắt 200kg, Thùng giấy 20kg',
    'BN,PS,CN'    => 'Bồn nhựa 1000kg, Thùng giấy 20kg, Can nhựa 30kg',
    'BN,CN,PS,TG' => 'Bồn nhựa 1000kg, Can nhựa 30kg, Phuy sắt 200kg, Thùng giấy 20kg'
];

foreach ($ma_sps as $i => $ma_sp) {
    // A. Làm sạch số tiền: Loại bỏ dấu chấm/phẩy tiền tệ VN
    $val_cu  = str_replace(['.', ','], '', $gia_cus[$i] ?? '0');
    $raw_cu  = (float)preg_replace('/[^0-9]/', '', $val_cu);

    $val_moi = str_replace(['.', ','], '', $gia_mois[$i] ?? '0');
    $raw_moi = (float)preg_replace('/[^0-9]/', '', $val_moi);
    
    // B. Xử lý Quy cách & Ép viết hoa chữ cái đầu tiên chuẩn tiếng Việt
    $qc_raw = strtoupper(trim($quy_cachs[$i] ?? ''));
    $qc_full = $mapping_quy_cach[$qc_raw] ?? $qc_raw;
    
    // 🌟 THAY ĐỔI TẠI ĐÂY: Thuật toán chỉ viết hoa chữ cái đầu tiên (Chuẩn UTF-8 cho tiếng Việt)
    if (!empty($qc_full)) {
        // 1. Chuyển toàn bộ chuỗi về chữ thường trước
        $qc_lower = mb_strtolower($qc_full, 'UTF-8');
        // 2. Tách chữ cái đầu tiên ra và ép viết HOA
        $first_char = mb_strtoupper(mb_substr($qc_lower, 0, 1, 'UTF-8'), 'UTF-8');
        // 3. Lấy phần còn lại của chuỗi chữ thường
        $remaining_chars = mb_substr($qc_lower, 1, null, 'UTF-8');
        // 4. Ghép lại với nhau để ra định dạng chuẩn (Ví dụ: "Bồn nhựa 1000kg")
        $qc_processed = $first_char . $remaining_chars;
    } else {
        $qc_processed = '';
    }
    // C. FIX LỖI MÃ BÁN: Kiểm tra nghiêm ngặt chuỗi từ Form gửi lên
    $ten_tu_form = isset($ma_bans[$i]) ? trim($ma_bans[$i]) : '';
    
    // Nếu Vũ nhập tên thương mại -> Lấy tên đó. Nếu để trống -> Lấy mã KT (ma_sp)
    $hien_thi_ten = ($ten_tu_form !== '') ? $ten_tu_form : $ma_sp;

    $row = [
        'MA_BAN'   => (string)$hien_thi_ten,
        'QUY_CACH' => (string)$qc_processed, // Dùng chuỗi đã được xử lý viết hoa đồng bộ
        'GIA_CU'   => ($raw_cu > 0) ? number_format($raw_cu, 0, ',', '.') : '-',
        'GIA_MOI'  => number_format($raw_moi, 0, ',', '.')
    ];

    // D. Phân loại theo giá cũ (Adjust) hay không (New)
    if ($raw_cu > 0) {
        $adjust_data[] = $row;
    } else {
        $new_quote_data[] = $row;
    }
}

// 3. CHỌN TEMPLATE DỰA TRÊN LOẠI XUẤT
if ($export_type === 'ADJUST') {
    $templatePath = 'templates/mau_dieu_chinh_gia.docx';
    $tableData = $adjust_data;
    $prefix = "Dieu_chinh_gia_";
} else {
    $templatePath = 'templates/mau_bao_gia_moi.docx';
    $tableData = $new_quote_data;
    $prefix = "Bao_gia_moi_";
}

if (!file_exists($templatePath)) {
    if (ob_get_length()) ob_end_clean();
    die("⚠️ Lỗi: Thiếu file mẫu Word tại thư mục templates.");
}

if (empty($tableData)) {
    if (ob_get_length()) ob_end_clean();
    die("⚠️ Không có sản phẩm nào thuộc nhóm " . ($export_type === 'ADJUST' ? "điều chỉnh" : "mới") . " để xuất.");
}

try {
    $template = new TemplateProcessor($templatePath);

    // Ngày tháng và Tên khách hàng
    $template->setValue('NGAY', "ngày " . date('d') . " tháng " . date('m') . " năm " . date('Y'));
    $template->setValue('TEN_KH', mb_strtoupper($ten_kh, 'UTF-8'));

    // Ghi chú thương mại N1 -> N6
    for ($i = 1; $i <= 6; $i++) {
        $val = $_POST["n$i"] ?? '';
        $val_word = str_replace(["\r\n", "\r", "\n"], '</w:t><w:br/><w:t>', htmlspecialchars($val));
        $template->setValue("N$i", $val_word);
    }

    // Đổ dữ liệu vào bảng (Sử dụng STT để nhân bản dòng)
    $finalTable = [];
    foreach ($tableData as $index => $item) {
        $item['STT'] = (string)($index + 1);
        $finalTable[] = $item;
    }
    $template->cloneRowAndSetValues('STT', $finalTable);

    // Hàm tạo tên file an toàn (không dấu)
    function safe_name($str) {
        $unicode = array('a'=>'á|à|ả|ã|ạ|ă|ắ|ặ|ằ|ẳ|ẵ|â|ấ|ầ|ẩ|ẫ|ậ','d'=>'đ','e'=>'é|è|ẻ|ẽ|ẹ|ê|ế|ề|ể|ễ|ệ','i'=>'í|ì|ỉ|ĩ|ị','o'=>'ó|ò|ỏ|õ|ọ|ô|ố|ồ|ổ|ỗ|ộ|ơ|ớ|ờ|ở|ỡ|ợ','u'=>'ú|ù|ủ|ũ|ụ|ư|ứ|ừ|ử|ữ|ự','y'=>'ý|ỳ|ỷ|ỹ|ỵ');
        foreach($unicode as $non=>$uni) $str = preg_replace("/($uni)/i", $non, $str);
        return str_replace(' ', '_', preg_replace('/[^a-zA-Z0-9\s_]/', '', $str));
    }

    $outputName = $prefix . safe_name($ten_kh) . "_" . date('dmY') . ".docx";

    // CLEAN BUFFER & XUẤT FILE
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $outputName . '"');
    $template->saveAs('php://output');
    exit;

} catch (Exception $e) {
    if (ob_get_length()) ob_end_clean();
    die("Lỗi hệ thống: " . $e->getMessage());
}