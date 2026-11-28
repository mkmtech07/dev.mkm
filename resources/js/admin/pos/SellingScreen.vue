<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { addItem, decimal, newRequestKey, parseDecimal, paymentPreview } from './cart.js';

const props = defineProps({ config: { type: Object, required: true } });
const { config } = props;
const storageKey = `mkm-pos:${config.businessId}:${config.shiftId}`;
const initialPayment = () => ({ method: 'cash', amount: '', reference: '', confirmed: false });
const saved = load();
const lines = ref(saved.lines ?? []);
const customer = ref(saved.customer ?? null);
const place = ref(saved.place ?? '');
const hold = ref(saved.hold ?? null);
const holdLabel = ref(saved.holdLabel ?? '');
const holdKey = ref(saved.holdKey ?? null);
const payments = ref(saved.payments ?? [initialPayment()]);
const tender = ref(saved.tender ?? '');
const pending = ref(saved.pending ?? null);
const completed = ref(saved.completed ?? null);
const storageError = ref(false);

const search = ref('');
const category = ref('');
const barcode = ref('');
const listView = ref(false);
const products = ref([]);
const page = ref(1);
const more = ref(false);
const productLoading = ref(false);
const productError = ref('');
const scanError = ref('');
const status = ref('');
const error = ref('');
const quoteError = ref('');
const quote = ref(null);
const quoteLoading = ref(false);
const busy = ref(false);
const customerSearch = ref('');
const customers = ref([]);
const customerError = ref('');
const showCustomerForm = ref(false);
const newCustomer = ref({ name: '', mobile: '', type: 'individual' });
const approvalReason = ref('');
const barcodeField = ref(null);
const searchField = ref(null);
const showFullscreen = Boolean(document.fullscreenEnabled);
let productVersion = 0;
let quoteVersion = 0;
let customerVersion = 0;
let scans = Promise.resolve();
let lastAutomaticAllocation = '';

const disabled = computed(() => Boolean(busy.value || pending.value || completed.value));
const total = computed(() => quote.value?.totals.total_minor ?? 0);
const payment = computed(() => paymentPreview(payments.value, tender.value, total.value));
const needsApproval = computed(() => quote.value?.requires_approval && !quote.value?.approval?.approved_at);
const canCheckout = computed(() => quote.value && !quoteLoading.value && !needsApproval.value && payment.value.valid
    && payments.value.every((row) => row.method === 'cash' || row.confirmed) && !disabled.value);
const lineTotals = computed(() => new Map(quote.value?.lines.map((line) => [line.item_id, line]) ?? []));
const money = (minor) => `₹${decimal(Number(minor))}`;
const cart = computed(() => ({
    customer_id: customer.value?.id ?? null, place_of_supply: place.value || null,
    lines: lines.value.map(({ item_id, quantity, discount_type, discount }) => ({ item_id, quantity, discount_type, discount: discount || null })),
}));
const terminal = { branch_id: config.branchId, shift_id: config.shiftId };
const holdDetails = () => ({ hold_id: hold.value?.id ?? null, version: hold.value?.version ?? null });

function load() {
    try {
        return JSON.parse(sessionStorage.getItem(storageKey)) ?? {};
    } catch {
        return {};
    }
}

function persist() {
    try {
        sessionStorage.setItem(storageKey, JSON.stringify({
            lines: lines.value, customer: customer.value, place: place.value, hold: hold.value, holdLabel: holdLabel.value,
            holdKey: holdKey.value, payments: payments.value, tender: tender.value, pending: pending.value, completed: completed.value,
        }));
    } catch {
        storageError.value = true;
    }
}

