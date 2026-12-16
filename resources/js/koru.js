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

    const ago = new Intl.RelativeTimeFormat(document.documentElement.lang || undefined, { numeric: 'auto' });
    const units = [['year', 31536000], ['month', 2592000], ['week', 604800], ['day', 86400], ['hour', 3600], ['minute', 60], ['second', 1]];

    // A cached page says how long ago things were when it was built.
    const refreshTimes = () => {
        for (const time of document.querySelectorAll('.koru time[datetime]')) {
            const seconds = Math.max(0, (Date.now() - Date.parse(time.dateTime)) / 1000);
            const [unit, length] = units.find(([, size]) => seconds >= size) ?? ['second', 1];

            // "now" for less than a minute
            time.textContent = ago.format(unit === 'second' ? 0 : -Math.floor(seconds / length), unit);
        }
    };

    refreshTimes();
    document.addEventListener('htmx:after:swap', refreshTimes);
})();
