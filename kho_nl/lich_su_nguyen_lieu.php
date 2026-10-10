<?php
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * FILE: lich_su_nguyen_lieu.php
 * PHÂN HỆ: Quản Lý Kho - Báo Cáo Thẻ Kho & Lịch Sử Biến Động Vật Tư Lõi (V6.6.2)
 * Chức năng: Theo dõi vết Nhập/Xuất, Số lô sản xuất, đối soát dữ liệu và hỗ trợ HỦY CHỨNG TỪ sai sót.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// Tiếp nhận bộ lọc dữ liệu từ URL (nếu có)
$filter_ma_nl = trim($_GET['ma_nl'] ?? '');
$filter_loai   = trim($_GET['loai_giao_dich'] ?? '');
$filter_search = trim($_GET['search'] ?? '');

// 1. Xây dựng câu lệnh SQL truy vấn động có liên kết (JOIN) bảng danh mục gốc
$sql = "SELECT nk.*, nl.ten_nl, nl.don_vi_tinh 
        FROM nhat_ky_nguyen_lieu nk
        JOIN nguyen_lieu nl ON nk.ma_nl = nl.ma_nl
        WHERE 1=1";
$params = [];

if (!empty($filter_ma_nl)) {
    $sql .= " AND nk.ma_nl = ?";
    $params[] = $filter_ma_nl;
}
if (!empty($filter_loai)) {
    $sql .= " AND nk.loai_giao_dich = ?";
    $params[] = $filter_loai;
}
if (!empty($filter_search)) {
    $sql .= " AND (nk.ma_giao_dich LIKE ? OR nk.ma_lo_sx LIKE ? OR nk.ghi_chu LIKE ? OR nk.nguoi_thuc_hien LIKE ?)";
    $like_param = "%{$filter_search}%";
    $params[] = $like_param;
    $params[] = $like_param;
    $params[] = $like_param;
    $params[] = $like_param;
}

