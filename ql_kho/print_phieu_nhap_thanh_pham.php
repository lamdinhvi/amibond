<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Tên tệp: print_phieu_nhap_thanh_pham.php (Mẫu số 01-VT - Thông tư 200)
 * Tính năng: Phiếu in nhập kho thành phẩm thương mại sau khi đóng gói từ xưởng nấu.
 */
require '../config.php';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>In Phiếu Nhập Kho Thành Phẩm - AMIBOND</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #fff; font-family: "Times New Roman", Times, serif; color: #000; font-size: 14px; }
        .print-container { max-width: 850px; margin: 0 auto; padding: 10px 20px; }
        .company-block { font-size: 13px; line-height: 1.4; }
        .accounting-block { font-size: 12px; line-height: 1.4; text-align: right; }
        .accounting-line { display: flex; justify-content: flex-end; align-items: flex-end; margin-top: 1px; }
        .accounting-line span:first-child { width: 35px; display: inline-block; text-align: left; }
        .form-title { font-size: 20px; font-weight: bold; text-align: center; margin-top: 5px; margin-bottom: 1px; letter-spacing: 1px; }
        .form-subtitle { text-align: center; font-style: italic; font-size: 12px; margin-bottom: 12px; }
        .dot-leader { border-bottom: 1px dotted #000; display: inline-block; flex-grow: 1; min-height: 16px; margin-left: 5px; }
        .flex-row-info { display: flex; align-items: flex-end; margin-bottom: 4px; width: 100%; }
        .table-data { border-collapse: collapse; width: 100%; margin-top: 8px; margin-bottom: 8px; }
        .table-data th, .table-data td { border: 1px solid #000 !important; padding: 4px 3px; text-align: center; font-size: 13px; }
        .table-data th { font-weight: bold; background-color: #f2f2f2 !important; }
        .table-data .sub-header th { font-weight: normal; font-style: italic; font-size: 11px; text-transform: none; padding: 1px; }
        .signature-container { display: flex !important; flex-direction: row !important; justify-content: space-between; margin-top: 15px; width: 100%; }
        .signature-col { width: 25% !important; text-align: center; float: left; }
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
        <a href="manage_inventory.php" class="btn btn-sm btn-outline-secondary me-2 fw-bold">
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
                    <span>Bộ phận:</span><span class="dot-leader">Kho Thành Phẩm Thương Mại</span>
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

        <div class="form-title">PHIẾU NHẬP KHO THÀNH PHẨM</div>
        <div class="form-subtitle">Ngày ...... tháng ...... năm 2026</div>

        <div class="row">
            <div class="col-12">
                <div class="flex-row-info">
                    <span>- Họ và tên người giao thành phẩm (Tổ trưởng xưởng):</span>
                    <span class="dot-leader"></span>
                </div>
            </div>
            <div class="col-12">
                <div class="flex-row-info">
                    <span>- Theo Lệnh sản xuất / Lô nấu số:</span>
                    <span class="dot-leader" style="max-width: 250px;"></span>
                    <span class="ms-2">ngày ...... tháng ...... năm 2026 của nhà máy</span>
                </div>
            </div>
            <div class="col-12">
                <div class="flex-row-info">
                    <span>- Nhập tại kho:</span>
                    <span class="dot-leader fw-bold">Kho Thành Phẩm AMIBOND</span>
                    <span class="ms-2">Địa điểm:</span>
                    <span class="dot-leader">Lô H8-H9 KCN Nam Thuận, Mỹ Hạnh, Tây Ninh</span>
                </div>
            </div>
        </div>

        <table class="table-data">
            <thead>
                <tr>
                    <th rowspan="2" style="width: 5%;">STT</th>
                    <th rowspan="2" style="width: 35%;">Tên, nhãn hiệu, quy cách đóng gói thành phẩm thương mại</th>
                    <th rowspan="2" style="width: 12%;">Mã số sản phẩm</th>
                    <th rowspan="2" style="width: 10%;">ĐVT</th>
                    <th colspan="2" style="width: 20%;">Số lượng kiện</th>
                    <th rowspan="2" style="width: 18%;">Trọng lượng quy đổi<br><small style="font-weight:bold; text-transform:none;">(Tổng số kg tịnh)</small></th>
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
                </tr>
            </thead>
            <tbody>
                <?php for($i = 1; $i <= 3; $i++): ?>
                <tr>
                    <td><?= $i ?></td>
                    <td style="height: 28px; text-align: left;"></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
                <?php endfor; ?>
                <tr style="font-weight: bold;">
                    <td></td>
                    <td>TỔNG CỘNG:</td>
                    <td>x</td>
                    <td>x</td>
                    <td>x</td>
                    <td></td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <div class="row">
            <div class="col-12">
                <div class="flex-row-info">
                    <span>- Tổng số tiền bằng chữ (Nếu có hạch toán giá thành):</span>
                    <span class="dot-leader" style="font-style: italic;"></span>
                </div>
            </div>
            <div class="col-12">
                <div class="flex-row-info">
                    <span>- Số chứng từ bàn giao xưởng kèm theo:</span>
                    <span class="dot-leader"></span>
                </div>
            </div>
        </div>

        <div class="row text-end mt-1">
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
                <div class="signature-title">Thủ kho tiếp nhận</div>
                <div class="small text-muted" style="font-style: italic; font-size: 12px;">(Ký, ghi rõ số kiện)</div>
            </div>
        </div>
    </div>

</body>
</html>