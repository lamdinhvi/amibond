<?php 
require 'config.php'; 

// Lấy danh sách nguyên liệu và trạng thái kho
$sql_inventory = "SELECT ma_nl, ten_nl, gia_nl, don_vi_tinh, so_luong_ton, ton_kho_toi_thieu 
                  FROM nguyen_lieu 
                  WHERE ngay_ap_dung = (
                      SELECT MAX(n2.ngay_ap_dung) 
                      FROM nguyen_lieu n2 
                      WHERE n2.ma_nl = nguyen_lieu.ma_nl AND n2.ngay_ap_dung <= CURDATE()
                  )";
$inventory = $pdo->query($sql_inventory)->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Quản lý Kho AMIBOND - Xuất Nhập Tồn</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        body { background-color: #f4f7f6; }
        .card { border: none; border-radius: 12px; }
        .table-vcenter td, .table-vcenter th { vertical-align: middle; }
        .low-stock { background-color: #fff3f3 !important; border-left: 4px solid #dc3545 !important; }
        .badge-stock { width: 80px; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm mb-4">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php"><i class="bi bi-droplet-half"></i> AMIBOND ERP</a>
        <div class="ms-auto">
            <a href="index.php" class="btn btn-light btn-sm fw-bold me-2">Trang chủ</a>
            <a href="input.php" class="btn btn-outline-light btn-sm fw-bold">Quản lý Giá</a>
        </div>
    </div>
</nav>

<div class="container pb-5">
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-dark text-white py-3">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-arrow-left-right me-2"></i>CẬP NHẬT GIAO DỊCH KHO</h5>
                </div>
                <div class="card-body p-4">
                    <form action="process_stock.php" method="POST" class="row g-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label fw-bold small text-uppercase">Chọn Nguyên Liệu</label>
                            <select name="ma_nl" class="form-select select2" required>
                                <option value="">-- Tìm mã nguyên liệu --</option>
                                <?php foreach($inventory as $item): ?>
                                    <option value="<?= $item['ma_nl'] ?>">
                                        <?= $item['ma_nl'] ?> - <?= $item['ten_nl'] ?> (Tồn: <?= $item['so_luong_ton'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-bold small text-uppercase">Loại Giao Dịch</label>
                            <select name="loai_giao_dich" class="form-select fw-bold text-primary">
                                <option value="NHAP">NHẬP KHO (+)</option>
                                <option value="XUAT">XUẤT KHO (-)</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-bold small text-uppercase">Số Lượng</label>
                            <input type="number" step="0.01" name="so_luong" class="form-control" placeholder="0.00" required>
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-primary w-100 fw-bold py-2 shadow-sm">
                                <i class="bi bi-check-circle me-1"></i> XÁC NHẬN GIAO DỊCH
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-secondary text-uppercase">Trạng Thái Kho Hiện Tại</h6>
                    <span class="badge bg-danger">Cảnh báo tồn kho thấp</span>
                </div>
                <div class="card-body p-0">
                    <table class="table table-hover table-vcenter mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th class="ps-3">Mã NL</th>
                                <th>Tên Nguyên Liệu</th>
                                <th class="text-end">Hiện Tồn</th>
                                <th class="text-center">ĐVT</th>
                                <th class="text-center">Trạng Thái</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($inventory as $row): 
                                $is_low = ($row['so_luong_ton'] <= $row['ton_kho_toi_thieu']);
                            ?>
                            <tr class="<?= $is_low ? 'low-stock' : '' ?>">
                                <td class="ps-3 fw-bold text-primary"><?= $row['ma_nl'] ?></td>
                                <td><?= $row['ten_nl'] ?></td>
                                <td class="text-end fw-bold"><?= number_format($row['so_luong_ton'], 2, ',', '.') ?></td>
                                <td class="text-center text-muted small"><?= $row['don_vi_tinh'] ?></td>
                                <td class="text-center">
                                    <?php if($is_low): ?>
                                        <span class="badge bg-danger rounded-pill badge-stock">Sắp hết</span>
                                    <?php else: ?>
                                        <span class="badge bg-success rounded-pill badge-stock">Đủ hàng</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white py-3 border-bottom">
                    <h6 class="mb-0 fw-bold text-secondary text-uppercase">Nhật Ký Gần Đây</h6>
                </div>
                <div class="card-body p-0">
                    <ul class="list-group list-group-flush">
                        <?php
                        $sql_log = "SELECT n.*, nl.ten_nl 
                                    FROM nhat_ky_kho n 
                                    JOIN nguyen_lieu nl ON n.ma_nl = nl.ma_nl 
                                    GROUP BY n.id
                                    ORDER BY n.ngay_thuc_hien DESC LIMIT 6";
                        $logs = $pdo->query($sql_log)->fetchAll();
                        foreach($logs as $log):
                            $is_nhap = ($log['loai_giao_dich'] == 'NHAP');
                        ?>
                        <li class="list-group-item px-3 py-3 border-0 border-bottom">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="fw-bold small"><?= $log['ma_nl'] ?> - <?= $log['ten_nl'] ?></div>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?= date('d/m/Y H:i', strtotime($log['ngay_thuc_hien'])) ?></div>
                                </div>
                                <span class="badge <?= $is_nhap ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?> border">
                                    <?= $is_nhap ? '+' : '-' ?> <?= number_format($log['so_luong'], 1) ?>
                                </span>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="card-footer bg-light text-center py-2 small">
                    <a href="log_detail.php" class="text-decoration-none">Xem tất cả lịch sử kho <i class="bi bi-chevron-right"></i></a>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>