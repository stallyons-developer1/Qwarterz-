import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { describe, test } from 'node:test';
import { createRng } from '../../resources/js/game/rng.js';
import {
    EMPTY,
    InvalidMoveError,
    LEVELS,
    applyMove,
    canSpin,
    createBoard,
    createGame,
    maxSlideSteps,
    moveBoard,
    quarterIndices,
    replay,
    scrambleCells,
    summary,
    targetCells,
} from '../../resources/js/game/engine.js';

const cases = JSON.parse(readFileSync(new URL('../fixtures/engine/cases.json', import.meta.url), 'utf8'));

describe('shared fixtures (PHP must match these too)', () => {
    test('random numbers', () => {
        for (const { seed, values } of cases.rng) {
            const rng = createRng(seed);
            assert.deepEqual(values.map(() => rng.next()), values);
        }
    });

    test('scrambles', () => {
        for (const { level, seed, cells } of cases.scrambles) {
            assert.deepEqual(scrambleCells(LEVELS[level].n, seed), cells, `${level} seed ${seed}`);
        }
    });

    test('random games', () => {
        for (const { level, seed, moves, perMove, summary: expected } of cases.games) {
            let game = createGame({ level, seed });
            moves.forEach((move, i) => {
                const result = applyMove(game, move);
                game = result.game;
                assert.deepEqual([game.points, game.moves, result.matched.length], perMove[i], `${level} move ${i}`);
            });
            assert.deepEqual(summary(game), expected);
        }
    });

    test('invalid moves are rejected', () => {
        for (const { level, seed, moves, bad, error } of cases.invalid) {
            const game = replay({ level, seed, moves });
            assert.throws(() => applyMove(game, bad), (e) => e instanceof InvalidMoveError && e.message === error, error);
        }
    });

    test('scrambled boards get solved', () => {
        for (const { level, cells, moves, summary: expected } of cases.wins) {
            const game = replay({ level, cells, moves });
            assert.equal(game.won, true);
            assert.deepEqual(summary(game), expected);
        }
    });
});

describe('board', () => {
    test('every level scrambles with the center empty and N² spheres of each color', () => {
        for (const { n } of Object.values(LEVELS)) {
            const cells = scrambleCells(n, 77);
            assert.doesNotThrow(() => createBoard(n, cells));
            for (const i of quarterIndices(n, 4)) assert.equal(cells[i], EMPTY);
            assert.notDeepEqual(cells, targetCells(n));
        }
    });

    test('a slide moves the whole row and bumps spheres ahead', () => {
        // Beginner row 2 starts as: A A . . B B (A = left quarter, B = right quarter)
        const board = createBoard(2, targetCells(2));
        const row = (b) => b.cells.slice(12, 18);

        const once = moveBoard(board, { t: 'slide', axis: 'r', line: 2, at: 0, dir: 1, steps: 2 });
        assert.deepEqual(row(once), [EMPTY, EMPTY, 3, 3, 4, 4]);

        // grabbing the last sphere and pulling also moves the whole row
        const pulled = moveBoard(board, { t: 'slide', axis: 'r', line: 2, at: 5, dir: -1, steps: 1 });
        assert.deepEqual(row(pulled), [3, 3, EMPTY, 4, 4, EMPTY]);

        // bump: pushing the left row 1 square after the right one moved in pushes nothing yet...
        const bumped = moveBoard(pulled, { t: 'slide', axis: 'r', line: 2, at: 0, dir: 1, steps: 1 });
        assert.deepEqual(row(bumped), [EMPTY, 3, 3, 4, 4, EMPTY]);
        // ...and one more square pushes the right row along
        const pushed = moveBoard(bumped, { t: 'slide', axis: 'r', line: 2, at: 1, dir: 1, steps: 1 });
        assert.deepEqual(row(pushed), [EMPTY, EMPTY, 3, 3, 4, 4]);

        assert.equal(maxSlideSteps(board, 'r', 2, 0, 1), 2);
        assert.equal(maxSlideSteps(board, 'r', 0, 0, 1), 0);
        assert.throws(() => moveBoard(board, { t: 'slide', axis: 'r', line: 2, at: 0, dir: 1, steps: 3 }), InvalidMoveError);
    });

    test('columns slide too', () => {
        const board = createBoard(2, targetCells(2));
        const next = moveBoard(board, { t: 'slide', axis: 'c', line: 2, at: 1, dir: 1, steps: 1 });
        assert.equal(next.cells[0 * 6 + 2], EMPTY);
        assert.equal(next.cells[2 * 6 + 2], 1);
    });

    test('spin works only for a row inside the center', () => {
        // move two spheres into the center: row 2 -> A A in center columns
        const board = createBoard(2, targetCells(2));
        const inCenter = moveBoard(board, { t: 'slide', axis: 'r', line: 2, at: 0, dir: 1, steps: 2 });
        // A A now touches B B, so the run sticks out of the center
        assert.equal(canSpin(inCenter, 'r', 2, 2), false);

        // On Advanced (N=5): row 5 = A A . . . . A A A . B B B B B → the run at cols 6..8 is fully in the center
        const n = 5;
        const cells = targetCells(n);
        for (const col of [2, 3, 4]) cells[5 * 15 + col] = EMPTY;
        for (const col of [6, 7, 8]) cells[5 * 15 + col] = 3;
        const deeper = createBoard(n, cells);
        assert.equal(canSpin(deeper, 'r', 5, 7), true);
        // a run touching the left quarter can't spin
        const moved = moveBoard(deeper, { t: 'slide', axis: 'r', line: 5, at: 0, dir: 1, steps: 4 });
        assert.equal(canSpin(moved, 'r', 5, 6), false);
        const spun = moveBoard(deeper, { t: 'spin', axis: 'r', line: 5, at: 7, deg: 180 });
        const ids = (b) => b.ids.slice(5 * 15 + 5, 5 * 15 + 10);
        assert.deepEqual(ids(spun), [...ids(deeper)].reverse());
        const full = moveBoard(deeper, { t: 'spin', axis: 'r', line: 5, at: 7, deg: 360 });
        assert.deepEqual(full.ids, deeper.ids);
    });

    test('swap trades spheres but each Quarter keeps its base color', () => {
        const board = createBoard(2, targetCells(2));
        const next = moveBoard(board, { t: 'swap', a: 0, b: 8, ms: 1 });
        for (const i of quarterIndices(2, 0)) assert.equal(next.cells[i], 7);
        for (const i of quarterIndices(2, 8)) assert.equal(next.cells[i], 0);
        assert.deepEqual(targetCells(2), board.cells); // the target (base colors) did not move
    });
});

