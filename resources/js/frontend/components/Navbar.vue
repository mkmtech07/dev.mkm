<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import MenuNavItem from './MenuNavItem.vue';
import { siteSettings } from '../siteSettings';

const fallbackItems = [
    { id: 'fallback-home', title: 'Home', url: '/', target: '_self', children: [] },
    { id: 'fallback-about', title: 'About', url: '/about', target: '_self', children: [] },
    { id: 'fallback-services', title: 'Services', url: '/services', target: '_self', children: [] },
    { id: 'fallback-gallery', title: 'Gallery', url: '/gallery', target: '_self', children: [] },
    { id: 'fallback-blog', title: 'Blog', url: '/blog', target: '_self', children: [] },
    { id: 'fallback-contact', title: 'Contact', url: '/contact', target: '_self', children: [] },
];

const items = ref(fallbackItems);
const requestController = new AbortController();

onMounted(async () => {
    try {
        const response = await fetch('/api/menus/header', {
            headers: { Accept: 'application/json' },
            signal: requestController.signal,
        });

        if (! response.ok) {
            return;
        }

        const payload = await response.json();
        const menuItems = payload.data?.items;

        if (Array.isArray(menuItems) && menuItems.length) {
            items.value = menuItems;
        }
    } catch (error) {
        if (error.name !== 'AbortError') {
            items.value = fallbackItems;
        }
    }
});

onBeforeUnmount(() => requestController.abort());
</script>

<template>
    <nav class="site-navbar navbar navbar-expand-lg navbar-light bg-white sticky-top">
        <div class="container">
            <RouterLink class="site-brand navbar-brand d-flex align-items-center gap-2 fw-bold" to="/">
                <img
                    v-if="siteSettings.logoUrl"
                    class="site-logo"
                    :src="siteSettings.logoUrl"
                    :alt="`${siteSettings.siteName} logo`"
                >
                <span v-else>{{ siteSettings.siteName }}</span>
            </RouterLink>

            <button
                class="site-navbar-toggler navbar-toggler"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#frontendNavbar"
                aria-controls="frontendNavbar"
                aria-expanded="false"
                aria-label="Toggle navigation"
            >
                <span class="navbar-toggler-icon"></span>
            </button>

            <div id="frontendNavbar" class="site-navbar-collapse collapse navbar-collapse">
                <ul class="site-nav-list navbar-nav ms-auto mb-2 mb-lg-0 align-items-lg-center gap-lg-1">
                    <MenuNavItem
                        v-for="item in items"
                        :key="item.id || `${item.title}-${item.url}`"
                        :item="item"
                        root
                    />
                </ul>
            </div>
        </div>
    </nav>
</template>

<style scoped>
.site-navbar {
    --bs-navbar-padding-y: 0;
    --navbar-height: 4.125rem;
    min-height: var(--navbar-height);
    border-bottom: 1px solid rgba(15, 23, 42, 0.07);
    box-shadow: 0 0.35rem 1rem rgba(15, 23, 42, 0.04);
}

.site-navbar > .container {
    min-height: var(--navbar-height);
}

.site-brand {
    min-width: 0;
    margin-right: 1.5rem;
    padding-block: 0;
    color: #172033;
    letter-spacing: 0;
}

.site-logo {
    height: 42px;
    max-width: 142px;
    object-fit: contain;
}

:deep(.nav-link) {
    position: relative;
    border-radius: 0.35rem;
    color: #354052;
    font-size: 0.95rem;
    font-weight: 500;
    padding: 0.45rem 0.55rem;
    transition: color 240ms ease, background-color 240ms ease, box-shadow 240ms ease;
}

:deep(.nav-link:hover),
:deep(.nav-link.router-link-exact-active) {
    color: var(--site-primary-color);
    background: transparent;
}

:deep(.nav-link:not(.nav-cta-link)::after) {
    position: absolute;
    right: 0.55rem;
    bottom: 0.18rem;
    left: 0.55rem;
    height: 2px;
    border-radius: 999px;
    background: var(--site-primary-color);
    content: "";
    opacity: 0;
    transform: scaleX(0.45);
    transition: opacity 240ms ease, transform 240ms var(--frontend-hover-ease, ease);
}

:deep(.nav-link:not(.nav-cta-link):hover::after),
:deep(.nav-link:not(.nav-cta-link).router-link-exact-active::after) {
    opacity: 1;
    transform: scaleX(1);
}

:deep(.nav-cta-link) {
    margin-left: 0.45rem;
    padding: 0.55rem 0.9rem;
    color: #fff !important;
    background: var(--site-primary-color);
    font-weight: 600;
    box-shadow: 0 0.45rem 0.95rem rgba(var(--bs-primary-rgb), 0.18);
}

:deep(.nav-cta-link:hover),
:deep(.nav-cta-link.router-link-exact-active) {
    color: #fff !important;
    background: var(--site-primary-color);
    box-shadow: 0 0.55rem 1.1rem rgba(var(--bs-primary-rgb), 0.22);
}

.site-navbar-toggler {
    border: 0;
    border-radius: 0.5rem;
    padding: 0.55rem;
}

.site-navbar-toggler:focus {
    box-shadow: 0 0 0 0.2rem rgba(var(--bs-primary-rgb), 0.22);
}

@media (max-width: 991.98px) {
    .site-navbar {
        --navbar-height: 4rem;
    }

    .site-logo {
        height: 36px;
        max-width: 124px;
    }

    .site-navbar-collapse {
        border-top: 1px solid rgba(15, 23, 42, 0.08);
        margin-top: 0.6rem;
        padding: 0.6rem 0 0.85rem;
    }

    .site-nav-list {
        gap: 0.25rem;
    }

    :deep(.nav-link) {
        padding: 0.65rem 0.75rem;
    }

    :deep(.nav-link:not(.nav-cta-link)::after) {
        right: auto;
        bottom: 0.45rem;
        left: 0.75rem;
        width: 2rem;
    }

    :deep(.nav-cta-link) {
        margin: 0.25rem 0 0;
        justify-content: center;
    }
}
</style>
