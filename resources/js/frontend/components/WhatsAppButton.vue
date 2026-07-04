<script setup>
import { computed } from 'vue';
import { siteSettings } from '../siteSettings';

const props = defineProps({
    phone: { type: String, default: '' },
    message: { type: String, default: 'Hello, I would like to know more.' },
});

const resolvedPhone = computed(() => (
    props.phone || siteSettings.whatsapp || ''
).replace(/[^0-9]/g, ''));
</script>

<template>
    <a
        v-if="resolvedPhone"
        class="whatsapp-button btn btn-success rounded-circle shadow"
        :href="`https://wa.me/${resolvedPhone}?text=${encodeURIComponent(message)}`"
        target="_blank"
        rel="noopener noreferrer"
        aria-label="Chat with us on WhatsApp"
    >
        <i class="bi bi-whatsapp whatsapp-icon" aria-hidden="true"></i>
    </a>
</template>

<style scoped>
.whatsapp-button {
    position: fixed;
    right: 1.5rem;
    bottom: 1.5rem;
    z-index: 1030;
    display: grid;
    width: 3.5rem;
    height: 3.5rem;
    place-items: center;
    padding: 0;
    color: #fff;
    background-color: #25d366;
    border-color: #25d366;
    transition: background-color 260ms ease, border-color 260ms ease, transform 260ms var(--frontend-hover-ease, ease);
}

.whatsapp-button:hover,
.whatsapp-button:focus-visible {
    color: #fff;
    background-color: #1ebe5d;
    border-color: #1ebe5d;
    transform: translateY(-2px);
}

.whatsapp-icon {
    font-size: 1.75rem;
    line-height: 1;
}
</style>
