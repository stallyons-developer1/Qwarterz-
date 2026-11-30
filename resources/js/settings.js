// Player settings (sound + background). Kept in the browser; for logged-in players also saved
// to the account (window.QZ.settingsUrl) so they follow the player to other devices.

const KEY = 'qz.settings';

export const DEFAULT_SETTINGS = {
    background: 'random',
    muted: false,
    audio: {
        music: { on: true, volume: 0.5 },
        sfx: { on: true, volume: 0.7 },
        voice: { on: true, volume: 0.7 },
    },
};

function readLocal() {
    try {
        return JSON.parse(window.localStorage.getItem(KEY) || '{}');
    } catch {
        return {};
    }
}

function merge(base, extra) {
    const out = structuredClone(base);
    if (!extra || typeof extra !== 'object') return out;
    if (typeof extra.background === 'string') out.background = extra.background;
    if (typeof extra.muted === 'boolean') out.muted = extra.muted;
    for (const channel of Object.keys(out.audio)) {
        const value = extra.audio?.[channel];
        if (!value) continue;
        if (typeof value.on === 'boolean') out.audio[channel].on = value.on;
        if (typeof value.volume === 'number') out.audio[channel].volume = Math.min(1, Math.max(0, value.volume));
    }
    return out;
}

let current = merge(merge(DEFAULT_SETTINGS, readLocal()), window.QZ?.serverSettings);
let saveTimer = null;

export function getSettings() {
    return current;
}

/** Changes settings, stores them and tells the page (event "qz:settings"). */
export function updateSettings(change) {
    current = merge(current, change);
    try {
        window.localStorage.setItem(KEY, JSON.stringify(current));
    } catch {
        /* storage blocked: settings last for this page only */
    }
    window.dispatchEvent(new CustomEvent('qz:settings', { detail: current }));

    const url = window.QZ?.settingsUrl;
    if (url) {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(() => {
            fetch(url, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body: JSON.stringify({ settings: current }),
            }).catch(() => {});
        }, 600);
    }
}

/** Shows a space background: a key from window.QZ.backgrounds (key → image URL), or "random". */
export function applyBackground(choice) {
    const urls = window.QZ?.backgrounds ?? {};
    const keys = Object.keys(urls);
    if (!keys.length) return;
    const key = keys.includes(choice) ? choice : keys[Math.floor(Math.random() * keys.length)];
    document.documentElement.style.setProperty('--qz-bg', `url("${urls[key]}")`);
    document.documentElement.dataset.bg = key;
}
