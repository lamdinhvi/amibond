<?php 
require '../config.php';
require 'functions_customer.php';

// 1. XỬ LÝ LỌC DỮ LIỆU
$filter_nv = $_GET['nv'] ?? '';
$filter_source = $_GET['source'] ?? '';

$sql = "SELECT k.*, 
        (SELECT COUNT(DISTINCT ngay_cap_nhat) FROM lich_su_gia_khach_hang WHERE ma_kh = k.ma_kh) as so_lan_tuong_tac,
        (SELECT MAX(ngay_cap_nhat) FROM lich_su_gia_khach_hang WHERE ma_kh = k.ma_kh) as ngay_bao_gia_cuoi
        FROM danh_muc_khach_hang k 
        WHERE k.loai_kh = 'TIEM_NANG'";

if($filter_nv) $sql .= " AND k.nvbh = " . $pdo->quote($filter_nv);
if($filter_source) $sql .= " AND k.nguon_kh = " . $pdo->quote($filter_source);

$sql .= " ORDER BY so_lan_tuong_tac DESC, ngay_bao_gia_cuoi DESC";

$leads = $pdo->query($sql)->fetchAll();
$sales_team = $pdo->query("SELECT DISTINCT nvbh FROM danh_muc_khach_hang WHERE nvbh IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <title>AMIBOND | Quản lý khách tiềm năng</title>
    <?php include '../head_assets.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        :root { --ami-primary: #2563eb; --ami-bg: #f1f5f9; }
        body { background-color: var(--ami-bg); font-family: 'Inter', sans-serif; }
        .main-content { margin-left: 260px; transition: 0.3s; }
        .lead-card { border: none; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.02); background: #fff; }
        
        /* Chỉ số nhiệt độ */
        .temp-badge { padding: 6px 12px; border-radius: 10px; font-weight: 800; font-size: 10px; text-transform: uppercase; }
        .hot { background: #fee2e2; color: #ef4444; border: 1px solid #fecaca; }
        .warm { background: #fef3c7; color: #d97706; border: 1px solid #fde68a; }
        .cold { background: #f1f5f9; color: #64748b; border: 1px solid #e2e8f0; }
        
        .avatar-ami { width: 48px; height: 48px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-weight: 800; background: #e0e7ff; color: #4338ca; }
        .table thead th { background: #f8fafc; color: #475569; font-weight: 700; font-size: 0.75rem; border: none; padding: 18px; }
        .filter-select { border-radius: 12px; border: 1px solid #e2e8f0; font-size: 0.85rem; padding: 8px 15px; }
    </style>
</head>
<body>
<?php include '../sidebar.php'; ?>

<div class="main-content p-4">
    <div class="row align-items-center mb-4 g-3">
        <div class="col-lg-4">
            <h3 class="fw-bold text-dark mb-1">🎯 Khách Tiềm Năng</h3>
            <p class="text-muted small mb-0">Chăm sóc Lead để chuyển đổi đơn hàng</p>
        </div>
        <div class="col-lg-5">
            <form class="d-flex gap-2 justify-content-lg-end">
                <select name="nv" class="form-select filter-select w-auto" onchange="this.form.submit()">
                    <option value="">-- Tất cả Sale --</option>
                    <?php foreach($sales_team as $name): ?>
                        <option value="<?= $name ?>" <?= $filter_nv == $name ? 'selected' : '' ?>><?= $name ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="source" class="form-select filter-select w-auto" onchange="this.form.submit()">
                    <option value="">-- Tất cả Nguồn --</option>
                    <option value="Website" <?= $filter_source == 'Website' ? 'selected' : '' ?>>Website</option>
                    <option value="Google Ads" <?= $filter_source == 'Google Ads' ? 'selected' : '' ?>>Google Ads</option>
                    <option value="Facebook" <?= $filter_source == 'Facebook' ? 'selected' : '' ?>>Facebook</option>
                </select>
            </form>
        </div>
        <div class="col-lg-3 text-end">
            <a href="add_customer.php?type=TIEM_NANG" class="btn btn-primary rounded-pill px-4 fw-bold shadow-sm">
                <i class="bi bi-plus-circle me-2"></i> THÊM LEAD MỚI
            </a>
        </div>
    </div>

    <div class="card lead-card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-4">THÔNG TIN ĐỐI TÁC</th>
                            <th>SALE PHỤ TRÁCH</th>
                            <th>LỊCH SỬ GIÁ</th>
                            <th>TIỀM NĂNG</th>
                            <th class="text-end pe-4">HÀNH ĐỘNG</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($leads as $l): 
                            $count = (int)$l['so_lan_tuong_tac'];
                            $temp = ($count >= 3) ? 'hot' : (($count >= 1) ? 'warm' : 'cold');
                            $tempText = ($count >= 3) ? 'Chốt ngay' : (($count >= 1) ? 'Đang chăm' : 'Mới');
                        ?>
                        <tr>
                            <td class="ps-4">
                                <div class="d-flex align-items-center">
                                    <div class="avatar-ami me-3"><?= mb_substr($l['ten_khach_hang'], 0, 1) ?></div>
                                    <div>
                                        <div class="fw-bold text-dark fs-6"><?= htmlspecialchars($l['ten_khach_hang']) ?></div>
                                        <div class="small text-muted"><i class="bi bi-geo-alt me-1"></i><?= $l['dia_chi_dkkd'] ?: 'Chưa cập nhật địa chỉ' ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="fw-bold small"><?= $l['nvbh'] ?: 'Chưa phân công' ?></div>
                                <div class="badge bg-light text-muted border" style="font-size: 9px;"><?= $l['nguon_kh'] ?: 'Vãng lai' ?></div>
                            </td>
                            <td>
                                <?php if($count > 0): ?>
                                    <div class="text-primary fw-bold small"><i class="bi bi-file-earmark-text"></i> <?= $count ?> lần báo giá</div>
                                    <div class="text-muted" style="font-size: 10px;">Cuối: <?= date('d/m/Y', strtotime($l['ngay_bao_gia_cuoi'])) ?></div>
                                <?php else: ?>
                                    <span class="text-muted small opacity-50">Chưa có tương tác</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="temp-badge <?= $temp ?>">
                                    <i class="bi bi-lightning-fill me-1"></i> <?= $tempText ?>
                                </span>
                            </td>
                            <td class="text-end pe-4">
                                <div class="btn-group shadow-sm rounded-3">
                                    <a href="<?= BASE_URL ?>bao_gia/create_quote.php?ma_kh=<?= $l['ma_kh'] ?>" class="btn btn-white btn-sm border" title="Báo giá">
                                        <i class="bi bi-currency-dollar text-success"></i>
                                    </a>
                                    <a href="customer_edit.php?id=<?= $l['ma_kh'] ?>" class="btn btn-white btn-sm border" title="Sửa">
                                        <i class="bi bi-pencil-square text-primary"></i>
                                    </a>
                                    <button onclick="confirmDelete('<?= $l['ma_kh'] ?>', '<?= addslashes($l['ten_khach_hang']) ?>')" class="btn btn-white btn-sm border" title="Xóa">
                                        <i class="bi bi-trash3 text-danger"></i>
                                    </button>
                                </div>
                                <button onclick="confirmConvert('<?= $l['ma_kh'] ?>', '<?= addslashes($l['ten_khach_hang']) ?>')" 
                                        class="btn btn-success btn-sm fw-bold ms-2 px-3 rounded-pill">
                                    CHỐT <i class="bi bi-check-circle-fill ms-1"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function confirmDelete(id, name) {
    Swal.fire({
        title: 'Xóa khách hàng?',
        text: `Bạn chắc chắn muốn xóa hồ sơ: ${name}? Dữ liệu này không thể hoàn tác!`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Vâng, xóa ngay!',
        cancelButtonText: 'Hủy'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = 'process_delete_customer.php?id=' + id + '&type=TIEM_NANG';
        }
    })
}

function confirmConvert(ma_kh, ten_kh) {
    Swal.fire({
        title: '🎉 CHUYỂN ĐỔI CHÍNH THỨC',
        html: `Chúc mừng AMIBOND đã chốt đơn thành công với <b>${ten_kh}</b>!<br><small class="text-muted">Hồ sơ sẽ được chuyển sang danh sách khách hàng chính thức.</small>`,
        icon: 'success',
        showCancelButton: true,
        confirmButtonColor: '#059669',
        confirmButtonText: 'XÁC NHẬN CHỐT!',
        cancelButtonText: 'Để sau'
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = 'process_convert.php?ma_kh=' + ma_kh;
        }
    })
}
</script>
</body>
</html>