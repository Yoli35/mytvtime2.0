import {AddCast} from 'AddCast';
import {AnimatedHeader} from 'AnimatedHeader';
import {Diaporama} from 'Diaporama';
import {EpisodeActions} from "EpisodeActions";
import {EpisodeList} from "EpisodeList";
import {FetchEpisodeCards} from "FetchEpisodeCards";
import {FlashMessage} from "FlashMessage";
import {Keyword} from 'Keyword';
import {Location} from "Location";
import {PeopleCard} from "PeopleCard";
import {ToolTips} from 'ToolTips';
import {TranslationsForms} from "TranslationsForms";
import {WatchLinkCrud} from "WatchLinkCrud";

let self = null;

export class Show {
    /**
     * @typedef Crud
     * @type {Object}
     * @property {string} create
     * @property {string} read
     * @property {string} update
     * @property {string} delete
     */

    /**
     * @typedef Api
     * @type {Object}
     * @property {Crud} directLinkCrud
     */

    /** @typedef FilmingLocationImage
     * @type {Object}
     * @property {number} id
     * @property {number} filming_location_id
     * @property {string} path
     */

    /** @typedef FilmingLocation
     * @type {Object}
     * @property {number} id
     * @property {number} is_series
     * @property {number} tmdb_id
     * @property {string} title
     * @property {number} season_number
     * @property {number} episode_number
     * @property {string} location
     * @property {string} description
     * @property {number} latitude
     * @property {number} longitude
     * @property {number} radius
     * @property {number} still_id
     * @property {string} source_name
     * @property {string} source_url
     * @property {string} uuid
     * @property {string} still_path
     * @property {Array.<FilmingLocationImage>} filmingLocationImages
     */

    /**
     * @typedef Globs
     * @type {Object}
     * @property {number} seriesId
     * @property {number} userSeriesId
     * @property {Array} messages
     * @property {Array} providers
     * @property {Array} devices
     * @property {Array} translations
     * @property {Array} images
     * @property {Api} api
     */

    /**
     * @typedef GlobsMap
     * @type {Object}
     * @property {Array.<FilmingLocation>} locations
     * @property {Array} bounds
     * @property {Array} emptyLocation
     * @property {Array} fieldList
     * @property {string} locationImagePath
     * @property {string} poiImagePath
     */
    /**
     * @typedef Source
     * @type {Object}
     * @property {string} name
     * @property {string} path
     * @property {string} logoPath
     */

    /**
     * @typedef Provider
     * @type {Object}
     * @property {string} id
     * @property {string} name
     * @property {string} logoPath
     */
    /**
     * @typedef Link
     * @type {Object}
     * @property {string} id
     * @property {string} name
     * @property {Provider} provider
     * @property {string} url
     */

    constructor(preferredName) {
        self = this;
        this.lang = document.documentElement.lang;
        this.toolTips = new ToolTips();
        this.flashMessage = new FlashMessage();
        this.fetchEpisodeCards = new FetchEpisodeCards(this.toolTips);
        this.preferredName = preferredName;
        this.initialDay = new Date().getDate();

        this.globs = JSON.parse(document.querySelector('div#globs').textContent);
        new AnimatedHeader(this.globs.images);

        this.svgRightArrow = document.querySelector('div#svgs div#arrow-right');
        this.svgRightArrow = this.svgRightArrow.cloneNode(true);
        this.svgRightArrow.removeAttribute('id');
        this.svgCheck = document.querySelector('div#svgs div#check');
        this.svgCheck = this.svgCheck.cloneNode(true);
        this.svgCheck.removeAttribute('id');
    }

