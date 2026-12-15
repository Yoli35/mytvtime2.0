/**
 * Outil d'administration : synchronisation de la filmographie des personnes suivies (PeopleCreditService),
 * équivalent de la commande app:people:credits. Une requête par personne.
 */
export class AdminPeopleCredits {
    constructor() {
        this.form = document.getElementById('people-credits');
        if (!this.form) {
            return;
        }
        this.results = this.form.querySelector('.episodes-check-results');
        this.progress = this.form.querySelector('.episodes-check-progress');
        this.progressFill = this.form.querySelector('.episodes-check-progress-bar-fill');
        this.syncButton = this.form.querySelector('button[value="check"]');
        this.stopButton = this.form.querySelector('button[value="stop"]');
        this.stopped = false;

        this.form.addEventListener('submit', (e) => {
            e.preventDefault();
            this.start();
        });
        this.stopButton.addEventListener('click', () => {
            this.stopped = true;
            this.stopButton.disabled = true;
        });
    }

    async start() {
        const params = {
            tmdbId: parseInt(this.form.elements['tmdbId'].value) || 0,
            userId: parseInt(this.form.elements['userId'].value) || 0,
            neverSyncedOnly: this.form.elements['neverSyncedOnly'].checked,
        };
        const dryRun = this.form.elements['dryRun'].checked;
        const showUpcoming = this.form.elements['showUpcoming'].checked;

        this.results.innerHTML = '';
        this.progressFill.style.width = '0';
        this.stopped = false;
        this.setRunning(true);

        let list;
        try {
            list = (await this.post(this.form.dataset.listUrl, params)).list;
        } catch (error) {
            this.addSummary(['🚫 Error fetching the people list: ' + error.message]);
            this.setRunning(false);
            return;
        }

        const totals = {credits: 0, new: 0, deleted: 0, upcoming: 0, tmdbCalls: 0, errors: 0};
        let done = 0;

        for (let i = 0; i < list.length && !this.stopped; i++) {
            const row = list[i];
            this.progress.textContent = `${i + 1} / ${list.length} — ${row.name}`;
            this.progressFill.style.width = `${(i + 1) / list.length * 100}%`;
            let result;
            try {
                result = (await this.post(this.form.dataset.runUrl, {id: row.id, dryRun})).result;
            } catch (error) {
                result = {status: 'error', message: error.message, upcoming: [], tmdbCalls: 0};
            }
            if (result.status === 'error') {
                totals.errors++;
            } else {
                totals.credits += result.credits;
                totals.new += result.new;
                totals.deleted += result.deleted;
                totals.upcoming += result.upcoming.length;
            }
            totals.tmdbCalls += result.tmdbCalls;
            this.addResult(row, result, showUpcoming);
            done++;
        }

        this.progress.textContent = (this.stopped ? `Stopped — ${done} / ` : '') + `${list.length} people`;
        const verb = dryRun ? 'to ' : '';
        this.addSummary([
            `People: ${done}${done < list.length ? ' / ' + list.length : ''} — errors: ${totals.errors} — TMDB calls: ${totals.tmdbCalls}`,
            `Credits: ${totals.credits} — ${verb}create: ${totals.new} — ${verb}delete: ${totals.deleted} — upcoming: ${totals.upcoming}`,
            dryRun ? 'Dry run: nothing was changed.' : '',
        ].filter(Boolean));
        this.setRunning(false);
    }

    async post(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(body),
        });
        if (!response.ok) {
            const data = await response.json().catch(() => null);
            throw new Error(data?.message ?? `HTTP ${response.status}`);
        }
        return response.json();
    }

    setRunning(running) {
        this.syncButton.disabled = running;
        this.stopButton.disabled = !running;
    }

    addResult(row, result, showUpcoming) {
        const item = document.createElement('div');
        item.classList.add('item', 'status-' + (result.status === 'error' ? 'error' : 'ok'));

        const header = document.createElement('div');
        header.classList.add('item-header');
        const name = document.createElement('span');
        name.classList.add('name');
        name.textContent = row.name;
        const ids = document.createElement('span');
        ids.classList.add('ids');
        const lastSync = row.fetched_at ? `last sync ${row.fetched_at.substring(0, 16)}` : 'never synced';
        ids.textContent = `tmdb ${row.tmdb_id} · people ${row.id} · ${row.follower_count} follower(s) · ${lastSync}`;
        const status = document.createElement('span');
        status.classList.add('status');
        status.textContent = result.status;
        header.append(name, ids, status);
        item.appendChild(header);

        const ul = document.createElement('ul');
        const addLi = (text, level = 'info') => {
            const li = document.createElement('li');
            li.classList.add('level-' + level);
            li.textContent = text;
            ul.appendChild(li);
        };
        if (result.status === 'error') {
            addLi('🚫 ' + result.message, 'error');
        } else {
            addLi(`${result.credits} credits — new: ${result.new} — deleted: ${result.deleted} — upcoming: ${result.upcoming.length} — TMDB calls: ${result.tmdbCalls}`);
            if (showUpcoming) {
                result.upcoming.forEach(credit => {
                    const icon = credit.mediaType === 'tv' ? '📺' : '🎬';
                    const episode = credit.episode ? ` ${credit.episode}` : '';
                    const role = credit.role ? ` — ${credit.role}` : '';
                    addLi(`${icon} ${credit.date}${episode} — ${credit.title}${role}`, 'upcoming');
                });
            }
        }
        item.appendChild(ul);
        this.results.appendChild(item);
        item.scrollIntoView({behavior: 'smooth', block: 'nearest'});
    }

    addSummary(lines) {
        const item = document.createElement('div');
        item.classList.add('item', 'summary');
        lines.forEach(line => {
            const div = document.createElement('div');
            div.textContent = line;
            item.appendChild(div);
        });
        this.results.appendChild(item);
        item.scrollIntoView({behavior: 'smooth', block: 'nearest'});
    }
}