async function request(name, { data = null, query = {}, record = null } = {}) {
    const url = new URL(config.urls[name].replace('POS_RECORD', record ?? ''), location.href);
    for (const [key, value] of Object.entries(data ? query : { shift_id: config.shiftId, ...query })) {
        if (value !== '' && value !== null) url.searchParams.set(key, value);
    }
    const response = await fetch(url, {
        method: data ? 'POST' : 'GET',
        headers: {
            Accept: 'application/json', ...(data ? { 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } : {}),
        },
        ...(data ? { body: JSON.stringify({ ...terminal, ...data }) } : {}),
    });
    const body = await response.json().catch(() => null);
    if (!response.ok || !body) {
        const message = Object.values(body?.errors ?? {}).flat()[0] ?? body?.message ?? 'The server did not return a usable response.';
        throw Object.assign(new Error(message), { code: response.ok ? 0 : response.status });
    }
    return body;
}

function debounce(fn, delay) {
    let timer;
    onUnmounted(() => clearTimeout(timer));
    return () => {
        clearTimeout(timer);
        timer = setTimeout(fn, delay);
    };
}

async function findProducts(append = false) {
    const version = ++productVersion;
    const nextPage = append ? page.value + 1 : 1;
    productLoading.value = true;
    productError.value = '';
    try {
        const result = await request('products', { query: { q: search.value.trim(), category: category.value, page: nextPage } });
        if (version !== productVersion) return;
        products.value = append ? [...products.value, ...result.items] : result.items;
        page.value = nextPage;
        more.value = result.more;
    } catch (problem) {
        if (version === productVersion) productError.value = problem.message;
    } finally {
        if (version === productVersion) productLoading.value = false;
    }
}

async function refreshQuote() {
    const version = ++quoteVersion;
    quote.value = null;
    quoteError.value = '';
    if (!lines.value.length || pending.value || completed.value) {
        quoteLoading.value = false;
        return;
    }
    quoteLoading.value = true;
    try {
        const result = await request('quote', { data: cart.value });
        if (version !== quoteVersion) return;
        quote.value = result;
        if (payments.value.length === 1 && (!payments.value[0].amount || payments.value[0].amount === lastAutomaticAllocation)) {
            const allocation = decimal(result.totals.total_minor);
            if (payments.value[0].amount !== allocation) payments.value[0].confirmed = false;
            payments.value[0].amount = allocation;
            lastAutomaticAllocation = allocation;
        }
    } catch (problem) {
        if (version === quoteVersion) quoteError.value = problem.message;
    } finally {
        if (version === quoteVersion) quoteLoading.value = false;
    }
}

async function findCustomers() {
    const version = ++customerVersion;
    const q = customerSearch.value.trim();
    customers.value = [];
    customerError.value = '';
    if (!q) return;
    try {
        const result = await request('customers', { query: { q } });
        if (version === customerVersion) {
            customers.value = result;
            if (!result.length) customerError.value = 'No matching active customers.';
        }
    } catch (problem) {
        if (version === customerVersion) customerError.value = problem.message;
    }
}

const scheduleProducts = debounce(findProducts, 200);
const scheduleQuote = debounce(refreshQuote, 180);
const scheduleCustomers = debounce(findCustomers, 220);
watch([search, category], () => {
    productVersion++;
    products.value = [];
    more.value = false;
    scheduleProducts();
});
watch(customerSearch, () => {
    customerVersion++;
    customers.value = [];
    scheduleCustomers();
});
watch(cart, () => {
    quoteVersion++;
    quote.value = null;
    quoteError.value = '';
    scheduleQuote();
}, { flush: 'sync' });
watch([lines, customer, place, hold, holdLabel, holdKey, payments, tender, pending, completed], persist, { deep: true, flush: 'post' });

function focusScanner() {
    nextTick(() => barcodeField.value?.focus());
}

function shortcut(event) {
    if (event.key === 'F2' || event.key === 'F3') {
        event.preventDefault();
        (event.key === 'F2' ? barcodeField.value : searchField.value)?.focus();
    }
}

function add(item, scanned = false) {
    if (disabled.value) return;
    const fraction = !scanned && !lines.value.some((row) => row.item_id === item.id) && item.available_milli > 0
        ? Math.min(item.available_milli, 1000) : 1000;
    scanError.value = addItem(lines.value, item, fraction);
    status.value = scanError.value ? '' : `Added ${item.name}.`;
}

