<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Tệp: print_export.php
 * Chức năng: Đổ dữ liệu động vào mẫu Word (Hỗ trợ 2 mẫu: Có giá & Không giá)
 */

require '../config.php';
require 'vendor/autoload.php'; // Đảm bảo đã cài phpoffice/phpword qua composer

use PhpOffice\PhpWord\TemplateProcessor;

$ma_phieu = trim($_GET['ma_phieu'] ?? '');
$type     = trim($_GET['type'] ?? 'xuat_kho'); // 'ban_hang' (Có giá) hoặc 'xuat_kho' (Không giá)

if (empty($ma_phieu)) {
    die("<script>alert('Lỗi: Không tìm thấy mã phiếu!'); window.close();</script>");
}

// 1. Truy vấn toàn bộ dòng sản phẩm thuộc mã phiếu này
$sql = "SELECT nk.*, d.ten_hang 
        FROM nhat_ky_xuat_kho nk
        LEFT JOIN danh_muc_thanh_pham d ON nk.ma_sp = d.ma_hang
        WHERE nk.ma_phieu = ?
        ORDER BY nk.id ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute([$ma_phieu]);
$danh_sach_hang = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($danh_sach_hang)) {
    die("<script>alert('Không tìm thấy dữ liệu phiếu xuất: " . htmlspecialchars($ma_phieu) . "'); window.close();</script>");
}

// Lấy thông tin chung từ dòng đầu tiên
$phieu_master = $danh_sach_hang[0];
$ngay_xuat_ts = strtotime($phieu_master['ngay_xuat']);

// 2. Lựa chọn Template Word phù hợp theo trường hợp
$template_file = ($type === 'ban_hang') ? 'template_ban_hang.docx' : 'template_xuat_kho.docx';

if (!file_exists($template_file)) {
    die("<script>alert('Lỗi: Không tìm thấy file template [{$template_file}] trên máy chủ!'); window.close();</script>");
}

// ❌ ĐOẠN CODE CŨ GÂY LỖI:
// function docSoTienVi($number) {
//     if ($number <= 0) return 'Không đồng';
//     $f = new NumberFormatter("vi", NumberFormatter::SPELLOUT);
//     return mb_ucfirst($f->format($number)) . ' đồng';
// }

