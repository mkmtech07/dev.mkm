<script setup>
import DOMPurify from 'dompurify';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { siteSettings } from '../siteSettings';

const currentYear = new Date().getFullYear();
const fallbackData = {
    settings: {
        footer_logo: siteSettings.logoUrl,
        footer_description: siteSettings.tagline || `${siteSettings.siteName} helps businesses work smarter with dependable digital solutions.`,
        phone: null,
        email: null,
        whatsapp: null,
        address: null,
        copyright_text: `© ${currentYear} ${siteSettings.siteName}. All rights reserved.`,
        newsletter_status: false,
    },
    sections: [
        {
            title: 'About',
            type: 'about',
            content: `Practical technology and thoughtful service from ${siteSettings.siteName}.`,
            links: [],
        },
        {
            title: 'Quick Links',
            type: 'links',
            content: null,
            links: [
                { title: 'Home', url: '/', target: '_self' },
                { title: 'About', url: '/about', target: '_self' },
                { title: 'Services', url: '/services', target: '_self' },
                { title: 'Gallery', url: '/gallery', target: '_self' },
                { title: 'Blog', url: '/blog', target: '_self' },
                { title: 'Contact', url: '/contact', target: '_self' },
            ],
        },
        {
            title: 'Contact',
            type: 'contact',
            content: 'Have a question? Send us a message through the contact page.',
            links: [{ title: 'Contact us', url: '/contact', target: '_self' }],
        },
        {
            title: 'Follow Us',
            type: 'social',
            content: null,
            links: [],
        },
    ],
    social_links: [],
};

const fallbackSocialLinks = [
    { platform: 'Facebook', url: '#', icon: null, target: '_self' },
    { platform: 'Instagram', url: '#', icon: null, target: '_self' },
    { platform: 'LinkedIn', url: '#', icon: null, target: '_self' },
];

const footerData = ref(null);
const footerReady = ref(false);
const requestController = new AbortController();
const newsletterEmail = ref('');
const newsletterLoading = ref(false);
const newsletterSuccess = ref('');
const newsletterError = ref('');
const newsletterValidation = ref({});
let newsletterController;

const resolvedFooterData = computed(() => footerData.value || fallbackData);

const settings = computed(() => {
    const footerSettings = resolvedFooterData.value.settings || {};

    return {
        ...fallbackData.settings,
        ...footerSettings,
        footer_logo: footerSettings.footer_logo || siteSettings.whiteLogoUrl || siteSettings.logoUrl,
        footer_description: footerSettings.footer_description || siteSettings.tagline,
        phone: footerSettings.phone || siteSettings.phone,
        email: footerSettings.email || siteSettings.email,
        whatsapp: footerSettings.whatsapp || siteSettings.whatsapp,
        address: footerSettings.address || siteSettings.address,
    };
});
const sections = computed(() => (resolvedFooterData.value.sections || []).filter((section) => (
    section.type !== 'newsletter' || settings.value.newsletter_status
)));
const socialLinks = computed(() => {
    if (resolvedFooterData.value.social_links?.length) return resolvedFooterData.value.social_links;

    const globalLinks = [
        { platform: 'Facebook', url: siteSettings.facebookUrl, icon: 'bi bi-facebook', target: '_blank' },
        { platform: 'Instagram', url: siteSettings.instagramUrl, icon: 'bi bi-instagram', target: '_blank' },
        { platform: 'LinkedIn', url: siteSettings.linkedinUrl, icon: 'bi bi-linkedin', target: '_blank' },
        { platform: 'YouTube', url: siteSettings.youtubeUrl, icon: 'bi bi-youtube', target: '_blank' },
        { platform: 'Twitter / X', url: siteSettings.twitterUrl, icon: 'bi bi-twitter-x', target: '_blank' },
    ].filter((link) => link.url);

    return globalLinks.length ? globalLinks : fallbackSocialLinks;
});
const hasSection = (type) => sections.value.some((section) => section.type === type);
const isInternal = (link) => (
    link?.target !== '_blank'
    && typeof link?.url === 'string'
    && link.url.startsWith('/')
    && ! link.url.startsWith('//')
);
const whatsappUrl = computed(() => {
    const number = String(settings.value.whatsapp || '').replace(/[^0-9]/g, '');
    return number ? `https://wa.me/${number}` : null;
});
const defaultSocialIcons = {
    facebook: 'bi bi-facebook',
    instagram: 'bi bi-instagram',
    linkedin: 'bi bi-linkedin',
    youtube: 'bi bi-youtube',
    'twitter / x': 'bi bi-twitter-x',
    twitter: 'bi bi-twitter-x',
    x: 'bi bi-twitter-x',
};
const socialIcon = (social) => (
    social.icon || defaultSocialIcons[String(social.platform || '').toLowerCase()] || ''
);
const safeFooterContent = (content) => DOMPurify.sanitize(content || '', {
    USE_PROFILES: { html: true },
});