function scan() {
    const code = barcode.value.trim();
    barcode.value = '';
    if (!code || disabled.value) return;
    scans = scans.then(async () => {
        try {
            add(await request('barcode', { query: { barcode: code } }), true);
        } catch (problem) {
            scanError.value = problem.message;
        }
    });
}

function quantity(row, direction) {
    const previous = parseDecimal(row.quantity, 3);
    if (previous === null) return;
    const available = lineTotals.value.get(row.item_id)?.item.available_milli ?? row.item?.available_milli ?? null;
    const next = direction > 0 && available !== null ? Math.min(previous + 1000, available) : previous + direction * 1000;
    if (next > 0 && (direction < 0 || next > previous)) row.quantity = decimal(next, 3);
}

function selectCustomer(value) {
    customer.value = value;
    customerSearch.value = '';
    customers.value = [];
    customerError.value = '';
}

async function saveCustomer() {
    busy.value = true;
    customerError.value = '';
    try {
        selectCustomer(await request('customers.store', { data: newCustomer.value }));
        showCustomerForm.value = false;
        newCustomer.value = { name: '', mobile: '', type: 'individual' };
    } catch (problem) {
        customerError.value = problem.message;
    } finally {
        busy.value = false;
    }
}

function balancePayment(index) {
    const allocatedElsewhere = payments.value.reduce((sum, entry, row) => row === index ? sum : sum + (parseDecimal(entry.amount, 2) ?? 0), 0);
    const allocation = decimal(Math.max(0, total.value - allocatedElsewhere));
    if (payments.value[index].amount !== allocation) payments.value[index].confirmed = false;
    payments.value[index].amount = allocation;
}

function reset() {
    lines.value = [];
    selectCustomer(null);
    place.value = '';
    hold.value = null;
    holdLabel.value = '';
    holdKey.value = null;
    payments.value = [initialPayment()];
    lastAutomaticAllocation = '';
    tender.value = '';
    approvalReason.value = '';
    pending.value = null;
    completed.value = null;
    scanError.value = '';
    quoteError.value = '';
    error.value = '';
    focusScanner();
}

function clearCart() {
    if (window.confirm('Clear the current cart?')) {
        reset();
        status.value = 'Cart cleared.';
    }
}

async function saveHold() {
    busy.value = true;
    error.value = '';
    holdKey.value ??= newRequestKey();
    try {
        const result = await request('holds.save', { data: {
            ...cart.value, ...holdDetails(), label: holdLabel.value || null, request_key: holdKey.value,
        } });
        reset();
        status.value = `Bill ${result.reference} is on hold.`;
    } catch (problem) {
        error.value = problem.message;
    } finally {
        busy.value = false;
        focusScanner();
    }
}

async function resume(id) {
    if (pending.value) {
        error.value = 'Resolve the pending checkout before resuming a held bill.';
        return;
    }
    if (lines.value.length && hold.value?.id !== id && !window.confirm('Replace the current cart with this held bill?')) return;
    busy.value = true;
    try {
        const result = await request('holds.resume', { record: id });
        reset();
        hold.value = result.hold;
        holdLabel.value = result.hold.label ?? '';
        customer.value = result.quote?.customer ?? (result.customer_id ? { id: result.customer_id, name: 'Previously selected customer' } : null);
        place.value = result.place_of_supply ?? '';
        lines.value = result.lines;
        status.value = `Resumed ${result.hold.reference}.`;
        history.replaceState(null, '', location.pathname);
    } catch (problem) {
        error.value = problem.message;
    } finally {
        busy.value = false;
    }
}

async function cancelHold() {
    if (!window.confirm('Cancel this held bill?')) return;
    busy.value = true;
    try {
        await request('holds.cancel', { record: hold.value.id, data: { version: hold.value.version } });
        reset();
        status.value = 'Held bill cancelled.';
    } catch (problem) {
        error.value = problem.message;
    } finally {
        busy.value = false;
    }
}

