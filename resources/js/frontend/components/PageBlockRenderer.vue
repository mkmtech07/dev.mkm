<script setup>
import DOMPurify from 'dompurify';
import { computed, getCurrentInstance, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import BlogCard from './BlogCard.vue';
import ServiceCard from './ServiceCard.vue';
import TestimonialCard from './TestimonialCard.vue';
import { siteSettings } from '../siteSettings';

const props = defineProps({
    block: {
        type: Object,
        required: true,
    },
});

const moduleItems = ref([]);
const moduleLoading = ref(false);
const contactFormElement = ref(null);
const contactErrors = ref({});
const contactSuccess = ref('');
const contactError = ref('');
const contactSubmitting = ref(false);
const contactValidated = ref(false);
const newsletterEmail = ref('');
const newsletterSuccess = ref('');
const newsletterError = ref('');
const newsletterValidation = ref({});
const newsletterSubmitting = ref(false);
const instanceId = getCurrentInstance()?.uid ?? Math.random().toString(36).slice(2);
let requestController = null;
let contactController = null;
let newsletterController = null;

const contactForm = reactive({
    name: '',
    phone: '',
    whatsapp: '',
    email: '',
    company_name: '',
    subject: '',
    business_type: '',
    requirement: '',
    budget: '',
    preferred_demo_type: '',
    package_id: '',
    message: '',
});

const defaultBusinessTypes = [
    'Local shop',
    'Small business',
    'School',
    'Clinic',
    'Restaurant',
    'Service provider',
    'Software / billing user',
    'Other',
];

const defaultRequirements = [
    'Business Website',
    'Ecommerce Website',
    'Billing Software',
    'Custom CMS',
    'Website Maintenance',
    'Other',
];

const defaultDemoTypes = [
    'Business Website Demo',
    'Software Company Demo',
    'Restaurant Demo',
    'Clinic Demo',
    'School Demo',
    'Portfolio Demo',
];

const moduleEndpoints = {
    services: '/api/services',
    gallery: '/api/gallery',
    testimonials: '/api/testimonials',
    faq: '/api/faqs',
    blog: '/api/blogs',
};

const endpoint = computed(() => moduleEndpoints[props.block.type] || null);
const blockId = computed(() => props.block.block_key || undefined);
const isInternalUrl = (url) => typeof url === 'string' && /^\/(?!\/)/.test(url);
const hasPrimaryButton = computed(() => Boolean(props.block.button_text && props.block.button_url));
const hasSecondaryButton = computed(() => Boolean(props.block.secondary_button_text && props.block.secondary_button_url));
const isDemoRequestForm = computed(() => props.block.settings?.form_type === 'demo_request');
const isDemoShowcaseBlock = computed(() => props.block.settings?.card_variant === 'demo_showcase');
const featureItems = computed(() => Array.isArray(props.block.settings?.items) ? props.block.settings.items : []);
const pricingPlans = computed(() => Array.isArray(props.block.settings?.plans) ? props.block.settings.plans : []);
const settingOptions = (key, fallback) => {
    const value = props.block.settings?.[key];

    return Array.isArray(value) && value.length ? value : fallback;
};
const businessTypeOptions = computed(() => settingOptions('business_types', defaultBusinessTypes));
const requirementOptions = computed(() => settingOptions('requirements', defaultRequirements));
const demoTypeOptions = computed(() => settingOptions('demo_types', defaultDemoTypes));
const packageOptions = computed(() => Array.isArray(props.block.settings?.packages) ? props.block.settings.packages : []);
const moduleData = computed(() => moduleItems.value.slice(0, props.block.type === 'faq' ? 8 : 6));
const safeHtml = computed(() => DOMPurify.sanitize(props.block.content || '', {
    USE_PROFILES: { html: true },
}));
const sectionStyle = computed(() => {
    const style = {};

    if (props.block.background_color) {
        style.backgroundColor = props.block.background_color;
    }

    if (props.block.text_color) {
        style.color = props.block.text_color;
        style['--page-block-text-color'] = props.block.text_color;
    }

    if (props.block.background_image) {
        const overlay = ['hero', 'cta'].includes(props.block.type)
            ? 'linear-gradient(rgba(13, 27, 42, 0.76), rgba(13, 27, 42, 0.76)), '
            : '';
        style.backgroundImage = `${overlay}url("${props.block.background_image}")`;
    }

    return style;
});
const sectionClasses = computed(() => ({
    'page-block-hero text-white': props.block.type === 'hero',
    'page-block-cta text-center': props.block.type === 'cta',
    'has-custom-text-color': Boolean(props.block.text_color),
    'text-white': props.block.type === 'cta' && !props.block.text_color,
    'bg-light': !props.block.background_color && !props.block.background_image && ['features', 'pricing', 'contact_form', 'newsletter'].includes(props.block.type),
    'bg-white': !props.block.background_color && !props.block.background_image && !['hero', 'cta', 'features', 'pricing', 'contact_form', 'newsletter'].includes(props.block.type),
    'bg-dark text-white': !props.block.background_color && !props.block.background_image && props.block.type === 'cta',
}));
const normalizedWhatsapp = computed(() => String(siteSettings.whatsapp || '').replace(/[^0-9]/g, ''));
const whatsappUrl = computed(() => normalizedWhatsapp.value ? `https://wa.me/${normalizedWhatsapp.value}` : '');
const phoneUrl = computed(() => siteSettings.phone ? `tel:${String(siteSettings.phone).replace(/\s+/g, '')}` : '');
const whatsappCtaUrl = computed(() => whatsappUrl.value || '/contact');
const whatsappCtaText = computed(() => whatsappUrl.value ? 'WhatsApp Me' : 'Contact Us');
const hasContactDetails = computed(() => Boolean(siteSettings.phone || siteSettings.email || siteSettings.address || whatsappUrl.value));

const fieldError = (field) => contactErrors.value[field]?.[0] ?? '';
const resetContactForm = () => {
    contactForm.name = '';
    contactForm.phone = '';
    contactForm.whatsapp = '';
    contactForm.email = '';
    contactForm.company_name = '';
    contactForm.subject = '';
    contactForm.business_type = '';
    contactForm.requirement = '';
    contactForm.budget = '';
    contactForm.preferred_demo_type = '';
    contactForm.package_id = '';
    contactForm.message = '';
};

const regularContactPayload = () => ({
    name: contactForm.name,
    phone: contactForm.phone,
    email: contactForm.email,
    subject: contactForm.subject,
    message: contactForm.message,
});

const demoLeadPayload = () => {
    const selectedPackage = packageOptions.value.find((item) => String(item.id) === String(contactForm.package_id));
    const requirement = selectedPackage?.name || contactForm.requirement;
    const details = [
        ['Business type', contactForm.business_type],
        ['Package', selectedPackage ? `${selectedPackage.name}${selectedPackage.price_label ? ` (${selectedPackage.price_label})` : ''}` : ''],
        ['Requirement', requirement],
        ['Preferred demo type', contactForm.preferred_demo_type],
        ['Message', contactForm.message],
    ]
        .filter(([, value]) => value)
        .map(([label, value]) => `${label}: ${value}`)
        .join('\n');

    return {
        name: contactForm.name,
        phone: contactForm.phone,
        whatsapp: contactForm.whatsapp,
        email: contactForm.email,
        company_name: contactForm.company_name,
        package_id: contactForm.package_id || null,
        subject: `Free demo request${requirement ? ` - ${requirement}` : ''}`,
        message: details,
        budget: contactForm.budget,
        preferred_contact_method: contactForm.whatsapp ? 'whatsapp' : 'phone',
        source: 'demo_request',
        website: '',
    };
};

const loadModuleData = async () => {
    if (!endpoint.value) {
        return;
    }

    requestController = new AbortController();
    moduleLoading.value = true;

    try {
        const response = await fetch(endpoint.value, {
            headers: { Accept: 'application/json' },
            signal: requestController.signal,
        });

        if (!response.ok) {
            throw new Error(`Block data request failed with status ${response.status}`);
        }

        const payload = await response.json();
        moduleItems.value = Array.isArray(payload.data) ? payload.data : [];
    } catch (error) {
        if (error.name !== 'AbortError') {
            moduleItems.value = [];
        }
    } finally {
        moduleLoading.value = false;
    }
};

const submitContact = async () => {
    contactValidated.value = true;
    contactErrors.value = {};
    contactSuccess.value = '';
    contactError.value = '';

    if (!contactFormElement.value?.checkValidity()) {
        return;
    }

    contactController?.abort();
    contactController = new AbortController();
    contactSubmitting.value = true;

    try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        const response = await fetch(isDemoRequestForm.value ? '/api/leads' : '/contact-messages', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(isDemoRequestForm.value ? demoLeadPayload() : regularContactPayload()),
            signal: contactController.signal,
        });
        const payload = await response.json().catch(() => ({}));

        if (response.status === 422) {
            contactErrors.value = payload.errors ?? {};
            throw new Error('Please check the highlighted fields and try again.');
        }

        if (!response.ok) {
            throw new Error(payload.message || 'Unable to send your message right now.');
        }

        resetContactForm();
        contactValidated.value = false;
        contactSuccess.value = payload.message || 'Your message has been sent.';
    } catch (error) {
        if (error.name !== 'AbortError') {
            contactError.value = error.message || 'Unable to send your message right now.';
        }
    } finally {
        contactSubmitting.value = false;
    }
};

