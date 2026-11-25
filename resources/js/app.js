// Global entry: settings dialog (background picker). Page-specific modules load from their own views.

import { applyBackground, getSettings, updateSettings } from './settings.js';

function initSettingsDialog() {
    const dialog = document.querySelector('[data-qz-settings]');
    if (!dialog) return;

    const render = () => {
        const { background } = getSettings();
        dialog.querySelectorAll('[data-qz-bg]').forEach((button) => {
            const selected = button.dataset.qzBg === background;
            button.classList.toggle('is-selected', selected);
            button.setAttribute('aria-checked', String(selected));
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
}

initSettingsDialog();
