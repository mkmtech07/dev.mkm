<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    icon: { type: String, default: '01' },
    image: { type: String, default: '' },
    imageLoading: { type: String, default: 'lazy' },
    imageFetchPriority: { type: String, default: 'auto' },
});

const isBootstrapIcon = computed(() => /^bi\s+bi-[a-z0-9-]+$/i.test(props.icon.trim()));
const iconClass = computed(() => props.icon.trim().split(/\s+/));
</script>

<template>
    <article class="service-card polish-card card h-100 border-0 shadow-sm overflow-hidden">
        <img v-if="image" :src="image" class="card-img-top service-image" :alt="title" :loading="imageLoading" :fetchpriority="imageFetchPriority" decoding="async" width="640" height="392">
        <div class="card-body p-3 p-lg-4">
            <div class="service-icon mb-3" aria-hidden="true">
                <i v-if="isBootstrapIcon" :class="iconClass"></i>
                <span v-else>{{ icon }}</span>
            </div>
            <h2 class="h5 card-title">{{ title }}</h2>
            <p class="card-text text-secondary mb-0">{{ description }}</p>
        </div>
    </article>
</template>

<style scoped>
.service-image {
    width: 100%;
    height: clamp(10.75rem, 19vw, 12.25rem);
    aspect-ratio: 16 / 9;
    object-fit: cover;
}

.service-card {
    isolation: isolate;
}

.service-icon {
    display: grid;
    width: 2.65rem;
    height: 2.65rem;
    place-items: center;
    border-radius: 0.75rem;
    background: rgba(var(--bs-primary-rgb), 0.1);
    color: var(--site-primary-color);
    font-size: 1.1rem;
    font-weight: 600;
    overflow: hidden;
    text-align: center;
    white-space: nowrap;
    transition: background-color 280ms ease, transform 280ms var(--frontend-hover-ease, ease);
}

.service-card:hover .service-icon {
    background: rgba(var(--bs-primary-rgb), 0.16);
    transform: translateY(-0.1rem);
}

.service-icon span {
    display: block;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
}

.card-title {
    font-size: 1.08rem;
    font-weight: 600;
}

.card-text {
    font-size: 0.94rem;
    line-height: 1.55;
}

@media (max-width: 575.98px) {
    .service-image {
        height: 10.75rem;
    }
}
</style>
