// Solo play page: connects the engine, the board view and the player's input.
//
// Controls (from the spec):
//   - Hold the first or last sphere of a row until the options appear ("Slide Row" / "Spin Row").
//   - Slide: drag (push or pull) the sphere; the whole row moves and bumps spheres ahead.
//     Arrows (or keyboard arrows) slide one square.
//   - Spin: only for a row inside the Empty center: 180° or 360°.
//   - Swap: press Swap, then tap 2 Quarters.

import {
    CENTER,
    InvalidMoveError,
    LEVELS,
    applyMove,
    canSpin,
    createGame,
    lineIndices,
    maxSlideSteps,
    moveBoard,
    quarterOf,
    runBounds,
} from './engine.js';
import { audio } from '../audio/audio.js';
import { randomFailureMessage } from './messages.js';
import { pickColors } from './palette.js';
import { BoardView } from './ui/board-view.js';

const HOLD_MS = 280;
const PRESS_SLOP_PX = 10;
const DRAG_START_CELLS = 0.3;

const ARROW_ICONS = {
    right: 'M5 12h14m-6-6 6 6-6 6',
    left: 'M19 12H5m6-6-6 6 6 6',
    down: 'M12 5v14m-6-6 6 6 6-6',
    up: 'M12 19V5m-6 6 6-6 6 6',
};

function formatTime(ms) {
    const total = Math.floor(ms / 1000);
    const h = Math.floor(total / 3600);
    const m = Math.floor((total % 3600) / 60);
    const s = total % 60;
    const mm = String(m).padStart(2, '0');
    const ss = String(s).padStart(2, '0');
    return h > 0 ? `${h}:${mm}:${ss}` : `${mm}:${ss}`;
}

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const storage = {
    get(key) {
        try {
            return window.localStorage.getItem(key);
        } catch {
            return null;
        }
    },
    set(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch {
            /* private mode etc. — best time just isn't remembered */
        }
    },
};

/**
 * One board on the page. Solo uses it as is; battles pass hooks:
 *   onMove(game, result, move)  after every applied move
 *   onWin(game, log)            instead of the Solo win dialog + save
 *   onGiveUp(game, log)         instead of the Solo give-up dialog
 */
export class PlayController {
    constructor(root, config, hooks = {}) {
        this.root = root;
        this.config = config;
        this.hooks = hooks;
        this.level = LEVELS[config.level];
        this.game = createGame({ level: config.level, seed: config.seed });
        this.log = [];
        this.state = 'pregame';
        this.selection = null;
        this.drag = null;
        this.pointer = null;
        this.swapFirst = null;
        this.startedAt = null;

        this.$ = (selector) => root.querySelector(selector);
        this.boardEl = this.$('[data-qz-board]');
        this.wrapEl = this.$('[data-qz-board-wrap]');
        this.view = new BoardView(this.boardEl, { n: this.level.n, colors: pickColors(config.seed) });
        this.view.render(this.game.board);
        this.boardEl.classList.add('is-pregame');

        this.bindLayout();
        this.bindPointer();
        this.bindButtons();
        this.updateHud();
    }

    // ------------------------------------------------------------------
    // Setup
    // ------------------------------------------------------------------

    bindLayout() {
        const fit = () => {
            this.view.fit(this.wrapEl.clientWidth, this.wrapEl.clientHeight);
            if (this.state === 'selected') this.showOptions();
        };
        new ResizeObserver(fit).observe(this.wrapEl);
        fit();
    }

