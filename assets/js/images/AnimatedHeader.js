export class AnimatedHeader {
    constructor(images) {
        this.aspectRatio = null;
        this.orientation = null;

        this.posters = images['posters'];
        this.posterUrl = images['posterUrl'];
        this.posterIndex = 0;
        this.posterCount = this.posters.length;
        this.backdrops = images['backdrops'];
        this.backdropUrl = images['backdropUrl'];
        this.backdropIndex = 0;
        this.backdropCount = this.backdrops.length;

        this.slides = document.querySelector('.header .animated-header .slides');
        this.slideDivs = null;
        this.currentSlideIndex = 0;
        this.duration = 10 * 1000;
        this.idleTimeout = -1;

        this.startAnimation = this.startAnimation.bind(this);
        this.headerAspectRation = this.headerAspectRation.bind(this);

        this.switchSlide = this.switchSlide.bind(this);

        this.init();
    }

    init() {
        console.log(('Animated Header initialized'));
        if (this.posters.length < 2 || this.backdrops.length < 2) {
            return;
        }

        document.addEventListener("visibilitychange", () => {
            // Cachée : on arrête le diaporama
            if (document.hidden) this.sleep();
            else this.startAnimation();
        });

        this.headerAspectRation();
        window.addEventListener('resize', this.headerAspectRation);
    }

    headerAspectRation() {
        const header = document.querySelector('div.header');
        const headerWidth = header.offsetWidth;
        const headerHeight = header.offsetHeight;
        const aspectRatio = headerWidth / headerHeight;

        this.aspectRatio = aspectRatio;
        const orientation = aspectRatio > 1 ? 'landscape' : 'portrait';
        if (orientation !== this.orientation) {
            this.orientation = orientation;
            this.startAnimation();
        }
    }

    startAnimation() {
        const backdropDiv = document.querySelector('.header .backdrop');
        backdropDiv.style.opacity = "0";

        if (!this.slideDivs) {
            const slide1Div = document.createElement('div');
            slide1Div.classList.add('slide');
            const img1 = document.createElement('img');
            img1.src = this.orientation === 'portrait' ? this.posterUrl + this.posters[0]['file_path'] : this.backdropUrl + this.backdrops[0]['file_path'];
            slide1Div.appendChild(img1);
            this.slides.appendChild(slide1Div);
            const slide2Div = document.createElement('div');
            slide2Div.classList.add('slide');
            const img2 = document.createElement('img');
            img2.style.opacity = "0";
            setTimeout(() => {
                img2.src = this.orientation === 'portrait' ? this.posterUrl + this.posters[1]['file_path'] : this.backdropUrl + this.backdrops[1]['file_path'];
                slide2Div.appendChild(img2);
                this.slides.appendChild(slide2Div);
                this.slideDivs = [img1, img2];
            }, 1000);
        }

        if (this.idleTimeout !== -1) {
            clearTimeout(this.idleTimeout);
            this.switchSlide();
        } else {
            this.idleTimeout = setTimeout(this.switchSlide, this.duration);
        }
    }

    sleep () {
        if (this.idleTimeout !== -1) {
            clearTimeout(this.idleTimeout);
            this.idleTimeout = -1;
        }
    }


    switchSlide() {
        const i1 = this.currentSlideIndex;
        const i2 = (this.currentSlideIndex + 1) % this.slideDivs.length;
        this.currentSlideIndex = (this.currentSlideIndex + 1) % this.slideDivs.length;

        if (this.orientation === 'portrait') {
            this.posterIndex = (this.posterIndex + 1) % this.posterCount;
            setTimeout(() => this.slideDivs[i1].src = this.posterUrl + this.posters[this.posterIndex]['file_path'], 1000);
            this.slideDivs[i2].src = this.posterUrl + this.posters[(this.posterIndex + 1) % this.posterCount]['file_path'];
        } else {
            this.backdropIndex = (this.backdropIndex + 1) % this.backdropCount;
            setTimeout(() => this.slideDivs[i1].src = this.backdropUrl + this.backdrops[this.backdropIndex]['file_path'], 1000);
            this.slideDivs[i2].src = this.backdropUrl + this.backdrops[(this.backdropIndex + 1) % this.backdropCount]['file_path'];
        }

        this.slideDivs[i1].style.opacity = "0";
        this.slideDivs[i2].style.opacity = "1";
        this.idleTimeout = setTimeout(this.switchSlide, this.duration);
    }
}