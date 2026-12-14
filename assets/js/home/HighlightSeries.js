import {ToolTips} from "ToolTips";

/**
 * @typedef Globs
 * @type {Object}
 * @property {Array} highlightedSeries
 * @property {String} app_tv_tmdb
 */

/**
 * Séries mises en avant : les affiches et les fonds se succèdent en fondu enchaîné (deux calques par image,
 * comme le diaporama de TvTime). Chaque série n'est affichée qu'une fois, ce que marque un point sous son
 * affiche dans le carrousel ; une fois la liste épuisée, une nouvelle sélection est chargée.
 */
export class HighlightSeries {
    /**
     * @param {Carousel} carousel
     */
    constructor(carousel) {
        this.carousel = carousel;
        this.lang = document.documentElement.lang;
        this.fetchCount = 0;
        this.series = [];
        this.queue = [];        // Index des séries restant à afficher, dans un ordre aléatoire
        this.current = 0;       // Calque visible (0 ou 1)
        this.seriesIndex = 0;
        this.timeoutId = -1;
        this.duration = 20000;  // --highlight-duration
        this.transition = 300;  // --highlight-transition (fondu du texte)
        this.toolTips = new ToolTips();
    }

    /**
     * @param {Globs} globs
     */
    init(globs) {
        this.highlightDiv = document.querySelector(".highlighted-series");
        if (!this.highlightDiv) return;
        this.series = globs.highlightedSeries;
        this.app_tv_tmdb = globs.app_tv_tmdb;
        if (!this.series.length) return;

        this.cardsDiv = document.querySelector(".carousel-scene .carousel-3d");
        this.counterDiv = document.querySelector(".carousel-scene .counter");
        this.loadingDiv = this.highlightDiv.querySelector(".loading");
        this.detailsDiv = this.highlightDiv.querySelector(".details");
        this.posterLink = this.highlightDiv.querySelector(".poster a");
        this.posterImgs = [...this.highlightDiv.querySelectorAll(".poster img")];
        this.backdropImgs = [...this.highlightDiv.querySelectorAll(".backdrop img")];
        this.nameLink = this.detailsDiv.querySelector("a");
        this.nameDiv = this.detailsDiv.querySelector(".name");
        this.overviewDiv = this.detailsDiv.querySelector(".overview");
        this.providerDiv = this.detailsDiv.querySelector(".providers .wrapper");

        const style = getComputedStyle(document.documentElement);
        this.duration = this.parseTime(style.getPropertyValue("--highlight-duration"), this.duration);
        this.transition = this.parseTime(style.getPropertyValue("--highlight-transition"), this.transition);

        // Une seule initialisation : l'infobulle lit "data-title", mis à jour à chaque série
        this.toolTips.init(this.detailsDiv, "highlight");

        this.attachThumbs();
        // La première série est rendue par Twig : elle ouvre la liste
        this.seriesIndex = 0;
        this.markAsViewed(0);
        this.queue = this.shuffledIndexes(1);
        this.schedule();
    }

    // "20s" → 20000, "300ms" → 300
    parseTime(value, fallback) {
        const n = parseFloat(value);
        if (isNaN(n)) return fallback;
        return value.trim().endsWith("ms") ? n : n * 1000;
    }

    shuffledIndexes(start = 0) {
        const indexes = [];
        for (let i = start; i < this.series.length; i++) indexes.push(i);
        for (let i = indexes.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [indexes[i], indexes[j]] = [indexes[j], indexes[i]];
        }
        return indexes;
    }

    attachThumbs() {
        this.series.forEach(series => {
            series['thumb'] = this.cardsDiv?.querySelector("#thumb-" + series['id']);
            series['countDiv'] = series['thumb']?.querySelector(".dot-container");
        });
    }

    markAsViewed(index) {
        const series = this.series[index];
        series['thumb']?.classList.add('active');
        const dot = document.createElement("div");
        dot.classList.add('dot');
        series['countDiv']?.appendChild(dot);
    }

    schedule() {
        clearTimeout(this.timeoutId);
        this.timeoutId = setTimeout(() => this.next(), this.duration);
    }

