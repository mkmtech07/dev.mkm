<script setup>
import { computed, onMounted, reactive, ref, shallowRef, watch } from 'vue';
import AddressFields from './AddressFields.vue';
import ProductTile from './ProductTile.vue';
import { checkoutIntent, newRequestKey, quantityMilli, retainCheckoutIntent } from './checkout.js';

const { initial } = defineProps({ initial: { type: Object, required: true } });
const { store, base, page, states, policy, policyLabels = {}, navigation = [] } = initial;
const theme = store?.appearance ?? {};
const currency = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' });
const money = minor => currency.format(Number(minor) / 100);
const titleCase = value => value?.replaceAll('_', ' ').replace(/^./, letter => letter.toUpperCase());
const busy = ref(false);
const catalogBusy = ref(false);
const catalogError = ref('');
const error = ref('');
const info = ref('');
let csrf = document.querySelector('meta[name="csrf-token"]').content;

const sortOptions = {
    featured: 'Featured', title: 'Product name', price_low: 'Price: low to high', price_high: 'Price: high to low',
};
const query = new URLSearchParams(page === 'shop.home' ? window.location.search : '');
const requestedPage = Number(query.get('page'));
const queryValue = (key, max) => (query.get(key) ?? '').trim().slice(0, max);
const filters = reactive({
    search: queryValue('search', 100), category: queryValue('category', 80), brand: queryValue('brand', 80),
    sort: Object.hasOwn(sortOptions, query.get('sort')) ? query.get('sort') : 'featured',
    page: Number.isInteger(requestedPage) && requestedPage >= 1 && requestedPage <= 100000 ? requestedPage : 1,
});
const showHomeSections = computed(() => !(filters.search || filters.category || filters.brand || filters.sort !== 'featured' || filters.page > 1));
const catalog = ref({ products: [], categories: [], brands: [], page: 1, pages: 1, total: 0 });
const departments = computed(() => catalog.value.categories.length ? catalog.value.categories : navigation);
const featuredProduct = computed(() => catalog.value.products.find(product => product.featured && product.available));
const categoryNames = computed(() => new Map(catalog.value.categories.map(category => [category.id, category.name])));
const categoryShowcase = computed(() => {
    const categories = departments.value;
    return [
        ...categories.filter(category => category.featured),
        ...categories.filter(category => !category.featured && !category.parent_id),
    ].slice(0, 8);
});
const categoryTitle = computed(() => catalog.value.categories.find(category => category.slug === filters.category)?.name);
const catalogTitle = computed(() => filters.search ? 'Search results' : categoryTitle.value || 'All products');
const catalogHref = category => base + '?' + new URLSearchParams({ category });
const departmentsMenu = ref(null);
const related = ref([]);
const variants = ref([]);
const photo = ref(initial.product?.images[0] ?? '');
const quantity = ref('1');
const cart = ref(null);
const cartCount = computed(() => cart.value?.lines.length ?? initial.cartCount ?? 0);
const coupon = ref('');
const estimatedSubtotal = computed(() => cart.value?.lines.reduce((total, line) => total + line.gross_minor, 0) ?? 0);
const identity = ref(null);
const register = ref(false);
const account = reactive({ email: '', password: '', name: '' });
const passwordMode = ref('');
const resetToken = ref('');
const newPassword = reactive({ password: '', password_confirmation: '' });
const history = ref({ orders: [], page: 1, pages: 1 });
const tracking = reactive({ number: '', token: '' });
const order = ref(null);
const trackingToken = ref(null);
const returnDetails = reactive({ reason: '', quantities: {} });
const paymentSubmission = reactive({ reference: '', amount: '', attachment: null });
let paymentKey, returnKey;
const separateDelivery = ref(false);
const blankAddress = () => ({ name: '', phone: '', line1: '', line2: '', landmark: '', city: '', district: '', state: '', pin: '', country: 'IN' });
const savedAddresses = ref([]);
const activeAddress = ref(null);
const blankSavedAddress = () => ({ label: '', default_billing: false, default_shipping: false, address: blankAddress() });
const instructionLabels = {
    instructions: 'Instructions', upi_id: 'UPI ID', bank_name: 'Bank', bank_holder: 'Account holder',
    bank_number: 'Account number', bank_ifsc: 'IFSC',
};
const checkout = reactive({ email: '', shipping_id: '', payment_method: '', billing: blankAddress(), delivery: blankAddress() });
const quote = ref(null);
const intent = shallowRef(null);
const recoveryStorageKey = 'shop-checkout:' + base;
const method = computed(() => cart.value?.shipping.find(option => String(option.id) === checkout.shipping_id));
const payments = computed(() => method.value
    ? Object.entries(cart.value?.payment_methods ?? {}).filter(([key]) =>
        ['upi', 'bank_transfer'].includes(key) || (key === 'pickup') === (method.value.kind === 'pickup'))
    : []);
watch(method, () => {
    checkout.payment_method = payments.value[0]?.[0] ?? '';
});
watch([checkout, separateDelivery], () => {
    if (!intent.value) quote.value = null;
});

async function api(path, data, method = data === undefined ? 'GET' : 'POST') {
    const multipart = data instanceof FormData;
    const response = await fetch(base + '/api/' + path, {
        method,
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, ...(!multipart && { 'Content-Type': 'application/json' }) },
        body: data === undefined || multipart ? data : JSON.stringify(data),
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
        const problem = new Error(Object.values(result.errors ?? {})[0]?.[0] ?? result.message ?? 'The store could not complete this request.');
        problem.status = response.status;
        throw problem;
    }
    return result;
}

async function operation(action) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    info.value = '';
    try {
        await action();
    } catch (problem) {
        error.value = problem.message;
    } finally {
        busy.value = false;
    }
}

