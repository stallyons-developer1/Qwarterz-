// Failure messages from the spec (shown when a player gives up on a board).

export const FAILURE_MESSAGES = [
    "It's alright, you'll get 'em next time",
    'You almost had it',
    'Just a few more moves',
    'Get up and try again',
    'You have a few more games left in you!',
    'Relax',
    "Let's do it again",
    'Plan your Work and then Work your Plan',
    "That's ok! You're in it for the long run!",
    "There's no turning back now",
    'You have no choice but to Succeed!',
    "What doesn't kill you only makes you Stronger",
    "That's alright, you're still here!",
    'I see You!',
    'God loves you more than you know',
    'You have a Bright Future',
    'Stick around',
    "You're getting better each time",
];

export function randomFailureMessage() {
    return FAILURE_MESSAGES[Math.floor(Math.random() * FAILURE_MESSAGES.length)];
}
