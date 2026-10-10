<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<style>
    :root { --sidebar-width: 260px; --ami-blue: #0046ad; --ami-light: #f8faff; }
    body { background-color: #f0f2f5; font-family: 'Segoe UI', sans-serif; }
    
    .sidebar { 
        width: var(--sidebar-width); 
        height: 100vh; 
        position: fixed; 
        left: 0; 
        top: 0; 
        background: #fff; 
        border-right: 1px solid #e0e0e0; 
        padding: 20px; 
        z-index: 1000; 
        overflow-y: auto; 
        overflow-x: hidden; 
        scroll-behavior: smooth;
        scrollbar-width: thin;
    }

    /* Tùy chỉnh thanh cuộn Sidebar cho đẹp */
    .sidebar::-webkit-scrollbar { width: 5px; }
    .sidebar::-webkit-scrollbar-thumb { background: #dee2e6; border-radius: 10px; }
    .sidebar::-webkit-scrollbar-track { background: transparent; }

    .main-content { margin-left: var(--sidebar-width); padding: 40px; min-height: 100vh; }
    
    .brand-logo { font-size: 1.5rem; font-weight: 800; color: var(--ami-blue); margin-bottom: 30px; display: block; text-align: center; text-decoration: none; }
    
    .nav-link { color: #444; padding: 12px 15px; border-radius: 10px; margin-bottom: 5px; font-weight: 600; display: flex; align-items: center; transition: 0.2s; text-decoration: none; }
    .nav-link:hover { background: var(--ami-light); color: var(--ami-blue); }
    .nav-link.active { background: var(--ami-blue); color: #fff !important; }
    .nav-link i { margin-right: 12px; font-size: 1.1rem; }
    
    .section-nav-title { font-size: 0.75rem; font-weight: 800; color: #adb5bd; text-uppercase; margin: 20px 0 10px 10px; letter-spacing: 1.2px; }
    
    .card-custom { border: none; border-radius: 15px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
</style>