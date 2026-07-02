<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    icon: { type: String, default: '01' },
    image: { type: String, default: '' },
});

const isBootstrapIcon = computed(() => /^bi\s+bi-[a-z0-9-]+$/i.test(props.icon.trim()));
const iconClass = computed(() => props.icon.trim().split(/\s+/));
</script>

<template>
    <article class="card h-100 border-0 shadow-sm">
        <img v-if="image" :src="image" class="card-img-top service-image" :alt="title">
        <div class="card-body p-4">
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
    height: 13rem;
    object-fit: cover;
}

.service-icon {
    display: grid;
    width: 3rem;
    height: 3rem;
    place-items: center;
    border-radius: 0.75rem;
    background: rgba(var(--bs-primary-rgb), 0.1);
    color: var(--site-primary-color);
    font-size: 1.25rem;
    font-weight: 700;
    overflow: hidden;
    text-align: center;
    white-space: nowrap;
}

.service-icon span {
    display: block;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
}
</style>
