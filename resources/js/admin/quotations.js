const fieldNames = ['item_id', 'quantity', 'unit_price', 'discount_type', 'discount'];
const calculationFields = ['branch_id', 'customer_id', 'billing_profile_id', 'place_of_supply', 'recipient_address', 'delivery_address', 'rounding'];

function decimal(minor, places = 2) {
    const value = String(Math.abs(Number(minor))).padStart(places + 1, '0');
    return (minor < 0 ? '-' : '') + value.slice(0, -places) + '.' + value.slice(-places);
}

async function json(url, payload = null) {
    const response = await fetch(url, {
        method: payload ? 'POST' : 'GET',
        headers: {
            Accept: 'application/json',
            ...(payload ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } : {}),
        },
        ...(payload ? { body: JSON.stringify(payload) } : {}),
    });
    const body = await response.json().catch(() => null);
    if (!response.ok || !body) {
        throw new Error(Object.values(body?.errors ?? {}).flat()[0] ?? body?.message ?? 'The server did not return a usable response.');
    }
    return body;
}

function mountLookup(container, choose) {
    const field = container.querySelector('[data-query]');
    const results = container.querySelector('[data-results]');
    const status = container.querySelector('[data-lookup-status]');
    const more = container.querySelector('[data-more]');
    let timer;
    let version = 0;
    let page = 1;

    const search = async (nextPage) => {
        const query = field.value.trim();
        const current = ++version;
        if (!query) {
            results.replaceChildren();
            more.hidden = true;
            status.textContent = '';
            return;
        }
        more.disabled = true;
        status.textContent = 'Searching…';
        try {
            const url = new URL(container.dataset.url, location.href);
            url.searchParams.set('q', query);
            url.searchParams.set('page', nextPage);
            url.searchParams.set('branch_id', field.form.elements.branch_id.value);
            const data = await json(url);
            if (current !== version) return;
            if (nextPage === 1) results.replaceChildren();
            for (const item of data.items) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'list-group-item list-group-item-action';
                const label = document.createElement('strong');
                label.textContent = `${item.name} · ${item.code}`;
                const details = document.createElement('span');
                details.className = 'd-block small text-secondary';
                details.textContent = container.dataset.quotationLookup === 'item'
                    ? [`₹${decimal(item.selling_minor)} / ${item.unit}`, item.hsn_sac, item.description,
                        item.available_milli == null ? '' : `${decimal(item.available_milli, 3)} ${item.unit} available in this branch`].filter(Boolean).join(' · ')
                    : item.mobile ?? '';
                button.append(label, details);
                button.addEventListener('click', () => {
                    choose(item);
                    field.value = '';
                    results.replaceChildren();
                    more.hidden = true;
                    status.textContent = '';
                    field.focus();
                });
                results.append(button);
            }
            page = nextPage;
            more.hidden = !data.more;
            status.textContent = data.items.length ? '' : 'No matching records.';
        } catch (error) {
            if (current === version) status.textContent = error.message;
        } finally {
            if (current === version) more.disabled = false;
        }
    };
    field.addEventListener('input', () => {
        clearTimeout(timer);
        version++;
        results.replaceChildren();
        more.hidden = true;
        timer = setTimeout(() => search(1), 220);
    });
    field.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        clearTimeout(timer);
        search(1);
    });
    more.addEventListener('click', () => search(page + 1));
}

