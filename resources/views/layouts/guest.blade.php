<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Mico Ceylon Organics')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { font-family: 'Poppins', sans-serif; background: linear-gradient(135deg, #1b5e20 0%, #2e7d32 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .login-card { background: #fff; border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,.2); padding: 40px 36px; width: 100%; max-width: 420px; }
        .brand-logo { text-align: center; margin-bottom: 28px; }
        .brand-logo .icon-circle { width: 60px; height: 60px; border-radius: 50%; background: #2e7d32; display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; }
        .brand-logo .icon-circle i { color: #fff; font-size: 26px; }
        .brand-logo h1 { font-size: 1.3rem; font-weight: 700; color: #1b5e20; margin: 0; }
        .brand-logo p { font-size: 12px; color: #64748b; margin: 2px 0 0; }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="brand-logo">
            <div class="icon-circle"><i class="fas fa-leaf"></i></div>
            <h1>Mico Ceylon Organics</h1>
            <p>Inventory Management System</p>
        </div>
        {{ $slot }}
    </div>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</body>
</html>
