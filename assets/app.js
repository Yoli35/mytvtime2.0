import './bootstrap.js';

import {AdminApi} from "AdminApi";
import {AdminEpisodesCheck} from "AdminEpisodesCheck";
import {AdminKeyword} from "AdminKeyword";
import {AdminMessages} from "AdminMessages";
import {AdminMovieEdit} from "AdminMovieEdit";
import {AdminPeopleCredits} from "AdminPeopleCredits";
import {AdminPointsOfInterest} from "AdminPointsOfInterest";
import {AdminSeriesDelete} from "AdminSeriesDelete";
import {AdminSeriesUpdates} from "AdminSeriesUpdates";
import {AdminTools} from "AdminTools";
import {AlbumShow} from "AlbumShow";
import {Application} from "Application";
import {AverageColor} from 'AverageColor';
import {Carousel} from 'Carousel';
import {EpisodeHistory} from "EpisodeHistory";
import {Episode} from "Episode";
import {FlashMessage} from 'FlashMessage';
import {HighlightSeries} from 'HighlightSeries';
import {Index} from 'Index';
import {PVideo} from "PVideo";
import {PVideoUpload} from "PVideoUpload";
import {Map} from 'Map';
import {Menu} from 'Menu';
import {MovieCollection} from "MovieCollection";
import {MovieDiscover} from "MovieDiscover";
import {MovieIndex} from 'MovieIndex';
import {Movie} from 'Movie';
import {NavBar} from 'NavBar';
import {NetworkAndProvider} from "NetworkAndProvider";
import {PeopleCard} from "PeopleCard";
import {PeopleShow} from "PeopleShow";
import {PeopleStar} from "PeopleStar";
import {Photos} from 'Photos';
import {PreferredName} from "PreferredName";
import {Profile} from 'Profile';
import {ProviderRanking} from "ProviderRanking";
import {ProviderSelect} from 'ProviderSelect';
import {Season} from 'Season';
import {SeriesStatistics} from "SeriesStatistics";
import {Show} from 'Show';
import {ToolTips} from 'ToolTips';
import {TvTime} from 'TvTime';
import {UserList} from "UserList";
import {YTVideoList} from "YTVideoList";
import {YTVideo} from 'YTVideo';

