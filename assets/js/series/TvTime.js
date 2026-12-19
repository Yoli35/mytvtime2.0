import JSConfetti from "js-confetti";
import {PeopleCard} from "PeopleCard";
import {TvTimeComingActors} from "TvTimeComingActors";

let self;

export class TvTime {
    constructor(toolsTips) {
        self = this;
        const globs = JSON.parse(document.querySelector("#global-data").textContent);
        this.tab = globs.tab;
        this.seriesSort = globs.seriesSort;
        this.moviesSort = globs.moviesSort;
        this.seriesKind = globs.seriesKind;
        this.moviesKind = globs.moviesKind;
        this.comingKind = globs.comingKind;
        this.remainingSecondes = globs.remainingSecondes;
        this.intervalId = -1;
        this.toolsTips = toolsTips;
        this.peopleCard = new PeopleCard();

        this.screenSaver = null;

        this.dividerStates = new Map();
        this.initializedDividers = new WeakSet();

        this.getEpisodes = this.getEpisodes.bind(this);
        this.initComponents = this.initComponents.bind(this);

        this.init();
    }

    init() {
        const filterSeriesInput = document.querySelector('#filter-series-input');
        filterSeriesInput?.addEventListener('input', () => {
            this.filterSeries(filterSeriesInput.value.toLowerCase());
        });

        /*const specialsInput = document.querySelector("#filter-series-specials");
        specialsInput.addEventListener('click', () => {
            self.saveSpecials(specialsInput.checked ? 1 : 0);
            if (self.tab === 0) {
                self.getEpisodes();
            }
        });*/

        // Éléments de l'en-tête : jamais remplacés, à n'initialiser qu'une seule fois
        this.initTab();
        this.initWeekCount();
        this.initSortSwitch();
        this.initKindSwitch();
        this.initLayoutSwitch();

        this.initComponents();
        this.initScreenSaver(5);

        if (this.tab === 0) {
            self.fixDetailsDivs(document.querySelector('main .series-tab .wrapper'));
            this.getEpisodeDetails(document);
        }

        document.addEventListener("visibilitychange", () => {
            if (document.visibilityState === 'visible') {
                self.getEpisodes();
            }
        });

        document.addEventListener('tv-time-series-update', () => {
            self.getEpisodes();
        });

        this.intervalId = setInterval(() => {
            self.getEpisodes();
        }, this.remainingSecondes * 1000);
        this.startingTimestamp = Date.now();
        this.displayRemainingTime();
    }

    // Éléments du contenu : réinitialisés après chaque remplacement du wrapper par getEpisodes()
    initComponents() {
        this.initAddEpisodes();
        this.initVotes();
        this.initCopyWatchLinks();
        this.initDividers();
        this.initShowMoreButtons();
        this.initComingActors();
    }

    initComingActors() {
        const container = document.querySelector('.series-tv-time .coming-tab .coming-actors:not([data-initialized])');
        if (container) new TvTimeComingActors(container);
    }

    initScreenSaver(minuteCount) {
        const block = document.querySelector('.screen-saver-block');
        if (!block) return;

        const delay = minuteCount * 60 * 1000;
        let idleTimeout = -1;
        const wake = () => {
            this.stopSlideshow();
            clearTimeout(idleTimeout);
            idleTimeout = setTimeout(() => {
                // Page cachée (autre onglet, fenêtre réduite, session verrouillée…) : personne ne verrait le diaporama
                if (!document.hidden) this.startSlideshow(block).then(r => console.log(r));
            }, delay);
        };
        const sleep = () => {
            this.stopSlideshow();
            clearTimeout(idleTimeout);
        };

        // Il n'existe pas d'événement unique "activité" : on écoute pointeur (souris, tactile, stylet), molette, clavier et défilement.
        // "{capture: true}" pour attraper aussi les "scroll" des éléments internes (l'événement ne remonte pas).
        ['pointermove', 'pointerdown', 'wheel', 'keydown', 'scroll'].forEach(type => {
            document.addEventListener(type, wake, {passive: true, capture: true});
        });
        document.addEventListener("visibilitychange", () => {
            // Cachée : plus de diaporama ni de chargement de lots (et donc de sauvegarde d'images côté serveur)
            if (document.hidden) sleep();
            else wake();
        });
        wake();
    }

