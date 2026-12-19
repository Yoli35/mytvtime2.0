/**
 * Carrousel 3D : les cartes sont réparties sur un cylindre qui tourne en continu.
 *
 * - La rotation est pilotée par une boucle requestAnimationFrame qui écrit "transform" à chaque image.
 *   (Une animation Web Animations sur le transform du conteneur en preserve-3d est exécutée sur le GPU par
 *   Safari stable, qui aplatit alors la scène : cartes mal disposées. La version Outils, en style inline, est correcte.)
 * - Pause / survol : la boucle n'avance plus l'angle et s'arrête ; reprise exactement au même angle.
 * - Les flèches ajoutent une carte (theta degrés) progressivement, en pause comme en rotation,
 *   et fixent le sens de la rotation automatique.
 *
 * refresh() recalcule tout après un remplacement des cartes (nouvelle sélection de séries).
 */
export class Carousel {
    constructor() {
        this.scene = null;
        this.carousel = null;
        this.cells = [];
        this.theta = 0;
        this.secondsPerCard = 2;
        this.way = -1;           // -1 : sens par défaut (angles croissants), 1 : sens inverse (flèche gauche)
        this.stepDuration = 600; // Durée du pas d'une flèche (ms)
        this.stepToken = 0;      // Invalide les pas en cours lors d'un changement de sens
        this.angle = 0;          // Angle courant du cylindre (deg)
        this.pendingSteps = 0;   // Pas de flèche en cours : la boucle doit continuer même en pause
        this.frameId = null;
        this.lastTime = null;
        this.paused = false;     // Pause demandée par le bouton
        this.hovered = false;
    }

    init() {
        this.scene = document.querySelector('.carousel-scene');
        if (!this.scene) return;
        this.carousel = this.scene.querySelector('.carousel-3d');

        this.scene.querySelector('.button.left').addEventListener('click', () => this.step(1));
        this.scene.querySelector('.button.right').addEventListener('click', () => this.step(-1));
        this.pauseButton = this.scene.querySelector('.button.pause');
        this.pauseButton?.addEventListener('click', () => this.togglePause());

        // Si la largeur de la fenêtre change, on recalcule le rayon
        window.addEventListener('resize', () => this.position());

        // Interruption sur la souris (un onglet caché ne reçoit pas de requestAnimationFrame : rien à faire pour visibilitychange)
        this.carousel.addEventListener('mouseenter', () => {
            this.hovered = true;
            this.update();
        });
        this.carousel.addEventListener('mouseleave', () => {
            this.hovered = false;
            this.update();
        });

        this.refresh();
    }

    refresh() {
        if (!this.carousel) return;
        this.cells = [...this.carousel.querySelectorAll('.carousel-card')];
        this.theta = this.cells.length ? 360 / this.cells.length : 0;
        this.stepToken++;
        this.pendingSteps = 0;
        this.position();
        this.render();
        this.update();
    }

    position() {
        const cellCount = this.cells.length;
        if (!cellCount) return;
        const rect = this.scene.getBoundingClientRect();
        const maxWidth = Math.min(1024, rect.width);
        const radius = 0.9 * maxWidth / 2;
        // Largeur de chaque cellule par rapport au rayon
        const imgWidth3D = 2 * radius * Math.tan(Math.PI / cellCount);
        const imgHeight3D = 3 * imgWidth3D / 2;

        // Ajuster la perspective pour que les cellules soient plus petites au centre
        this.scene.style.perspective = ((32 + maxWidth) / .9) + 'px';
        this.scene.style.height = (1.75 * (imgHeight3D + 16)) + 'px';

        // Positionner chaque cellule dans l'espace 3D
        this.cells.forEach((cell, i) => {
            cell.style.transform = `rotateY(${this.theta * i}deg) translateZ(${radius}px)`;
            // Largeur explicite : sans elle, la carte (position absolue) prend la largeur de son contenu,
            // que Safari stable résout avec la taille réelle du poster (cartes trop larges et décentrées)
            cell.style.width = imgWidth3D + 'px';
            cell.style.height = (imgHeight3D + 16) + 'px';
            cell.style.marginBlockStart = ((imgHeight3D + 16) / -2) + 'px';
            cell.style.marginInlineStart = (imgWidth3D / -2) + 'px';
        });
    }

    get playing() {
        return !this.paused && !this.hovered && this.cells.length > 0;
    }

    // Vitesse de rotation automatique : une carte toutes les "secondsPerCard" secondes
    get degreesPerMs() {
        return this.theta / (this.secondsPerCard * 1000);
    }

    render() {
        this.carousel.style.transform = `rotateY(${this.angle}deg)`;
    }

    // Démarre la boucle si elle ne tourne pas déjà
    run() {
        if (this.frameId !== null) return;
        this.lastTime = null;
        this.frameId = requestAnimationFrame(now => this.tick(now));
    }

    tick(now) {
        // Écart borné : après un onglet caché ou une saccade, pas de bond du cylindre
        const elapsed = this.lastTime === null ? 0 : Math.min(100, now - this.lastTime);
        this.lastTime = now;
        if (this.playing) {
            this.angle = (this.angle - this.way * this.degreesPerMs * elapsed) % 360;
        }
        this.render();
        // Ni rotation, ni pas en cours : on arrête la boucle (relancée par update() ou step())
        this.frameId = (this.playing || this.pendingSteps > 0) ? requestAnimationFrame(t => this.tick(t)) : null;
    }

    // Flèche : une carte dans le sens demandé, qui devient aussi le sens de la rotation automatique.
    step(way) {
        if (way !== this.way) {
            this.stepToken++;    // Un pas en cours dans l'ancien sens partirait dans le mauvais sens
            this.pendingSteps = 0;
            this.way = way;
        }
        const token = this.stepToken;
        const shift = -way * this.theta;
        const easeOut = t => 1 - (1 - t) ** 3;
        const start = performance.now();
        let done = 0;
        this.pendingSteps++;
        const frame = now => {
            if (token !== this.stepToken) return;
            const target = easeOut(Math.min(1, (now - start) / this.stepDuration));
            // Incrément (et non valeur absolue) : se cumule avec la rotation et avec d'autres clics
            this.angle += (target - done) * shift;
            done = target;
            if (done < 1) requestAnimationFrame(frame);
            else this.pendingSteps--;
        };
        requestAnimationFrame(frame);
        this.run();
    }

    togglePause() {
        this.paused = !this.paused;
        const button = this.pauseButton;
        button.classList.toggle('paused', this.paused);
        button.title = this.paused ? button.dataset.titleResume : button.dataset.titlePause;
        button.setAttribute('aria-pressed', String(this.paused));
        this.update();
    }

    // En pause (bouton) ou survolé : figé ; les flèches restent actives
    update() {
        if (this.playing) this.run();
    }
}
