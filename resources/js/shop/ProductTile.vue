<script setup>
import { computed } from 'vue';

const { product } = defineProps({
    product: { type: Object, required: true },
    base: { type: String, required: true },
    money: { type: Function, required: true },
});

const discount = computed(() => product.compare_minor
    ? Math.floor((product.compare_minor - product.price_minor) * 100 / product.compare_minor)
    : 0);
</script>

<template>
    <article class="tile">
        <a :href="base + '/products/' + product.slug" :aria-labelledby="'product-' + product.slug">
            <div class="tile-media">
                <img v-if="product.images[0]" :src="product.images[0]" alt="" loading="lazy" width="400" height="400">
                <i v-else class="bi bi-bag" aria-hidden="true"></i>
                <span v-if="!product.available" class="stock stock-unavailable">Out of stock</span>
                <span v-else-if="discount > 0" class="discount">{{ discount }}% off</span>
            </div>
            <div class="tile-body">
                <p v-if="product.brand || product.category" class="muted tile-meta">{{ product.brand || product.category }}</p>
                <h3 :id="'product-' + product.slug">{{ product.title }}</h3>
                <p class="tile-price"><strong>{{ money(product.price_minor) }}</strong>
                    <s v-if="product.compare_minor" class="muted">{{ money(product.compare_minor) }}</s>
                </p>
                <span class="tile-action">View product</span>
            </div>
        </a>
    </article>
</template>