    async startSlideshow(block) {
        self.toolsTips.hide();
        const slides = [this.createSlide(), this.createSlide()];
        slides.forEach(slide => block.appendChild(slide));
        const screenSaver = {slides, intervalId: -1};
        this.screenSaver = screenSaver;
        document.body.classList.add('screen-saver');

        // Dimensions de la fenêtre
        const windowWidth = window.innerWidth;
        const windowHeight = window.innerHeight;
        const aspectRatio = windowWidth / windowHeight;

        let batch = await this.fetchSlideshowBatch(aspectRatio);
        if (this.screenSaver !== screenSaver) return; // Arrêté pendant la requête
        if (!batch?.images.length) return;

        // Renouvellement du lot : si la source compte plus de deux fois la limite d'images,
        // un nouveau lot est chargé en tâche de fond et remplace le lot courant au bout de "renewAfterCycles" cycles
        const renewAfterCycles = 2;
        let nextBatch = null, cycles = 0;
        const prefetch = () => {
            if (!batch.renewable) return;
            this.fetchSlideshowBatch(aspectRatio, batch.nextSource).then(b => {
                if (this.screenSaver === screenSaver && b?.images.length) nextBatch = b;
            });
        };
        prefetch();

        let current = 0, index = 0;
        const show = async () => {
            if (index === 0 && cycles >= renewAfterCycles && nextBatch) {
                batch = nextBatch;
                nextBatch = null;
                cycles = 0;
                prefetch();
            } else if (index === 0 && cycles > 0) {
                // Lot conservé : nouvel ordre à chaque cycle
                this.shuffleSlides(batch.images);
            }
            const image = batch.images[index];
            const slide = slides[current];
            const img = slide.querySelector('img');
            img.src = image.src;
            img.alt = image.infos.name;
            if (aspectRatio > 1) {
                img.style.aspectRatio = '16 / 9';
                img.style.height = 'auto';
                img.style.width = 'min(80vw, 120vh)';
            } else {
                img.style.aspectRatio = '2 / 3';
                img.style.height = 'min(80vh, 120vw)';
                img.style.width = 'auto';
            }
            slide.querySelector('.name').textContent = image.infos.name;
            slide.querySelector('.year').textContent = image.infos.year;
            slide.querySelector('.range').textContent = batch.range;
            index = (index + 1) % batch.images.length;
            if (index === 0) cycles++;
            try {
                await img.decode();
            } catch (e) {
                // Image indisponible : on l'affiche quand même (alt)
            }
            if (this.screenSaver !== screenSaver) return; // Arrêté pendant le chargement
            // Le calque réutilisé est invisible depuis la fin de son fondu : on peut remettre son zoom à zéro
            slide.classList.remove('zoom');
            // Rotation animée : angles de départ et de fin entre -4° et 4°
            slide.style.setProperty('--rotation-from', `${(Math.random() * 8 - 4).toFixed(2)}deg`);
            slide.style.setProperty('--rotation-to', `${(Math.random() * 8 - 4).toFixed(2)}deg`);
            void slide.offsetWidth; // Force un reflow pour relancer l'animation
            slides[1 - current].classList.remove('visible');
            slide.classList.add('visible', 'zoom');
            current = 1 - current;
        };
        void show();
        if (batch.images.length > 1 || batch.renewable) {
            this.screenSaver.intervalId = setInterval(show, 6000);
        }
    }

    // Mélange de Fisher-Yates, sans que la dernière image du cycle précédent ouvre le suivant
    shuffleSlides(images) {
        if (images.length < 2) return;
        const last = images[images.length - 1];
        for (let i = images.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [images[i], images[j]] = [images[j], images[i]];
        }
        if (images[0] === last) {
            const j = 1 + Math.floor(Math.random() * (images.length - 1));
            [images[0], images[j]] = [images[j], images[0]];
        }
    }

    // Lot d'images des séries ou des films de l'utilisateur, sans doublons, dans un ordre aléatoire
    async fetchSlideshowBatch(aspectRatio, source = null) {
        const params = new URLSearchParams({aspectRatio});
        if (source) params.set('source', source);
        try {
            const response = await fetch(`/api/tv/time/posters?${params}`);
            const data = await response.json();
            const seen = new Map();
            data.images.forEach(image => {
                if (!seen.has(image.image_path)) seen.set(image.image_path, {name: image.name, year: image.year});
            });
            return {
                images: [...seen].map(([src, infos]) => ({src, infos})),
                range: data.range,
                source: data.source,
                nextSource: data.nextSource,
                renewable: data.renewable,
            };
        } catch (error) {
            console.error('Error:', error);
            return null;
        }
    }

    stopSlideshow() {
        if (!this.screenSaver) return;
        clearInterval(this.screenSaver.intervalId);
        this.screenSaver.slides.forEach(slide => slide.remove());
        this.screenSaver = null;
        document.body.classList.remove('screen-saver');
    }

