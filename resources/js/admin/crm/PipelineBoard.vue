<script setup>
import { reactive, ref, nextTick } from 'vue';

const props = defineProps({ config: { type: Object, required: true }, csrf: { type: String, required: true } });
const stages = reactive(structuredClone(props.config.stages));
const busy = ref(false);
const status = ref('');
const error = ref('');
const pending = ref(null);
const pendingReason = ref('');
const reasonField = ref(null);
let dragged = null;

const currency = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' });
const price = (minor) => currency.format(Number(minor) / 100);
const canMove = (card) => props.config.writable && (!card.closed_at || props.config.canReopen);
const destinations = (card) => stages.filter(stage => stage.active && stage.id !== card.stage_id && (!card.closed_at || stage.kind === 'open'));

function startDrag(event, card) {
    if (!canMove(card) || busy.value) return;
    dragged = card;
    event.dataTransfer?.setData('text/plain', String(card.id));
}

function drop(stage) {
    if (dragged) choose(dragged, stage.id);
    dragged = null;
}

async function choose(card, selected) {
    if (busy.value || !canMove(card)) return;
    const stage = destinations(card).find(row => row.id === Number(selected));
    if (!stage) return;
    error.value = '';
    status.value = '';
    if (stage.kind === 'lost' || card.closed_at) {
        pending.value = { card, stage };
        pendingReason.value = '';
        await nextTick();
        reasonField.value?.focus();
    } else {
        pending.value = null;
        await move(card, stage, '');
    }
}

async function move(card, stage, reason) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const response = await fetch(card.move, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrf },
            body: JSON.stringify({ stage_id: stage.id, version: card.version, reason }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? 'The stage could not be saved.');
        const previous = stages.find(row => row.id === card.stage_id);
        previous.cards = previous.cards.filter(row => row.id !== card.id);
        previous.count--;
        stage.count++;
        stage.cards.unshift({ ...card, stage_id: data.stage_id, version: data.version, closed_at: data.closed ? true : null });
        stage.cards = stage.cards.slice(0, 20);
        pending.value = null;
        status.value = card.name + ' moved to ' + stage.name + '.';
        await nextTick();
        document.getElementById('crm-card-' + card.id)?.focus();
    } catch (problem) {
        error.value = problem.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <p v-if="error" role="alert" class="alert alert-danger">{{ error }}</p>
    <p v-if="status" role="status" class="alert alert-success">{{ status }}</p>
    <form v-if="pending" class="card p-3 mb-3" @submit.prevent="move(pending.card, pending.stage, pendingReason)">
        <label>Reason for moving {{ pending.card.name }} to {{ pending.stage.name }}
            <input ref="reasonField" v-model.trim="pendingReason" class="form-control" maxlength="500" required>
        </label>
        <div class="d-flex gap-2 mt-2">
            <button class="btn btn-primary" :disabled="busy">Confirm stage change</button>
            <button class="btn btn-outline-secondary" type="button" :disabled="busy" @click="pending = null">Cancel</button>
        </div>
    </form>
    <div class="d-flex gap-3 overflow-auto pb-3" aria-label="Sales pipeline" tabindex="0">
        <section v-for="stage in stages" :key="stage.id" class="card bg-body-tertiary flex-shrink-0"
                 style="width: min(17rem, 78vw)" @dragover.prevent @drop.prevent="drop(stage)">
            <div class="card-header">
                <h2 class="h6 mb-1">{{ stage.name }}</h2>
                <span class="small text-secondary">{{ stage.count }} opportunities · {{ stage.probability }}%<span v-if="!stage.active"> · Retired</span></span>
            </div>
            <p v-if="!stage.cards.length" class="mx-3 mt-3 small text-secondary">No opportunities in this stage.</p>
            <article v-for="card in stage.cards" :key="card.id" class="card bg-body mx-2 mt-2 p-2"
                     :draggable="canMove(card) && !busy" @dragstart="startDrag($event, card)" @dragend="dragged = null">
                <a :id="'crm-card-' + card.id" class="fw-semibold text-break" :href="card.url">{{ card.name }}</a>
                <span>{{ price(card.value_minor) }}</span>
                <small class="text-secondary">{{ card.reference }} · {{ card.salesperson }}</small>
                <label v-if="canMove(card) && destinations(card).length" class="mt-2">
                    <span class="visually-hidden">Move {{ card.name }} to stage</span>
                    <select class="form-select form-select-sm" :disabled="busy" @change="choose(card, $event.target.value); $event.target.value = ''">
                        <option value="">Move to stage</option>
                        <option v-for="next in destinations(card)" :key="next.id" :value="next.id">{{ next.name }}</option>
                    </select>
                </label>
            </article>
            <div class="mb-2"></div>
        </section>
    </div>
</template>
