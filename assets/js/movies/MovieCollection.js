/**
 * Page "Collection de films" : ajout des films de la collection à la liste de l'utilisateur,
 * film par film (bouton +) ou tous les films manquants en un clic.
 * Les ajouts passent par l'API utilisée par les champs de recherche (cf. Menu.addThisMedia).
 */
export class MovieCollection {
    constructor(toolTips) {
        this.toolTips = toolTips;
        this.addAllButton = document.getElementById('add-missing-movies');
        this.addButtons = Array.from(document.querySelectorAll('.collection-show .add-movie'));
        this.addingAll = false;

        this.addButtons.forEach(button => {
            button.addEventListener('click', async e => {
                e.preventDefault();
                await this.addMovie(button);
                this.updateAddAllButton();
            });
        });

        if (this.addAllButton) {
            this.addAllButton.addEventListener('click', () => this.addAll());
        }
    }

    missingButtons() {
        return this.addButtons.filter(button => !button.classList.contains('added'));
    }

    /**
     * @param {HTMLButtonElement} button
     * @returns {Promise<boolean>}
     */
    async addMovie(button) {
        if (button.classList.contains('adding') || button.classList.contains('added')) return false;
        button.classList.add('adding');
        try {
            const res = await fetch(button.getAttribute('data-link'), {
                method: 'POST',
                headers: {accept: 'application/json'},
                body: JSON.stringify({watchlist: false, tvTimeList: false, locale: document.documentElement.lang})
            });
            if (!res.ok) throw new Error(res.statusText);
            const json = await res.json();
            if (!json.ok) return false;
            button.classList.add('added');
            button.setAttribute('data-title', button.getAttribute('data-title-added'));
            this.toolTips?.hide();
            return true;
        } catch (err) {
            console.error('error:' + err);
            return false;
        } finally {
            button.classList.remove('adding');
        }
    }

    async addAll() {
        if (this.addingAll) return;
        const buttons = this.missingButtons();
        if (!buttons.length) return;

        this.addingAll = true;
        this.addAllButton.disabled = true;
        this.addAllButton.classList.add('adding');
        const total = buttons.length;
        let done = 0;
        this.setAddAllLabel(this.label('progress', {done: done, total: total}));

        // Ajouts successifs : un appel à TMDB par film non encore en base, inutile de surcharger le serveur
        for (const button of buttons) {
            await this.addMovie(button);
            done++;
            this.setAddAllLabel(this.label('progress', {done: done, total: total}));
        }

        this.addingAll = false;
        this.addAllButton.classList.remove('adding');
        this.updateAddAllButton();
    }

    updateAddAllButton() {
        if (!this.addAllButton || this.addingAll) return;
        const count = this.missingButtons().length;
        if (count === 0) {
            this.addAllButton.disabled = true;
            this.addAllButton.classList.add('done');
            this.setAddAllLabel(this.label('done'));
        } else {
            // Après un échec éventuel, on peut relancer l'ajout des films restants
            this.addAllButton.disabled = false;
            this.setAddAllLabel(this.label(count === 1 ? 'one' : 'many', {count: count}));
        }
    }

    label(name, params = {}) {
        let text = this.addAllButton.getAttribute('data-label-' + name) ?? '';
        Object.entries(params).forEach(([key, value]) => {
            text = text.replace('%' + key + '%', value);
        });
        return text;
    }

    setAddAllLabel(text) {
        this.addAllButton.querySelector('span').textContent = text;
    }
}
