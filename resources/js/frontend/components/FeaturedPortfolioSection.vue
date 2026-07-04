<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import BaseSectionTitle from './base/BaseSectionTitle.vue';
import PortfolioCard from './PortfolioCard.vue';

defineProps({
    eyebrow: {
        type: String,
        default: 'Recent work',
    },
    title: {
        type: String,
        default: 'Featured case studies',
    },
    description: {
        type: String,
        default: 'See how real projects moved from requirement to launch.',
    },
});

const portfolios = ref([]);
let requestController = null;

const displayedPortfolios = computed(() => portfolios.value.slice(0, 3));

const loadPortfolios = async () => {
    requestController = new AbortController();

    try {
        const response = await fetch('/api/portfolios/featured?limit=3', {
            headers: { Accept: 'application/json' },
            signal: requestController.signal,
        });

        if (! response.ok) {
            throw new Error(`Featured portfolios request failed with status ${response.status}`);
        }

        const payload = await response.json();
        portfolios.value = Array.isArray(payload.data) ? payload.data : [];
    } catch (error) {
        if (error.name !== 'AbortError') {
            portfolios.value = [];
        }
    }
};

onMounted(loadPortfolios);
onBeforeUnmount(() => requestController?.abort());
</script>

<template>
    <section v-if="displayedPortfolios.length" class="section-padding bg-white">
        <div class="container">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-end gap-3 mb-5">
                <BaseSectionTitle
                    class="portfolio-title animate-on-scroll fade-up"
                    :eyebrow="eyebrow"
                    :title="title"
                    :description="description"
                />
                <RouterLink class="btn btn-outline-primary animate-on-scroll fade-up" to="/portfolio">View portfolio</RouterLink>
            </div>

            <div class="row g-4 stagger-parent">
                <div v-for="portfolio in displayedPortfolios" :key="portfolio.id" class="col-md-6 col-xl-4 animate-on-scroll fade-up stagger-item">
                    <PortfolioCard :portfolio="portfolio" />
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.portfolio-title {
    max-width: 42rem;
}
</style>
