<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import HeroSection from '../components/HeroSection.vue';
import HomepageSectionRenderer from '../components/HomepageSectionRenderer.vue';
import ServicesSection from '../components/ServicesSection.vue';
import TestimonialsSection from '../components/TestimonialsSection.vue';
import TeamSection from '../components/TeamSection.vue';
import FAQSection from '../components/FAQSection.vue';
import BaseButton from '../components/base/BaseButton.vue';
import { siteSettings } from '../siteSettings';

const homepageSections = ref(null);
const heroSliders = ref(null);
let requestController = null;

const preloadImage = (url) => new Promise((resolve) => {
    if (!url) {
        resolve();
        return;
    }

    const image = new Image();
    let settled = false;
    const finish = () => {
        if (settled) {
            return;
        }

        settled = true;
        window.clearTimeout(timeout);
        resolve();
    };
    const timeout = window.setTimeout(finish, 1600);

    image.onload = finish;
    image.onerror = finish;
    image.src = url;
});

const firstHomepageImage = (sections) => {
    const firstSection = sections.find((section) => section.type === 'hero') || sections[0];

    return firstSection?.background_image || firstSection?.image || null;
};

const loadHeroSliders = async (signal) => {
    const response = await fetch('/api/hero-sliders', {
        headers: { Accept: 'application/json' },
        signal,
    });

    if (!response.ok) {
        throw new Error(`Hero slider request failed with status ${response.status}`);
    }

    const payload = await response.json();
    const sliders = Array.isArray(payload.data) ? payload.data : [];
    await preloadImage(sliders[0]?.image_url);

    return sliders;
};

const loadHomepageSections = async () => {
    requestController = new AbortController();

    try {
        const response = await fetch('/api/homepage-sections', {
            headers: { Accept: 'application/json' },
            signal: requestController.signal,
        });

        if (!response.ok) {
            throw new Error(`Homepage sections request failed with status ${response.status}`);
        }

        const payload = await response.json();
        const sections = Array.isArray(payload.sections) ? payload.sections : [];

        if (!sections.length) {
            heroSliders.value = await loadHeroSliders(requestController.signal);
        } else {
            await preloadImage(firstHomepageImage(sections));
            heroSliders.value = [];
        }

        homepageSections.value = sections;
    } catch (error) {
        if (error.name !== 'AbortError') {
            heroSliders.value = [];
            homepageSections.value = [];
        }
    }
};

onMounted(loadHomepageSections);
onBeforeUnmount(() => requestController?.abort());
</script>

<template>
    <div v-if="homepageSections === null" class="homepage-loading d-flex align-items-center justify-content-center" role="status" aria-label="Loading homepage">
        <div class="spinner-border text-primary"></div>
    </div>

    <template v-else-if="homepageSections.length">
        <HomepageSectionRenderer
            v-for="(section, index) in homepageSections"
            :key="`${section.section_key || section.type}-${index}`"
            :section="section"
        />
    </template>

    <template v-else>
        <HeroSection
            :initial-sliders="heroSliders || []"
            :title="siteSettings.tagline || 'Transform Your Business with Technology'"
            :description="`${siteSettings.siteName} delivers modern websites, custom software, billing systems, POS solutions, eCommerce platforms, and mobile applications designed to help businesses streamline operations, enhance productivity, and achieve sustainable growth.`"
        >
            <template #action>
                <div class="hero-actions d-flex flex-wrap gap-3">
                    <RouterLink v-slot="{ navigate }" custom to="/services">
                        <BaseButton size="lg" @click="navigate">Explore our services</BaseButton>
                    </RouterLink>
                    <RouterLink class="btn btn-outline-light btn-lg" to="/contact">Request a demo</RouterLink>
                </div>
            </template>
        </HeroSection>

        <ServicesSection />
        <TestimonialsSection />
        <TeamSection />
        <FAQSection />
    </template>
</template>

<style scoped>
.homepage-loading {
    min-height: 27rem;
}
</style>
