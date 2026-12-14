/**
 * Carrousel 3D : les cartes sont réparties sur un cylindre qui tourne en continu.
 *
 * - La rotation automatique est une animation Web Animations sur "transform" : pause() et play()
 *   la figent ou la relancent instantanément, à l'angle exact où elle se trouve.
 * - Le sens et la durée se changent en recalant les keyframes sur l'angle courant (rebase()) : pas de saut.
 * - Les flèches avancent l'animation d'une carte (currentTime + secondsPerCard), progressivement : en pause
 *   comme en rotation. (Une transition CSS sur "rotate" se combinait mal avec l'animation en pause dans
 *   Chrome : l'angle de l'animation était ignoré pendant la transition.)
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
        this.way = -1;          // -1 : sens par défaut, 1 : sens inverse (flèche gauche)
        this.stepDuration = 600; // Durée du pas d'une flèche (ms)
        this.stepToken = 0;     // Invalide les pas en cours lors d'un changement de sens
        this.baseAngle = 0;     // Angle de départ des keyframes courantes
        this.animation = null;
        this.paused = false;    // Pause demandée par le bouton
        this.hovered = false;
    }

    init() {
        this.scene = document.querySelector('.carousel-scene');
        if (!this.scene) return;
        this.carousel = this.scene.querySelector('.carousel-3d');

        this.animation = this.carousel.animate(this.keyframes(), {duration: 1000, iterations: Infinity});

        this.scene.querySelector('.button.left').addEventListener('click', () => this.step(1));
        this.scene.querySelector('.button.right').addEventListener('click', () => this.step(-1));
        this.pauseButton = this.scene.querySelector('.button.pause');
        this.pauseButton?.addEventListener('click', () => this.togglePause());

        // Si la largeur de la fenêtre change, on recalcule le rayon
        window.addEventListener('resize', () => this.position());

        // Interruption sur la souris (un onglet caché n'est pas rendu : rien à faire pour visibilitychange)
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
        this.rebase();
        // Même vitesse qu'avant : une carte toutes les "secondsPerCard" secondes
        this.animation.effect.updateTiming({duration: Math.max(1, this.cells.length) * this.secondsPerCard * 1000});
        this.position();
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
            cell.querySelector('img').style.height = imgHeight3D + 'px';
            cell.style.marginBlockStart = ((imgHeight3D + 16) / -2) + 'px';
            cell.style.marginInlineStart = (imgWidth3D / -2) + 'px';
        });
    }

    // Un tour complet depuis "baseAngle", dans le sens courant (way = -1 → angles croissants)
    keyframes() {
        return [
            {transform: `rotateY(${this.baseAngle}deg)`},
            {transform: `rotateY(${this.baseAngle - 360 * this.way}deg)`},
        ];
    }

    // Les keyframes repartent de l'angle atteint : changer ensuite le sens ou la durée ne provoque pas de saut
    rebase() {
        const duration = this.animation.effect.getTiming().duration;
        const progress = ((this.animation.currentTime ?? 0) % duration) / duration;
        this.baseAngle = (this.baseAngle - 360 * this.way * progress) % 360;
        this.animation.effect.setKeyframes(this.keyframes());
        this.animation.currentTime = 0;
    }

    // Flèche : une carte dans le sens demandé, qui devient aussi le sens de la rotation automatique.
    // Dans le sens courant, avancer d'une carte = avancer l'animation de "secondsPerCard" : le temps ne recule jamais.
    step(way) {
        if (way !== this.way) {
            this.stepToken++;       // Un pas en cours dans l'ancien sens partirait dans le mauvais sens
            this.rebase();          // Angle atteint, calculé avec l'ancien sens…
            this.way = way;
            this.animation.effect.setKeyframes(this.keyframes()); // …puis un tour dans le nouveau sens
        }
        const token = this.stepToken;
        const shift = this.secondsPerCard * 1000;
        const easeOut = t => 1 - (1 - t) ** 3;
        const start = performance.now();
        let done = 0;
        const frame = now => {
            if (token !== this.stepToken) return;
            const target = easeOut(Math.min(1, (now - start) / this.stepDuration));
            // Incrément (et non valeur absolue) : se cumule avec la lecture et avec d'autres clics
            this.animation.currentTime += (target - done) * shift;
            done = target;
            if (done < 1) requestAnimationFrame(frame);
        };
        requestAnimationFrame(frame);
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
        if (this.paused || this.hovered || !this.cells.length) this.animation.pause();
        else this.animation.play();
    }
}