const subscribeNewsletter = async () => {
    newsletterSuccess.value = '';
    newsletterError.value = '';
    newsletterValidation.value = {};

    newsletterController?.abort();
    newsletterController = new AbortController();
    newsletterSubmitting.value = true;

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
            body: JSON.stringify({ email: newsletterEmail.value, source: 'page_block', website: '' }),
            signal: newsletterController.signal,
        });
        const payload = await response.json().catch(() => ({}));

        if (response.status === 422) {
            newsletterValidation.value = payload.errors || {};
            throw new Error(newsletterValidation.value.email?.[0] || 'Please enter a valid email address.');
        }

        if (!response.ok) {
            throw new Error(payload.message || 'Subscription is temporarily unavailable.');
        }

        newsletterSuccess.value = payload.message || 'Thank you for subscribing.';
        newsletterEmail.value = '';
    } catch (error) {
        if (error.name !== 'AbortError') {
            newsletterError.value = error.message || 'Subscription is temporarily unavailable.';
        }
    } finally {
        newsletterSubmitting.value = false;
    }
};

onMounted(loadModuleData);
onBeforeUnmount(() => {
    requestController?.abort();
    contactController?.abort();
    newsletterController?.abort();
});
</script>

<template>
    <section
        :id="blockId"
        class="page-builder-block section-padding"
        :class="sectionClasses"
        :style="sectionStyle"
        :data-block-type="block.type"
    >
        <div class="container position-relative">
            <template v-if="block.type === 'hero'">
                <div class="row align-items-center g-4 py-lg-4">
                    <div class="col-lg-7 animate-on-scroll fade-up">
                        <p v-if="block.subtitle" class="text-uppercase fw-semibold text-info mb-2">{{ block.subtitle }}</p>
                        <h1 v-if="block.title" class="display-3 fw-bold mb-3">{{ block.title }}</h1>
                        <div v-if="block.content" class="lead block-copy mb-4" v-html="safeHtml"></div>
                        <div v-if="hasPrimaryButton || hasSecondaryButton" class="hero-actions d-flex flex-wrap gap-3">
                            <RouterLink v-if="hasPrimaryButton && isInternalUrl(block.button_url)" class="btn btn-primary btn-lg" :to="block.button_url">{{ block.button_text }}</RouterLink>
                            <a v-else-if="hasPrimaryButton" class="btn btn-primary btn-lg" :href="block.button_url">{{ block.button_text }}</a>
                            <RouterLink v-if="hasSecondaryButton && isInternalUrl(block.secondary_button_url)" class="btn btn-outline-light btn-lg" :to="block.secondary_button_url">{{ block.secondary_button_text }}</RouterLink>
                            <a v-else-if="hasSecondaryButton" class="btn btn-outline-light btn-lg" :href="block.secondary_button_url">{{ block.secondary_button_text }}</a>
                        </div>
                    </div>
                    <div v-if="block.image" class="col-lg-5 animate-on-scroll scale-in">
                        <img class="block-feature-image shadow-lg" :src="block.image" :alt="block.title || 'Page block image'" loading="eager" fetchpriority="high" decoding="async" width="960" height="720">
                    </div>
                </div>
            </template>

            <template v-else-if="block.type === 'cta'">
                <div class="page-block-cta-content mx-auto animate-on-scroll fade-up">
                    <p v-if="block.subtitle" class="text-uppercase fw-semibold opacity-75 mb-2">{{ block.subtitle }}</p>
                    <h2 v-if="block.title" class="display-5 fw-bold mb-3">{{ block.title }}</h2>
                    <div v-if="block.content" class="lead block-copy mb-4" v-html="safeHtml"></div>
                    <div v-if="hasPrimaryButton || hasSecondaryButton" class="cta-actions d-flex flex-wrap justify-content-center gap-3">
                        <RouterLink v-if="hasPrimaryButton && isInternalUrl(block.button_url)" class="btn btn-primary btn-lg" :to="block.button_url">{{ block.button_text }}</RouterLink>
                        <a v-else-if="hasPrimaryButton" class="btn btn-primary btn-lg" :href="block.button_url">{{ block.button_text }}</a>
                        <RouterLink v-if="hasSecondaryButton && isInternalUrl(block.secondary_button_url)" class="btn btn-outline-light btn-lg" :to="block.secondary_button_url">{{ block.secondary_button_text }}</RouterLink>
                        <a v-else-if="hasSecondaryButton" class="btn btn-outline-light btn-lg" :href="block.secondary_button_url">{{ block.secondary_button_text }}</a>
                    </div>
                    <div v-if="block.settings?.show_contact_ctas" class="cta-actions d-flex flex-wrap justify-content-center gap-3 mt-3">
                        <RouterLink v-if="isInternalUrl(whatsappCtaUrl)" class="btn btn-light btn-lg" :to="whatsappCtaUrl">{{ whatsappCtaText }}</RouterLink>
                        <a v-else class="btn btn-success btn-lg" :href="whatsappCtaUrl" target="_blank" rel="noopener noreferrer">{{ whatsappCtaText }}</a>
                        <a v-if="phoneUrl" class="btn btn-outline-light btn-lg" :href="phoneUrl">Call Now</a>
                        <RouterLink class="btn btn-primary btn-lg" to="/book-demo">Book Free Demo</RouterLink>
                    </div>
                </div>
            </template>

            <template v-else-if="block.type === 'text'">
                <div class="section-heading text-center mx-auto animate-on-scroll fade-up">
                    <p v-if="block.subtitle" class="text-primary text-uppercase fw-semibold mb-2">{{ block.subtitle }}</p>
                    <h2 v-if="block.title" class="display-6 fw-bold mb-3">{{ block.title }}</h2>
                    <div v-if="block.content" class="block-copy text-body-secondary mb-0" v-html="safeHtml"></div>
                </div>
            </template>

            <template v-else-if="block.type === 'image'">
                <figure class="block-figure mx-auto mb-0 text-center animate-on-scroll scale-in">
                    <img v-if="block.image" class="block-feature-image shadow-sm" :src="block.image" :alt="block.title || block.subtitle || 'Page block image'" loading="lazy" decoding="async" width="960" height="720">
                    <figcaption v-if="block.title || block.subtitle || block.content" class="mt-4">
                        <p v-if="block.subtitle" class="text-primary text-uppercase fw-semibold mb-2">{{ block.subtitle }}</p>
                        <h2 v-if="block.title" class="h3 fw-bold mb-2">{{ block.title }}</h2>
                        <div v-if="block.content" class="block-copy text-body-secondary mb-0" v-html="safeHtml"></div>
                    </figcaption>
                </figure>
            </template>

            <template v-else-if="block.type === 'text_image'">
                <div class="row align-items-center g-4 g-lg-5" :class="{ 'flex-lg-row-reverse': block.settings?.image_position === 'right' }">
                    <div v-if="block.image" class="col-lg-6 animate-on-scroll scale-in">
                        <img class="block-feature-image shadow-sm" :src="block.image" :alt="block.title || 'Page block image'" loading="lazy" decoding="async" width="960" height="720">
                    </div>
                    <div :class="block.image ? 'col-lg-6 animate-on-scroll fade-up' : 'col-lg-9 mx-auto text-center animate-on-scroll fade-up'">
                        <p v-if="block.subtitle" class="text-primary text-uppercase fw-semibold mb-2">{{ block.subtitle }}</p>
                        <h2 v-if="block.title" class="display-6 fw-bold mb-3">{{ block.title }}</h2>
                        <div v-if="block.content" class="block-copy text-body-secondary mb-4" v-html="safeHtml"></div>
                        <RouterLink v-if="hasPrimaryButton && isInternalUrl(block.button_url)" class="btn btn-primary" :to="block.button_url">{{ block.button_text }}</RouterLink>
                        <a v-else-if="hasPrimaryButton" class="btn btn-primary" :href="block.button_url">{{ block.button_text }}</a>
                    </div>
                </div>
            </template>

            <template v-else-if="['services', 'gallery', 'testimonials', 'faq', 'blog'].includes(block.type)">
                <div class="section-heading text-center mx-auto mb-5 animate-on-scroll fade-up">
                    <p v-if="block.subtitle" class="text-primary text-uppercase fw-semibold mb-2">{{ block.subtitle }}</p>
                    <h2 v-if="block.title" class="display-6 fw-bold mb-3">{{ block.title }}</h2>
                    <div v-if="block.content" class="block-copy text-body-secondary mb-0" v-html="safeHtml"></div>
                </div>

                <div v-if="moduleLoading" class="d-flex justify-content-center py-5" role="status" aria-label="Loading block content">
                    <div class="spinner-border text-primary"></div>
                </div>

                <div v-else-if="block.type === 'services' && moduleData.length" class="row g-4 justify-content-center stagger-parent">
                    <div v-for="(service, index) in moduleData" :key="service.id || service.slug || index" class="col-md-6 col-lg-4 animate-on-scroll fade-up stagger-item">
                        <ServiceCard
                            :title="service.title"
                            :description="service.short_description || service.description || ''"
                            :icon="service.icon || String(index + 1).padStart(2, '0')"
                            :image="service.image_url || ''"
                        />
                    </div>
                </div>

                <div v-else-if="block.type === 'gallery' && moduleData.length" class="row g-4 stagger-parent">
                    <div v-for="(item, index) in moduleData" :key="item.id || index" class="col-sm-6 col-lg-4 animate-on-scroll fade-up stagger-item">
                        <article class="gallery-card polish-card card h-100 overflow-hidden border-0 shadow-sm">
                            <img class="gallery-image card-img-top" :src="item.image_url" :alt="item.alt_text || item.title" loading="lazy" decoding="async" width="640" height="416">
                            <div class="card-body">
                                <small v-if="item.category" class="text-primary text-uppercase fw-semibold">{{ item.category }}</small>
                                <h3 class="h5 mt-1 mb-0">{{ item.title }}</h3>
                            </div>
                        </article>
                    </div>
                </div>

                <div v-else-if="block.type === 'testimonials' && moduleData.length" class="row g-4 justify-content-center stagger-parent">
                    <div v-for="(testimonial, index) in moduleData" :key="testimonial.id || index" class="col-lg-6 animate-on-scroll fade-up stagger-item">
                        <TestimonialCard
                            :client-name="testimonial.client_name"
                            :company="testimonial.company || ''"
                            :designation="testimonial.designation || ''"
                            :review="testimonial.review"
                            :rating="Number(testimonial.rating) || 5"
                            :image="testimonial.image_url || ''"
                            :featured="Boolean(testimonial.featured)"
                        />
                    </div>
                </div>

                <div v-else-if="block.type === 'blog' && moduleData.length" class="row g-4 justify-content-center stagger-parent">
                    <div v-for="blog in moduleData.slice(0, 3)" :key="blog.slug" class="col-md-6 col-lg-4 animate-on-scroll fade-up stagger-item">
                        <BlogCard :blog="blog" />
                    </div>
                </div>

                <div v-else-if="block.type === 'faq' && moduleData.length" :id="`page-block-faq-${instanceId}`" class="accordion accordion-flush faq-list mx-auto overflow-hidden shadow-sm animate-on-scroll fade-up">
                    <div v-for="(faq, index) in moduleData" :key="faq.id || index" class="accordion-item">
                        <h3 class="accordion-header">
                            <button class="accordion-button fw-semibold" :class="{ collapsed: index !== 0 }" type="button" data-bs-toggle="collapse" :data-bs-target="`#page-block-faq-${instanceId}-${index}`" :aria-expanded="index === 0">
                                {{ faq.question }}
                            </button>
                        </h3>
                        <div :id="`page-block-faq-${instanceId}-${index}`" class="accordion-collapse collapse" :class="{ show: index === 0 }" :data-bs-parent="`#page-block-faq-${instanceId}`">
                            <div class="accordion-body block-copy text-body-secondary">{{ faq.answer }}</div>
                        </div>
                    </div>
                </div>

                <p v-else class="empty-state text-center text-body-secondary mb-0 p-4 bg-white border animate-on-scroll fade-up">No active {{ block.type }} content is available yet.</p>
            </template>

            <template v-else-if="block.type === 'features'">
                <div class="section-heading text-center mx-auto mb-5 animate-on-scroll fade-up">
                    <p v-if="block.subtitle" class="text-primary text-uppercase fw-semibold mb-2">{{ block.subtitle }}</p>
                    <h2 v-if="block.title" class="display-6 fw-bold mb-3">{{ block.title }}</h2>
                    <div v-if="block.content" class="block-copy text-body-secondary mb-0" v-html="safeHtml"></div>
                </div>
                <div v-if="featureItems.length && isDemoShowcaseBlock" class="row g-4 demo-card-grid stagger-parent">
                    <div v-for="(feature, index) in featureItems" :key="feature.slug || feature.title || index" class="col-md-6 col-xl-4 animate-on-scroll fade-up stagger-item">
                        <article class="demo-card h-100" :style="{ '--demo-accent': feature.accent || 'var(--site-primary-color)' }">
                            <div class="demo-card-body">
                                <div class="demo-card-top">
                                    <span class="demo-icon" aria-hidden="true">
                                        <i :class="feature.icon || 'bi bi-window-sidebar'"></i>
                                    </span>
                                    <span v-if="feature.badge" class="demo-badge">{{ feature.badge }}</span>
                                </div>
                                <h3 class="h4 fw-bold mb-2">{{ feature.title }}</h3>
                                <p class="demo-description mb-3">{{ feature.description }}</p>
                                <ul v-if="Array.isArray(feature.highlights) && feature.highlights.length" class="demo-highlights list-unstyled mb-4">
                                    <li v-for="highlight in feature.highlights.slice(0, 3)" :key="highlight">
                                        <i class="bi bi-check2" aria-hidden="true"></i>{{ highlight }}
                                    </li>
                                </ul>
                                <div v-if="feature.button_url || feature.secondary_button_url" class="d-flex flex-wrap gap-2 mt-auto">
                                    <RouterLink v-if="feature.button_text && isInternalUrl(feature.button_url)" class="btn btn-sm btn-primary" :to="feature.button_url">{{ feature.button_text }}</RouterLink>
                                    <a v-else-if="feature.button_text && feature.button_url" class="btn btn-sm btn-primary" :href="feature.button_url" target="_blank" rel="noopener noreferrer">{{ feature.button_text }}</a>
                                    <RouterLink v-if="feature.secondary_button_text && isInternalUrl(feature.secondary_button_url)" class="btn btn-sm btn-outline-primary" :to="feature.secondary_button_url">{{ feature.secondary_button_text }}</RouterLink>
                                    <a v-else-if="feature.secondary_button_text && feature.secondary_button_url" class="btn btn-sm btn-outline-primary" :href="feature.secondary_button_url">{{ feature.secondary_button_text }}</a>
                                </div>
                            </div>
                        </article>
                    </div>
                </div>
                <div v-else-if="featureItems.length" class="row g-4 stagger-parent">
                    <div v-for="(feature, index) in featureItems" :key="feature.title || index" class="col-md-6 col-lg-4 animate-on-scroll fade-up stagger-item">
                        <article class="feature-card h-100 bg-white border shadow-sm">
                            <img v-if="feature.image" class="feature-image mb-3" :src="feature.image" :alt="feature.title || 'Feature preview'" loading="lazy" decoding="async" width="640" height="360">
                            <i v-if="feature.icon" :class="[feature.icon, 'feature-icon text-primary']" aria-hidden="true"></i>
                            <h3 class="h5 fw-bold mb-2">{{ feature.title }}</h3>
                            <p class="text-body-secondary mb-0">{{ feature.description }}</p>
                            <div v-if="feature.button_url || feature.secondary_button_url" class="d-flex flex-wrap gap-2 mt-4">
                                <RouterLink v-if="feature.button_text && isInternalUrl(feature.button_url)" class="btn btn-sm btn-primary" :to="feature.button_url">{{ feature.button_text }}</RouterLink>
                                <a v-else-if="feature.button_text && feature.button_url" class="btn btn-sm btn-primary" :href="feature.button_url" target="_blank" rel="noopener noreferrer">{{ feature.button_text }}</a>
                                <RouterLink v-if="feature.secondary_button_text && isInternalUrl(feature.secondary_button_url)" class="btn btn-sm btn-outline-primary" :to="feature.secondary_button_url">{{ feature.secondary_button_text }}</RouterLink>
                                <a v-else-if="feature.secondary_button_text && feature.secondary_button_url" class="btn btn-sm btn-outline-primary" :href="feature.secondary_button_url">{{ feature.secondary_button_text }}</a>
                            </div>
                        </article>
                    </div>
                </div>
                <p v-else class="empty-state text-center text-body-secondary mb-0 p-4 bg-white border animate-on-scroll fade-up">No feature content is available yet.</p>
            </template>

            <template v-else-if="block.type === 'pricing'">
                <div class="section-heading text-center mx-auto mb-5 animate-on-scroll fade-up">
                    <p v-if="block.subtitle" class="text-primary text-uppercase fw-semibold mb-2">{{ block.subtitle }}</p>
                    <h2 v-if="block.title" class="display-6 fw-bold mb-3">{{ block.title }}</h2>
                    <div v-if="block.content" class="block-copy text-body-secondary mb-0" v-html="safeHtml"></div>
                </div>
                <div v-if="pricingPlans.length" class="row g-4 justify-content-center stagger-parent">
                    <div v-for="(plan, index) in pricingPlans" :key="plan.name || index" class="col-md-6 col-xl-4 animate-on-scroll fade-up stagger-item">
                        <article class="pricing-card h-100 bg-white border shadow-sm">
                            <span v-if="plan.is_featured" class="badge text-bg-warning mb-3">Featured</span>
                            <h3 class="h4 fw-bold mb-2">{{ plan.name }}</h3>
                            <p v-if="plan.price" class="display-6 fw-bold text-primary mb-3">{{ plan.price }}</p>
                            <p v-if="plan.description" class="text-body-secondary">{{ plan.description }}</p>
                            <div v-if="plan.timeline || plan.support_period" class="d-flex flex-wrap gap-2 mb-3">
                                <span v-if="plan.timeline" class="badge text-bg-light">Timeline: {{ plan.timeline }}</span>
                                <span v-if="plan.support_period" class="badge text-bg-light">Support: {{ plan.support_period }}</span>
                            </div>
                            <ul v-if="Array.isArray(plan.features)" class="list-unstyled text-body-secondary mb-4">
                                <li v-for="feature in plan.features" :key="feature" class="mb-2">
                                    <i class="bi bi-check2 text-primary me-2" aria-hidden="true"></i>{{ feature }}
                                </li>
                            </ul>
                            <RouterLink v-if="plan.button_text && isInternalUrl(plan.button_url)" class="btn btn-primary w-100" :to="plan.button_url">{{ plan.button_text }}</RouterLink>
                            <a v-else-if="plan.button_text && plan.button_url" class="btn btn-primary w-100" :href="plan.button_url">{{ plan.button_text }}</a>
                        </article>
                    </div>
                </div>
                <p v-else class="empty-state text-center text-body-secondary mb-0 p-4 bg-white border animate-on-scroll fade-up">No pricing packages are available yet.</p>
            </template>

            <template v-else-if="block.type === 'contact_form'">
                <div class="row g-4 g-lg-5 align-items-start stagger-parent">
                    <div class="col-lg-5 animate-on-scroll fade-up stagger-item">
                        <p v-if="block.subtitle" class="text-primary text-uppercase fw-semibold mb-2">{{ block.subtitle }}</p>
                        <h2 v-if="block.title" class="display-6 fw-bold mb-3">{{ block.title }}</h2>
                        <div v-if="block.content" class="block-copy text-body-secondary" v-html="safeHtml"></div>
                        <dl v-if="hasContactDetails" class="contact-details mt-4 mb-0">
                            <div v-if="siteSettings.phone" class="mb-3">
                                <dt class="small text-secondary">Phone</dt>
                                <dd><a :href="phoneUrl">{{ siteSettings.phone }}</a></dd>
                            </div>
                            <div v-if="siteSettings.email" class="mb-3">
                                <dt class="small text-secondary">Email</dt>
                                <dd><a :href="`mailto:${siteSettings.email}`">{{ siteSettings.email }}</a></dd>
                            </div>
                            <div v-if="whatsappUrl" class="mb-3">
                                <dt class="small text-secondary">WhatsApp</dt>
                                <dd><a :href="whatsappUrl" target="_blank" rel="noopener noreferrer">{{ siteSettings.whatsapp }}</a></dd>
                            </div>
                            <div v-if="siteSettings.address">
                                <dt class="small text-secondary">Address</dt>
                                <dd class="block-copy">{{ siteSettings.address }}</dd>
                            </div>
                        </dl>
                    </div>
                    <div class="col-lg-7 animate-on-scroll fade-up stagger-item">
                        <form ref="contactFormElement" class="contact-form bg-white border shadow-sm" :class="{ 'was-validated': contactValidated }" novalidate @submit.prevent="submitContact">
                            <div v-if="contactSuccess" class="alert alert-success" role="alert">{{ contactSuccess }}</div>
                            <div v-if="contactError" class="alert alert-danger" role="alert">{{ contactError }}</div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" :for="`block-contact-name-${instanceId}`">Name <span class="text-danger">*</span></label>
                                    <input :id="`block-contact-name-${instanceId}`" v-model.trim="contactForm.name" class="form-control" :class="{ 'is-invalid': fieldError('name') }" type="text" maxlength="255" autocomplete="name" required>
                                    <div class="invalid-feedback">{{ fieldError('name') || 'Please enter your name.' }}</div>
                                </div>
                                <div v-if="isDemoRequestForm" class="col-md-6">
                                    <label class="form-label" :for="`block-contact-company-${instanceId}`">Business name</label>
                                    <input :id="`block-contact-company-${instanceId}`" v-model.trim="contactForm.company_name" class="form-control" :class="{ 'is-invalid': fieldError('company_name') }" type="text" maxlength="255" autocomplete="organization">
                                    <div class="invalid-feedback">{{ fieldError('company_name') }}</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" :for="`block-contact-phone-${instanceId}`">
                                        Phone <span v-if="isDemoRequestForm" class="text-danger">*</span>
                                    </label>
                                    <input :id="`block-contact-phone-${instanceId}`" v-model.trim="contactForm.phone" class="form-control" :class="{ 'is-invalid': fieldError('phone') }" type="tel" maxlength="50" autocomplete="tel" :required="isDemoRequestForm">
                                    <div class="invalid-feedback">{{ fieldError('phone') || (isDemoRequestForm ? 'Please enter your phone number.' : '') }}</div>
                                </div>
                                <div v-if="isDemoRequestForm" class="col-md-6">
                                    <label class="form-label" :for="`block-contact-whatsapp-${instanceId}`">WhatsApp</label>
                                    <input :id="`block-contact-whatsapp-${instanceId}`" v-model.trim="contactForm.whatsapp" class="form-control" :class="{ 'is-invalid': fieldError('whatsapp') }" type="tel" maxlength="50" autocomplete="tel">
                                    <div class="invalid-feedback">{{ fieldError('whatsapp') }}</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" :for="`block-contact-email-${instanceId}`">Email</label>
                                    <input :id="`block-contact-email-${instanceId}`" v-model.trim="contactForm.email" class="form-control" :class="{ 'is-invalid': fieldError('email') }" type="email" maxlength="255" autocomplete="email">
                                    <div class="invalid-feedback">{{ fieldError('email') || 'Please enter a valid email address.' }}</div>
                                </div>
                                <template v-if="isDemoRequestForm">
                                    <div class="col-md-6">
                                        <label class="form-label" :for="`block-contact-business-type-${instanceId}`">Business type <span class="text-danger">*</span></label>
                                        <select :id="`block-contact-business-type-${instanceId}`" v-model="contactForm.business_type" class="form-select" required>
                                            <option value="">Select business type</option>
                                            <option v-for="option in businessTypeOptions" :key="option" :value="option">{{ option }}</option>
                                        </select>
                                        <div class="invalid-feedback">Please select your business type.</div>
                                    </div>
                                    <div v-if="packageOptions.length" class="col-md-6">
                                        <label class="form-label" :for="`block-contact-package-${instanceId}`">Package / requirement <span class="text-danger">*</span></label>
                                        <select :id="`block-contact-package-${instanceId}`" v-model="contactForm.package_id" class="form-select" :class="{ 'is-invalid': fieldError('package_id') }" required>
                                            <option value="">Select package</option>
                                            <option v-for="option in packageOptions" :key="option.id" :value="option.id">
                                                {{ option.name }}{{ option.price_label ? ` - ${option.price_label}` : '' }}
                                            </option>
                                        </select>
                                        <div class="invalid-feedback">{{ fieldError('package_id') || 'Please select the package you want to discuss.' }}</div>
                                    </div>
                                    <div v-else class="col-md-6">
                                        <label class="form-label" :for="`block-contact-requirement-${instanceId}`">Requirement <span class="text-danger">*</span></label>
                                        <select :id="`block-contact-requirement-${instanceId}`" v-model="contactForm.requirement" class="form-select" required>
                                            <option value="">Select requirement</option>
                                            <option v-for="option in requirementOptions" :key="option" :value="option">{{ option }}</option>
                                        </select>
                                        <div class="invalid-feedback">Please select what you need.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" :for="`block-contact-budget-${instanceId}`">Budget</label>
                                        <input :id="`block-contact-budget-${instanceId}`" v-model.trim="contactForm.budget" class="form-control" :class="{ 'is-invalid': fieldError('budget') }" type="text" maxlength="100" placeholder="Example: Rs. 10,000 - Rs. 25,000">
                                        <div class="invalid-feedback">{{ fieldError('budget') }}</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" :for="`block-contact-demo-type-${instanceId}`">Preferred demo type</label>
                                        <select :id="`block-contact-demo-type-${instanceId}`" v-model="contactForm.preferred_demo_type" class="form-select">
                                            <option value="">Any suitable demo</option>
                                            <option v-for="option in demoTypeOptions" :key="option" :value="option">{{ option }}</option>
                                        </select>
                                    </div>
                                </template>
                                <div v-else class="col-md-6">
                                    <label class="form-label" :for="`block-contact-subject-${instanceId}`">Subject</label>
                                    <input :id="`block-contact-subject-${instanceId}`" v-model.trim="contactForm.subject" class="form-control" :class="{ 'is-invalid': fieldError('subject') }" type="text" maxlength="255">
                                    <div class="invalid-feedback">{{ fieldError('subject') }}</div>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" :for="`block-contact-message-${instanceId}`">
                                        Message <span v-if="!isDemoRequestForm" class="text-danger">*</span>
                                    </label>
                                    <textarea :id="`block-contact-message-${instanceId}`" v-model.trim="contactForm.message" class="form-control" :class="{ 'is-invalid': fieldError('message') }" rows="5" maxlength="3000" :required="!isDemoRequestForm"></textarea>
                                    <div class="invalid-feedback">{{ fieldError('message') || 'Please enter your message.' }}</div>
                                </div>
                                <div class="col-12">
                                    <button class="btn btn-primary" type="submit" :disabled="contactSubmitting">
                                        <span v-if="contactSubmitting" class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>
                                        {{ contactSubmitting ? 'Sending...' : (block.settings?.submit_text || (isDemoRequestForm ? 'Book Free Demo' : 'Send message')) }}
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </template>

            <template v-else-if="block.type === 'newsletter'">
                <div class="newsletter-block mx-auto text-center animate-on-scroll fade-up">
                    <p v-if="block.subtitle" class="text-primary text-uppercase fw-semibold mb-2">{{ block.subtitle }}</p>
                    <h2 v-if="block.title" class="display-6 fw-bold mb-3">{{ block.title }}</h2>
                    <div v-if="block.content" class="block-copy text-body-secondary mb-4" v-html="safeHtml"></div>
                    <form class="newsletter-form mx-auto" @submit.prevent="subscribeNewsletter">
                        <label class="visually-hidden" :for="`block-newsletter-${instanceId}`">Email address</label>
                        <div class="input-group input-group-lg">
                            <input :id="`block-newsletter-${instanceId}`" v-model.trim="newsletterEmail" class="form-control" :class="{ 'is-invalid': newsletterValidation.email }" type="email" autocomplete="email" placeholder="Your email address" required :disabled="newsletterSubmitting">
                            <button class="btn btn-primary" type="submit" :disabled="newsletterSubmitting">
                                <span v-if="newsletterSubmitting" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                                <span v-else>Subscribe</span>
                            </button>
                        </div>
                        <div v-if="newsletterSuccess" class="small text-success-emphasis bg-success-subtle rounded px-2 py-1 mt-2" role="status">{{ newsletterSuccess }}</div>
                        <div v-if="newsletterError" class="small text-danger-emphasis bg-danger-subtle rounded px-2 py-1 mt-2" role="alert">{{ newsletterError }}</div>
                    </form>
                </div>
            </template>

            <template v-else-if="block.type === 'custom_html'">
                <div class="custom-html mx-auto animate-on-scroll fade-up" v-html="safeHtml"></div>
            </template>
        </div>
    </section>