    createSlide() {
        const slide = document.createElement('div');
        slide.classList.add('screen-saver-slide');
        const poster = document.createElement('div');
        poster.classList.add('poster');
        const img = document.createElement('img');
        const year = document.createElement('div');
        year.classList.add('year');
        poster.append(img, year);
        const infos = document.createElement('div');
        infos.classList.add('infos');
        const name = document.createElement('div');
        name.classList.add('name');
        const range = document.createElement('div');
        range.classList.add('range');
        infos.append(name, range);
        slide.append(poster, infos);
        return slide;
    }

    initTab() {
        this.setFirstTab(this.tab);
        this.changeTab(this.tab, false);

        const seriesTabNameDiv = document.querySelector('.series-tv-time header .series-tab-name');
        const moviesTabNameDiv = document.querySelector('.series-tv-time header .movies-tab-name');
        const comingTabNameDiv = document.querySelector('.series-tv-time header .coming-tab-name');

        seriesTabNameDiv?.addEventListener('click', () => {
            this.changeTab(0);
        });
        moviesTabNameDiv?.addEventListener('click', () => {
            this.changeTab(1);
        });
        comingTabNameDiv?.addEventListener('click', () => {
            this.changeTab(2);
        });
    }

    /*initNameFilter() {}*/

    initLayoutSwitch() {
        const displayList = document.querySelector('.series-tv-time header .display-list');
        const displayGrid = document.querySelector('.series-tv-time header .display-grid');

        displayList?.addEventListener('click', () => {
            const wrapper = document.querySelector('.series-tv-time main article.content-tab.active .wrapper');
            wrapper.classList.add('list');
            self.saveLayout(1);
            self.fixDetailsDivs(wrapper);
            /*self.resetDividers();*/
        });
        displayGrid?.addEventListener('click', () => {
            const wrapper = document.querySelector('.series-tv-time main article.content-tab.active .wrapper');
            wrapper.classList.remove('list');
            self.saveLayout(0);
            self.fixDetailsDivs(wrapper);
            /*self.resetDividers();*/
        });
    }

    initSortSwitch() {
        ["#series-sort-menu", "#movies-sort-menu"].forEach(selector => {
            const sortMenu = document.querySelector(selector);
            const activeMenu = sortMenu.querySelector('.active-menu');
            const sortDivs = sortMenu.querySelectorAll('.sort-by');
            self.setActiveMenu(activeMenu, sortMenu.querySelector('li.active'));
            sortDivs.forEach((s) => {
                s.addEventListener('click', (e) => {
                    e.preventDefault();
                    if (s.classList.contains('active')) return;
                    self.getEpisodes(s.dataset.index);
                    sortMenu.querySelector('li.active').classList.remove('active');
                    s.classList.add('active');
                    self.setActiveMenu(activeMenu, s);
                });
            });
        });
    }

    initKindSwitch() {
        ["#series-kind-menu", "#movies-kind-menu", "#coming-kind-menu"].forEach((selector, index) => {
            const kindMenu = document.querySelector(selector);
            if (!kindMenu) return;
            const activeMenu = kindMenu.querySelector('.active-menu');
            const kindDivs = kindMenu.querySelectorAll('.kind-by');
            self.setActiveMenu(activeMenu, kindMenu.querySelector('li.active'));
            kindDivs.forEach((k) => {
                k.addEventListener('click', (e) => {
                    e.preventDefault();
                    const kind = k.dataset.index;
                    if (k.classList.contains('active')) return;
                    self.getEpisodes(null, kind);
                    kindMenu.querySelector('li.active').classList.remove('active');
                    k.classList.add('active');

                    if (index === 0) {
                        const weekFilterContainer = document.querySelector('#filter-series-specials-week').closest('.tab-filter');
                        if (parseInt(kind) < 2) {
                            weekFilterContainer.classList.add('d-none');
                        } else {
                            weekFilterContainer.classList.remove('d-none');
                        }
                    }

                    self.setActiveMenu(activeMenu, k);
                });
            });
        });
    }

    setActiveMenu(activeMenu, item) {
        const left = item.offsetLeft;
        const width = item.offsetWidth;
        activeMenu.style.left = `${left}px`;
        activeMenu.style.width = `${width}px`;
    }

    initWeekCount() {
        const weekInput = document.querySelector("#filter-series-specials-week");
        if (!weekInput) return;
        weekInput.addEventListener('keyup', (e) => {
            if (e.key === 'Enter') {
                self.saveWeek(weekInput.value);
                if (self.tab === 0) {
                    self.getEpisodes();
                }
            }
        });
    }

