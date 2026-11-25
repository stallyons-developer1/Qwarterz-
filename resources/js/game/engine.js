// Qwarterz game engine (pure logic, no DOM).
// Mirrored in PHP by app/Game/Game.php. Both must give the same result for the same seed + moves;
// tests/fixtures/engine/cases.json checks that.
//
// Board: 3×3 grid of Quarters, each N×N squares (board is 3N×3N). The 8 outer Quarters each have a
// base color; the center Quarter must end empty. Cells hold a color id (0..7) or EMPTY.
// Color id i belongs to quarter QUARTERS[i].
//
// Moves (all coordinates are 0-based):
//   { t: 'slide', axis: 'r'|'c', line, at, dir: 1|-1, steps, ms }
//       Moves the whole run of touching spheres that contains cell `at` of row/column `line`
//       by `steps` squares in direction `dir`. Spheres ahead are bumped and pushed along.
//       Every step needs a free square somewhere ahead in that line.
//   { t: 'spin', axis: 'r'|'c', line, at, deg: 180|360, ms }
//       Only for a run of 2+ spheres lying fully inside the center. 180° reverses it; 360° is a full
//       turn that ends where it started.
//   { t: 'swap', a, b, ms }
//       Swaps the spheres of two outer Quarters (0..8, not 4). Base colors stay where they are.
// `ms` = milliseconds since the game started. It must not go backwards.

import { createRng } from './rng.js';

export const EMPTY = -1;
export const CENTER = 4;
export const QUARTERS = [0, 1, 2, 3, 5, 6, 7, 8];
export const ROW_POINTS = 300;
export const BONUS_POINTS = 100;

export const LEVELS = {
    beginner: { key: 'beginner', name: 'Beginner', n: 2, bonusSeconds: 7 },
    intermediate: { key: 'intermediate', name: 'Intermediate', n: 3, bonusSeconds: 12 },
    advanced: { key: 'advanced', name: 'Advanced', n: 5, bonusSeconds: 21 },
    'world-renown': { key: 'world-renown', name: 'World Renown', n: 7, bonusSeconds: 30 },
};

export class InvalidMoveError extends Error {
    constructor(message) {
        super(message);
        this.name = 'InvalidMoveError';
    }
}

const invalid = (message) => new InvalidMoveError(message);
const isInt = (v) => Number.isInteger(v);

export function levelConfig(level) {
    const config = LEVELS[level];
    if (!config) throw new Error(`Unknown level: ${level}`);
    return config;
}

export function quarterOf(n, row, col) {
    return Math.floor(row / n) * 3 + Math.floor(col / n);
}

/** Base color id of a quarter, or EMPTY for the center. */
export function baseColor(quarter) {
    return quarter === CENTER ? EMPTY : QUARTERS.indexOf(quarter);
}

/** The color each cell must have when the board is solved. */
export function targetCells(n) {
    const size = 3 * n;
    const cells = new Array(size * size);
    for (let r = 0; r < size; r++) {
        for (let c = 0; c < size; c++) cells[r * size + c] = baseColor(quarterOf(n, r, c));
    }
    return cells;
}

/**
 * Random start: every sphere is shuffled across the 8 outer Quarters and the center starts empty.
 */
export function scrambleCells(n, seed) {
    const rng = createRng(seed);
    const target = targetCells(n);
    const positions = [];
    const colors = [];
    target.forEach((color, index) => {
        if (color !== EMPTY) {
            positions.push(index);
            colors.push(color);
        }
    });

    const cells = new Array(target.length).fill(EMPTY);
    do {
        for (let i = colors.length - 1; i > 0; i--) {
            const j = rng.int(i + 1);
            [colors[i], colors[j]] = [colors[j], colors[i]];
        }
        positions.forEach((p, k) => (cells[p] = colors[k]));
    } while (cells.every((color, i) => color === target[i]));

    return cells;
}

// ---------------------------------------------------------------------------
// Board mechanics (no scoring). A board is { n, size, cells, ids }.
// `ids` gives every sphere a stable identity so the UI can animate it (JS only).
// ---------------------------------------------------------------------------

export function createBoard(n, cells) {
    const size = 3 * n;
    if (!Array.isArray(cells) || cells.length !== size * size) throw new Error('Bad board size');
    const counts = new Array(8).fill(0);
    let empty = 0;
    for (const color of cells) {
        if (color === EMPTY) empty++;
        else if (isInt(color) && color >= 0 && color < 8) counts[color]++;
        else throw new Error('Bad cell value');
    }
    if (empty !== n * n || counts.some((count) => count !== n * n)) throw new Error('Bad sphere counts');

    return { n, size, cells: [...cells], ids: cells.map((color, i) => (color === EMPTY ? -1 : i)) };
}

export function cloneBoard(board) {
    return { n: board.n, size: board.size, cells: [...board.cells], ids: [...board.ids] };
}