    async next() {
        // Onglet caché : personne ne verrait le fondu, et on évite de recharger des sélections pour rien
        if (document.hidden) {
            this.schedule();
            return;
        }
        if (!this.queue.length) {
            await this.loadNewSeries();
        } else {
            const index = this.queue.shift();
            await this.show(index);
        }
        this.schedule();
    }

    async show(index) {
        const series = this.series[index];
        const link = this.app_tv_tmdb + series['id'] + "-" + series['slug'];
        const next = 1 - this.current;
        const posterImg = this.posterImgs[next];
        const backdropImg = this.backdropImgs[next];

        // Préchargement sur le calque caché
        posterImg.src = series['poster_path'];
        posterImg.alt = series['name'];
        if (series['backdrop_path']) {
            backdropImg.src = series['backdrop_path'];
        } else {
            backdropImg.removeAttribute('src');
        }
        await Promise.all([
            posterImg.decode().catch(() => null),
            series['backdrop_path'] ? backdropImg.decode().catch(() => null) : null,
        ]);

        // Texte : fondu sortant court, mise à jour, fondu entrant
        this.detailsDiv.classList.remove('show');
        posterImg.style.setProperty('--rotation', (5 * (Math.random() - .5)).toFixed(2) + 'deg');
        this.posterImgs[this.current].classList.remove('visible');
        this.backdropImgs[this.current].classList.remove('visible');
        posterImg.classList.add('visible');
        backdropImg.classList.add('visible');
        this.posterLink.href = link;
        this.current = next;

        this.series[this.seriesIndex]['thumb']?.classList.remove('active');
        this.seriesIndex = index;
        this.markAsViewed(index);

        await new Promise(resolve => setTimeout(resolve, this.transition));
        this.nameLink.href = link;
        this.nameDiv.textContent = series['name'] + (series['year'] ? " (" + series['year'] + ")" : "");
        this.nameDiv.dataset.title = series['date'] ?? '';
        this.overviewDiv.textContent = series['overview'];
        this.providerDiv.replaceChildren(...series['watch_providers'].map(provider => this.createProvider(provider)));
        this.detailsDiv.classList.add('show');
    }

    createProvider(provider) {
        const div = document.createElement("div");
        const img = document.createElement("img");
        const name = document.createElement("div");
        div.classList.add('provider');
        img.src = provider['logo_path'];
        img.alt = provider['provider_name'];
        img.title = provider['provider_name'];
        name.innerText = provider['provider_name'];
        name.classList.add('name');
        div.append(img, name);
        return div;
    }

    createCard(series) {
        const card = document.createElement("div");
        const a = document.createElement("a");
        const img = document.createElement("img");
        const dots = document.createElement("div");
        card.classList.add('carousel-card');
        card.id = "thumb-" + series['id'];
        a.href = this.app_tv_tmdb + series['id'] + "-" + series['slug'];
        img.src = series['poster_path'];
        img.alt = series['name'];
        dots.classList.add('dot-container');
        a.append(img, dots);
        card.appendChild(a);
        return card;
    }

    async loadNewSeries() {
        this.loadingDiv.classList.add('show');
        let data = null;
        try {
            const response = await fetch('/' + this.lang + '/load-new-series');
            data = await response.json();
        } catch (error) {
            console.error('Error:', error);
        }
        this.loadingDiv.classList.remove('show');
        // Échec : la file reste vide, nouvel essai au prochain tour
        if (data === null || data.status !== 'success' || !data.series?.length) return;

        this.series = data.series;
        this.cardsDiv?.replaceChildren(...this.series.map(series => this.createCard(series)));
        this.carousel?.refresh();
        this.attachThumbs();

        this.fetchCount++;
        if (this.counterDiv) {
            this.counterDiv.textContent = this.fetchCount;
            this.counterDiv.classList.add('show');
        }

        // L'ancienne série active n'existe plus : son index ne doit pas servir à désactiver une vignette
        this.seriesIndex = 0;
        this.queue = this.shuffledIndexes();
        await this.show(this.queue.shift());
    }
}
