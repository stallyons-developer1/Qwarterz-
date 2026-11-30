// Battle page (Multiplayer duel and Group): same board for everyone, live scoreboard, chat,
// countdown, time cap and results. The board itself is the Solo PlayController with hooks.

import { audio } from '../audio/audio.js';
import { reportButton } from '../ui/report.js';
import { getJson, postJson, toast } from '../ui/toast.js';
import { PlayController } from './play.js';

const root = document.querySelector('[data-qz-battle]');
if (root) new BattlePage(root);

function BattlePage(root) {
    const config = JSON.parse(document.getElementById('qz-battle-config').textContent);
    const me = config.me;
    const $ = (s) => root.querySelector(s);
    let battle = config.battle;
    let clockOffset = battle.serverNow - Date.now(); // server time = Date.now() + clockOffset
    let controller = null;
    let rows = 0;
    let submitted = false;
    let submitting = false;
    let progressTimer = null;
    let resultsShown = false;
    let live = false;

    const serverNow = () => Date.now() + clockOffset;
    const myPlayer = () => battle.players.find((p) => p.id === me);
    const fmt = (ms) => {
        const total = Math.max(0, Math.floor(ms / 1000));
        return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
    };
    const note = (text) => {
        const el = $('[data-qz-stage-note]');
        el.textContent = text ?? '';
        el.classList.toggle('hidden', !text);
    };

    // ------------------------------------------------------------------
    // State from the server (realtime event or polling)
    // ------------------------------------------------------------------

    function apply(snapshot) {
        battle = snapshot;
        clockOffset = snapshot.serverNow - Date.now();
        renderScoreboard();
        window.dispatchEvent(new CustomEvent('qz:battle', { detail: battle }));

        if (battle.status === 'active' && battle.seed && !controller) {
            note(null); // clear the waiting-room text
            setupBoard();
        }
        if (battle.status === 'finished') finish();
        if (battle.status === 'cancelled') {
            note('This game was cancelled.');
            controller?.stop();
        }
        if (battle.status === 'pending') note('Waiting for your opponent to accept…');
        renderRoomControls();
    }

    // ------------------------------------------------------------------
    // Group waiting room: join / leave / start / copy link
    // ------------------------------------------------------------------

    function renderRoomControls() {
        const box = $('[data-qz-host-controls]');
        const waiting = battle.status === 'waiting';
        box.classList.toggle('hidden', !waiting);
        if (!waiting) return;

        const joined = battle.players.filter((p) => p.status === 'joined');
        const iAmIn = joined.some((p) => p.id === me);
        const iAmHost = battle.hostId === me;
        const enough = joined.length >= battle.minPlayers;
        note(
            enough
                ? `${joined.length} of ${battle.maxPlayers} players are here.${iAmHost ? ' Start when everyone is ready.' : ' Waiting for the host to start.'}`
                : `Waiting for players… ${joined.length} of at least ${battle.minPlayers}.`,
        );

        box.innerHTML = '';
        const button = (label, primary, onClick, disabled = false) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = primary ? 'qz-btn w-full' : 'qz-btn-ghost w-full';
            b.textContent = label;
            b.disabled = disabled;
            b.addEventListener('click', onClick);
            box.append(b);
            return b;
        };
        const act = (url, then) => async () => {
            audio.sfx('mode');
            try {
                const data = await postJson(url);
                then(data);
            } catch (error) {
                toast(error.message);
            }
        };

        box.className = 'mt-3 flex flex-col gap-2';
        if (!iAmIn) {
            button('Join this group', true, act(config.urls.join, () => window.location.reload()), joined.length >= battle.maxPlayers);
        } else {
            if (iAmHost) button(enough ? 'Start the game' : `Need ${battle.minPlayers - joined.length} more`, true, act(config.urls.start, (d) => d && poll()), !enough);
            button('Copy room link', false, async () => {
                try {
                    await navigator.clipboard.writeText(window.location.href);
                    toast('Room link copied. Send it to your friends!');
                } catch {
                    toast(window.location.href, { ms: 10000 });
                }
            });
            button('Leave', false, act(config.urls.leave, (d) => (window.location.href = d.url)));
        }
    }

    async function poll() {
        try {
            apply(await getJson(config.urls.state));
        } catch {
            /* try again next tick */
        }
    }

    function connect() {
        const join = (echo) => {
            echo.join(`battle.${battle.id}`)
                .listen('.battle', (s) => apply(s))
                .listen('.message', (m) => addChat(m))
                .here(() => (live = true))
                .error(() => (live = false));
        };
        if (window.QZ.echo) join(window.QZ.echo);
        else window.addEventListener('qz:echo-ready', (e) => join(e.detail), { once: true });

        // Safety net: poll often without realtime or while waiting for the result, rarely otherwise.
        setInterval(() => {
            const waitingForResult = submitted && battle.status === 'active';
            if (!live || waitingForResult || Math.random() < 0.15) poll();
        }, 2500);
    }

    // ------------------------------------------------------------------
    // Board, countdown, clock
    // ------------------------------------------------------------------

    function setupBoard() {
        $('[data-qz-board-placeholder]')?.remove();
        controller = new PlayController(root, { level: config.level, seed: battle.seed, loggedIn: false }, {
            onMove: (game, result) => {
                rows += result.matched.length;
                queueProgress(game);
            },
            onWin: (game, log) => submit(log, false),
            onGiveUp: () => $('[data-qz-confirm-giveup]').showModal(),
        });

        const mine = myPlayer();
        if (mine?.status !== 'joined') {
            // already finished (page reloaded): just show the board as it was
            controller.stop();
            submitted = true;
            return;
        }

        const startLocal = battle.startedAt - clockOffset;
        const countdown = $('[data-qz-countdown]');
        const tick = () => {
            const left = startLocal - Date.now();
            if (left > 0) {
                countdown.hidden = false;
                countdown.textContent = Math.ceil(left / 1000);
                requestAnimationFrame(tick);
                return;
            }
            countdown.textContent = 'Go!';
            setTimeout(() => (countdown.hidden = true), 700);
            controller.start({ offsetMs: Date.now() - startLocal });
            $('[data-qz-swap]').disabled = false;
            $('[data-qz-giveup]').disabled = false;
            audio.sfx('begin');
        };
        tick();
    }

    // Time left + auto-submit at the cap
    setInterval(() => {
        if (!battle.endsAt) return;
        const left = battle.endsAt - serverNow();
        $('[data-qz-time-left]').textContent = battle.status === 'active' ? fmt(left) : '--:--';
        if (battle.status === 'active' && left <= 0 && controller && !submitted) {
            controller.stop();
            note('Time is up! Checking your board…');
            submit(controller.log, true);
        }
    }, 250);

    function queueProgress(game) {
        clearTimeout(progressTimer);
        progressTimer = setTimeout(() => {
            if (submitted) return;
            postJson(config.urls.progress, { points: game.points, rows, moves: game.moves }).catch(() => {});
        }, 300);
    }

    async function submit(log, final) {
        if (submitted || submitting) return;
        submitting = true;
        clearTimeout(progressTimer);
        try {
            const data = await postJson(config.urls.result, { moves: log, final });
            submitted = true;
            controller?.stop();
            note(data.player.solved ? 'Solved! Waiting for the others…' : 'Your board is in. Waiting for the result…');
            apply(data.battle);
        } catch (error) {
            note(error.message);
            if (final) submitted = true;
        } finally {
            submitting = false;
        }
    }

    $('[data-qz-giveup-confirm]').addEventListener('click', () => {
        $('[data-qz-confirm-giveup]').close();
        controller?.stop();
        submit(controller?.log ?? [], true);
    });

    // ------------------------------------------------------------------
    // Scoreboard + results
    // ------------------------------------------------------------------

    function statusText(p) {
        if (p.solved) return `Solved · ${fmt(p.timeMs)}`;
        if (p.status === 'done') return 'Finished';
        if (p.status === 'invited') return 'Invited';
        if (p.status === 'left') return 'Left';
        return battle.status === 'active' ? 'Playing' : battle.status === 'finished' ? 'No result' : 'Ready';
    }

    function sortedPlayers() {
        return [...battle.players]
            .filter((p) => p.status !== 'left' || battle.status !== 'waiting')
            .sort((a, b) => (a.place ?? 99) - (b.place ?? 99) || b.solved - a.solved || b.points - a.points || a.moves - b.moves);
    }

    function renderScoreboard() {
        const board = $('[data-qz-scoreboard]');
        board.innerHTML = '';
        for (const p of sortedPlayers()) {
            const row = document.createElement('div');
            row.className = `qz-player-row${p.id === me ? ' is-me' : ''}`;
            row.innerHTML = `
                <span class="w-6 text-center text-sm font-black text-slate-300">${p.place ?? ''}</span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-bold"></span>
                    <span class="block text-xs text-slate-400"></span>
                </span>
                <span class="text-right">
                    <span class="block font-extrabold tabular-nums">${p.points.toLocaleString()}</span>
                    <span class="block text-xs text-slate-400">${p.rows} rows · ${p.moves} moves</span>
                </span>`;
            row.querySelector('.truncate').textContent = p.name + (p.id === me ? ' (you)' : '') + (p.id === battle.winnerId ? ' 🏆' : '');
            row.querySelector('.text-xs').textContent = statusText(p);
            board.append(row);
        }
    }

    function finish() {
        if (controller && !submitted && myPlayer()?.status === 'joined') {
            // the game ended (someone solved it or time is up): send my board for the record
            controller.stop();
            submit(controller.log, true);
        }
        controller?.stop();
        note(null);
        if (resultsShown) return;
        resultsShown = true;

        const winner = battle.players.find((p) => p.id === battle.winnerId);
        const dialog = $('[data-qz-results]');
        dialog.querySelector('[data-qz-results-title]').textContent = !winner
            ? 'It’s a draw'
            : winner.id === me
              ? 'You win! 🏆'
              : `${winner.name} wins`;
        const change = myPlayer()?.ratingChange;
        const signed = (n) => (n > 0 ? `+${n}` : `${n}`);
        dialog.querySelector('[data-qz-results-note]').textContent =
            battle.ranked && battle.mode === 'duel'
                ? change !== null && change !== undefined
                    ? `Your rating: ${signed(change)}. This duel counts for your national rank.`
                    : 'This duel counts for your national rank.'
                : '';
        const list = dialog.querySelector('[data-qz-results-list]');
        list.innerHTML = '';
        for (const p of sortedPlayers().filter((x) => x.place)) {
            const li = document.createElement('li');
            li.className = `qz-player-row${p.id === me ? ' is-me' : ''}`;
            li.innerHTML = `<span class="w-8 font-black">${p.place}.</span><span class="flex-1 truncate font-bold"></span><span class="text-sm text-slate-300"></span>`;
            li.querySelector('.flex-1').textContent = p.name;
            li.querySelector('.text-sm').textContent =
                (p.solved ? fmt(p.timeMs) : `${p.points.toLocaleString()} pts`) +
                (p.ratingChange !== null && p.ratingChange !== undefined ? ` · ${signed(p.ratingChange)}` : '');
            list.append(li);
        }
        if (winner?.id === me) audio.sfx('win');
        setTimeout(() => dialog.showModal(), 600);
    }

    // ------------------------------------------------------------------
    // Chat
    // ------------------------------------------------------------------

    const chatBox = $('[data-qz-chat]');
    function addChat(m) {
        if (chatBox.querySelector(`[data-id="${m.id}"]`)) return;
        const line = document.createElement('div');
        line.className = `qz-chat-line${m.senderId === me ? ' is-mine' : ''}`;
        line.dataset.id = m.id;
        const who = document.createElement('small');
        who.textContent = m.senderId === me ? 'You' : m.senderName;
        line.append(who, document.createTextNode(m.body));
        if (m.senderId !== me) line.append(reportButton(m.id));
        chatBox.append(line);
        chatBox.scrollTop = chatBox.scrollHeight;
    }
    config.chat.forEach(addChat);

    const form = $('[data-qz-chat-form]');
    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const input = form.querySelector('input');
        const body = input.value.trim();
        if (!body) return;
        input.value = '';
        try {
            addChat(await postJson(config.urls.chat, { body }));
        } catch (error) {
            toast(error.message);
            input.value = body;
        }
    });

    window.addEventListener('beforeunload', (e) => {
        if (battle.status === 'active' && controller && !submitted && myPlayer()?.status === 'joined') e.preventDefault();
    });

    root.querySelectorAll('dialog [data-qz-close]').forEach((button) =>
        button.addEventListener('click', () => button.closest('dialog').close()),
    );

    apply(battle);
    connect();
    return { apply };
}
