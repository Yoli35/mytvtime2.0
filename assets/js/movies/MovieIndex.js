let self;

export class MovieIndex {
    constructor(globs, menu) {
        self = this;
        this.app_series_settings_save = globs.app_series_settings_save;
        this.txt_no_poster = globs.txt_no_poster;
        this.menu = menu;
        this.init();
    }

    init() {
        /** @typedef Movie
         * @type {Object}
         * @property {number} userMovieId
         * @property {string} title
         * @property {date} releaseDate
         * @property {string} releaseDateString
         * @property {string} posterPath
         * @property {boolean} favorite
         * @property {date} lastViewedAt
         * @property {string} lastViewedAtString
         */

        /** @typedef Param
         * @type {Object}
         * @property {string} key
         * @property {string|number} value
         */
        /** @typedef Params
         * @type {Param[]}
         */
        const filterBoxDiv = document.getElementById('filter-box');
        if (filterBoxDiv) {
            this.initFilter();
        }
        const movieSearchArticle = document.querySelector('article:has(.movie-search)');
        if (movieSearchArticle) {
            console.log(movieSearchArticle);
            const movieSearchInput = document.getElementById('movie-search-2');

            const offsetLeft = movieSearchInput.offsetLeft;
            const movieSearchDiv = movieSearchInput.closest('.movie-search');
            const searchResultDiv = movieSearchDiv.querySelector('.search-results');
            searchResultDiv.style.left = offsetLeft + 'px';

            movieSearchInput.focus();
            movieSearchInput.addEventListener("input", this.menu.searchFetch);
            movieSearchInput.addEventListener("keydown", this.menu.searchMenuNavigate);
        }
        // Film ajouté depuis un champ de recherche (cf. Menu.addThisMedia)
        document.addEventListener('movie-watchlist-update', e => this.updateWatchlist(e.detail));
    }

    updateWatchlist(watchlist) {
        const watchlistArticle = document.getElementById('movie-watchlist');
        watchlistArticle.innerHTML = watchlist['html'];
        this.menu.tooltips.init(watchlistArticle);
        document.getElementById('movie-count').textContent = watchlist['userMovieCount'];
        this.updatePaginations(watchlist['paginationSections']);
    }

    updatePaginations(paginationSections) {
        const currentPaginationSections = document.querySelectorAll('section[id^=pagination-section]');
        currentPaginationSections.forEach((oldSectionElement, index) => {
            const tempDiv = document.createElement('div');
            tempDiv.innerHTML = paginationSections[index];
            const newSectionElement = tempDiv.querySelector('section');
            if (newSectionElement) {
                oldSectionElement.replaceWith(newSectionElement);
            } else {
                oldSectionElement.style.display = 'none';
            }
        });
    }

