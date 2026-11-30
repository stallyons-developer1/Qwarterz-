// Realtime for logged-in players (loaded only when window.QZ.realtime is set):
//   - private channel "user.{id}": duel challenges and direct messages
//   - presence channel "online": who is on the site (Multiplayer lobby)
// Pages listen to window events: qz:echo-ready, qz:online, qz:challenge, qz:dm.

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { audio } from './audio/audio.js';
import { csrfToken, postJson, toast } from './ui/toast.js';

const cfg = window.QZ.realtime;

window.Pusher = Pusher;
const options = {
    broadcaster: 'pusher',
    key: cfg.key,
    cluster: cfg.cluster,
    forceTLS: cfg.tls,
    authEndpoint: `${window.QZ.base ?? ''}/broadcasting/auth`,
    auth: { headers: { 'X-CSRF-TOKEN': csrfToken() } },
};
if (cfg.host) {
    Object.assign(options, { wsHost: cfg.host, wsPort: cfg.port, wssPort: cfg.port, enabledTransports: ['ws', 'wss'] });
}

const echo = new Echo(options);
window.QZ.echo = echo;
window.dispatchEvent(new CustomEvent('qz:echo-ready', { detail: echo }));

// ---------------------------------------------------------------------------
// Who is online
// ---------------------------------------------------------------------------

if (cfg.online) {
    let members = [];
    const publish = () => {
        window.QZ.onlineMembers = members;
        window.dispatchEvent(new CustomEvent('qz:online', { detail: members }));
    };
    echo.join(`online.${cfg.edition}`)
        .here((list) => {
            members = list;
            publish();
        })
        .joining((user) => {
            members = [...members.filter((m) => m.id !== user.id), user];
            publish();
        })
        .leaving((user) => {
            members = members.filter((m) => m.id !== user.id);
            publish();
        });
}

// ---------------------------------------------------------------------------
// Challenges + direct messages
// ---------------------------------------------------------------------------

const dialog = document.querySelector('[data-qz-challenge]');
let incoming = null;
let timer = null;

function closeIncoming() {
    clearInterval(timer);
    incoming = null;
    if (dialog?.open) dialog.close();
}

function showIncoming(challenge) {
    if (!dialog) return;
    incoming = challenge;
    const avatar = dialog.querySelector('[data-qz-challenge-avatar]');
    avatar.innerHTML = '';
    if (challenge.host.avatar) {
        const img = document.createElement('img');
        img.src = challenge.host.avatar;
        img.alt = '';
        avatar.append(img);
    } else {
        avatar.textContent = (challenge.host.name ?? '?').slice(0, 1).toUpperCase();
    }
    dialog.querySelector('[data-qz-challenge-title]').textContent = `${challenge.host.name} challenges you · ${challenge.levelName}`;
    const tick = () => {
        const left = Math.max(0, Math.round((challenge.expiresAt - Date.now()) / 1000));
        dialog.querySelector('[data-qz-challenge-timer]').textContent = `Expires in ${left}s`;
        if (left <= 0) closeIncoming();
    };
    clearInterval(timer);
    timer = setInterval(tick, 500);
    tick();
    if (!dialog.open) dialog.showModal();
    audio.sfx('mode');
}

dialog?.querySelector('[data-qz-challenge-accept]').addEventListener('click', async () => {
    if (!incoming) return;
    const { acceptUrl } = incoming;
    try {
        const { url } = await postJson(acceptUrl);
        window.location.href = url;
    } catch (error) {
        toast(error.message);
        closeIncoming();
    }
});

dialog?.querySelector('[data-qz-challenge-decline]').addEventListener('click', () => {
    if (!incoming) return;
    postJson(incoming.declineUrl).catch(() => {});
    closeIncoming();
});

echo.private(`user.${cfg.userId}`)
    .listen('.challenge', (challenge) => {
        window.dispatchEvent(new CustomEvent('qz:challenge', { detail: challenge }));
        const iAmHost = challenge.host.id === cfg.userId;

        if (challenge.status === 'pending' && !iAmHost) {
            showIncoming(challenge);
            return;
        }
        if (incoming?.battleId === challenge.battleId) closeIncoming();

        if (challenge.status === 'active' && iAmHost) {
            window.location.href = challenge.url;
        } else if (iAmHost && challenge.status === 'declined') {
            toast('Your challenge was declined.');
        } else if (iAmHost && challenge.status === 'expired') {
            toast('Your challenge expired.');
        }
    })
    .listen('.message', (message) => {
        window.dispatchEvent(new CustomEvent('qz:dm', { detail: message }));
        if (!document.querySelector(`[data-qz-thread="${message.senderId}"]`)) {
            toast(`New message from ${message.senderName}`, { href: `${window.QZ.base ?? ''}/messages/${message.senderId}` });
            audio.sfx('select');
        }
    });