const subscribeNewsletter = async () => {
    if (newsletterLoading.value) return;

    newsletterController?.abort();
    newsletterController = new AbortController();
    newsletterLoading.value = true;
    newsletterSuccess.value = '';
    newsletterError.value = '';
    newsletterValidation.value = {};

    try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        const response = await fetch('/api/newsletter/subscribe', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ email: newsletterEmail.value, source: 'footer', website: '' }),
            signal: newsletterController.signal,
        });
        const payload = await response.json().catch(() => ({}));

        if (response.status === 422) {
            newsletterValidation.value = payload.errors || {};
            throw new Error(newsletterValidation.value.email?.[0] || 'Please enter a valid email address.');
        }
        if (! response.ok) throw new Error(payload.message || 'Subscription is temporarily unavailable.');

        newsletterSuccess.value = payload.message || 'Thank you for subscribing.';
        newsletterEmail.value = '';
    } catch (error) {
        if (error.name !== 'AbortError') newsletterError.value = error.message || 'Subscription is temporarily unavailable.';
    } finally {
        newsletterLoading.value = false;
    }
};

onMounted(async () => {
    try {
        const response = await fetch('/api/footer', {
            headers: { Accept: 'application/json' },
            signal: requestController.signal,
        });

        if (! response.ok) {
            footerData.value = fallbackData;
            return;
        }

        const payload = await response.json();
        footerData.value = payload.settings
            ? {
                settings: payload.settings,
                sections: Array.isArray(payload.sections) ? payload.sections : [],
                social_links: Array.isArray(payload.social_links) ? payload.social_links : [],
            }
            : fallbackData;
    } catch (error) {
        if (error.name !== 'AbortError') footerData.value = fallbackData;
    } finally {
        footerReady.value = true;
    }
});

onBeforeUnmount(() => {
    requestController.abort();
    newsletterController?.abort();
});
</script>

<template>
    <footer v-if="footerReady" class="dynamic-footer site-footer bg-dark text-white animate-on-scroll fade-in">
        <div class="container py-5">
            <div class="footer-grid">
                <div class="footer-brand">
                    <img v-if="settings.footer_logo" class="footer-logo mb-3" :src="settings.footer_logo" :alt="`${siteSettings.siteName} footer logo`" loading="lazy" decoding="async" width="160" height="50">
                    <h2 v-else class="h4 fw-bold">{{ siteSettings.siteName }}</h2>
                    <div v-if="settings.footer_description" class="text-white-50 footer-copy" v-html="safeFooterContent(settings.footer_description)"></div>

                    <ul v-if="!hasSection('contact') && (settings.phone || settings.email || settings.address)" class="list-unstyled small text-white-50 mb-3">
                        <li v-if="settings.phone" class="mb-2"><a class="footer-link" :href="`tel:${settings.phone}`">{{ settings.phone }}</a></li>
                        <li v-if="settings.email" class="mb-2"><a class="footer-link" :href="`mailto:${settings.email}`">{{ settings.email }}</a></li>
                        <li v-if="settings.address" class="footer-copy">{{ settings.address }}</li>
                    </ul>

                    <div v-if="!hasSection('social') && socialLinks.length" class="footer-socials">
                        <a v-for="social in socialLinks" :key="`${social.platform}-${social.url}`" class="social-link" :href="social.url" :target="social.target" :rel="social.target === '_blank' ? 'noopener noreferrer' : null" :aria-label="social.platform">
                            <i v-if="socialIcon(social)" :class="socialIcon(social)" aria-hidden="true"></i><span v-else>{{ social.platform.slice(0, 1) }}</span>
                        </a>
                    </div>
                </div>

                <div v-for="section in sections" :key="`${section.type}-${section.title}`" class="footer-section">
                    <h2 class="h6 text-uppercase fw-bold mb-3">{{ section.title }}</h2>

                    <div v-if="['about', 'links', 'social', 'custom'].includes(section.type) && section.content" class="footer-copy text-white-50" v-html="safeFooterContent(section.content)"></div>

                    <template v-if="section.type === 'contact'">
                        <div v-if="section.content" class="footer-copy text-white-50" v-html="safeFooterContent(section.content)"></div>
                        <ul class="list-unstyled small mb-0">
                            <li v-if="settings.phone" class="mb-2"><a class="footer-link" :href="`tel:${settings.phone}`">{{ settings.phone }}</a></li>
                            <li v-if="settings.email" class="mb-2"><a class="footer-link" :href="`mailto:${settings.email}`">{{ settings.email }}</a></li>
                            <li v-if="whatsappUrl" class="mb-2"><a class="footer-link" :href="whatsappUrl" target="_blank" rel="noopener noreferrer">WhatsApp</a></li>
                            <li v-if="settings.address" class="footer-copy text-white-50">{{ settings.address }}</li>
                        </ul>
                    </template>

                    <div v-if="section.type === 'social'" class="footer-socials">
                        <a v-for="social in socialLinks" :key="`${social.platform}-${social.url}`" class="social-link" :href="social.url" :target="social.target" :rel="social.target === '_blank' ? 'noopener noreferrer' : null" :aria-label="social.platform">
                            <i v-if="socialIcon(social)" :class="socialIcon(social)" aria-hidden="true"></i><span v-else>{{ social.platform.slice(0, 1) }}</span>
                        </a>
                        <span v-if="!socialLinks.length" class="small text-white-50">No social profiles available.</span>
                    </div>

                    <template v-if="section.type === 'newsletter'">
                        <div v-if="section.content" class="footer-copy text-white-50" v-html="safeFooterContent(section.content)"></div>
                        <form class="newsletter-form" @submit.prevent="subscribeNewsletter">
                            <label class="visually-hidden" :for="`newsletter-email-${section.title}`">Email address</label>
                            <div class="input-group">
                                <input
                                    :id="`newsletter-email-${section.title}`"
                                    v-model.trim="newsletterEmail"
                                    class="form-control"
                                    :class="{ 'is-invalid': newsletterValidation.email }"
                                    type="email"
                                    autocomplete="email"
                                    placeholder="Your email address"
                                    required
                                    :disabled="newsletterLoading"
                                >
                                <button class="btn btn-primary" type="submit" :disabled="newsletterLoading">
                                    <span v-if="newsletterLoading" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                                    <span v-else>Subscribe</span>
                                </button>
                            </div>
                            <div v-if="newsletterSuccess" class="small text-success-emphasis bg-success-subtle rounded px-2 py-1 mt-2" role="status">{{ newsletterSuccess }}</div>
                            <div v-if="newsletterError" class="small text-danger-emphasis bg-danger-subtle rounded px-2 py-1 mt-2" role="alert">{{ newsletterError }}</div>
                        </form>
                    </template>

                    <ul v-if="section.links?.length" class="list-unstyled mb-0">
                        <li v-for="link in section.links" :key="`${link.title}-${link.url}`" class="mb-2">
                            <RouterLink v-if="isInternal(link)" class="footer-link" :to="link.url"><i v-if="link.icon" :class="[link.icon, 'me-2']" aria-hidden="true"></i>{{ link.title }}</RouterLink>
                            <a v-else class="footer-link" :href="link.url" :target="link.target || '_self'" :rel="link.target === '_blank' ? 'noopener noreferrer' : null"><i v-if="link.icon" :class="[link.icon, 'me-2']" aria-hidden="true"></i>{{ link.title }}</a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="footer-bottom py-3">
            <div class="container text-center text-md-start small text-white-50">
                {{ settings.copyright_text || `© ${currentYear} ${siteSettings.siteName}. All rights reserved.` }}
            </div>
        </div>
    </footer>
