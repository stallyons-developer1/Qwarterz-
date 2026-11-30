// Dash Contest board page: the board (seed) is revealed only when the player presses Start;
// the server starts the clock then. The board itself is the Solo PlayController with hooks.

import { postJson } from '../ui/toast.js';
import { PlayController } from './play.js';

const root = document.querySelector('[data-qz-contest]');
if (root) ContestPage(root);

function ContestPage(root) {
    const config = JSON.parse(document.getElementById('qz-contest-config').textContent);
    const $ = (s) => root.querySelector(s);
    const clockOffset = config.serverNow - Date.now(); // server time = Date.now() + clockOffset
    const serverNow = () => Date.now() + clockOffset;
    const fmt = (ms) => {
        const total = Math.max(0, Math.floor(ms / 1000));
        const h = Math.floor(total / 3600);
        const m = String(Math.floor((total % 3600) / 60)).padStart(2, '0');
        const s = String(total % 60).padStart(2, '0');
        return h > 0 ? `${h}:${m}:${s}` : `${m}:${s}`;
    };

    let controller = null;
    let submitted = false;

    // Time left in the contest window
    const windowEl = $('[data-qz-window-left]');
    const windowTimer = setInterval(() => {
        const left = config.endsAt - serverNow();
        if (windowEl) windowEl.textContent = fmt(left);
        if (left <= 0) {
            clearInterval(windowTimer);
            if (controller && !submitted) {
                controller.stop();
                controller.hint('The contest window has closed.');
            }
        }
    }, 500);

    const startButton = $('[data-qz-contest-start]');
    const errorEl = $('[data-qz-contest-error]');
    const showError = (message) => {
        errorEl.textContent = message;
        errorEl.hidden = false;
    };

    function begin(seed, startedAt) {
        $('[data-qz-board-placeholder]')?.remove();
        controller = new PlayController(root, { level: config.level, seed, loggedIn: false }, {
            onWin: (game, log) => submit(log, false),
            onGiveUp: () => $('[data-qz-confirm-giveup]').showModal(),
        });
        controller.start({ offsetMs: Math.max(0, serverNow() - startedAt) });
        $('[data-qz-swap]').disabled = false;
        $('[data-qz-giveup]').disabled = false;
    }

    startButton.addEventListener('click', async () => {
        startButton.disabled = true;
        errorEl.hidden = true;
        if (config.game) {
            begin(config.game.seed, config.game.startedAt);
            return;
        }
        try {
            const data = await postJson(config.startUrl);
            begin(data.seed, data.startedAt - (data.serverNow - serverNow()));
        } catch (error) {
            startButton.disabled = false;
            showError(error.message);
        }
    });

    $('[data-qz-giveup-confirm]').addEventListener('click', () => {
        $('[data-qz-confirm-giveup]').close();
        controller.stop();
        submit(controller.log, true);
    });

    async function submit(log, gaveUp) {
        if (submitted) return;
        submitted = true;
        const dialog = $('[data-qz-contest-result]');
        const state = $('[data-qz-result-state]');
        state.dataset.state = 'checking';
        $('[data-qz-result-title]').textContent = gaveUp ? `Game ${config.number}: you gave up` : `Game ${config.number} solved!`;
        setTimeout(() => dialog.showModal(), gaveUp ? 0 : 700);

        try {
            const data = await postJson(config.resultUrl, { moves: log, gaveUp });
            $('[data-qz-result-time]').textContent = data.timeMs ? fmt(data.timeMs) : '—';
            $('[data-qz-result-moves]').textContent = data.moves;
            $('[data-qz-result-points]').textContent = data.points.toLocaleString();
            $('[data-qz-result-note]').textContent = data.solved
                ? 'Result checked and saved.'
                : data.status === 'rejected'
                  ? `This board does not count: ${data.rejection}.`
                  : 'Saved. This board counts as not solved.';
            state.dataset.state = data.status === 'rejected' ? 'error' : 'saved';
            if (data.status === 'rejected') $('[data-qz-result-error]').textContent = `This board does not count: ${data.rejection}.`;
            const t = data.totals;
            $('[data-qz-result-totals]').textContent =
                `So far: ${t.solved} of ${config.games} solved · total time ${fmt(t.timeMs)} · ${t.points.toLocaleString()} points.`;
            $('[data-qz-result-next]')?.removeAttribute('hidden');
        } catch (error) {
            state.dataset.state = 'error';
            $('[data-qz-result-error]').textContent = error.message;
        }
    }
}