// Sắp xếp theo ngày giao dịch mới nhất lên đầu
$sql .= " ORDER BY nk.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Lấy danh mục tất cả nguyên liệu phục vụ thanh SELECT filter
$nguyen_lieu_list = $pdo->query("SELECT ma_nl, ten_nl FROM nguyen_lieu ORDER BY ma_nl ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>AMIBOND | Lịch Sử Biến Động Kho Nguyên Liệu</title>
    <?php include '../head_assets.php'; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    
    <style>
        body { background: #f1f5f9; font-family: 'Inter', sans-serif; color: #334155; }
        .main-content { margin-left: 260px; padding: 30px; }
        .card-ledger { border: none; border-radius: 12px; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.02); border: 1px solid #e2e8f0; }
        .ledger-header { background: #1e293b; color: white; padding: 18px 25px; border-radius: 12px 12px 0 0; }
        .table-ledger thead th { font-size: 11px; font-weight: 700; background: #f8fafc; color: #475569; text-transform: uppercase; padding: 12px 8px; text-align: center; vertical-align: middle; }
        .table-ledger tbody td { font-size: 13px; }
        .font-mono-ledger { font-family: 'JetBrains Mono', monospace; font-size: 13px; }
        
        /* Định dạng thẻ màu sắc cho từng loại giao dịch độc lập */
        .badge-nhap { background-color: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; font-weight: 700; }
        .badge-xuat-sx { background-color: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5; font-weight: 700; }
        .badge-xuat-kho { background-color: #ffedd5; color: #c2410c; border: 1px solid #fed7aa; font-weight: 700; }
        .badge-xuat-huy { background-color: #f3e8ff; color: #6b21a8; border: 1px solid #e9d5ff; font-weight: 700; }
        .badge-xuat-rd { background-color: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; font-weight: 700; }
        .badge-huy-phieu { background-color: #f1f5f9; color: #64748b; border: 1px solid #cbd5e1; font-weight: 700; text-decoration: line-through; }

        /* Tùy chỉnh CSS giao diện Select2 để chuẩn hóa với hệ thống Bootstrap */
        .select2-container--default .select2-selection--single {
            height: 38px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 6px !important;
            padding: 4px 8px !important;
            font-size: 14px;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 28px !important;
            color: #334155 !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 36px !important;
        }
        .select2-dropdown {
            border: 1px solid #cbd5e1 !important;
            border-radius: 6px !important;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        .select2-container--default .select2-search--dropdown .select2-search__field {
            border: 1px solid #cbd5e1 !important;
            border-radius: 4px !important;
            padding: 6px !important;
        }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h3 class="fw-bold mb-0 text-dark">📋 NHẬT KÝ THẺ KHO NGUYÊN LIỆU</h3>
                <small class="text-muted">Tra cứu vết biến động, đối soát số lô mẻ nấu keo và điều chuyển bãi vật tư</small>
            </div>
            <a href="quanly_nguyenlieu.php" class="btn btn-outline-dark fw-bold rounded-3 px-3 btn-sm">
                <i class="bi bi-arrow-left me-1.5"></i> Quay lại Kho nguyên liệu
            </a>
        </div>

        <div class="card card-ledger mb-4">
            <div class="card-body p-4">
                <form method="GET" action="lich_su_nguyen_lieu.php" class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-secondary">Chọn hóa chất chuyên biệt</label>
                        <select name="ma_nl" class="form-select select2-searchable">
                            <option value="">-- Tất cả nguyên liệu thô --</option>
                            <?php foreach($nguyen_lieu_list as $nl): ?>
                                <option value="<?= $nl['ma_nl'] ?>" <?= $filter_ma_nl === $nl['ma_nl'] ? 'selected' : '' ?>>
                                    <?= $nl['ma_nl'] ?> - <?= htmlspecialchars($nl['ten_nl']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold text-secondary">Lý do biến động (Nghiệp vụ)</label>
                        <select name="loai_giao_dich" class="form-select" style="padding: 8px;">
                            <option value="">-- Tất cả lý do Nhập/Xuất --</option>
                            <optgroup label="--- NGHIỆP VỤ NHẬP KHO ---">
                                <option value="NHAP_MUA" <?= $filter_loai === 'NHAP_MUA' ? 'selected' : '' ?>>📥 Nhập mua mới từ hãng</option>
                                <option value="NHAP_HOAN_TRA_NCC" <?= $filter_loai === 'NHAP_HOAN_TRA_NCC' ? 'selected' : '' ?>>🔄 Nhập trả từ khách / NCC đổi hàng</option>
                                <option value="NHAP_CHUYEN_DOI_RD" <?= $filter_loai === 'NHAP_CHUYEN_DOI_RD' ? 'selected' : '' ?>>🚀 Nhập quy đổi nâng cấp từ phòng Lab R&D</option>
                            </optgroup>
                            <optgroup label="--- NGHIỆP VỤ XUẤT KHO ---">
                                <option value="XUAT_SAN_XUAT" <?= $filter_loai === 'XUAT_SAN_XUAT' ? 'selected' : '' ?>>🏭 Xuất phân xưởng nấu mẻ keo</option>
                                <option value="XUAT_CHUYEN_KHO_TP" <?= $filter_loai === 'XUAT_CHUYEN_KHO_TP' ? 'selected' : '' ?>>📦 Xuất chuyển thẳng sang kho thành phẩm</option>
                                <option value="XUAT_DOI_HANG" <?= $filter_loai === 'XUAT_DOI_HANG' ? 'selected' : '' ?>>🔄 Xuất đổi mã</option>
                                <option value="XUAT_TRA_HANG_NCC" <?= $filter_loai === 'XUAT_TRA_HANG_NCC' ? 'selected' : '' ?>>❌ Xuất trả lại hàng hoàn tiền cho NCC</option>
                                <option value="XUAT_CHO_XU_LY" <?= $filter_loai === 'XUAT_CHO_XU_LY' ? 'selected' : '' ?>>☣️ Xuất cách ly bãi (Hàng hết đát)</option>
                                <option value="XUAT_SD_NOI_BO" <?= $filter_loai === 'XUAT_SD_NOI_BO' ? 'selected' : '' ?>>🏢 Xuất tiêu hao nội bộ văn phòng/nhà máy</option>
                                <option value="XUAT_CHO_RD" <?= $filter_loai === 'XUAT_CHO_RD' ? 'selected' : '' ?>>🧪 Xuất cấp phát phòng thí nghiệm R&D</option>
                            </optgroup>
                            <optgroup label="--- CHỨNG TỪ NGHỊCH ĐẢO HỦY ---">
                                <option value="HUY_NHAP_MUA" <?= $filter_loai === 'HUY_NHAP_MUA' ? 'selected' : '' ?>>❌ Hủy nhập mua NCC</option>
                                <option value="HUY_NHAP_HOAN_TRA_NCC" <?= $filter_loai === 'HUY_NHAP_HOAN_TRA_NCC' ? 'selected' : '' ?>>❌ Hủy hoàn trả NCC</option>
                                <option value="HUY_NHAP_CHUYEN_DOI_RD" <?= $filter_loai === 'HUY_NHAP_CHUYEN_DOI_RD' ? 'selected' : '' ?>>❌ Hủy nâng cấp R&D</option>
                                <option value="HUY_XUAT_SAN_XUAT" <?= $filter_loai === 'HUY_XUAT_SAN_XUAT' ? 'selected' : '' ?>>❌ Hủy xuất sản xuất</option>
                                <option value="HUY_XUAT_CHUYEN_KHO_TP" <?= $filter_loai === 'HUY_XUAT_CHUYEN_KHO_TP' ? 'selected' : '' ?>>❌ Hủy xuất kho TP</option>
                                <option value="HUY_XUAT_CHO_RD" <?= $filter_loai === 'HUY_XUAT_CHO_RD' ? 'selected' : '' ?>>❌ Hủy cấp phòng Lab</option>
                            </optgroup>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-secondary">Từ khóa tìm kiếm nhanh</label>
                        <input type="text" name="search" class="form-control" style="padding: 8px;" value="<?= htmlspecialchars($filter_search) ?>" placeholder="Gõ Số chứng từ, Số lô sản xuất, Người ký...">
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100 fw-bold shadow-sm" style="padding: 8px;"><i class="bi bi-funnel-fill"></i> Lọc vết</button>
                        <a href="lich_su_nguyen_lieu.php" class="btn btn-light border w-100 fw-semibold" style="padding: 8px;">Xóa lọc</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-ledger">
            <div class="ledger-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0 text-white fw-bold"><i class="bi bi-clock-history me-2"></i>Nhật ký chi tiết các phiên đóng sổ / xuất nhập bãi hàng</h6>
                <span class="badge bg-white text-dark fw-bold font-monospace">Tìm thấy: <?= count($logs) ?> phiên</span>
            </div>
            <div class="p-0 table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0 text-center table-ledger">
                    <thead>
                        <tr>
                            <th width="50">STT</th>
                            <th width="150">Thời Gian Thực</th>
                            <th width="130">Mã Số Chứng Từ</th>
                            <th width="110">Mã Vật Tư</th>
                            <th class="text-start" style="width: 18%;">Tên Hóa Chất Quy Quyển</th>
                            <th width="150">Hình Thức Tác Nghiệp</th>
                            <th width="120">Số Lô Sản Xuất</th>
                            <th class="text-end" width="160">Khối Lượng Biến Động</th>
                            <th width="140">Người Thực Hiện</th>
                            <th class="text-start" style="width: 18%;">Diễn Giải/Lý Do Chi Tiết</th>
                            <th width="100" class="no-print">Tác Vụ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($logs)): ?>
                            <tr>
                                <td colspan="11" class="p-5 text-muted fw-semibold">
                                    <i class="bi bi-folder-x fs-2 d-block mb-2 opacity-50"></i>
                                    Không tìm thấy dữ liệu lịch sử thẻ kho ứng với điều kiện tìm kiếm hiện tại!
                                </td>
                            </tr>
                        <?php else: foreach($logs as $index => $row): 
                            // Phân định Tag màu hiển thị động
                            $loai = $row['loai_giao_dich'];
                            $is_voided_row = (strpos($row['ghi_chu'], '(ĐÃ BỊ HỦY') !== false);
                            
                            // ĐỒNG BỘ: Định biên giao diện cho các chứng từ mang vết HỦY (VOID) liên thông
                            if (strpos($loai, 'HUY_') === 0) {
                                $badge_class = 'badge-huy-phieu';
                                $sign = '<span class="text-secondary fw-bold font-mono-ledger fs-6">∅</span>';
                                $qty_color = 'text-muted text-decoration-line-through';
                            } elseif (strpos($loai, 'NHAP_') === 0) {
                                $badge_class = 'badge-nhap';
                                $sign = '<span class="text-success fw-bold font-mono-ledger fs-5">+</span>';
                                $qty_color = 'text-success';
                            } else {
                                $qty_color = 'text-danger';
                                $sign = '<span class="text-danger fw-bold font-mono-ledger fs-5">-</span>';
                                if($loai === 'XUAT_SAN_XUAT') $badge_class = 'badge-xuat-sx';
                                elseif($loai === 'XUAT_CHO_RD') $badge_class = 'badge-xuat-rd';
                                elseif($loai === 'XUAT_CHO_XU_LY') $badge_class = 'badge-xuat-huy';
                                else $badge_class = 'badge-xuat-kho';
                            }

                            // Nếu dòng gốc này đã bị một phiếu khác hủy, ép đổi màu mờ đi và gạch ngang khối lượng
                            if ($is_voided_row) {
                                $qty_color .= ' text-opacity-50 text-decoration-line-through';
                            }

                            // Chuyển đổi tên hiển thị tiếng Việt trực quan (Bao gồm bộ dịch thuật cho chứng từ hủy)
                            $loai_vn = [
                                'NHAP_MUA' => '📥 Nhập mua NCC',
                                'NHAP_HOAN_TRA_NCC' => '🔄 Hoàn trả kho',
                                'NHAP_CHUYEN_DOI_RD' => '🚀 Nâng cấp mã R&D',
                                'XUAT_SAN_XUAT' => '🏭 Xuất sản xuất',
                                'XUAT_CHUYEN_KHO_TP' => '📦 Xuất thẳng kho TP',
                                'XUAT_DOI_HANG' => '🔄 Xuất đổi mã',
                                'XUAT_TRA_HANG_NCC' => '❌ Xuất trả NCC',
                                'XUAT_CHO_XU_LY' => '☣️ Hàng quá hạn/Lỗi',
                                'XUAT_SD_NOI_BO' => '🏢 Tiêu hao nội bộ',
                                'XUAT_CHO_RD' => '🧪 Cấp phòng Lab',
                                'HUY_NHAP_MUA' => '❌ HỦY: Nhập mua',
                                'HUY_NHAP_HOAN_TRA_NCC' => '❌ HỦY: Hoàn trả NCC',
                                'HUY_NHAP_CHUYEN_DOI_RD' => '❌ HỦY: Quy đổi R&D',
                                'HUY_XUAT_SAN_XUAT' => '❌ HỦY: Xuất sản xuất',
                                'HUY_XUAT_CHUYEN_KHO_TP' => '❌ HỦY: Xuất kho TP',
                                'HUY_XUAT_CHO_RD' => '❌ HỦY: Cấp phòng Lab'
                            ][$loai] ?? $loai;
                        ?>
                        <tr style="<?= $is_voided_row ? 'background-color: #f8fafc; color: #94a3b8;' : '' ?>">
                            <td class="text-muted small"><?= $index + 1 ?></td>
                            <td class="small font-mono-ledger text-secondary"><?= date('d/m/Y H:i:s', strtotime($row['ngay_giao_dich'])) ?></td>
                            <td class="fw-bold font-mono-ledger text-dark"><?= $row['ma_giao_dich'] ?></td>
                            <td class="fw-bold font-monospace text-primary"><?= $row['ma_nl'] ?></td>
                            <td class="text-start fw-semibold">
                                <span class="<?= $is_voided_row ? 'text-muted' : 'text-dark' ?> d-block"><?= htmlspecialchars($row['ten_nl']) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= $badge_class ?> rounded-pill px-2.5 py-1.5 small"><?= $loai_vn ?></span>
                            </td>
                            <td>
                                <?php if(!empty($row['ma_lo_sx'])): ?>
                                    <span class="badge bg-danger-subtle text-danger font-mono-ledger border border-danger-subtle px-2 py-1"><i class="bi bi-hash"></i><?= htmlspecialchars($row['ma_lo_sx']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted small font-italic">---</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-bold font-mono-ledger fs-6 pe-3 <?= $qty_color ?>">
                                <?= $sign ?> <?= number_format((float)$row['so_luong'], 2) ?> <small class="text-muted font-normal" style="font-size: 10px;"><?= $row['don_vi_tinh'] ?></small>
                            </td>
                            <td class="small fw-medium text-secondary"><?= htmlspecialchars($row['nguoi_thuc_hien'] ?? 'Thủ kho') ?></td>
                            <td class="text-start small text-muted italic" style="font-size: 12px;"><?= htmlspecialchars($row['ghi_chu'] ?? '') ?></td>
                            
                            <td class="no-print">
                                <?php if (strpos($loai, 'HUY_') !== 0 && !$is_voided_row): ?>
                                    <button class="btn btn-sm btn-outline-danger font-weight-bold rounded-pill px-2.5 py-0.5" 
                                            style="font-size: 11px;"
                                            onclick="executeVoidOrder(<?= $row['id'] ?>, '<?= $row['ma_giao_dich'] ?>')">
                                        <i class="bi bi-trash3"></i> Hủy phiếu
                                    </button>
                                <?php else: ?>
                                    <span class="badge bg-light text-secondary border small px-2 py-1"><i class="bi bi-shield-lock"></i> Đã đóng</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    
    <script>
        // Khởi tạo tính năng Tìm kiếm Thông minh cho ô Chọn nguyên liệu
        $(document).ready(function() {
            $('.select2-searchable').select2({
                placeholder: "-- Tất cả nguyên liệu thô --",
                allowClear: true,
                width: '100%'
            });
        });

        function executeVoidOrder(id_nhat_ky, ma_giao_dich) {
            Swal.fire({
                title: 'Hủy phiếu kho này?',
                text: `Hệ thống AMIBOND sẽ tự động sinh phiếu đối ứng nghịch đảo để bù trừ số dư của chứng từ ${ma_giao_dich} vĩnh viễn!`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Xác nhận hủy phiếu',
                cancelButtonText: 'Bỏ qua'
            }).then((result) => {
                if (result.isConfirmed) {
                    let formData = new FormData();
                    formData.append('action_huy_phieu', '1');
                    formData.append('id_nhat_ky', id_nhat_ky);

                    fetch('quanly_nguyenlieu.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            Swal.fire({
                                title: 'Thành công!',
                                text: data.msg,
                                icon: 'success'
                            }).then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire('Thao tác thất bại', data.msg, 'error');
                        }
                    })
                    .catch(() => {
                        Swal.fire('Lỗi hệ thống', 'Không thể gửi yêu cầu nghịch đảo kho đến máy chủ hạch toán.', 'error');
                    });
                }
            });
        }
    </script>
</body>
</html>