async function loadCatalog(next = 1, scroll = false) {
    if (catalogBusy.value) return;
    filters.page = next;
    catalogBusy.value = true;
    catalogError.value = '';
    const params = new URLSearchParams();
    if (filters.search) params.set('search', filters.search);
    if (filters.category) params.set('category', filters.category);
    if (filters.brand) params.set('brand', filters.brand);
    if (filters.sort !== 'featured') params.set('sort', filters.sort);
    if (filters.page > 1) params.set('page', filters.page);
    try {
        catalog.value = await api('catalog' + (params.size ? '?' + params : ''));
        const url = new URL(window.location.href);
        for (const key of Object.keys(filters)) {
            if (params.has(key)) url.searchParams.set(key, params.get(key));
            else url.searchParams.delete(key);
        }
        if (url.href !== window.location.href) window.history.replaceState(window.history.state, '', url);
        if (scroll) {
            await focusHeading('catalog-title');
            document.getElementById('catalog')?.scrollIntoView();
        }
    } catch (problem) {
        catalogError.value = problem.message;
    } finally {
        catalogBusy.value = false;
    }
}

function clearFilters() {
    filters.category = '';
    filters.brand = '';
    filters.sort = 'featured';
    loadCatalog();
}

function closeDepartments(restoreFocus = false) {
    if (!departmentsMenu.value?.open) return;
    departmentsMenu.value.open = false;
    if (restoreFocus) departmentsMenu.value.querySelector('summary').focus();
}

function leaveDepartments(event) {
    if (!event.currentTarget.contains(event.relatedTarget)) closeDepartments();
}

function selectVariant(event) {
    if (event.target.value) window.location.assign(base + '/products/' + event.target.value);
}

function updateCart(result) {
    cart.value = result;
    identity.value = result.identity;
    coupon.value = result.coupon_code ?? '';
    if (!checkout.email && identity.value) {
        checkout.email = identity.value.email;
        checkout.billing.name = identity.value.name;
    }
}

function setQuantity(item, raw, op = 'set') {
    operation(async () => {
        if (quantityMilli(raw) === 0 && op === 'add') throw new Error('Enter a positive quantity.');
        updateCart(await api('cart/line', { item_id: item, quantity: raw, operation: op }));
        quote.value = null;
        if (op === 'add') info.value = 'Added to cart.';
    });
}

function applyCoupon() {
    operation(async () => {
        updateCart(await api('cart/coupon', { code: coupon.value }));
        quote.value = null;
        info.value = coupon.value ? 'Coupon saved. Review the order total to validate it.' : 'Coupon removed.';
    });
}

function checkoutDetails() {
    return {
        ...checkout, billing: { ...checkout.billing },
        delivery: separateDelivery.value && method.value?.kind !== 'pickup' ? { ...checkout.delivery } : null,
    };
}

function review() {
    operation(async () => {
        quote.value = await api('quote', checkoutDetails());
        await focusHeading('review-order');
    });
}

async function focusHeading(id) {
    await new Promise(resolve => requestAnimationFrame(resolve));
    document.getElementById(id)?.focus();
}

function savedIntentKey(key) {
    try {
        if (key === undefined) return sessionStorage.getItem(recoveryStorageKey);
        if (key === null) sessionStorage.removeItem(recoveryStorageKey);
        else sessionStorage.setItem(recoveryStorageKey, key);
    } catch {
        // Checkout can still retry in the current page when browser storage is unavailable.
    }
}

async function showConfirmation(result) {
    order.value = result.order;
    trackingToken.value = result.tracking_token;
    intent.value = null;
    quote.value = null;
    if (cart.value) cart.value.lines = [];
    savedIntentKey(null);
    await focusHeading('order-details');
}

function place() {
    operation(async () => {
        intent.value ??= checkoutIntent(checkoutDetails(), quote.value, newRequestKey());
        savedIntentKey(intent.value.request_key);
        try {
            await showConfirmation(await api('orders', intent.value));
        } catch (problem) {
            if (!retainCheckoutIntent(problem.status)) {
                intent.value = null;
                quote.value = null;
                savedIntentKey(null);
            }
            throw problem;
        }
    });
}

async function loadCart() {
    const key = savedIntentKey();
    if (key) {
        try {
            await showConfirmation(await api('orders/recover', { request_key: key }));
            return;
        } catch (problem) {
            if (problem.status !== 404) throw problem;
            savedIntentKey(null);
        }
    }
    updateCart(await api('cart'));
    if (identity.value) {
        await loadAddresses();
        useAddress('billing', savedAddresses.value.find(row => row.default_billing)?.id);
        useAddress('delivery', savedAddresses.value.find(row => row.default_shipping)?.id);
    }
}

async function loadHistory(next = 1) {
    try {
        const result = await api('orders?page=' + next);
        history.value = result;
        identity.value = result.identity;
    } catch (problem) {
        if (problem.status !== 401) throw problem;
        identity.value = null;
    }
}

async function loadAccount() {
    await loadHistory();
    if (identity.value) await loadAddresses();
}

async function loadAddresses() {
    savedAddresses.value = (await api('addresses')).addresses;
}

function useAddress(kind, id) {
    const saved = savedAddresses.value.find(entry => entry.id === Number(id));
    if (saved) {
        checkout[kind] = { ...blankAddress(), ...saved.address };
        if (kind === 'delivery') separateDelivery.value = true;
    }
}

function editAddress(entry) {
    activeAddress.value = entry ? { ...entry, address: { ...blankAddress(), ...entry.address } } : blankSavedAddress();
}

function saveAddress() {
    operation(async () => {
        const { id, ...data } = activeAddress.value;
        savedAddresses.value = (await api('addresses' + (id ? '/' + id : ''), data)).addresses;
        activeAddress.value = null;
        info.value = 'Address saved.';
    });
}

