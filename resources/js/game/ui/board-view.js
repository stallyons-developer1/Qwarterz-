// Draws the board (quarters, faint grid, spheres) and animates moves. No game rules here.

import { CENTER, baseColor, lineIndices, runBounds } from '../engine.js';

const SWAP_MS = 450;
const SLIDE_MS = 200;
const SPIN_MS = { 180: 560, 360: 900 };

export class BoardView {
    /**
     * @param {HTMLElement} el
     * @param {{ n: number, colors: Array<{name: string, hex: string}> }} options
     */
    constructor(el, { n, colors }) {
        this.el = el;
        this.n = n;
        this.size = 3 * n;
        this.colors = colors;
        this.cell = 40;
        /** @type {Map<number, HTMLElement>} sphere id → element */
        this.spheres = new Map();
        /** @type {HTMLElement[]} quarter index → element */
        this.quarters = [];
        this.build();
    }

    build() {
        const { el, n, size } = this;
        el.style.setProperty('--size', size);
        el.style.setProperty('--n', n);
        el.innerHTML = '';

        const grid = document.createElement('div');
        grid.className = 'qz-grid';
        el.append(grid);

        for (let q = 0; q < 9; q++) {
            const quarter = document.createElement('div');
            quarter.className = 'qz-quarter';
            quarter.dataset.q = q;
            quarter.style.setProperty('--qx', q % 3);
            quarter.style.setProperty('--qy', Math.floor(q / 3));
            const label = document.createElement('span');
            label.className = 'qz-quarter-label';
            if (q === CENTER) {
                quarter.dataset.center = '';
                label.textContent = 'Empty';
            } else {
                const color = this.colors[baseColor(q)];
                quarter.style.setProperty('--base', color.hex);
                label.textContent = color.name;
            }
            quarter.append(label);
            el.append(quarter);
            this.quarters.push(quarter);
        }
    }

    /** Fits the board into a width × height box. */
    fit(width, height) {
        this.cell = Math.max(12, Math.floor(Math.min(width, height) / this.size));
        this.el.style.setProperty('--cell', `${this.cell}px`);
    }

    /** Creates sphere elements on first call, then moves them to match the board. */
    render(board) {
        board.ids.forEach((id, index) => {
            if (id < 0) return;
            let sphere = this.spheres.get(id);
            if (!sphere) {
                sphere = document.createElement('div');
                sphere.className = 'qz-sphere';
                sphere.dataset.id = id;
                sphere.style.setProperty('--color', this.colors[board.cells[index]].hex);
                const body = document.createElement('span');
                body.className = 'qz-sphere-body';
                body.style.setProperty('--float-dur', `${(2.6 + Math.random() * 1.8).toFixed(2)}s`);
                body.style.setProperty('--float-delay', `${(-Math.random() * 4).toFixed(2)}s`);
                sphere.append(body);
                this.el.append(sphere);
                this.spheres.set(id, sphere);
            }
            this.place(sphere, index % this.size, Math.floor(index / this.size));
        });
    }

    place(sphere, x, y) {
        sphere.style.setProperty('--x', x);
        sphere.style.setProperty('--y', y);
    }

    /** Moves spheres without the CSS transition. */
    renderInstant(board) {
        this.el.classList.add('no-transition');
        this.render(board);
        void this.el.offsetWidth; // apply before turning transitions back on
        this.el.classList.remove('no-transition');
    }

    sphereAt(board, index) {
        const id = board.ids[index];
        return id >= 0 ? this.spheres.get(id) : null;
    }

    /** Board cell under a screen point, or null when outside. */
    cellAt(clientX, clientY) {
        const rect = this.el.getBoundingClientRect();
        const col = Math.floor((clientX - rect.left) / this.cell);
        const row = Math.floor((clientY - rect.top) / this.cell);
        if (row < 0 || col < 0 || row >= this.size || col >= this.size) return null;
        return { row, col };
    }