describe('scoring', () => {
    // Solved Beginner board with Quarter 0 and Quarter 1 swapped: one swap fixes both quarters.
    const swapped = () => {
        const cells = targetCells(2);
        const a = quarterIndices(2, 0);
        const b = quarterIndices(2, 1);
        a.forEach((ia, k) => ([cells[ia], cells[b[k]]] = [cells[b[k]], cells[ia]]));
        return cells;
    };

    test('rows matched at the start do not score; a move that matches rows scores +300 each', () => {
        const game = createGame({ level: 'beginner', cells: swapped() });
        assert.equal(game.points, 0);
        const { game: after, matched, won } = applyMove(game, { t: 'swap', a: 0, b: 1, ms: 60000 });
        assert.equal(matched.length, 4); // 2 rows in each of 2 quarters
        assert.equal(after.points, 4 * 300); // 60s is outside the 7s window → no bonus
        assert.equal(won, true);
        assert.equal(after.finishedMs, 60000);
    });

    test('bonus +100 when matched within the level window', () => {
        const game = createGame({ level: 'beginner', cells: swapped() });
        const { game: after, matched } = applyMove(game, { t: 'swap', a: 0, b: 1, ms: 7000 });
        assert.ok(matched.every((m) => m.bonus));
        assert.equal(after.points, 4 * 400);
    });

    test('a row scores only once, even after it is broken and matched again', () => {
        let game = createGame({ level: 'beginner', cells: swapped() });
        game = applyMove(game, { t: 'swap', a: 0, b: 2, ms: 100 }).game; // quarter 2 gets quarter 1 colors, nothing matches newly
        game = applyMove(game, { t: 'swap', a: 0, b: 2, ms: 200 }).game; // back to start (quarter 2 rows were pre-scored)
        assert.equal(game.points, 0);
        assert.equal(game.moves, 2);
    });

    test('no moves after the win, and time cannot go backwards', () => {
        const game = createGame({ level: 'beginner', cells: swapped() });
        const won = applyMove(game, { t: 'swap', a: 0, b: 1, ms: 500 }).game;
        assert.throws(() => applyMove(won, { t: 'swap', a: 0, b: 1, ms: 600 }), /already finished/);
        const later = applyMove(game, { t: 'swap', a: 2, b: 3, ms: 500 }).game;
        assert.throws(() => applyMove(later, { t: 'swap', a: 2, b: 3, ms: 499 }), /Bad move time/);
    });

    test('applyMove does not change the game it was given', () => {
        const game = createGame({ level: 'intermediate', seed: 1 });
        const before = JSON.stringify(game);
        applyMove(game, { t: 'swap', a: 0, b: 1, ms: 1 });
        assert.equal(JSON.stringify(game), before);
    });
});
