export function parseDecimal(value, places) {
    const match = String(value ?? '').match(/^(\d{1,8})(?:\.(\d+))?$/);
    if (!match || (match[2]?.length ?? 0) > places) return null;
    return Number(match[1]) * 10 ** places + Number((match[2] ?? '').padEnd(places, '0'));
}

export function decimal(minor, places = 2) {
    const absolute = String(Math.abs(minor)).padStart(places + 1, '0');
    return (minor < 0 ? '-' : '') + absolute.slice(0, -places) + '.' + absolute.slice(-places);
}

export function addItem(lines, item, quantity = 1000) {
    const row = lines.find((line) => line.item_id === item.id);
    const current = row ? parseDecimal(row.quantity, 3) : 0;
    if (current === null) return 'Correct the existing quantity for this item before adding another unit.';
    if (item.available_milli !== null && current + quantity > item.available_milli) {
        return 'There is insufficient stock in this counter’s warehouse for another unit.';
    }
    if (row) {
        row.item = item;
        row.quantity = decimal(current + quantity, 3);
    } else {
        if (lines.length >= 100) return 'This sale already has the maximum of 100 different items.';
        lines.push({ item_id: item.id, item, quantity: decimal(quantity, 3), discount_type: 'none', discount: '' });
    }
    return '';
}

export function paymentPreview(rows, tender, payable) {
    const entries = rows.map((row) => parseDecimal(row.amount, 2));
    const allocated = entries.reduce((sum, amount) => sum + (amount ?? 0), 0);
    const cash = rows.reduce((sum, row, index) => sum + (row.method === 'cash' ? entries[index] ?? 0 : 0), 0);
    const tendered = cash ? parseDecimal(tender, 2) : 0;
    return {
        allocated, cash, remaining: payable - allocated,
        change: tendered === null || tendered < cash ? null : tendered - cash,
        valid: entries.every((amount) => amount > 0) && allocated === payable && tendered !== null && tendered >= cash,
    };
}

export function newRequestKey() {
    if (globalThis.crypto.randomUUID) return globalThis.crypto.randomUUID();
    const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    return [...bytes].map((byte, index) => ([4, 6, 8, 10].includes(index) ? '-' : '') + byte.toString(16).padStart(2, '0')).join('');
}
