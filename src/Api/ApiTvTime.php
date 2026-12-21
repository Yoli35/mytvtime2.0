<?php

namespace App\Api;

use App\Entity\User;
use App\Repository\MovieRepository;
use App\Repository\PeopleUserPreferredNameRepository;
use App\Repository\SeriesRepository;
use App\Service\ImageConfiguration;
use App\Service\ImageService;
use App\Service\PeopleCreditService;
use App\Service\TvTimeService;
use Closure;
use Doctrine\DBAL\Exception;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\DependencyInjection\Attribute\AutowireMethodOf;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[Route('/api/tv/time', name: 'api_tv_time_')]
readonly class ApiTvTime
{
    public function __construct(
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure                           $renderView,
        private ImageConfiguration                $imageConfiguration,
        private ImageService                      $imageService,
        private MovieRepository                   $movieRepository,
        private PeopleCreditService               $peopleCreditService,
        private PeopleUserPreferredNameRepository $peopleUserPreferredNameRepository,
        private SeriesRepository                  $seriesRepository,
        private TvTimeService                     $tvTimeService,
    )
    {
    }

    /**
     * @throws Exception
     */
    #[Route('/check', name: 'check', methods: ['POST'])]
    public function check(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $inputBag = $request->getPayload();
        $tab = $inputBag->getInt('tab');
        $sort = $inputBag->get('sort');
        $kind = $inputBag->get('kind');

        $tabString = match ($tab) {
            1 => 'movies',
            2 => 'coming',
            default => 'series',
        };

        $view = 'No data yet ;p';
        $noVoteView = null;
        $locale = $user->getPreferredLanguage() ?? $request->getLocale();

        if ($sort != null) {
            $this->tvTimeService->setTvTimeSort($user, $tabString, intval($sort));
        }
        if ($kind != null) {
            $this->tvTimeService->setTvTimeKind($user, $tabString, intval($kind));
        }
        $data = $this->tvTimeService->getTvTimeData($user, $locale);

        if ($data['tab'] == 0) {
            $noVoteView = ($this->renderView)('_blocks/tv_time/_card_series_vote.html.twig', ['seriesArr' => $data['noVoteArr']]);
            $view = ($this->renderView)('_blocks/tv_time/_wrapper_series.html.twig', [
                'tab' => $data['tab'],
                'series' => $data['series']['content'],
                'users' => $data['series']['users'],
                'watchLinks' => $data['series']['watchLinks'],
                'week' => $data['week'],
                'list' => $data['list'],
                'seriesKind' => $data['series-kind'],
                'loadCount' => $data['loadCount'],
            ]);
        }

        if ($data['tab'] == 1) {
            $view = ($this->renderView)('_blocks/tv_time/_wrapper_movies.html.twig', [
                'tab' => $data['tab'],
                'movies' => $data['movies']['results'],
                'moviesCount' => $data['movies']['count'],
                'list' => $data['list'],
                'moviesKind' => $data['movies-kind'],
                'loadCount' => $data['loadCount'],
            ]);
        }

        if ($data['tab'] == 2) {
            $view = ($this->renderView)('_blocks/tv_time/_wrapper_coming.html.twig', [
                'tab' => $data['tab'],
                'list' => $data['list'],
                'comingKind' => $data['coming-kind'],
                'comingMedia' => $data['coming']['media'],
                'comingActors' => $data['coming']['actors'],
                'loadCount' => $data['loadCount'],
            ]);
        }

        return new JsonResponse([
            'view' => $view,
            'noVoteView' => $noVoteView,
            'data' => $data,
        ]);
    }

    /**
     * Onglet « À venir › Acteurs » : page suivante (direction "after") ou précédente ("before") à partir d'un curseur.
     */
    #[Route('/coming/actors', name: 'coming_actors', methods: ['GET'])]
    public function comingActors(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $direction = $request->query->get('direction') === 'before' ? 'before' : 'after';
        $cursor = PeopleCreditService::parseCursor($request->query->getString('cursor'));
        if (!$cursor) {
            return new JsonResponse(['status' => 'error', 'message' => 'Invalid cursor'], 400);
        }
        $locale = $user->getPreferredLanguage() ?? $request->getLocale();
        $items = $this->peopleCreditService->comingActorsPage($user->getId(), $locale, $cursor, $direction);

        $html = implode("\n", array_map(fn($item) => ($this->renderView)('_blocks/tv_time/_card_coming_actors.html.twig', ['item' => $item]), $items));

        return new JsonResponse([
            'status' => 'success',
            'html' => $html,
            'count' => count($items),
            'cursor' => $items ? ($direction === 'after' ? end($items)['cursor'] : $items[0]['cursor']) : null,
            'end' => count($items) < PeopleCreditService::COMING_PAGE_SIZE,
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/show-more', name: 'show_more', methods: ['POST'])]
    public function showMore(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $inputBag = $request->getPayload();
        $content = $inputBag->get('content');
        $offset = $inputBag->getInt('offset');

        $locale = $user->getPreferredLanguage() ?? $request->getLocale();

        if ($content === 'ended') {
            $seriesEnded = $this->tvTimeService->seriesEnded($user, $locale, $offset);
            $watchLinks = $seriesEnded['wp'];
            $block = array_map(function ($item) use ($watchLinks) {
                return ($this->renderView)('_blocks/tv_time/_card_series_ended.html.twig', [
                        'series' => $item,
                        'watchLinks' => $watchLinks
                    ]) . "\n";
            }, $seriesEnded['items']);
            $block = implode('', $block);
            return new JsonResponse([
                'new_episode' => true,
                'block' => $block,
                'count' => count($seriesEnded['items']),
                'total' => $seriesEnded['count']
            ]);
        }
        if ($content === 'not-watched-in-a-while') {
            $series = $this->tvTimeService->seriesNotSeenInAWhile($user, $locale, $offset);

            $watchLinks = $series['wp'];
            $block = array_map(function ($item) use ($watchLinks) {
                return ($this->renderView)('_blocks/tv_time/_card_series.html.twig', [
                        'series' => $item,
                        'watchLinks' => $watchLinks,
                        'next' => false,
                        'while' => true
                    ]) . "\n";
            }, $series['items']);
            $block = implode('', $block);
            return new JsonResponse([
                'new_episode' => true,
                'block' => $block,
                'count' => count($series['items']),
                'total' => $series['count']
            ]);
        }

        return new JsonResponse([
            'new_episode' => false,
            'block' => [],
            'count' => 0,
            'total' => 0
        ]);
    }

    #[Route('/layout', name: 'layout', methods: ['POST'])]
    public function layout(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $inputBag = $request->getPayload();
        $layout = $inputBag->get('layout');
        $this->tvTimeService->setTvTimeLayout($user, $layout);

        return new JsonResponse(['layout' => $layout]);
    }

    /**
     * @throws Exception
     */
    #[Route('/cast', name: 'cast', methods: ['POST'])]
    public function cast(Request $request): JsonResponse
    {
        $inputBag = $request->getPayload();
        $tmdbId = $inputBag->getInt('tmdbId');
        $seasonNumber = $inputBag->getInt('seasonNumber');
        $episodeNumber = $inputBag->getInt('episodeNumber');
        $episodeId = $inputBag->getInt('episodeId');
        $cast = $this->tvTimeService->getTvTimeEpisodeShowCast($tmdbId, $seasonNumber, $episodeNumber);
        $peopleIds = array_column($cast, 'id');
        $arr = $this->peopleUserPreferredNameRepository->getPreferredNames($peopleIds);
        $preferredNames = array_unique(array_column($arr, 'name', 'tmdb_id'));

        $slugger = new AsciiSlugger();
        $profileUrl = $this->imageConfiguration->getUrl('profile_sizes', 2);
        $cast = array_map(function ($cast) use ($slugger, $profileUrl, $preferredNames) {
            $cast['profile_path'] = $cast['profile_path'] ? $profileUrl . $cast['profile_path'] : null; // w185
            $cast['preferred_name'] = null;
            if (key_exists($cast['id'], $preferredNames)) {
                $cast['preferred_name'] = $preferredNames[$cast['id']];
                $cast['slug'] = $slugger->slug($cast['preferred_name'])->lower()->toString();
            } else
                $cast['slug'] = $slugger->slug($cast['name'])->lower()->toString();
            if ($cast['slug'] == '') {
                $cast['slug'] = 'person-' . $cast['id'];
            }
            return $cast;
        }, $cast);
        $view = ($this->renderView)('_blocks/tv_time/_cast.html.twig', ['cast' => $cast, 'episodeId' => $episodeId]);
        return new JsonResponse(['block' => $view]);
    }

    #[Route('/week', name: 'week', methods: ['POST'])]
    public function week(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $inputBag = $request->getPayload();
        $week = $inputBag->getInt('week');
        $this->tvTimeService->setTvTimeWeek($user, $week);

        return new JsonResponse(['week' => $week]);
    }

    #[Route('/tab', name: 'tab', methods: ['POST'])]
    public function tab(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $inputBag = $request->getPayload();
        $tabIndex = $inputBag->get('tabIndex');
        $this->tvTimeService->setTvTimeTab($user, $tabIndex);

        return new JsonResponse(['tabIndex' => $tabIndex]);
    }

    /**
     * @throws Exception
     */
    #[Route('/posters', name: 'posters')]
    public function posters(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $aspectRatio = floatval($request->query->get('aspectRatio'));
        // Source imposée (renouvellement du lot) ou tirée au sort (séries / films)
        $source = $request->query->get('source');
        if (!in_array($source, ['series', 'movies'], true)) {
            $source = time() % 2 ? 'series' : 'movies';
        }
        $locale = $request->getLocale();
        $userId = $user->getId();

        $type = $aspectRatio > 1 ? 'backdrop' : 'poster';
        $imageUrl = $aspectRatio > 1
            ? $this->imageConfiguration->getUrl('backdrop_sizes', 3)
            : $this->imageConfiguration->getUrl('poster_sizes', 5);

        $totals = [
            'series' => $this->seriesRepository->countSeriesImages($userId, $type),
            'movies' => $this->movieRepository->countMoviesImages($userId, $type),
        ];
        $other = $source === 'series' ? 'movies' : 'series';
        // Source demandée vide : on se rabat sur l'autre
        if (!$totals[$source] && $totals[$other]) {
            [$source, $other] = [$other, $source];
        }
        $total = $totals[$source];
        // Taille du lot selon le stock : un tiers des images disponibles, entre 10 et 50,
        // afin que le renouvellement (stock > 2 × lot) profite au plus grand nombre
        $limit = intdiv($total, 3)
                |> (fn($x) => max(10, $x))
                |> (fn($x) => min(50, $x));

        if ($source === 'series') {
            $arr = $this->seriesRepository->getSeriesImages($userId, $type, $limit, $locale);
            $this->imageService->saveImages($arr, $type, $imageUrl);
        } else {
            $arr = $this->movieRepository->getMoviesImages($userId, $type, $limit, $locale);
            $this->imageService->saveImages($arr, $type, $imageUrl, '/movies/');
        }

        return new JsonResponse([
            'images' => $arr,
            'range' => $arr ? $this->getRange($arr) : '',
            'source' => $source,
            // Lot suivant : l'autre source si elle a des images, sinon la même
            'nextSource' => $totals[$other] ? $other : $source,
            // Renouvellement utile : l'autre source a des images, ou la source courante
            // a assez d'images pour qu'un nouveau tirage apporte de la nouveauté
            'renewable' => $totals[$other] > 0 || $total > 2 * $limit,
        ]);
    }

    private function getRange(array $arr): string
    {
        $min = min(array_column($arr, 'year'));
        $max = max(array_column($arr, 'year'));
        return $min != $max ? $min . ' - ' . $max : $min;
    }
}