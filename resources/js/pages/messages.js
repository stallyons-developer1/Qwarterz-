// One conversation: show the thread, send messages, and add new ones live (event qz:dm from live.js).

import { reportButton } from '../ui/report.js';
import { postJson, toast } from '../ui/toast.js';

const root = document.querySelector('[data-qz-thread]');

if (root) {
    const me = Number(root.dataset.me);
    const other = Number(root.dataset.qzThread);
    const box = root.querySelector('[data-qz-chat]');

    const add = (m) => {
        if (box.querySelector(`[data-id="${m.id}"]`)) return;
        const line = document.createElement('div');
        line.className = `qz-chat-line${m.senderId === me ? ' is-mine' : ''}`;
        line.dataset.id = m.id;
        line.textContent = m.body;
        if (m.senderId !== me) line.append(reportButton(m.id));
        box.append(line);
        box.scrollTop = box.scrollHeight;
    };

    JSON.parse(document.getElementById('qz-thread').textContent).forEach(add);

    window.addEventListener('qz:dm', (e) => {
        if (e.detail.senderId === other) add(e.detail);
    });

    const form = root.querySelector('[data-qz-chat-form]');
    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const input = form.querySelector('input');
        const body = input.value.trim();
        if (!body) return;
        input.value = '';
        try {
            add(await postJson(root.dataset.sendUrl, { body }));
        } catch (error) {
            toast(error.message);
            input.value = body;
        }
    });
}
