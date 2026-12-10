/**
 * Dialogue affiché quand TMDB propose une nouvelle version d'un résumé localisé corrigé à la main.
 */
export class OverviewConflict {
    constructor() {
        this.dialog = document.querySelector('.overview-conflict-dialog');
        if (!this.dialog) return;

        this.id = this.dialog.getAttribute('data-id');
        this.url = this.dialog.getAttribute('data-url');
        this.tmdbOverview = this.dialog.querySelector('.text[data-overview]').getAttribute('data-overview');
        this.error = this.dialog.querySelector('.error');

        this.dialog.querySelectorAll('button[value="keep"], button[value="tmdb"]').forEach(button => {
            button.addEventListener('click', () => this.resolve(button.value));
        });
        this.dialog.querySelector('button[value="later"]').addEventListener('click', () => this.dialog.close());

        this.dialog.showModal();
    }

    resolve(choice) {
        const buttons = this.dialog.querySelectorAll('button');
        buttons.forEach(button => button.disabled = true);
        this.error.textContent = '';

        fetch(this.url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({choice: choice, tmdbOverview: this.tmdbOverview})
        })
            .then(response => response.json())
            .then(data => {
                if (!data.success) throw new Error('Overview conflict not resolved');
                this.updateOverview(data.overview);
                this.dialog.close();
            })
            .catch(() => {
                this.error.textContent = this.error.getAttribute('data-message');
                buttons.forEach(button => button.disabled = false);
            });
    }

    updateOverview(overview) {
        const content = document.querySelector('.localized.overview[data-id="' + this.id + '"] .content');
        if (!content) return;
        content.setAttribute('data-overview', overview);
        content.textContent = '';
        overview.split('\n').forEach((line, index) => {
            if (index) content.appendChild(document.createElement('br'));
            content.appendChild(document.createTextNode(line));
        });
    }
}
