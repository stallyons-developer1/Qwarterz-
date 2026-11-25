// Invite friends dialog (<x-invite-dialog />): SMS link, share sheet, copy link.

import { toast } from './toast.js';

export function initInvite() {
    const invite = document.querySelector('[data-qz-invite]');
    if (!invite) return;

    document.querySelectorAll('[data-qz-open-invite]').forEach((b) => b.addEventListener('click', () => invite.showModal()));
    invite.querySelector('[data-qz-close-invite]').addEventListener('click', () => invite.close());

    const share = invite.querySelector('[data-qz-share]');
    if (navigator.share) {
        share.hidden = false;
        share.addEventListener('click', () => navigator.share({ text: share.dataset.text, url: share.dataset.url }).catch(() => {}));
    }

    invite.querySelector('[data-qz-copy]').addEventListener('click', async (e) => {
        const url = e.currentTarget.dataset.url;
        try {
            await navigator.clipboard.writeText(url);
            toast('Link copied.');
        } catch {
            toast(url, { ms: 10000 });
        }
    });
}
