<script setup>
defineProps({
    title: { type: String, required: true },
    image: { type: String, required: true },
    category: { type: String, default: 'Project' },
});
</script>

<template>
    <figure class="gallery-card polish-card card h-100 overflow-hidden border-0 shadow-sm">
        <img :src="image" class="card-img-top gallery-image" :alt="title" loading="lazy" decoding="async" width="640" height="416">
        <figcaption class="card-body">
            <small class="text-primary text-uppercase fw-semibold">{{ category }}</small>
            <h2 class="h5 mt-1 mb-0">{{ title }}</h2>
        </figcaption>
    </figure>
</template>

<style scoped>
.gallery-image {
    width: 100%;
    height: 13rem;
    aspect-ratio: 16 / 10;
    object-fit: cover;
}
</style>