    /** Animates `before` → `after` for a move that was just applied. */
    async animate(before, after, move) {
        if (move.t === 'spin') {
            await this.animateSpin(before, move);
            this.renderInstant(after);
            this.clearSpin(before, move);
            return;
        }
        const duration = move.t === 'swap' ? SWAP_MS : SLIDE_MS;
        this.el.style.setProperty('--move-ms', `${duration}ms`);
        this.el.classList.toggle('is-swap-anim', move.t === 'swap');
        this.render(after);
        await wait(duration);
        this.el.classList.remove('is-swap-anim');
    }

    /** Spheres of the run swing around its middle like a turning wheel. */
    animateSpin(board, move) {
        const indices = lineIndices(this.size, move.axis, move.line);
        const cells = indices.map((i) => board.cells[i]);
        const { lo, hi } = runBounds(cells, move.at);
        const mid = (lo + hi) / 2;
        const cell = this.cell;
        const duration = SPIN_MS[move.deg];
        const frames = 16;
        this.spinning = [];

        for (let p = lo; p <= hi; p++) {
            const sphere = this.sphereAt(board, indices[p]);
            const offset = p - mid;
            const keyframes = [];
            for (let f = 0; f <= frames; f++) {
                const angle = ((move.deg * f) / frames) * (Math.PI / 180);
                const along = mid + offset * Math.cos(angle);
                const across = move.line + offset * Math.sin(angle) * 0.9;
                const [x, y] = move.axis === 'r' ? [along, across] : [across, along];
                keyframes.push({ transform: `translate(${x * cell}px, ${y * cell}px)` });
            }
            this.spinning.push(sphere.animate(keyframes, { duration, easing: 'ease-in-out', fill: 'forwards' }));
        }
        return Promise.all(this.spinning.map((a) => a.finished));
    }

    clearSpin() {
        (this.spinning ?? []).forEach((a) => a.cancel());
        this.spinning = [];
    }

    /** Highlights the touching runs (row/column) of the selected sphere. */
    highlight(board, row, col, axes) {
        this.clearHighlight();
        const index = row * this.size + col;
        for (const axis of axes) {
            const line = axis === 'r' ? row : col;
            const at = axis === 'r' ? col : row;
            const indices = lineIndices(this.size, axis, line);
            const { lo, hi } = runBounds(
                indices.map((i) => board.cells[i]),
                at,
            );
            for (let p = lo; p <= hi; p++) this.sphereAt(board, indices[p])?.classList.add('is-run');
        }
        this.sphereAt(board, index)?.classList.add('is-selected');
    }

    clearHighlight() {
        this.el.querySelectorAll('.is-run, .is-selected, .is-pressing').forEach((s) => {
            s.classList.remove('is-run', 'is-selected', 'is-pressing');
        });
    }

    shake(sphere) {
        if (!sphere) return;
        sphere.classList.remove('is-shake');
        void sphere.offsetWidth;
        sphere.classList.add('is-shake');
        setTimeout(() => sphere.classList.remove('is-shake'), 400);
    }

    /** "+300" / "+100 Bonus!" over a matched row, plus a glow on the row. */
    celebrate({ quarter, row, bonus }) {
        const { n, cell } = this;
        const left = (quarter % 3) * n;
        const top = Math.floor(quarter / 3) * n + row;
        const base = this.colors[baseColor(quarter)].hex;

        const flash = document.createElement('div');
        flash.className = 'qz-row-flash';
        flash.style.setProperty('--base', base);
        Object.assign(flash.style, {
            left: `${left * cell}px`,
            top: `${top * cell}px`,
            width: `${n * cell}px`,
            height: `${cell}px`,
        });
        this.el.append(flash);
        setTimeout(() => flash.remove(), 1200);

        const x = (left + n / 2) * cell;
        const y = (top + 0.5) * cell;
        this.float('+300', x, y, false, 0);
        if (bonus) this.float('+100 Bonus!', x, y + cell * 0.7, true, 220);
    }

    float(text, x, y, bonus, delay) {
        setTimeout(() => {
            const el = document.createElement('div');
            el.className = `qz-float${bonus ? ' is-bonus' : ''}`;
            el.textContent = text;
            el.style.left = `${x}px`;
            el.style.top = `${y}px`;
            this.el.append(el);
            setTimeout(() => el.remove(), 1700);
        }, delay);
    }
}

function wait(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}