    initDividers() {
        const dividerDivs = document.querySelectorAll('.series-tv-time main .content-tab .wrapper .divider');
        dividerDivs.forEach(dividerDiv => {
            const contentDiv = dividerDiv.nextElementSibling;
            if (!contentDiv?.classList.contains('content') || this.initializedDividers.has(dividerDiv)) return;

            const tab = dividerDiv.closest('.content-tab').dataset.tabIndex;
            const storageKey = dividerDiv.dataset.content
                ? `mytvtime_2_divider_${tab}_${dividerDiv.dataset.content}`
                : null;
            if (storageKey && !this.dividerStates.has(storageKey)) {
                try {
                    this.dividerStates.set(storageKey, localStorage.getItem(storageKey) === 'folded');
                } catch {
                    // Le stockage peut être indisponible : conserver l'état en mémoire.
                    this.dividerStates.set(storageKey, contentDiv.classList.contains('folded'));
                }
                // Synchronise le cookie (lu par Twig) avec l'état existant
                this.setDividerCookie(storageKey, this.dividerStates.get(storageKey));
            }
            if (storageKey) {
                contentDiv.classList.toggle('folded', this.dividerStates.get(storageKey));
            }
            this.initializedDividers.add(dividerDiv);

            dividerDiv.addEventListener('click', () => {
                const folded = !contentDiv.classList.contains('folded');
                if (folded) {
                    contentDiv.style.height = `${contentDiv.getBoundingClientRect().height}px`;
                    // Appliquer la hauteur avant de démarrer la transition vers zéro.
                    // Force le navigateur à recalculer immédiatement la mise en page du bloc avant de poursuivre
                    void contentDiv.offsetHeight;
                    contentDiv.classList.add('folded');
                    setTimeout(() => {
                        if (contentDiv.isConnected && contentDiv.classList.contains('folded')) {
                            contentDiv.removeAttribute('style');
                        }
                    }, 500);

                } else {
                    contentDiv.style.setProperty('height', `${contentDiv.scrollHeight}px`);
                    contentDiv.classList.remove('folded');
                    setTimeout(() => {
                        if (contentDiv.isConnected && !contentDiv.classList.contains('folded')) {
                            contentDiv.removeAttribute('style');
                            contentDiv.scrollIntoView({behavior: 'smooth', block: 'center'});
                        }
                    }, 500);
                }
                if (storageKey) {
                    this.dividerStates.set(storageKey, folded);
                    this.setDividerCookie(storageKey, folded);
                    try {
                        localStorage.setItem(storageKey, folded ? 'folded' : 'expanded');
                    } catch {
                        // L'état en mémoire reste disponible lors des rafraîchissements AJAX.
                    }
                }
            });
        });
    }

    setDividerCookie(key, folded) {
        // Permet au rendu Twig d'ajouter directement la classe "folded" (voir _wrapper_series.html.twig)
        document.cookie = `${key}=${folded ? 'folded' : 'expanded'}; path=/; max-age=31536000; SameSite=Lax`;
    }

    initShowMoreButtons() {
        const showMoreButtons = document.querySelectorAll('.series-tv-time button.show-more');
        showMoreButtons.forEach(button => {
            button.addEventListener('click', () => {
                const content = button.dataset.content;
                const offset = parseInt(button.dataset.offset);
                this.showMore(button, content, offset);
            });
        });
    }

