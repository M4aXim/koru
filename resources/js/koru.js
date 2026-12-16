/*
 * Koru: the forum's own script. No build step.
 */
(() => {
    let timer;

    const showToast = (message) => {
        const toast = document.querySelector('.koru-toast');

        if (toast === null) {
            return;
        }

        toast.textContent = message;

        clearTimeout(timer);
        timer = setTimeout(() => {
            toast.textContent = '';
        }, 6000);
    };

    // A response shows a toast with an HX-Trigger header, such as {"koru:toast": {"message": "Saved."}}.
    document.addEventListener('koru:toast', ({ detail }) => showToast(detail.message));

    // Gives a form the hidden fields of a fresh page, as its CSRF token may be used up.
    const refreshForm = async (form) => {
        const response = await fetch(location.href);
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');

        // The session is gone, and its token with it, so the CSRF check refused the post before Koru saw it. The page to
        // start a topic redirects guests to the one to sign in.
        if (response.redirected || page.querySelector('.koru[data-guest]') !== null) {
            form.dataset.sessionEnded = '';
            showToast(form.dataset.signedOut);

            return;
        }

        for (const field of form.querySelectorAll('input[type="hidden"]')) {
            // A new start would have the member wait again. Only a new session needs one.
            if (field.name !== 'started' || 'sessionEnded' in form.dataset) {
                field.value = page.querySelector(`.koru-form input[name="${CSS.escape(field.name)}"]`)?.value ?? field.value;
            }
        }
    };

    // A post that led neither to its page nor to a form with what is wrong, such as when the network or the session is
    // gone. The form is still there.
    document.addEventListener('htmx:finally:request', ({ detail: { ctx } }) => {
        const form = ctx.sourceElement;

        if (!form.matches('.koru-form') || ctx.response?.status === 422 || ctx.hx?.redirect) {
            return;
        }

        if (!ctx.hx?.trigger) {
            // With no answer, or a proxy's, the post may have been saved.
            showToast((ctx.response?.status ?? 504) < 500 ? form.dataset.failed : form.dataset.unsure);
        }

        refreshForm(form).catch(() => {
            // Still offline. The next try gets here again.
        });
    });

    const locale = document.documentElement.lang || undefined;
    // Not `auto`, which calls anything from 7 to 13 days ago "last week".
    const ago = new Intl.RelativeTimeFormat(locale);
    const now = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' }).format(0, 'second');
    const units = [['year', 31536000], ['month', 2592000], ['week', 604800], ['day', 86400], ['hour', 3600], ['minute', 60], ['second', 1]];

    // A cached page says how long ago things were when it was built.
    const refreshTimes = () => {
        for (const time of document.querySelectorAll('.koru time[datetime]')) {
            const seconds = Math.max(0, (Date.now() - Date.parse(time.dateTime)) / 1000);
            const [unit, length] = units.find(([, size]) => seconds >= size) ?? ['second', 1];

            time.textContent = unit === 'second' ? now : ago.format(-Math.floor(seconds / length), unit);
        }
    };

    refreshTimes();
    document.addEventListener('htmx:after:swap', refreshTimes);
})();
