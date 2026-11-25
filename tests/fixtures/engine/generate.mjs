// Generates cases.json: shared test cases that the JS engine and the PHP engine must both pass.
// Run: node tests/fixtures/engine/generate.mjs   (re-run only when the game rules change on purpose)

import { writeFileSync } from 'node:fs';
import { createRng } from '../../../resources/js/game/rng.js';
import {
    LEVELS,
    applyMove,
    createBoard,
    createGame,
    isSolved,
    listMoves,
    moveBoard,
    replay,
    scrambleCells,
    summary,
    targetCells,
} from '../../../resources/js/game/engine.js';

const levels = Object.keys(LEVELS);
const pick = (rng, list) => list[rng.int(list.length)];
const sameBoard = (a, b) => a.cells.every((v, i) => v === b.cells[i]) && a.ids.every((v, i) => v === b.ids[i]);

// 1. Random numbers
const rngCases = [0, 1, 42, 123456789, 4294967295].map((seed) => {
    const rng = createRng(seed);
    return { seed, values: Array.from({ length: 12 }, () => rng.next()) };
});

// 2. Scrambles
const scrambles = levels.flatMap((level) =>
    [7, 2024, 3141592653].map((seed) => ({ level, seed, cells: scrambleCells(LEVELS[level].n, seed) })),
);

// 3. Random games: legal moves with random timing (some inside, some outside the bonus window)
const games = levels.flatMap((level, li) =>
    [11, 99].map((seed) => {
        const rng = createRng(seed * 31 + li);
        let game = createGame({ level, seed });
        const moves = [];
        const perMove = [];
        let ms = 0;
        const count = { beginner: 150, intermediate: 120, advanced: 90, 'world-renown': 70 }[level];
        for (let i = 0; i < count && !game.won; i++) {
            ms += rng.int(4) === 0 ? 5000 + rng.int(30000) : rng.int(3000);
            const move = { ...pick(rng, listMoves(game.board)), ms };
            const result = applyMove(game, move);
            game = result.game;
            moves.push(move);
            perMove.push([game.points, game.moves, result.matched.length]);
        }
        return { level, seed, moves, perMove, summary: summary(game) };
    }),
);

// 4. Invalid moves: each must be rejected with this exact message
const invalid = [];
{
    const level = 'beginner';
    const seed = 5;
    const game = createGame({ level, seed });
    const firstSlide = listMoves(game.board).find((m) => m.t === 'slide');
    const emptyCenter = { t: 'slide', axis: 'r', line: 2, at: 2, dir: 1, steps: 1, ms: 10 };
    const cases = [
        [{ t: 'jump', ms: 10 }, 'Unknown move'],
        [{ ...firstSlide }, 'Bad move time'],
        [{ ...firstSlide, ms: 1.5 }, 'Bad move time'],
        [{ ...firstSlide, axis: 'x', ms: 10 }, 'Bad axis'],
        [{ ...firstSlide, line: 6, ms: 10 }, 'Bad line'],
        [{ ...firstSlide, at: -1, ms: 10 }, 'Bad position'],
        [{ ...firstSlide, dir: 2, ms: 10 }, 'Bad direction'],
        [{ ...firstSlide, steps: 0, ms: 10 }, 'Bad steps'],
        [emptyCenter, 'No sphere there'],
        [{ t: 'slide', axis: 'r', line: 0, at: 0, dir: 1, steps: 1, ms: 10 }, 'Row is blocked'],
        [{ t: 'slide', axis: 'r', line: 2, at: 0, dir: 1, steps: 3, ms: 10 }, 'Row is blocked'],
        [{ t: 'spin', axis: 'r', line: 2, at: 0, deg: 180, ms: 10 }, 'Only a row inside the center can spin'],
        [{ t: 'spin', axis: 'r', line: 0, at: 2, deg: 180, ms: 10 }, 'Only a row inside the center can spin'],
        [{ t: 'spin', axis: 'r', line: 2, at: 2, deg: 90, ms: 10 }, 'Bad spin angle'],
        [{ t: 'swap', a: 0, b: 4, ms: 10 }, 'Pick two different outer Quarters'],
        [{ t: 'swap', a: 3, b: 3, ms: 10 }, 'Pick two different outer Quarters'],
        [{ t: 'swap', a: '0', b: 1, ms: 10 }, 'Pick two different outer Quarters'],
    ];
    // prefix moves so "Bad move time" has a previous time to go back from
    const prefix = [{ ...firstSlide, ms: 50 }];
    for (const [bad, error] of cases) {
        const usePrefix = error === 'Bad move time';
        invalid.push({ level, seed, moves: usePrefix ? prefix : [], bad: usePrefix ? { ...bad, ms: bad.ms ?? 20 } : bad, error });
    }
    // a run that sticks out of the center can't spin
    invalid.push({
        level,
        seed,
        moves: [{ t: 'slide', axis: 'r', line: 2, at: 0, dir: 1, steps: 1, ms: 5 }],
        bad: { t: 'spin', axis: 'c', line: 2, at: 2, deg: 180, ms: 10 },
        error: 'Only a row inside the center can spin',
    });
}

// 5. Solvable boards: scramble a solved board with moves that can be undone exactly, then undo them.
const wins = levels.flatMap((level, li) =>
    [3, 8].map((seed) => {
        const n = LEVELS[level].n;
        const rng = createRng(seed * 977 + li);
        let board = createBoard(n, targetCells(n));
        const undo = [];
        while (undo.length < 12) {
            const move = pick(rng, listMoves(board));
            const next = moveBoard(board, move);
            const inverse = inverseOf(board, next, move);
            // skip moves that can't be undone exactly, and never pass through the solved board
            if (!inverse || isSolved(next)) continue;
            undo.unshift(inverse);
            board = next;
        }
        const cells = [...board.cells];
        // every third move comes after a long pause, so some rows land outside the bonus window
        let ms = 0;
        const moves = undo.map((m, i) => ({ ...m, ms: (ms += i % 3 === 2 ? 40000 : 1000) }));
        const game = replay({ level, cells, moves });
        if (!game.won) throw new Error('undo did not solve the board');
        return { level, cells, moves, summary: summary(game) };
    }),
);

function inverseOf(before, after, move) {
    let candidate;
    if (move.t === 'swap') candidate = move;
    else if (move.t === 'spin') candidate = move;
    else candidate = { ...move, at: move.at + move.dir * move.steps, dir: -move.dir };
    try {
        return sameBoard(moveBoard(after, candidate), before) ? candidate : null;
    } catch {
        return null;
    }
}

const out = { rng: rngCases, scrambles, games, invalid, wins };
writeFileSync(new URL('./cases.json', import.meta.url), JSON.stringify(out) + '\n');
console.log(
    `cases.json: ${rngCases.length} rng, ${scrambles.length} scrambles, ${games.length} games ` +
        `(${games.reduce((s, g) => s + g.moves.length, 0)} moves, ${games.filter((g) => g.summary.won).length} won), ` +
        `${invalid.length} invalid, ${wins.length} wins`,
);
