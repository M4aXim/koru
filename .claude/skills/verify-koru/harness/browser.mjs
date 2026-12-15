// Browser harness for verify-koru. One daemon per run keeps a Chromium page open
// between commands; each command is a short HTTP call to it.
//
//   node browser.mjs serve <port> <base-url>     the daemon (scripts/browser starts it)
//   node browser.mjs call <port> <cmd> [--flag value ...]
//
// Every action prints what it did and the page it left you on. A miss (no
// match, two matches, a covered target, an unknown command) exits 1.
import http from 'node:http';
import { chromium } from 'playwright';

const TIMEOUT = 5000;

function parseFlags(argv) {
    const flags = {};
    for (let i = 0; i < argv.length; i++) {
        const key = argv[i].replace(/^--/, '');
        const next = argv[i + 1];
        if (next === undefined || next.startsWith('--')) flags[key] = true;
        else { flags[key] = next; i++; }
    }
    return flags;
}

class Miss extends Error {}

class Session {
    constructor(baseUrl) {
        this.baseUrl = baseUrl.replace(/\/$/, '');
        this.events = [];
        this.console = [];
        this.acceptDialogs = false;
    }

    async open() {
        this.browser = await chromium.launch({ headless: true });
        this.context = await this.browser.newContext({ viewport: { width: 1280, height: 720 } });
        this.context.on('page', (page) => { this.watch(page); this.events.push(`window opened: ${page.url() || 'about:blank'}`); });
        this.page = await this.context.newPage();
        this.events = [];
    }

    watch(page) {
        page.on('close', () => this.events.push(`window closed: ${page.url()}`));
        page.on('console', (m) => { if (['error', 'warning'].includes(m.type())) this.console.push(`${m.type()}: ${m.text()}`); });
        page.on('pageerror', (e) => this.console.push(`pageerror: ${e.message}`));
        page.on('response', (r) => { if (r.status() >= 400) this.console.push(`http ${r.status()}: ${r.url()}`); });
        page.on('dialog', async (d) => {
            this.events.push(`dialog ${d.type()} "${d.message()}" ${this.acceptDialogs ? 'accepted' : 'dismissed'}`);
            await (this.acceptDialogs ? d.accept() : d.dismiss());
        });
    }

    // The one element with this role and name, or a Miss that lists what is there instead.
    async target({ role, name, text, exact, nth }) {
        const page = this.page;
        const loc = text !== undefined
            ? page.getByText(text, { exact: exact !== undefined })
            : page.getByRole(role, { name, exact: exact !== undefined });
        const count = await loc.count();
        const label = text !== undefined ? `text "${text}"` : name === undefined ? role : `${role} "${name}"`;
        if (nth !== undefined) {
            if (Number(nth) >= count) throw new Miss(`${label}: asked for match ${nth}, found ${count}`);
            return { loc: loc.nth(Number(nth)), label };
        }
        if (count === 1) return { loc, label };
        if (count === 0) throw new Miss(`no ${label} on ${page.url()}.${await this.namesOf(role)}`);
        throw new Miss(`${count} matches for ${label}; add --exact or --nth N.${await this.namesOf(role)}`);
    }

    async namesOf(role) {
        if (!role) return '';
        const names = await this.page.getByRole(role).evaluateAll((els) => els.map((e) => (e.getAttribute('aria-label') || e.textContent || '').trim().replace(/\s+/g, ' ')).slice(0, 25));
        return names.length ? ` ${role}s here: ${names.map((n) => JSON.stringify(n)).join(', ')}` : ` no ${role}s here.`;
    }

    async focused() {
        const loc = this.page.locator(':focus');
        if (await loc.count() === 0) return 'nothing focused';
        return (await loc.first().ariaSnapshot()).split('\n')[0].replace(/^- /, '');
    }

    async where() {
        const lines = [`now: ${this.page.url()}`, `title: ${await this.page.title()}`];
        if (this.events.length) lines.push(...this.events.splice(0));
        return lines.join('\n');
    }

    url(path) {
        return /^https?:/.test(path) ? path : this.baseUrl + (path.startsWith('/') ? path : `/${path}`);
    }
}

