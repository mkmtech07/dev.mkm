<script setup>
import { computed } from 'vue';
import BaseBadge from './base/BaseBadge.vue';

const props = defineProps({
    portfolio: {
        type: Object,
        required: true,
    },
    imageLoading: { type: String, default: 'lazy' },
    imageFetchPriority: { type: String, default: 'auto' },
});

const completedDate = computed(() => {
    if (! props.portfolio.completion_date) {
        return '';
    }

    return new Intl.DateTimeFormat('en-IN', {
        month: 'short',
        year: 'numeric',
    }).format(new Date(props.portfolio.completion_date));
});
</script>

<template>
    <article class="card portfolio-card polish-card h-100 border-0 shadow-sm overflow-hidden">
        <RouterLink class="portfolio-image-wrap bg-light" :to="`/portfolio/${portfolio.slug}`" :aria-label="`View ${portfolio.title}`">
            <img
                v-if="portfolio.thumbnail"
                class="portfolio-image"
                :src="portfolio.thumbnail"
                :alt="portfolio.title"
                :loading="imageLoading"
                :fetchpriority="imageFetchPriority"
                decoding="async"
                width="800"
                height="500"
            >
            <div v-else class="portfolio-image-placeholder d-grid text-primary" aria-hidden="true">
                <span class="display-6 fw-bold">CS</span>
            </div>
        </RouterLink>

        <div class="card-body d-flex flex-column p-3 p-lg-4">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <BaseBadge v-if="portfolio.category" :text="portfolio.category.name" variant="light" />
                <BaseBadge v-if="portfolio.is_featured" text="Featured" variant="warning" />
                <small v-if="completedDate" class="text-secondary ms-auto">{{ completedDate }}</small>
            </div>

            <h3 class="portfolio-card-title h5 mb-2">
                <RouterLink class="portfolio-title-link" :to="`/portfolio/${portfolio.slug}`">{{ portfolio.title }}</RouterLink>
            </h3>

            <p v-if="portfolio.short_description" class="portfolio-excerpt text-secondary flex-grow-1">{{ portfolio.short_description }}</p>

            <div class="d-flex flex-wrap align-items-center gap-2 mt-2 small text-secondary">
                <span>{{ portfolio.project_type_label || 'Website project' }}</span>
                <span v-if="portfolio.client_name">for {{ portfolio.client_name }}</span>
            </div>

            <RouterLink class="fw-semibold text-primary text-decoration-none mt-3" :to="`/portfolio/${portfolio.slug}`">
                View case study
            </RouterLink>
        </div>
    </article>
</template>

<style scoped>
.portfolio-card {
    transition: transform 300ms var(--frontend-hover-ease, ease), box-shadow 300ms var(--frontend-hover-ease, ease);
}

.portfolio-card:hover {
    transform: translateY(-0.25rem);
    box-shadow: 0 0.75rem 1.7rem rgba(33, 37, 41, 0.11) !important;
}

.portfolio-image-wrap {
    display: block;
    aspect-ratio: 16 / 10;
    overflow: hidden;
}

.portfolio-image,
.portfolio-image-placeholder {
    height: 100%;
    width: 100%;
}

.portfolio-image {
    object-fit: cover;
    transition: transform 500ms var(--frontend-ease, ease);
}

.portfolio-card:hover .portfolio-image {
    transform: scale(1.025);
}

.portfolio-image-placeholder {
    place-items: center;
    background: linear-gradient(135deg, rgba(var(--bs-primary-rgb), 0.08), rgba(var(--bs-primary-rgb), 0.18));
}

.portfolio-title-link {
    color: inherit;
    text-decoration: none;
}

.portfolio-title-link:hover {
    color: var(--bs-primary);
}

.portfolio-card-title {
    font-weight: 600;
    line-height: 1.28;
}

.portfolio-excerpt {
    font-size: 0.94rem;
    line-height: 1.55;
}

@media (prefers-reduced-motion: reduce) {
    .portfolio-card,
    .portfolio-image {
        transition: none;
    }
}
</style>