    showMore(button, content, offset) {
        fetch('/api/tv/time/show-more', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({content, offset}),
        })
            .then(response => response.json())
            .then(data => {
                console.log(data);
                if (!data['new_episode']) return;
                const contentDiv = document.querySelector(`.content[data-content="${content}"]`);
                const newBlockDiv = document.createElement('div');
                newBlockDiv.innerHTML = data['block'];
                const newCards = newBlockDiv.querySelectorAll('.tv-card');
                newCards.forEach(card => contentDiv.insertBefore(card, button));
                const dividerDiv = document.querySelector(`.divider[data-content="${content}"]`);
                const countsSpan = dividerDiv.querySelector('.counts');
                const newCount = offset + data['count'];
                button.dataset.offset = newCount;
                countsSpan.innerHTML = `(${newCount}/${data['total']})`;
            })
            .catch((error) => {
                console.error('Error:', error);
            });
    }

    setFirstTab(index) {
        const seriesTvTimeDiv = document.querySelector('.series-tv-time');
        const activeTabNameDiv = seriesTvTimeDiv.querySelector('header .tab-names .active-tab-name');

        seriesTvTimeDiv.style.setProperty('--active-tab', index);
        setTimeout(() => activeTabNameDiv.style.transition = 'left .2s ease-in-out', 200);
    }

    changeTab(index, save = true) {
        if (save) {
            self.tab = index;
            self.saveTab(index);
        }

        const seriesTvTimeDiv = document.querySelector('.series-tv-time');
        const activeTabNameDiv = seriesTvTimeDiv.querySelector('header .tab-names .active');
        const activeTabHeaderDiv = seriesTvTimeDiv.querySelector('header .tab-headers > div.active');
        const activeContentTab = seriesTvTimeDiv.querySelector('main .content-tab.active');

        activeTabNameDiv.classList.remove('active');
        activeTabHeaderDiv.classList.remove('active');
        activeContentTab.classList.remove('active');

        const newTabHeaderDiv = seriesTvTimeDiv.querySelector(`header .tab-headers div[data-tab-index="${index}"]`);
        const newTabNameDiv = seriesTvTimeDiv.querySelector(`header .tab-names div[data-tab-index="${index}"]`);
        const newContentTab = seriesTvTimeDiv.querySelector(`main .content-tab[data-tab-index="${index}"]`);

        newTabHeaderDiv.classList.add('active');
        newTabNameDiv.classList.add('active');
        newContentTab.classList.add('active');
        /* Les menus d'un en-tête masqué ont été mesurés à 0 : on replace leur indicateur */
        newTabHeaderDiv.querySelectorAll('menu.tab-menu').forEach(menu => {
            const activeMenu = menu.querySelector('.active-menu');
            const activeItem = menu.querySelector('li.active');
            if (activeMenu && activeItem) self.setActiveMenu(activeMenu, activeItem);
        });
        // Loader jusqu'à ce que getEpisodes() ait remplacé le contenu de l'onglet
        if (save) newContentTab.classList.add('loading');

        // Les épisodes non notés ne concernent que l'onglet « Séries ».
        if (index !== 0) {
            seriesTvTimeDiv.querySelector('.last-episode-votes')?.remove();
        }/* else {
            self.initKindSwitch();
            self.initSortSwitch();
        }*/

        seriesTvTimeDiv.style.setProperty('--active-tab', index);

        const h1Spans = seriesTvTimeDiv.querySelectorAll('h1 span');
        h1Spans.forEach(span => span.classList.remove("active"));
        h1Spans[index].classList.add("active");

        const searchBlocks = seriesTvTimeDiv.querySelectorAll('.search-block');
        searchBlocks.forEach(block => block.classList.remove('active'));
        searchBlocks[index].classList.add('active');
    }

    initAddEpisodes() {
        const addBadges = document.querySelectorAll('.series-tv-time .series-tab .add-badge');
        addBadges.forEach(badge => {
            badge.addEventListener('click', (e) => {
                e.preventDefault();
                this.addEpisode(badge);
            })
        });
    }

    filterSeries(needle) {
        const cards = document.querySelectorAll('.series-tv-time .series-tab.active .wrapper .content .tv-card');
        if (needle.length === 0) {
            cards.forEach(card => {
                card.removeAttribute('style');
            });
            return;
        }
        cards.forEach(card => {
            const name = card.querySelector('.name').textContent.toLowerCase();
            if (name.includes(needle)) {
                card.removeAttribute('style');
            } else {
                card.style.display = 'none';
            }
        });
    }

    addEpisode(badge) {
        const seriesId = badge.dataset.seriesId;
        const tmdbId = badge.dataset.tmdbId;
        const episodeId = badge.dataset.episodeId;
        const userEpisodeId = badge.dataset.userEpisodeId;
        const seasonNumber = badge.dataset.seasonNumber;
        const episodeNumber = badge.dataset.episodeNumber;
        const lastEpisode = badge.dataset.lastEpisode;

        const doneBadge = badge.parentElement.querySelector('.done[data-episode-id="' + episodeId + '"]');
        badge.classList.add('d-none');
        doneBadge.classList.remove('d-none');

        fetch('/api/episode/add/' + episodeId, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                episodeNumber: episodeNumber,
                isTvTimePage: true,
                lastEpisode: lastEpisode,
                seasonNumber: seasonNumber,
                seriesId: seriesId,
                showId: tmdbId,
                timezone: 'Europe/Paris',
                userEpisodeId: userEpisodeId,
            })
        })
            .then(response => response.json())
            .then(data => {
                console.log(data);
                self.getEpisodes();
            });
    }

    getEpisodes(sort = null, kind = null) {
        fetch('/api/tv/time/check', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                tab: self.tab,
                sort: sort,
                kind: kind,
            })
        })
            .then(response => response.json())
            .then(data => {
                console.log(data);
                // L'onglet rendu par le serveur (réglage enregistré) fait foi : évite d'injecter
                // la vue d'un onglet dans un autre si la requête croise un changement d'onglet.
                const selector = `.series-tv-time main .content-tab[data-tab-index="${data['data']['tab']}"] .wrapper`;
                const wrapper = document.querySelector(selector);

                const div = document.createElement('div');
                div.innerHTML = data['view'];
                const newWrapper = div.querySelector('.wrapper');
                self.getEpisodeDetails(newWrapper);
                const update = () => {
                    wrapper.replaceWith(newWrapper);
                    newWrapper.closest('.content-tab').classList.remove('loading');
                    self.fixDetailsDivs(document.querySelector(selector));
                };
                let updateDone;
                if (window.ViewTransition && 'types' in ViewTransition.prototype) {
                    updateDone = document.startViewTransition({update: update, types: ['tv-time-series']}).updateCallbackDone;
                } else {
                    update();
                    updateDone = Promise.resolve();
                }
                return updateDone.then(() => data);
            })
            .then(data => {
                if (!data) {
                    return;
                }
                if (data['data']['tab'] !== 0) {
                    document.querySelector('.series-tv-time .last-episode-votes')?.remove();
                }
                if (data['noVoteView']) {
                    const tvTimeDiv = document.querySelector('.series-tv-time');
                    const lastEpisodeVotesDiv = tvTimeDiv.querySelector('.last-episode-votes');
                    const div = document.createElement('div');
                    div.innerHTML = data['noVoteView'];
                    if (lastEpisodeVotesDiv) {
                        lastEpisodeVotesDiv.replaceWith(div.querySelector('.last-episode-votes'));
                    } else {
                        tvTimeDiv.appendChild(div.querySelector('.last-episode-votes'));
                    }
                    self.toolsTips.init(tvTimeDiv.querySelector('.last-episode-votes'));
                }
                self.initComponents();
                self.toolsTips.init(document.querySelector(`.series-tv-time main .content-tab[data-tab-index="${data['data']['tab']}"] .wrapper`));
                /*self.episodesAvailable = data['data']['series']['episodesAvailable'];*/
                self.resetReload(data['data']['remainingSecondes']);
            })
            .catch((error) => {
                console.error('Error:', error);
                // Ne pas laisser un loader tourner indéfiniment
                document.querySelectorAll('.series-tv-time main .content-tab.loading')
                    .forEach(tab => tab.classList.remove('loading'));
            });
    }

    fixDetailsDivs(wrapper) {
        const infosDivs = wrapper.querySelectorAll('.infos');
        const isListLayout = wrapper.classList.contains('list');
        if (isListLayout) {
            infosDivs.forEach(infosDiv => {
                const watchLinksDid = infosDiv.querySelector('.watch-links');
                if (watchLinksDid) {
                    const voteDiv = infosDiv.querySelector('.vote');
                    const doneDiv = infosDiv.querySelector('.done');
                    const extraWidth = watchLinksDid.getBoundingClientRect().width + 56 + (voteDiv ? 56 : 0) + (doneDiv ? 56 : 0);
                    const detailsDiv = infosDiv.querySelector('.details');
                    detailsDiv.style.maxWidth = 'calc(100% - ' + extraWidth + 'px)';
                }
            });
        } else {
            infosDivs.forEach(infosDiv => {
                const detailsDiv = infosDiv.querySelector('.details');
                detailsDiv.style.width = '100%';
            });
        }
    }

    resetReload(remainingSecondes) {
        this.remainingSecondes = remainingSecondes;
        this.startingTimestamp = Date.now();
        clearInterval(this.intervalId);
        this.intervalId = setInterval(() => {
            this.getEpisodes();
        }, this.remainingSecondes * 1000);
    }

    displayRemainingTime() {
        const remainingTimeElement = document.querySelector('.series-tv-time .remaining-time');
        let n = 0;
        setInterval(() => {
            const currentTimestamp = Date.now();
            const elapsedTime = currentTimestamp - this.startingTimestamp;
            // Display format: hh:mm::ss
            const remainingSeconds = this.remainingSecondes - Math.floor(elapsedTime / 1000);
            const hours = Math.floor(remainingSeconds / 3600);
            const minutes = Math.floor((remainingSeconds % 3600) / 60);
            const seconds = remainingSeconds % 60;
            if (n % 2)
                remainingTimeElement.textContent = `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
            else
                remainingTimeElement.textContent = `${hours.toString().padStart(2, '0')} ${minutes.toString().padStart(2, '0')} ${seconds.toString().padStart(2, '0')}`;
            n++;
        }, 1000);
    }

    getEpisodeDetails(parent) {
        const cards = parent.querySelectorAll('.tv-card');
        if (!cards)
            return;
        const refArray = Array.from(cards).map(card => card.getAttribute('data-ref'));
        // Retirer les éléments null de refArray
        const filteredRefArray = refArray.filter(ref => ref !== null);
        /*console.log(filteredRefArray);*/
        fetch('/api/tv/time/episode/check', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                episodeRefs: filteredRefArray
            })
        })
            .then(response => response.json())
            .then(data => {
                /** @type {Array<{episode_id: number, content: {status: string, name?: string, overview?: string, runtime?: number|null}}>} */
                const updates = data.updates;
                console.log(updates);
                let updatesCount = 0;
                updates.forEach(update => {
                    if (update.content.status !== 'success') {
                        return;
                    }
                    updatesCount++;
                    const episodeCard = document.querySelector(`.series-tv-time .tv-card[data-episode-id="${update.episode_id}"]`);
                    if (episodeCard) {
                        const esnNameDiv = episodeCard.querySelector('.esn-name');
                        if (esnNameDiv) {
                            const nameDiv = esnNameDiv.querySelector('.name');
                            const durationDiv = esnNameDiv.querySelector('.duration');
                            nameDiv.innerText = update.content.name;
                            durationDiv.innerText = update.content.runtime ? '(' + update.content.runtime + ' minutes)' : '';
                            esnNameDiv.classList.add('updated');
                            esnNameDiv.setAttribute('data-title', update.content.name);
                        }
                        if (update.content.overview.length) {
                            episodeCard.dataset.title = update.content.overview;
                            episodeCard.dataset.titleWidth = "40ch";

                            const contentDiv = episodeCard.closest('.content');
                            if (contentDiv && contentDiv.dataset.content === 'ended') {
                                const overviewDiv = episodeCard.querySelector('.overview');
                                if (overviewDiv) {
                                    overviewDiv.innerText = update.content.overview;
                                }
                            }
                        }
                    }
                });
                if (updatesCount > 0) {
                    // Juste le premier bloc 'content'
                    self.toolsTips.init(document.querySelector('.series-tv-time .wrapper .content'));
                }
            })
            .catch((error) => {
                console.error('Error:', error);
            });
    }

    initCopyWatchLinks() {
        const watchLinks = document.querySelectorAll('.series-tv-time .watch-link');
        const voteCardWatchLinks = document.querySelectorAll('.series-tv-time .your-provider');
        const allLinks = [...watchLinks, ...voteCardWatchLinks];
        allLinks.forEach(link => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                navigator.clipboard.writeText(link.dataset.link).then(() => {
                    self.copied(link);
                });
            });
        });
    }

    copied(element) {
        const elRectBound = element.getBoundingClientRect();
        const copiedDiv = document.createElement('div');
        copiedDiv.classList.add('copied');
        copiedDiv.innerText = 'Copied!';
        copiedDiv.style.left = `${elRectBound.left}px`;
        copiedDiv.style.top = document.documentElement.scrollTop + elRectBound.top - 80 + 'px';
        copiedDiv.classList.add('show');
        copiedDiv.classList.add('active');
        document.querySelector('.series-tv-time').appendChild(copiedDiv);
        setTimeout(() => {
            copiedDiv.remove();
        }, 1000);
    }

    initVotes() {
        const lastEpisodeVoteDivs = document.querySelectorAll('.series-tv-time .last-episode-vote');
        lastEpisodeVoteDivs.forEach(div => {
            const castButton = div.querySelector('.submit-vote button.button-cast');
            castButton.addEventListener('click', (e) => {
                e.preventDefault();
                const id = castButton.dataset.id;
                const seasonNumber = castButton.dataset.season;
                const episodeNumber = castButton.dataset.episode;
                const episodeId = div.dataset.id;
                this.showCast(id, seasonNumber, episodeNumber, episodeId);
            });
            const yourVoteDiv = div.querySelector('.your-vote');
            const voteDiv = div.querySelector('.vote');
            const stars = voteDiv.querySelectorAll('.vote-star');
            stars.forEach(star => {
                star.addEventListener('click', (e) => {
                    e.preventDefault();
                    const voteValue = parseInt(star.dataset.vote);
                    const starDivs = voteDiv.querySelectorAll('.vote-star');
                    starDivs.forEach((starDiv, index) => {
                        if (index < voteValue) {
                            starDiv.classList.add('active');
                        } else {
                            starDiv.classList.remove('active');
                        }
                    });
                    voteDiv.dataset.vote = voteValue.toString();
                    yourVoteDiv.textContent = voteValue.toString();
                });
            });
            const button = div.querySelector('.submit-vote button.button-vote');
            button.addEventListener('click', (e) => {
                e.preventDefault();
                if (voteDiv.dataset.vote) {
                    this.addVote(button.dataset.id, parseInt(voteDiv.dataset.vote), parseInt(button.dataset.isLastEpisode));
                } else {
                    stars.forEach((starDiv) => {
                        starDiv.classList.add('rotated');
                    });
                    setTimeout(() => {
                        stars.forEach((starDiv) => {
                            starDiv.classList.remove('rotated');
                        });
                    }, 1400);
                }
            });
        });
    }

    showCast(id, seasonNumber, episodeNumber, episodeId) {
        const tvTimeCastDiv = document.querySelector('.tv-time-cast');
        if (tvTimeCastDiv && tvTimeCastDiv.dataset.episodeId === episodeId) {
            self.dismissCast(episodeId);
            return;
        }
        fetch('/api/tv/time/cast', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                tmdbId: id,
                seasonNumber: seasonNumber,
                episodeNumber: episodeNumber,
                episodeId: episodeId
            })
        })
            .then((response) => response.json())
            .then((data) => {
                console.log(data);
                const tempDiv = document.createElement('div');
                tempDiv.innerHTML = data.block;
                const tvTimeCastDiv = tempDiv.querySelector('.tv-time-cast');
                const tvTimeContainer = document.querySelector('.series-tv-time');
                const homeFooter = document.querySelector('.home-footer');
                tvTimeContainer.insertBefore(tvTimeCastDiv, homeFooter);
                self.peopleCard.init();
                setTimeout(() => tvTimeCastDiv.classList.add('tv-time-cast-loaded'), 0);
            })
            .catch((error) => {
                console.error('Error:', error);
            });
    }

    addVote(id, vote, isLastEpisode) {
        console.log(id, vote, isLastEpisode);
        fetch('/api/episode/vote/' + id, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                vote: vote
            })
        })
            .then((response) => response.json())
            .then((data) => {
                console.log(data);
                self.toolsTips.hide();
                const seriesCard = document.querySelector('.tv-card[data-prev-id="' + id + '"]');
                if (seriesCard) { // Pour les multiples épisodes, la carte n'apparaitra qu'après leurs lectures
                    const seriesCardVoteDiv = seriesCard.querySelector('.vote');
                    seriesCardVoteDiv.innerHTML = vote;
                    if (vote > 9) {
                        seriesCardVoteDiv.classList.add('voted-' + vote);
                    }
                }
                if (isLastEpisode > 0) {
                    const jsConfetti = new JSConfetti();
                    jsConfetti.addConfetti({
                        confettiNumber: 500,
                        confettiColors: [
                            'hsl(28deg 100% 48%)',
                            'hsl(34deg 100% 50%)',
                            'hsl(41deg 100% 50%)',
                            'hsl(48deg 100% 50%)',
                            'hsl(55deg 100% 50%)',
                            'hsl(55deg 99% 66%)',
                            'hsl(56deg 98% 75%)',
                            'hsl(56deg 98% 83%)',
                            'hsl(58deg 100% 90%)',
                            'hsl(58deg 100% 93%)',
                            'hsl(58deg 100% 95%)',
                            'hsl(57deg 100% 98%)',
                            'hsl(0deg 0% 100%)',
                        ],
                    }).then(() => {
                        console.log('Vote for a finale!')
                    });
                }
                self.dismissCast(id);
                const voteDiv = document.querySelector('.last-episode-vote[data-id="' + id + '"]');
                voteDiv.classList.add('closing');
                setTimeout(() => {
                    voteDiv.remove();
                }, 300);
            })
            .catch((error) => {
                console.error('Error:', error);
            });
    }

    dismissCast(episodeId) {
        const tvTimeCastDiv = document.querySelector('.tv-time-cast[data-episode-id="' + episodeId + '"]');
        if (tvTimeCastDiv) {
            /*tvTimeCastDiv.style.opacity = 0;
            tvTimeCastDiv.style.height = '0';*/
            tvTimeCastDiv.classList.remove('tv-time-cast-loaded');
            setTimeout(() => {
                tvTimeCastDiv.remove();
            }, 500);
        }
    }

    saveLayout(layout) {
        console.log(layout);
        fetch('/api/tv/time/layout', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                layout: layout
            })
        })
            .then((response) => response.json())
            .then((data) => {
                console.log(data);
            })
            .catch((error) => {
                console.error('Error:', error);
            });
    }

    saveWeek(week) {
        console.log(week);
        fetch('/api/tv/time/week', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                week: week
            })
        })
            .then((response) => response.json())
            .then((data) => {
                console.log(data);
            })
            .catch((error) => {
                console.error('Error:', error);
            });
    }

    saveTab(tabIndex) {
        console.log(tabIndex);
        fetch('/api/tv/time/tab', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                tabIndex: tabIndex
            })
        })
            .then((response) => response.json())
            .then((data) => {
                console.log(data);
                self.getEpisodes();
            })
            .catch((error) => {
                console.error('Error:', error);
                document.querySelectorAll('.series-tv-time main .content-tab.loading')
                    .forEach(tab => tab.classList.remove('loading'));
            });
    }
}