</template>

<style scoped>
.page-builder-block {
    overflow-x: clip;
    background-position: center;
    background-size: cover;
}

.has-custom-text-color .text-primary,
.has-custom-text-color .text-info,
.has-custom-text-color .text-body-secondary {
    color: var(--page-block-text-color) !important;
}

.page-block-hero {
    display: flex;
    min-height: clamp(31.5rem, 60vh, 38rem);
    align-items: center;
    background-color: #0d1b2a;
    background-image: linear-gradient(120deg, #0d1b2a, var(--site-primary-color));
}

.page-block-cta-content,
.section-heading,
.newsletter-block,
.custom-html {
    max-width: 54rem;
}

.block-copy {
    white-space: pre-line;
}

.block-feature-image {
    display: block;
    width: 100%;
    max-height: 28rem;
    aspect-ratio: 4 / 3;
    border-radius: 0.5rem;
    object-fit: cover;
}

.block-figure {
    max-width: 58rem;
}

.gallery-image {
    width: 100%;
    height: 13rem;
    aspect-ratio: 16 / 10;
    object-fit: cover;
}

.faq-list {
    max-width: 54rem;
}

.feature-card,
.pricing-card,
.contact-form {
    border-radius: 0.5rem;
    padding: clamp(1rem, 2vw, 1.35rem);
}

.feature-card,
.pricing-card {
    display: flex;
    flex-direction: column;
}

.pricing-card {
    position: relative;
    overflow: hidden;
    padding-top: calc(clamp(1rem, 2vw, 1.35rem) + 0.25rem);
}

.pricing-card::before {
    position: absolute;
    inset: 0 0 auto;
    height: 0.25rem;
    background: linear-gradient(90deg, var(--site-primary-color), rgba(var(--bs-primary-rgb), 0.45));
    content: "";
}

.pricing-card ul {
    flex: 1 1 auto;
}

.feature-card h3,
.pricing-card h3,
.demo-card h3 {
    font-weight: 600 !important;
}

.pricing-card .display-6 {
    font-size: clamp(1.55rem, 2vw, 2rem);
}

.pricing-card li {
    margin-bottom: 0.45rem !important;
}

.feature-card p,
.pricing-card p {
    font-size: 0.94rem;
    line-height: 1.55;
}

.demo-card {
    --demo-accent: var(--site-primary-color);
    display: flex;
    flex-direction: column;
    border: 1px solid #dde5ee;
    border-radius: 0.5rem;
    background: #fff;
    box-shadow: 0 0.55rem 1.25rem rgba(15, 23, 42, 0.07);
    transition: transform 300ms var(--frontend-hover-ease, ease), box-shadow 300ms var(--frontend-hover-ease, ease);
}

.demo-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 0.75rem 1.6rem rgba(15, 23, 42, 0.11);
}