</template>

<style scoped>
.site-footer {
    background:
        linear-gradient(135deg, rgba(10, 16, 28, 0.98), rgba(22, 29, 43, 0.98)) !important;
}

.site-footer .container.py-5 {
    padding-top: 2.5rem !important;
    padding-bottom: 2.5rem !important;
}

.footer-grid {
    display: grid;
    grid-template-columns: minmax(17rem, 2fr) repeat(3, minmax(10rem, 1fr));
    gap: 1.75rem 1.5rem;
    align-items: start;
}

.footer-logo {
    max-height: 50px;
    max-width: 160px;
    object-fit: contain;
}

.footer-copy {
    font-size: 0.95rem;
    line-height: 1.6;
    overflow-wrap: break-word;
    white-space: pre-line;
}

.footer-link {
    color: rgba(255, 255, 255, 0.7);
    text-decoration: none;
    transition: color 240ms ease;
}

.footer-link:hover,
.footer-link.router-link-active {
    color: #fff;
}

.footer-socials {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    align-items: center;
}

.footer-bottom {
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(0, 0, 0, 0.16);
}

.newsletter-form .form-control {
    min-width: 0;
}

.newsletter-form .btn {
    white-space: nowrap;
}

.social-link {
    display: inline-grid;
    flex: 0 0 36px;
    width: 36px;
    height: 36px;
    place-items: center;
    padding: 0;
    color: #fff;
    font-weight: 700;
    text-decoration: none;
    border: 1px solid rgba(255, 255, 255, 0.25);
    border-radius: 50%;
    transition: background-color 260ms ease, border-color 260ms ease, transform 260ms var(--frontend-hover-ease, ease);
}

.social-link i {
    font-size: 0.95rem;
    line-height: 1;
}

.social-link:hover {
    color: #fff;
    background: var(--bs-primary);
    border-color: var(--bs-primary);
    transform: translateY(-2px);
}

@media (max-width: 1199.98px) {
    .footer-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .footer-brand {
        grid-column: 1 / -1;
        max-width: 40rem;
    }
}

@media (max-width: 767.98px) {
    .footer-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1.5rem 1.25rem;
    }
}

@media (max-width: 575.98px) {
    .footer-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .footer-brand {
        grid-column: auto;
    }
}
</style>