function mountForm(form) {
    const body = form.querySelector('[data-quote-lines]');
    const template = form.querySelector('[data-line-template]');
    const status = form.querySelector('[data-preview-status]');
    let previewVersion = 0;
    let timer;

    const rows = () => [...body.querySelectorAll('[data-quote-line]')];
    const renumber = () => rows().forEach((row, index) => {
        for (const field of row.querySelectorAll('[data-field]')) field.name = `lines[${index}][${field.dataset.field}]`;
    });
    const clearTotals = () => {
        for (const item of form.querySelectorAll('[data-total], [data-line-total]')) item.textContent = '—';
    };
    const preview = async () => {
        clearTimeout(timer);
        const version = ++previewVersion;
        const lines = rows().map((row) => Object.fromEntries(fieldNames.map((field) => [field, row.querySelector(`[data-field="${field}"]`).value])));
        const data = Object.fromEntries(calculationFields.map((field) => [field, form.elements[field].value]));
        if (!data.customer_id || !lines.length) {
            status.textContent = 'Select a customer and at least one item to calculate totals.';
            return;
        }
        status.textContent = 'Calculating…';
        try {
            const result = await json(form.dataset.previewUrl, { ...data, lines });
            if (version !== previewVersion) return;
            for (const [key, value] of Object.entries(result.display_totals)) form.querySelector(`[data-total="${key}"]`).textContent = `₹${value}`;
            rows().forEach((row, index) => {
                row.querySelector('[data-line-total]').textContent = `₹${result.lines[index].display_total}`;
            });
            status.textContent = '';
        } catch (error) {
            if (version === previewVersion) {
                clearTotals();
                status.textContent = error.message;
            }
        }
    };
    const schedule = () => {
        clearTotals();
        previewVersion++;
        clearTimeout(timer);
        timer = setTimeout(preview, 280);
    };
    const selectCustomer = (customer) => {
        form.elements.customer_id.value = customer.id;
        form.querySelector('[data-selected-customer]').textContent = `${customer.name} · ${customer.code}`;
        schedule();
    };
    const addLine = (item) => {
        if (rows().length >= 100) {
            status.textContent = 'This quotation already has 100 lines.';
            return;
        }
        const fragment = template.content.cloneNode(true);
        fragment.querySelector('[data-field="item_id"]').value = item.id;
        fragment.querySelector('[data-field="unit_price"]').value = decimal(item.selling_minor);
        fragment.querySelector('[data-display-item]').textContent = `${item.name} · ${item.code}`;
        fragment.querySelector('[data-display-unit]').textContent = item.unit;
        body.append(fragment);
        renumber();
        schedule();
    };
    mountLookup(form.querySelector('[data-quotation-lookup="customer"]'), selectCustomer);
    mountLookup(form.querySelector('[data-quotation-lookup="item"]'), addLine);
    body.addEventListener('click', (event) => {
        const removal = event.target.closest('[data-remove-line]');
        if (removal) {
            removal.closest('[data-quote-line]').remove();
            renumber();
            schedule();
        }
    });
    for (const event of ['input', 'change']) {
        form.addEventListener(event, ({ target }) => {
            if (target.matches('[data-field]') || calculationFields.includes(target.name)) schedule();
        });
    }
    form.querySelector('[data-preview-quote]').addEventListener('click', preview);
    form.addEventListener('submit', (event) => {
        if (!form.elements.customer_id.value || !rows().length) {
            event.preventDefault();
            status.textContent = 'Select a customer and at least one item before saving.';
            status.scrollIntoView?.({ block: 'nearest' });
        }
    });
    const quick = form.querySelector('[data-quick-customer]');
    const quickButton = quick.querySelector('[data-customer-create]');
    const quickStatus = quick.querySelector('[data-customer-status]');
    quickButton.addEventListener('click', async () => {
        quickButton.disabled = true;
        quickStatus.textContent = '';
        const customer = Object.fromEntries([...quick.querySelectorAll('[data-customer-field]')].map((field) => [field.dataset.customerField, field.value]));
        try {
            selectCustomer(await json(quick.dataset.url, { ...customer, branch_id: form.elements.branch_id.value }));
            quick.open = false;
            quick.querySelector('input').value = '';
            quick.querySelector('input[type="tel"]').value = '';
        } catch (error) {
            quickStatus.textContent = error.message;
        } finally {
            quickButton.disabled = false;
        }
    });
    renumber();
    if (rows().length && form.elements.customer_id.value) schedule();
}

export function mountQuotation(element) {
    if (element.matches('[data-quotation-form]')) {
        mountForm(element);
        return;
    }
    element.querySelector('[data-copy-summary]').addEventListener('click', async () => {
        const summary = element.querySelector('textarea');
        const status = element.querySelector('[data-copy-status]');
        try {
            await navigator.clipboard.writeText(summary.value);
            status.textContent = 'Summary copied.';
        } catch {
            summary.focus();
            summary.select();
            status.textContent = 'Summary selected. Use your device’s Copy command.';
        }
    });
}