export function lineIndices(size, axis, line) {
    const out = new Array(size);
    for (let i = 0; i < size; i++) out[i] = axis === 'r' ? line * size + i : i * size + line;
    return out;
}

/** Bounds [lo, hi] of the run of touching spheres containing position `at` of a line. */
export function runBounds(line, at) {
    let lo = at;
    let hi = at;
    while (lo > 0 && line[lo - 1] !== EMPTY) lo--;
    while (hi < line.length - 1 && line[hi + 1] !== EMPTY) hi++;
    return { lo, hi };
}

function readLine(board, axis, line) {
    const indices = lineIndices(board.size, axis, line);
    return { indices, cells: indices.map((i) => board.cells[i]), ids: indices.map((i) => board.ids[i]) };
}

function writeLine(board, { indices, cells, ids }) {
    indices.forEach((index, k) => {
        board.cells[index] = cells[k];
        board.ids[index] = ids[k];
    });
}

function checkLineArgs(board, move) {
    if (move.axis !== 'r' && move.axis !== 'c') throw invalid('Bad axis');
    if (!isInt(move.line) || move.line < 0 || move.line >= board.size) throw invalid('Bad line');
    if (!isInt(move.at) || move.at < 0 || move.at >= board.size) throw invalid('Bad position');
}

/** How many squares the run at (axis, line, at) can slide in `dir` (= free squares ahead). */
export function maxSlideSteps(board, axis, line, at, dir) {
    const cells = lineIndices(board.size, axis, line).map((i) => board.cells[i]);
    if (cells[at] === EMPTY) return 0;
    let free = 0;
    for (let i = at + dir; i >= 0 && i < cells.length; i += dir) if (cells[i] === EMPTY) free++;
    return free;
}

/** Whether the run at (axis, line, at) may spin: 2+ spheres, fully inside the center. */
export function canSpin(board, axis, line, at) {
    const { n } = board;
    const cells = lineIndices(board.size, axis, line).map((i) => board.cells[i]);
    if (cells[at] === EMPTY || line < n || line >= 2 * n) return false;
    const { lo, hi } = runBounds(cells, at);
    return hi > lo && lo >= n && hi < 2 * n;
}

function slide(board, move) {
    checkLineArgs(board, move);
    const { dir, steps } = move;
    if (dir !== 1 && dir !== -1) throw invalid('Bad direction');
    if (!isInt(steps) || steps < 1 || steps > board.size) throw invalid('Bad steps');

    const line = readLine(board, move.axis, move.line);
    const { cells, ids } = line;
    const inside = (i) => i >= 0 && i < cells.length;
    if (cells[move.at] === EMPTY) throw invalid('No sphere there');

    let pos = move.at;
    for (let s = 0; s < steps; s++) {
        let tail = pos;
        while (inside(tail - dir) && cells[tail - dir] !== EMPTY) tail -= dir;
        let free = pos;
        while (inside(free) && cells[free] !== EMPTY) free += dir;
        if (!inside(free)) throw invalid('Row is blocked');
        for (let j = free; j !== tail; j -= dir) {
            cells[j] = cells[j - dir];
            ids[j] = ids[j - dir];
        }
        cells[tail] = EMPTY;
        ids[tail] = -1;
        pos += dir;
    }
    writeLine(board, line);
}

function spin(board, move) {
    checkLineArgs(board, move);
    if (move.deg !== 180 && move.deg !== 360) throw invalid('Bad spin angle');
    if (!canSpin(board, move.axis, move.line, move.at)) throw invalid('Only a row inside the center can spin');
    if (move.deg === 360) return;

    const line = readLine(board, move.axis, move.line);
    const { lo, hi } = runBounds(line.cells, move.at);
    for (let i = lo, j = hi; i < j; i++, j--) {
        [line.cells[i], line.cells[j]] = [line.cells[j], line.cells[i]];
        [line.ids[i], line.ids[j]] = [line.ids[j], line.ids[i]];
    }
    writeLine(board, line);
}

/** Cell indices of a quarter, row-major inside the quarter. */
export function quarterIndices(n, quarter) {
    const size = 3 * n;
    const top = Math.floor(quarter / 3) * n;
    const left = (quarter % 3) * n;
    const out = [];
    for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) out.push((top + r) * size + left + c);
    return out;
}

function swap(board, move) {
    const ok = (q) => isInt(q) && q >= 0 && q <= 8 && q !== CENTER;
    if (!ok(move.a) || !ok(move.b) || move.a === move.b) throw invalid('Pick two different outer Quarters');
    const a = quarterIndices(board.n, move.a);
    const b = quarterIndices(board.n, move.b);
    a.forEach((ia, k) => {
        const ib = b[k];
        [board.cells[ia], board.cells[ib]] = [board.cells[ib], board.cells[ia]];
        [board.ids[ia], board.ids[ib]] = [board.ids[ib], board.ids[ia]];
    });
}

