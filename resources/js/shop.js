/*
 * The browser's half of the shop: the cart (ids and quantities in localStorage, nothing else), its counter, the lines the
 * server draws with current prices, the order forms and the delivery suggestions. No dependencies, no build. A theme uses
 * the same attributes in its own markup; they are listed in docs/setup.md.
 */
(() => {
    const tag = document.currentScript;
    const config = JSON.parse(tag.dataset.hataShop);
    const text = config.text;
    const KEY = 'hata-shop';
    const KEY_LIVES = 3 * 60 * 60 * 1000;
    const MAX_LINES = 50;
    const MAX_QUANTITY = 999;
    const PEEK_AFTER_ADDING = 5000;

    /* Storage that may be blocked, full or hold garbage: then the cart lives as long as the page. */

    const memory = {};
    const storage = (kind) => ({
        get(key) {
            // what could not be stored is newer than what is
            if (kind + key in memory) return memory[kind + key];
            try { return window[kind].getItem(key); } catch { return null; }
        },
        set(key, value) {
            memory[kind + key] = value;
            try {
                window[kind].setItem(key, value);
                delete memory[kind + key];
            } catch { /* kept in memory */ }
        },
        // another tab has stored something newer
        forget(key) { delete memory[kind + key]; },
        remove(key) {
            delete memory[kind + key];
            try { window[kind].removeItem(key); } catch { /* nothing was stored */ }
        },
    });
    const local = storage('localStorage');
    const session = storage('sessionStorage');

    const whole = (value) => (/^\s*\d{1,15}\s*$/.test(String(value)) ? Number(value) : 0);
    const amount = (value) => Math.min(MAX_QUANTITY, Math.max(1, whole(value) || 1));

    function readCart() {
        let stored = null;
        try { stored = JSON.parse(local.get(KEY)); } catch { /* garbage is an empty cart */ }
        const lines = new Map();
        for (const item of Array.isArray(stored?.items) ? stored.items : []) {
            const id = whole(item?.id);
            const qty = whole(item?.qty);
            if (id > 0 && qty > 0 && (lines.has(id) || lines.size < MAX_LINES)) lines.set(id, amount((lines.get(id) ?? 0) + qty));
        }
        return [...lines].map(([id, qty]) => ({ id, qty }));
    }

    /*
     * What the site's trackers are told (Hata's `window.hataTrack`, there only while one is on): goods, never the buyer.
     */
    const track = (name, data) => window.hataTrack?.(name, data);
    const goods = (lines) => ({
        currency: config.currency,
        value: Math.round(lines.reduce((sum, line) => sum + Number(line.price) * line.qty, 0) * 100) / 100,
        items: lines.map((line) => ({ item_id: line.sku || String(line.id), item_name: line.title, item_variant: line.variant, price: Number(line.price), quantity: line.qty })),
    });

    /* Once per basket: of the checkout's page, and of each opening of "Buy now". */
    function checkingOut(basket, quote) {
        const form = [...document.querySelectorAll(`[data-shop-form="${basket.source}"]`)][0];
        if (!form || basket.told || !quote.items.length || (basket === quick && !dialog()?.open)) return;
        basket.told = true;
        track('begin_checkout', goods(quote.items));
    }

    async function added(id, qty) {
        if (!window.hataTrack) return;
        const answer = await send(config.quote, { items: [{ id, qty }] }).catch(() => null);
        if (answer?.status === 200 && answer.body.items.length) track('add_to_cart', goods(answer.body.items));
    }

    /*
     * The purchase is kept until a page of the shop sends it: the buyer may leave for a payment service at once. Sent once
     * per order number, and forgotten after a day.
     */
    function purchased() {
        let kept = null;
        try { kept = JSON.parse(local.get(`${KEY}-purchase`)); } catch { /* nothing to send */ }
        if (!kept || !window.hataTrack) return;
        local.remove(`${KEY}-purchase`);
        if (Date.now() - kept.at > 24 * 60 * 60 * 1000 || kept.data.transaction_id === local.get(`${KEY}-purchased`)) return;
        local.set(`${KEY}-purchased`, kept.data.transaction_id);
        track('purchase', kept.data);
    }

    /* Two baskets with one look: the cart, and the one variant of "Buy now", which never touches the cart. */

    const cart = {
        source: 'cart',
        read: readCart,
        write(items) {
            local.set(KEY, JSON.stringify({ v: 1, items }));
            count();
        },
    };
    const quick = {
        source: 'quick',
        items: [],
        read() { return this.items; },
        write(items) { this.items = items; },
    };
    const dialog = () => document.querySelector('[data-shop-dialog]');
    const basketOf = (element) => (element.closest('[data-shop-dialog]') ? quick : cart);
    // the cart at a glance counts only while it is open, so a page that merely has it asks the server nothing
    let peeking = null;
    const parts = (basket, selector) => [...document.querySelectorAll(selector)].filter((element) => basketOf(element) === basket && (peeking || !element.closest('[data-shop-panel]')));

    function count() {
        const total = readCart().reduce((sum, item) => sum + item.qty, 0);
        document.querySelectorAll('[data-shop-count]').forEach((element) => {
            element.textContent = total;
            element.hidden = total === 0;
        });
        document.dispatchEvent(new CustomEvent('shop:changed', { detail: { count: total } }));
    }

    let live;
    function say(message, basket = null) {
        const places = basket ? parts(basket, '[data-shop-status]') : [];
        if (places.length) {
            // one of them speaks: the last that is not inside a hidden part of the page
            const heard = places.filter((place) => !place.closest('[hidden]')).pop() ?? places[places.length - 1];
            places.forEach((place) => { place.textContent = place === heard ? message : ''; });
            return;
        }
        if (!live) {
            live = document.createElement('div');
            live.setAttribute('role', 'status');
            live.style.cssText = 'position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap';
            document.body.append(live);
        }
        live.textContent = '';
        setTimeout(() => { live.textContent = message; }, 50);
    }

    async function send(url, data) {
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify(data),
        });
        return { status: response.status, body: await response.json().catch(() => ({})) };
    }

    /* The lines and the total, as the server counts them. */

    async function refresh(basket) {
        const items = basket.read();
        const turn = basket.turn = (basket.turn ?? 0) + 1;
        basket.quote = null;
        if (!parts(basket, '[data-shop-cart]').length) return;
        if (!items.length) {
            show(basket, { items: [], gone: [], total_text: '', html: '' });
            return;
        }
        parts(basket, '[data-shop-cart]').forEach((place) => place.setAttribute('aria-busy', 'true'));
        const answer = await send(config.quote, { items }).catch(() => null);
        if (turn !== basket.turn) return;
        if (answer?.status === 200) {
            say('', basket);
            show(basket, answer.body);
        } else {
            parts(basket, '[data-shop-cart]').forEach((place) => place.removeAttribute('aria-busy'));
            say(text.quote, basket);
        }
    }

    function show(basket, quote) {
        basket.quote = quote;
        basket.shown = new Map(quote.items.map((item) => [item.id, item.price]));
        if (quote.gone.length) basket.write(basket.read().filter((item) => !quote.gone.includes(item.id)));
        parts(basket, '[data-shop-cart]').forEach((place) => {
            const focus = focused(place);
            place.innerHTML = quote.html;
            // at a glance: what was added last comes first
            if (place.closest('[data-shop-panel]')) [...place.querySelectorAll('[data-shop-line]')].reverse().forEach((line) => line.parentElement.append(line));
            place.removeAttribute('aria-busy');
            if (focus) {
                const again = place.querySelector(focus);
                if (!again) place.tabIndex = -1;
                (again ?? place).focus();
            }
        });
        parts(basket, '[data-shop-total]').forEach((place) => { place.textContent = quote.total_text; });
        parts(basket, '[data-shop-filled]').forEach((place) => { place.hidden = !quote.items.length; });
        parts(basket, '[data-shop-empty]').forEach((place) => { place.hidden = quote.items.length > 0; });
        if (quote.gone.length) say(text.gone, basket);
        checkingOut(basket, quote);
    }

    /* Where the focus is among the lines, so it stays there when they are drawn again. */
    function focused(place) {
        const element = document.activeElement;
        const line = element && place.contains(element) ? element.closest('[data-shop-line]') : null;
        if (!line) return null;
        const control = 'shopStep' in element.dataset ? `[data-shop-step="${element.dataset.shopStep}"]` : 'shopQuantity' in element.dataset ? '[data-shop-quantity]' : '[data-shop-remove]';
        return `[data-shop-line="${line.dataset.shopLine}"] ${control}`;
    }

    function setQuantity(basket, id, qty) {
        basket.write(basket.read().map((item) => (item.id === id ? { id, qty } : item)));
        // the total on the page is no longer that of the lines
        basket.quote = null;
        // nor may an answer on its way bring the old quantity back
        basket.turn = (basket.turn ?? 0) + 1;
        clearTimeout(basket.timer);
        basket.timer = setTimeout(() => refresh(basket), 250);
    }

    /* Adding and buying. */

    const chosen = (button) => amount(button.dataset.shopQty ? document.querySelector(button.dataset.shopQty)?.value : 1);

    function add(button) {
        const id = whole(button.dataset.shopAdd);
        const items = readCart();
        const line = items.find((item) => item.id === id);
        if (!id) return;
        if (!line && items.length >= MAX_LINES) {
            say(text.full);
            return;
        }
        // the last added is the last in the cart, also when it was there already
        const qty = amount((line?.qty ?? 0) + chosen(button));
        cart.write([...items.filter((item) => item !== line), { id, qty }]);
        if (qty > (line?.qty ?? 0)) added(id, qty - (line?.qty ?? 0));
        say(text.added);
        cart.quote = null;
        if (panel()) peek(PEEK_AFTER_ADDING);
        else refresh(cart);
        if (button.dataset.shopAddedText && !button.dataset.shopLabel) {
            button.dataset.shopLabel = button.textContent;
            button.textContent = button.dataset.shopAddedText;
            setTimeout(() => {
                button.textContent = button.dataset.shopLabel;
                delete button.dataset.shopLabel;
            }, 2000);
        }
    }

    /*
     * The goods of an old order, beside what is in the cart; the cart page prices them and names what is no longer sold.
     */
    function again(link) {
        const lines = new Map(readCart().map((item) => [item.id, item.qty]));
        for (const [id, qty] of JSON.parse(link.dataset.shopAgain)) lines.set(id, amount((lines.get(id) ?? 0) + qty));
        if (lines.size > MAX_LINES) {
            say(text.full);
            return;
        }
        cart.write([...lines].map(([id, qty]) => ({ id, qty })));
        location.assign(link.href);
    }

    function buy(button) {
        const id = whole(button.dataset.shopBuy);
        if (!id || !dialog()) return;
        quick.write([{ id, qty: chosen(button) }]);
        say('', quick);
        quick.told = false;
        dialog().showModal();
        fillIn(dialog().querySelector('[data-shop-form]'));
        refresh(quick);
    }

    /*
     * The cart at a glance: under the mouse, and for a few seconds after adding, which is how a touch screen gets it. The
     * link beside it always leads to the cart. Not on a page that shows the cart itself.
     */

    let peekTimer;
    const panel = () => ([...document.querySelectorAll('[data-shop-cart]')].some((place) => basketOf(place) === cart && !place.closest('[data-shop-panel]')) ? null : document.querySelector('[data-shop-panel]'));

    async function peek(time = 0) {
        const place = panel();
        clearTimeout(peekTimer);
        if (!place) return;
        const mine = peeking = {};
        if (!cart.quote) await refresh(cart);
        if (peeking !== mine) return;
        if (!cart.quote && place.hidden) {
            // no answer: the link still leads to the cart
            peeking = null;
            return;
        }
        place.hidden = false;
        if (time) peekTimer = setTimeout(unpeek, time);
    }

    function unpeek() {
        clearTimeout(peekTimer);
        if (!peeking) return;
        // an answer on its way would find the panel closed and leave it with old lines
        if (!cart.quote) cart.turn = (cart.turn ?? 0) + 1;
        peeking = null;
        document.querySelectorAll('[data-shop-panel]').forEach((place) => { place.hidden = true; });
    }

    function watch(area) {
        const inside = area.querySelector('[data-shop-panel]');
        area.addEventListener('pointerenter', (event) => {
            if (event.pointerType !== 'mouse') return;
            clearTimeout(peekTimer);
            // not for a mouse that only passes by
            if (inside?.hidden) peekTimer = setTimeout(peek, 150);
        });
        area.addEventListener('pointerleave', (event) => {
            if (event.pointerType !== 'mouse') return;
            clearTimeout(peekTimer);
            peekTimer = setTimeout(unpeek, 300);
        });
        // whoever does something in it is not hurried
        for (const name of ['pointerdown', 'focusin']) inside?.addEventListener(name, () => clearTimeout(peekTimer));
        area.addEventListener('focusout', (event) => { if (event.relatedTarget && !area.contains(event.relatedTarget)) unpeek(); });
    }

    document.addEventListener('pointerdown', (event) => {
        if (peeking && !event.target.closest?.('[data-shop-peek], [data-shop-add]')) unpeek();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !peeking) return;
        const area = document.activeElement?.closest('[data-shop-panel]')?.closest('[data-shop-peek]');
        unpeek();
        area?.querySelector('a')?.focus();
    });

    document.addEventListener('click', (event) => {
        const at = (selector) => event.target.closest?.(selector);
        const button = at('[data-shop-add], [data-shop-buy], [data-shop-step], [data-shop-remove], [data-shop-close], [data-shop-again]');
        if (!button) return;
        event.preventDefault();
        const line = button.closest('[data-shop-line]');
        const basket = basketOf(button);
        if ('shopAdd' in button.dataset) add(button);
        else if ('shopBuy' in button.dataset) buy(button);
        else if ('shopAgain' in button.dataset) again(button);
        else if ('shopClose' in button.dataset) dialog()?.close();
        else if ('shopStep' in button.dataset) {
            const input = button.parentElement.querySelector('input');
            input.value = amount((whole(input.value) || 0) + Number(button.dataset.shopStep));
            if (line) setQuantity(basket, whole(line.dataset.shopLine), whole(input.value));
        } else if (line) {
            basket.write(basket.read().filter((item) => item.id !== whole(line.dataset.shopLine)));
            if (basket === quick) dialog().close();
            else refresh(basket);
        }
    });

    document.addEventListener('change', (event) => {
        const input = event.target;
        if (input.matches('[data-shop-quantity]')) {
            input.value = amount(input.value);
            const line = input.closest('[data-shop-line]');
            if (line) setQuantity(basketOf(input), whole(line.dataset.shopLine), whole(input.value));
        }
        if (input.name === 'delivery_method' && input.form?.matches('[data-shop-form], [data-shop-details]')) chooseMethod(input.form);
    });

    /* The order form. */

    const methodOf = (form) => form.querySelector('[name="delivery_method"]:checked, [name="delivery_method"][type="hidden"]')?.value ?? null;

    function chooseMethod(form) {
        const method = methodOf(form);
        form.querySelectorAll('[data-shop-method]').forEach((group) => { group.hidden = group.dataset.shopMethod !== method; });
    }

    /*
     * What the shop knows of a signed-in buyer, asked for once a page, when an order form is there to be filled in. Only into
     * what is still empty: the buyer may have begun to type.
     */
    let buyer = null;

    async function fillIn(form) {
        if (!config.buyer || !form || form.dataset.shopFilled) return;
        form.dataset.shopFilled = '1';
        buyer ??= fetch(config.buyer, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then((response) => response.json()).catch(() => ({}));
        const known = await buyer;
        const fill = (field, value) => { if (field && !field.value && value) field.value = value; };
        for (const name of ['name', 'phone', 'email']) fill(form.elements.namedItem(name), known[name]);
        const groups = [...form.querySelectorAll('[data-shop-method]')];
        const group = groups.find((element) => element.dataset.shopMethod === known.delivery_method);
        if (!group || groups.some((element) => [...element.querySelectorAll('input, select, textarea')].some((field) => field.value))) return;
        const radio = [...form.querySelectorAll('[name="delivery_method"][type="radio"]')].find((element) => element.value === known.delivery_method);
        // another method chosen by hand stays
        if (radio && form.querySelector('[name="delivery_method"]:checked')?.defaultChecked === false) return;
        if (radio) radio.checked = true;
        chooseMethod(form);
        for (const [name, value] of Object.entries(known.delivery ?? {})) fill(group.querySelector(`[name="${CSS.escape(name)}"]`), value);
    }

    function uuid() {
        // randomUUID() exists on https only
        if (crypto.randomUUID) return crypto.randomUUID();
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
        return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
    }

    /*
     * One key for the same goods until they are ordered, so an answer lost on the way never makes a second order. After some
     * hours it is a new order: the shop may have closed the first one long ago.
     */
    function keyFor(basket, items) {
        const goods = JSON.stringify(items);
        let kept = null;
        try { kept = JSON.parse(session.get(`${KEY}-${basket.source}`)); } catch { /* a new one */ }
        if (kept?.goods === goods && typeof kept.key === 'string' && Math.abs(Date.now() - kept.at) < KEY_LIVES) return kept.key;
        const key = uuid();
        session.set(`${KEY}-${basket.source}`, JSON.stringify({ key, goods, at: Date.now() }));
        return key;
    }

    function clearErrors(form) {
        form.querySelectorAll('[data-shop-error]').forEach((place) => { place.textContent = ''; });
        form.querySelectorAll('[aria-invalid]').forEach((field) => field.removeAttribute('aria-invalid'));
    }

    function showErrors(form, basket, errors) {
        let first = null;
        const rest = [];
        for (const [name, message] of Object.entries(errors)) {
            const place = [...form.querySelectorAll(`[data-shop-error="${CSS.escape(name)}"]`)].find((element) => !element.closest('[hidden]'));
            if (!place) {
                rest.push(message);
                continue;
            }
            place.textContent = message;
            const field = form.querySelector(`[aria-describedby~="${CSS.escape(place.id)}"]`);
            field?.setAttribute('aria-invalid', 'true');
            if (field && (!first || field.compareDocumentPosition(first) & Node.DOCUMENT_POSITION_FOLLOWING)) first = field;
        }
        say(rest.join(' '), basket);
        first?.focus();
    }

    async function order(form) {
        const basket = form.dataset.shopForm === 'quick' ? quick : cart;
        const button = form.querySelector('[type="submit"]');
        if (form.dataset.shopBusy) return;
        form.dataset.shopBusy = '1';
        const label = button.textContent;
        button.textContent = text.sending;
        button.setAttribute('aria-disabled', 'true');
        const done = () => {
            delete form.dataset.shopBusy;
            button.textContent = label;
            button.removeAttribute('aria-disabled');
        };
        clearErrors(form);
        clearTimeout(basket.timer);
        if (!basket.quote) {
            const shown = basket.shown;
            await refresh(basket);
            // the buyer changed the quantity, but not the prices or the goods: those they see first and press again
            if (basket.quote?.items.length && (basket.quote.gone.length || basket.quote.items.some((item) => shown?.get(item.id) !== item.price))) {
                done();
                say(text.changed, basket);
                return;
            }
        }
        const items = basket.read();
        if (!basket.quote || !items.length) {
            done();
            return;
        }
        say('', basket);
        const method = methodOf(form);
        const group = [...form.querySelectorAll('[data-shop-method]')].find((element) => element.dataset.shopMethod === method);
        const value = (name) => form.elements.namedItem(name)?.value ?? '';
        const answer = await send(config.orders, {
            key: keyFor(basket, items),
            source: basket.source,
            items,
            total: basket.quote.total,
            name: value('name'),
            phone: value('phone'),
            email: value('email'),
            comment: value('comment'),
            _gotcha: value('_gotcha'),
            _bot_check: value('_bot_check'),
            accept: form.elements.namedItem('accept')?.checked ?? false,
            terms_shown: Boolean(form.elements.namedItem('terms_shown')),
            delivery_method: method,
            payment_method: value('payment_method') || null,
            delivery: Object.fromEntries([...(group?.querySelectorAll('input[name], select[name], textarea[name]') ?? [])].map((field) => [field.name, field.value])),
        }).catch(() => null);
        done();
        // an answer of the check for robots is good for one call
        if (answer?.status !== 201) form.dispatchEvent(new CustomEvent('hata-bot-check-reset', { bubbles: true }));

        if (answer?.status === 201) {
            session.remove(`${KEY}-${basket.source}`);
            if (answer.body.purchase) local.set(`${KEY}-purchase`, JSON.stringify({ at: Date.now(), data: answer.body.purchase }));
            // what was added while the order was on its way stays
            const ordered = new Map(items.map((item) => [item.id, item.qty]));
            basket.write(basket.read().map((item) => ({ id: item.id, qty: item.qty - (ordered.get(item.id) ?? 0) })).filter((item) => item.qty > 0));
            document.dispatchEvent(new CustomEvent('shop:placed', { detail: { source: basket.source, url: answer.body.url } }));
            location.assign(answer.body.url);
        } else if (answer?.status === 409) {
            show(basket, answer.body.quote);
            say(answer.body.message, basket);
        } else if (answer?.status === 422) {
            showErrors(form, basket, answer.body.errors ?? {});
        } else {
            say(answer?.body.message && answer.status === 429 ? answer.body.message : text.failed, basket);
        }
    }

    document.addEventListener('submit', (event) => {
        if (event.target.matches('[data-shop-form]')) {
            event.preventDefault();
            order(event.target);
        }
    });

    document.addEventListener('input', (event) => {
        const field = event.target;
        if (!field.form?.matches('[data-shop-form]') || !field.hasAttribute('aria-invalid')) return;
        field.removeAttribute('aria-invalid');
        const error = document.getElementById(field.getAttribute('aria-describedby'));
        if (error) error.textContent = '';
    });

    /* Suggestions while the buyer types: arrows move, Enter picks, Escape closes; anything may be typed instead. */

    function combobox(input) {
        const group = input.closest('[data-shop-method]') ?? input.form;
        const list = document.createElement('ul');
        let options = [];
        let active = -1;
        let turn = 0;
        let timer;
        list.className = 'shop-options';
        list.id = `${input.id}-options`;
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', input.labels?.[0]?.textContent.trim() ?? '');
        list.hidden = true;
        input.after(list);
        for (const [name, value] of [['role', 'combobox'], ['aria-autocomplete', 'list'], ['aria-expanded', 'false'], ['aria-controls', list.id]]) input.setAttribute(name, value);

        const fields = () => [...group.querySelectorAll('[data-shop-suggest]')];
        const toggle = (open) => {
            list.hidden = !open;
            input.setAttribute('aria-expanded', String(open));
            if (!open) {
                active = -1;
                input.removeAttribute('aria-activedescendant');
            }
        };
        const mark = (index) => {
            active = (index + options.length) % options.length;
            [...list.children].forEach((item, place) => item.setAttribute('aria-selected', String(place === active)));
            input.setAttribute('aria-activedescendant', list.children[active].id);
            list.children[active].scrollIntoView({ block: 'nearest' });
        };
        // a branch chosen from the list of another city is no longer right; one typed by hand is the buyer's own
        const forget = () => {
            if (!input.dataset.shopRef) return;
            delete input.dataset.shopRef;
            fields().slice(fields().indexOf(input) + 1).forEach((field) => {
                if ('shopPicked' in field.dataset) field.value = '';
                delete field.dataset.shopPicked;
                delete field.dataset.shopRef;
            });
        };
        const pick = (index) => {
            forget();
            input.value = options[index].label;
            input.dataset.shopPicked = '';
            if (options[index].ref) input.dataset.shopRef = options[index].ref;
            turn++;
            toggle(false);
        };
        const search = async () => {
            const mine = ++turn;
            const query = new URLSearchParams({ q: input.value.trim() });
            fields().forEach((field) => { if (field !== input && field.dataset.shopRef) query.append(`refs[${field.dataset.shopSuggest.split('/')[1]}]`, field.dataset.shopRef); });
            const answer = await fetch(`${config.delivery}/${input.dataset.shopSuggest}?${query}`, { headers: { Accept: 'application/json' } }).then((response) => response.json()).catch(() => ({}));
            if (mine !== turn || document.activeElement !== input) return;
            options = answer.options ?? [];
            list.replaceChildren(...options.map((option, index) => {
                const item = document.createElement('li');
                item.id = `${list.id}-${index}`;
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', 'false');
                item.textContent = option.label;
                return item;
            }));
            active = -1;
            input.removeAttribute('aria-activedescendant');
            toggle(options.length > 0);
        };

        input.addEventListener('input', () => {
            forget();
            delete input.dataset.shopPicked;
            clearTimeout(timer);
            timer = setTimeout(search, 250);
        });
        // a city is chosen: its branches are shown before anything is typed
        input.addEventListener('focus', () => { if (!input.value && fields().some((field) => field !== input && field.dataset.shopRef)) search(); });
        input.addEventListener('blur', () => {
            clearTimeout(timer);
            turn++;
            toggle(false);
        });
        input.addEventListener('keydown', (event) => {
            if (list.hidden) return;
            if (event.key === 'ArrowDown') mark(active + 1);
            else if (event.key === 'ArrowUp') mark(active < 0 ? options.length - 1 : active - 1);
            else if (event.key === 'Enter' && active >= 0) pick(active);
            else if (event.key === 'Escape') toggle(false);
            else return;
            event.preventDefault();
            event.stopPropagation();
        });
        // before the blur that a click makes
        list.addEventListener('pointerdown', (event) => event.preventDefault());
        list.addEventListener('mousedown', (event) => event.preventDefault());
        list.addEventListener('click', (event) => {
            const index = [...list.children].indexOf(event.target.closest('li'));
            if (index >= 0) pick(index);
        });
    }

    function start() {
        document.querySelectorAll('[data-shop-form], [data-shop-details]').forEach(chooseMethod);
        document.querySelectorAll('[data-shop-suggest]').forEach(combobox);
        document.querySelectorAll('[data-shop-peek]').forEach(watch);
        count();
        purchased();
        document.querySelectorAll('[data-shop-view]').forEach((element) => track('view_item', JSON.parse(element.textContent)));
        refresh(cart);
        if (cart.read().length) fillIn(document.querySelector('[data-shop-form]:not([data-shop-form="quick"])'));
    }

    window.addEventListener('storage', (event) => {
        if (event.key === KEY || event.key === null) {
            local.forget(KEY);
            count();
            refresh(cart);
        }
    });
    // back from the thank-you page: the page is as it was left, the cart is not
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            local.forget(KEY);
            dialog()?.close();
            unpeek();
            count();
            refresh(cart);
        }
    });

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
