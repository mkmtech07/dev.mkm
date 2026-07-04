<script setup>
import DOMPurify from 'dompurify';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import BaseLoader from '../components/base/BaseLoader.vue';
import PageBlockRenderer from '../components/PageBlockRenderer.vue';
import { applySeo, loadRouteSeo, siteSettings } from '../siteSettings';

const route = useRoute();
const page = ref(null);
const pageBlocks = ref([]);
const loading = ref(true);
const notFound = ref(false);
const errorMessage = ref('');
const appName = siteSettings.siteName;

let requestController;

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
    const timeout = window.setTimeout(finish, 1400);

    image.onload = finish;
    image.onerror = finish;
    image.src = url;
});

const firstBlockImage = (blocks) => {
    const firstBlock = blocks.find((block) => block.type === 'hero') || blocks[0];

    return firstBlock?.background_image || firstBlock?.image || null;
};

const safeContent = computed(() => DOMPurify.sanitize(page.value?.content || '', {
    USE_PROFILES: { html: true },
}));

const updateMetadata = (title, description = '') => {
    if (page.value) {
        loadRouteSeo(route.fullPath);
    } else {
        applySeo({ title: `${title} | ${appName}`, description });
    }
};

const loadPage = async (slug) => {
    requestController?.abort();
    const controller = new AbortController();
    requestController = controller;

    loading.value = true;
    page.value = null;
    pageBlocks.value = [];
    notFound.value = false;
    errorMessage.value = '';

    try {
        const response = await fetch(`/api/pages/${encodeURIComponent(slug)}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });

        if (response.status === 404) {
            notFound.value = true;
            updateMetadata('Page Not Found');
            return;
        }

        if (! response.ok) {
            throw new Error('Unable to load this page right now.');
        }

        const payload = await response.json();
        page.value = payload.data;
        updateMetadata(
            page.value.meta_title || page.value.title,
            page.value.meta_description || '',
        );

        try {
            const blocksResponse = await fetch(`/api/pages/${encodeURIComponent(slug)}/blocks`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });

            if (blocksResponse.ok) {
                const blocksPayload = await blocksResponse.json();
                const blocks = Array.isArray(blocksPayload.blocks) ? blocksPayload.blocks : [];
                await preloadImage(firstBlockImage(blocks));
                pageBlocks.value = blocks;
            }
        } catch (blocksError) {
            if (blocksError.name !== 'AbortError') {
                pageBlocks.value = [];
            }
        }
    } catch (error) {
        if (error.name !== 'AbortError') {
            errorMessage.value = error.message || 'Unable to load this page right now.';
            updateMetadata('Page Error');
        }
    } finally {
        if (requestController === controller && ! controller.signal.aborted) {
            loading.value = false;
        }
    }
};

watch(
    () => route.params.slug,
    (slug) => loadPage(String(slug)),
    { immediate: true },
);

onBeforeUnmount(() => {
    requestController?.abort();
});
</script>

<template>
    <div class="dynamic-page bg-white">
        <section v-if="loading" class="section-padding">
            <div class="container">
                <BaseLoader />
            </div>
        </section>

        <section v-else-if="notFound" class="section-padding">
            <div class="container text-center py-5">
                <p class="display-1 fw-bold text-primary mb-2">404</p>
                <h1 class="h2 mb-3">Page not found</h1>
                <p class="text-secondary mb-4">The page may have moved, been unpublished, or never existed.</p>
                <RouterLink class="btn btn-primary" to="/">Back to home</RouterLink>
            </div>
        </section>

        <section v-else-if="errorMessage" class="section-padding">
            <div class="container">
                <div class="alert alert-danger text-center" role="alert">
                    {{ errorMessage }}
                </div>
            </div>
        </section>

        <template v-else-if="page && pageBlocks.length">
            <PageBlockRenderer
                v-for="(block, index) in pageBlocks"
                :key="`${block.block_key || block.type}-${index}`"
                :block="block"
            />
        </template>

        <section v-else-if="page" class="section-padding">
            <div class="container">
                <article>
                    <header class="mx-auto mb-5 text-center page-header animate-on-scroll fade-up">
                        <h1 class="display-5 fw-bold mb-3">{{ page.title }}</h1>
                        <p v-if="page.meta_description" class="lead text-secondary mb-0">
                            {{ page.meta_description }}
                        </p>
                    </header>

                    <img
                        v-if="page.featured_image"
                        class="featured-image img-fluid shadow-sm mb-5 animate-on-scroll scale-in"
                        :src="page.featured_image"
                        :alt="page.title"
                        loading="eager"
                        fetchpriority="high"
                        decoding="async"
                        width="1200"
                        height="675"
                    >

                    <div class="page-content mx-auto animate-on-scroll fade-up" v-html="safeContent"></div>
                </article>
            </div>
        </section>
    </div>
</template>

<style scoped>
.page-header,
.page-content {
    max-width: 860px;
}

.featured-image {
    display: block;
    width: 100%;
    border-radius: 0.5rem;
    max-height: 440px;
    object-fit: cover;
}

.page-content {
    color: #495057;
    font-size: 1rem;
    line-height: 1.72;
}

.page-content :deep(h2),
.page-content :deep(h3),
.page-content :deep(h4) {
    color: #212529;
    font-weight: 600;
    margin-bottom: 1rem;
    margin-top: 1.75rem;
}

.page-content :deep(img) {
    height: auto;
    max-width: 100%;
    border-radius: 0.75rem;
}

.page-content :deep(a) {
    color: var(--bs-primary);
}
</style>