function deleteAddress(id) {
    operation(async () => {
        savedAddresses.value = (await api('addresses/' + id, undefined, 'DELETE')).addresses;
        activeAddress.value = null;
        info.value = 'Address deleted.';
    });
}

function recoverPassword() {
    operation(async () => {
        const result = passwordMode.value === 'reset'
            ? await api('password/reset', { token: resetToken.value, ...newPassword })
            : await api('password/forgot', { email: account.email });
        if (passwordMode.value === 'reset') {
            csrf = result.csrf;
            resetToken.value = '';
            newPassword.password = '';
            newPassword.password_confirmation = '';
            identity.value = null;
        }
        passwordMode.value = '';
        info.value = result.message;
    });
}

function login() {
    operation(async () => {
        const result = await api(register.value ? 'register' : 'login', { ...account });
        csrf = result.csrf;
        account.password = '';
        identity.value = result.identity;
        await loadAccount();
    });
}

function logout() {
    operation(async () => {
        csrf = (await api('logout', {})).csrf;
        identity.value = null;
        history.value = { orders: [], page: 1, pages: 1 };
        order.value = null;
        trackingToken.value = null;
        savedAddresses.value = [];
        activeAddress.value = null;
    });
}

function openOrder(number) {
    operation(async () => {
        order.value = await api('orders/' + encodeURIComponent(number));
        await focusHeading('order-details');
    });
}

function track() {
    operation(async () => {
        order.value = await api('track', { number: tracking.number.trim().toUpperCase(), token: tracking.token.trim().toLowerCase() });
        tracking.token = '';
        await focusHeading('order-details');
    });
}

function requestReturn() {
    operation(async () => {
        returnKey ??= newRequestKey();
        try {
            order.value = await api('orders/' + encodeURIComponent(order.value.number) + '/return', { ...returnDetails, request_key: returnKey });
        } catch (problem) {
            if (!retainCheckoutIntent(problem.status)) returnKey = null;
            throw problem;
        }
        returnKey = null;
        returnDetails.reason = '';
        returnDetails.quantities = {};
        info.value = 'Return request submitted.';
    });
}

function submitPayment() {
    operation(async () => {
        paymentKey ??= newRequestKey();
        const data = new FormData();
        data.set('request_key', paymentKey);
        data.set('reference', paymentSubmission.reference);
        data.set('amount', paymentSubmission.amount);
        if (paymentSubmission.attachment) data.set('attachment', paymentSubmission.attachment);
        try {
            order.value = await api('orders/' + encodeURIComponent(order.value.number) + '/payment', data);
        } catch (problem) {
            if (!retainCheckoutIntent(problem.status)) paymentKey = null;
            throw problem;
        }
        paymentKey = null;
        Object.assign(paymentSubmission, { reference: '', amount: '', attachment: null });
        info.value = 'Payment submitted for review.';
    });
}

watch(() => order.value?.number, () => {
    returnDetails.reason = '';
    returnDetails.quantities = {};
    Object.assign(paymentSubmission, { reference: '', amount: '', attachment: null });
    paymentKey = returnKey = null;
});

onMounted(() => {
    if (page === 'shop.home') {
        loadCatalog(filters.page, window.location.hash === '#catalog');
    }
    if (page === 'shop.cart.page') operation(loadCart);
    if (page === 'shop.account.page') {
        const token = new URLSearchParams(window.location.hash.slice(1)).get('reset');
        if (token) {
            window.history.replaceState(null, '', window.location.pathname + window.location.search);
            resetToken.value = token;
            passwordMode.value = 'reset';
        } else {
            operation(loadAccount);
        }
    }
    if (page === 'shop.product') operation(async () => {
        const detail = await api('products/' + initial.product.slug);
        variants.value = detail.variants;
        related.value = detail.related;
    });
});
</script>

