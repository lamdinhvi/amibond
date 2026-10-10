<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Nhật Ký Theo Dõi & Đánh Giá Mẫu Thử NCC (R&D / Phòng Lab)
 * File: supplier_sample_history.php
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- CẬP NHẬT KẾT QUẢ TEST TỪ PHÒNG LAB (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_update_lab_result'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    try {
        $id_mau         = (int)($_POST['id_mau'] ?? 0);
        $ket_qua_test   = (int)($_POST['ket_qua_test'] ?? 0); // 1: Đạt, 2: Không đạt, 0: Đang test
        $ghi_chu_lab    = trim($_POST['ghi_chu_lab'] ?? '');

        if ($id_mau <= 0) throw new Exception("Không tìm thấy ID mẫu thử!");

        $sql = "UPDATE nhat_ky_mau_ncc 
                SET ket_qua_test = ?, ghi_chu_lab = ? 
                WHERE id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$ket_qua_test, $ghi_chu_lab, $id_mau]);

        echo json_encode(['status' => 'success', 'msg' => 'Cập nhật kết quả đánh giá mẫu thử thành công!'], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// --- LẤY DANH SÁCH NHẬT KÝ MẪU ---
$filter_status = $_GET['status'] ?? 'all';
$where_clause = "";
$params = [];

if ($filter_status !== 'all') {
    $where_clause = " WHERE ket_qua_test = ? ";
    $params[] = (int)$filter_status;
}

$sql_list = "SELECT * FROM nhat_ky_mau_ncc $where_clause ORDER BY id DESC";
$stmt_list = $pdo->prepare($sql_list);
$stmt_list->execute($params);
$samples = $stmt_list->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Nhật Ký Đánh Giá Mẫu Thử NCC</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .card-box { border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02); }
        .table-misa th { background: #f8fafc; color: #475569; font-size: 11.5px; font-weight: 800; text-transform: uppercase; border-bottom: 2px solid #e2e8f0; }
        .table-misa td { font-size: 13px; vertical-align: middle; }
        .badge-status { font-size: 0.75rem; padding: 5px 10px; border-radius: 20px; font-weight: 700; }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    <div class="main-content">
        <?php include_once '../top_subnav.php'; ?>

        <div class="card-box p-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="fw-bold text-dark mb-1">📋 NHẬT KÝ KIỂM TRA & ĐÁNH GIÁ MẪU NCC</h4>
                    <small class="text-muted">Lịch sử thử nghiệm nguyên liệu R&D và trạng thái phê duyệt sử dụng</small>
                </div>
                <div>
                    <a href="manage_supplier_samples.php" class="btn btn-primary btn-sm fw-bold px-3 py-2 rounded-2" style="background: #0284c7; border: none;">
                        ➕ Nhập mẫu thử NCC mới
                    </a>
                </div>
            </div>

            <!-- BỘ LỌC TRẠNG THÁI -->
            <div class="d-flex gap-2 mb-3">
                <a href="?status=all" class="btn btn-sm <?= $filter_status == 'all' ? 'btn-dark' : 'btn-outline-secondary' ?> fw-bold">Tất cả</a>
                <a href="?status=0" class="btn btn-sm <?= $filter_status == '0' ? 'btn-warning' : 'btn-outline-warning' ?> fw-bold">⏳ Đang test (R&D)</a>
                <a href="?status=1" class="btn btn-sm <?= $filter_status == '1' ? 'btn-success' : 'btn-outline-success' ?> fw-bold">✅ Đạt (Passed)</a>
                <a href="?status=2" class="btn btn-sm <?= $filter_status == '2' ? 'btn-danger' : 'btn-outline-danger' ?> fw-bold">❌ Không đạt (Failed)</a>
            </div>

            <!-- BẢNG DANH SÁCH MẪU -->
            <div class="table-responsive">
                <table class="table table-hover table-bordered table-misa mb-0 align-middle">
                    <thead>
                        <tr>
                            <th class="text-center">Mã phiếu</th>
                            <th class="text-center">Ngày nhận</th>
                            <th>Nhà cung cấp</th>
                            <th>Tên mẫu thử NCC</th>
                            <th>NVL đối chiếu</th>
                            <th class="text-center">Thông số Test (pH / Nhớt / %Rắn)</th>
                            <th class="text-center">Trạng thái R&D</th>
                            <th>Ghi chú / Kết luận Lab</th>
                            <th class="text-center">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($samples)): ?>
                            <tr><td colspan="9" class="text-center text-muted py-4">Chưa có dữ liệu mẫu thử nào</td></tr>
                        <?php else: foreach ($samples as $item): 
                            $status_badge = '<span class="badge bg-warning text-dark badge-status">⏳ Đang test</span>';
                            if ($item['ket_qua_test'] == 1) $status_badge = '<span class="badge bg-success badge-status">✅ Đạt</span>';
                            if ($item['ket_qua_test'] == 2) $status_badge = '<span class="badge bg-danger badge-status">❌ Không đạt</span>';
                        ?>
                            <tr>
                                <td class="text-center fw-bold text-primary font-monospace"><?= htmlspecialchars($item['ma_phieu_mau']) ?></td>
                                <td class="text-center"><?= date('d/m/Y', strtotime($item['ngay_nhan'])) ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($item['ten_ncc']) ?></td>
                                <td class="fw-bold text-dark"><?= htmlspecialchars($item['ten_mau_ncc']) ?></td>
                                <td class="text-muted"><?= htmlspecialchars($item['ten_nvl_tuong_duong'] ?: '-') ?></td>
                                <td class="text-center font-monospace small">
                                    pH: <b><?= $item['do_ph'] ?: '-' ?></b> | 
                                    Nhớt: <b><?= $item['do_nhot'] ?: '-' ?></b> | 
                                    Rắn: <b><?= $item['ham_luong_ran'] ?: '-' ?></b>
                                </td>
                                <td class="text-center"><?= $status_badge ?></td>
                                <td class="small text-secondary"><?= htmlspecialchars($item['ghi_chu_lab'] ?: 'Chưa có ghi chú') ?></td>
                                <td class="text-center">
                                    <button class="btn btn-sm btn-outline-primary fw-bold" onclick="openEvalModal(<?= htmlspecialchars(json_encode($item)) ?>)">
                                        🧪 Đánh giá
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL ĐÁNH GIÁ MẪU CỦA PHÒNG LAB -->
    <div class="modal fade" id="modalEvalSample" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-header-title fw-bold text-white mb-0">🧪 ĐÁNH GIÁ MẪU THỬ R&D</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="formEvalSample">
                        <input type="hidden" name="action_update_lab_result" value="1">
                        <input type="hidden" name="id_mau" id="modal_id_mau">

                        <div class="mb-3">
                            <label class="fw-bold text-dark mb-1">Mẫu thử:</label>
                            <input type="text" id="modal_ten_mau" class="form-control bg-light fw-bold text-primary" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="fw-bold text-dark mb-1">Kết quả kiểm tra:</label>
                            <select name="ket_qua_test" id="modal_ket_qua" class="form-select fw-bold">
                                <option value="0">⏳ Đang trong quá trình test / Chạy thử</option>
                                <option value="1">✅ ĐẠT - Cho phép đưa vào sản xuất / Cập nhật giá</option>
                                <option value="2">❌ KHÔNG ĐẠT - Không đáp ứng tiêu chuẩn kỹ thuật</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="fw-bold text-dark mb-1">Ghi chú chi tiết từ R&D / Phòng Lab:</label>
                            <textarea name="ghi_chu_lab" id="modal_ghi_chu" class="form-control" rows="4" placeholder="Nhập nhận xét về độ bám dính, độ ổn định, lực kéo, hiện tượng lạ..."></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary fw-bold" data-bs-dismiss="modal">Hủy</button>
                    <button type="button" onclick="saveEvaluation()" class="btn btn-success fw-bold">💾 Lưu kết quả</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    let evalModal;
    document.addEventListener('DOMContentLoaded', function() {
        evalModal = new bootstrap.Modal(document.getElementById('modalEvalSample'));
    });

    function openEvalModal(data) {
        document.getElementById('modal_id_mau').value = data.id;
        document.getElementById('modal_ten_mau').value = `${data.ten_mau_ncc} (${data.ten_ncc})`;
        document.getElementById('modal_ket_qua').value = data.ket_qua_test;
        document.getElementById('modal_ghi_chu').value = data.ghi_chu_lab || '';
        evalModal.show();
    }

    function saveEvaluation() {
        const form = document.getElementById('formEvalSample');
        fetch('', { method: 'POST', body: new FormData(form) })
        .then(r => r.json())
        .then(data => {
            if(data.status === 'success') {
                Swal.fire('Thành công!', data.msg, 'success').then(() => {
                    location.reload();
                });
            } else {
                Swal.fire('Lỗi', data.msg, 'error');
            }
        });
    }
    </script>
</body>
</html>