    init(menu) {
        this.menu = menu;
        /** @var {Globs} */
        const jsonGlobsObject = this.globs;
        const messages = jsonGlobsObject.messages;
        const providers = jsonGlobsObject.providers;
        const seriesId = jsonGlobsObject.seriesId;
        const seriesName = document.querySelector('span.localization-span, span.name-span').textContent;//jsonGlobsObject.seriesName;
        const userSeriesId = jsonGlobsObject.userSeriesId;
        const translations = jsonGlobsObject.translations;
        const existingImages = jsonGlobsObject.images;
        const api = jsonGlobsObject.api;

        /** var{GlobsMap} */
        const jsonGlobsMap = JSON.parse(document.querySelector('div#globs-map').textContent);
        const fieldList = jsonGlobsMap.fieldList;
        const emptyLocation = jsonGlobsMap.emptyLocation;
        const filmingLocations = jsonGlobsMap.locations;
        const locationImagePath = jsonGlobsMap.locationImagePath;
        console.log(jsonGlobsMap);

        const previousSeries = document.querySelector('.previous-series');
        const nextSeries = document.querySelector('.next-series');
        document.addEventListener('keyup', function (event) {
            // "<" Arrow: Previous series
            if (event.key === "<" && previousSeries) {
                previousSeries.click();
            }
            // ">" Arrow: Next series
            if (event.key === ">" && nextSeries) {
                nextSeries.click();
            }
        });

        document.addEventListener("visibilitychange", () => {
            if (document.visibilityState === 'visible') {
                this.checkDayChange();
            }
        });

        //TODO: Sortir ce code dans un autre module à appeler pour series_show/series.html.twig et series_show/tmdb.html.twig
        const headerDiv = document.querySelector('.series-show .header');
        const infosDiv = headerDiv.querySelector('.infos');
        infosDiv.addEventListener('mouseenter', () => {
            ['.series-name', '.visit-number', '.series-overview', '.more-overviews'].forEach((selector) => {
                const element = headerDiv.querySelector(selector);
                if (element) {
                    element.style.display = element.dataset.display;
                    const scrollHeight = element.scrollHeight;
                    setTimeout(() => {
                        element.style.height = scrollHeight + 'px';
                        element.style.opacity = 1;
                    }, 0);
                }
            });
        });
        infosDiv.addEventListener('mouseleave', () => {
            ['.series-name', '.visit-number', '.series-overview', '.more-overviews'].forEach((selector) => {
                const element = headerDiv.querySelector(selector);
                if (element) {
                    element.style.height = 0;
                    element.style.opacity = 0;
                    setTimeout(() => element.style.display = 'none', 300);
                }
            });
        });
        // Fin du code spécifique à series_show/tmdb.html.twig

        /******************************************************************************
         * cast and crew preferred name change monitoring                             *
         ******************************************************************************/
        window.addEventListener('pageshow', (event) => {
            const nav = performance.getEntriesByType('navigation')[0];
            const cameBack = event.persisted || (nav && nav.type === 'back_forward');

            if (cameBack) {
                this.preferredName.syncFromSessionStorage();
            }
        });

        /******************************************************************************
         * Initialize people cards                                                    *
         ******************************************************************************/
        new PeopleCard();

        const isTmdbPage = document.querySelector('.series-show.tmdb-series');
        if (isTmdbPage) {
            return;
        }

        /******************************************************************************
         * Animation for the progress bar.                                            *
         ******************************************************************************/
        const progressDiv = document.querySelector('.progress');
        if (progressDiv) {
            const progressBarDiv = document.querySelector('.progress-bar');
            const progress = progressDiv.getAttribute('data-value');
            progressBarDiv.classList.add('set');
            progressBarDiv.style.width = progress + '%';
            progressBarDiv.setAttribute('aria-valuenow', progress);
            if (progress === "100") {
                setTimeout(() => {
                    progressDiv.classList.add('full');
                }, 1000);
            }
        }

        /******************************************************************************
         * Display messages if any                                                    *
         ******************************************************************************/
        messages.forEach(message => {
            this.flashMessage.add(message.status, message.message)
        });
        console.log(messages);

        /******************************************************************************
         * Quick links to seasons.                                                    *
         ******************************************************************************/
        const quickLinksDivs = document.querySelectorAll('.quick-links');
        quickLinksDivs.forEach((quickLinksDiv) => {
            const quickLinks = quickLinksDiv.querySelectorAll('.quick-link.enabled');
            quickLinks.forEach(link => {
                link.addEventListener('click', e => {
                    e.preventDefault();
                    const number = e.currentTarget.dataset.number;
                    if (!number) {
                        return;
                    }
                    const selector = '#season-' + number;
                    const target = document.querySelector(selector);
                    target.scrollIntoView({behavior: 'smooth', block: 'center'});
                });
            });
        });

        /******************************************************************************
         * Go to the map section.                                                     *
         ******************************************************************************/
        const goToButtons = document.querySelectorAll('.go-to-button');
        goToButtons.forEach(button => {
            button.addEventListener('click', () => {
                const target = document.querySelector(button.getAttribute('data-target'));
                if (target) {
                    target.scrollIntoView({behavior: 'smooth', block: 'center'});
                }
            });
        });

        /******************************************************************************
         * Fetch localized season overviews.                                          *
         ******************************************************************************/
        const seasonDivs = document.querySelectorAll('.seasons .season');
        this.fetchSeasonOverviews(seriesId, seasonDivs, 0, seasonDivs.length);

        /******************************************************************************
         * Fetch episode stills for each season.                                      *
         ******************************************************************************/
        this.fetchEpisodeCards.init(-1, false, new EpisodeActions(jsonGlobsObject, this.flashMessage, this.toolTips, menu, false));

        /******************************************************************************
         * View episode list                                                          *
         ******************************************************************************/
        new EpisodeList(this.fetchEpisodeCards, jsonGlobsObject, this.flashMessage, this.toolTips, menu);

        /******************************************************************************
         * Old series added?                                                          *
         ******************************************************************************/
        const oldSeriesAddedPanel = document.querySelector('.old-series-added-panel');
        if (oldSeriesAddedPanel) {
            const noThanksButton = oldSeriesAddedPanel.querySelector('button[name="no-thanks"]');
            const yesButton = oldSeriesAddedPanel.querySelector('button[name="yes"]');
            noThanksButton.addEventListener('click', function () {
                oldSeriesAddedPanel.classList.remove("open");
                setTimeout(function () {
                    oldSeriesAddedPanel.remove();
                }, 300);
            });
            yesButton.addEventListener('click', function () {
                fetch('/' + lang + '/series/old/' + seriesId,
                    {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        }
                    }
                ).then(function (response) {
                    if (response.ok) {
                        oldSeriesAddedPanel.classList.remove("open");
                        setTimeout(function () {
                            // Get the url without ? and everything after
                            window.location.href = window.location.href.split('?')[0];
                        }, 1000);
                    }
                });
            });
        }

        /******************************************************************************
         * Diaporama for posters, backdrops, logos                                    *
         ******************************************************************************/
        const diaporama = new Diaporama();
        const posters = document.querySelector('.posters')?.querySelectorAll('img');
        const backdrops = document.querySelector('.backdrops')?.querySelectorAll('img');
        const logos = document.querySelector('.logos')?.querySelectorAll('img');
        // const locationImages = document.querySelector('.locations')?.querySelectorAll('img');
        const locationDBImages = document.querySelectorAll('.image.db');
        diaporama.start(posters);
        diaporama.start(backdrops);
        diaporama.start(logos);
        // diaporama.start(locationImages);
        locationDBImages.forEach(function (locationDBImage) {
            const list = locationDBImage.querySelector('.list');
            if (list) {
                const images = list.querySelectorAll('img');
                diaporama.start(images);
                const image = locationDBImage.querySelector('img');
                diaporama.enable(image);
            } else {
                diaporama.start(locationDBImage.querySelectorAll('img'));
            }
        });