    initFilter() {
        const lang = document.documentElement.lang;
        const svgFavorite = '<svg xmlns="http://www.w3.org/2000/svg" width="1em" height="1em" viewBox="0 0 512 512"><path fill="currentColor" d="m47.6 300.4l180.7 168.7c7.5 7 17.4 10.9 27.7 10.9s20.2-3.9 27.7-10.9l180.7-168.7c30.4-28.3 47.6-68 47.6-109.5v-5.8c0-69.9-50.5-129.5-119.4-141c-45.6-7.6-92 7.3-124.6 39.9l-12 12l-12-12c-32.6-32.6-79-47.5-124.6-39.9C50.5 55.6 0 115.2 0 185.1v5.8c0 41.5 17.2 81.2 47.6 109.5"/></svg>'

        const collapseBoxes = document.querySelectorAll('.collapse');
        /** @type {HTMLSelectElement} */
        const sortSelect = document.getElementById('sort-by');
        /** @type {HTMLSelectElement} */
        const orderSelect = document.getElementById('order-by');
        /** @type {HTMLSelectElement} */
        const limit = document.getElementById('limit');
        /** @type {HTMLInputElement} */
        const titleFilter = document.getElementById('title-filter');
        /* Filtre par titre : la requête part après une pause de saisie (debounce) */
        const titleFilterDelay = 300;
        let titleFilterTimer = null;
        /* Requête de filtrage en cours, annulée si une nouvelle la remplace */
        let filterController = null;

        collapseBoxes.forEach(box => {
            box.addEventListener('click', function () {
                const article = box.closest('article');
                const forBox = box.getAttribute('data-for');
                const selector = '.' + forBox;
                const div = article.querySelector(selector);
                console.log({div});
                console.log({forBox});
                if (div.classList.contains('collapse')) {
                    saveBoxSettings(forBox, 1);
                    div.style.height = (64 + div.scrollHeight) + 'px';
                    div.classList.remove('collapse');
                } else {
                    saveBoxSettings(forBox, 0);
                    div.style.height = '0';
                    div.classList.add('collapse');
                }
            });
        });

        titleFilter.addEventListener('input', function () {
            clearTimeout(titleFilterTimer);
            titleFilterTimer = setTimeout(() => {
                getMovies(getParams().concat({key: 'page', value: 1}));
            }, titleFilterDelay);
        });

        sortSelect.addEventListener('change', function () {
            const sort = sortSelect.value;
            const order = orderSelect.value;
            document.querySelector("#sort-value span").textContent = sort + ' / ' + order;
            getMovies(getParams().concat({key: 'page', value: 1}));
        });
        orderSelect.addEventListener('change', function () {
            const sort = sortSelect.value;
            const order = orderSelect.value;
            document.querySelector("#sort-value span").textContent = sort + ' / ' + order;
            getMovies(getParams().concat({key: 'page', value: 1}));
        });
        limit.addEventListener('change', function () {
            document.querySelector("#per-value span").textContent = limit.value;
            getMovies(getParams().concat({key: 'page', value: 1}));
        });

        function getMovies(params) {
            /* La réponse de la requête précédente n'a plus d'intérêt */
            filterController?.abort();
            filterController = new AbortController();
            fetch('/' + lang + '/movie/filter', {
                method: 'POST',
                signal: filterController.signal,
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(params)
            })
                .then(response => response.json())
                .then(data => {
                    console.log(data);
                    const movies = data.body['userMovies'];
                    const count = data.body['userMovieCount'];
                    const paginationSections = data.body['paginationSections'];
                    const movieCount = document.getElementById('movie-count');
                    movieCount.textContent = count;
                    const wrapper = document.querySelector('.wrapper');
                    wrapper.innerHTML = '';
                    movies.forEach(movie => {
                        wrapper.appendChild(card(movie));
                    });

                    self.updatePaginations(paginationSections);
                })
                .catch(error => {
                    if (error.name !== 'AbortError') console.error(error);
                });
        }

        /**
         * @returns {Params}
         */
        function getParams() {
            return [
                {key: 'sort', value: sortSelect.value},
                {key: 'order', value: orderSelect.value},
                {key: 'limit', value: limit.value},
                {key: 'title', value: titleFilter.value}
            ];
        }

        function saveBoxSettings(box, open) {
            const data = {
                'name': 'my movies boxes',
                'box': {
                    'key': box,
                    'value': open
                }
            };
            fetch(self.app_series_settings_save, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(data)
            })
                .then(response => response.json())
                .then(data => console.log(data))
                .catch(error => console.error(error));
        }

        function card(movie) {
            const card = document.createElement('div');
            card.classList.add('card');
            const a = document.createElement('a');
            a.href = '/' + lang + '/movie/show/' + movie.userMovieId;
            const poster = document.createElement('div');
            poster.classList.add('poster');
            if (movie.posterPath) {
                const img = document.createElement('img');
                img.src = '/movies/posters/' + movie.posterPath;
                img.alt = movie.title;
                poster.appendChild(img);
            } else {
                const div = document.createElement('div');
                div.textContent = self.txt_no_poster;
                poster.appendChild(div);
            }
            if (movie.favorite) {
                const favorite = document.createElement('div');
                favorite.classList.add('favorite');
                favorite.innerHTML = svgFavorite;
                poster.appendChild(favorite);
            }
            a.appendChild(poster);
            const infos = document.createElement('div');
            infos.classList.add('infos');
            const name = document.createElement('div');
            name.classList.add('name');
            name.textContent = movie.title;
            infos.appendChild(name);
            const date = document.createElement('div');
            date.classList.add('date');
            date.textContent = movie.releaseDateString;
            infos.appendChild(date);
            if (movie.lastViewedAtString) {
                const viewed = document.createElement('div');
                viewed.classList.add('viewed');
                viewed.textContent = movie.lastViewedAtString;
                infos.appendChild(viewed);
            }
            a.appendChild(infos);
            card.appendChild(a);

            return card;
        }
    }
}