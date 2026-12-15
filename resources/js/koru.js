/*
 * Koru: the forum's own script. No build step.
 */
(() => {
    let timer;

    // A response shows a toast with an HX-Trigger header, such as {"koru:toast": {"message": "Saved."}}.
    document.addEventListener('koru:toast', ({ detail }) => {
        const toast = document.querySelector('.koru-toast');

        if (toast === null) {
            return;
        }

        toast.textContent = detail.message;

        clearTimeout(timer);
        timer = setTimeout(() => {
            toast.textContent = '';
        }, 6000);
    });
})();
