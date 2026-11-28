@props(['label', 'icon', 'active' => false])

<details class="admin-menu-group" @if($active) open @endif>
    <summary @class(['nav-link', 'admin-menu-toggle', 'active' => $active])>
        <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
        <span>{{ $label }}</span>
        <i class="bi bi-chevron-down admin-menu-chevron" aria-hidden="true"></i>
    </summary>
    <div class="admin-submenu">
        {{ $slot }}
    </div>
</details>