/** Applies a move to a copy of the board (no scoring). Throws InvalidMoveError. */
export function moveBoard(board, move) {
    const next = cloneBoard(board);
    switch (move?.t) {
        case 'slide':
            slide(next, move);
            break;
        case 'spin':
            spin(next, move);
            break;
        case 'swap':
            swap(next, move);
            break;
        default:
            throw invalid('Unknown move');
    }
    return next;
}

/** Every distinct legal move on a board (without `ms`). Slides are listed once per run. */
export function listMoves(board) {
    const { n, size } = board;
    const moves = [];
    for (const axis of ['r', 'c']) {
        for (let line = 0; line < size; line++) {
            const cells = lineIndices(size, axis, line).map((i) => board.cells[i]);
            for (let lo = 0; lo < size; lo++) {
                if (cells[lo] === EMPTY || (lo > 0 && cells[lo - 1] !== EMPTY)) continue;
                const { hi } = runBounds(cells, lo);
                for (const dir of [1, -1]) {
                    const at = dir === 1 ? lo : hi;
                    const max = maxSlideSteps(board, axis, line, at, dir);
                    for (let steps = 1; steps <= max; steps++) moves.push({ t: 'slide', axis, line, at, dir, steps });
                }
                if (canSpin(board, axis, line, lo)) {
                    moves.push({ t: 'spin', axis, line, at: lo, deg: 180 });
                    moves.push({ t: 'spin', axis, line, at: lo, deg: 360 });
                }
            }
        }
    }
    for (let i = 0; i < QUARTERS.length; i++) {
        for (let j = i + 1; j < QUARTERS.length; j++) moves.push({ t: 'swap', a: QUARTERS[i], b: QUARTERS[j] });
    }
    return moves;
}

export function isSolved(board) {
    const target = targetCells(board.n);
    return board.cells.every((color, i) => color === target[i]);
}

function rowMatches(board, quarter, row) {
    const color = baseColor(quarter);
    const indices = quarterIndices(board.n, quarter);
    for (let c = 0; c < board.n; c++) if (board.cells[indices[row * board.n + c]] !== color) return false;
    return true;
}

// ---------------------------------------------------------------------------
// Game: board + moves, points, bonus timing and win.
// ---------------------------------------------------------------------------

/**
 * @param {{ level: string, seed?: number, cells?: number[] }} options
 */
export function createGame({ level, seed, cells }) {
    const config = levelConfig(level);
    const n = config.n;
    const board = createBoard(n, cells ?? scrambleCells(n, seed));
    const game = {
        level: config.key,
        n,
        size: 3 * n,
        bonusMs: config.bonusSeconds * 1000,
        board,
        moves: 0,
        points: 0,
        // One flag per quarter row (color id * n + row). Rows already matched at the start don't score.
        scored: new Array(8 * n).fill(false),
        lastMatchMs: 0,
        lastMs: 0,
        won: false,
        finishedMs: null,
    };
    QUARTERS.forEach((quarter, color) => {
        for (let r = 0; r < n; r++) game.scored[color * n + r] = rowMatches(board, quarter, r);
    });
    game.won = isSolved(board);
    return game;
}

/**
 * Applies a move. Returns a new game state plus what happened; the input state is not changed.
 * @returns {{ game: object, matched: Array<{quarter:number,row:number,points:number,bonus:boolean}>, won: boolean }}
 */
export function applyMove(game, move) {
    if (game.won) throw invalid('Game is already finished');
    if (!isInt(move?.ms) || move.ms < game.lastMs) throw invalid('Bad move time');

    const board = moveBoard(game.board, move);
    const next = { ...game, board, scored: [...game.scored], moves: game.moves + 1, lastMs: move.ms };

    const matched = [];
    QUARTERS.forEach((quarter, color) => {
        for (let r = 0; r < game.n; r++) {
            const key = color * game.n + r;
            if (next.scored[key] || !rowMatches(board, quarter, r)) continue;
            const bonus = move.ms - game.lastMatchMs <= game.bonusMs;
            const points = ROW_POINTS + (bonus ? BONUS_POINTS : 0);
            next.scored[key] = true;
            next.points += points;
            matched.push({ quarter, row: r, points, bonus });
        }
    });
    if (matched.length) next.lastMatchMs = move.ms;

    if (isSolved(board)) {
        next.won = true;
        next.finishedMs = move.ms;
    }

    return { game: next, matched, won: next.won };
}

/** Plays a full move log from the seed. Throws InvalidMoveError on the first bad move. */
export function replay({ level, seed, cells, moves }) {
    let game = createGame({ level, seed, cells });
    for (const move of moves) game = applyMove(game, move).game;
    return game;
}

/** Plain summary used by tests and when sending results to the server. */
export function summary(game) {
    return {
        cells: [...game.board.cells],
        moves: game.moves,
        points: game.points,
        won: game.won,
        finishedMs: game.finishedMs,
    };
}
