@props(['href', 'icon' => null, 'active' => null])

@php
    $active ??= request()->url() === $href;
@endphp

<a href="{{ $href }}" @class(['nav-link', 'active' => $active])
   @if($active) aria-current="{{ in_array($href, [request()->url(), request()->fullUrl()], true) ? 'page' : 'location' }}" @endif>
    @if($icon)
        <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
    @endif
    <span>{{ $slot }}</span>
</a>
