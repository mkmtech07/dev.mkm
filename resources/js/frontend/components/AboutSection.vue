<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import BaseCard from './base/BaseCard.vue';

const defaultContent = {
    id: 'fallback',
    title: 'Technology with a practical purpose',
    subtitle: 'Approachable tools built around the way real teams work.',
    description: 'We build practical business software that reduces complexity, saves time, and helps every customer grow with confidence.',
    image_url: null,
    mission: 'To make useful business technology simple, dependable, and accessible to growing teams.',
    vision: 'A future where every business can use technology confidently without unnecessary complexity.',
    years_of_experience: 10,
    projects_completed: 250,
    clients_served: 180,
    team_members: 24,
};

const about = ref(null);
let requestController = null;

const statistics = computed(() => {
    if (! about.value) {
        return [];
    }

    return [
        { label: 'Years of experience', value: about.value.years_of_experience, suffix: '+' },
        { label: 'Projects completed', value: about.value.projects_completed, suffix: '+' },
        { label: 'Clients served', value: about.value.clients_served, suffix: '+' },
        { label: 'Team members', value: about.value.team_members, suffix: '' },
    ].filter((statistic) => statistic.value !== null && statistic.value !== undefined && statistic.value !== '');
});

const loadAboutSection = async () => {
    requestController = new AbortController();

    try {
        const response = await fetch('/api/about-section', {
            headers: { Accept: 'application/json' },
            signal: requestController.signal,
        });

        if (!response.ok) {
            throw new Error(`About request failed with status ${response.status}`);
        }

        const payload = await response.json();
        about.value = payload.data || defaultContent;
    } catch (error) {
        if (error.name !== 'AbortError') {
            about.value = defaultContent;
        }
    }
};

onMounted(loadAboutSection);
onBeforeUnmount(() => requestController?.abort());
</script>

<template>
    <section v-if="about" class="section-padding bg-white">
        <div class="container">
            <div class="row align-items-center g-4 g-lg-5">
                <div class="col-lg-6 animate-on-scroll slide-right">
                    <img
                        v-if="about.image_url"
                        :src="about.image_url"
                        class="about-image shadow-sm"
                        :alt="about.title"
                        loading="eager"
                        fetchpriority="high"
                        decoding="async"
                        width="960"
                        height="720"
                    >
                    <div v-else class="about-image-placeholder shadow-sm" aria-hidden="true">
                        <span class="display-4 fw-bold">About</span>
                    </div>
                </div>

                <div class="col-lg-6 animate-on-scroll fade-up">
                    <p class="text-primary text-uppercase fw-semibold mb-2">About us</p>
                    <h1 class="display-5 fw-bold mb-3">{{ about.title }}</h1>
                    <p v-if="about.subtitle" class="lead text-secondary">{{ about.subtitle }}</p>
                    <p class="about-description text-secondary fs-6 mb-0">{{ about.description }}</p>
                </div>
            </div>
        </div>
    </section>

    <section v-if="statistics.length" class="py-4 bg-light border-top border-bottom">
        <div class="container">
            <div class="row g-4 justify-content-center text-center stagger-parent">
                <div
                    v-for="statistic in statistics"
                    :key="statistic.label"
                    class="col-6 col-lg-3 animate-on-scroll scale-in stagger-item"
                >
                    <div
                        class="counter-value display-6 fw-bold text-primary"
                        :data-counter-value="Number(statistic.value) || 0"
                        :data-counter-suffix="statistic.suffix"
                    >
                        {{ statistic.value }}{{ statistic.suffix }}
                    </div>
                    <div class="text-secondary">{{ statistic.label }}</div>
                </div>
            </div>
        </div>
    </section>

    <section v-if="about && (about.mission || about.vision)" class="section-padding">
        <div class="container">
            <div class="row g-4 justify-content-center stagger-parent">
                <div v-if="about.mission" class="col-md-6 animate-on-scroll fade-up stagger-item">
                    <BaseCard title="Our mission">
                        <p class="about-description text-secondary mb-0">{{ about.mission }}</p>
                    </BaseCard>
                </div>
                <div v-if="about.vision" class="col-md-6 animate-on-scroll fade-up stagger-item">
                    <BaseCard title="Our vision">
                        <p class="about-description text-secondary mb-0">{{ about.vision }}</p>
                    </BaseCard>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.about-image,
.about-image-placeholder {
    width: 100%;
    height: clamp(17rem, 34vw, 24rem);
    border-radius: 0.5rem;
}

.about-image {
    display: block;
    object-fit: cover;
}

.about-image-placeholder {
    display: grid;
    place-items: center;
    background: linear-gradient(135deg, #0d1b2a, var(--site-primary-color));
    color: rgba(255, 255, 255, 0.9);
}

.about-description {
    line-height: 1.62;
    white-space: pre-line;
}

@media (max-width: 767.98px) {
    .about-image,
    .about-image-placeholder {
        height: 17rem;
    }
}
</style>
