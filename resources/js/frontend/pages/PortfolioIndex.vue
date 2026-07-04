<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import PortfolioCard from '../components/PortfolioCard.vue';
import BaseEmptyState from '../components/base/BaseEmptyState.vue';
import BaseLoader from '../components/base/BaseLoader.vue';
import { siteSettings } from '../siteSettings';

const route = useRoute();
const router = useRouter();
const portfolios = ref([]);
const featuredPortfolios = ref([]);
const categories = ref([]);
const projectTypes = ref([]);
const loading = ref(true);
const errorMessage = ref('');
const searchInput = ref('');
const selectedCategory = ref('');
const selectedProjectType = ref('');
const pagination = ref({ current_page: 1, last_page: 1, total: 0 });
let requestController;

const currentCategory = computed(() => categories.value.find((category) => category.slug === selectedCategory.value) || null);
const pageTitle = computed(() => currentCategory.value ? `${currentCategory.value.name} Case Studies` : `${siteSettings.siteName} Portfolio`);
const pageDescription = computed(() => currentCategory.value
    ? `Completed ${currentCategory.value.name.toLowerCase()} projects, launches, and delivery stories.`
    : 'Browse completed website, software, billing, ecommerce, and CMS projects delivered for clients.'
);

const buildRouteTarget = (page = 1) => ({
    name: selectedCategory.value ? 'portfolio-category' : 'portfolio',
    params: selectedCategory.value ? { slug: selectedCategory.value } : {},
    query: {
        ...(searchInput.value.trim() ? { search: searchInput.value.trim() } : {}),
        ...(selectedProjectType.value ? { project_type: selectedProjectType.value } : {}),
        ...(page > 1 ? { page } : {}),
    },
});

