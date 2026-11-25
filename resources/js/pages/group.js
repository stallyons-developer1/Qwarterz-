// Group lobby: open rooms (refreshed every few seconds), create a room, join a room.

import { audio } from '../audio/audio.js';
import { initInvite } from '../ui/invite.js';
import { getJson, postJson, toast } from '../ui/toast.js';

const root = document.querySelector('[data-qz-group-lobby]');

if (root) {
    const list = root.querySelector('[data-qz-rooms]');
    const empty = root.querySelector('[data-qz-rooms-empty]');

    const render = (rooms) => {
        list.querySelectorAll('.qz-player-row').forEach((row) => row.remove());
        empty.hidden = rooms.length > 0;
        for (const room of rooms) {
            const row = document.createElement('div');
            row.className = 'qz-player-row';
            const info = document.createElement('span');
            info.className = 'min-w-0 flex-1';
            const title = document.createElement('span');
            title.className = 'block truncate font-bold';
            title.textContent = `${room.host}'s group · ${room.level}`;
            const sub = document.createElement('span');
            sub.className = 'block text-xs text-slate-400';
            sub.textContent = `${room.players} of ${room.maxPlayers} players`;
            info.append(title, sub);
            const join = document.createElement('button');
            join.type = 'button';
            join.className = 'qz-btn px-4 py-1.5 text-sm';
            join.textContent = room.players >= room.maxPlayers ? 'Full' : 'Join';
            join.disabled = room.players >= room.maxPlayers;
            join.addEventListener('click', async () => {
                audio.sfx('mode');
                try {
                    const { url } = await postJson(room.joinUrl);
                    window.location.href = url;
                } catch (error) {
                    toast(error.message);
                }
            });
            row.append(info, join);
            list.append(row);
        }
    };

    render(JSON.parse(document.getElementById('qz-rooms').textContent));
    setInterval(async () => {
        try {
            render(await getJson(root.dataset.roomsUrl));
        } catch {
            /* keep the old list */
        }
    }, 4000);

    root.querySelector('[data-qz-create-group]').addEventListener('submit', async (e) => {
        e.preventDefault();
        const form = new FormData(e.currentTarget);
        audio.sfx('mode');
        try {
            const { url } = await postJson(root.dataset.createUrl, {
                level: form.get('level'),
                max_players: Number(form.get('max_players')),
            });
            window.location.href = url;
        } catch (error) {
            toast(error.message);
        }
    });

    initInvite();
}