        /******************************************************************************
         * Hide votes when the mouse leaves season div.                               *
         ******************************************************************************/
        if (seasonDivs) {
            seasonDivs.forEach(function (seasonDiv) {
                seasonDiv.addEventListener('mouseleave', function () {
                    const userVotesDiv = seasonDiv.querySelector('.user-votes');
                    if (userVotesDiv) {
                        userVotesDiv.classList.remove("show");
                    }
                });
            });
        }

        /******************************************************************************
         * Remaining time when the schedule is present.                                   *
         ******************************************************************************/
        const remainingDivs = document.querySelectorAll('.remaining');
        remainingDivs.forEach(function (remaining) {
            const span1 = remaining.querySelector('span:first-child');
            const span1Value = span1.textContent;
            const span2 = remaining.querySelector('span:last-child');
            const targetTimestamp = remaining.getAttribute('data-target-ts') * 1000;
            const seasonCompleted = remaining.getAttribute('data-season-completed');
            const upToDate = remaining.getAttribute('data-up-to-date');
            /*const interval = */
            setInterval(() => {
                const now = (new Date().getTime());
                const distance = targetTimestamp - now;
                const distanceAbs = Math.abs(distance);
                const yearCount = 1000 * 60 * 60 * 24 * 365;
                const dayCount = 1000 * 60 * 60 * 24;
                const y = Math.floor(distanceAbs / yearCount);
                const d = Math.floor((distanceAbs / dayCount) % (365 / 12));
                let elapsedTime, days = '';
                if (y) {
                    const monthCount = (yearCount / 12);
                    const m = Math.floor(distanceAbs / monthCount) % 12;
                    elapsedTime = '<code>' + y + ' ' + translations[y > 1 ? 'years' : 'year'] + (m ? ' ' + m + ' ' + translations[m > 1 ? 'months' : 'month'] : '') + (d ? ' ' + d + ' ' + translations[d > 1 ? 'days' : 'day'] : '') + '</code>';
                } else {
                    const h = /*(d === 1 ? 24 : 0) +*/ Math.floor((distanceAbs % dayCount) / (1000 * 60 * 60));
                    const i = Math.floor((distanceAbs % (1000 * 60 * 60)) / (1000 * 60));
                    const s = Math.floor((distanceAbs % (1000 * 60)) / 1000);
                    days = d ? (" " + d + " " + translations[d > 1 ? 'days' : 'day'] + " " + translations['and'] + " ") : "";
                    const hours = (h < 10 ? "0" : "") + h + ":";
                    const minutes = (i < 10 ? "0" : "") + i + ":";
                    const secondes = (s < 10 ? "0" : "") + s;
                    elapsedTime = '<code>' + hours + minutes + secondes + '</code>';
                }

                /*const airDate = new Date(targetTimestamp);
                const currentDate = new Date();*/

                /*const airDay = airDate.getTime();
                const currentDay = currentDate.getTime();
                const airDayOfMonth = airDate.getDate();
                const currentDayOfMonth = currentDate.getDate();*/

                // Si la date est dépassée de moins d'une heure, on arrête le compte à rebours
                if (distance < 0) {
                    if (distanceAbs < 1000 * 3600) {
                        span1.innerHTML = translations["Now"];
                    } else {
                        if (seasonCompleted) {
                            span1.innerHTML = translations["Season completed"];
                        }
                        if (upToDate) {
                            span1.innerHTML = self.svgCheck.outerHTML;
                        }
                        if (!seasonCompleted && !upToDate) {
                            span1.innerHTML = span1Value + ', ' + translations["available"];
                        }
                    }
                    span2.innerHTML = /*self.svgRightArrow.outerHTML + " " +*/ (d ? (days + " ") : "") + elapsedTime;
                } else {
                    /* let dayPart; // today, tomorrow, after tomorrow, x days
                       let day = Math.floor((airDay - currentDay) / (1000 * 3600 * 24));
                      if (day === 0) {
                           if (airDayOfMonth === currentDayOfMonth) {
                               dayPart = translations["Today"] + " ";
                           } else {
                               dayPart = translations["Tomorrow"] + "  ";
                           }
                       } else if (day === 1) {
                           if (currentDayOfMonth - airDayOfMonth === 1) {
                               dayPart = translations["Tomorrow"];
                           } else {
                               dayPart = translations["After tomorrow"] + " ";
                           }
                       } else if (day === 2) {
                           if (currentDayOfMonth - airDayOfMonth === 2) {
                               dayPart = translations["After tomorrow"] + " ";
                           } else {
                               dayPart = "";
                           }
                       } else {
                           dayPart = "";
                       }*/
                    span2.innerHTML = /*dayPart +*/ (d ? (days + " ") : "") + elapsedTime;
                }
            }, 1000);
        });

