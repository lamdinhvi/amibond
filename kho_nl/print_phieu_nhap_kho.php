<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Tên tệp: print_phieu_nhap_kho.php (V7.3 - Đồng bộ theo mẫu chuẩn Bộ Tài Chính)
 * Tính năng: Biểu mẫu in phiếu nhập kho có cột đơn giá, thành tiền và dòng tổng tiền bằng chữ.
 */
require '../config.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>In Phiếu Nhập Kho Vật Tư - AMIBOND</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #fff; font-family: "Times New Roman", Times, serif; color: #000; font-size: 14px; }
        .print-container { max-width: 850px; margin: 0 auto; padding: 10px 20px; }
        
        /* Khối thông tin đơn vị góc trên bên trái */
        .company-block { font-size: 13px; line-height: 1.4; }
        
        /* Khối mẫu số và định khoản góc trên bên phải */
        .accounting-block { font-size: 12px; line-height: 1.4; text-align: right; }
        .accounting-line { display: flex; justify-content: flex-end; align-items: flex-end; margin-top: 1px; }
        .accounting-line span:first-child { width: 35px; display: inline-block; text-align: left; }
        
        /* Tiêu đề chính giữa */
        .form-title { font-size: 20px; font-weight: bold; text-align: center; margin-top: 5px; margin-bottom: 1px; letter-spacing: 1px; }
        .form-subtitle { text-align: center; font-style: italic; font-size: 12px; margin-bottom: 12px; }
        
        /* Hệ thống dòng chấm ghi chép tay - ĐÃ THU NHỎ CHIỀU CAO */
        .dot-leader { border-bottom: 1px dotted #000; display: inline-block; flex-grow: 1; min-height: 16px; margin-left: 5px; }
        .flex-row-info { display: flex; align-items: flex-end; margin-bottom: 4px; width: 100%; }
        
        /* Cấu trúc bảng chuẩn mẫu - ĐÃ GIẢM PADDING & CHIỀU CAO ĐỂ Ô NHỎ LẠI */
        .table-data { border-collapse: collapse; width: 100%; margin-top: 8px; margin-bottom: 8px; }
        .table-data th, .table-data td { border: 1px solid #000 !important; padding: 4px 3px; text-align: center; font-size: 13px; }
        .table-data th { font-weight: bold; background-color: #f2f2f2 !important; }
        .table-data .sub-header th { font-weight: normal; font-style: italic; font-size: 11px; text-transform: none; padding: 1px; }
        
        /* Khối chữ ký cố định nằm ngang phẳng - ĐÃ THU GỌN KHOẢNG TRỐNG KÝ */
        .signature-container { 
            display: flex !important; 
            flex-direction: row !important; 
            justify-content: space-between; 
            margin-top: 15px; 
            width: 100%;
        }
        .signature-col { 
            width: 25% !important; 
            text-align: center; 
        }
        .signature-title { font-weight: bold; font-size: 13px; margin-bottom: 45px; }
        
        @media print {
            .no-print { display: none !important; }
            body { margin: 0; padding: 0; }
            .print-container { width: 100%; max-width: 100%; padding: 5px 10px; }
            .table-data th { background-color: #f2f2f2 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .signature-container { display: flex !important; flex-direction: row !important; }
            .signature-col { width: 25% !important; }
        }
    </style>
</head>
<body>

    <div class="container-fluid no-print bg-light p-3 border-bottom text-end">
        <a href="quan_ly_nguyen_lieu.php" class="btn btn-sm btn-outline-secondary me-2 fw-bold">
            <i class="bi bi-arrow-left"></i> Quay lại quản lý kho
        </a>
        <button onclick="window.print()" class="btn btn-sm btn-success fw-bold px-4">
            <i class="bi bi-printer-fill"></i> BẤM ĐỂ IN PHIẾU GIẤY
        </button>
    </div>

    <div class="print-container">
        <div class="row align-items-start">
            <div class="col-6 company-block">
                <div class="flex-row-info mb-1">
                    <span>Đơn vị:</span><span class="dot-leader fw-bold">CÔNG TY TNHH AMIBOND</span>
                </div>
                <div class="flex-row-info mb-0">
                    <span>Bộ phận:</span><span class="dot-leader">Kho Nguyên Liệu Thô (Mỹ Hạnh, Tây Ninh)</span>
                </div>
            </div>
            <div class="col-6 accounting-block">
                <div style="font-weight: bold;">Mẫu số: 01 - VT</div>
                <div style="font-style: italic; font-size: 11px;">(Ban hành theo Thông tư số 200/2014/TT-BTC<br>ngày 22/12/2014 của Bộ trưởng Bộ Tài chính)</div>
                <div class="accounting-line">
                    <span>Số:</span><span class="dot-leader" style="width: 120px; flex-grow: 0;"></span>
                </div>
                <div class="accounting-line">
                    <span>Nợ:</span><span class="dot-leader" style="width: 120px; flex-grow: 0;"></span>
                </div>
                <div class="accounting-line">
                    <span>Có:</span><span class="dot-leader" style="width: 120px; flex-grow: 0;"></span>
                </div>
            </div>
        </div>

        <div class="form-title">PHIẾU NHẬP KHO</div>
        <div class="form-subtitle">Ngày ...... tháng ...... năm 2026</div>

        <div class="row">
            <div class="col-12">
                <div class="flex-row-info">
                    <span>- Họ và tên người giao hàng:</span>
                    <span class="dot-leader"></span>
                </div>
            </div>
            <div class="col-12">
                <div class="flex-row-info">
                    <span>- Theo chứng từ / Hóa đơn số:</span>
                    <span class="dot-leader" style="max-width: 250px;"></span>
                    <span class="ms-2">ngày ...... tháng ...... năm 2026 của</span>
                    <span class="dot-leader"></span>
                </div>
            </div>
            <div class="col-12">
                <div class="flex-row-info">
                    <span>- Nhập tại kho:</span>
                    <span class="dot-leader fw-bold">Kho Nguyên Liệu Thô AMIBOND</span>
                    <span class="ms-2">Địa điểm:</span>
                    <span class="dot-leader">KCN Nam Thuận, xã Mỹ Hạnh, Tây Ninh</span>
                </div>
            </div>
        </div>

        <table class="table-data">
            <thead>
                <tr>
                    <th rowspan="2" style="width: 5%;">Số thứ tự</th>
                    <th rowspan="2" style="width: 32%;">Tên, nhãn hiệu, quy cách, phẩm chất vật tư, dụng cụ, sản phẩm, hàng hóa</th>
                    <th rowspan="2" style="width: 10%;">Mã số</th>
                    <th rowspan="2" style="width: 8%;">Đơn vị tính</th>
                    <th colspan="2" style="width: 20%;">Số lượng</th>
                    <th rowspan="2" style="width: 11%;">Đơn giá</th>
                    <th rowspan="2" style="width: 14%;">Thành tiền</th>
                </tr>
                <tr class="sub-header">
                    <th>Theo chứng từ</th>
                    <th>Thực nhập</th>
                </tr>
                <tr class="sub-header" style="background-color: #fafafa;">
                    <th>A</th>
                    <th>B</th>
                    <th>C</th>
                    <th>D</th>
                    <th>1</th>
                    <th>2</th>
                    <th>3</th>
                    <th>4</th>
                </tr>
            </thead>
            <tbody>
                <?php for($i = 1; $i <= 3; $i++): ?>
                <tr>
                    <td><?= $i == 1 ? '1' : ($i == 2 ? '2' : '3') ?></td>
                    <td style="height: 30px; text-align: left;"></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
                <?php endfor; ?>
                
                <tr style="font-weight: bold;">
                    <td></td>
                    <td>CỘNG</td>
                    <td>x</td>
                    <td>x</td>
                    <td>x</td>
                    <td></td>
                    <td>x</td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <div class="row">
            <div class="col-12">
                <div class="flex-row-info">
                    <span>- Tổng số tiền (Viết bằng chữ):</span>
                    <span class="dot-leader" style="font-style: italic;"></span>
                </div>
            </div>
            <div class="col-12">
                <div class="flex-row-info">
                    <span>- Số chứng từ gốc kèm theo:</span>
                    <span class="dot-leader"></span>
                </div>
            </div>
        </div>

        <div class="row text-end mt-2">
            <div class="col-12 small" style="font-style: italic; padding-right: 30px;">
                Ngày ...... tháng ...... năm 2026
            </div>
        </div>
        <div class="signature-container">
            <div class="signature-col">
                <div class="signature-title">Người lập phiếu</div>
                <div class="small text-muted" style="font-style: italic; font-size: 12px;">(Ký, họ tên)</div>
            </div>
            <div class="signature-col">
                <div class="signature-title">Người giao hàng</div>
                <div class="small text-muted" style="font-style: italic; font-size: 12px;">(Ký, họ tên)</div>
            </div>
            <div class="signature-col">
                <div class="signature-title">Thủ kho</div>
                <div class="small text-muted" style="font-style: italic; font-size: 12px;">(Ký, họ tên)</div>
            </div>
            <div class="signature-col">
                <div class="signature-title">Kế toán trưởng</div>
                <div class="small text-muted" style="font-style: italic; font-size: 12px;">(Hoặc bộ phận có nhu cầu nhập)<br>(Ký, họ tên)</div>
            </div>
        </div>
    </div>

</body>
</html>