// ✅ THAY BẰNG ĐOẠN CODE MỚI NÀY:
function docSoTienVi($number) {
    if ($number <= 0) return 'Không đồng';
    
    // Nếu máy chủ đã bật extension intl thì ưu tiên dùng NumberFormatter
    if (class_exists('NumberFormatter')) {
        $f = new NumberFormatter("vi", NumberFormatter::SPELLOUT);
        $text = $f->format($number);
        return mb_strtoupper(mb_substr($text, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($text, 1, null, 'UTF-8') . ' đồng';
    }

    // Dự phòng hàm thuần PHP đọc số tiền nếu chưa bật intl
    $chuso = array('không', 'một', 'hai', 'ba', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín');
    $ti = array('', 'nghìn', 'triệu', 'tỷ', 'nghìn tỷ', 'triệu tỷ');

    $docBaSo = function($so) use ($chuso) {
        $tram = floor($so / 100);
        $chuc = floor(($so % 100) / 10);
        $donvi = $so % 10;
        $str = '';

        if ($tram > 0 || $chuc > 0 || $donvi > 0) {
            if ($tram > 0) {
                $str .= $chuso[$tram] . ' trăm ';
            }
            if ($chuc > 1) {
                $str .= $chuso[$chuc] . ' mươi ';
                if ($donvi == 1) $str .= 'mốt ';
                elseif ($donvi == 5) $str .= 'lăm ';
                elseif ($donvi > 0) $str .= $chuso[$donvi] . ' ';
            } elseif ($chuc == 1) {
                $str .= 'mười ';
                if ($donvi == 5) $str .= 'lăm ';
                elseif ($donvi > 0) $str .= $chuso[$donvi] . ' ';
            } else {
                if ($tram > 0 && $donvi > 0) $str .= 'lẻ ';
                if ($donvi > 0) {
                    if ($donvi == 5 && $tram > 0) $str .= 'lăm ';
                    else $str .= $chuso[$donvi] . ' ';
                }
            }
        }
        return $str;
    };

    $number = round($number);
    $strNum = (string)$number;
    $len = strlen($strNum);
    $groups = array();

    while ($len > 0) {
        $take = $len >= 3 ? 3 : $len;
        $groups[] = (int)substr($strNum, -$take);
        $strNum = substr($strNum, 0, $len - $take);
        $len = strlen($strNum);
    }

    $res = '';
    for ($i = count($groups) - 1; $i >= 0; $i--) {
        $v = $groups[$i];
        if ($v > 0) {
            $res .= $docBaSo($v) . $ti[$i] . ' ';
        }
    }

    $res = trim($res);
    if (empty($res)) return 'Không đồng';

    return mb_strtoupper(mb_substr($res, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($res, 1, null, 'UTF-8') . ' đồng';
}

function mb_ucfirst($string, $encoding = 'UTF-8') {
    $firstChar = mb_substr($string, 0, 1, $encoding);
    $then = mb_substr($string, 1, null, $encoding);
    return mb_strtoupper($firstChar, $encoding) . $then;
}

try {
    // 3. Khởi tạo PhpWord TemplateProcessor
    $template = new TemplateProcessor($template_file);

    // 4. Đổ các thông tin đơn (Header / Master)
    $template->setValue('ngay',     date('d', $ngay_xuat_ts));
    $template->setValue('thang',    date('m', $ngay_xuat_ts));
    $template->setValue('nam',      date('Y', $ngay_xuat_ts));
    $template->setValue('so_phieu', $phieu_master['ma_phieu']);
    $template->setValue('ho_ten',   $phieu_master['khach_hang']);
    $template->setValue('dia_chi',  $phieu_master['dia_chi']);

    // 5. Đổ dữ liệu bảng động (Loop danh sách hàng hóa)
    $total_rows = count($danh_sach_hang);
    $template->cloneRow('stt', $total_rows);

    $tong_kg_toan_phieu   = 0;
    $tong_tien_toan_phieu = 0;

    foreach ($danh_sach_hang as $index => $row) {
        $i = $index + 1;
        $suffix = "#" . $i; // PhpWord gắn #1, #2... vào biến clone

        $kg      = (float)($row['khoi_luong_kg'] ?? 0);
        $don_gia = (float)($row['don_gia'] ?? 0);
        $thanhtien = $kg * $don_gia;

        $tong_kg_toan_phieu   += $kg;
        $tong_tien_toan_phieu += $thanhtien;

        $ten_hang_hien_thi = ($row['ten_hang'] ?: $row['ma_sp']) . " (Lô: " . $row['ma_lo'] . ")";

        $template->setValue("stt{$suffix}",      $i);
        $template->setValue("ma_so{$suffix}",    $row['ma_sp']);
        $template->setValue("ten_hang{$suffix}", $ten_hang_hien_thi);
        $template->setValue("dvt{$suffix}",      'KG');
        $template->setValue("sl{$suffix}",       number_format($kg, 2));

        // Nếu là phiếu Bán hàng -> Đổ thêm đơn giá & thành tiền từng dòng
        if ($type === 'ban_hang') {
            $template->setValue("don_gia{$suffix}",    number_format($don_gia, 0));
            $template->setValue("thanh_tien{$suffix}", number_format($thanhtien, 0));
        }
    }

    // Nếu là phiếu Bán hàng -> Đổ thêm Tổng tiền & Số tiền bằng chữ ở Footer
    if ($type === 'ban_hang') {
        $template->setValue('tong_tien', number_format($tong_tien_toan_phieu, 0));
        $template->setValue('tien_bang_chu', docSoTienVi($tong_tien_toan_phieu));
    }

    // 6. Xuất file về trình duyệt
    $prefix_file = ($type === 'ban_hang') ? "Hoa_Don_Ban_Hang_" : "Phieu_Xuat_Kho_";
    $file_out    = $prefix_file . $phieu_master['ma_phieu'] . ".docx";

    header("Content-Description: File Transfer");
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $file_out . '"');
    header('Content-Transfer-Encoding: binary');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');

    $template->saveAs('php://output');
    exit;

} catch (Exception $e) {
    die("Lỗi xuất file Word: " . $e->getMessage());
}