// Home intro: the color wheel spins on "Spin to Begin", then the modes appear.
// In the same browser session the intro is skipped.

const intro = document.querySelector('[data-qz-intro]');
if (intro) {
    const wheel = intro.querySelector('[data-qz-wheel]');
    const button = intro.querySelector('[data-qz-spin]');
    const KEY = 'qz.introSeen';

    const open = () => intro.classList.add('is-open');
    let seen = false;
    try {
        seen = window.sessionStorage.getItem(KEY) === '1';
    } catch {
        /* ignore */
    }
    if (seen) open();

    button.addEventListener('click', () => {
        window.dispatchEvent(new CustomEvent('qz:spin-to-begin'));
        wheel.classList.add('is-spinning');
        setTimeout(open, 1100);
        try {
            window.sessionStorage.setItem(KEY, '1');
        } catch {
            /* ignore */
        }
    });
}