const loadPortfolios = async () => {
    requestController?.abort();
    const controller = new AbortController();
    requestController = controller;
    loading.value = true;
    errorMessage.value = '';

    const search = String(route.query.search || '').trim();
    const category = route.name === 'portfolio-category' ? String(route.params.slug || '').trim() : '';
    const projectType = String(route.query.project_type || '').trim();
    const page = Number(route.query.page || 1);

    searchInput.value = search;
    selectedCategory.value = category;
    selectedProjectType.value = projectType;

    const params = new URLSearchParams();
    if (search) params.set('search', search);
    if (category) params.set('category', category);
    if (projectType) params.set('project_type', projectType);
    if (page > 1) params.set('page', String(page));

    try {
        const response = await fetch(`/api/portfolios?${params.toString()}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });

        if (! response.ok) {
            throw new Error('Unable to load portfolio items right now.');
        }

        const payload = await response.json();
        portfolios.value = Array.isArray(payload.data) ? payload.data : [];
        featuredPortfolios.value = Array.isArray(payload.featured) ? payload.featured : [];
        categories.value = Array.isArray(payload.categories) ? payload.categories : [];
        projectTypes.value = Array.isArray(payload.project_types) ? payload.project_types : [];
        pagination.value = payload.meta || { current_page: 1, last_page: 1, total: portfolios.value.length };
    } catch (error) {
        if (error.name !== 'AbortError') {
            portfolios.value = [];
            featuredPortfolios.value = [];
            errorMessage.value = error.message || 'Unable to load portfolio items right now.';
        }
    } finally {
        if (requestController === controller && ! controller.signal.aborted) {
            loading.value = false;
        }
    }
};

const applyFilters = () => {
    router.push(buildRouteTarget());
};

const clearFilters = () => {
    searchInput.value = '';
    selectedCategory.value = '';
    selectedProjectType.value = '';
    router.push({ name: 'portfolio' });
};

const chooseCategory = (slug) => {
    selectedCategory.value = slug;
    router.push(buildRouteTarget());
};

const changePage = (page) => {
    if (page < 1 || page > pagination.value.last_page || page === pagination.value.current_page) {
        return;
    }

    router.push(buildRouteTarget(page));
};

watch(() => route.fullPath, loadPortfolios, { immediate: true });
onBeforeUnmount(() => requestController?.abort());
</script>

<template>
    <div>
        <section class="portfolio-hero section-padding bg-white border-bottom">
            <div class="container">
                <div class="row align-items-center g-4 g-lg-5">
                    <div class="col-lg-7 animate-on-scroll fade-up">
                        <p class="text-primary text-uppercase fw-semibold mb-2">Client work</p>
                        <h1 class="display-4 fw-bold mb-3">{{ pageTitle }}</h1>
                        <p class="lead text-secondary mb-0">{{ pageDescription }}</p>
                    </div>
                    <div class="col-lg-5 animate-on-scroll scale-in">
                        <div class="portfolio-hero-panel shadow-sm">
                            <div class="d-flex justify-content-between align-items-center gap-3 mb-4">
                                <span class="text-uppercase small fw-semibold text-secondary">Published work</span>
                                <span class="h2 fw-bold mb-0 text-primary">{{ pagination.total }}</span>
                            </div>
                            <div class="row g-3">
                                <div class="col-6">
                                    <div class="portfolio-stat">
                                        <span class="d-block h4 mb-1">{{ categories.length }}</span>
                                        <span class="small text-secondary">Categories</span>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="portfolio-stat">
                                        <span class="d-block h4 mb-1">{{ projectTypes.length }}</span>
                                        <span class="small text-secondary">Project types</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="section-padding">
            <div class="container">
                <form class="portfolio-filter row g-3 align-items-end mb-4 animate-on-scroll fade-up" @submit.prevent="applyFilters">
                    <div class="col-lg-5">
                        <label class="form-label" for="portfolio-search">Search work</label>
                        <input
                            id="portfolio-search"
                            v-model="searchInput"
                            class="form-control form-control-lg"
                            type="search"
                            placeholder="Search case studies"
                        >
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label class="form-label" for="portfolio-category">Category</label>
                        <select id="portfolio-category" v-model="selectedCategory" class="form-select form-select-lg">
                            <option value="">All categories</option>
                            <option v-for="category in categories" :key="category.id" :value="category.slug">
                                {{ category.name }}
                            </option>
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label class="form-label" for="portfolio-type">Project type</label>
                        <select id="portfolio-type" v-model="selectedProjectType" class="form-select form-select-lg">
                            <option value="">All project types</option>
                            <option v-for="type in projectTypes" :key="type.value" :value="type.value">
                                {{ type.label }}
                            </option>
                        </select>
                    </div>
                    <div class="col-auto">
                        <button class="btn btn-primary btn-lg" type="submit">Filter</button>
                    </div>
                </form>

                <div v-if="categories.length" class="portfolio-category-pills d-flex flex-wrap gap-2 mb-5 animate-on-scroll fade-up">
                    <button
                        class="btn btn-sm"
                        :class="selectedCategory === '' ? 'btn-primary' : 'btn-outline-primary'"
                        type="button"
                        @click="chooseCategory('')"
                    >
                        All
                    </button>
                    <button
                        v-for="category in categories"
                        :key="category.id"
                        class="btn btn-sm"
                        :class="selectedCategory === category.slug ? 'btn-primary' : 'btn-outline-primary'"
                        type="button"
                        @click="chooseCategory(category.slug)"
                    >
                        {{ category.name }}
                        <span class="ms-1">({{ category.portfolios_count }})</span>
                    </button>
                </div>

                <BaseLoader v-if="loading" />

                <div v-else-if="errorMessage" class="alert alert-danger text-center" role="alert">
                    {{ errorMessage }}
                </div>

                <template v-else>
                    <section v-if="featuredPortfolios.length && !selectedCategory && !searchInput && !selectedProjectType" class="mb-5 pb-lg-4" aria-labelledby="featured-portfolios-title">
                        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-end gap-3 mb-4 animate-on-scroll fade-up">
                            <div>
                                <p class="text-primary text-uppercase fw-semibold mb-1">Selected launches</p>
                                <h2 id="featured-portfolios-title" class="display-6 fw-bold mb-0">Featured case studies</h2>
                            </div>
                        </div>
                        <div class="row g-4 stagger-parent">
                            <div v-for="(portfolio, index) in featuredPortfolios.slice(0, 3)" :key="`featured-${portfolio.id}`" class="col-md-6 col-xl-4 animate-on-scroll fade-up stagger-item">
                                <PortfolioCard :portfolio="portfolio" :image-loading="index < 3 ? 'eager' : 'lazy'" :image-fetch-priority="index === 0 ? 'high' : 'auto'" />
                            </div>
                        </div>
                    </section>

                    <section aria-labelledby="portfolio-list-title">
                        <div class="d-flex align-items-end justify-content-between gap-3 mb-4 animate-on-scroll fade-up">
                            <div>
                                <p class="text-primary text-uppercase fw-semibold mb-1">All work</p>
                                <h2 id="portfolio-list-title" class="display-6 fw-bold mb-0">Case studies</h2>
                            </div>
                            <span v-if="pagination.total" class="text-secondary">{{ pagination.total }} items</span>
                        </div>

                        <div v-if="portfolios.length" class="row g-4 stagger-parent">
                            <div v-for="(portfolio, index) in portfolios" :key="portfolio.id" class="col-md-6 col-xl-4 animate-on-scroll fade-up stagger-item">
                                <PortfolioCard :portfolio="portfolio" :image-loading="index < 3 ? 'eager' : 'lazy'" :image-fetch-priority="index === 0 ? 'high' : 'auto'" />
                            </div>
                        </div>

                        <BaseEmptyState
                            v-else
                            title="No case studies found"
                            message="Try another keyword, category, or project type."
                            button-text="Clear filters"
                            @action="clearFilters"
                        />

                        <nav v-if="pagination.last_page > 1" class="d-flex justify-content-center mt-5" aria-label="Portfolio pagination">
                            <ul class="pagination mb-0">
                                <li class="page-item" :class="{ disabled: pagination.current_page === 1 }">
                                    <button class="page-link" type="button" @click="changePage(pagination.current_page - 1)">Previous</button>
                                </li>
                                <li
                                    v-for="page in pagination.last_page"
                                    :key="page"
                                    class="page-item"
                                    :class="{ active: page === pagination.current_page }"
                                >
                                    <button class="page-link" type="button" @click="changePage(page)">{{ page }}</button>
                                </li>
                                <li class="page-item" :class="{ disabled: pagination.current_page === pagination.last_page }">
                                    <button class="page-link" type="button" @click="changePage(pagination.current_page + 1)">Next</button>
                                </li>
                            </ul>
                        </nav>
                    </section>
                </template>
            </div>
        </section>
    </div>
</template>

<style scoped>
.portfolio-hero-panel,
.portfolio-stat {
    border: 1px solid rgba(33, 37, 41, 0.08);
    border-radius: 0.5rem;
    background: #fff;
}

.portfolio-hero-panel {
    padding: 1.5rem;
}

.portfolio-stat {
    padding: 0.85rem;
}

.portfolio-filter {
    border: 1px solid rgba(15, 23, 42, 0.08);
    border-radius: 0.5rem;
    background: #fff;
    box-shadow: 0 0.45rem 1rem rgba(15, 23, 42, 0.06);
    padding: 0.85rem;
}

.portfolio-filter .form-control-lg,
.portfolio-filter .form-select-lg {
    min-height: 2.75rem;
    padding: 0.55rem 0.8rem;
    font-size: 1rem;
}

.portfolio-category-pills .btn {
    white-space: normal;
}

@media (max-width: 575.98px) {
    .portfolio-hero-panel {
        padding: 1.25rem;
    }

    .portfolio-filter .col-auto,
    .portfolio-filter .btn {
        width: 100%;
    }
}
</style>
