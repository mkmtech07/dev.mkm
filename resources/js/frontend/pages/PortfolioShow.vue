<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import PortfolioCard from '../components/PortfolioCard.vue';
import BaseLoader from '../components/base/BaseLoader.vue';
import { applySeo, siteSettings } from '../siteSettings';

const route = useRoute();
const portfolio = ref(null);
const relatedPortfolios = ref([]);
const loading = ref(true);
const notFound = ref(false);
const errorMessage = ref('');
let requestController;

const completedDate = computed(() => {
    if (! portfolio.value?.completion_date) {
        return '';
    }

    return new Intl.DateTimeFormat('en-IN', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(portfolio.value.completion_date));
});

const primaryImage = computed(() => portfolio.value?.thumbnail || portfolio.value?.images?.[0] || null);
const projectFacts = computed(() => [
    ['Client', portfolio.value?.client_name],
    ['Business', portfolio.value?.business_name],
    ['Industry', portfolio.value?.business_type],
    ['Type', portfolio.value?.project_type_label],
    ['Duration', portfolio.value?.project_duration],
    ['Budget', portfolio.value?.project_budget_label],
    ['Completed', completedDate.value],
].filter(([, value]) => Boolean(value)));

const loadPortfolio = async (slug) => {
    requestController?.abort();
    const controller = new AbortController();
    requestController = controller;
    loading.value = true;
    portfolio.value = null;
    relatedPortfolios.value = [];
    notFound.value = false;
    errorMessage.value = '';

    try {
        const response = await fetch(`/api/portfolios/${encodeURIComponent(slug)}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });

        if (response.status === 404) {
            notFound.value = true;
            applySeo({ title: `Case Study Not Found | ${siteSettings.siteName}` });
            return;
        }

        if (! response.ok) {
            throw new Error('Unable to load this case study right now.');
        }

        const payload = await response.json();
        portfolio.value = payload.data;
        relatedPortfolios.value = Array.isArray(payload.related) ? payload.related : [];

        if (payload.data?.seo) {
            applySeo(payload.data.seo);
        }
    } catch (error) {
        if (error.name !== 'AbortError') {
            errorMessage.value = error.message || 'Unable to load this case study right now.';
        }
    } finally {
        if (requestController === controller && ! controller.signal.aborted) {
            loading.value = false;
        }
    }
};

watch(() => route.params.slug, (slug) => loadPortfolio(String(slug)), { immediate: true });
onBeforeUnmount(() => requestController?.abort());
</script>

<template>
    <section class="section-padding bg-white">
        <div class="container">
            <BaseLoader v-if="loading" />

            <div v-else-if="notFound" class="text-center py-5">
                <p class="display-1 fw-bold text-primary mb-2">404</p>
                <h1 class="h2 mb-3">Case study not found</h1>
                <p class="text-secondary mb-4">This project may have moved or is no longer published.</p>
                <RouterLink class="btn btn-primary" to="/portfolio">Back to portfolio</RouterLink>
            </div>

            <div v-else-if="errorMessage" class="alert alert-danger text-center" role="alert">{{ errorMessage }}</div>

            <template v-else-if="portfolio">
                <article>
                    <header class="case-study-header mx-auto text-center mb-5 animate-on-scroll fade-up">
                        <div class="d-flex flex-wrap justify-content-center align-items-center gap-2 text-secondary mb-3">
                            <span v-if="portfolio.category" class="badge rounded-pill text-bg-light">{{ portfolio.category.name }}</span>
                            <span v-if="portfolio.project_type_label">{{ portfolio.project_type_label }}</span>
                            <span v-if="completedDate">{{ completedDate }}</span>
                        </div>
                        <h1 class="display-4 fw-bold mb-4">{{ portfolio.title }}</h1>
                        <p v-if="portfolio.short_description" class="lead text-secondary mb-0">{{ portfolio.short_description }}</p>
                    </header>

                    <img
                        v-if="primaryImage"
                        class="case-study-image img-fluid shadow-sm mb-5 animate-on-scroll scale-in"
                        :src="primaryImage"
                        :alt="portfolio.title"
                        loading="eager"
                        fetchpriority="high"
                        decoding="async"
                        width="1200"
                        height="675"
                    >

                    <div class="row g-4 g-lg-5">
                        <div class="col-lg-8">
                            <section v-if="portfolio.description" class="case-copy mb-5 animate-on-scroll fade-up">
                                <h2 class="h3 fw-bold mb-3">Overview</h2>
                                <p>{{ portfolio.description }}</p>
                            </section>

                            <div class="row g-4 mb-5">
                                <div v-if="portfolio.problem" class="col-md-6 animate-on-scroll fade-up stagger-item">
                                    <section class="case-panel h-100">
                                        <h2 class="h4 fw-bold mb-3">Challenge</h2>
                                        <p class="mb-0">{{ portfolio.problem }}</p>
                                    </section>
                                </div>
                                <div v-if="portfolio.solution" class="col-md-6 animate-on-scroll fade-up stagger-item">
                                    <section class="case-panel h-100">
                                        <h2 class="h4 fw-bold mb-3">Solution</h2>
                                        <p class="mb-0">{{ portfolio.solution }}</p>
                                    </section>
                                </div>
                            </div>

                            <section v-if="portfolio.result_summary" class="case-copy mb-5 animate-on-scroll fade-up">
                                <h2 class="h3 fw-bold mb-3">Results</h2>
                                <p>{{ portfolio.result_summary }}</p>
                            </section>

                            <section v-if="portfolio.images?.length" class="mb-5 animate-on-scroll fade-up" aria-labelledby="screenshots-title">
                                <h2 id="screenshots-title" class="h3 fw-bold mb-4">Screenshots</h2>
                                <div class="row g-4">
                                    <div v-for="image in portfolio.images" :key="image" class="col-md-6 animate-on-scroll fade-up stagger-item">
                                        <a :href="image" target="_blank" rel="noopener">
                                            <img class="img-fluid rounded-3 border case-screenshot" :src="image" :alt="`${portfolio.title} screenshot`" loading="lazy" decoding="async" width="800" height="500">
                                        </a>
                                    </div>
                                </div>
                            </section>

                            <section v-if="portfolio.testimonial_text" class="testimonial-panel mb-5 animate-on-scroll fade-up">
                                <p class="lead mb-3">"{{ portfolio.testimonial_text }}"</p>
                                <p v-if="portfolio.testimonial_author" class="fw-semibold mb-0">{{ portfolio.testimonial_author }}</p>
                            </section>
                        </div>

                        <aside class="col-lg-4 animate-on-scroll fade-up">
                            <div class="case-sidebar">
                                <section v-if="projectFacts.length" class="case-sidebar-section">
                                    <h2 class="h5 fw-bold mb-3">Project Snapshot</h2>
                                    <dl class="row mb-0">
                                        <template v-for="[label, value] in projectFacts" :key="label">
                                            <dt class="col-5 text-secondary">{{ label }}</dt>
                                            <dd class="col-7">{{ value }}</dd>
                                        </template>
                                    </dl>
                                </section>

                                <section v-if="portfolio.features?.length" class="case-sidebar-section">
                                    <h2 class="h5 fw-bold mb-3">Key Features</h2>
                                    <ul class="mb-0 ps-3">
                                        <li v-for="feature in portfolio.features" :key="feature">{{ feature }}</li>
                                    </ul>
                                </section>

                                <section v-if="portfolio.services_delivered?.length" class="case-sidebar-section">
                                    <h2 class="h5 fw-bold mb-3">Services Delivered</h2>
                                    <ul class="mb-0 ps-3">
                                        <li v-for="service in portfolio.services_delivered" :key="service">{{ service }}</li>
                                    </ul>
                                </section>

                                <section v-if="portfolio.technologies?.length" class="case-sidebar-section">
                                    <h2 class="h5 fw-bold mb-3">Technologies</h2>
                                    <div class="d-flex flex-wrap gap-2">
                                        <span v-for="technology in portfolio.technologies" :key="technology" class="badge rounded-pill text-bg-light">{{ technology }}</span>
                                    </div>
                                </section>

                                <section v-if="portfolio.demo_url || portfolio.live_url || portfolio.case_study_url" class="case-sidebar-section">
                                    <h2 class="h5 fw-bold mb-3">Project Links</h2>
                                    <div class="d-grid gap-2">
                                        <a v-if="portfolio.live_url" class="btn btn-primary" :href="portfolio.live_url" target="_blank" rel="noopener">Visit live site</a>
                                        <a v-if="portfolio.demo_url" class="btn btn-outline-primary" :href="portfolio.demo_url" target="_blank" rel="noopener">View demo</a>
                                        <a v-if="portfolio.case_study_url" class="btn btn-light" :href="portfolio.case_study_url" target="_blank" rel="noopener">External case study</a>
                                    </div>
                                </section>
                            </div>
                        </aside>
                    </div>
                </article>

                <section v-if="relatedPortfolios.length" class="border-top mt-5 pt-5" aria-labelledby="related-portfolios-title">
                    <div class="text-center mb-4 animate-on-scroll fade-up">
                        <p class="text-primary text-uppercase fw-semibold mb-1">More work</p>
                        <h2 id="related-portfolios-title" class="display-6 fw-bold">Related case studies</h2>
                    </div>
                    <div class="row g-4">
                        <div v-for="related in relatedPortfolios" :key="related.id" class="col-md-6 col-xl-4 animate-on-scroll fade-up stagger-item">
                            <PortfolioCard :portfolio="related" />
                        </div>
                    </div>
                </section>
            </template>
        </div>
    </section>
</template>

<style scoped>
.case-study-header {
    max-width: 880px;
}

.case-study-image {
    display: block;
    border-radius: 0.5rem;
    max-height: 460px;
    object-fit: cover;
    width: 100%;
}

.case-copy {
    color: #495057;
    font-size: 1rem;
    line-height: 1.72;
    white-space: pre-line;
}

.case-panel,
.testimonial-panel,
.case-sidebar {
    border: 1px solid rgba(33, 37, 41, 0.08);
    border-radius: 0.5rem;
    background: #fff;
}

.case-panel,
.testimonial-panel {
    padding: 1.25rem;
}

.testimonial-panel {
    background: rgba(var(--bs-primary-rgb), 0.06);
}

.case-screenshot {
    aspect-ratio: 16 / 10;
    object-fit: cover;
    width: 100%;
}

.case-sidebar {
    position: sticky;
    top: 5rem;
    overflow: hidden;
}

.case-sidebar-section {
    padding: 1.25rem;
}

.case-sidebar-section + .case-sidebar-section {
    border-top: 1px solid rgba(33, 37, 41, 0.08);
}

@media (max-width: 991.98px) {
    .case-sidebar {
        position: static;
    }
}
</style>
