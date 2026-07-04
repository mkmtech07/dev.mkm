<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import BaseButton from './base/BaseButton.vue';
import { siteSettings } from '../siteSettings';

const props = defineProps({
    eyebrow: { type: String, default: `Welcome to ${siteSettings.siteName}` },
    title: { type: String, required: true },
    description: { type: String, required: true },
    buttonText: { type: String, default: 'Explore our services' },
    buttonLink: { type: String, default: '/services' },
    initialSliders: { type: Array, default: null },
});

const router = useRouter();
const sliders = ref(Array.isArray(props.initialSliders) ? props.initialSliders : []);
const slidersLoaded = ref(Array.isArray(props.initialSliders));
const activeIndex = ref(0);
let autoplayTimer = null;
let requestController = null;

const preloadImage = (url) => new Promise((resolve) => {
    if (! url) {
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

const fallbackSlide = computed(() => ({
    id: 'fallback',
    title: props.title,
    subtitle: props.description,
    button_text: props.buttonText,
    button_url: props.buttonLink,
    image_url: null,
    isFallback: true,
}));

const displayedSliders = computed(() => {
    if (sliders.value.length > 0) {
        return sliders.value;
    }

    return slidersLoaded.value ? [fallbackSlide.value] : [];
});

const currentSlide = computed(() => (
    displayedSliders.value[activeIndex.value] ?? null
));

const heroStyle = computed(() => {
    if (!currentSlide.value?.image_url) {
        return {};
    }

    return {
        backgroundImage: `linear-gradient(90deg, rgba(8, 18, 34, 0.82) 0%, rgba(8, 18, 34, 0.64) 31%, rgba(8, 18, 34, 0.24) 50%, rgba(8, 18, 34, 0.04) 68%, rgba(8, 18, 34, 0) 100%), url("${currentSlide.value.image_url}")`,
    };
});

const stopAutoplay = () => {
    if (autoplayTimer) {
        window.clearInterval(autoplayTimer);
        autoplayTimer = null;
    }
};

const startAutoplay = () => {
    stopAutoplay();

    if (displayedSliders.value.length > 1) {
        autoplayTimer = window.setInterval(() => {
            activeIndex.value = (activeIndex.value + 1) % displayedSliders.value.length;
        }, 6000);
    }
};

const showSlide = (index) => {
    activeIndex.value = index;
    startAutoplay();
};

const showPrevious = () => {
    const total = displayedSliders.value.length;
    showSlide((activeIndex.value - 1 + total) % total);
};

const showNext = () => {
    showSlide((activeIndex.value + 1) % displayedSliders.value.length);
};

const followButton = (url) => {
    if (!url) {
        return;
    }

    if (/^(https?:)?\/\//i.test(url) || /^(mailto|tel):/i.test(url)) {
        window.location.assign(url);
        return;
    }

    router.push(url);
};

const applySliders = (items) => {
    sliders.value = items;
    slidersLoaded.value = true;
    activeIndex.value = 0;
    startAutoplay();
};

const loadSliders = async () => {
    if (slidersLoaded.value) {
        startAutoplay();
        return;
    }

    requestController = new AbortController();

    try {
        const response = await fetch('/api/hero-sliders', {
            headers: { Accept: 'application/json' },
            signal: requestController.signal,
        });

        if (!response.ok) {
            throw new Error(`Hero slider request failed with status ${response.status}`);
        }

        const payload = await response.json();
        const items = Array.isArray(payload.data) ? payload.data : [];
        await preloadImage(items[0]?.image_url);
        applySliders(items);
    } catch (error) {
        if (error.name !== 'AbortError') {
            applySliders([]);
        }
    }
};

onMounted(loadSliders);

onBeforeUnmount(() => {
    requestController?.abort();
    stopAutoplay();
});
</script>

<template>
    <section
        v-if="currentSlide"
        class="hero-section position-relative overflow-hidden text-white"
        :style="heroStyle"
        @mouseenter="stopAutoplay"
        @mouseleave="startAutoplay"
        @focusin="stopAutoplay"
        @focusout="startAutoplay"
    >
        <div class="container position-relative z-1 py-4">
            <Transition name="hero-fade" mode="out-in">
                <div :key="currentSlide.id" class="row align-items-center g-4 py-lg-4">
                    <div class="col-lg-8 py-3 py-lg-4 hero-content">
                        <p class="hero-eyebrow text-uppercase fw-semibold mb-2">{{ eyebrow }}</p>
                        <h1 class="hero-title display-3 fw-bold mb-3">{{ currentSlide.title }}</h1>
                        <p class="hero-subtitle lead mb-4">{{ currentSlide.subtitle }}</p>

                        <template v-if="currentSlide.isFallback">
                            <slot name="action" :slide="currentSlide">
                                <div
                                    v-if="currentSlide.button_text && currentSlide.button_url"
                                    class="hero-actions d-flex flex-wrap gap-3"
                                >
                                    <BaseButton
                                        size="lg"
                                        @click="followButton(currentSlide.button_url)"
                                    >
                                        {{ currentSlide.button_text }}
                                    </BaseButton>
                                    <RouterLink class="btn btn-outline-light btn-lg" to="/contact">Request a demo</RouterLink>
                                </div>
                            </slot>
                        </template>

                        <div v-else-if="currentSlide.button_text && currentSlide.button_url" class="hero-actions d-flex flex-wrap gap-3">
                            <BaseButton
                                size="lg"
                                @click="followButton(currentSlide.button_url)"
                            >
                                {{ currentSlide.button_text }}
                            </BaseButton>
                        </div>
                    </div>
                </div>
            </Transition>
        </div>

        <template v-if="displayedSliders.length > 1">
            <button
                class="carousel-control-prev hero-control"
                type="button"
                aria-label="Show previous slide"
                @click="showPrevious"
            >
                <span class="carousel-control-prev-icon" aria-hidden="true"></span>
            </button>
            <button
                class="carousel-control-next hero-control"
                type="button"
                aria-label="Show next slide"
                @click="showNext"
            >
                <span class="carousel-control-next-icon" aria-hidden="true"></span>
            </button>

            <div class="hero-indicators position-absolute start-50 translate-middle-x d-flex gap-2">
                <button
                    v-for="(slide, index) in displayedSliders"
                    :key="slide.id"
                    class="hero-indicator border-0 rounded-pill"
                    :class="{ active: index === activeIndex }"
                    type="button"
                    :aria-label="`Show slide ${index + 1}`"
                    :aria-current="index === activeIndex ? 'true' : undefined"
                    @click="showSlide(index)"
                ></button>
            </div>
        </template>
    </section>
</template>

<style scoped>
.hero-section {
    min-height: clamp(33.75rem, 58vh, 38.75rem);
    display: flex;
    align-items: center;
    background-color: #0d1b2a;
    background-image: linear-gradient(90deg, rgba(8, 18, 34, 0.9) 0%, rgba(8, 18, 34, 0.58) 42%, rgba(var(--bs-primary-rgb), 0.08) 100%);
    background-position: center right;
    background-size: cover;
}

.hero-content {
    max-width: 43rem;
    padding-inline: 0;
}

.hero-eyebrow {
    color: #9ee8ff;
    font-size: 0.82rem;
    letter-spacing: 0.06em;
}

.hero-title {
    max-width: 13.5ch;
    font-size: clamp(2.65rem, 4.7vw, 3.75rem);
    font-weight: 700;
    line-height: 1.08;
    text-wrap: balance;
}

.hero-subtitle {
    max-width: 38rem;
    color: rgba(255, 255, 255, 0.9);
    font-size: clamp(1rem, 1.15vw, 1.15rem);
    line-height: 1.62;
}

.hero-control {
    width: 5%;
    min-width: 3rem;
}

.hero-indicators {
    bottom: 1.1rem;
    z-index: 2;
}

.hero-indicator {
    width: 2rem;
    height: 0.25rem;
    padding: 0;
    background: rgba(255, 255, 255, 0.45);
    transition: width 260ms var(--frontend-hover-ease, ease), background-color 260ms ease;
}

.hero-indicator.active {
    width: 3.25rem;
    background: #fff;
}

.hero-fade-enter-active,
.hero-fade-leave-active {
    transition: opacity 760ms var(--frontend-ease, ease), transform 760ms var(--frontend-ease, ease);
}

.hero-fade-enter-from,
.hero-fade-leave-to {
    opacity: 0;
    transform: translateY(0.75rem);
}

.hero-actions {
    opacity: 1;
    transform: none;
    transition: opacity 760ms var(--frontend-ease, ease) 140ms, transform 760ms var(--frontend-ease, ease) 140ms;
}

@media (max-width: 767.98px) {
    .hero-section {
        min-height: 29rem;
        background-position: 64% center;
    }

    .hero-content {
        text-align: left;
    }

    .hero-content h1 {
        font-size: clamp(2rem, 10vw, 2.85rem);
    }

    .hero-title,
    .hero-subtitle {
        max-width: none;
    }

    .hero-actions {
        justify-content: flex-start;
    }
}

@media (prefers-reduced-motion: reduce) {
    .hero-fade-enter-active,
    .hero-fade-leave-active,
    .hero-indicator,
    .hero-actions {
        transition: none;
    }

    .hero-actions {
        opacity: 1;
        transform: none;
    }
}
</style>
