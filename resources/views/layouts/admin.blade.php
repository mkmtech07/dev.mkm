<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@yield('title', 'Dashboard') | {{ $websiteSettings->site_name ?: 'CMS Website' }}</title>

        @if ($websiteSettings->favicon)
            <link rel="icon" href="{{ asset($websiteSettings->favicon) }}">
        @endif

        @vite(['resources/css/admin.css', 'resources/js/admin.js'])
        @stack('styles')
    </head>
    <body>
        <aside class="admin-sidebar">
            <a class="admin-brand" href="{{ route($businessWorkspace ? 'admin.business.dashboard' : 'admin.dashboard') }}">
                @if ($websiteSettings->logo)
                    <img
                        class="admin-brand-logo"
                        src="{{ asset($websiteSettings->logo) }}"
                        alt="{{ $websiteSettings->site_name ?: 'CMS Website' }} logo"
                    >
                @else
                    <span class="admin-brand-mark" aria-hidden="true">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/>
                        </svg>
                    </span>
                @endif
                <span>{{ $websiteSettings->site_name ?: 'CMS Website' }}</span>
            </a>

            @php($adminUser = auth()->user())
            <nav class="nav flex-column pb-4" aria-label="{{ $businessWorkspace ? 'Business navigation' : 'Admin navigation' }}">
                @if($businessWorkspace)
                    @include('layouts.admin.business-navigation')
                @else
                    @include('layouts.admin.platform-navigation')
                @endif
            </nav>
        </aside>

        <div class="sidebar-overlay" data-sidebar-overlay></div>

        <div class="admin-main">
            <header class="admin-header">
                <div class="d-flex align-items-center gap-3">
                    <button class="btn btn-light admin-icon-button d-lg-none" type="button" data-sidebar-toggle aria-label="Toggle sidebar">
                        <i class="bi bi-list"></i>
                    </button>
                    <div>
                        <h1 class="page-title">@yield('page-title', 'Dashboard')</h1>
                        @hasSection('breadcrumb')
                            <div class="admin-breadcrumb">@yield('breadcrumb')</div>
                        @endif
                    </div>
                </div>

                <div class="admin-header-actions">
                @include('admin.business.switcher')
                @if($businessWorkspace && $availableBranches->isNotEmpty())
                    @include('admin.business.branches.switcher')
                @endif

                @unless($businessWorkspace)
                <a class="btn btn-light admin-icon-button" href="{{ url('/') }}" target="_blank" rel="noopener" aria-label="Visit website">
                    <i class="bi bi-box-arrow-up-right"></i>
                    <span class="d-none d-xl-inline">Visit site</span>
                </a>

                @if($adminUser->hasPermission('tenants.switch') && $adminTenants->isNotEmpty())
                <form class="admin-tenant-switcher d-none d-md-flex align-items-center gap-2" method="POST" action="{{ route('admin.tenants.switch') }}">
                    @csrf
                    <label class="small text-secondary mb-0 text-nowrap" for="admin_tenant_id">CMS site</label>
                    <select class="form-select form-select-sm" id="admin_tenant_id" name="tenant_id" onchange="this.form.submit()">
                        @foreach($adminTenants as $tenantOption)
                            <option value="{{ $tenantOption->id }}" @selected($adminCurrentTenant?->id === $tenantOption->id)>
                                {{ $tenantOption->name }}{{ $tenantOption->is_demo ? ' (Demo)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </form>
                @endif

                @if($adminUser->hasPermission('notifications.view'))
                <div class="dropdown" data-notification-dropdown
                     data-index-url="{{ route('admin.api.notifications.index') }}"
                     data-count-url="{{ route('admin.api.notifications.unread-count') }}"
                     @if($adminUser->hasPermission('notifications.mark_read')) data-mark-all-url="{{ route('admin.api.notifications.mark-all-read') }}" @endif>
                    <button class="btn btn-light admin-icon-button position-relative"
                            type="button"
                            data-bs-toggle="dropdown"
                            data-bs-auto-close="outside"
                            aria-expanded="false"
                            aria-label="Notifications">
                        <i class="bi bi-bell"></i>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger {{ $adminNotificationUnreadCount ? '' : 'd-none' }}"
                              data-notification-count>{{ $adminNotificationUnreadCount }}</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shadow-sm border-0 notification-dropdown-menu p-0">
                        <div class="d-flex justify-content-between align-items-center gap-2 px-3 py-2 border-bottom">
                            <div class="fw-semibold">Notifications</div>
                            @if($adminUser->hasPermission('notifications.mark_read'))
                                <form method="POST" action="{{ route('admin.notifications.mark-all-read') }}" data-notifications-mark-all>
                                    @csrf
                                    <button class="btn btn-sm btn-link text-decoration-none p-0" type="submit">Mark all read</button>
                                </form>
                            @endif
                        </div>
                        <div data-notification-list>
                            @forelse($adminHeaderNotifications as $notification)
                                <a class="dropdown-item notification-dropdown-item {{ $notification->is_read ? '' : 'unread' }}"
                                   href="{{ $notification->targetUrl() }}"
                                   data-notification-link
                                   data-notification-id="{{ $notification->id }}"
                                   @if($adminUser->hasPermission('notifications.mark_read')) data-mark-url="{{ route('admin.api.notifications.mark-read', $notification) }}" @endif>
                                    <div class="d-flex justify-content-between gap-2">
                                        <span class="fw-semibold text-truncate">{{ $notification->title }}</span>
                                        <span class="badge {{ $notification->typeClass() }}">{{ \App\Models\AdminNotification::label($notification->type) }}</span>
                                    </div>
                                    <div class="small text-secondary text-truncate">{{ $notification->message ?: \App\Models\AdminNotification::label($notification->module) }}</div>
                                    <div class="small text-secondary">{{ $notification->created_at?->diffForHumans() }}</div>
                                </a>
                            @empty
                                <div class="px-3 py-4 text-center text-secondary small" data-notification-empty>No unread notifications.</div>
                            @endforelse
                        </div>
                        <div class="border-top p-2">
                            <a class="btn btn-sm btn-outline-primary w-100" href="{{ route('admin.notifications.index') }}">View All</a>
                        </div>
                    </div>
                </div>
                @endif
                @endunless

                <div class="dropdown">
                    <button class="btn btn-light dropdown-toggle admin-profile-button"
                            type="button"
                            data-bs-toggle="dropdown"
                            aria-expanded="false">
                        <span class="admin-avatar" aria-hidden="true">{{ str(auth()->user()->name)->substr(0, 1)->upper() }}</span>
                        <span class="d-none d-sm-inline">{{ auth()->user()->name }}</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0">
                        <li>
                            <a class="dropdown-item" href="{{ route('profile.edit') }}">
                                <i class="bi bi-person me-2"></i>Profile
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button class="dropdown-item text-danger" type="submit">
                                    <i class="bi bi-box-arrow-right me-2"></i>Log out
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
                </div>
            </header>

            <main class="admin-content">
                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif
                @if (session('error'))
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                @yield('content')
            </main>

            <footer class="admin-footer">
                <span>{{ $websiteSettings->site_name ?: 'CMS Website' }} Admin</span>
                <span class="text-secondary">{{ $businessWorkspace ? 'Business workspace' : 'Laravel CMS control panel' }}</span>
            </footer>
        </div>

        @stack('scripts')
    </body>
</html>