        /******************************************************************************
         * User's actions: rating, pinned, favorite, remove this series.              *
         ******************************************************************************/
        const userActions = document.querySelector('.user-actions');
        const lang = document.documentElement.lang;
        if (userActions) {
            const stars = userActions.querySelectorAll('.star');
            stars.forEach(function (star) {
                star.addEventListener('click', function () {
                    const active = this.classList.contains('active');
                    const value = active ? 0 : this.getAttribute('data-value');
                    fetch('/api/series/user/rating/' + userSeriesId,
                        {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({rating: value})
                        }
                    ).then(function (response) {
                        if (response.ok) {
                            const transRating = stars[0].parentElement.getAttribute('data-trans-rating').split('|')[lang === 'en' ? 0 : 1];
                            const transStar = stars[0].parentElement.getAttribute('data-trans-star').split('|')[lang === 'en' ? 0 : 1];
                            const transStars = stars[0].parentElement.getAttribute('data-trans-stars').split('|')[lang === 'en' ? 0 : 1];
                            stars.forEach(function (star) {
                                star.classList.remove('active');
                                if (star.getAttribute('data-value') <= value) {
                                    star.setAttribute('data-title', transRating);
                                } else {
                                    const v = star.getAttribute('data-value');
                                    star.setAttribute('data-title', v + ' ' + (v > 1 ? transStars : transStar));
                                }
                            });
                            for (let i = 0; i < value; i++) {
                                stars[i].classList.add('active');
                            }
                        }
                    });
                });
            });

            const pinned = userActions.querySelector('.toggle-pinned-series');
            pinned.addEventListener('click', function () {
                const isPinned = this.classList.contains('pinned');
                fetch('/api/series/user/pinned/' + userSeriesId,
                    {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({newStatus: isPinned ? 0 : 1})
                    }
                ).then(function (response) {
                    if (response.ok) {
                        window.location.reload();
                    }
                });
            });

            const favorite = userActions.querySelector('.toggle-favorite-series');
            favorite.addEventListener('click', function () {
                const isFavorite = this.classList.contains('favorite');
                fetch('/api/series/user/favorite/' + userSeriesId,
                    {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({favorite: isFavorite ? 0 : 1})
                    }
                ).then(function (response) {
                    if (response.ok) {
                        favorite.classList.toggle('favorite');
                        if (favorite.classList.contains('favorite')) {
                            favorite.setAttribute('data-title', translations['Remove from favorites']);
                        } else {
                            favorite.setAttribute('data-title', translations['Add to favorites']);
                        }
                    }
                });
            });

            const removeThisSeries = userActions.querySelector('.remove-this-series');
            removeThisSeries.addEventListener('click', function () {
                fetch('/api/series/user/remove/' + userSeriesId,
                    {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        }
                    }
                ).then(function (response) {
                    if (response.ok) {
                        const tmdbId = removeThisSeries.getAttribute('data-tmdb-id');
                        const slug = removeThisSeries.getAttribute('data-slug');
                        window.location.href = '/' + lang + '/tv/tmdb/' + tmdbId + '-' + slug;
                    }
                });
            });
        }

        /******************************************************************************
         * Watch links: add.                                                          *
         ******************************************************************************/
        if (userActions) {
            new WatchLinkCrud({'mediaType': 'series', 'mediaId': seriesId, 'api': api, 'providers': providers, 'translations': translations})
        }

        /******************************************************************************
         * Menu to add a localized name or an overview and additional overview.       *
         ******************************************************************************/
        new TranslationsForms(seriesId, 'series', this.toolTips, translations);

        /******************************************************************************
         * Keyword translation.                                                       *
         ******************************************************************************/
        new Keyword('series');

        /******************************************************************************
         * User votes on season divs.                                                 *
         ******************************************************************************/
        const showUserTabs = document.querySelectorAll('.show-tab');
        showUserTabs.forEach(div => {
            div.addEventListener('click', e => {
                e.preventDefault();
                const currentTab = e.currentTarget;
                const parent = currentTab.parentElement;
                if (parent.classList.contains('show')) {
                    showUserTabs.forEach(tab => {
                        tab.classList.remove('d-none');
                    });
                    parent.classList.remove('show');
                } else {
                    showUserTabs.forEach(tab => {
                        tab.parentElement.classList.remove('show');
                        tab.classList.add('d-none');
                    });
                    parent.classList.add('show');
                    currentTab.classList.remove('d-none');
                }
            });
        });

        /******************************************************************************
         * mapbox gl                                                                  *
         ******************************************************************************/
        const data = {
            translations: translations,
            locations: filmingLocations,
            emptyLocation: emptyLocation,
            imagePath: locationImagePath,
            seriesId: seriesId,
            seriesName: seriesName
        };
        new Location('loc', data, fieldList);

        /******************************************************************************
         + Add all backdrops and posters from TMDB to the series                      *
         ******************************************************************************/
        const addAllImagesButton = document.querySelector('.add-all-images');
        const addAllImagesDialog = document.querySelector('.add-all-images-dialog');
        const addAllImagesCancelButton = addAllImagesDialog.querySelector('button[name="cancel"]');
        const addAllImagesAddButton = addAllImagesDialog.querySelector('button[name="add"]');
        const removeImagesButton = document.querySelector('.remove-images');
        const removeImagesDialog = document.querySelector('.remove-images-dialog');
        const removeImagesCancelButton = removeImagesDialog.querySelector('button[name="cancel"]');
        /*const removeImagesHideButton = removeImagesDialog.querySelector('button[name="hide"]');
        const removeImagesShowButton = removeImagesDialog.querySelector('button[name="show"]');
        const removeImagesDeleteButton = removeImagesDialog.querySelector('button[name="delete"]');*/
        const removeImagesCloseButton = removeImagesDialog.querySelector('button[name="close"]');
        const tmdbId = addAllImagesButton.dataset.seriesId;
        const addBackdropSeriesName = addAllImagesButton.dataset.seriesName;
        const addBackdropDialog = document.querySelector('.add-backdrop-dialog');
        const addBackdropButton = document.querySelector('.add-image');
        const addBackdropCancelButton = addBackdropDialog.querySelector('button[name="cancel"]');
        const wrappers = addAllImagesDialog.querySelectorAll('.all-images');
        /*const wrapperBackdrop = addAllImagesDialog.querySelector('.all-images.backdrop');
        const wrapperPoster = addAllImagesDialog.querySelector('.all-images.poster');
        const wrapperLogo = addAllImagesDialog.querySelector('.all-images.logo');*/
        let addAllBackdrops = [];
        let addAllLogos = [];
        let addAllPosters = [];

        addAllImagesButton.addEventListener('click', () => {
            fetch('/' + lang + '/series/images/get/' + tmdbId, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        console.log(data)
                        const results = this.fillImagesDialog(addAllImagesDialog, data, addBackdropSeriesName, translations);
                        addAllBackdrops = results['backdrops'];
                        addAllLogos = results['logos'];
                        addAllPosters = results['posters'];
                        /*wrappers.forEach(wrapper => {
                            wrapper.innerHTML = '';
                        });
                        const posterCount = data['posters'].length;
                        const backdropCount = data['backdrops'].length;
                        const logoCount = data['logos'].length;
                        const posterCountDiv = addAllImagesDialog.querySelector('.poster-count span.total');
                        const backdropCountDiv = addAllImagesDialog.querySelector('.backdrop-count span.total');
                        const logoCountDiv = addAllImagesDialog.querySelector('.logo-count span.total');
                        const posterSelCountDiv = addAllImagesDialog.querySelector('.poster-count span.selected');
                        const backdropSelCountDiv = addAllImagesDialog.querySelector('.backdrop-count span.selected');
                        const logoSelCountDiv = addAllImagesDialog.querySelector('.logo-count span.selected');

                        addAllPosters = data['posters'];
                        const posterUrl = data['posterUrl'];
                        addAllPosters.forEach((poster, index) => {
                            addAllPosters[index]['selected'] = false;
                            const posterElement = document.createElement('div');
                            posterElement.classList.add('poster-item');
                            posterElement.dataset.index = index.toString();
                            posterElement.dataset.selected = '';
                            const imgElement = document.createElement('img');
                            imgElement.src = posterUrl + poster['file_path'];
                            imgElement.alt = `Poster #${index + 1} - ${addBackdropSeriesName}`;
                            posterElement.setAttribute('title', `Poster #${index + 1} - ${addBackdropSeriesName}`);
                            posterElement.appendChild(imgElement);
                            if (poster['iso_3166_1']) {
                                const countryElement = document.createElement('div');
                                countryElement.classList.add('country');
                                countryElement.textContent = poster['iso_3166_1'];
                                posterElement.appendChild(countryElement);
                            }
                            posterElement.addEventListener('click', () => {
                                posterElement.dataset.selected = posterElement.dataset.selected ? '' : 'selected';
                                addAllPosters[index]['selected'] = posterElement.dataset.selected === 'selected';
                                posterSelCountDiv.textContent = addAllPosters.filter(poster => poster.selected).length + ' / ';
                            });
                            wrapperPoster.appendChild(posterElement);
                        });

                        addAllLogos = data['logos'];
                        const logoUrl = data['logoUrl'];
                        addAllLogos.forEach((logo, index) => {
                            addAllLogos[index]['selected'] = false;
                            const logoElement = document.createElement('div');
                            logoElement.classList.add('logo-item');
                            logoElement.dataset.index = index.toString();
                            logoElement.dataset.selected = '';
                            const imgElement = document.createElement('img');
                            imgElement.src = logoUrl + logo['file_path'];
                            imgElement.alt = `Logo #${index + 1} - ${addBackdropSeriesName}`;
                            logoElement.setAttribute('title', `Logo #${index + 1} - ${addBackdropSeriesName}`);
                            logoElement.appendChild(imgElement);
                            if (logo['iso_3166_1']) {
                                const countryElement = document.createElement('div');
                                countryElement.classList.add('country');
                                countryElement.textContent = logo['iso_3166_1'];
                                logoElement.appendChild(countryElement);
                            }
                            logoElement.addEventListener('click', () => {
                                logoElement.dataset.selected = logoElement.dataset.selected ? '' : 'selected';
                                addAllLogos[index]['selected'] = logoElement.dataset.selected === 'selected';
                                logoSelCountDiv.textContent = addAllLogos.filter(poster => poster.selected).length + ' / ';
                            });
                            wrapperLogo.appendChild(logoElement);
                        })

                        addAllBackdrops = data['backdrops'];
                        const backdropUrl = data['backdropUrl'];
                        addAllBackdrops.forEach((backdrop, index) => {
                            addAllBackdrops[index]['selected'] = false;
                            const backdropElement = document.createElement('div');
                            backdropElement.classList.add('backdrop-item');
                            backdropElement.dataset.index = index.toString();
                            backdropElement.dataset.selected = '';
                            const imgElement = document.createElement('img');
                            imgElement.src = backdropUrl + backdrop['file_path'];
                            imgElement.alt = `Backdrop #${index + 1} - ${addBackdropSeriesName}`;
                            backdropElement.setAttribute('data-title', `Poster #${index + 1} - ${addBackdropSeriesName}`);
                            backdropElement.appendChild(imgElement);
                            if (backdrop['iso_3166_1']) {
                                const countryElement = document.createElement('div');
                                countryElement.classList.add('country');
                                countryElement.textContent = backdrop['iso_3166_1'];
                                backdropElement.appendChild(countryElement);
                            }
                            backdropElement.addEventListener('click', () => {
                                backdropElement.dataset.selected = backdropElement.dataset.selected ? '' : 'selected';
                                addAllBackdrops[index]['selected'] = backdropElement.dataset.selected === 'selected';
                                backdropSelCountDiv.textContent = addAllBackdrops.filter(poster => poster.selected).length + ' / ';
                            });
                            wrapperBackdrop.appendChild(backdropElement);
                        });

                        if (posterCount === 1) {
                            posterCountDiv.innerText = translations['One poster'];
                        } else if (posterCount > 1) {
                            posterCountDiv.innerText = posterCount + ' ' + translations['posters'];
                        } else {
                            posterCountDiv.innerText = translations['No poster'];
                        }
                        if (backdropCount === 1) {
                            backdropCountDiv.innerText = translations['One backdrop'];
                        } else if (backdropCount > 1) {
                            backdropCountDiv.innerText = backdropCount + ' ' + translations['backdrops'];
                        } else {
                            backdropCountDiv.innerText = translations['No backdrop'];
                        }
                        if (logoCount === 1) {
                            logoCountDiv.innerText = translations['One logo'];
                        } else if (logoCount > 1) {
                            logoCountDiv.innerText = logoCount + ' ' + translations['logos'];
                        } else {
                            logoCountDiv.innerText = translations['No logo'];
                        }
                        posterCountDiv.addEventListener('click', () => {
                            posterCountDiv.dataset.selected = posterCountDiv.dataset.selected ? '' : 'selected';
                            const selected = posterCountDiv.dataset.selected;
                            const items = addAllImagesDialog.querySelector('.all-images.poster').querySelectorAll('.poster-item');
                            items.forEach(item => {
                                const index = item.dataset.index;
                                item.dataset.selected = selected;
                                addAllPosters[index]['selected'] = item.dataset.selected === 'selected';
                            });
                            posterSelCountDiv.textContent = addAllPosters.filter(poster => poster.selected).length + ' / ';
                        });
                        backdropCountDiv.addEventListener('click', () => {
                            backdropCountDiv.dataset.selected = backdropCountDiv.dataset.selected ? '' : 'selected';
                            const selected = backdropCountDiv.dataset.selected;
                            const items = addAllImagesDialog.querySelector('.all-images.backdrop').querySelectorAll('.backdrop-item');
                            items.forEach(item => {
                                const index = item.dataset.index;
                                item.dataset.selected = selected;
                                addAllBackdrops[index]['selected'] = item.dataset.selected === 'selected';
                            });
                            backdropSelCountDiv.textContent = addAllBackdrops.filter(poster => poster.selected).length + ' / ';
                        });
                        logoCountDiv.addEventListener('click', () => {
                            logoCountDiv.dataset.selected = logoCountDiv.dataset.selected ? '' : 'selected';
                            const selected = logoCountDiv.dataset.selected;
                            const items = addAllImagesDialog.querySelector('.all-images.logo').querySelectorAll('.logo-item');
                            items.forEach(item => {
                                const index = item.dataset.index;
                                item.dataset.selected = selected;
                                addAllLogos[index]['selected'] = item.dataset.selected === 'selected';
                            });
                            logoSelCountDiv.textContent = addAllLogos.filter(poster => poster.selected).length + ' / ';
                        });
                        addAllImagesDialog.showModal();*/
                    }
                });
        });
        addAllImagesCancelButton.addEventListener('click', () => {
            addAllBackdrops = [];
            addAllLogos = [];
            addAllPosters = [];
            wrappers.forEach(wrapper => {
                wrapper.innerHTML = '';
            });
            addAllImagesDialog.close();
        });
        addAllImagesAddButton.addEventListener('click', () => {
            self.fetchSeriesImages(addAllImagesDialog, tmdbId, addAllBackdrops, addAllLogos, addAllPosters);
        });

        removeImagesButton?.addEventListener('click', () => {
            console.log(this.globs.images);
            const results = this.fillImagesDialog(removeImagesDialog, existingImages, addBackdropSeriesName, translations);
            addAllBackdrops = results['backdrops'];
            addAllLogos = results['logos'];
            addAllPosters = results['posters'];
            removeImagesDialog.showModal();
        });
        [removeImagesCancelButton, removeImagesCloseButton].forEach(button => {
            button.addEventListener('click', () => {
                removeImagesDialog.close();
            });
        });

        addBackdropButton.addEventListener('click', () => {
            addBackdropDialog.showModal();
        });
        addBackdropCancelButton.addEventListener('click', () => {
            addBackdropDialog.close();
        });

        /******************************************************************************
         + Add a YouTube video to the series                                          *
         ******************************************************************************/
        const addVideoButton = document.querySelector('.add-video');
        const addVideoDialog = document.querySelector('.add-video-dialog');
        const addVideoSubmitButton = addVideoDialog.querySelector('button[name="add"]');
        const addVideoCancelButton = addVideoDialog.querySelector('button[name="cancel"]');

        addVideoButton.addEventListener('click', () => {
            addVideoDialog.showModal();
        });
        addVideoCancelButton.addEventListener('click', () => {
            addVideoDialog.close();
        });
        addVideoSubmitButton.addEventListener('click', (e) => {
            e.preventDefault();
            const title = addVideoDialog.querySelector('input[id="series_video_title"]').value;
            const link = addVideoDialog.querySelector('input[id="series_video_link"]').value;
            if (title.length > 0 && link.length >= 11) {
                fetch('/api/series/video/add', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        'seriesId': seriesId,
                        'title': title,
                        'link': link
                    })
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            addVideoDialog.close();
                            const block = data.block;
                            const tempDiv = document.createElement('div');
                            tempDiv.innerHTML = block;
                            const newVideoSection = tempDiv.querySelector('#series-videos');
                            const existingVideos = document.querySelector('#series-videos');
                            existingVideos.replaceWith(newVideoSection);
                            self.flashMessage.add('success', data['message']);
                        } else {
                            self.flashMessage.add('danger', data['message']);
                        }
                    });
            }
        });

        /******************************************************************************
         * Add a person to the cast - Search input                                    *
         ******************************************************************************/
        const addCast = new AddCast();
        addCast.init(menu, this.toolTips, this.flashMessage);
    }

    checkDayChange() {
        const currentDay = new Date().getDate();
        if (currentDay !== self.initialDay) {
            window.location.reload();
        }
    }

    fetchSeasonOverviews(seriesId, seasonDivs, index, length) {
        if (!length) return;
        const seasonDiv = seasonDivs.item(index);
        const seasonNumber = seasonDiv.getAttribute('data-season-number');

        fetch('/api/season/overview/get/' + seriesId + '/' + seasonNumber, {method: 'GET'})
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const infosDiv = seasonDiv.querySelector(".infos");
                    const seasonEpisodesDiv = seasonDiv.querySelector(".season__episodes");
                    const overviewDiv = document.createElement("div");
                    overviewDiv.classList.add('season__overview');
                    overviewDiv.innerText = data['overview'];
                    infosDiv.insertBefore(overviewDiv, seasonEpisodesDiv);
                }
                index++;
                if (index < length) self.fetchSeasonOverviews(seriesId, seasonDivs, index, length);
            })
    }

    fillImagesDialog(dialog, data, seriesName, translations) {
        const wrappers = dialog.querySelectorAll('.all-images');
        const wrapperBackdrop = dialog.querySelector('.all-images.backdrop');
        const wrapperPoster = dialog.querySelector('.all-images.poster');
        const wrapperLogo = dialog.querySelector('.all-images.logo');
        let addAllBackdrops = [];
        let addAllLogos = [];
        let addAllPosters = [];

        console.log(data)
        wrappers.forEach(wrapper => {
            wrapper.innerHTML = '';
        });
        const posterCount = data['posters'].length;
        const backdropCount = data['backdrops'].length;
        const logoCount = data['logos'].length;
        const posterCountDiv = dialog.querySelector('.poster-count span.total');
        const backdropCountDiv = dialog.querySelector('.backdrop-count span.total');
        const logoCountDiv = dialog.querySelector('.logo-count span.total');
        const posterSelCountDiv = dialog.querySelector('.poster-count span.selected');
        const backdropSelCountDiv = dialog.querySelector('.backdrop-count span.selected');
        const logoSelCountDiv = dialog.querySelector('.logo-count span.selected');

        addAllPosters = data['posters'].slice();
        const posterUrl = data['posterUrl'];
        addAllPosters.forEach((poster, index) => {
            addAllPosters[index]['selected'] = false;
            const posterElement = document.createElement('div');
            posterElement.classList.add('poster-item');
            posterElement.dataset.index = index.toString();
            posterElement.dataset.selected = '';
            const imgElement = document.createElement('img');
            imgElement.src = posterUrl + poster['file_path'];
            imgElement.alt = `Poster #${index + 1} - ${seriesName}`;
            posterElement.setAttribute('title', `Poster #${index + 1} - ${seriesName}`);
            posterElement.appendChild(imgElement);
            if (poster['iso_3166_1']) {
                const countryElement = document.createElement('div');
                countryElement.classList.add('country');
                countryElement.textContent = poster['iso_3166_1'];
                posterElement.appendChild(countryElement);
            }
            posterElement.addEventListener('click', () => {
                posterElement.dataset.selected = posterElement.dataset.selected ? '' : 'selected';
                addAllPosters[index]['selected'] = posterElement.dataset.selected === 'selected';
                posterSelCountDiv.textContent = addAllPosters.filter(poster => poster.selected).length + ' / ';
            });
            wrapperPoster.appendChild(posterElement);
        });

        addAllLogos = data['logos'].slice();
        const logoUrl = data['logoUrl'];
        addAllLogos.forEach((logo, index) => {
            addAllLogos[index]['selected'] = false;
            const logoElement = document.createElement('div');
            logoElement.classList.add('logo-item');
            logoElement.dataset.index = index.toString();
            logoElement.dataset.selected = '';
            const imgElement = document.createElement('img');
            imgElement.src = logoUrl + logo['file_path'];
            imgElement.alt = `Logo #${index + 1} - ${seriesName}`;
            logoElement.setAttribute('title', `Logo #${index + 1} - ${seriesName}`);
            logoElement.appendChild(imgElement);
            if (logo['iso_3166_1']) {
                const countryElement = document.createElement('div');
                countryElement.classList.add('country');
                countryElement.textContent = logo['iso_3166_1'];
                logoElement.appendChild(countryElement);
            }
            logoElement.addEventListener('click', () => {
                logoElement.dataset.selected = logoElement.dataset.selected ? '' : 'selected';
                addAllLogos[index]['selected'] = logoElement.dataset.selected === 'selected';
                logoSelCountDiv.textContent = addAllLogos.filter(poster => poster.selected).length + ' / ';
            });
            wrapperLogo.appendChild(logoElement);
        })

        addAllBackdrops = data['backdrops'].slice();
        const backdropUrl = data['backdropUrl'];
        addAllBackdrops.forEach((backdrop, index) => {
            addAllBackdrops[index]['selected'] = false;
            const backdropElement = document.createElement('div');
            backdropElement.classList.add('backdrop-item');
            backdropElement.dataset.index = index.toString();
            backdropElement.dataset.selected = '';
            const imgElement = document.createElement('img');
            imgElement.src = backdropUrl + backdrop['file_path'];
            imgElement.alt = `Backdrop #${index + 1} - ${seriesName}`;
            backdropElement.setAttribute('data-title', `Poster #${index + 1} - ${seriesName}`);
            backdropElement.appendChild(imgElement);
            if (backdrop['iso_3166_1']) {
                const countryElement = document.createElement('div');
                countryElement.classList.add('country');
                countryElement.textContent = backdrop['iso_3166_1'];
                backdropElement.appendChild(countryElement);
            }
            backdropElement.addEventListener('click', () => {
                backdropElement.dataset.selected = backdropElement.dataset.selected ? '' : 'selected';
                addAllBackdrops[index]['selected'] = backdropElement.dataset.selected === 'selected';
                backdropSelCountDiv.textContent = addAllBackdrops.filter(poster => poster.selected).length + ' / ';
            });
            wrapperBackdrop.appendChild(backdropElement);
        });

        if (posterCount === 1) {
            posterCountDiv.innerText = translations['One poster'];
        } else if (posterCount > 1) {
            posterCountDiv.innerText = posterCount + ' ' + translations['posters'];
        } else {
            posterCountDiv.innerText = translations['No poster'];
        }
        if (backdropCount === 1) {
            backdropCountDiv.innerText = translations['One backdrop'];
        } else if (backdropCount > 1) {
            backdropCountDiv.innerText = backdropCount + ' ' + translations['backdrops'];
        } else {
            backdropCountDiv.innerText = translations['No backdrop'];
        }
        if (logoCount === 1) {
            logoCountDiv.innerText = translations['One logo'];
        } else if (logoCount > 1) {
            logoCountDiv.innerText = logoCount + ' ' + translations['logos'];
        } else {
            logoCountDiv.innerText = translations['No logo'];
        }
        posterCountDiv.addEventListener('click', () => {
            posterCountDiv.dataset.selected = posterCountDiv.dataset.selected ? '' : 'selected';
            const selected = posterCountDiv.dataset.selected;
            const items = dialog.querySelector('.all-images.poster').querySelectorAll('.poster-item');
            items.forEach(item => {
                const index = item.dataset.index;
                item.dataset.selected = selected;
                addAllPosters[index]['selected'] = item.dataset.selected === 'selected';
            });
            posterSelCountDiv.textContent = addAllPosters.filter(poster => poster.selected).length + ' / ';
        });
        backdropCountDiv.addEventListener('click', () => {
            backdropCountDiv.dataset.selected = backdropCountDiv.dataset.selected ? '' : 'selected';
            const selected = backdropCountDiv.dataset.selected;
            const items = dialog.querySelector('.all-images.backdrop').querySelectorAll('.backdrop-item');
            items.forEach(item => {
                const index = item.dataset.index;
                item.dataset.selected = selected;
                addAllBackdrops[index]['selected'] = item.dataset.selected === 'selected';
            });
            backdropSelCountDiv.textContent = addAllBackdrops.filter(poster => poster.selected).length + ' / ';
        });
        logoCountDiv.addEventListener('click', () => {
            logoCountDiv.dataset.selected = logoCountDiv.dataset.selected ? '' : 'selected';
            const selected = logoCountDiv.dataset.selected;
            const items = dialog.querySelector('.all-images.logo').querySelectorAll('.logo-item');
            items.forEach(item => {
                const index = item.dataset.index;
                item.dataset.selected = selected;
                addAllLogos[index]['selected'] = item.dataset.selected === 'selected';
            });
            logoSelCountDiv.textContent = addAllLogos.filter(poster => poster.selected).length + ' / ';
        });
        dialog.showModal();

        return {'backdrops': addAllBackdrops, 'logos': addAllLogos, 'posters': addAllPosters};
    }

    fetchSeriesImages(dialog, tmdbId, backdrops, logos, posters) {
        /*if (backdrops.length + posters.length < 20) {
            const data = {
                seriesId: tmdbId,
                method: 'all',
                backdrops: backdrops,
                logos: logos,
                posters: posters
            };
            fetch('/' + self.lang + '/series/images/add', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(data)
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        dialog.close();
                        window.location.reload();
                    }
                });
        } else {*/
        const progressBarDiv = dialog.querySelector('.progress-bar');
        const progressDiv = document.createElement('div');
        const progressSpan = document.createElement('span');
        progressDiv.classList.add('progress');
        progressBarDiv.appendChild(progressDiv);
        progressDiv.appendChild(progressSpan);
        const images = [];
        backdrops.forEach(backdrop => {
            if (backdrop.selected) images.push({type: 'backdrop', image: backdrop});
        });
        logos.forEach(logo => {
            if (logo.selected) images.push({type: 'logo', image: logo});
        });
        posters.forEach(poster => {
            if (poster.selected) images.push({type: 'poster', image: poster});
        });
        self.totalFetches = images.length;
        self.fetchSeriesImage(tmdbId, dialog, images, progressDiv, progressSpan);

        /*}*/
    }

    fetchSeriesImage(tmdbId, dialog, images, progressDiv, progressSpan) {
        if (!images.length) {
            dialog.close();
            window.location.reload();
            return
        }
        const item = images.shift();
        const image = item.image;
        const type = item.type;
        const data = {
            seriesId: tmdbId,
            method: 'image',
            image: image,
            type: type
        };
        fetch('/' + self.lang + '/series/images/add', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(data)
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const progress = 100 * (self.totalFetches - images.length) / self.totalFetches;
                    progressDiv.style.width = progress + '%';
                    progressSpan.innerText = Math.ceil(progress) + '%';
                    self.fetchSeriesImage(tmdbId, dialog, images, progressDiv, progressSpan);
                }
            });
    }

    displayForm(form) {
        form.classList.add('display');
        setTimeout(function () {
            form.classList.add('active');
        }, 0);
    }

    hideForm(form) {
        form.classList.remove('active');
        setTimeout(function () {
            form.classList.remove('display');
        }, 300);
    }
}
