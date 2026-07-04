<script setup>
import BaseButton from './BaseButton.vue';

defineProps({
    title: {
        type: String,
        required: true,
    },
    message: {
        type: String,
        default: '',
    },
    buttonText: {
        type: String,
        default: '',
    },
});

defineEmits(['action']);
</script>

<template>
    <div class="empty-state border bg-light p-4 p-md-5 text-center animate-on-scroll fade-up">
        <h2 class="h4 mb-2">{{ title }}</h2>
        <p v-if="message" class="text-body-secondary mb-4">{{ message }}</p>
        <BaseButton v-if="buttonText" @click="$emit('action')">
            {{ buttonText }}
        </BaseButton>
    </div>
</template>
