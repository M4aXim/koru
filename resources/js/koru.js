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
