// "Report" on someone else's chat line or direct message (reviewed in Admin → Reports).

import { postJson, toast } from './toast.js';

export function reportButton(messageId) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'qz-chat-report';
    button.textContent = 'Report';
    button.setAttribute('aria-label', 'Report this message');
    button.addEventListener('click', async () => {
        const reason = window.prompt('Report this message to the Qwarterz team? You can say what is wrong (optional).', '');
        if (reason === null) return;
        button.disabled = true;
        try {
            const data = await postJson(`${window.QZ?.base ?? ''}/messages/${messageId}/report`, { reason: reason.trim() || null });
            button.textContent = 'Reported';
            toast(data.message);
        } catch (error) {
            button.disabled = false;
            toast(error.message);
        }
    });
    return button;
}
