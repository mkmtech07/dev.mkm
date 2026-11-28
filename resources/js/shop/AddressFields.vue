<script setup>
defineProps({
    address: { type: Object, required: true },
    states: { type: Object, required: true },
    section: { type: String, required: true },
});
</script>

<template>
    <fieldset class="address">
        <legend>{{ section === 'billing' ? 'Billing address' : 'Delivery address' }}</legend>
        <label>Recipient name <input v-model="address.name" required maxlength="160" :autocomplete="section + ' name'"></label>
        <label>Mobile number <input v-model="address.phone" type="tel" required pattern="(?:\+91)?[6-9][0-9]{9}" :autocomplete="section + ' tel'"></label>
        <label class="full">Address line 1 <input v-model="address.line1" required maxlength="120" :autocomplete="section + ' address-line1'"></label>
        <label class="full">Address line 2 <input v-model="address.line2" maxlength="120" :autocomplete="section + ' address-line2'"></label>
        <label>Landmark <input v-model="address.landmark" maxlength="60"></label>
        <label>District <input v-model="address.district" maxlength="60"></label>
        <label>City <input v-model="address.city" required maxlength="60" :autocomplete="section + ' address-level2'"></label>
        <label>State or union territory
            <select v-model="address.state" required :autocomplete="section + ' address-level1'">
                <option value="">Select a state</option>
                <option v-for="(name, code) in states" :key="code" :value="String(code)">{{ name }}</option>
            </select>
        </label>
        <label>PIN code <input v-model="address.pin" required inputmode="numeric" pattern="[1-9][0-9]{5}" :autocomplete="section + ' postal-code'"></label>
        <label>Country <input value="India" readonly></label>
    </fieldset>
</template>