window.addEventListener("DOMContentLoaded", () => {
// Tooltips
    const toolTips = new ToolTips();

    const navBar = new NavBar(toolTips);
    const menu = new Menu();
    menu.init();

    // Flash messages
    const flashMessage = new FlashMessage();

    new Application(menu, toolTips);

    // Admin page
    const admin = document.querySelector(".admin");
    if (admin) {
        if (admin.querySelector(".admin__episodes__check")) {
            new AdminEpisodesCheck();
            return;
        }
        if (admin.querySelector(".admin__people__credits")) {
            new AdminPeopleCredits();
            return;
        }
        if (admin.querySelector(".admin__tools .tools")) {
            new AdminTools(toolTips);
            return;
        }
        if (admin.querySelector(".admin__api")) {
            new AdminApi(toolTips);
            return;
        }
        if (admin.querySelector(".admin__keywords")) {
            new AdminKeyword(flashMessage);
            return;
        }
        if (admin.querySelector(".admin__messages")) {
            new AdminMessages();
            return;
        }
        if (admin.querySelector(".admin__points_of_interest")) {
            new AdminPointsOfInterest();
            return;
        }
        if (admin.querySelector(".admin__movie__edit") || admin.querySelector(".admin__series__edit")) {
            new AdminMovieEdit();
            if (admin.querySelector(".admin__series__edit")) {
                new AdminSeriesDelete();
            }
            return;
        }
        if (admin.querySelector(".admin__series__updates")) {
            new AdminSeriesUpdates();
            return;
        }
    }

// Home page
    if (document.querySelector(".home")) {
        const episodeHistory = new EpisodeHistory();
        const providerSelect = new ProviderSelect();
        const carousel = new Carousel();
        const highlightSeries = new HighlightSeries(carousel);
        const seriesStatistics = new SeriesStatistics();
        const providerRanking = new ProviderRanking();
        const globs = JSON.parse(document.querySelector("#global-data").textContent);

        episodeHistory.init(globs);
        providerSelect.init(globs, toolTips);
        highlightSeries.init(globs);
        carousel.init();
        seriesStatistics.init();
        providerRanking.init();

        new UserList(flashMessage, toolTips, null);
    }

// Profile page
    const userProfile = document.querySelector(".user-profile");
    if (userProfile) {
        new Profile();
    }

    const importMap = document.querySelector(".import-map");
    if (importMap) {
        console.log("Import map");
        new Map({cooperativeGesturesOption: false}, toolTips, 'first');
    }

// Series & season page
    const seriesIndex = document.querySelector(".series-index");
    const seriesToStart = document.querySelector(".series-to-start");
    const seriesTvTime   = document.querySelector(".series-tv-time");
    const seriesByCountry = document.querySelector(".series-by-country");
    const allMySeries = document.querySelector(".all-my-series");
    if (seriesIndex || seriesToStart || seriesTvTime || seriesByCountry || allMySeries) {
        const index = new Index();
        const globs = JSON.parse(document.querySelector("#global-data").textContent);
        index.init(globs, menu);
    }
    if (seriesTvTime) {
        new TvTime(toolTips);
    }
    const tmdbSeriesPage = document.querySelector(".series-show.tmdb-series");
    const seriesPage = document.querySelector(".series-show.user-series-show");
    const seasonPage = document.querySelector(".series-show#series-season");
    const episodePage = document.querySelector(".episode-show");
    let img;
    if (seriesPage) {
        img = seriesPage.querySelector(".poster")?.querySelector("img") ?? seriesPage.querySelector(".backdrop")?.querySelector("img");
    } else if (seasonPage) {
        img = seasonPage.querySelector(".backdrop")?.querySelector("img");
        if (!img) {
            img = seasonPage.querySelector(".series-back")?.querySelector("img");
        }
        if (!img) {
            img = seasonPage.querySelector(".header-back")?.querySelector("img");
        }
    } else if (episodePage) {
        const body = document.querySelector("body");
        if (body.style.backgroundImage.startsWith("url(")) {
            const blurredPosterImg = document.createElement("img");
            blurredPosterImg.src = body.style.backgroundImage.slice(5, -2);
            img = blurredPosterImg;
        }
    }

    if (img) {
        const averageColor = new AverageColor();
        const color = averageColor.getColor(img);
        const hsl = averageColor.rgbToHsl(color);
        hsl.l *= .8;
        hsl.s = 20;
        if (hsl.l > 100) {
            hsl.l = 100;
        }
        navBar.navBarColor(hsl);
        if (seriesPage) {
            const seasonInfosDivs = document.querySelectorAll(".seasons .season .infos");
            const keywordDivs = document.querySelectorAll(".series-show .block-infos .keywords .keyword");
            const hasPoster = seriesPage.querySelector(".poster")?.querySelector("img");
            if (!hasPoster) {
                const body = document.querySelector("body");
                body.style.backgroundImage = "unset";
                body.style.backgroundColor = "oklch(" + color.lch.l / 100 + " " + color.lch.c / 100 + " " + ((color.lch.h + 180) % 360) + ")"
            }
            // Force the text color according to the background luminosity ONLY when
            // the user has not saved a theme setting for this series. When a setting
            // exists, it is applied by Application.js (via [data-theme]) and must win.
            if (!seriesPage.dataset.themeSetting) {
                if (color.lch.l > 50) {
                    seriesPage.style.color = "hsl(202, 18%, 10%)";
                    if (keywordDivs) {
                        keywordDivs.forEach(div => {
                            div.classList.add("dark");
                        });
                    }
                    if (seasonInfosDivs) {
                        seasonInfosDivs.forEach(seasonInfosDiv => {
                            seasonInfosDiv.style.color = "hsl(202, 18%, 10%)";
                        });
                    }
                } else {
                    seriesPage.style.color = "hsl(202, 18%, 90%)";
                    if (keywordDivs) {
                        keywordDivs.forEach(div => {
                            div.classList.add("light");
                        });
                    }
                    if (seasonInfosDivs) seasonInfosDivs.forEach(seasonInfosDiv => {
                        seasonInfosDiv.style.color = "hsl(202, 18%, 90%)";
                    });
                }
            }
        }
    }

    if (seasonPage) {
        const preferredName = new PreferredName();
        const season = new Season(menu, preferredName);
        season.init();
    }
    if (seriesPage) {
        const seasonOrderBadge = seriesPage.querySelector(".season-order-badge");
        seasonOrderBadge?.addEventListener("click", () => {
            const seasonList = seasonOrderBadge.closest(".content").querySelector(".seasons");
            seasonList.classList.toggle("reverse");
            seasonOrderBadge.classList.toggle("reversed");
        });

        new UserList(flashMessage, toolTips, document.querySelectorAll(".action.toggle-bookmark-series"));
        const preferredName = new PreferredName();
        const show = new Show(preferredName);
        show.init(menu);
    }
    if (tmdbSeriesPage) {
        /******************************************************************************
         * Initialize people cards                                                    *
         ******************************************************************************/
        //new PeopleCard();
        const preferredName = new PreferredName();
        const show = new Show(preferredName);
        show.init(menu);
    }

    const userListPage = document.querySelector(".user-lists");
    if (userListPage) {
        new UserList(flashMessage, toolTips, null);
    }
    if (episodePage) {
        const preferredName = new PreferredName();
        const episode = new Episode(flashMessage, toolTips, menu, preferredName);
        episode.init();
    }

    const pVideosPage = document.querySelector(".personal-videos-page");
    if (pVideosPage) {
        new PVideoUpload();
    }

    const pVideoPage = document.querySelector(".personal-video-page");
    if (pVideoPage) {
        new PVideo();
    }

    const userAlbumShow = document.querySelector(".album-page");
    if (userAlbumShow) {
        new AlbumShow();
    }

    const photosPage = document.querySelector(".photos-page");
    if (photosPage) {
        new Photos();
    }

    const movieIndex = document.querySelector(".movie-index");
    if (movieIndex) {
        const globs = JSON.parse(document.querySelector("#globs").textContent);
        new MovieIndex(globs, menu);
    }

    const movieShow = document.querySelector(".movie-show");
    if (movieShow) {
        new Movie();

        const img = movieShow.querySelector(".poster").querySelector("img") ?? movieShow.querySelector(".backdrop").querySelector("img");
        if (img) {
            const averageColor = new AverageColor();
            const color = averageColor.getColor(img);
            const hsl = averageColor.rgbToHsl(color);
            hsl.l *= .8;
            hsl.s *= 1.25;
            if (hsl.l > 100) {
                hsl.l = 100;
            }
            navBar.navBarColor(hsl);
        }
    }

    const movieCollection = document.querySelector(".collection-show");
    if (movieCollection) {
        new MovieCollection(toolTips);
    }

    const movieDiscover = document.querySelector(".movie-discover");
    if (movieDiscover) {
        new MovieDiscover(menu);
    }

    const person = document.querySelector(".person");
    if (person) {
        new PeopleShow();
    }

    const peopleStar = document.querySelector(".people-star");
    if (peopleStar) {
        new PeopleStar();
    }

    const seriesMap = document.querySelector(".series-map");
    if (seriesMap && !seriesPage && !seasonPage && !episodePage) {
        navBar.navBarColor({h: 32, s: 76, l: 30});
    }

    const networkAndProvider = document.querySelector(".user-providers");
    if (networkAndProvider) {
        const networkPage = document.querySelector(".user-networks");
        new NetworkAndProvider(networkPage != null);
    }

    const youtubeVideoPage = document.querySelector(".youtube-video-page");
    if (youtubeVideoPage) {
        new YTVideo(toolTips);
    }

    const videosPage = document.querySelector(".videos-page");
    if (videosPage) {
        const videoList = new YTVideoList();
        videoList.init();
    }
});
