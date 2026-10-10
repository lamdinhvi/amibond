<?php include '../config.php'; ?>
<!DOCTYPE html>
<html>
<head>
    <title>Import Dữ Liệu Khách Hàng - AMIBOND</title>
    <?php include '../head_assets.php'; ?>
</head>
<body>
<?php include '../sidebar.php'; ?>
<div class="main-content">
    <h4 class="fw-bold mb-4">IMPORT DANH SÁCH KHÁCH HÀNG TỪ EXCEL</h4>
    
    <div class="card shadow-sm border-0">
        <div class="card-body p-5 text-center">
            <form action="process_import.php" method="POST" enctype="multipart/form-data">
                <div class="mb-4">
                    <i class="bi bi-file-earmark-excel text-success" style="font-size: 3rem;"></i>
                    <p class="mt-2 text-muted">Chọn file Excel (.xlsx) có cấu trúc danh sách khách hàng</p>
                </div>
                <input type="file" name="excel_file" class="form-control mb-3" accept=".xlsx, .xls, .csv" required>
                <button type="submit" name="import" class="btn btn-success px-5 fw-bold">
                    TẢI LÊN VÀ XỬ LÝ DỮ LIỆU
                </button>
            </form>
        </div>
    </div>
</div>
</body>
</html>