async function askApproval() {
    busy.value = true;
    error.value = '';
    try {
        const result = await request('approval.request', { data: {
            ...cart.value, quote_hash: quote.value.hash, reason: approvalReason.value,
        } });
        status.value = `Discount request #${result.approval_id} is ready for review.`;
        await refreshQuote();
    } catch (problem) {
        error.value = problem.message;
    } finally {
        busy.value = false;
    }
}

async function checkout() {
    if (busy.value || completed.value || (!pending.value && !canCheckout.value)) return;
    busy.value = true;
    error.value = '';
    status.value = '';
    if (!pending.value) {
        pending.value = {
            ...cart.value, ...holdDetails(), request_key: newRequestKey(), quote_hash: quote.value.hash,
            cash_tendered: payment.value.cash ? tender.value : '0',
            payments: payments.value.map(({ method, amount, reference, confirmed }) => ({
                method, amount, reference: reference || null, ...(method === 'cash' ? {} : { confirmed }),
            })),
        };
        persist();
    }
    try {
        completed.value = await request('checkout', { data: pending.value });
        pending.value = null;
        status.value = 'Sale completed.';
        findProducts();
    } catch (problem) {
        error.value = problem.message;
        if ([409, 422].includes(problem.code)) {
            pending.value = null;
            refreshQuote();
        } else {
            error.value += ' Retry this same checkout to confirm the result.';
        }
    } finally {
        busy.value = false;
        persist();
    }
}

async function fullscreen() {
    try {
        if (document.fullscreenElement) await document.exitFullscreen();
        else await document.documentElement.requestFullscreen();
    } catch {
        status.value = 'Full screen is unavailable in this browser window.';
    }
}

onMounted(() => {
    findProducts();
    if (config.resumeId) resume(config.resumeId);
    else refreshQuote();
    focusScanner();
    document.addEventListener('keydown', shortcut);
});
onUnmounted(() => document.removeEventListener('keydown', shortcut));
</script>

