let self = null;

export class Carousel {
    constructor() {
        self = this;
    }

    init() {
        const scene = document.querySelector('.carousel-scene');
        if (!scene) return;
        /** @type {HTMLElement} */
        const carousel = document.getElementById('carousel');
        const cells = carousel.querySelectorAll('.carousel-card');
        const leftButton = document.querySelector('.button.left');
        const rightButton = document.querySelector('.button.right');
        const cellCount = cells.length;
        const theta = 360 / cellCount;
        let way = -1;
        let intervalId = null;
        let currentIndex = 0;

        const initCellsPosition = () => {
            const rect = scene.getBoundingClientRect();
            const maxWidth = 0.9 * rect.width;
            const radius = maxWidth / 2;
            // calcul de la largeur de chaque cellule par rapport au rayon
            const imgWidth3D = 2 * radius * Math.tan(Math.PI / cellCount);
            const imgHeight3D = (3 * imgWidth3D / 2);

            // Ajuster la perspective pour que les cellules soient plus petites au centre
            scene.style.perspective = ((32 + rect.width) / .9) + 'px';
            scene.style.height = (1.75 * (imgHeight3D + 16)) + 'px';

            // Positionner chaque cellule dans l'espace 3D
            cells.forEach((cell, i) => {
                const angle = theta * i;
                cell.style.transform =
                    `rotateY(${angle}deg) translateZ(${radius}px)`;
                const img = cell.querySelector('img');
                img.style.height = imgHeight3D + 'px';
                cell.style.marginBlockStart = ((imgHeight3D + 16) / -2) + 'px';
                cell.style.marginInlineStart = (imgWidth3D / -2) + 'px';
            });
        }

        // Rotation du carousel
        const rotateCarousel = (direction) => {
            currentIndex += direction;
            const angle = theta * currentIndex * -1;
            carousel.style.transform = `rotateY(${angle}deg)`;
        }

        const stopAutoRotate = () => {
            if (intervalId) {
                clearInterval(intervalId);
                intervalId = null;
            }
        }

        const startAutorotate = () => {
            rotateCarousel(way);
            intervalId = setInterval(() => {
                rotateCarousel(way);
            }, 2000);
        }

        initCellsPosition();

        startAutorotate();

        leftButton.addEventListener('click', () => {
            way = 1;
            rotateCarousel(way);
        });
        rightButton.addEventListener('click', () => {
            way = -1;
            rotateCarousel(way);
        });

        // Si la largeur de la fenêtre change, on recalcule le rayon
        window.addEventListener('resize', initCellsPosition);

        // Si la fenêtre n'est plus visible, on arrête
        window.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                stopAutoRotate();
            }
        });
        // Si la fenêtre redevient visible, on redémarre
        window.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') {
                startAutorotate();
            }
        });
        // Interruption sur la souris
        carousel.addEventListener('mouseenter', stopAutoRotate);
        carousel.addEventListener('mouseleave', startAutorotate);
    }
}