/**
 * Onglet « À venir › Acteurs » de « Ma liste » : défilement infini dans les deux sens.
 * - La liste défile dans son propre conteneur (.coming-actors), sous l'en-tête de la page qui reste visible.
 * - Vers le bas : crédits plus récents (curseur data-after), vers le haut : plus anciens (data-before).
 * - Le curseur est (date, type de média, id TMDB), renvoyé par /api/tv/time/coming/actors.
 * - À l'ajout en haut, la position de lecture est conservée (compensation du défilement).
 */

/* Carte en haut de la zone visible : retrouvée après un rafraîchissement de l'onglet (retour sur la page, minuteur) */
let anchorCursor = null;

export class TvTimeComingActors {
    constructor(container) {
        this.container = container;
        this.list = container.querySelector('.coming-actors-list');
        this.url = container.dataset.url;
        this.cursors = {before: container.dataset.before, after: container.dataset.after};
        this.ended = {before: false, after: false};
        this.loading = {before: false, after: false};
        container.dataset.initialized = '1';

        this.fitHeight();
        window.addEventListener('resize', () => this.fitHeight());

        const anchor = anchorCursor ? this.list.querySelector(`[data-cursor="${anchorCursor}"]`) : null;
        this.scrollToElement(anchor ?? container.querySelector('.coming-actors-today'));

        let ticking = false;
        container.addEventListener('scroll', () => {
            if (ticking) return;
            ticking = true;
            requestAnimationFrame(() => {
                this.saveAnchor();
                ticking = false;
            });
        }, {passive: true});

        /* Observateurs créés après le positionnement, sinon la sentinelle du haut, visible avant le défilement initial, déclencherait un chargement du passé */
        requestAnimationFrame(() => this.observe());
    }

    /**
     * Hauteur du conteneur = hauteur de la fenêtre moins sa position dans la page (en-tête, onglets…).
     */
    fitHeight() {
        if (!this.container.isConnected || !this.container.offsetParent) return;
        const top = this.container.getBoundingClientRect().top + window.scrollY;
        this.container.style.setProperty('--coming-actors-top', `${Math.round(top)}px`);
    }

    scrollToElement(element) {
        if (!element) return;
        this.container.scrollTop += element.getBoundingClientRect().top - this.container.getBoundingClientRect().top;
    }

    saveAnchor() {
        const top = this.container.getBoundingClientRect().top;
        const card = Array.from(this.list.querySelectorAll('.coming-actor-card')).find(c => c.getBoundingClientRect().bottom > top);
        anchorCursor = card?.dataset.cursor ?? null;
    }

    observe() {
        this.observer = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                if (!entry.isIntersecting) return;
                const direction = entry.target.classList.contains('before') ? 'before' : 'after';
                this.load(direction);
            });
        }, {root: this.container, rootMargin: '600px 0px'});
        this.container.querySelectorAll('.coming-actors-sentinel').forEach(sentinel => this.observer.observe(sentinel));
    }

    async load(direction) {
        if (this.loading[direction] || this.ended[direction] || !this.container.isConnected) return;
        this.loading[direction] = true;
        this.container.classList.add('loading-' + direction);
        let failed = false;
        try {
            const params = new URLSearchParams({direction, cursor: this.cursors[direction]});
            const response = await fetch(`${this.url}?${params}`, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const data = await response.json();

            if (data.count) {
                this.insert(data.html, direction);
                this.cursors[direction] = data.cursor;
            }
            this.ended[direction] = data.end;
            if (data.end) {
                this.container.querySelector('.coming-actors-sentinel.' + direction).classList.add('ended');
            }
        } catch (error) {
            console.error('Coming actors:', error);
            /* Pas de relance en boucle : un nouveau passage de la sentinelle réessaiera */
            failed = true;
        } finally {
            this.loading[direction] = false;
            this.container.classList.remove('loading-' + direction);
            if (!failed && !this.ended[direction]) this.recheck(direction);
        }
    }

    insert(html, direction) {
        const template = document.createElement('template');
        template.innerHTML = html;

        if (direction === 'after') {
            this.list.append(template.content);
            return;
        }

        /* Ajout en haut : on mesure un élément de référence avant / après pour compenser le décalage */
        const anchor = this.list.firstElementChild;
        const top = anchor.getBoundingClientRect().top;
        this.list.prepend(template.content);
        this.container.scrollTop += anchor.getBoundingClientRect().top - top;
    }

    /**
     * Si la sentinelle est encore visible après l'insertion (liste courte), l'observateur ne se redéclenche pas : on relance.
     */
    recheck(direction) {
        const sentinel = this.container.querySelector('.coming-actors-sentinel.' + direction);
        const rect = sentinel.getBoundingClientRect();
        const box = this.container.getBoundingClientRect();
        if (rect.bottom >= box.top - 600 && rect.top <= box.bottom + 600) {
            requestAnimationFrame(() => this.load(direction));
        }
    }
}