    bindButtons() {
        this.$('[data-qz-start]')?.addEventListener('click', () => this.start());
        this.$('[data-qz-swap]').addEventListener('click', () => this.toggleSwap());
        this.$('[data-qz-giveup]').addEventListener('click', () => this.giveUp());
        this.root.querySelectorAll('[data-qz-close]').forEach((button) =>
            button.addEventListener('click', () => button.closest('dialog').close()),
        );
        this.root.querySelectorAll('[data-qz-new-board]').forEach((button) =>
            button.addEventListener('click', () => {
                this.abandon();
                window.location.reload();
            }),
        );
        document.querySelectorAll('[data-qz-leave]').forEach((link) => link.addEventListener('click', () => this.abandon()));

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                if (this.state === 'swap') this.toggleSwap(false);
                else this.clearSelection();
                return;
            }
            const keys = { ArrowLeft: ['r', -1], ArrowRight: ['r', 1], ArrowUp: ['c', -1], ArrowDown: ['c', 1] };
            if (this.state === 'selected' && keys[e.key]) {
                e.preventDefault();
                this.slideOneStep(...keys[e.key]);
            }
        });
    }

    /** Starts the clock. offsetMs: how long ago the game really started (battles sync to the server). */
    start({ offsetMs = 0 } = {}) {
        if (this.state !== 'pregame') return;
        const pregame = this.$('[data-qz-pregame]');
        if (pregame) pregame.hidden = true;
        this.boardEl.classList.remove('is-pregame');
        this.startedAt = performance.now() - offsetMs;
        this.state = 'idle';
        this.timer = setInterval(() => this.updateClock(), 250);
        this.hint('Hold the first or last sphere of a row until the options appear.');
        audio.unlock();
        audio.sfx('mode');
        audio.startAffirmations();
    }

    elapsed() {
        return this.startedAt === null ? 0 : Math.floor(performance.now() - this.startedAt);
    }

    // ------------------------------------------------------------------
    // Pointer input
    // ------------------------------------------------------------------

    bindPointer() {
        const board = this.boardEl;
        board.addEventListener('pointerdown', (e) => this.onPointerDown(e));
        board.addEventListener('pointermove', (e) => this.onPointerMove(e));
        board.addEventListener('pointerup', (e) => this.onPointerUp(e));
        board.addEventListener('pointercancel', () => this.onPointerCancel());
        board.addEventListener('contextmenu', (e) => e.preventDefault());
    }

    onPointerDown(e) {
        if (e.target.closest('.qz-options, .qz-arrow')) return;
        if (!['idle', 'selected', 'swap'].includes(this.state)) return;
        if (e.button !== undefined && e.button > 0) return;

        const cell = this.view.cellAt(e.clientX, e.clientY);
        if (!cell) return;

        if (this.state === 'swap') {
            this.pickSwapQuarter(cell);
            return;
        }

        const index = cell.row * this.game.size + cell.col;
        const sphere = this.view.sphereAt(this.game.board, index);
        this.pointer = { id: e.pointerId, x: e.clientX, y: e.clientY };

        // Pressing the already-selected sphere again drags it straight away.
        if (this.state === 'selected' && this.selection.row === cell.row && this.selection.col === cell.col) {
            this.boardEl.setPointerCapture(e.pointerId);
            this.pointer.onSelected = true;
            return;
        }

        this.clearSelection();
        if (!sphere) {
            this.pointer = null;
            return;
        }

        const options = this.optionsFor(cell.row, cell.col);
        if (!options.slides.length && !options.spins.length) {
            this.view.shake(sphere);
            audio.sfx('error');
            this.hint('That sphere can’t move now. Hold the first or last sphere of a row that has an empty square.');
            this.pointer = null;
            return;
        }

        this.boardEl.setPointerCapture(e.pointerId);
        this.state = 'pressing';
        sphere.classList.add('is-pressing');
        this.pressTimer = setTimeout(() => {
            if (this.state !== 'pressing') return;
            this.select(cell.row, cell.col, options);
            this.pointer.onSelected = true;
        }, HOLD_MS);
    }

    onPointerMove(e) {
        if (!this.pointer || e.pointerId !== this.pointer.id) return;
        const dxPx = e.clientX - this.pointer.x;
        const dyPx = e.clientY - this.pointer.y;

        if (this.state === 'pressing') {
            if (Math.hypot(dxPx, dyPx) > PRESS_SLOP_PX) {
                this.cancelPress();
                this.hint('Hold the sphere still until the options appear, then drag.');
            }
            return;
        }

        if (this.state === 'selected' && this.pointer.onSelected) {
            const dx = dxPx / this.view.cell;
            const dy = dyPx / this.view.cell;
            if (Math.max(Math.abs(dx), Math.abs(dy)) < DRAG_START_CELLS) return;
            const preferred = Math.abs(dx) >= Math.abs(dy) ? 'r' : 'c';
            const axis = [preferred, preferred === 'r' ? 'c' : 'r'].find((a) =>
                this.selection.slides.some((s) => s.axis === a),
            );
            if (!axis) return;
            this.state = 'dragging';
            this.drag = { axis, steps: 0 };
            this.hideOptions();
        }

        if (this.state === 'dragging') {
            const delta = (this.drag.axis === 'r' ? dxPx : dyPx) / this.view.cell;
            const slideFor = (dir) => this.selection.slides.find((s) => s.axis === this.drag.axis && s.dir === dir);
            const maxPos = slideFor(1)?.max ?? 0;
            const maxNeg = slideFor(-1)?.max ?? 0;
            const steps = Math.max(-maxNeg, Math.min(maxPos, Math.round(delta)));
            if (steps === this.drag.steps) return;
            this.drag.steps = steps;
            this.view.render(steps === 0 ? this.game.board : moveBoard(this.game.board, this.slideMove(this.drag.axis, steps)));
        }
    }

    onPointerUp(e) {
        if (!this.pointer || e.pointerId !== this.pointer.id) return;
        this.pointer = null;

        if (this.state === 'pressing') {
            this.cancelPress();
            this.hint('Keep holding the sphere until the options appear.');
            return;
        }

        if (this.state === 'dragging') {
            const { axis, steps } = this.drag;
            this.drag = null;
            if (steps !== 0) {
                this.commit(this.slideMove(axis, steps));
            } else {
                this.state = 'selected';
                this.view.render(this.game.board);
                this.showOptions();
            }
        }
    }

    onPointerCancel() {
        this.pointer = null;
        if (this.state === 'pressing') this.cancelPress();
        if (this.state === 'dragging') {
            this.drag = null;
            this.state = 'selected';
            this.view.render(this.game.board);
            this.showOptions();
        }
    }

    cancelPress() {
        clearTimeout(this.pressTimer);
        this.view.clearHighlight();
        this.state = 'idle';
        this.pointer = null;
    }

    // ------------------------------------------------------------------
    // Selection + options bubble
    // ------------------------------------------------------------------

    /** What the sphere at (row, col) can do. Only the first/last sphere of a row can be used. */
    optionsFor(row, col) {
        const { board, size } = this.game;
        const result = { row, col, slides: [], spins: [] };
        for (const axis of ['r', 'c']) {
            const line = axis === 'r' ? row : col;
            const at = axis === 'r' ? col : row;
            const cells = lineIndices(size, axis, line).map((i) => board.cells[i]);
            const { lo, hi } = runBounds(cells, at);
            if (at !== lo && at !== hi) continue;
            for (const dir of [1, -1]) {
                const max = maxSlideSteps(board, axis, line, at, dir);
                if (max > 0) result.slides.push({ axis, line, at, dir, max });
            }
            if (canSpin(board, axis, line, at)) result.spins.push({ axis, line, at });
        }
        return result;
    }

    select(row, col, options) {
        this.selection = options;
        this.state = 'selected';
        const axes = [...new Set([...options.slides, ...options.spins].map((o) => o.axis))];
        this.view.highlight(this.game.board, row, col, axes);
        this.showOptions();
        audio.sfx('select');
        this.hint(
            options.slides.length
                ? 'Drag the sphere to slide its row, or tap an arrow.'
                : 'This row is in the Empty center: spin it.',
        );
    }

    clearSelection() {
        clearTimeout(this.pressTimer);
        this.selection = null;
        this.drag = null;
        this.hideOptions();
        this.view.clearHighlight();
        if (['selected', 'pressing', 'dragging'].includes(this.state)) this.state = 'idle';
    }

    hideOptions() {
        this.boardEl.querySelectorAll('.qz-options, .qz-arrow').forEach((el) => el.remove());
    }

    showOptions(mode = 'main') {
        this.hideOptions();
        const sel = this.selection;
        if (!sel) return;
        const cell = this.view.cell;
        const boardPx = this.game.size * cell;

        // Direction arrows around the sphere
        for (const slide of sel.slides) {
            const name = slide.axis === 'r' ? (slide.dir === 1 ? 'right' : 'left') : slide.dir === 1 ? 'down' : 'up';
            const arrow = document.createElement('button');
            arrow.type = 'button';
            arrow.className = 'qz-arrow';
            arrow.setAttribute('aria-label', `Slide ${name}`);
            arrow.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="${ARROW_ICONS[name]}"/></svg>`;
            const dx = slide.axis === 'r' ? slide.dir : 0;
            const dy = slide.axis === 'c' ? slide.dir : 0;
            arrow.style.left = `${(sel.col + 0.5 + dx * 0.95) * cell}px`;
            arrow.style.top = `${(sel.row + 0.5 + dy * 0.95) * cell}px`;
            arrow.addEventListener('click', () => this.slideOneStep(slide.axis, slide.dir));
            this.boardEl.append(arrow);
        }

        // Options bubble ("Slide Row" / "Spin Row")
        const bubble = document.createElement('div');
        bubble.className = 'qz-options';
        bubble.setAttribute('role', 'menu');
        const add = (label, onClick) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.addEventListener('click', onClick);
            bubble.append(button);
        };

        if (mode === 'main') {
            if (sel.slides.length) {
                add('Slide Row', () => this.hint('Drag the sphere (push or pull) or tap an arrow. The whole row moves.'));
            }
            for (const spin of sel.spins) {
                add(spin.axis === 'r' ? 'Spin Row' : 'Spin Column', () => {
                    audio.sfx('select');
                    this.spinAxis = spin.axis;
                    this.showOptions('spin');
                });
            }
        } else {
            const spin = sel.spins.find((s) => s.axis === this.spinAxis);
            add('180°', () => this.commit({ t: 'spin', axis: spin.axis, line: spin.line, at: spin.at, deg: 180 }));
            add('360°', () => this.commit({ t: 'spin', axis: spin.axis, line: spin.line, at: spin.at, deg: 360 }));
            add('Back', () => this.showOptions('main'));
        }

        // Keep the bubble clear of the up/down arrows (arrow size matches .qz-arrow in CSS).
        const arrowHalf = Math.max(28, cell * 0.7) / 2;
        const hasUp = sel.slides.some((s) => s.axis === 'c' && s.dir === -1);
        const hasDown = sel.slides.some((s) => s.axis === 'c' && s.dir === 1);
        const above = hasUp ? (sel.row + 0.5 - 0.95) * cell - arrowHalf - 6 : sel.row * cell - 4;
        const below = hasDown ? (sel.row + 0.5 + 0.95) * cell + arrowHalf + 6 : (sel.row + 1) * cell + 4;
        const x = Math.min(Math.max((sel.col + 0.5) * cell, 70), boardPx - 70);
        bubble.style.left = `${x}px`;
        if (above < 44) {
            bubble.classList.add('is-below');
            bubble.style.top = `${below}px`;
        } else {
            bubble.style.top = `${above}px`;
        }
        this.boardEl.append(bubble);
    }

    slideMove(axis, steps) {
        const { row, col } = this.selection;
        return { t: 'slide', axis, line: axis === 'r' ? row : col, at: axis === 'r' ? col : row, dir: Math.sign(steps), steps: Math.abs(steps) };
    }

    slideOneStep(axis, dir) {
        if (this.state !== 'selected') return;
        if (!this.selection.slides.some((s) => s.axis === axis && s.dir === dir)) return;
        this.commit(this.slideMove(axis, dir));
    }

    // ------------------------------------------------------------------
    // Swap
    // ------------------------------------------------------------------

    toggleSwap(on = this.state !== 'swap') {
        const button = this.$('[data-qz-swap]');
        if (on) {
            if (!['idle', 'selected'].includes(this.state)) return;
            this.clearSelection();
            this.state = 'swap';
            this.swapFirst = null;
            this.boardEl.classList.add('is-swapping');
            button.setAttribute('aria-pressed', 'true');
            this.hint('Tap 2 Quarters to swap their spheres. The base colors stay in place.');
        } else {
            if (this.state === 'swap') this.state = 'idle';
            this.swapFirst = null;
            this.boardEl.classList.remove('is-swapping');
            this.view.quarters.forEach((q) => q.classList.remove('is-picked'));
            button.setAttribute('aria-pressed', 'false');
        }
    }

    pickSwapQuarter({ row, col }) {
        const quarter = quarterOf(this.game.n, row, col);
        if (quarter === CENTER) {
            audio.sfx('error');
            this.hint('The Empty center can’t be swapped. Pick an outer Quarter.');
            return;
        }
        if (this.swapFirst === null) {
            this.swapFirst = quarter;
            this.view.quarters[quarter].classList.add('is-picked');
            audio.sfx('select');
            this.hint('Now tap the second Quarter.');
            return;
        }
        if (this.swapFirst === quarter) {
            this.swapFirst = null;
            this.view.quarters[quarter].classList.remove('is-picked');
            this.hint('Tap 2 Quarters to swap their spheres.');
            return;
        }
        const move = { t: 'swap', a: this.swapFirst, b: quarter };
        this.toggleSwap(false);
        this.commit(move);
    }

    // ------------------------------------------------------------------
    // Moves, HUD, end of game
    // ------------------------------------------------------------------

    async commit(move) {
        if (this.game.won || this.state === 'busy' || this.state === 'over') return;
        const timed = { ...move, ms: Math.max(this.game.lastMs, this.elapsed()) };

        let result;
        try {
            result = applyMove(this.game, timed);
        } catch (error) {
            if (!(error instanceof InvalidMoveError)) throw error;
            audio.sfx('error');
            this.view.render(this.game.board);
            this.clearSelection();
            this.hint(error.message);
            return;
        }

        const before = this.game.board;
        this.game = result.game;
        this.log.push(timed);
        this.clearSelection();
        this.state = 'busy';

        audio.sfx(timed.t, timed);
        await this.view.animate(before, this.game.board, timed);
        result.matched.forEach((match, i) => setTimeout(() => this.view.celebrate(match), i * 140));
        this.hooks.onMove?.(this.game, result, timed);
        if (result.matched.length) {
            audio.sfx('match');
            if (result.matched.some((m) => m.bonus)) audio.sfx('bonus');
        }
        this.updateHud();

        if (result.won) {
            this.finish();
            return;
        }
        if (this.state === 'over') return; // a battle ended while the move was animating
        this.state = 'idle';
        this.hint('');
    }

    updateHud() {
        this.$('[data-qz-moves]').textContent = this.game.moves;
        this.$('[data-qz-points]').textContent = this.game.points.toLocaleString();
        const bestEl = this.$('[data-qz-best]');
        if (bestEl) {
            const best = this.bestTime();
            bestEl.textContent = best !== null ? formatTime(best) : '--:--';
        }
        this.updateClock();
    }

    /** Best time: from the account when logged in, otherwise from this browser. */
    bestTime() {
        if (this.config.loggedIn) return this.config.bestMs ?? null;
        const stored = Number(storage.get(this.bestKey()));
        return stored > 0 ? stored : null;
    }

    updateClock() {
        const ms = this.game.won ? this.game.finishedMs : this.elapsed();
        this.$('[data-qz-time]').textContent = formatTime(ms);
    }

    bestKey() {
        return `qz.best.${this.config.level}`;
    }

    finish() {
        this.state = 'over';
        clearInterval(this.timer);
        audio.stopAffirmations();
        setTimeout(() => audio.sfx('win'), 300);
        this.updateClock();

        if (this.hooks.onWin) {
            this.hint('Board complete!');
            this.hooks.onWin(this.game, this.log);
            return;
        }

        const time = this.game.finishedMs;
        const dialog = this.$('[data-qz-win]');
        dialog.querySelector('[data-qz-win-time]').textContent = formatTime(time);
        dialog.querySelector('[data-qz-win-moves]').textContent = this.game.moves;
        dialog.querySelector('[data-qz-win-points]').textContent = this.game.points.toLocaleString();
        const record = dialog.querySelector('[data-qz-win-record]');
        const saved = dialog.querySelector('[data-qz-win-saved]');
        record.hidden = true;
        this.hint('Board complete!');
        setTimeout(() => dialog.showModal(), 700);
        this.loadAd(dialog);

        if (!this.config.loggedIn) {
            const previous = this.bestTime();
            record.hidden = !(previous === null || time < previous);
            if (!record.hidden) storage.set(this.bestKey(), String(time));
            saved.dataset.state = 'guest';
            this.updateHud();
            return;
        }

        saved.dataset.state = 'checking';
        this.submitResult()
            .then((data) => {
                saved.dataset.state = 'saved';
                record.hidden = !data.isBest;
                this.config.bestMs = data.bestMs;
                this.updateHud();
            })
            .catch((message) => {
                saved.dataset.state = 'error';
                saved.querySelector('[data-qz-save-error]').textContent = String(message);
            });
    }

    /** Sends the move log; the server replays it and saves the checked result. */
    async submitResult() {
        let response;
        try {
            response = await fetch(this.config.finishUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: JSON.stringify({ moves: this.log }),
            });
        } catch {
            throw 'No connection. Your result was not saved.';
        }
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw data.message ?? 'Your result could not be saved.';
        return data;
    }

    /** Tells the server this board was left unfinished (logged-in players only). */
    abandon() {
        if (!this.config.loggedIn || this.game.won || this.abandoned) return;
        this.abandoned = true;
        fetch(this.config.abandonUrl, {
            method: 'POST',
            keepalive: true,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
        }).catch(() => {});
    }

    /** Freezes the board (battle over). */
    stop() {
        if (this.state === 'over') return;
        this.clearSelection();
        this.toggleSwap(false);
        this.state = 'over';
        clearInterval(this.timer);
        audio.stopAffirmations();
    }

    giveUp() {
        if (this.state === 'over') return;
        if (this.hooks.onGiveUp) {
            this.hooks.onGiveUp(this.game, this.log);
            return;
        }
        const dialog = this.$('[data-qz-fail]');
        const message = randomFailureMessage();
        dialog.querySelector('[data-qz-fail-message]').textContent = message;
        dialog.showModal();
        this.loadAd(dialog);
        audio.say(message);
    }

    /** One banner ad in a result dialog (Solo, Qwarterz.com only); fetched when the dialog opens. */
    async loadAd(dialog) {
        const slot = dialog.querySelector('[data-qz-ad-slot]');
        if (!slot || !this.config.adUrl || slot.dataset.loaded) return;
        slot.dataset.loaded = '1';
        try {
            const response = await fetch(this.config.adUrl, { headers: { Accept: 'application/json' } });
            if (response.status !== 200) return;
            const ad = await response.json();
            const label = Object.assign(document.createElement('span'), { className: 'qz-ad-label', textContent: 'Ad' });
            const link = Object.assign(document.createElement('a'), { href: ad.url, target: '_blank', rel: 'noopener sponsored' });
            const image = Object.assign(document.createElement('img'), { src: ad.image, alt: ad.title });
            const title = Object.assign(document.createElement('span'), { className: 'qz-ad-title', textContent: ad.title });
            link.append(image, title);
            slot.replaceChildren(label, link);
            slot.hidden = false;
        } catch {
            /* no ad this time */
        }
    }

    hint(text) {
        this.$('[data-qz-hint]').textContent = text;
    }
}

// Solo page: start automatically. Battle and contest pages create their own controller.
const root = document.querySelector('[data-qz-play]:not([data-qz-battle]):not([data-qz-contest])');
if (root) {
    const config = JSON.parse(document.getElementById('qz-config').textContent);
    window.qwarterz = new PlayController(root, config);
}
