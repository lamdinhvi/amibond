<?php 

require '../config.php';
$ma_kh = $_GET['ma_kh'];

// 1. Lấy thông tin chung
$stmt = $pdo->prepare("SELECT * FROM danh_muc_khach_hang WHERE ma_kh = ?");
$stmt->execute([$ma_kh]);
$customer = $stmt->fetch();

// 2. Lấy danh sách người liên hệ (Từ bảng con đã tách)
$stmt = $pdo->prepare("SELECT * FROM khach_hang_lien_he WHERE ma_kh = ?");
$stmt->execute([$ma_kh]);
$contacts = $stmt->fetchAll();

// 3. Lấy danh sách địa chỉ giao hàng (Từ bảng con đã tách)
$stmt = $pdo->prepare("SELECT * FROM khach_hang_dia_chi WHERE ma_kh = ?");
$stmt->execute([$ma_kh]);
$addresses = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <title>Hồ sơ: <?= $customer['ten_khach_hang'] ?></title>
    <?php include '../head_assets.php'; ?>
</head>
<body>
<?php include '../sidebar.php'; ?>

<div class="main-content">
    <div class="d-flex justify-content-between align-items-start mb-4">
        <div>
            <h3 class="fw-bold mb-0"><?= $customer['ten_khach_hang'] ?></h3>
            <span class="badge <?= $customer['loai_kh'] == 'CHINH_THUC' ? 'bg-success' : 'bg-warning' ?> rounded-pill">
                <?= $customer['loai_kh'] ?>
            </span>
        </div>
        <div class="btn-group">
            <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalAddContact"><i class="bi bi-person-plus"></i> Thêm liên hệ</button>
            <button class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#modalAddAddress"><i class="bi bi-geo-alt"></i> Thêm kho</button>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-md-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">DANH SÁCH NGƯỜI LIÊN HỆ</div>
                <div class="card-body">
                    <table class="table small">
                        <thead><tr><th>Họ tên</th><th>Chức vụ</th><th>SĐT</th></tr></thead>
                        <tbody>
                            <?php foreach($contacts as $ct): ?>
                            <tr>
                                <td><?= $ct['ho_ten'] ?></td>
                                <td><span class="badge bg-light text-dark border"><?= $ct['chuc_vu'] ?></span></td>
                                <td><?= $ct['so_dien_thoai'] ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">ĐỊA CHỈ GIAO HÀNG (KHO)</div>
                <div class="card-body">
                    <?php foreach($addresses as $addr): ?>
                    <div class="border-bottom py-2">
                        <div class="fw-bold text-primary"><?= $addr['ten_kho_nhanh'] ?></div>
                        <small class="text-muted"><?= $addr['dia_chi_chi_tiet'] ?></small>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>