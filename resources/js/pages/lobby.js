// Multiplayer lobby: online players (presence channel "online"), challenge, invite friends.

import { audio } from '../audio/audio.js';
import { postJson, toast } from '../ui/toast.js';

const root = document.querySelector('[data-qz-lobby]');

if (root) {
    const me = window.QZ.realtime?.userId;
    const list = root.querySelector('[data-qz-online-list]');
    const empty = root.querySelector('[data-qz-online-empty]');
    const count = root.querySelector('[data-qz-online-count]');
    const level = root.querySelector('[data-qz-level]');
    const waiting = root.querySelector('[data-qz-waiting]');
    const messagesUrl = root.dataset.messagesUrl;
    let pending = null;
    let countdown = null;

    if (!window.QZ.realtime) {
        empty.textContent = 'Live play is not available right now. Please try again later.';
    }

    const avatar = (player) => {
        const span = document.createElement('span');
        span.className = 'qz-avatar size-10 text-base';
        if (player.avatar) {
            const img = document.createElement('img');
            img.src = player.avatar;
            img.alt = '';
            span.append(img);
        } else {
            span.textContent = (player.name ?? '?').slice(0, 1).toUpperCase();
        }
        return span;
    };

    const render = (members) => {
        const others = members.filter((m) => m.id !== me).sort((a, b) => a.name.localeCompare(b.name));
        count.textContent = `(${others.length})`;
        list.querySelectorAll('.qz-player-row').forEach((row) => row.remove());
        empty.hidden = others.length > 0;
        empty.textContent = 'Nobody else is online right now. Invite a friend!';

        for (const player of others) {
            const row = document.createElement('div');
            row.className = 'qz-player-row';
            const name = document.createElement('span');
            name.className = 'min-w-0 flex-1 truncate font-bold';
            name.textContent = player.name + (player.country ? ` · ${player.country}` : '');
            row.append(avatar(player), name);

            if (messagesUrl) {
                const msg = document.createElement('a');
                msg.className = 'qz-btn-ghost px-3 py-1.5 text-sm';
                msg.href = `${messagesUrl}/${player.id}`;
                msg.textContent = 'Message';
                row.append(msg);
            }
            const challenge = document.createElement('button');
            challenge.type = 'button';
            challenge.className = 'qz-btn px-4 py-1.5 text-sm';
            challenge.textContent = 'Challenge';
            challenge.disabled = pending !== null;
            challenge.addEventListener('click', () => sendChallenge(player));
            row.append(challenge);
            list.append(row);
        }
    };

    const setWaiting = (text) => {
        waiting.classList.toggle('hidden', !text);
        waiting.querySelector('[data-qz-waiting-text]').textContent = text ?? '';
        root.querySelectorAll('[data-qz-online-list] button').forEach((b) => (b.disabled = Boolean(text)));
    };

    const stopWaiting = (message) => {
        clearInterval(countdown);
        pending = null;
        setWaiting(null);
        if (message) toast(message);
        render(window.QZ.onlineMembers ?? []);
    };

    async function sendChallenge(player) {
        audio.sfx('select');
        try {
            const data = await postJson(root.dataset.challengeUrl, { opponent_id: player.id, level: level.value });
            pending = { ...data, name: player.name };
            const tick = () => {
                const left = Math.max(0, Math.round((pending.expiresAt - Date.now()) / 1000));
                setWaiting(`Waiting for ${player.name} to accept… ${left}s`);
                if (left <= 0) stopWaiting(`${player.name} didn't answer.`);
            };
            countdown = setInterval(tick, 500);
            tick();
        } catch (error) {
            toast(error.message);
        }
    }

    root.querySelector('[data-qz-cancel]').addEventListener('click', () => {
        if (!pending) return;
        postJson(pending.cancelUrl).catch(() => {});
        stopWaiting('Challenge cancelled.');
    });

    window.addEventListener('qz:online', (e) => render(e.detail));
    if (window.QZ.onlineMembers) render(window.QZ.onlineMembers);

    window.addEventListener('qz:challenge', (e) => {
        const c = e.detail;
        if (!pending || c.battleId !== pending.battleId) return;
        if (c.status === 'declined') stopWaiting(`${pending.name} declined.`);
        if (c.status === 'expired' || c.status === 'cancelled') stopWaiting();
        // "active" → live.js takes the host to the battle page
    });
}

// Invite friends dialog (any page that includes it)
const invite = document.querySelector('[data-qz-invite]');
if (invite) {
    document.querySelectorAll('[data-qz-open-invite]').forEach((b) => b.addEventListener('click', () => invite.showModal()));
    invite.querySelector('[data-qz-close-invite]').addEventListener('click', () => invite.close());
    const share = invite.querySelector('[data-qz-share]');
    if (navigator.share) {
        share.hidden = false;
        share.addEventListener('click', () => navigator.share({ text: share.dataset.text, url: share.dataset.url }).catch(() => {}));
    }
    invite.querySelector('[data-qz-copy]').addEventListener('click', async (e) => {
        try {
            await navigator.clipboard.writeText(e.currentTarget.dataset.url);
            toast('Link copied.');
        } catch {
            toast(e.currentTarget.dataset.url, { ms: 10000 });
        }
    });
}