const commands = {
    async goto(s, f) {
        const response = await s.page.goto(s.url(f._ ?? f.path ?? '/'), { waitUntil: 'load' });
        const hops = [];
        for (let r = response?.request().redirectedFrom(); r; r = r.redirectedFrom()) {
            const res = await r.response();
            hops.unshift(`${res?.status()} ${r.url()}`);
        }
        return [...hops.map((h) => `redirect: ${h}`), `status: ${response?.status()}`, await s.where()].join('\n');
    },
    async outline(s, f) {
        const scope = f.role !== undefined || f.text !== undefined ? (await s.target(f)).loc : s.page.locator('body');
        const tree = await scope.ariaSnapshot();
        const out = `url: ${s.page.url()}\ntitle: ${await s.page.title()}\n${tree}`;
        if (f.path) { (await import('node:fs')).writeFileSync(f.path, out + '\n'); return `outline saved to ${f.path}\n${out}`; }
        return out;
    },
    async click(s, f) {
        const { loc, label } = await s.target(f);
        s.acceptDialogs = f['accept-dialog'] !== undefined;
        await loc.click({ timeout: TIMEOUT });
        await s.page.waitForLoadState('load');
        s.acceptDialogs = false;
        return `clicked ${label}\n${await s.where()}`;
    },
    async fill(s, f) {
        const { loc, label } = await s.target(f);
        await loc.fill(String(f.value ?? ''), { timeout: TIMEOUT });
        return `filled ${label} with ${JSON.stringify(await loc.inputValue())}`;
    },
    async clear(s, f) {
        const { loc, label } = await s.target(f);
        await loc.fill('', { timeout: TIMEOUT });
        return `cleared ${label}`;
    },
    async type(s, f) {
        await s.page.keyboard.type(String(f.text ?? ''));
        return `typed ${JSON.stringify(f.text)} into ${await s.focused()}`;
    },
    async press(s, f) {
        await s.page.keyboard.press(f.key);
        await s.page.waitForLoadState('load');
        return `pressed ${f.key}; focus: ${await s.focused()}\n${await s.where()}`;
    },
    async select(s, f) {
        const { loc, label } = await s.target({ ...f, role: f.role ?? 'combobox' });
        const chosen = await loc.selectOption({ label: f.option }, { timeout: TIMEOUT });
        return `chose "${f.option}" (value ${chosen.join(',')}) in ${label}`;
    },
    async check(s, f) {
        const { loc, label } = await s.target(f);
        await loc.setChecked(f.off === undefined, { timeout: TIMEOUT });
        return `${label} is now ${(await loc.isChecked()) ? 'checked' : 'unchecked'}`;
    },
    async 'select-text'(s, f) {
        const got = await s.page.evaluate((needle) => {
            const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
            for (let n = walker.nextNode(); n; n = walker.nextNode()) {
                const at = n.data.indexOf(needle);
                if (at === -1 || !n.parentElement?.checkVisibility()) continue;
                const range = document.createRange();
                range.setStart(n, at);
                range.setEnd(n, at + needle.length);
                getSelection().removeAllRanges();
                getSelection().addRange(range);
                return getSelection().toString();
            }
            return null;
        }, String(f.text));
        if (got === null) throw new Miss(`no visible text "${f.text}" to select`);
        return `selected ${JSON.stringify(got)}`;
    },
    async read(s, f) {
        const { loc, label } = await s.target(f);
        return `${label}:\n${await loc.innerText({ timeout: TIMEOUT })}`;
    },
    async screenshot(s, f) {
        if (!f.path) throw new Miss('give --path');
        await s.page.screenshot({ path: f.path, fullPage: f.full !== undefined });
        return `screenshot saved to ${f.path} (${s.page.url()})`;
    },
    async viewport(s, f) {
        await s.page.setViewportSize({ width: Number(f.width), height: Number(f.height) });
        return `viewport ${f.width}x${f.height}`;
    },
    async windows(s) {
        return s.context.pages().map((p, i) => `${i}${p === s.page ? ' (active)' : ''}: ${p.url()}`).join('\n');
    },
    async window(s, f) {
        const page = s.context.pages()[Number(f.index)];
        if (!page) throw new Miss(`no window ${f.index}`);
        s.page = page;
        await page.bringToFront();
        return await s.where();
    },
    async console(s) {
        const out = s.console.splice(0);
        return out.length ? out.join('\n') : 'no console errors or warnings';
    },
    async where(s) {
        return await s.where();
    },
};

async function serve(port, baseUrl) {
    const session = new Session(baseUrl);
    await session.open();
    // Playwright's own SIGTERM handler closes Chromium but leaves this process (and its server) running.
    for (const signal of ['SIGTERM', 'SIGINT']) {
        process.on(signal, async () => { await session.browser.close().catch(() => {}); process.exit(0); });
    }
    const server = http.createServer(async (req, res) => {
        let body = '';
        for await (const chunk of req) body += chunk;
        const { cmd, flags } = JSON.parse(body || '{}');
        if (cmd === 'stop') { res.end('stopped'); await session.browser.close(); server.close(); return; }
        const run = commands[cmd];
        try {
            if (!run) throw new Miss(`unknown command "${cmd}". Commands: ${Object.keys(commands).join(', ')}, stop`);
            const out = await run(session, flags);
            res.writeHead(200).end(out);
        } catch (e) {
            res.writeHead(e instanceof Miss ? 404 : 500).end(e.message.split('\n')[0] + (e instanceof Miss ? '' : `\n${await session.where().catch(() => '')}`));
        }
    });
    server.listen(Number(port), '127.0.0.1', () => console.log(`browser harness on ${port}`));
}

async function call(port, cmd, argv) {
    const flags = parseFlags(argv.filter((a, i) => !(i === 0 && !a.startsWith('--'))));
    if (argv[0] && !argv[0].startsWith('--')) flags._ = argv[0];
    const res = await fetch(`http://127.0.0.1:${port}/`, { method: 'POST', body: JSON.stringify({ cmd, flags }) });
    const text = await res.text();
    (res.ok ? process.stdout : process.stderr).write(text + '\n');
    process.exit(res.ok ? 0 : 1);
}

const [mode, port, ...rest] = process.argv.slice(2);
if (mode === 'serve') await serve(port, rest[0]);
else if (mode === 'call') await call(port, rest[0], rest.slice(1));
else { console.error('usage: browser.mjs serve <port> <base-url> | call <port> <cmd> [flags]'); process.exit(2); }
