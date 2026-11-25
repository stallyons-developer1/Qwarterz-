// Small pop-up notes in the corner ("Jay declined", "New message from ...").

export function toast(text, { href = null, ms = 5000 } = {}) {
    const box = document.querySelector('[data-qz-toasts]');
    if (!box) return;
    const el = document.createElement(href ? 'a' : 'div');
    el.className = 'qz-toast';
    el.textContent = text;
    if (href) el.href = href;
    box.append(el);
    setTimeout(() => {
        el.classList.add('is-leaving');
        setTimeout(() => el.remove(), 400);
    }, ms);
}

export const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/** JSON POST helper. Resolves with the JSON body; rejects with the server's message. */
export async function postJson(url, body = {}, { keepalive = false } = {}) {
    let response;
    try {
        response = await fetch(url, {
            method: 'POST',
            keepalive,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
            body: JSON.stringify(body),
        });
    } catch {
        throw new Error('No connection. Please try again.');
    }
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message ?? 'Something went wrong. Please try again.');
    return data;
}

export async function getJson(url) {
    const response = await fetch(url, { headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error('Could not load.');
    return response.json();
}