<template>
    <div class="pos-workspace">
        <div class="pos-status small text-secondary" role="status">{{ status }}</div>
        <p v-if="storageError" class="alert alert-warning">This browser cannot save the active cart when the page reloads.</p>
        <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
        <div v-if="pending" class="alert alert-warning d-flex gap-3 flex-wrap justify-content-between align-items-center">
            <span>Confirm the result of this checkout before starting another sale.</span>
            <button class="btn btn-warning" :disabled="busy" @click="checkout">{{ busy ? 'Checking…' : 'Retry same checkout' }}</button>
        </div>
        <div v-if="completed" class="alert alert-success d-flex gap-3 flex-wrap justify-content-between align-items-center">
            <span><strong>Sale completed.</strong> Change due {{ money(completed.cash_change_minor) }}.</span>
            <div class="d-flex gap-2 flex-wrap">
                <a :href="completed.receipt" class="btn btn-outline-success" target="_blank" rel="noopener">Print receipt</a>
                <a v-if="completed.invoice" :href="completed.invoice" class="btn btn-outline-success">A4 PDF</a>
                <button class="btn btn-success" @click="reset(); status = ''">New sale</button>
            </div>
        </div>
        <div class="pos-columns">
            <section class="pos-panel" aria-labelledby="pos-catalog-title">
                <h2 id="pos-catalog-title">Catalog</h2>
                <fieldset :disabled="disabled">
                    <div class="pos-tools">
                        <form @submit.prevent="scan">
                            <input ref="barcodeField" v-model="barcode" class="form-control" aria-label="Barcode scanner" placeholder="Scan barcode · F2" autocomplete="off" maxlength="64">
                            <button class="btn btn-primary">Add barcode</button>
                        </form>
                        <button v-if="showFullscreen" class="btn btn-outline-secondary" @click="fullscreen" title="Toggle full screen" aria-label="Toggle full screen"><i class="bi bi-arrows-fullscreen"></i></button>
                    </div>
                    <p v-if="scanError" class="small text-danger mt-2 mb-0" role="alert">{{ scanError }}</p>
                    <div class="pos-search">
                        <input ref="searchField" v-model="search" class="form-control" type="search" aria-label="Product search" placeholder="Item name or SKU · F3" maxlength="100">
                        <select v-model="category" class="form-select" aria-label="Product category">
                            <option value="">All categories</option>
                            <option v-for="name in config.categories" :key="name" :value="name">{{ name }}</option>
                        </select>
                        <button class="btn btn-outline-secondary" :aria-pressed="listView" @click="listView = !listView">{{ listView ? 'Grid' : 'List' }}</button>
                    </div>
                    <p v-if="productError" class="text-danger" role="alert">{{ productError }} <button type="button" class="btn btn-sm btn-link" @click="findProducts()">Retry</button></p>
                    <p v-if="!products.length && !productError" class="text-secondary">{{ productLoading ? 'Searching…' : 'No matching active items.' }}</p>
                    <div class="pos-products" :class="{ 'is-list': listView }">
                        <button v-for="item in products" :key="item.id" class="pos-product" :disabled="item.available_milli === 0" @click="add(item)">
                            <span><strong>{{ item.name }}</strong><span class="d-block small text-secondary">{{ item.code }}</span></span>
                            <span><strong>{{ money(item.selling_minor) }}</strong>
                                <span class="d-block small" :class="item.available_milli === 0 ? 'text-danger' : 'text-secondary'">
                                    {{ item.available_milli === null ? (item.type === 'service' ? 'Service' : 'Stock not tracked') : decimal(item.available_milli, 3) + ' ' + item.unit + ' available' }}
                                </span>
                            </span>
                        </button>
                    </div>
                    <button v-if="more" class="btn btn-outline-primary w-100 mt-3" :disabled="productLoading" @click="findProducts(true)">Load more items</button>
                </fieldset>
            </section>
            <section class="pos-panel" aria-labelledby="pos-sale-title">
                <div class="d-flex gap-2 justify-content-between align-items-start">
                    <div><h2 id="pos-sale-title">Current sale</h2><p v-if="hold" class="small text-secondary">Held bill {{ hold.reference }}</p></div>
                    <button v-if="lines.length" class="btn btn-sm btn-outline-secondary" :disabled="disabled" @click="clearCart">Clear cart</button>
                </div>
                <fieldset :disabled="disabled">
                    <div class="d-flex gap-2 flex-wrap align-items-center mb-2">
                        <strong>{{ customer?.name ?? 'Walk-in customer' }}</strong>
                        <button v-if="customer" class="btn btn-sm btn-outline-secondary" @click="selectCustomer(null)">Use walk-in</button>
                    </div>
                    <div class="d-flex gap-2 mb-2 flex-wrap">
                        <input v-model="customerSearch" class="form-control flex-fill w-auto" type="search" aria-label="Find customer" placeholder="Customer name, code or phone" maxlength="100">
                        <button class="btn btn-sm btn-outline-primary" :aria-expanded="showCustomerForm" @click="showCustomerForm = !showCustomerForm">Quick add customer</button>
                    </div>
                    <div v-if="customers.length" class="list-group mb-2">
                        <button v-for="result in customers" :key="result.id" class="list-group-item list-group-item-action" @click="selectCustomer(result)">
                            {{ result.name }} · {{ result.code }} <span v-if="result.mobile">· {{ result.mobile }}</span>
                        </button>
                    </div>
                    <form v-if="showCustomerForm" class="border rounded p-2 mb-2" @submit.prevent="saveCustomer">
                        <div class="row g-2 mb-2">
                            <label class="col-sm-5">Name<input v-model="newCustomer.name" class="form-control" required maxlength="255"></label>
                            <label class="col-sm-4">Phone<input v-model="newCustomer.mobile" class="form-control" type="tel" maxlength="40"></label>
                            <label class="col-sm-3">Type<select v-model="newCustomer.type" class="form-select"><option value="individual">Individual</option><option value="business">Business</option></select></label>
                        </div>
                        <button class="btn btn-sm btn-primary">Create and select</button>
                    </form>
                    <p v-if="customerError" class="small text-danger" role="status">{{ customerError }}</p>
                    <details v-if="Object.keys(config.states).length" class="mb-3">
                        <summary class="text-secondary small">Place of supply</summary>
                        <select v-model="place" class="form-select mt-1" aria-label="Place of supply">
                            <option value="">Counter’s state</option>
                            <option v-for="(label, code) in config.states" :key="code" :value="code">{{ label }}</option>
                        </select>
                    </details>
                    <p v-if="!lines.length" class="text-secondary my-3">Scan a barcode or choose an item to start a sale.</p>
                    <div v-else class="pos-cart my-3">
                        <div v-for="(row, index) in lines" :key="row.item_id" class="pos-cart-row">
                            <div class="d-flex gap-2 align-items-start justify-content-between mb-2">
                                <div><strong>{{ row.item?.name ?? `Unavailable item #${row.item_id}` }}</strong>
                                    <div v-if="row.item" class="small text-secondary">{{ row.item.code }} · {{ money(lineTotals.get(row.item_id)?.unit_price_minor ?? row.item.selling_minor) }} / {{ row.item.unit }}</div>
                                </div>
                                <div class="d-flex gap-2 align-items-center">
                                    <strong v-if="lineTotals.has(row.item_id)">{{ money(lineTotals.get(row.item_id).total_minor) }}</strong>
                                    <button class="btn btn-sm btn-outline-danger" :aria-label="`Remove ${row.item?.name ?? row.item_id}`" @click="lines.splice(index, 1)"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                </div>
                            </div>
                            <div class="d-flex gap-2 flex-wrap align-items-end">
                                <div class="pos-qty">
                                    <label class="small" :for="'qty-' + row.item_id">Quantity</label>
                                    <div class="input-group">
                                        <button class="btn btn-outline-secondary" :aria-label="`Decrease quantity for ${row.item?.name ?? row.item_id}`" @click="quantity(row, -1)">−</button>
                                        <input :id="'qty-' + row.item_id" v-model="row.quantity" class="form-control" inputmode="decimal">
                                        <button class="btn btn-outline-secondary" :aria-label="`Increase quantity for ${row.item?.name ?? row.item_id}`" @click="quantity(row, 1)">+</button>
                                    </div>
                                </div>
                                <label class="small">Discount<select v-model="row.discount_type" class="form-select">
                                    <option value="none">None</option><option value="fixed">Fixed ₹</option><option value="percent">Percent</option>
                                </select></label>
                                <label v-if="row.discount_type !== 'none'" class="small">Value<input v-model="row.discount" class="form-control" inputmode="decimal" size="6"></label>
                            </div>
                        </div>
                    </div>
                    <div v-if="lines.length" class="d-flex gap-2 flex-wrap align-items-end">
                        <label class="small flex-grow-1">Hold label (optional)<input v-model="holdLabel" class="form-control" maxlength="120"></label>
                        <button class="btn btn-outline-secondary" @click="saveHold">{{ hold ? 'Update held bill' : 'Hold bill' }}</button>
                        <button v-if="hold" class="btn btn-outline-danger" @click="cancelHold">Cancel held bill</button>
                    </div>
                    <p v-if="quoteLoading" class="small text-secondary mt-2" role="status">Calculating…</p>
                    <p v-if="quoteError" class="small text-danger mt-2" role="alert">{{ quoteError }}</p>
                    <template v-if="quote">
                        <dl class="pos-totals">
                            <dt>Item subtotal</dt><dd>{{ money(quote.totals.gross_minor) }}</dd>
                            <dt>Discounts</dt><dd>{{ money(quote.totals.discount_minor) }}</dd>
                            <template v-if="quote.totals.cgst_minor || quote.totals.sgst_minor || quote.totals.utgst_minor || quote.totals.igst_minor">
                                <dt>Value before GST</dt><dd>{{ money(quote.totals.taxable_minor) }}</dd>
                            </template>
                            <template v-for="(label, field) in { cgst_minor: 'CGST', sgst_minor: 'SGST', utgst_minor: 'UTGST', igst_minor: 'IGST' }" :key="field">
                                <template v-if="quote.totals[field]"><dt>{{ label }}</dt><dd>{{ money(quote.totals[field]) }}</dd></template>
                            </template>
                            <dt class="pos-payable">Payable</dt><dd class="pos-payable">{{ money(total) }}</dd>
                        </dl>
                        <div v-if="needsApproval" class="alert alert-warning">
                            <p v-if="quote.approval" class="mb-2">Discount request #{{ quote.approval.id }} is awaiting manager approval.</p>
                            <p v-else class="mb-2">This discount requires manager approval for the current cart.</p>
                            <button v-if="quote.approval" class="btn btn-sm btn-outline-dark" @click="refreshQuote">Check approval</button>
                            <form v-else class="d-flex gap-2 flex-wrap" @submit.prevent="askApproval">
                                <input v-model="approvalReason" class="form-control flex-fill w-auto" aria-label="Discount reason" placeholder="Reason for discount" maxlength="500" required>
                                <button class="btn btn-sm btn-outline-dark">Request approval</button>
                            </form>
                        </div>
                        <form class="pos-cash border-top pt-3" @submit.prevent>
                            <h2>Payment</h2>
                            <fieldset v-for="(row, index) in payments" :key="index" class="border rounded p-2 mb-2">
                                <div class="row g-2 align-items-end">
                                    <label class="col-sm-5 small">Method<select v-model="row.method" class="form-select" @change="row.confirmed = false">
                                        <option v-for="(label, method) in config.methods" :key="method" :value="method">{{ label }}</option>
                                    </select></label>
                                    <label class="col-sm-4 small">Allocated ₹<input v-model="row.amount" class="form-control" inputmode="decimal" required @input="row.confirmed = false"></label>
                                    <div class="col-sm-3 d-flex gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="balancePayment(index)">Balance</button>
                                        <button v-if="payments.length > 1" type="button" class="btn btn-sm btn-outline-danger" :aria-label="`Remove payment ${index + 1}`" @click="payments.splice(index, 1)">×</button>
                                    </div>
                                </div>
                                <div v-if="row.method !== 'cash'" class="mt-2">
                                    <label class="small d-block mb-1">Reference (optional)<input v-model="row.reference" class="form-control" maxlength="120" @input="row.confirmed = false"></label>
                                    <label class="form-check small mb-0"><input v-model="row.confirmed" class="form-check-input" type="checkbox">Payment received and confirmed</label>
                                </div>
                            </fieldset>
                            <button v-if="payments.length < 12" type="button" class="btn btn-sm btn-outline-secondary mb-2" @click="payments.push({ ...initialPayment(), method: 'upi' })">Add split payment</button>
                            <div v-if="payment.cash" class="d-flex gap-2 flex-wrap mb-2 align-items-end">
                                <label class="small">Cash tendered ₹<input v-model="tender" class="form-control" inputmode="decimal" required></label>
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="tender = decimal(payment.cash)">Exact cash</button>
                                <strong class="ms-auto">Change {{ payment.change === null ? '—' : money(payment.change) }}</strong>
                            </div>
                            <p class="small" :class="payment.remaining ? 'text-danger' : 'text-secondary'">
                                {{ payment.remaining < 0 ? 'Over-allocated' : 'Unallocated' }} {{ money(Math.abs(payment.remaining)) }}
                            </p>
                            <button type="button" class="btn btn-primary w-100" :disabled="!canCheckout" @click="checkout">Checkout · {{ money(total) }}</button>
                        </form>
                    </template>
                </fieldset>
            </section>
        </div>
    </div>
</template>