<template>
    <div class="shop" :style="{ '--store-primary': theme.primary, '--store-secondary': theme.secondary }">
        <a href="#main" class="skip">Skip to content</a>
        <header class="store-header">
            <div v-if="theme.announcement" class="announcement"><div class="wrap">{{ theme.announcement }}</div></div>
            <div class="wrap top-inner" :class="{ 'top-inner-private': !store }">
                <a class="store-logo" :href="base">
                    <img v-if="theme.logo" :src="theme.logo" width="42" height="42" alt="">
                    <span v-else class="store-mark" aria-hidden="true"><i class="bi bi-bag-check"></i></span>
                    <span>{{ store?.name ?? 'Storefront' }}</span>
                </a>
                <form v-if="store" class="store-search" :action="base" method="get" role="search" aria-label="Product search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" name="search" :value="filters.search" maxlength="100" placeholder="Search for products" aria-label="Search products" required>
                    <button type="submit">Search</button>
                </form>
                <nav class="store-actions" aria-label="Account and orders">
                    <a :href="base + '/account'" aria-label="Account" :aria-current="page === 'shop.account.page' ? 'page' : null">
                        <i class="bi bi-person" aria-hidden="true"></i><span class="action-label">Account</span>
                    </a>
                    <a :href="base + '/cart'" class="cart-link" :aria-label="cartCount ? 'Cart, ' + cartCount + ' products' : 'Cart'" :aria-current="page === 'shop.cart.page' ? 'page' : null">
                        <i class="bi bi-bag" aria-hidden="true"></i><span class="action-label">Cart</span>
                        <span class="cart-count" aria-hidden="true">{{ cartCount }}</span>
                    </a>
                </nav>
            </div>
            <div class="department-bar">
                <nav class="wrap department-nav" aria-label="Shop navigation">
                    <details v-if="departments.length" ref="departmentsMenu" class="department-menu"
                        @keydown.esc.stop.prevent="closeDepartments(true)" @focusout="leaveDepartments">
                        <summary class="department-all">
                            <i class="bi bi-grid" aria-hidden="true"></i> Categories <i class="bi bi-chevron-down" aria-hidden="true"></i>
                        </summary>
                        <ul class="department-dropdown">
                            <li><a :href="base + '#catalog'" @click="closeDepartments()">All products</a></li>
                            <li v-for="category in departments" :key="category.slug">
                                <a :href="catalogHref(category.slug)" :aria-current="filters.category === category.slug ? 'page' : null" @click="closeDepartments()">{{ category.name }}</a>
                            </li>
                        </ul>
                    </details>
                    <div class="department-links">
                        <a :href="base + '#catalog'" :class="{ 'department-all': !departments.length }">All products</a>
                        <a v-for="category in navigation" :key="category.slug" :href="catalogHref(category.slug)"
                            :aria-current="filters.category === category.slug ? 'page' : null">{{ category.name }}</a>
                    </div>
                    <a class="track-link" :href="base + '/track'" aria-label="Track order" :aria-current="page === 'shop.track.page' ? 'page' : null">
                        <i class="bi bi-box-seam" aria-hidden="true"></i> <span>Track order</span>
                    </a>
                </nav>
            </div>
        </header>

        <main id="main" class="wrap" :class="{ 'store-home': page === 'shop.home' }" tabindex="-1">
            <p v-if="error && page !== 'shop.product'" class="notice error" role="alert">{{ error }}</p>
            <p v-if="info && page !== 'shop.product'" class="notice" role="status">{{ info }}</p>

            <template v-if="page === 'shop.home'">
                <template v-if="showHomeSections">
                    <div class="market-hero">
                        <section class="hero" aria-labelledby="store-title">
                            <div class="hero-copy">
                                <h1 id="store-title">{{ store.name }}</h1>
                                <p v-if="theme.description">{{ theme.description }}</p>
                                <a class="button hero-button" href="#catalog">Shop all products</a>
                            </div>
                            <div class="hero-media">
                                <img v-if="theme.banner" :src="theme.banner" alt="" fetchpriority="high">
                                <div v-else class="hero-default" aria-hidden="true"></div>
                            </div>
                        </section>
                        <aside class="spotlight" aria-labelledby="spotlight-title">
                            <template v-if="featuredProduct">
                                <h2 id="spotlight-title"><i class="bi bi-stars" aria-hidden="true"></i> Featured pick</h2>
                                <a class="spotlight-product" :href="base + '/products/' + featuredProduct.slug">
                                    <span class="spotlight-media">
                                        <img v-if="featuredProduct.images[0]" :src="featuredProduct.images[0]" alt="" width="240" height="160">
                                        <i v-else class="bi bi-bag" aria-hidden="true"></i>
                                    </span>
                                    <span class="spotlight-name">{{ featuredProduct.title }}</span>
                                    <span class="tile-price"><strong>{{ money(featuredProduct.price_minor) }}</strong>
                                        <s v-if="featuredProduct.compare_minor" class="muted">{{ money(featuredProduct.compare_minor) }}</s>
                                    </span>
                                </a>
                            </template>
                            <template v-else>
                                <h2 id="spotlight-title">Explore the store</h2>
                                <nav class="spotlight-links" :aria-label="categoryShowcase.length ? 'Shop by category' : 'Shopping shortcuts'">
                                    <template v-if="categoryShowcase.length">
                                        <a v-for="category in categoryShowcase.slice(0, 3)" :key="category.slug" :href="catalogHref(category.slug)">
                                            <i class="bi bi-tag" aria-hidden="true"></i> {{ category.name }}
                                        </a>
                                    </template>
                                    <template v-else>
                                        <a :href="base + '/track'"><i class="bi bi-box-seam" aria-hidden="true"></i> Track an order</a>
                                        <a :href="base + '/account'"><i class="bi bi-person" aria-hidden="true"></i> My account</a>
                                        <a :href="base + '/cart'"><i class="bi bi-bag" aria-hidden="true"></i> Shopping cart</a>
                                    </template>
                                </nav>
                            </template>
                        </aside>
                    </div>
                    <section v-if="categoryShowcase.length" class="section category-showcase" aria-labelledby="category-title">
                        <h2 id="category-title">Shop by category</h2>
                        <ul class="category-list">
                            <li v-for="category in categoryShowcase" :key="category.slug">
                                <a class="category" :href="catalogHref(category.slug)">
                                    <span class="category-media">
                                        <img v-if="category.image" :src="category.image" alt="" loading="lazy" width="96" height="96">
                                        <i v-else class="bi bi-grid" aria-hidden="true"></i>
                                    </span>
                                    <span>{{ category.name }}</span>
                                </a>
                            </li>
                        </ul>
                    </section>
                    <img v-if="theme.promotion" :src="theme.promotion" class="promotion" alt="" loading="lazy">
                </template>
                <nav v-if="!showHomeSections" class="breadcrumb" aria-label="Breadcrumb">
                    <a :href="base">Store home</a><i class="bi bi-chevron-right" aria-hidden="true"></i>
                    <span aria-current="page">{{ catalogTitle }}</span>
                </nav>
                <section id="catalog" class="section" :class="{ 'home-catalog': showHomeSections }" aria-labelledby="catalog-title">
                    <div class="catalog-heading">
                        <div>
                            <component :is="showHomeSections ? 'h2' : 'h1'" id="catalog-title" tabindex="-1">{{ catalogTitle }}</component>
                            <p v-if="filters.search" class="catalog-search muted">Results for “{{ filters.search }}” <a :href="base + '#catalog'">Clear search</a></p>
                        </div>
                        <label class="catalog-sort">Sort by
                            <select v-model="filters.sort" :disabled="catalogBusy" @change="loadCatalog()">
                                <option v-for="(label, value) in sortOptions" :key="value" :value="value">{{ label }}</option>
                            </select>
                        </label>
                    </div>
                    <div class="catalog-layout" :class="{ 'catalog-with-filters': catalog.categories.length || catalog.brands.length }">
                        <aside v-if="catalog.categories.length || catalog.brands.length" class="filters" aria-labelledby="filters-title">
                            <component :is="showHomeSections ? 'h3' : 'h2'" id="filters-title"><i class="bi bi-sliders" aria-hidden="true"></i> Filters</component>
                            <label v-if="catalog.categories.length">Category
                                <select v-model="filters.category" :disabled="catalogBusy" @change="loadCatalog()">
                                    <option value="">All categories</option>
                                    <option v-for="category in catalog.categories" :key="category.slug" :value="category.slug">
                                        {{ categoryNames.has(category.parent_id) ? categoryNames.get(category.parent_id) + ' / ' : '' }}{{ category.name }}
                                    </option>
                                </select>
                            </label>
                            <label v-if="catalog.brands.length">Brand
                                <select v-model="filters.brand" :disabled="catalogBusy" @change="loadCatalog()">
                                    <option value="">All brands</option>
                                    <option v-for="brand in catalog.brands" :key="brand.slug" :value="brand.slug">{{ brand.name }}</option>
                                </select>
                            </label>
                            <button v-if="filters.category || filters.brand || filters.sort !== 'featured'" type="button" :disabled="catalogBusy" @click="clearFilters">Clear filters</button>
                        </aside>
                        <div class="catalog-results">
                            <p class="results-count muted" role="status">
                                {{ catalogBusy ? 'Loading products…' : catalogError ? '' : catalog.total === 1 ? '1 product' : catalog.total + ' products' }}
                            </p>
                            <div v-if="catalogBusy" class="product-grid" aria-hidden="true">
                                <div v-for="tile in 4" :key="tile" class="tile tile-skeleton"></div>
                            </div>
                            <div v-else-if="catalogError" class="catalog-message">
                                <p role="alert">{{ catalogError }}</p>
                                <button type="button" @click="loadCatalog(filters.page)">Try again</button>
                            </div>
                            <div v-else-if="!catalog.products.length" class="catalog-message">
                                <i class="bi bi-bag" aria-hidden="true"></i>
                                <p v-if="catalog.total">There are no products on this page.</p>
                                <p v-else>{{ filters.search || filters.category || filters.brand ? 'No products match your search or filters.' : 'No products are available yet.' }}</p>
                                <button v-if="catalog.total" type="button" @click="loadCatalog(1, true)">Go to first page</button>
                                <a v-else-if="filters.search || filters.category || filters.brand" :href="base + '#catalog'">Browse all products</a>
                            </div>
                            <div v-else class="product-grid">
                                <ProductTile v-for="product in catalog.products" :key="product.slug" :product="product" :base="base" :money="money" />
                            </div>
                            <nav v-if="catalog.pages > 1 && catalog.products.length && !catalogError" class="pagination" aria-label="Catalog pages">
                                <button type="button" :disabled="catalogBusy || catalog.page <= 1" @click="loadCatalog(catalog.page - 1, true)">Previous</button>
                                <span>Page {{ catalog.page }} of {{ catalog.pages }}</span>
                                <button type="button" :disabled="catalogBusy || catalog.page >= catalog.pages" @click="loadCatalog(catalog.page + 1, true)">Next</button>
                            </nav>
                        </div>
                    </div>
                </section>
            </template>

            <template v-else-if="page === 'shop.product'">
                <nav class="breadcrumb" aria-label="Breadcrumb">
                    <a :href="base + '#catalog'">All products</a>
                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    <span aria-current="page">{{ initial.product.title }}</span>
                </nav>
                <section class="detail">
                    <div class="gallery">
                        <div class="gallery-media">
                            <img v-if="photo" :src="photo" :alt="initial.product.title" width="700" height="560">
                            <i v-else class="bi bi-bag" aria-hidden="true"></i>
                        </div>
                        <div v-if="initial.product.images.length > 1" class="thumbnails">
                            <button v-for="(image, index) in initial.product.images" :key="image" :aria-label="'View image ' + (index + 1)" :aria-pressed="photo === image" @click="photo = image">
                                <img :src="image" alt="" loading="lazy" width="62" height="62">
                            </button>
                        </div>
                    </div>
                    <div class="product-info">
                        <p v-if="initial.product.category || initial.product.brand" class="product-meta">{{ [initial.product.category, initial.product.brand].filter(Boolean).join(' / ') }}</p>
                        <h1>{{ initial.product.title }}</h1>
                        <p class="price"><strong>{{ money(initial.product.price_minor) }}</strong>
                            <s v-if="initial.product.compare_minor" class="muted">{{ money(initial.product.compare_minor) }}</s>
                        </p>
                        <p class="product-unit muted">{{ initial.product.sku }} · per {{ initial.product.unit }}<span v-if="initial.product.tax_bps"> · GST {{ initial.product.tax_inclusive ? 'included' : 'calculated at checkout' }}</span></p>
                        <p><span class="stock" :class="{ 'stock-unavailable': !initial.product.available }">{{ initial.product.available ? 'In stock' : 'Out of stock' }}</span></p>
                        <p v-if="initial.product.summary" class="product-summary">{{ initial.product.summary }}</p>
                        <label v-if="variants.length > 1">Variant
                            <select :value="initial.product.slug" @change="selectVariant">
                                <option v-for="variant in variants" :value="variant.slug" :key="variant.slug">{{ variant.variant ?? variant.title }}{{ variant.available ? '' : ' (out of stock)' }}</option>
                            </select>
                        </label>
                        <form v-if="initial.product.available" class="buy-form" @submit.prevent="setQuantity(initial.product.item_id, quantity, 'add')">
                            <label>Quantity <input v-model="quantity" required inputmode="decimal" maxlength="9"></label>
                            <button class="button" :disabled="busy"><i class="bi bi-bag-plus" aria-hidden="true"></i> Add to cart</button>
                        </form>
                        <p v-if="error" class="notice error product-notice" role="alert">{{ error }}</p>
                        <p v-if="info" class="notice product-notice" role="status">{{ info }} <a :href="base + '/cart'">View cart</a></p>
                    </div>
                </section>
                <section v-if="initial.product.description" class="section panel product-description">
                    <h2>Product details</h2>
                    <p class="long-copy">{{ initial.product.description }}</p>
                </section>
                <section v-if="related.length" class="section"><h2>Related products</h2>
                    <div class="product-grid"><ProductTile v-for="product in related" :key="product.slug" :product="product" :base="base" :money="money" /></div>
                </section>
            </template>

            <template v-else-if="page === 'shop.cart.page' && !order">
                <div class="cart-heading">
                    <h1>Shopping cart</h1>
                    <a class="cart-continue" :href="base + '#catalog'"><i class="bi bi-grid" aria-hidden="true"></i> Continue shopping</a>
                </div>
                <p v-if="!cart && !error" role="status">Loading your cart…</p>
                <button v-if="!cart && error" :disabled="busy" @click="operation(loadCart)">Retry loading your cart</button>
                <div v-else-if="cart && !cart.lines.length" class="catalog-message">
                    <i class="bi bi-bag" aria-hidden="true"></i>
                    <p>Your cart is empty.</p>
                    <a class="button" :href="base + '#catalog'">Browse products</a>
                </div>
                <div v-else-if="cart" class="cart-layout">
                    <section class="panel cart-panel">
                        <h2><i class="bi bi-bag" aria-hidden="true"></i> Cart items <span class="cart-items-count">{{ cart.lines.length }}</span></h2>
                        <article v-for="line in cart.lines" :key="line.item_id" class="cart-line">
                            <div class="cart-line-media">
                                <img v-if="line.product?.images?.[0]" :src="line.product.images[0]" alt="" loading="lazy" width="76" height="76">
                                <i v-else class="bi bi-bag" aria-hidden="true"></i>
                            </div>
                            <div class="cart-line-info">
                                <a v-if="line.product" :href="base + '/products/' + line.product.slug">{{ line.product.title }}</a>
                                <strong v-else>Unavailable product</strong>
                                <p v-if="!line.can_order" class="muted">Reduce the quantity or remove this item.</p>
                                <strong class="cart-line-price">{{ money(line.gross_minor) }}</strong>
                                <form class="inline" @submit.prevent="setQuantity(line.item_id, line.quantity)">
                                    <label>Quantity <input v-model="line.quantity" required maxlength="9" inputmode="decimal" :disabled="Boolean(intent)"></label>
                                    <button :disabled="busy || Boolean(intent)">Update</button>
                                    <button type="button" :disabled="busy || Boolean(intent)" @click="setQuantity(line.item_id, '0')">Remove</button>
                                </form>
                            </div>
                        </article>
                        <form class="inline" @submit.prevent="applyCoupon">
                            <label>Coupon code <input v-model="coupon" maxlength="40" :disabled="Boolean(intent)"></label>
                            <button :disabled="busy || Boolean(intent)">Apply coupon</button>
                        </form>
                        <p class="total"><span>Catalog subtotal</span><strong>{{ money(estimatedSubtotal) }}</strong></p>
                    </section>
                    <section class="panel cart-panel checkout-panel">
                        <h2><i class="bi bi-receipt" aria-hidden="true"></i> Checkout</h2>
                        <p v-if="!identity"><a :href="base + '/account'">Sign in</a> or continue as a guest.</p>
                        <form @submit.prevent="review">
                            <fieldset :disabled="Boolean(intent)" class="checkout-fields">
                                <label>Email <input v-model="checkout.email" type="email" autocomplete="email" maxlength="255" required></label>
                                <label>Fulfillment method <select v-model="checkout.shipping_id" required>
                                    <option value="">Choose a method</option>
                                    <option v-for="option in cart.shipping" :key="option.id" :value="String(option.id)">{{ option.name }}</option>
                                </select></label>
                                <label v-if="payments.length">Payment method <select v-model="checkout.payment_method" required>
                                    <option v-for="[key, label] in payments" :key="key" :value="key">{{ label }}</option>
                                </select></label>
                                <label v-if="savedAddresses.length">Saved billing address
                                    <select @change="useAddress('billing', $event.target.value)">
                                        <option value="">Choose a saved address</option>
                                        <option v-for="entry in savedAddresses" :key="entry.id" :value="entry.id">{{ entry.label }}</option>
                                    </select>
                                </label>
                                <AddressFields :address="checkout.billing" :states="states" section="billing" />
                                <label v-if="method && method.kind !== 'pickup'" class="check"><input v-model="separateDelivery" type="checkbox"> Use a different delivery address</label>
                                <label v-if="separateDelivery && method?.kind !== 'pickup' && savedAddresses.length">Saved delivery address
                                    <select @change="useAddress('delivery', $event.target.value)">
                                        <option value="">Choose a saved address</option>
                                        <option v-for="entry in savedAddresses" :key="entry.id" :value="entry.id">{{ entry.label }}</option>
                                    </select>
                                </label>
                                <AddressFields v-if="separateDelivery && method?.kind !== 'pickup'" :address="checkout.delivery" :states="states" section="shipping" />
                                <button class="button" :disabled="busy || !payments.length">Review order</button>
                            </fieldset>
                        </form>
                        <section v-if="quote" class="quote">
                            <h3 id="review-order" tabindex="-1">Review order</h3>
                            <dl>
                                <div><dt>Products before discounts</dt><dd>{{ money(quote.lines.filter(line => !line.is_shipping).reduce((total, line) => total + line.gross_minor, 0)) }}</dd></div>
                                <div><dt>Discount</dt><dd>{{ money(quote.totals.discount_minor) }}</dd></div>
                                <div><dt>{{ quote.shipping_name }} (incl. applicable tax)</dt><dd>{{ money(quote.shipping_minor) }}</dd></div>
                                <div><dt>Total GST (included in total)</dt><dd>{{ money(quote.totals.cgst_minor + quote.totals.sgst_minor + quote.totals.utgst_minor + quote.totals.igst_minor) }}</dd></div>
                                <div class="total"><dt>Order total</dt><dd><strong>{{ money(quote.totals.total_minor) }}</strong></dd></div>
                            </dl>
                            <p v-if="intent && error" role="status">Retry this checkout to recover the result without creating another order.</p>
                            <button class="button" :disabled="busy" @click="place">{{ intent && error ? 'Retry checkout' : 'Place order' }}</button>
                        </section>
                    </section>
                </div>
            </template>

            <template v-else-if="page === 'shop.account.page'">
                <h1>Account</h1>
                <section v-if="passwordMode" class="panel narrow">
                    <h2>{{ passwordMode === 'reset' ? 'Set a new password' : 'Reset your password' }}</h2>
                    <form class="form-stack" @submit.prevent="recoverPassword">
                        <label v-if="passwordMode === 'forgot'">Email <input v-model="account.email" type="email" maxlength="255" required autocomplete="email"></label>
                        <template v-else>
                            <label>New password <input v-model="newPassword.password" type="password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
                            <label>Confirm password <input v-model="newPassword.password_confirmation" type="password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
                        </template>
                        <button class="button" :disabled="busy">{{ passwordMode === 'reset' ? 'Update password' : 'Send reset link' }}</button>
                        <button type="button" :disabled="busy" @click="passwordMode = ''; resetToken = ''">Back to sign in</button>
                    </form>
                </section>
                <section v-else-if="identity" class="panel">
                    <div class="account-header"><div><h2>{{ identity.name }}</h2><p class="muted">{{ identity.email }}</p></div>
                        <button :disabled="busy" @click="logout">Sign out</button></div>
                    <p v-if="initial.support"><a :href="base + '/support'">My Support</a></p>
                    <h2>Order history</h2>
                    <p v-if="!history.orders.length">You have no account orders yet.</p>
                    <ul v-else class="orders"><li v-for="item in history.orders" :key="item.number">
                        <button :disabled="busy" @click="openOrder(item.number)">{{ item.number }}</button>
                        <span>{{ titleCase(item.status) }} · {{ money(item.total_minor) }}</span>
                    </li></ul>
                    <nav v-if="history.pages > 1" class="pagination" aria-label="Order history pages">
                        <button :disabled="busy || history.page <= 1" @click="operation(() => loadHistory(history.page - 1))">Previous</button>
                        <span>Page {{ history.page }} of {{ history.pages }}</span>
                        <button :disabled="busy || history.page >= history.pages" @click="operation(() => loadHistory(history.page + 1))">Next</button>
                    </nav>
                </section>
                <section v-else class="panel narrow">
                    <h2>{{ register ? 'Create account' : 'Sign in' }}</h2>
                    <form class="form-stack" @submit.prevent="login">
                        <label v-if="register">Name <input v-model="account.name" maxlength="160" required autocomplete="name"></label>
                        <label>Email <input v-model="account.email" type="email" maxlength="255" required autocomplete="username"></label>
                        <label>Password <input v-model="account.password" type="password" :minlength="register ? 12 : 1" maxlength="72" required :autocomplete="register ? 'new-password' : 'current-password'"></label>
                        <button class="button" :disabled="busy">{{ register ? 'Create account' : 'Sign in' }}</button>
                        <button v-if="store" type="button" :disabled="busy" @click="register = !register">{{ register ? 'Back to sign in' : 'Create an account' }}</button>
                        <button v-if="!register" type="button" :disabled="busy" @click="passwordMode = 'forgot'">Forgot password</button>
                    </form>
                </section>
                <section v-if="identity && !passwordMode" class="panel order-detail">
                    <h2>Saved addresses</h2>
                    <ul class="orders">
                        <li v-for="entry in savedAddresses" :key="entry.id">
                            <span>{{ entry.label }} · {{ entry.address.name }} · {{ entry.address.city }}
                                <span v-if="entry.default_billing"> · Billing default</span><span v-if="entry.default_shipping"> · Delivery default</span>
                            </span>
                            <button :disabled="busy" @click="editAddress(entry)">Edit {{ entry.label }}</button>
                        </li>
                    </ul>
                    <button v-if="!activeAddress" :disabled="busy" @click="editAddress()">Add address</button>
                    <form v-else class="form-stack" @submit.prevent="saveAddress">
                        <label>Address label <input v-model="activeAddress.label" maxlength="80" required></label>
                        <AddressFields :address="activeAddress.address" :states="states" section="shipping" />
                        <label class="check"><input v-model="activeAddress.default_billing" type="checkbox"> Default billing address</label>
                        <label class="check"><input v-model="activeAddress.default_shipping" type="checkbox"> Default delivery address</label>
                        <div class="inline">
                            <button class="button" :disabled="busy">Save address</button>
                            <button v-if="activeAddress.id" type="button" :disabled="busy" @click="deleteAddress(activeAddress.id)">Delete saved address</button>
                            <button type="button" :disabled="busy" @click="activeAddress = null">Cancel</button>
                        </div>
                    </form>
                </section>
            </template>

            <template v-else-if="page === 'shop.track.page'">
                <h1>Track your guest order</h1>
                <form class="panel narrow form-stack" @submit.prevent="track">
                    <label>Order reference <input v-model="tracking.number" required maxlength="24" autocomplete="off"></label>
                    <label>Tracking code <input v-model="tracking.token" required maxlength="64" spellcheck="false" autocomplete="off"></label>
                    <button class="button" :disabled="busy">Find order</button>
                </form>
            </template>

            <article v-else-if="policy" class="panel policy"><h1>{{ policyLabels[policy] }}</h1><div class="long-copy">{{ theme[policy] }}</div></article>

            <section v-if="order" class="panel order-detail">
                <h2 id="order-details" tabindex="-1">Order {{ order.number }}</h2>
                <p>{{ titleCase(order.status) }} · Payment {{ order.payment_status }} · Fulfillment {{ order.fulfillment_status }}</p>
                <p v-if="order.carrier || order.tracking_reference">{{ order.carrier }} {{ order.tracking_reference }}</p>
                <p v-if="trackingToken">Save this tracking code to look up your order later.<br><code>{{ trackingToken }}</code></p>
                <ul class="order-lines"><li v-for="line in order.lines" :key="line.item_id">
                    <span>{{ line.name }} × {{ line.quantity_milli / 1000 }}</span><strong>{{ money(line.total_minor) }}</strong>
                </li></ul>
                <p class="total"><span>Total</span><strong>{{ money(order.total_minor) }}</strong></p>
                <p v-if="order.invoice"><a :href="order.invoice">Download invoice PDF</a></p>
                <div v-if="order.can_submit_payment">
                    <h3>Submit a payment</h3>
                    <dl class="quote">
                        <div v-for="(value, key) in order.payment_instructions" :key="key"><dt>{{ instructionLabels[key] }}</dt><dd>{{ value }}</dd></div>
                    </dl>
                    <form class="form-stack" @submit.prevent="submitPayment">
                        <label>Amount paid (INR) <input v-model="paymentSubmission.amount" inputmode="decimal" required></label>
                        <label>Payment reference <input v-model="paymentSubmission.reference" maxlength="120" required></label>
                        <label>Payment evidence (optional, PDF, JPEG or PNG up to 4 MB)
                            <input type="file" accept="application/pdf,image/jpeg,image/png" @change="paymentSubmission.attachment = $event.target.files[0] ?? null">
                        </label>
                        <button class="button" :disabled="busy">Submit for review</button>
                    </form>
                </div>
                <ul v-if="order.payments?.length" class="orders" aria-label="Payment submissions">
                    <li v-for="entry in order.payments" :key="entry.id">{{ entry.reference }} · {{ titleCase(entry.status) }}
                        <span>{{ money(entry.confirmed_minor ?? entry.submitted_minor) }}</span></li>
                </ul>
                <ul v-if="order.refunds?.length" class="orders" aria-label="Refund history">
                    <li v-for="(entry, index) in order.refunds" :key="index">{{ entry.refund_date }} · {{ titleCase(entry.method) }} refund
                        <span>{{ money(entry.amount_minor) }}</span></li>
                </ul>
                <ul v-if="order.returns?.length" class="orders" aria-label="Return history">
                    <li v-for="entry in order.returns" :key="entry.id">Return #{{ entry.id }} · {{ titleCase(entry.status) }}</li>
                </ul>
                <p v-else-if="order.return_status"><strong>Return request</strong> · {{ titleCase(order.return_status) }}</p>
                <details v-if="order.can_request_return">
                    <summary>Request a return</summary>
                    <form class="form-stack" @submit.prevent="requestReturn">
                        <label v-for="line in order.lines.filter(item => order.returnable?.[item.item_id] > 0)" :key="line.item_id">
                            {{ line.name }} (up to {{ order.returnable[line.item_id] / 1000 }})
                            <input v-model="returnDetails.quantities[line.item_id]" inputmode="decimal" maxlength="9">
                        </label>
                        <label>Reason <input required maxlength="500" v-model="returnDetails.reason"></label>
                        <button class="button" :disabled="busy">Submit return request</button>
                    </form>
                </details>
                <ol v-if="order.events.length" class="timeline">
                    <li v-for="event in order.events" :key="event.kind + event.created_at">{{ titleCase(event.kind) }}</li>
                </ol>
            </section>
        </main>

        <footer v-if="store" class="footer">
            <div class="wrap footer-inner">
                <section>
                    <h2><a class="store-logo" :href="base">
                        <img v-if="theme.logo" :src="theme.logo" width="42" height="42" alt="">
                        <span v-else class="store-mark" aria-hidden="true"><i class="bi bi-bag-check"></i></span>
                        <span>{{ store.name }}</span>
                    </a></h2>
                    <p v-if="theme.footer">{{ theme.footer }}</p>
                    <address v-if="theme.address || theme.email || theme.phone">
                        <span v-if="theme.address">{{ theme.address }}</span>
                        <a v-if="theme.email" :href="'mailto:' + theme.email">{{ theme.email }}</a>
                        <span v-if="theme.phone">{{ theme.phone }}</span>
                    </address>
                </section>
                <section>
                    <h2>Shopping</h2>
                    <nav aria-label="Shopping links">
                        <a :href="base + '#catalog'">All products</a>
                        <a :href="base + '/cart'">Shopping cart</a>
                        <a :href="base + '/account'">My account</a>
                        <a :href="base + '/track'">Track order</a>
                    </nav>
                </section>
                <section v-if="Object.keys(policyLabels).some(key => theme[key]) || theme.instagram || theme.facebook">
                    <h2>Store information</h2>
                    <nav aria-label="Store information">
                        <template v-for="(label, key) in policyLabels" :key="key"><a v-if="theme[key]" :href="base + '/policies/' + key">{{ label }}</a></template>
                        <a v-if="theme.instagram" :href="theme.instagram">Instagram</a>
                        <a v-if="theme.facebook" :href="theme.facebook">Facebook</a>
                    </nav>
                </section>
            </div>
        </footer>
    </div>
</template>
