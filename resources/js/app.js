// Global entry: sound (unlock on first tap, mute button), settings dialog, mode-select sounds.
// Page-specific modules load from their own views.

import { audio } from './audio/audio.js';
import { applyBackground, getSettings, updateSettings } from './settings.js';

// Browsers allow sound only after a user gesture: start audio on the first tap/click/key.
const unlock = () => audio.unlock();
window.addEventListener('pointerdown', unlock, { once: true, capture: true });
window.addEventListener('keydown', unlock, { once: true, capture: true });

function initMuteButton() {
    const button = document.querySelector('[data-qz-mute]');
    if (!button) return;
    const render = () => {
        const muted = getSettings().muted;
        button.setAttribute('aria-pressed', String(muted));
        button.setAttribute('aria-label', muted ? 'Turn sound on' : 'Mute all sound');
        button.querySelector('[data-qz-sound-waves]').toggleAttribute('hidden', muted);
        button.querySelector('[data-qz-sound-off]').toggleAttribute('hidden', !muted);
    };
    button.addEventListener('click', () => {
        audio.unlock();
        updateSettings({ muted: !getSettings().muted });
    });
    window.addEventListener('qz:settings', render);
    render();
}

function initSettingsDialog() {
    const dialog = document.querySelector('[data-qz-settings]');
    if (!dialog) return;

    const render = () => {
        const settings = getSettings();
        dialog.querySelectorAll('[data-qz-bg]').forEach((button) => {
            const selected = button.dataset.qzBg === settings.background;
            button.classList.toggle('is-selected', selected);
            button.setAttribute('aria-checked', String(selected));
        });
        dialog.querySelectorAll('[data-qz-audio-toggle]').forEach((button) => {
            button.setAttribute('aria-pressed', String(settings.audio[button.dataset.qzAudioToggle].on));
        });
        dialog.querySelectorAll('[data-qz-audio-volume]').forEach((input) => {
            input.value = Math.round(settings.audio[input.dataset.qzAudioVolume].volume * 100);
        });
    };

    document.querySelectorAll('[data-qz-open-settings]').forEach((button) =>
        button.addEventListener('click', () => {
            render();
            dialog.showModal();
        }),
    );
    dialog.querySelector('[data-qz-close-settings]')?.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (e) => {
        if (e.target === dialog) dialog.close(); // click on the backdrop
    });

    dialog.querySelectorAll('[data-qz-bg]').forEach((button) =>
        button.addEventListener('click', () => {
            const choice = button.dataset.qzBg;
            updateSettings({ background: choice });
            if (choice !== 'random') applyBackground(choice);
            render();
        }),
    );

    dialog.querySelectorAll('[data-qz-audio-toggle]').forEach((button) =>
        button.addEventListener('click', () => {
            const channel = button.dataset.qzAudioToggle;
            const on = !getSettings().audio[channel].on;
            updateSettings({ muted: on ? false : getSettings().muted, audio: { [channel]: { on } } });
            render();
            if (on && channel === 'sfx') audio.sfx('select');
            if (on && channel === 'voice') audio.say('Just breathe.');
        }),
    );

    dialog.querySelectorAll('[data-qz-audio-volume]').forEach((input) => {
        input.addEventListener('input', () => {
            updateSettings({ audio: { [input.dataset.qzAudioVolume]: { volume: Number(input.value) / 100 } } });
        });
        input.addEventListener('change', () => {
            if (input.dataset.qzAudioVolume === 'sfx') audio.sfx('select');
        });
    });
}

// Mode / level cards: a soft chime, then go.
function initModeSounds() {
    document.querySelectorAll('a[data-qz-mode]').forEach((link) =>
        link.addEventListener('click', (e) => {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
            e.preventDefault();
            audio.unlock();
            audio.sfx('mode');
            setTimeout(() => (window.location.href = link.href), 180);
        }),
    );

    window.addEventListener('qz:spin-to-begin', () => {
        audio.unlock();
        audio.sfx('begin');
    });
}

if (window.QZ) window.QZ.audio = audio; // handy for debugging in the console

// Close the account menu when clicking elsewhere.
document.addEventListener('click', (e) => {
    document.querySelectorAll('details[data-qz-user-menu][open]').forEach((menu) => {
        if (!menu.contains(e.target)) menu.removeAttribute('open');
    });
});

// Times from the server (UTC) shown in the player's own time zone: <time data-qz-local-time datetime="...">.
function initLocalTimes() {
    const format = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });
    document.querySelectorAll('time[data-qz-local-time]').forEach((el) => {
        const date = new Date(el.getAttribute('datetime'));
        if (!Number.isNaN(date.getTime())) el.textContent = format.format(date);
    });
    // Admin forms: tell the server which time zone typed dates are in.
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    document.querySelectorAll('input[data-qz-timezone]').forEach((input) => (input.value = zone));
    document.querySelectorAll('[data-qz-timezone-label]').forEach((el) => (el.textContent = zone));
}

initMuteButton();
initSettingsDialog();
initModeSounds();
initLocalTimes();

// Realtime (Pusher) only for logged-in players; loaded as its own chunk.
if (window.QZ?.realtime) import('./live.js');
