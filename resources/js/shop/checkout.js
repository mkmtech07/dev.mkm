export function checkoutIntent(details, quote, requestKey) {
    return { ...structuredClone(details), quote_key: quote.key, request_key: requestKey };
}

export function retainCheckoutIntent(status) {
    return !status || status === 419 || status === 429 || status >= 500;
}

export function quantityMilli(value) {
    const match = /^(\d{1,5})(?:\.(\d{1,3}))?$/.exec(value);
    if (!match) throw new Error('Enter a quantity with up to three decimal places.');
    return Number(match[1]) * 1000 + Number((match[2] ?? '').padEnd(3, '0'));
}

export function newRequestKey() {
    if (globalThis.crypto.randomUUID) return globalThis.crypto.randomUUID();

    const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = 0x40 | (bytes[6] & 0x0f);
    bytes[8] = 0x80 | (bytes[8] & 0x3f);
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}
