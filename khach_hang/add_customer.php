<?php 
/**
 * HỆ THỐNG QUẢN TRỊ NỘI BỘ AMIBOND
 * Trang: Thiết Lập Hồ Sơ Đối Tác Đa Kênh (V6.2 - Hợp Nhất Vai Trò Động Hai Chiều)
 * Tính năng: 
 * - Tự động nhận diện vai trò đối tác qua URL (?type=NCC hoặc mặc định KH)
 * - Cho phép linh hoạt tích chọn chéo: Đang thêm Khách hàng vẫn có thể tích chọn thêm Nhà cung cấp và ngược lại.
 */
require '../config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// 1. LẤY THAM SỐ TỪ URL ĐỂ PHÂN LOẠI MẶC ĐỊNH BAN ĐẦU
$type_param =$_GET['type'] ?? 'KH'; 
$is_ncc_default = ($type_param === 'NCC') ? true : false;
$is_kh_default = (!$is_ncc_default);

// Lấy tham số loại tiến độ hồ sơ
$loai_tiendo = ($_GET['loai'] ?? '') === 'CHINH_THUC' ? 'CHINH_THUC' : 'TIEM_NANG';

// 2. TRUY VẤN DANH SÁCH NHÓM GIÁ
$groups =$pdo->query("SELECT id, ten_nhom, he_so_loi_nhuan FROM danh_muc_nhom_khach ORDER BY id ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Thiết Lập Hồ Sơ Đối Tác - AMIBOND ERP</title>
    <?php include '../head_assets.php'; ?>
    <style>
        .card-ami { border: none; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.05); }
        .section-title { border-left: 4px solid #0d6efd; padding-left: 15px; font-weight: 700; color: #2c3e50; text-transform: uppercase; font-size: 0.9rem; transition: all 0.3s ease; }
        .repeater-item { background: #f8fafc; border-radius: 15px; padding: 20px; margin-bottom: 15px; position: relative; border: 1px solid #e2e8f0; }
        .btn-remove { position: absolute; top: -10px; right: -10px; background: #ff4757; color: white; border-radius: 50%; width: 25px; height: 25px; display: flex; align-items: center; justify-content: center; cursor: pointer; border: none; z-index: 10; }
        .input-ami:focus { border-color: #0d6efd; box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.1); }
        .bg-erp-light { background-color: #f1f5f9; border-radius: 12px; padding: 15px; }
        .checkbox-group-erp { background: #fff; border: 1px solid #dee2e6; border-radius: 10px; padding: 10px 15px; transition: all 0.3s ease; }
        .bg-dual-highlight { background-color: #fef3c7 !important; border-color: #fde68a !important; }
    </style>
</head>
<body>
<?php include '../sidebar.php'; ?>

<div class="main-content p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1" id="main_heading">
                <i class="bi bi-handshake me-2" id="main_icon"></i>
                <span id="main_title_text">THIẾT LẬP HỒ SƠ ĐỐI TÁC HỢP NHẤT</span>
            </h4>
            <p class="text-muted small">Quản lý cơ sở dữ liệu dùng chung: Liên thông Khách hàng, Nhà cung cấp & Kế toán công nợ</p>
        </div>
        <button type="button" class="btn btn-light border rounded-pill px-4" onclick="goBackOrFallback('customers.php')">
            <i class="bi bi-arrow-left me-1"></i> Quay lại
        </button>

        <script>
        function goBackOrFallback(fallbackUrl) {
            if (window.history.length > 1 && document.referrer !== "") {
                window.history.back();
            } else {
                window.location.href = fallbackUrl;
            }
        }
        </script>
    </div>

    <form action="process_customer.php" method="POST" id="customerForm">
        <div class="row g-4">
            <div class="col-lg-7">
                <!-- BLOCK 1: THÔNG TIN PHÁP NHÂN -->
                <div class="card card-ami mb-4">
                    <div class="card-body p-4">
                        <h6 class="section-title mb-4" id="sec_title_1">1. Thông tin pháp nhân & Điều khoản thương mại</h6>
                        <div class="row g-3">
                            
                            <!-- KHU VỰC PHÂN LOẠI VAI TRÒ ĐỘNG (CHO PHÉP TÍCH CHÉO) -->
                            <div class="col-md-12 mb-2">
                                <label class="form-label small fw-bold text-secondary d-block">Vai trò của đối tác trên hệ thống ERP (Có thể chọn đồng thời cả 2) <span class="text-danger">*</span></label>
                                <div class="d-flex gap-4 checkbox-group-erp" id="role_box_container">
                                    <div class="form-check form-check-inline mb-0">
                                        <input class="form-check-input" type="checkbox" name="is_khach_hang" id="is_khach_hang" value="1" <?= $is_kh_default ? 'checked' : '' ?> onchange="handleRoleChange()">
                                        <label class="form-check-label fw-bold text-dark small" for="is_khach_hang">📊 Là Khách hàng (Mua thành phẩm)</label>
                                    </div>
                                    <div class="form-check form-check-inline mb-0">
                                        <input class="form-check-input" type="checkbox" name="is_nha_cung_cap" id="is_nha_cung_cap" value="1" <?= $is_ncc_default ? 'checked' : '' ?> onchange="handleRoleChange()">
                                        <label class="form-check-label fw-bold text-dark small" for="is_nha_cung_cap">📦 Là Nhà cung cấp (Bán nguyên liệu)</label>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Mã Đối Tác / ID <span class="text-danger">*</span></label>
                                <input type="text" name="ma_kh" id="ma_kh_input" class="form-control input-ami fw-bold text-uppercase" 
                                       placeholder="Ví dụ: KH-001..." value="<?= $is_ncc_default ? 'NCC-' : 'KH-' ?>" required>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small fw-bold">Mã số thuế doanh nghiệp</label>
                                <div class="input-group input-group-sm">
                                    <input type="text" name="ma_so_thue" class="form-control" placeholder="Nhập MST để tra cứu tự động...">
                                    <button class="btn btn-outline-primary fw-bold" type="button"><i class="bi bi-globe me-1"></i> Lấy thông tin</button>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label small fw-bold">Tên Doanh Nghiệp / Đối Tác <span class="text-danger">*</span></label>
                                <input type="text" name="ten_khach_hang" id="ten_kh" class="form-control input-ami text-uppercase fw-bold" placeholder="TÊN CÔNG TY / DOANH NGHIỆP..." required>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-bold">Địa chỉ văn phòng / Trụ sở chính (ĐKKD)</label>
                                <input type="text" name="dia_chi_dkkd" class="form-control input-ami" placeholder="Số nhà, đường, tỉnh thành...">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Điện thoại công ty</label>
                                <input type="text" name="dien_thoai_cty" class="form-control input-ami form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Số Fax</label>
                                <input type="text" name="fax" class="form-control input-ami form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Website</label>
                                <input type="text" name="website" class="form-control input-ami form-control-sm" placeholder="www.doitac.com">
                            </div>
                            <div class="col-12">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="small fw-bold mb-0">Địa chỉ Email (Có thể nhập nhiều, mỗi email 1 dòng)</label>
                                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" onclick="addEmail()">+ Thêm email</button>
                                </div>
                                <div id="email-container">
                                    <div class="input-group mb-2">
                                        <input type="email" name="email_KH[]" class="form-control" placeholder="vi_du@congty.com">
                                    </div>
                                </div>
                            </div>

                            <!-- KHU VỰC CẤU HÌNH CÔNG NỢ & ĐIỀU KHOẢN THANH TOÁN -->
                            <div class="col-12">
                                <div class="bg-erp-light">
                                    <h6 class="fw-bold text-primary mb-3">
                                        <i class="bi bi-shield-check me-1"></i> CẤU HÌNH ĐIỀU KHOẢN & HẠN MỨC CÔNG NỢ
                                    </h6>
                                    
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold mb-1">Hình thức thanh toán <span class="text-danger">*</span></label>
                                            <select name="dieu_khoan_tt" class="form-select form-select-sm">
                                                <option value="TM_CK">Tiền mặt / Chuyển khoản</option>
                                                <option value="CONG_NO">Công nợ theo kỳ</option>
                                                <option value="TRA_TRUOC">Thanh toán 100% trước khi giao</option>
                                            </select>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold mb-1">Phương thức chốt công nợ <span class="text-danger">*</span></label>
                                            <select name="loai_dieu_khoan" id="loai_dieu_khoan" class="form-select form-select-sm fw-bold text-dark" onchange="toggleCreditFields()">
                                                <option value="THEO_NGAY">1. Theo số ngày giao hàng (N ngày)</option>
                                                <option value="CHOT_CUOI_THANG">2. Chốt cuối tháng (EOM)</option>
                                                <option value="CHOT_NGAY_CO_DINH">3. Chốt ngày cố định hàng tháng</option>
                                                <option value="THANH_TOAN_NGAY">4. Thanh toán ngay (Không nợ)</option>
                                            </select>
                                        </div>

                                        <div class="col-md-4" id="box_so_ngay_no">
                                            <label class="form-label small fw-bold mb-1">Thời gian nợ (Tính từ ngày giao)</label>
                                            <div class="input-group input-group-sm">
                                                <input type="number" name="so_ngay_no" class="form-control text-end fw-bold" value="30">
                                                <span class="input-group-text small">ngày</span>
                                            </div>
                                        </div>

                                        <div class="col-md-4 d-none" id="box_ngay_chot">
                                            <label class="form-label small fw-bold mb-1">Ngày chốt sổ hàng tháng</label>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text small">Ngày</span>
                                                <input type="number" name="ngay_chot_so" min="1" max="31" class="form-control text-center fw-bold" placeholder="VD: 25">
                                                <span class="input-group-text small">hàng tháng</span>
                                            </div>
                                        </div>

                                        <div class="col-md-4 d-none" id="box_gia_han">
                                            <label class="form-label small fw-bold mb-1">Hạn thanh toán sau khi chốt</label>
                                            <div class="input-group input-group-sm">
                                                <input type="number" name="so_ngay_gia_han" class="form-control text-end fw-bold" value="10" placeholder="VD: 10">
                                                <span class="input-group-text small">ngày sau chốt</span>
                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold mb-1">Hạn mức nợ tối đa (Trần nợ)</label>
                                            <div class="input-group input-group-sm">
                                                <input type="text" name="no_toi_da" class="form-control text-end fw-bold text-danger" value="0" placeholder="0 = Không giới hạn">
                                                <span class="input-group-text small">VND</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

                <!-- BLOCK 2: TÀI KHOẢN NGÂN HÀNG -->
                <div class="card card-ami mb-4">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h6 class="section-title mb-0" id="sec_title_2">2. Tài khoản ngân hàng (Thanh toán & Công nợ)</h6>
                            <button type="button" class="btn btn-sm btn-outline-success rounded-pill" onclick="addBank()">+ Thêm tài khoản</button>
                        </div>
                        <div id="bank-container">
                            <div class="repeater-item">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="small fw-bold">Số tài khoản</label>
                                        <input type="text" name="ngan_hang[0][so_tai_khoan]" class="form-control form-control-sm" placeholder="Nhập số tài khoản...">
                                    </div>
                                    <div class="col-md-8">
                                        <label class="small fw-bold">Tên ngân hàng</label>
                                        <input type="text" name="ngan_hang[0][ten_ngan_hang]" class="form-control form-control-sm" placeholder="Ví dụ: Vietcombank, MBBank...">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="small fw-bold">Chi nhánh</label>
                                        <input type="text" name="ngan_hang[0][chi_nhanh_nh]" class="form-control form-control-sm" placeholder="Ví dụ: CN Bắc Sài Gòn">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="small fw-bold">Tỉnh / Thành phố</label>
                                        <input type="text" name="ngan_hang[0][tinh_thanh_nh]" class="form-control form-control-sm" placeholder="Ví dụ: TP. Hồ Chí Minh">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- BLOCK 3: KHO HÀNG & GIAO NHẬN -->
                <div class="card card-ami mb-4">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h6 class="section-title mb-0" id="sec_title_3">3. Điểm giao / Kho nguyên liệu vật tư</h6>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" onclick="addAddress()">+ Thêm kho</button>
                        </div>
                        <div id="address-container">
                            <div class="repeater-item">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="small fw-bold">Tên gợi nhớ</label>
                                        <input type="text" name="dia_chi[0][ten_kho]" class="form-control form-control-sm" placeholder="Kho chính">
                                    </div>
                                    <div class="col-md-8">
                                        <label class="small fw-bold">Địa chỉ giao nhận chi tiết <span class="text-danger">*</span></label>
                                        <input type="text" name="dia_chi[0][chi_tiet]" class="form-control form-control-sm" placeholder="Số nhà, tên đường..." required>
                                    </div>
                                    <div class="col-12">
                                        <label class="small fw-bold text-primary"><i class="bi bi-geo-alt-fill me-1"></i>Tọa độ GPS / Định vị chi tiết (Google Maps)</label>
                                        <input type="text" name="dia_chi[0][dinh_vi_chi_tiet]" class="form-control form-control-sm" placeholder="Ví dụ: 10.8231, 106.6297 hoặc link vị trí Maps">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="small fw-bold">Người đại diện liên hệ kho</label>
                                        <input type="text" name="dia_chi[0][nguoi_nhan]" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="small fw-bold">SĐT liên hệ tại kho</label>
                                        <input type="text" name="dia_chi[0][sdt]" class="form-control form-control-sm">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- BLOCK 4: NHÂN SỰ LIÊN HỆ -->
                <div class="card card-ami mb-4">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <h6 class="section-title mb-0" id="sec_title_4">4. Nhân sự liên hệ phòng ban</h6>
                            <button type="button" class="btn btn-sm btn-outline-info rounded-pill" onclick="addContact()">+ Thêm người</button>
                        </div>
                        <div id="contact-container">
                            <div class="repeater-item">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="small fw-bold">Họ và tên</label>
                                        <input type="text" name="lien_he[0][ho_ten]" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="small fw-bold">Chức vụ phụ trách</label>
                                        <select name="lien_he[0][chuc_vu]" class="form-select form-select-sm">
                                            <option value="MUA_HANG">Kinh doanh / Bán hàng</option>
                                            <option value="KE_TOAN">Kế toán công nợ</option>
                                            <option value="THU_KHO">Quản lý kho / Giao hàng</option>
                                            <option value="GIA_DOC">Ban giám đốc</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="small fw-bold">Số điện thoại di động</label>
                                        <input type="text" name="lien_he[0][sdt]" class="form-control form-control-sm">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="sticky-top" style="top: 20px;">
                    <!-- BLOCK 5: ĐIỀU PHỐI & PHÂN LOẠI -->
                    <div class="card card-ami mb-4">
                        <div class="card-body p-4">
                            <h6 class="section-title mb-4" id="sec_title_5">5. Điều phối & Trạng thái hoạt động</h6>
                            
                            <!-- Nhóm giá chỉ hiển thị hoặc hỗ trợ khi có vai trò Khách hàng -->
                            <div class="mb-3" id="group_select_box">
                                <label class="form-label small fw-bold">Nhóm đối tác (Áp chính sách giá bán)</label>
                                <select name="id_nhom_kh" class="form-select input-ami">
                                    <option value="">-- Chọn nhóm áp giá thương mại --</option>
                                    <?php foreach($groups as$g): ?>
                                        <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['ten_nhom']) ?> (x<?=$g['he_so_loi_nhuan'] ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold">Nhân viên AMIBOND phụ trách chính</label>
                                <input type="text" name="nvbh" class="form-control input-ami" placeholder="Tên cán bộ theo dõi trực tiếp">
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-bold">Phân loại tiến độ hồ sơ</label>
                                <div class="p-3 border rounded-4 bg-light">
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="radio" name="radio_loai" id="type_tn" value="TIEM_NANG" <?= $loai_tiendo == 'TIEM_NANG' ? 'checked' : '' ?>>
                                        <label class="form-check-label fw-bold text-warning" for="type_tn">Đối Tác Tiềm Năng (Đang đàm phán)</label>
                                    </div>
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="radio" name="radio_loai" id="type_ct" value="CHINH_THUC" <?= $loai_tiendo == 'CHINH_THUC' ? 'checked' : '' ?>>
                                        <label class="form-check-label fw-bold text-success" for="type_ct">Đối Tác Chính Thức (Đang giao dịch)</label>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label class="form-label small fw-bold">Ghi chú chiến lược / Mặt hàng chính</label>
                                <textarea name="ghi_chu" class="form-control input-ami" rows="4" placeholder="Ghi nhận thông tin chi tiết, mặt hàng giao dịch..."></textarea>
                            </div>

                            <button type="submit" name="btnSave" id="btn_submit_main" class="btn btn-primary w-100 py-3 rounded-pill fw-bold shadow">
                                <i class="bi bi-cloud-arrow-up-fill me-2"></i> LƯU HỒ SƠ ĐỐI TÁC
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
let bankCount = 1;
let addressCount = 1;
let contactCount = 1;

// XỬ LÝ SỰ KIỆN THAY ĐỔI CHECKBOX VAI TRÒ ĐỘNG HAI CHIỀU
function handleRoleChange() {
    const isNCC = document.getElementById('is_nha_cung_cap').checked;
    const isKH = document.getElementById('is_khach_hang').checked;
    const maInput = document.getElementById('ma_kh_input');
    const groupSelectBox = document.getElementById('group_select_box');
    const container = document.getElementById('role_box_container');

    // Thay đổi màu sắc giao diện tương ứng theo vai trò đang nổi bật
    const sectionTitles = document.querySelectorAll('.section-title');
    const mainHeading = document.getElementById('main_heading');
    const mainIcon = document.getElementById('main_icon');
    const mainTitleText = document.getElementById('main_title_text');
    const btnSubmit = document.getElementById('btn_submit_main');

    if (isNCC && !isKH) {
        // Chỉ là Nhà Cung Cấp
        container.classList.add('bg-dual-highlight');
        mainHeading.className = "fw-bold text-warning mb-1";
        mainIcon.className = "bi bi-truck me-2";
        mainTitleText.innerText = "THÊM MỚI NHÀ CUNG CẤP VẬT TƯ";
        btnSubmit.className = "btn btn-warning text-dark w-100 py-3 rounded-pill fw-bold shadow";
        if (maInput && (maInput.value === '' || maInput.value.startsWith('KH-'))) {
            maInput.value = 'NCC-';
        }
        sectionTitles.forEach(el => el.style.borderLeftColor = '#d97706');
        groupSelectBox.style.display = 'none'; // Ẩn nhóm giá bán nếu thuần NCC
    } else if (isKH && isNCC) {
        // Vừa là Khách Hàng vừa là Nhà Cung Cấp (Đối tác hỗn hợp)
        container.classList.add('bg-dual-highlight');
        mainHeading.className = "fw-bold text-success mb-1";
        mainIcon.className = "bi bi-shuffle me-2";
        mainTitleText.innerText = "THIẾT LẬP ĐỐI TÁC SONG HÀNH (KH & NCC)";
        btnSubmit.className = "btn btn-success text-white w-100 py-3 rounded-pill fw-bold shadow";
        if (maInput && maInput.value === '') {
            maInput.value = 'KH-';
        }
        sectionTitles.forEach(el => el.style.borderLeftColor = '#198754');
        groupSelectBox.style.display = 'block';
    } else {
        // Mặc định thuần Khách Hàng
        container.classList.remove('bg-dual-highlight');
        mainHeading.className = "fw-bold text-primary mb-1";
        mainIcon.className = "bi bi-handshake me-2";
        mainTitleText.innerText = "THIẾT LẬP HỒ SƠ KHÁCH HÀNG";
        btnSubmit.className = "btn btn-primary w-100 py-3 rounded-pill fw-bold shadow";
        if (maInput && (maInput.value === '' || maInput.value.startsWith('NCC-'))) {
            maInput.value = 'KH-';
        }
        sectionTitles.forEach(el => el.style.borderLeftColor = '#0d6efd');
        groupSelectBox.style.display = 'block';
    }
}

function toggleCreditFields() {
    const val = document.getElementById('loai_dieu_khoan').value;
    const boxSoNgay = document.getElementById('box_so_ngay_no');
    const boxNgayChot = document.getElementById('box_ngay_chot');
    const boxGiaHan = document.getElementById('box_gia_han');

    boxSoNgay.classList.add('d-none');
    boxNgayChot.classList.add('d-none');
    boxGiaHan.classList.add('d-none');

    if (val === 'THEO_NGAY') {
        boxSoNgay.classList.remove('d-none');
    } else if (val === 'CHOT_CUOI_THANG') {
        boxGiaHan.classList.remove('d-none');
    } else if (val === 'CHOT_NGAY_CO_DINH') {
        boxNgayChot.classList.remove('d-none');
        boxGiaHan.classList.remove('d-none');
    }
}

function addBank() {
    const html = `
    <div class="repeater-item animate__animated animate__fadeIn">
        <button type="button" class="btn-remove" onclick="this.parentElement.remove()">&times;</button>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="small fw-bold">Số tài khoản</label>
                <input type="text" name="ngan_hang[${bankCount}][so_tai_khoan]" class="form-control form-control-sm" placeholder="Nhập số tài khoản...">
            </div>
            <div class="col-md-8">
                <label class="small fw-bold">Tên ngân hàng</label>
                <input type="text" name="ngan_hang[${bankCount}][ten_ngan_hang]" class="form-control form-control-sm" placeholder="Ví dụ: Vietcombank, MBBank...">
            </div>
            <div class="col-md-6">
                <label class="small fw-bold">Chi nhánh</label>
                <input type="text" name="ngan_hang[${bankCount}][chi_nhanh_nh]" class="form-control form-control-sm" placeholder="Chi nhánh ngân hàng">
            </div>
            <div class="col-md-6">
                <label class="small fw-bold">Tỉnh / Thành phố</label>
                <input type="text" name="ngan_hang[${bankCount}][tinh_thanh_nh]" class="form-control form-control-sm" placeholder="Tỉnh hoặc thành phố">
            </div>
        </div>
    </div>`;
    document.getElementById('bank-container').insertAdjacentHTML('beforeend', html);
    bankCount++;
}

function addEmail() {
    const html = `
    <div class="input-group mb-2 animate__animated animate__fadeIn">
        <input type="email" name="email_KH[]" class="form-control" placeholder="vi_du@congty.com">
        <button type="button" class="btn btn-outline-danger" onclick="this.parentElement.remove()">×</button>
    </div>`;
    document.getElementById('email-container').insertAdjacentHTML('beforeend', html);
}

function addAddress() {
    const html = `
    <div class="repeater-item animate__animated animate__fadeIn">
        <button type="button" class="btn-remove" onclick="this.parentElement.remove()">&times;</button>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="small fw-bold">Tên gợi nhớ</label>
                <input type="text" name="dia_chi[${addressCount}][ten_kho]" class="form-control form-control-sm" placeholder="Tên chi nhánh/kho">
            </div>
            <div class="col-md-8">
                <label class="small fw-bold">Địa chỉ giao nhận chi tiết <span class="text-danger">*</span></label>
                <input type="text" name="dia_chi[${addressCount}][chi_tiet]" class="form-control form-control-sm" placeholder="Địa chỉ chi tiết" required>
            </div>
            <div class="col-12">
                <label class="small fw-bold text-primary"><i class="bi bi-geo-alt-fill me-1"></i>Tọa độ GPS / Định vị chi tiết</label>
                <input type="text" name="dia_chi[${addressCount}][dinh_vi_chi_tiet]" class="form-control form-control-sm" placeholder="Tọa độ hoặc link chia sẻ vị trí Maps">
            </div>
            <div class="col-md-6">
                <label class="small fw-bold">Người nhận</label>
                <input type="text" name="dia_chi[${addressCount}][nguoi_nhan]" class="form-control form-control-sm" placeholder="Họ tên">
            </div>
            <div class="col-md-6">
                <label class="small fw-bold">SĐT nhận hàng</label>
                <input type="text" name="dia_chi[${addressCount}][sdt]" class="form-control form-control-sm" placeholder="Số điện thoại">
            </div>
        </div>
    </div>`;
    document.getElementById('address-container').insertAdjacentHTML('beforeend', html);
    addressCount++;
}

function addContact() {
    const html = `
    <div class="repeater-item animate__animated animate__fadeIn">
        <button type="button" class="btn-remove" onclick="this.parentElement.remove()">&times;</button>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="small fw-bold">Họ và tên</label>
                <input type="text" name="lien_he[${contactCount}][ho_ten]" class="form-control form-control-sm">
            </div>
            <div class="col-md-4">
                <label class="small fw-bold">Chức vụ</label>
                <select name="lien_he[${contactCount}][chuc_vu]" class="form-select form-select-sm">
                    <option value="MUA_HANG">Kinh doanh / Mua hàng</option>
                    <option value="KE_TOAN">Kế toán</option>
                    <option value="THU_KHO">Thủ kho</option>
                    <option value="GIA_DOC">Giám đốc</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="small fw-bold">Số điện thoại</label>
                <input type="text" name="lien_he[${contactCount}][sdt]" class="form-control form-control-sm">
            </div>
        </div>
    </div>`;
    document.getElementById('contact-container').insertAdjacentHTML('beforeend', html);
    contactCount++;
}

document.getElementById('ten_kh').addEventListener('input', function() {
    this.value = this.value.toUpperCase();
});

window.onload = function() {
    toggleCreditFields();
    handleRoleChange();
};
</script>
</body>
</html>