.demo-card::before {
    display: block;
    width: 100%;
    height: 0.25rem;
    border-radius: 0.5rem 0.5rem 0 0;
    background: var(--demo-accent);
    content: "";
}

.demo-card-body {
    display: flex;
    flex: 1;
    flex-direction: column;
    padding: 1.25rem;
}

.demo-card-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1rem;
}

.demo-icon {
    display: inline-flex;
    width: 2.75rem;
    height: 2.75rem;
    align-items: center;
    justify-content: center;
    border-radius: 0.5rem;
    background: color-mix(in srgb, var(--demo-accent) 12%, white);
    color: var(--demo-accent);
    font-size: 1.2rem;
}

.demo-badge {
    flex: 0 0 auto;
    border: 1px solid color-mix(in srgb, var(--demo-accent) 22%, #dde5ee);
    border-radius: 999px;
    padding: 0.25rem 0.6rem;
    background: color-mix(in srgb, var(--demo-accent) 8%, white);
    color: #334155;
    font-size: 0.75rem;
    font-weight: 600;
}

.demo-description {
    color: #475569;
    font-size: 0.94rem;
    line-height: 1.55;
}

.demo-highlights {
    color: #475569;
    font-size: 0.9rem;
}

.demo-highlights li {
    display: flex;
    gap: 0.45rem;
    align-items: flex-start;
    margin-bottom: 0.35rem;
}

.demo-highlights i {
    color: var(--demo-accent);
}

.feature-icon {
    display: inline-block;
    font-size: 1.7rem;
    margin-bottom: 0.75rem;
}

.feature-image {
    display: block;
    width: 100%;
    height: 9.5rem;
    aspect-ratio: 16 / 9;
    object-fit: cover;
    border-radius: 0.5rem;
    background: #f1f3f5;
}

.newsletter-form {
    max-width: 40rem;
}

.contact-details a {
    color: var(--site-primary-color);
    text-decoration: none;
}

.contact-details a:hover {
    text-decoration: underline;
}

.custom-html :deep(img) {
    height: auto;
    max-width: 100%;
    border-radius: 0.5rem;
}

.custom-html :deep(a) {
    color: var(--site-primary-color);
}

@media (max-width: 767.98px) {
    .page-block-hero {
        min-height: 27rem;
    }

    .page-block-cta-content,
    .section-heading,
    .newsletter-block,
    .custom-html {
        max-width: 100%;
    }

    .contact-form {
        padding: 1rem;
    }
}
</style>
