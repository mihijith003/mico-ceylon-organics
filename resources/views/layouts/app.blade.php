<!DOCTYPE html>
@php
    $segments = explode('/', trim(request()->path(), '/'));
    $segment1 = $segments[0] ?? '';
    $segment2 = $segments[1] ?? '';
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Mico Ceylon Organics — Inventory')</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <!-- Bootstrap 4.6 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css">

    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap4.min.css">

    <!-- Select2 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@ttskch/select2-bootstrap4-theme@1.5.2/dist/select2-bootstrap4.min.css">

    <!-- jQuery & Bootstrap JS -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/feather-icons/dist/feather.min.js"></script>

    <!-- Sidebar collapse: no flash -->
    <script>
        try {
            if (localStorage.getItem('mico.sidebar') === 'collapsed') {
                document.documentElement.classList.add('sidebar-collapsed');
            }
        } catch (e) {}
        window.micoToggleSidebar = function () {
            var c = document.documentElement.classList.toggle('sidebar-collapsed');
            try { localStorage.setItem('mico.sidebar', c ? 'collapsed' : 'expanded'); } catch (e) {}
        };
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --primary: #2e7d32;
            --primary-dark: #1b5e20;
            --primary-tint: #e8f5e9;
            --primary-deep: #1b5e20;
            --surface: #ffffff;
            --light: #f4f7f4;
            --border-color: #e0e9e0;
            --muted: #667085;
            --neutral: #475569;
            --neutral-bg: #f1f5f1;
            --text: #0f1117;
            --ink: #1e293b;
            --on-hero: #ffffff;
            --sidebar-w: 240px;
        }
        html.sidebar-collapsed { --sidebar-w: 78px; }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        html { font-size: 19px; }

        body {
            font-family: 'Poppins', 'Inter', sans-serif;
            font-size: 1rem;
            background-color: var(--light);
            color: #333;
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* ── TOP NAVBAR ── */
        .topnav {
            position: fixed; top: 0; left: 0; right: 0; height: 60px;
            z-index: 1030;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            display: flex; align-items: center; justify-content: space-between;
            padding: 0 1.25rem;
            box-shadow: 0 0.15rem 1.75rem 0 rgba(33,40,50,0.15);
        }
        .navbar-brand {
            display: flex; align-items: center; color: white !important;
            font-size: 18px; font-weight: 700; text-decoration: none;
        }
        .brand-icon-circle {
            background: #fff; border-radius: 50%; width: 34px; height: 34px;
            display: flex; align-items: center; justify-content: center; margin-right: 10px;
        }
        .brand-icon-circle i { color: var(--primary); font-size: 16px; }
        .btn-toggle-sidebar {
            background: transparent; border: none; color: rgba(255,255,255,.85);
            font-size: 18px; padding: 8px 12px; border-radius: 6px; cursor: pointer;
            transition: background .2s, color .2s; margin-left: 10px;
        }
        .btn-toggle-sidebar:hover { background: rgba(255,255,255,.15); color: #fff; }
        .nav-right-items { display: flex; align-items: center; gap: 12px; margin-left: auto; }
        .nav-btn-icon {
            background: transparent; border: none; color: rgba(255,255,255,.85);
            font-size: 16px; width: 38px; height: 38px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center; cursor: pointer;
        }
        .nav-btn-icon:hover { background: rgba(255,255,255,.15); color: #fff; }
        .user-avatar-btn {
            width: 38px; height: 38px; border: 2px solid rgba(255,255,255,.3);
            border-radius: 50%; overflow: hidden; display: flex; align-items: center;
            justify-content: center; background: #fff; cursor: pointer;
        }
        .user-profile-menu {
            position: absolute; right: 0; top: 50px; width: 260px; background: #fff;
            border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,.15); z-index: 1050; overflow: hidden;
        }

        /* ── SIDEBAR ── */
        .sidebar {
            position: fixed; left: 0; top: 60px; height: calc(100vh - 60px);
            width: var(--sidebar-w); background: var(--surface);
            padding: 16px 14px 20px; z-index: 99; transition: width .25s ease;
            box-shadow: 0 0 15px rgba(0,0,0,.06); border-right: 1px solid var(--border-color);
            overflow-x: hidden; overflow-y: auto;
        }
        .sidebar .nav-heading {
            margin: 14px 0 4px; padding: 0 12px; font-size: 11px; font-weight: 700;
            letter-spacing: .08em; text-transform: uppercase; color: var(--muted); white-space: nowrap;
        }
        .sidebar .nav-list { margin: 0; padding: 0; list-style: none; }
        .sidebar li { position: relative; margin: 4px 0; list-style: none; }
        .sidebar li a {
            display: flex; align-items: center; gap: 14px; min-height: 44px; width: 100%;
            padding: 9px 14px 9px 12px; border-left: 3px solid transparent;
            border-radius: 10px; text-decoration: none; color: var(--neutral); transition: background .2s, color .2s;
        }
        .sidebar li a i { flex: 0 0 22px; width: 22px; text-align: center; font-size: 17px; color: var(--muted); }
        .sidebar .nav-label { font-size: 17px; font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidebar li a:hover { background: var(--neutral-bg); color: var(--text); }
        .sidebar li a:hover i { color: var(--text); }
        .sidebar li.active a {
            background: var(--primary-tint); color: var(--primary-deep);
            font-weight: 600; border-left-color: var(--primary-dark);
        }
        .sidebar li.active a i { color: var(--primary-deep); }

        @media (min-width: 769px) {
            html.sidebar-collapsed .sidebar { overflow: visible; padding: 8px 14px 16px; }
            html.sidebar-collapsed .sidebar .nav-heading {
                height: 1px; margin: 10px 8px; padding: 0; overflow: hidden;
                font-size: 0; background: var(--border-color);
            }
            html.sidebar-collapsed .sidebar li a { justify-content: center; padding: 0; border-left: 0; }
            html.sidebar-collapsed .sidebar li.active a { box-shadow: inset 3px 0 0 var(--primary-dark); }
            html.sidebar-collapsed .sidebar .nav-label {
                position: absolute; top: 50%; left: calc(100% + 14px);
                transform: translateY(-50%); z-index: 999; padding: 6px 12px;
                border-radius: 6px; background: var(--ink); color: var(--on-hero);
                font-size: 13px; font-weight: 600; opacity: 0; pointer-events: none;
                overflow: visible; transition: opacity .2s;
            }
            html.sidebar-collapsed .sidebar li:hover .nav-label,
            html.sidebar-collapsed .sidebar li:focus-within .nav-label { opacity: 1; }
        }
        .sidebar-backdrop { display: none; }

        /* ── CONTENT ── */
        .home-section {
            position: relative; background: var(--light); min-height: calc(100vh - 60px);
            margin-top: 60px; margin-left: var(--sidebar-w);
            width: calc(100% - var(--sidebar-w)); transition: margin-left .25s ease, width .25s ease;
            padding: 18px;
        }

        @media (max-width: 768px) {
            .sidebar { left: -260px; width: 240px; }
            html.sidebar-collapsed .sidebar { width: 240px; }
            .sidebar.mobile-open { left: 0; box-shadow: 0 0 30px rgba(0,0,0,.25); }
            .sidebar-backdrop.show { display: block; position: fixed; inset: 60px 0 0 0; background: rgba(15,17,23,.35); z-index: 98; }
            .home-section { margin-left: 0; width: 100%; }
        }

        /* ── UTILITY ── */
        .page-header { background: #fff; border-radius: 10px; padding: 14px 20px; margin-bottom: 18px; box-shadow: 0 1px 4px rgba(0,0,0,.06); }
        .page-header h1 { font-size: 1.3rem; font-weight: 600; color: var(--text); margin: 0; }
        .home-section .table { font-size: 0.94rem !important; }
        .border-left-primary { border-left: 4px solid var(--primary) !important; }
        .border-left-success { border-left: 4px solid #28a745 !important; }
        .border-left-info    { border-left: 4px solid #17a2b8 !important; }
        .border-left-warning { border-left: 4px solid #ffc107 !important; }
    </style>

    @yield('style')
</head>

<body x-data="{ mobileSidebarOpen: false, userMenuOpen: false }">
<div id="app">

    <!-- TOP NAVBAR -->
    <nav class="topnav">
        <div class="d-flex align-items-center">
            <a class="navbar-brand" href="{{ route(auth()->user()->homeRoute()) }}">
                <div class="brand-icon-circle"><i class="fas fa-leaf"></i></div>
                <span>Mico Ceylon Organics</span>
            </a>
            <button class="btn-toggle-sidebar" type="button" aria-label="Toggle sidebar">
                <i class="fas fa-bars"></i>
            </button>
        </div>

        <div class="nav-right-items">
            <div style="position: relative;" id="userMenuWrapper">
                <div class="user-avatar-btn" id="btnUserMenu" role="button" tabindex="0" aria-label="User menu">
                    <div id="navUserInitials" style="font-weight: 700; color: var(--primary); font-size: 14px;">
                        {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 2)) }}
                    </div>
                </div>
                <div id="userProfileMenu" class="user-profile-menu" style="display: none;">
                    <div style="padding: 14px; background: #f8fafc; text-align: center; border-bottom: 1px solid #e2e8f0;">
                        <div id="menuUserInitials" style="width: 44px; height: 44px; border-radius: 50%; background: var(--primary); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 16px; font-weight: bold; margin: 0 auto 6px;">
                            {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 2)) }}
                        </div>
                        <div id="menuUserName" style="font-weight: 700; color: #1e293b; font-size: 16px;">{{ auth()->user()->name ?? 'User' }}</div>
                        <div style="font-size: 13px; color: #64748b;">{{ auth()->user()->getRoleNames()->first() ?? '' }}</div>
                    </div>
                    <div style="padding: 8px;">
                        <button type="button" id="btnOpenAccountModal"
                                style="display: flex; align-items: center; gap: 10px; padding: 10px 12px; font-size: 15px; color: #1e293b; width: 100%; border: none; background: transparent; border-radius: 6px; cursor: pointer; text-align: left; white-space: nowrap;"
                                onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='transparent'">
                            <i class="fas fa-user-cog text-info"></i> Change Name / Password
                        </button>
                        <form method="POST" action="{{ route('logout') }}" style="margin: 0;">
                            @csrf
                            <button type="submit" style="display: flex; align-items: center; gap: 10px; padding: 10px 12px; font-size: 15px; color: #ef4444; width: 100%; border: none; background: transparent; border-radius: 6px; cursor: pointer; text-align: left; white-space: nowrap;"
                                    onmouseover="this.style.background='#fee2e2'" onmouseout="this.style.background='transparent'">
                                <i class="fas fa-sign-out-alt"></i> Logout
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <!-- SIDEBAR + CONTENT -->
    <div id="layoutSidenav">
        @include('layouts.sidebar')
        <div id="layoutSidenav_content">
            <section class="home-section">
                @if(session('success'))
                    <div class="alert alert-success alert-dismissible fade show py-2 px-3 small mb-3" role="alert">
                        <i class="fas fa-check-circle mr-1"></i> {{ session('success') }}
                        <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
                    </div>
                @endif
                @if(session('error'))
                    <div class="alert alert-danger alert-dismissible fade show py-2 px-3 small mb-3" role="alert">
                        <i class="fas fa-exclamation-circle mr-1"></i> {{ session('error') }}
                        <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
                    </div>
                @endif
                @yield('content')
            </section>
        </div>
    </div>
</div>

<!-- Account Settings Modal -->
<div class="modal fade" id="accountModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header py-2 bg-light">
                <h6 class="modal-title font-weight-bold"><i class="fas fa-user-cog mr-1 text-info"></i> Account Settings</h6>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <form id="accountForm">
                <div class="modal-body small">
                    <div class="form-group mb-2">
                        <label class="font-weight-bold">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="accName" class="form-control form-control-sm" value="{{ auth()->user()->name ?? '' }}" required maxlength="255">
                    </div>
                    <hr class="my-2">
                    <div class="text-muted mb-2">Leave password fields blank to keep your current password.</div>
                    <div class="form-group mb-2">
                        <label class="font-weight-bold">Current Password</label>
                        <input type="password" name="current_password" id="accCurPass" class="form-control form-control-sm">
                    </div>
                    <div class="form-group mb-2">
                        <label class="font-weight-bold">New Password</label>
                        <input type="password" name="password" id="accNewPass" class="form-control form-control-sm" minlength="8">
                    </div>
                    <div class="form-group mb-0">
                        <label class="font-weight-bold">Confirm New Password</label>
                        <input type="password" name="password_confirmation" id="accConfPass" class="form-control form-control-sm" minlength="8">
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info btn-sm font-weight-bold px-4">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap4.min.js"></script>
<script>
    $(document).ready(function () {
        if (typeof feather !== 'undefined') feather.replace();

        $(document).on('click', '.btn-toggle-sidebar', function () {
            if (window.innerWidth <= 768) {
                $('.sidebar').toggleClass('mobile-open');
                $('.sidebar-backdrop').toggleClass('show');
            } else {
                window.micoToggleSidebar();
            }
        });

        // Mobile sidebar close on backdrop click
        $(document).on('click', '.sidebar-backdrop', function () {
            $('.sidebar').removeClass('mobile-open');
            $(this).removeClass('show');
        });

        // User avatar dropdown toggle
        $('#btnUserMenu').on('click', function (e) {
            e.stopPropagation();
            $('#userProfileMenu').toggle();
        });
        $(document).on('click', function (e) {
            if (!$(e.target).closest('#userMenuWrapper').length) {
                $('#userProfileMenu').hide();
            }
        });
        $('#btnOpenAccountModal').on('click', function () {
            $('#userProfileMenu').hide();
            $('#accCurPass, #accNewPass, #accConfPass').val('');
            $('#accountModal').modal('show');
        });
        $('#accountForm').on('submit', function (e) {
            e.preventDefault();
            $.ajax({
                url: "{{ route('account.update') }}",
                type: 'POST',
                data: $(this).serialize(),
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), 'Accept': 'application/json' },
                success: function (res) {
                    $('#accountModal').modal('hide');
                    $('#navUserInitials, #menuUserInitials').text(res.initials);
                    $('#menuUserName').text(res.name);
                    Swal.fire({ icon: 'success', title: 'Updated', text: res.message, timer: 1500, showConfirmButton: false });
                },
                error: function (xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not update account.';
                    Swal.fire({ icon: 'error', title: 'Error', text: msg });
                }
            });
        });
    });
</script>
@yield('scripts')
@stack('scripts')
</body>
</html>
