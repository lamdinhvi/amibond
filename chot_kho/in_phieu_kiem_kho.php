<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: in_phieu_kiem_kho.php
 * Chức năng: Giao diện Web hiển thị danh mục và lệnh in phiếu A4 cầm tay đi kiểm kho bãi - V2.0
 * Tối ưu: Tập trung phân hệ ghi hiện trường (Thêm cột Ghi chú & Đề xuất, ẩn số liệu máy tính)
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// Lấy kỳ chốt kho hiện tại (Tháng/Năm)
$thang_hien_tai = date('m/Y');

// Truy vấn danh sách nguyên liệu thô từ database để đổ vào biểu mẫu in
try {
    $sql = "SELECT ma_nl, ten_nl, don_vi_tinh FROM nguyen_lieu ORDER BY ma_nl ASC";
    $stmt = $pdo->query($sql);
    $nguyen_lieu_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Lỗi kết nối dữ liệu: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | In Phiếu Kiểm Kê Kho Bãi</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        /* CSS HIỂN THỊ TRÊN MÀN HÌNH MÁY TÍNH */
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #1e293b; }
        .main-content { margin-left: 260px; padding: 30px; }
        .print-preview-card { background: #fff; border-radius: 8px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); padding: 40px; margin-top: 20px; }
        
        /* Cấu trúc bảng in trên web */
        .table-print-form { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .table-print-form th { background-color: #0f172a !important; color: #ffffff !important; font-weight: 700; text-transform: uppercase; font-size: 11px; padding: 12px 6px; border: 1px solid #334155; text-align: center; }
        .table-print-form td { padding: 14px 6px; border: 1px solid #cbd5e1; font-size: 13px; color: #334155; vertical-align: middle; }
        
        /* Các ô khóa cứng lề để nhân viên ghi tay bằng bút mực */
        .col-write-hand { background-color: #f8fafc; width: 140px; border: 1px solid #0f172a !important; }
        .col-note-hand { background-color: #f8fafc; width: 180px; }
        .col-action-hand { background-color: #f8fafc; width: 180px; }
        .font-monospace-code { font-family: 'Courier New', Courier, monospace; font-weight: bold; }

        /* Khối chữ ký */
        .signature-section { width: 100%; margin-top: 50px; display: none; }

        /* ======================================================= */
        /* CSS ĐẶC BIỆT CHỈ KÍCH HOẠT KHI NHẤN LỆNH IN (CTRL + P) */
        /* ======================================================= */
        @media print {
            .sidebar-wrapper, 
            .main-sidebar, 
            #sidebar, 
            .no-print, 
            .btn-print-action,
            aside, 
            nav, 
            .sidebar { 
                display: none !important; 
                width: 0 !important;
                visibility: hidden !important;
            }

            @page {
                size: A4;
                margin: 12mm 10mm 12mm 10mm; /* Tối ưu lề để bảng rộng rãi dễ viết chữ */
            }

            body { 
                background: #ffffff !important; 
                color: #000000 !important; 
                font-family: 'Times New Roman', Times, serif !important; 
            }
            
            .main-content { 
                margin-left: 0 !important; 
                padding: 0 !important; 
                width: 100% !important; 
                position: absolute !important;
                left: 0 !important;
                top: 0 !important;
            }
            
            .print-preview-card { 
                border: none !important; 
                box-shadow: none !important; 
                padding: 0 !important; 
                background: transparent !important;
            }
            
            .table-print-form {
                margin-top: 15px !important;
                width: 100% !important;
            }
            .table-print-form th { 
                background-color: #f1f5f9 !important; 
                color: #000000 !important; 
                border: 1px solid #000000 !important; 
                font-size: 11px !important; 
                -webkit-print-color-adjust: exact; 
                print-color-adjust: exact;
            }
            .table-print-form td { 
                border: 1px solid #000000 !important; 
                font-size: 12.5px !important; 
                padding: 12px 4px !important; 
                color: #000000 !important; 
            }
            .col-write-hand, .col-note-hand, .col-action-hand { 
                background-color: #ffffff !important; 
            }
            
            .signature-section { 
                display: table !important; 
                width: 100% !important;
                margin-top: 40px !important;
                page-break-inside: avoid; 
            }
        }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center no-print bg-white p-3 rounded-3 border mb-3 shadow-sm">
            <div>
                <h5 class="fw-bold mb-1 text-dark">🖨️ PHÂN HỆ IN PHIẾU CÂN BÃI LỚN</h5>
                <small class="text-muted">Giao diện trang in A4 sạch, bảo mật thông tin tồn máy dành cho thủ kho hiện trường</small>
            </div>
            <div class="d-flex gap-2">
                <button onclick="window.print();" class="btn btn-danger fw-bold px-4 rounded-3 shadow-sm">
                    <i class="bi bi-printer-fill me-2"></i> LỆNH IN PHIẾU GIẤY (A4)
                </button>
                <a href="phieu_kiem_kho.php" class="btn btn-light border fw-semibold rounded-3 px-3">
                    Quay lại kho
                </a>
            </div>
        </div>

        <div class="print-preview-card">
            <table style="width: 100%; border: none; margin-bottom: 20px;">
                <tr>
                    <td style="text-align: left; border: none; padding: 0;">
                        <h5 style="margin: 0; font-weight: bold; text-transform: uppercase; font-size: 15px;">CÔNG TY TNHH AMIBOND</h5>
                        <small style="color: #64748b; font-style: italic; font-size: 12px;">Phòng Kế Hoạch Vật Tư & Sản Xuất</small>
                    </td>
                    <td style="text-align: right; border: none; padding: 0; font-style: italic; font-size: 12px; color: #64748b;">
                        Mẫu: PKK-01/AMIBOND<br>
                        Kỳ kiểm kê: Tháng <?= $thang_hien_tai ?>
                    </td>
                </tr>
            </table>

            <div class="text-center my-4">
                <h3 style="font-weight: bold; margin-bottom: 5px; text-transform: uppercase; font-size: 21px;">PHIẾU GHI NHẬN KIỂM KÊ THỰC TẾ KHO</h3>
                <p style="font-style: italic; font-size: 13.5px; margin: 0;">Ngày lập phiếu: Ngày ...... tháng ...... năm 2026</p>
            </div>

            <table style="width: 100%; border: none; margin-bottom: 15px; font-size: 13.5px;">
                <tr>
                    <td style="width: 50%; border: none; padding: 4px 0;">- Nhân viên thực hiện cân bãi: ..............................................................</td>
                    <td style="width: 50%; border: none; padding: 4px 0;">- Thành viên ban giám sát: .............................................................</td>
                </tr>
                <tr>
                    <td colspan="2" style="border: none; padding: 4px 0;">- Vị trí tác nghiệp: Kho nguyên liệu thô / Phụ gia hóa chất phân xưởng nhà máy AMIBOND.</td>
                </tr>
            </table>

            <table class="table-print-form">
                <thead>
                    <tr>
                        <th style="width: 45px;">STT</th>
                        <th style="width: 110px;">Mã Nguyên Liệu</th>
                        <th style="text-align: left; padding-left: 8px;">Tên Gọi Hóa Chất / Nguyên Vật Tư</th>
                        <th style="width: 65px;">ĐVT</th>
                        <th class="col-write-hand" style="color: #000; font-weight: bold;">TỒN THỰC TẾ<br><small style="font-size: 9px; font-weight: bold;">(GHI SỐ TỊNH)</small></th>
                        <th class="col-note-hand" style="color: #000; font-weight: bold;">GHI CHÚ<br><small style="font-size: 9px; font-weight: bold;">(HẠN DÙNG/TÌNH TRẠNG/VỊ TRÍ)</small></th>
                        <th class="col-action-hand" style="color: #000; font-weight: bold;">ĐỀ XUẤT XỬ LÝ<br><small style="font-size: 9px; font-weight: bold;">(HỦY/ĐỔI/LƯU KHO)</small></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($nguyen_lieu_list)): ?>
                        <tr>
                            <td colspan="7" class="text-center p-4">Không có hóa chất nguyên liệu nào trong danh mục hiện hành.</td>
                        </tr>
                    <?php else: foreach ($nguyen_lieu_list as $index => $row): ?>
                        <tr>
                            <td class="text-center text-muted" style="font-size: 12px;"><?= $index + 1 ?></td>
                            <td class="text-center font-monospace-code text-primary" style="font-size: 13.5px;"><?= $row['ma_nl'] ?></td>
                            <td style="text-align: left; padding-left: 8px; font-weight: 500;"><?= htmlspecialchars($row['ten_nl']) ?></td>
                            <td class="text-center"><span class="badge bg-light text-dark border fw-normal" style="font-size: 11.5px;"><?= $row['don_vi_tinh'] ?></span></td>
                            <td class="col-write-hand"></td>
                            <td class="col-note-hand"></td>
                            <td class="col-action-hand"></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    
                    <tr>
                        <td class="text-center text-muted" style="font-size: 12px;"><?= count($nguyen_lieu_list) + 1 ?></td>
                        <td></td>
                        <td style="font-style: italic; color: #94a3b8; font-size: 12px; padding-left: 8px;">(Phát sinh bãi cố hữu 01)</td>
                        <td></td>
                        <td class="col-write-hand"></td>
                        <td class="col-note-hand"></td>
                        <td class="col-action-hand"></td>
                    </tr>
                    <tr>
                        <td class="text-center text-muted" style="font-size: 12px;"><?= count($nguyen_lieu_list) + 2 ?></td>
                        <td></td>
                        <td style="font-style: italic; color: #94a3b8; font-size: 12px; padding-left: 8px;">(Phát sinh bãi cố hữu 02)</td>
                        <td></td>
                        <td class="col-write-hand"></td>
                        <td class="col-note-hand"></td>
                        <td class="col-action-hand"></td>
                    </tr>
                </tbody>
            </table>

            <table class="signature-section" style="border: none;">
                <tr>
                    <td style="text-align: center; border: none; width: 33.33%;">
                        <p style="font-weight: bold; margin-bottom: 65px;">Người Lập Phiếu</p>
                        <p style="font-style: italic; color: #475569; font-size: 13px;">(Ký, ghi rõ họ tên)</p>
                    </td>
                    <td style="text-align: center; border: none; width: 33.33%;">
                        <p style="font-weight: bold; margin-bottom: 65px;">Thủ Kho Kiểm Kê</p>
                        <p style="font-style: italic; color: #475569; font-size: 13px;">(Ký, ghi nhận cân bãi thực tế)</p>
                    </td>
                    <td style="text-align: center; border: none; width: 33.33%;">
                        <p style="font-weight: bold; margin-bottom: 65px;">Ban Giám Đốc Phê Duyệt</p>
                        <p style="font-weight: bold; color: #000; font-size: 14px; text-decoration: underline;">Đặng Anh Vũ</p>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>