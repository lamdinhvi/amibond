<?php
/**
 * HỆ THỐNG AMIBOND - LOGIN CENTER
 * Chức năng: Xác thực người dùng và điều hướng phân quyền
 */
require 'config.php'; // Đã bao gồm ob_start() và session_start()

// 1. KIỂM TRA TRẠNG THÁI ĐÃ ĐĂNG NHẬP
if (isset($_SESSION['user_id'])) {
    // Nếu đã đăng nhập, điều hướng về trang chủ hoặc trang theo role
    header("Location: index.php");
    exit;
}

$error = '';

// 2. XỬ LÝ DỮ LIỆU ĐĂNG NHẬP
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    if (!empty($username) && !empty($password)) {
        // Truy vấn tìm người dùng đang hoạt động
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND status = 1 LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        // Kiểm tra mật khẩu (Sử dụng password_verify)
        if ($user && password_verify($password, $user['password'])) {
            
            // Tái tạo ID session để chống tấn công Session Fixation
            session_regenerate_id(true);

            // Lưu thông tin vào Session
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['username']  = $user['username'];
            $_SESSION['fullname']  = $user['fullname'];
            $_SESSION['role']      = $user['role']; 

            // 3. ĐIỀU HƯỚNG THÔNG MINH THEO VAI TRÒ
            switch ($user['role']) {
                case 'ke_toan': 
                    header("Location: " . BASE_URL . "khach_hang/customers.php"); 
                    break;
                case 'san_xuat': 
                    header("Location: " . BASE_URL . "production_order.php"); 
                    break;
                case 'kho': 
                    header("Location: " . BASE_URL . "ql_kho/manage_finished_goods.php"); 
                    break;
                case 'admin':
                    header("Location: " . BASE_URL . "index.php");
                    break;
                default: 
                    header("Location: " . BASE_URL . "login.php?error=access_denied"); 
                    break;
            }
            exit;
        } else {
            $error = 'Tài khoản hoặc mật khẩu không chính xác!';
        }
    } else {
        $error = 'Vui lòng nhập đầy đủ thông tin!';
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập | AMIBOND ERP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root { --ami-navy: #0f172a; --ami-blue: #3b82f6; }
        body { 
            background: #f8fafc; 
            height: 100vh; display: flex; align-items: center; justify-content: center;
            font-family: 'Inter', sans-serif;
        }
        .login-card {
            border: none; border-radius: 24px; background: #fff;
            box-shadow: 0 25px 50px -12px rgba(0,0,0,0.1); width: 100%; max-width: 420px;
            overflow: hidden;
        }
        .brand-section {
            background: var(--ami-navy); padding: 40px; text-align: center; color: white;
        }
        .form-section { padding: 40px; }
        .form-control {
            border-radius: 12px; padding: 12px 15px; border: 2px solid #f1f5f9; background: #f8fafc;
        }
        .form-control:focus {
            border-color: var(--ami-blue); background: #fff; box-shadow: none;
        }
        .btn-login {
            background: var(--ami-blue); color: white; font-weight: 700; border-radius: 12px;
            padding: 14px; width: 100%; border: none; transition: 0.3s;
            text-transform: uppercase; letter-spacing: 1px;
        }
        .btn-login:hover { background: #2563eb; transform: translateY(-2px); box-shadow: 0 10px 15px -3px rgba(59, 130, 246, 0.3); }
        .error-alert {
            font-size: 0.85rem; color: #ef4444; background: #fee2e2;
            padding: 12px; border-radius: 12px; margin-bottom: 25px; border: 1px solid #fecaca;
        }
    </style>
</head>
<body>

    <div class="login-card">
        <div class="brand-section">
            <h2 class="fw-bold m-0"><i class="bi bi-shield-lock-fill me-2"></i>AMIBOND</h2>
            <p class="small opacity-50 mb-0">HỆ THỐNG ĐIỀU HÀNH ERP</p>
        </div>
        
        <div class="form-section">
            <h5 class="fw-bold mb-4 text-dark text-center">Xác thực người dùng</h5>
            
            <?php if($error): ?>
                <div class="error-alert animate__animated animate__shakeX">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?= $error ?>
                </div>
            <?php endif; ?>

            <form action="" method="POST" autocomplete="off">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted text-uppercase">Tên đăng nhập</label>
                    <input type="text" name="username" class="form-control" placeholder="Nhập username..." required autofocus>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-bold text-muted text-uppercase">Mật khẩu</label>
                    <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                </div>

                <button type="submit" class="btn-login">Đăng nhập</button>
            </form>
            
            <div class="mt-4 pt-3 border-top text-center">
                <p class="small text-muted mb-0">Hỗ trợ: <span class="fw-bold text-dark">AMI VI</span></p>
            </div>
        </div>
    </div>

</body>
</html>