<?php

namespace App\Controller;

use App\Api\ApiWatchLink;
use App\DTO\MovieSearchDTO;
use App\Entity\Movie;
use App\Entity\MovieDirectLink;
use App\Entity\Settings;
use App\Entity\User;
use App\Entity\UserMovie;
use App\Form\MovieSearchType;
use App\Repository\MovieDirectLinkRepository;
use App\Repository\MovieLocalizedNameRepository;
use App\Repository\MovieRepository;
use App\Repository\SettingsRepository;
use App\Repository\SourceRepository;
use App\Repository\UserMovieRepository;
use App\Service\BackgroundService;
use App\Service\DateService;
use App\Service\ImageConfiguration;
use App\Service\ImageService;
use App\Service\KeywordService;
use App\Service\MovieService;
use App\Service\TMDBService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extra\Intl\IntlExtension;

/** @method User|null getUser() */
#[Route('/{_locale}/movie', name: 'app_movie_', requirements: ['_locale' => 'fr|en|ko'])]
class MovieController extends AbstractController
{
    public function __construct(
        private readonly BackgroundService            $backgroundService,
        private readonly DateService                  $dateService,
        private readonly HomeController               $homeController,
        private readonly ImageConfiguration           $imageConfiguration,
        private readonly ImageService                 $imageService,
        private readonly KeywordService               $keywordService,
        private readonly MovieDirectLinkRepository    $movieDirectLinkRepository,
        private readonly MovieLocalizedNameRepository $movieLocalizedNameRepository,
        private readonly MovieRepository              $movieRepository,
        private readonly MovieService                 $movieService,
        private readonly SettingsRepository           $settingsRepository,
        private readonly SourceRepository             $sourceRepository,
        private readonly TMDBService                  $tmdbService,
        private readonly TranslatorInterface          $translator,
        private readonly UserMovieRepository          $userMovieRepository,
        private readonly ApiWatchLink                 $watchLinkApi,
    )
    {
    }

    #[IsGranted('ROLE_USER')]
    #[Route('/index', name: 'index')]
    public function index(Request $request): Response
    {
        $user = $this->getUser();

        $filtersBoxSettings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'my movies boxes']);
        if (!$filtersBoxSettings) {
            $filtersBoxSettings = new Settings($user, 'my movies boxes', ['filters' => 0, 'pages' => 1]);
            $this->settingsRepository->save($filtersBoxSettings, true);
            $filterBoxOpen = 0;
//            $pageBoxOpen = true;
        } else {
            $data = $filtersBoxSettings->getData();
            $filterBoxOpen = $data['filters'];
//            $pageBoxOpen = $data['pages'];
        }
        $page = 1;
        $settings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'my movies']);
        if (!$settings) {
            $settings = new Settings($user, 'my movies', MovieService::WATCHLIST_DEFAULT_FILTERS);
            $this->settingsRepository->save($settings, true);
        }
        if (count($request->query->all())) {
            // /fr/movie/index?page=2 (liens de pagination) ou ?page=1&sort=name&order=ASC&limit=20&title=…
            // Les paramètres absents de l'URL gardent la valeur enregistrée (cf. filter())
            $saved = array_merge(MovieService::WATCHLIST_DEFAULT_FILTERS, $settings->getData() ?? []);
            $page = $request->query->getInt('page', 1);
            $settings->setData([
                'order' => $request->query->get('order', $saved['order']),
                'page' => $page,
                'limit' => $request->query->getInt('limit', $saved['limit']),
                'sort' => $request->query->get('sort', $saved['sort']),
                'title' => $request->query->get('title', $saved['title']),
            ]);
            $this->settingsRepository->save($settings, true);
        }
        $data = $settings->getData();
        $filters = [
            'order' => $data['order'],
            'page' => $page,
            'limit' => $data['limit'],
            'sort' => $data['sort'],
            'title' => $data['title'],
        ];

        $userMovieCount = $this->movieRepository->countMovieCards($user, $filters);
        // Nombre total de films, sans le filtre sur le titre : liste vide ou aucun résultat pour ce titre ?
        $userMovieTotalCount = strlen($filters['title'] ?? '') ? $this->movieRepository->countMovieCards($user, ['title' => '']) : $userMovieCount;
        $userMovies = $userMovieCount ? $this->movieService->getWatchlistCards($user, $filters) : [];

        $filterMeanings = [
            'name' => 'Name',
            'releaseDate' => 'Release date',
            'addedAt' => 'Date added',
            'DESC' => 'Descending',
            'ASC' => 'Ascending',
        ];

        return $this->render('movie/index.html.twig', [
            'userMovies' => $userMovies,
            'userMovieCount' => $userMovieCount,
            'userMovieTotalCount' => $userMovieTotalCount,
            'pages' => ceil($userMovieCount / $filters['limit']),
            'filterMeanings' => $filterMeanings,
            'filterBoxOpen' => $filterBoxOpen,
//            'pageBoxOpen' => $pageBoxOpen,
            'filters' => $filters,
            'background' => $this->backgroundService->getRandomBackgroundImage('/movies/posters_blurred'),
        ]);
    }

    #[Route('/search/all', name: 'search')]
    public function search(Request $request): Response
    {
        $simpleSeriesSearch = new MovieSearchDTO($request->getLocale(), 1);
        $simpleForm = $this->createForm(MovieSearchType::class, $simpleSeriesSearch);
        $simpleForm->handleRequest($request);
        if ($simpleForm->isSubmitted() && $simpleForm->isValid()) {
            $simpleSeriesSearch = $simpleForm->getData();
        }
        $searchResult = $this->handleSearch($simpleSeriesSearch);
        if ($searchResult['total_results'] == 1) {
            return $this->getOneResult($searchResult['results'][0]);
        }
        $movies = $this->getSearchResult($searchResult);

        return $this->render('movie/search.html.twig', [
            'form' => $simpleForm->createView(),
            'title' => 'Search a movie',
            'movieList' => $movies,
            'results' => [
                'total_results' => $searchResult['total_results'] ?? -1,
                'total_pages' => $searchResult['total_pages'] ?? 0,
                'page' => $searchResult['page'] ?? 0,
            ],
        ]);
    }

    #[Route('/discover', name: 'discover')]
    public function discover(#[CurrentUser] User $user, Request $request): Response
    {
        $intl = new IntlExtension();
        // Country names: with_origin_country
        $countries = $intl->getCountryNames($request->getLocale());
        // Language names: with_original_language
        $languages = $intl->getLanguageNames($request->getLocale());
        // Movie genre list: with_genres
        $genres = json_decode($this->tmdbService->getMovieGenres($request->getLocale()), true);
        $genres = array_column($genres['genres'], 'name', 'id');
        // Region
        $countryCode = $user->getCountry();

        return $this->render('movie/discover.html.twig', [
            'form' => null,
            'title' => 'Advanced search',
            'countries' => $countries,
            'languages' => $languages,
            'genres' => $genres,
            'userCountryCode' => $countryCode,
            'userCountryName' => $countryCode ? $intl->getCountryName($countryCode, $request->getLocale()) : null
        ]);
    }

    public function handleSearch(MovieSearchDTO $simpleMovieSearch): mixed
    {
        $query = $simpleMovieSearch->getQuery();
        $language = $simpleMovieSearch->getLanguage();
        $page = $simpleMovieSearch->getPage();
        $releaseDateYear = $simpleMovieSearch->getReleaseDateYear();

        $searchString = "query=$query&include_adult=false&page=$page";
        if ($releaseDateYear) $searchString .= "&year=$releaseDateYear";
        if (strlen($language)) $searchString .= "&language=$language";

        return json_decode($this->tmdbService->searchMovie($searchString), true);
    }

    #[Route('/favorite', name: 'favorite_index')]
    public function favoriteIndex(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $userMovies = array_map(function ($movie) use ($user) {
            $this->imageService->saveImage("posters", $movie['posterPath'], $this->imageConfiguration->getUrl('poster_sizes', 5), '/movies/');
            // release_date: 2024-07-24 → 24 juillet 2024
            $movie['releaseDateString'] = ucfirst($this->dateService->formatDateLong($movie['releaseDate'], $user->getTimezone() ?? 'Europe/Paris', $user->getPreferredLanguage() ?? 'fr'));
            $movie['lastViewedAtString'] = $movie['lastViewedAt'] ? ucfirst($this->dateService->formatDateLong($movie['lastViewedAt'], $user->getTimezone() ?? 'Europe/Paris', $user->getPreferredLanguage() ?? 'fr')) : null;
            return $movie;
        }, $this->movieRepository->getFavoriteMovieCards($user));

        $userMovieCount = count($userMovies);
        if (!$userMovieCount) {
            do {
                $userMovies = $this->getTMDBMovies();
            } while (!count($userMovies));
        }

        return $this->render('movie/favorite_index.html.twig', [
            'userMovies' => $userMovies,
            'userMovieCount' => $userMovieCount,
        ]);
    }

    #[IsGranted('ROLE_USER')]
    #[Route('/show/{id}', name: 'show', requirements: ['id' => '\d+'])]
    public function show(#[CurrentUser] User $user, Request $request, UserMovie $userMovie): Response
    {
        $locale = $request->getLocale();
        $language = "en-US";//($user->getPreferredLanguage() ?? $locale) . '-' . ($user->getCountry() ?? ($locale === 'fr' ? 'FR' : 'US'));
        $country = $user->getCountry() ?? 'FR';

        $tmdbId = $userMovie->getMovie()->getTmdbId();
        $dbMovie = $userMovie->getMovie();
        $overviewConflict = null;

        $movie = json_decode($this->tmdbService->getMovie($tmdbId, $language, [
            "credits",
            "images",
            "keywords",
            "recommendations",
            "release_dates",
            "translations",
            "videos",
            "watch/providers",
        ]), true);
        if (!$movie) {
            $movie = $this->createMovieFromDBMovie($dbMovie);
            //TODO: if movie not found on tmdb, ask for removal
        } else {
            $movie['found'] = true;
            $this->imageService->saveImage("posters", $movie['poster_path'], $this->imageConfiguration->getUrl('poster_sizes', 5), '/movies/');
            $this->imageService->saveImage("backdrops", $movie['backdrop_path'], $this->imageConfiguration->getUrl('backdrop_sizes', 3), '/movies/');
            if ($movie['belongs_to_collection']) {
                $this->imageService->saveImage("posters", $movie['belongs_to_collection']['poster_path'], $this->imageConfiguration->getUrl('poster_sizes', 5), '/movies/');
                $this->imageService->saveImage("backdrops", $movie['belongs_to_collection']['backdrop_path'], $this->imageConfiguration->getUrl('backdrop_sizes', 3), '/movies/');
            }
            $movie['translations'] = $this->movieService->getTranslations($movie['translations']['translations'], $userMovie, $overviewConflict);
            $updated = $this->movieService->checkMovieImage('', $movie, $dbMovie, 'backdrop');
            $updated = $this->movieService->checkMovieImage('', $movie, $dbMovie, 'poster') || $updated;

            $updated = $this->movieService->checkMovieCollection('', $movie, $dbMovie) || $updated;

            $updated = $this->movieService->checkMovieInfos('', $movie, $dbMovie, $user->getCountry() ?? "FR") || $updated;

            if ($updated) {
                $now = $this->dateService->newDateImmutable('now', $user->getTimezone() ?? 'Europe/Paris');
                $dbMovie->setUpdatedAt($now);
                $this->movieRepository->save($dbMovie, true);
            }
        }
        $blurredPosterPath = $this->imageService->blurPoster($dbMovie->getPosterPath(), 'movies', 8);

        $this->getBelongToCollection($movie);
        $this->getCredits($movie);
        $this->getProviders($movie, $country);
        $this->getProductionCompanies($movie);
        $this->getReleaseDates($movie);
        $this->getRecommandations($movie);
        $this->getWatchLinks($movie, $dbMovie);
        $this->getLocalizedName($movie, $dbMovie);
        $this->getLocalizedOverviews($movie, $dbMovie);
        $this->getSources($movie);
        $movie['missing_translations'] = $this->keywordService->keywordsTranslation($movie['keywords']['keywords'], $request->getLocale());

        $previousUserMovie = $this->userMovieRepository->findPreviousUserMovie($user->getId(), $userMovie->getId());
        $nextUserMovie = $this->userMovieRepository->findNextUserMovie($user->getId(), $userMovie->getId());

        $translations = [
            'Localized overviews' => $this->translator->trans('Localized overviews'),
            'Additional overviews' => $this->translator->trans('Additional overviews'),
            'Edit' => $this->translator->trans('Edit'),
            'Delete' => $this->translator->trans('Delete'),
            'Add' => $this->translator->trans('Add'),
            'Update' => $this->translator->trans('Update'),
            'Remove from favorites' => $this->translator->trans('Remove from favorites'),
            'Add to favorites' => $this->translator->trans('Add to favorites'),
            'This field is required' => $this->translator->trans('This field is required'),
            'Backdrop' => $this->translator->trans('Backdrop'),
            'Poster' => $this->translator->trans('Poster'),
            'Logo' => $this->translator->trans('Logo'),
            'Watch on' => $this->translator->trans('Watch on'),
            'Add answer' => $this->translator->trans('Add answer'),
            'Add images' => $this->translator->trans('Add images'),
            'Send your comment' => $this->translator->trans('Send your comment'),
        ];
        $providers = $this->watchLinkApi->getWatchProviders($user->getCountry() ?? 'FR');
        return $this->render('movie/show.html.twig', [
            'userMovie' => $userMovie,
            'movie' => $movie,
            'overviewConflict' => $overviewConflict,
            'dbMovie' => $dbMovie,
            'images' => $this->getImages($movie['id'], $locale),
            'blurredPosterPath' => $blurredPosterPath,
            'providers' => $providers,
            'translations' => $translations,
            'timezone' => null,//$user->getTimezone() ?? 'Europe/Paris',
            'previousUserMovie' => $previousUserMovie,
            'nextUserMovie' => $nextUserMovie
        ]);
    }

    #[Route('/tmdb/{id}', name: 'tmdb', requirements: ['id' => '\d+'])]
    public function tmdb(Request $request, int $id): Response
    {
        $user = $this->getUser();
        if ($user) {
            $movie = $this->movieRepository->findOneBy(['tmdbId' => $id]);
            if ($movie) {
                $userMovie = $this->userMovieRepository->findOneBy(['movie' => $movie, 'user' => $user]);
                if ($userMovie) {
                    return $this->redirectToRoute('app_movie_show', ['id' => $userMovie->getId()]);
                }
            }
        }
        $locale = $user->getPreferredLanguage() ?? $request->getLocale();
        $language = $locale === 'fr' ? 'fr-FR' : 'en-US';
        $country = $user->getCountry() ?? 'FR';
        $movie = json_decode($this->tmdbService->getMovie($id, 'en-US', ['translations', 'videos', 'images', 'keywords', 'credits', 'recommendations', 'watch/providers', 'release_dates']), true);

        $this->imageService->saveImage("posters", $movie['poster_path'], $this->imageConfiguration->getUrl('poster_sizes', 5), '/movies/');
        $this->imageService->saveImage("backdrops", $movie['backdrop_path'], $this->imageConfiguration->getUrl('backdrop_sizes', 3), '/movies/');
        if ($movie['belongs_to_collection']) {
            $this->imageService->saveImage("posters", $movie['belongs_to_collection']['poster_path'], $this->imageConfiguration->getUrl('poster_sizes', 5), '/movies/');
            $this->imageService->saveImage("backdrops", $movie['belongs_to_collection']['backdrop_path'], $this->imageConfiguration->getUrl('backdrop_sizes', 3), '/movies/');
        }
        $blurredPosterPath = $movie['poster_path'] ? $this->imageService->blurPoster($movie['poster_path'], 'movies', 8) : null;
        $this->getCredits($movie);
        $this->getProviders($movie, $country);
        $this->getReleaseDates($movie);
        $this->getRecommandations($movie);

        $translations = $movie['translations']['translations'];
        $spokenLanguageTranslations = null;
        $localizedTranslations = null;
        $usTranslations = null;
        $spokenLanguage = $movie['spoken_languages'][0]['iso_639_1'] ?? null;
        if ($spokenLanguage) {
            $spokenLanguageTranslations = array_find($translations, fn($translation) => $translation['iso_639_1'] === $spokenLanguage);
        }
        if ($spokenLanguage != $locale) {
            $localizedTranslations = array_find($translations, fn($translation) => $translation['iso_639_1'] === $locale);
        }
        if ($locale != 'en') {
            $usTranslations = array_find($translations, fn($translation) => $translation['iso_639_1'] === 'en');
        }

        return $this->render('movie/tmdb.html.twig', [
            'movie' => $movie,
            'providers' => [],
            'blurredPosterPath' => $blurredPosterPath,
            'translations' => [$localizedTranslations, $spokenLanguageTranslations, $usTranslations],
        ]);
    }

    #[Route('/collection/{id}', name: 'collection', requirements: ['id' => '\d+'])]
    public function collection(int $id): Response
    {
        $collection = json_decode($this->tmdbService->getMovieCollection($id), true);

        $this->imageService->saveImage("posters", $collection['poster_path'], $this->imageConfiguration->getUrl('poster_sizes', 5), '/movies/');
        $this->imageService->saveImage("backdrops", $collection['backdrop_path'], $this->imageConfiguration->getUrl('backdrop_sizes', 3), '/movies/');

        foreach ($collection['parts'] as $part) {
            $this->imageService->saveImage("posters", $part['poster_path'], $this->imageConfiguration->getUrl('poster_sizes', 5), '/movies/');
            $this->imageService->saveImage("backdrops", $part['backdrop_path'], $this->imageConfiguration->getUrl('backdrop_sizes', 3), '/movies/');
        }

        // Films de la collection déjà ajoutés par l'utilisateur (ids TMDB)
        $user = $this->getUser();
        $addedIds = [];
        if ($user && count($collection['parts'])) {
            $addedIds = array_column($this->userMovieRepository->userMoviesByTMDBIds($user, array_column($collection['parts'], 'id')), 'id');
        }
        $collection['parts'] = array_map(function ($part) use ($addedIds) {
            $part['added'] = in_array($part['id'], $addedIds);
            return $part;
        }, $collection['parts']);
        $missingCount = count(array_filter($collection['parts'], fn($part) => !$part['added']));

        return $this->render('movie/collection.html.twig', [
            'collection' => $collection,
            'missingCount' => $user ? $missingCount : 0,
        ]);
    }

    #[IsGranted('ROLE_USER')]
    #[Route('/add/{id}', name: 'add', requirements: ['id' => '\d+'])]
    public function add(int $id): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $userMovie = $this->movieService->addMovieToWatchlist($user, $id)['userMovie'];

        return $this->redirectToRoute('app_movie_show', ['id' => $userMovie->getId()]);
    }

    #[IsGranted('ROLE_USER')]
    #[Route('/remove/{id}', name: 'remove', requirements: ['id' => '\d+'])]
    public function remove(int $id): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $userMovie = $this->userMovieRepository->findOneBy(['id' => $id]);

        if ($userMovie && $userMovie->getUser() === $user) {
            $this->userMovieRepository->remove($userMovie, true);
        }

        return $this->json([
            'ok' => true,
        ]);
    }

    #[IsGranted('ROLE_USER')]
    #[Route('/filter', name: 'filter', methods: ['POST'])]
    public function filter(Request $request): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $data = json_decode($request->getContent(), true);
        $filters = [];
        foreach ($data as $filter) {
            $filters[$filter['key']] = $filter['value'];
        }

        $settings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'my movies']);
        $settings->setData($filters);
        $this->settingsRepository->save($settings, true);

        $userMovies = array_map(function ($movie) use ($user) {
            $this->imageService->saveImage("posters", $movie['posterPath'], $this->imageConfiguration->getUrl('poster_sizes', 5), '/movies/');
            // release_date: 2024-07-24 → 24 juillet 2024
            $movie['releaseDateString'] = $movie['releaseDate'] ? ucfirst($this->dateService->formatDateLong($movie['releaseDate'], $user->getTimezone() ?? 'Europe/Paris', $user->getPreferredLanguage() ?? 'fr')) : null;
            $movie['lastViewedAtString'] = $movie['lastViewedAt'] ? ucfirst($this->dateService->formatDateLong($movie['lastViewedAt'], $user->getTimezone() ?? 'Europe/Paris', $user->getPreferredLanguage() ?? 'fr')) : null;
            return $movie;
        }, $this->movieRepository->getMovieCards($user, $filters));

        $userMovieCount = $this->movieRepository->countMovieCards($user, $filters);
        $totalPages = ceil($userMovieCount / $filters['limit']);

        $paginations[0] = $this->getPagination(1, $filters['page'], $totalPages, 'app_movie_index', $request->getLocale());
        $paginations[1] = $this->getPagination(2, $filters['page'], $totalPages, 'app_movie_index', $request->getLocale());

        return $this->json([
            'ok' => true,
            'body' => [
                'userMovies' => $userMovies,
                'userMovieCount' => $userMovieCount,
                'pages' => $totalPages,
                'filters' => $filters,
                'paginationSections' => $paginations,
            ],
        ]);
    }

    #[IsGranted('ROLE_USER')]
    #[Route('/rating/{id}', name: 'rating', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function ratingMovie(Request $request, UserMovie $userMovie): Response
    {
        $data = json_decode($request->getContent(), true);
        $rating = $data['rating'];
        $userMovie->setRating($rating);
        $this->userMovieRepository->save($userMovie, true);

        return $this->json([
            'ok' => true,
        ]);
    }

    #[IsGranted('ROLE_USER')]
    #[Route('/favorite/{id}', name: 'favorite', requirements: ['id' => Requirement::DIGITS])]
    public function favoriteSeries(Request $request, UserMovie $userMovie): Response
    {
        $data = json_decode($request->getContent(), true);
        $newFavoriteValue = $data['favorite'];
        $userMovie->setFavorite($newFavoriteValue);
        $this->userMovieRepository->save($userMovie, true);

        return $this->json([
            'ok' => true,
        ]);
    }

    #[IsGranted('ROLE_USER')]
    #[Route('/add/direct/link/{id}', name: 'add_watch_link', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function addWatchLink(Request $request, UserMovie $userMovie): Response
    {
        $data = json_decode($request->getContent(), true);
        $url = $data['url'];
        $title = $data['title'];
        $providerId = $data['provider'];
        if ($providerId == "") $providerId = null;

        $movie = $userMovie->getMovie();

        $watchLink = new MovieDirectLink($url, $title, $movie, $providerId);
        $this->movieDirectLinkRepository->save($watchLink, true);

        return $this->json([
            'ok' => true,
        ]);
    }

    #[Route('/infos/add/{id}', name: 'add_infos', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function addInfos(Request $request, Movie $movie): Response
    {
        $data = json_decode($request->getContent(), true);

        // "production_companies": [
        //    {
        //      "id": 14,
        //      "logo_path": "/m6AHu84oZQxvq7n1rsvMNJIAsMu.png",
        //      "name": "Miramax",
        //      "origin_country": "US"
        //    },

        return $this->json([
            'ok' => true,
            'title' => $movie->getTitle(),
            'name' => $data['name'] ?? null,
        ]);
    }

    private function getTMDBMovies(): array
    {
        $arr = $this->homeController->getMovieSelection(new AsciiSlugger, 'FR');
        shuffle($arr);
        return array_map(function ($movie) {
            return [
                'userMovieId' => null,
                'title' => $movie['title'],
                'poster_path' => $movie['poster_path'],
                'release_date' => "",
                'date' => $movie['date'],
                'id' => $movie['id'],
            ];
        }, $arr);
    }

    private function getPagination(int $index, int $page, int $totalPages, string $route, string $locale): string
    {
        return $this->renderView('_blocks/_pagination.html.twig', [
            'index' => $index,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'route' => $route,
            '_locale' => $locale,
        ]);
    }

    public function getCredits(array &$movie): void
    {
        $slugger = new ASCIISlugger();
        $profileUrl = $this->imageConfiguration->getUrl('profile_sizes', 2);
        $movie['credits']['cast'] = array_map(function ($people) use ($slugger, $profileUrl) {
            $people['profile_path'] = $people['profile_path'] ? $profileUrl . $people['profile_path'] : null;
            $people['slug'] = $slugger->slug($people['name']);
            return $people;
        }, $movie['credits']['cast']);
        /* Regroupe les postes d'une même personne sur une seule carte */
        $crew = [];
        foreach ($movie['credits']['crew'] as $people) {
            $id = $people['id'];
            if (!key_exists($id, $crew)) {
                $people['profile_path'] = $people['profile_path'] ? $profileUrl . $people['profile_path'] : null;
                $people['slug'] = $slugger->slug($people['name']);
                $people['jobs'] = [];
                $crew[$id] = $people;
            }
            if ($people['job'] && !in_array($people['job'], $crew[$id]['jobs'])) {
                $crew[$id]['jobs'][] = $people['job'];
            }
        }
        $movie['credits']['crew'] = array_values(array_map(function ($people) {
            $people['job'] = implode(', ', $people['jobs']);
            return $people;
        }, $crew));
    }

    public function getBelongToCollection(array $movie): void
    {
        if (key_exists('belongs_to_collection', $movie)) {
            $collection = $movie['belongs_to_collection'];
            if ($collection) {
                $this->imageService->saveImage("posters", $collection['poster_path'], $this->imageConfiguration->getUrl('poster_sizes', 5), '/movies/');
                $this->imageService->saveImage("backdrops", $collection['backdrop_path'], $this->imageConfiguration->getUrl('backdrop_sizes', 3), '/movies/');
            }
        }
    }

    public function getProviders(array &$movie, string $country): void
    {
        $providers = $movie['watch/providers']['results'][$country] ?? [];
        $logoUrl = $this->imageConfiguration->getUrl('logo_sizes', 3);

        if (key_exists('flatrate', $providers)) {
            $flatrate = array_map(function ($p) use ($logoUrl) {
                $p['logo_path'] = $p['logo_path'] ? $logoUrl . $p['logo_path'] : null;
                return $p;
            }, $providers['flatrate'] ?? []);
            $movie['providers']['flatrate'] = $flatrate;
        } else {
            $movie['providers']['flatrate'] = [];
        }

        if (key_exists('buy', $providers)) {
            $buy = array_map(function ($p) use ($logoUrl) {
                $p['logo_path'] = $p['logo_path'] ? $logoUrl . $p['logo_path'] : null;
                return $p;
            }, $providers['buy'] ?? []);
            $movie['providers']['buy'] = $buy;
        } else {
            $movie['providers']['buy'] = [];
        }
        $buyIds = array_column($movie['providers']['buy'], 'provider_id');

        if (key_exists('rent', $providers)) {
            $rent = array_map(function ($p) use ($logoUrl) {
                $p['logo_path'] = $p['logo_path'] ? $logoUrl . $p['logo_path'] : null;
                return $p;
            }, $providers['rent'] ?? []);
            $movie['providers']['rent'] = $rent;
        } else {
            $movie['providers']['rent'] = [];
        }
        $rentIds = array_column($movie['providers']['rent'], 'provider_id');

        $movie['providers']['rent_buy_difference'] = count(array_diff($rentIds, $buyIds)) > 0;

        $movie['watch/providers'] = null;
    }

    private function getImages($movieId, string $locale): array
    {
        $images = json_decode($this->tmdbService->getMovieImages($movieId), true);
        $imageLanguages = [];
        $counts = [];
        foreach (['backdrops', 'logos', 'posters'] as $key) {
            if (!key_exists($key, $images)) {
                $images[$key] = [];
            }
            foreach ($images[$key] as $image) {
                $imageLanguages[] = $image['iso_639_1'];
            }
            $counts[$key] = count($images[$key]);
        }
        $imageLanguages = array_unique(array_filter($imageLanguages));
        $languages = (new IntlExtension)->getLanguageNames($locale);
        $languagesArr0 = ['all' => $this->translator->trans('All languages')];
        $languagesArr1 = [];
        foreach ($imageLanguages as $lang) {
            $languagesArr1[$lang] = key_exists($lang, $languages) ? ucfirst($languages[$lang]) : $lang;
        }
        asort($languagesArr1);
        $images['select'] = array_merge($languagesArr0, $languagesArr1);
        $images['counts'] = $counts;

        // backdrops: {i:0;s:4:"w300";i:1;s:4:"w780";i:2;s:5:"w1280";i:3;s:8:"original";}
        $images['backdrop_path']['300w'] = $this->imageConfiguration->getUrl('backdrop_sizes', 0);
        $images['backdrop_path']['780w'] = $this->imageConfiguration->getUrl('backdrop_sizes', 1);
        $images['backdrop_path']['1280w'] = $this->imageConfiguration->getUrl('backdrop_sizes', 2);
        $images['backdrop_path']['1920w'] = $this->imageConfiguration->getUrl('backdrop_sizes', 3);
        // posters: {i:0;s:3:"w92";i:1;s:4:"w154";i:2;s:4:"w185";i:3;s:4:"w342";i:4;s:4:"w500";i:5;s:4:"w780";i:6;s:8:"original";}
        $images['poster_path']['92w'] = $this->imageConfiguration->getUrl('poster_sizes', 0);
        $images['poster_path']['154w'] = $this->imageConfiguration->getUrl('poster_sizes', 1);
        $images['poster_path']['185w'] = $this->imageConfiguration->getUrl('poster_sizes', 2);
        $images['poster_path']['342w'] = $this->imageConfiguration->getUrl('poster_sizes', 3);
        $images['poster_path']['500w'] = $this->imageConfiguration->getUrl('poster_sizes', 4);
        $images['poster_path']['780w'] = $this->imageConfiguration->getUrl('poster_sizes', 5);
        $images['poster_path']['1080w'] = $this->imageConfiguration->getUrl('poster_sizes', 6);
        // logos: {i:0;s:3:"w45";i:1;s:3:"w92";i:2;s:4:"w154";i:3;s:4:"w185";i:4;s:4:"w300";i:5;s:4:"w500";i:6;s:8:"original";}
        $images['logo_path']['45w'] = $this->imageConfiguration->getUrl('logo_sizes', 0);
        $images['logo_path']['92w'] = $this->imageConfiguration->getUrl('logo_sizes', 1);
        $images['logo_path']['154w'] = $this->imageConfiguration->getUrl('logo_sizes', 2);
        $images['logo_path']['185w'] = $this->imageConfiguration->getUrl('logo_sizes', 3);
        $images['logo_path']['300w'] = $this->imageConfiguration->getUrl('logo_sizes', 4);
        $images['logo_path']['500w'] = $this->imageConfiguration->getUrl('logo_sizes', 5);
        $images['logo_path']['1000w'] = $this->imageConfiguration->getUrl('logo_sizes', 6);

        return $images;
    }

    public function getProductionCompanies(array &$movie): void
    {
        $pc = $movie['production_companies'] ?? [];
        usort($pc, function ($a, $b) {
            return $b['logo_path'] <=> $a['logo_path'];
        });
        $logoUrl = $this->imageConfiguration->getUrl('logo_sizes', 3);
        $pc = array_map(function ($p) use ($logoUrl) {
            $p['logo_path'] = $p['logo_path'] ? $logoUrl . $p['logo_path'] : null;
            return $p;
        }, $pc);
        $movie['production_companies'] = $pc;
    }

    public function getReleaseDates(array &$movie): void
    {
        $releaseDates = array_filter($movie['release_dates']['results'], function ($rd) {
            return $rd['iso_3166_1'] === 'FR';
        });
        $releaseDates = array_values($releaseDates);
        if (count($releaseDates)) {
            $releaseDates = $releaseDates[0]['release_dates'];
        } else {
            $releaseDates = [];
        }
        $releaseDates = array_map(function ($rd) {
            $types = [1 => 'Premiere', 2 => 'Theatrical (limited)', 3 => 'Theatrical', 4 => 'Digital', 5 => 'Physical', 6 => 'TV'];
            $rd['type_string'] = $types[$rd['type']];
            return $rd;
        }, $releaseDates);

        $movie['release_dates'] = $releaseDates;
    }

    public function getRecommandations(array &$movie): void
    {
        $posterUrl = $this->imageConfiguration->getUrl('poster_sizes', 5);
        $recommandations = array_map(function ($movie) use ($posterUrl) {
            $this->imageService->saveImage("posters", $movie['poster_path'], $posterUrl, '/movies/');
            return [
                'id' => $movie['id'],
                'title' => $movie['title'],
                'poster_path' => $movie['poster_path'],
                'release_date' => $movie['release_date'],
            ];
        }, $movie['recommendations']['results']);
        $movie['recommendations'] = $recommandations;
    }

    public function getWatchLinks(array &$movie, Movie $dbMovie): void
    {
        $movie['watchLinks'] = $dbMovie->getMovieDirectLinks()->toArray();
    }

    public function getLocalizedName(array &$movie, Movie $dbMovie): void
    {
        /*$arr = array_filter($dbMovie->getMovieLocalizedNames()->toArray(), function ($name) {
            return $name['iso_3166_1'] === 'FR';
        });*/
        $localizedName = $this->movieLocalizedNameRepository->findOneBy(['movie' => $dbMovie, 'locale' => 'fr']);
        $movie['localized_name'] = $localizedName;
    }

    public function getLocalizedOverviews(array &$movie, Movie $dbMovie): void
    {
        $movie['localized_overviews'] = $dbMovie->getMovieLocalizedOverviews()->toArray();
    }

    public function getSources(array &$movie): void
    {
        $sources = $this->sourceRepository->findAll();
        $movie['sources'] = $sources;
    }

    public function createMovieFromDBMovie(Movie $dbMovie): array
    {
        $movie['backdrop_path'] = $dbMovie->getBackdropPath();
        $movie['belongs_to_collection'] = $dbMovie->getCollection();
        $movie['genres'] = [];
        $movie['homepage'] = null;
        $movie['id'] = $dbMovie->getTmdbId();
        $movie['origin_country'] = $dbMovie->getOriginCountry();
        $movie['original_language'] = $dbMovie->getOriginalLanguage();
        $movie['original_title'] = $dbMovie->getOriginalTitle();
        $movie['overview'] = $dbMovie->getOverview();
        $movie['poster_path'] = $dbMovie->getPosterPath();
        $movie['production_companies'] = [];
        $movie['production_countries'] = [];
        $movie['release_date'] = $dbMovie->getReleaseDate();
        $movie['revenue'] = null;
        $movie['runtime'] = $dbMovie->getRuntime();
        $movie['spoken_languages'] = [];
        $movie['status'] = $dbMovie->getStatus();
        $movie['tagline'] = $dbMovie->getTagline();
        $movie['title'] = $dbMovie->getTitle();
        $movie['video'] = false;
        $movie['vote_average'] = $dbMovie->getVoteAverage();
        $movie['vote_count'] = $dbMovie->getVoteCount();
        $movie['videos']['results'] = [];
        $movie['images']['backdrops'] = [];
        $movie['images']['logos'] = [];
        $movie['images']['posters'] = [];
        $movie['credits']['cast'] = [];
        $movie['credits']['crew'] = [];
        $movie['recommendations']['results'] = [];
        $movie['keywords']['keywords'] = [];
        $movie['watch/providers']['results'] = [];
        $movie['release_dates']['results'] = [];
        $movie['found'] = false;

        return $movie;
    }

    public function getSearchResult(array $searchResult): array
    {
        return array_map(function ($movie) {
            $this->imageService->saveImage("posters", $movie['poster_path'], $this->imageConfiguration->getUrl('poster_sizes', 5), '/movies/');
            $movie['poster_path'] = $movie['poster_path'] ? '/movies/posters' . $movie['poster_path'] : null;

            return [
                'tmdb' => true,
                'id' => $movie['id'],
                'title' => $movie['title'],
                'release_date' => $movie['release_date'],
                'poster_path' => $movie['poster_path'],
            ];
        }, $searchResult['results'] ?? []);
    }

    public function getOneResult(array $movie): Response
    {
        return $this->redirectToRoute('app_movie_tmdb', [
            'id' => $movie['id'],
        ]);
    }
}
