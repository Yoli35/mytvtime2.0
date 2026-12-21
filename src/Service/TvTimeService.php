<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Settings;
use App\Entity\User;
use App\Repository\SettingsRepository;
use App\Repository\UserMovieRepository;
use App\Repository\UserSeriesRepository;
use Closure;
use Doctrine\DBAL\Exception;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\DependencyInjection\Attribute\AutowireMethodOf;

readonly class TvTimeService
{

    private array $specialEpisodes;

    public function __construct(
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure              $addFlash,
        private DateService          $dateService,
        private UserMovieRepository  $userMovieRepository,
        private UserSeriesRepository $userSeriesRepository,
        private ImageConfiguration   $imageConfiguration,
        private ImageService         $imageService,
        private PeopleCreditService  $peopleCreditService,
        private ProviderService      $providerService,
        private SettingsRepository   $settingsRepository,
        private TMDBService          $tmdbService
    )
    {
        $this->specialEpisodes = [
            'fr' => 'Épisode spécial #',
            'en' => 'Special episode #',
            'ko' => '특별편 #'
        ];
    }

    public function getTvTimeSettings(User $user): array
    {
        $settings = $this->getSettings($user);
        $settings['count']++;
        $this->setSettings($user, $settings);
        return $settings;
    }

    public function setTvTimeLayout(User $user, int $layout): void
    {
        $data = $this->getSettings($user);
        $data['list'] = $layout;
        $this->setSettings($user, $data);
    }

    public function setTvTimeWeek(User $user, int $week): void
    {
        $data = $this->getSettings($user);
        $data['week'] = $week;
        $this->setSettings($user, $data);
    }

    public function setTvTimeTab(User $user, int $tabIndex): void
    {
        $data = $this->getSettings($user);
        $data['tab'] = $tabIndex;
        $this->setSettings($user, $data);
    }

    public function getTvTimeSort(User $user, string $tab): int
    {
        $data = $this->getSettings($user);
        return $data[$tab . '-sort'] ?? 0;
    }

    public function setTvTimeSort(User $user, string $tab, int $sort): void
    {
        $data = $this->getSettings($user);
        $data[$tab . '-sort'] = $sort;
        $this->setSettings($user, $data);
    }

    public function setTvTimeKind(User $user, string $tab, int $kind): void
    {
        $data = $this->getSettings($user);
        $data[$tab . '-kind'] = $kind;
        $this->setSettings($user, $data);
    }

    private function getSettings(User $user): array
    {
        $defaults = [
            'tab' => 0,             // Tab "Séries", "Films" et "À venir"
            'count' => 0,           // Nombre d'appels à l'API
            'list' => 0,            // Affichage en mode liste ou grille
            'series-kind' => 0,     // Affichage des séries disponibles / terminées / épisodes spéciaux
            'movies-kind' => 0,     // Affichage des films à voir / vus
            'coming-kind' => 0,
            'sort' => 0,            // Affichage par jours restants / derniers vus / date de diffusion
            'week' => 52,           // Nombre de semaines avant de considérer un épisode spécial comme ancien
        ];
        $s = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'tv time']);
        if ($s === null) {
            $s = new Settings($user, 'tv time', $defaults);
            $this->settingsRepository->save($s, true);
            return $defaults;
        }
        $data = $s->getData();
        return $data + $defaults;
    }

    private function setSettings(User $user, array $data): void
    {
        $s = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'tv time']);
        if ($s === null) {
            $s = new Settings($user, 'tv time', $data);
        } else {
            $s->setData($data);
        }
        $this->settingsRepository->save($s, true);
    }

    /**
     * @throws Exception
     */
    public function getTvTimeData(?User $user, string $locale, bool $checkPosters = false): array
    {
        $t0 = microtime(true);
        $userId = $user->getId();
        $userAdmin = array_find($user->getRoles(), fn($role) => $role === 'ROLE_ADMIN');
        $settings = $this->getTvTimeSettings($user);
        $providerUrl = $this->imageConfiguration->getUrl('logo_sizes', 3);
        $posterPath = $this->imageConfiguration->getUrl('poster_sizes', 5);
        $timeMessages = [];

        // Reload page at midnight plus 1 to 60 secondes
        $now = $this->dateService->getNow($user->getTimezone() ?? 'Europe/Paris');
        $reloadAt = $this->dateService->newDate('tomorrow 00:00:00', $user->getTimezone() ?? 'Europe/Paris');
        $remainingSecondes = rand(1, 60) + $reloadAt->getTimestamp() - $now->getTimestamp();

        if ($settings['tab'] === 0) { // series
            $sort = $settings['series-sort'] ?? 0;
            $kind = $settings['series-kind'] ?? 0;
            $reloadAt = null;
            $content = [];
            $ids = [];
            $tmdbIds = [];
            $users = [];
            if ($userAdmin && $checkPosters) {
                $t1 = microtime(true);
                $timeMessages[] = '1- from start ' . round($t1 - $t0, 4) . 'sec';
            }

            $upToDateSeries = $this->userSeriesRepository->findUpToDateSeries($userId, $sort, $locale);
            if ($userAdmin && $checkPosters) {
                $t2 = microtime(true);
                $timeMessages[] = '2- findUpToDateSeries ' . round($t2 - $t1, 4) . 'sec / from start ' . round($t2 - $t0, 4) . 'sec';
            }
            if ($checkPosters) $this->imageService->savePosters($upToDateSeries, $posterPath);
            if ($userAdmin && $checkPosters) {
                $t3 = microtime(true);
                $timeMessages[] = '3- savePosters ' . round($t3 - $t2, 4) . 'sec / from start ' . round($t3 - $t0, 4) . 'sec';
            }

            if ($kind === 0) {
                $content['available']['items'] = $this->userSeriesRepository->findAvailableSeries($userId, $locale);
                if ($userAdmin && $checkPosters) {
                    $t4 = microtime(true);
                    $timeMessages[] = '4- findAvailableSeries ' . round($t4 - $t3, 4) . 'sec / from start ' . round($t4 - $t0, 4) . 'sec';
                }
                $content['available']['count'] = count($content['available']['items']);
                $content['upToDate']['items'] = $upToDateSeries;
                $content['upToDate']['count'] = count($upToDateSeries);
                $content['ended']['items'] = array_map(function ($ep) use ($providerUrl) {
                    $ep['providerLogoPath'] = $this->providerService->getProviderLogoFullPath($ep['providerLogoPath'], $providerUrl);
                    return $ep;
                }, $this->userSeriesRepository->findUpToDateEndedSeries($userId, $sort, $locale));
                if ($userAdmin && $checkPosters) {
                    $t5 = microtime(true);
                    $timeMessages[] = '5- findUpToDateEndedSeries ' . round($t5 - $t4, 4) . 'sec / from start ' . round($t5 - $t0, 4) . 'sec';
                }
                $content['ended']['count'] = count($content['ended']['items']);
                $content['upToDateInAWhile']['items'] = $this->userSeriesRepository->findUpToDateSeriesInAWhile($userId, $sort, $locale);
                if ($userAdmin && $checkPosters) {
                    $t6 = microtime(true);
                    $timeMessages[] = '6- findUpToDateSeriesInAWhile ' . round($t6 - $t5, 4) . 'sec / from start ' . round($t6 - $t0, 4) . 'sec';
                }
                $content['upToDateInAWhile']['count'] = $this->userSeriesRepository->countUpToDateSeriesInAWhile($userId);
                if ($userAdmin && $checkPosters) {
                    $t7 = microtime(true);
                    $timeMessages[] = '7- countUpToDateSeriesInAWhile ' . round($t7 - $t6, 4) . 'sec / from start ' . round($t7 - $t0, 4) . 'sec';
                }
                $ids = array_unique(
                    array_merge(
                        array_column($content['available']['items'], 'id'),
                        array_column($content['upToDate']['items'], 'id'),
                        array_column($content['upToDateInAWhile']['items'], 'id')
                    )
                );
                if ($userAdmin && $checkPosters) {
                    $t8 = microtime(true);
                    $timeMessages[] = '8- ids array_unique ' . round($t8 - $t7, 4) . 'sec / from start ' . round($t8 - $t0, 4) . 'sec';
                }
                if ($userAdmin) {
                    $availableIds = array_column($content['available']['items'], 'id');
                    foreach ($this->userSeriesRepository->findUsersInAvailableSeries($userId, $availableIds) as $u) {
                        $users[$u['seriesId']][] = $u;
                    }
                }
                if ($userAdmin && $checkPosters) {
                    $t9 = microtime(true);
                    $timeMessages[] = '9- findUsersInAvailableSeries ' . round($t9 - $t8, 4) . 'sec / from star t' . round($t9 - $t0, 4) . 'sec';
                }

                $todaySeries = array_filter($content['upToDate']['items'], fn($s) => $s['remainingDays'] == 0);
                if (!empty($todaySeries)) {
                    $airAtArr = array_unique(array_column($todaySeries, 'nextEpisodeAirAtDate'));
                    sort($airAtArr);
                    $reloadAt = array_first($airAtArr);
                    if ($reloadAt) {
                        $reloadAt = $this->dateService->newDate($reloadAt, $user->getTimezone() ?? 'Europe/Paris');
                        $remainingSecondes = rand(1, 60) + $reloadAt->getTimestamp() - $now->getTimestamp();
                    }
                }
                if ($userAdmin && $checkPosters) {
                    $t10 = microtime(true);
                    $timeMessages[] = '10- reloadAt ' . round($t10 - $t9, 4) . 'sec / from start ' . round($t10 - $t0, 4) . 'sec';
                }

                $tmdbIds = array_unique(
                    array_merge(
                        array_column($content['available']['items'], 'tmdb_id'),
                        array_column($upToDateSeries, 'tmdb_id'),
                        array_column($content['ended']['items'], 'tmdbId'),
                        array_column($content['upToDateInAWhile']['items'], 'tmdb_id')
                    )
                );
                if ($userAdmin && $checkPosters) {
                    $t11 = microtime(true);
                    $timeMessages[] = '11- tmdbIds ' . round($t11 - $t10, 4) . 'sec / from start ' . round($t11 - $t0, 4) . 'sec';
                    foreach ($timeMessages as $m) ($this->addFlash)('timeMessages', $m);
                }
            }

            if ($kind == 1) {
                $content['ended']['items'] = $this->userSeriesRepository->seriesEnded($user->getId(), $locale);
                $content['ended']['count'] = $this->userSeriesRepository->countSeriesEnded($user->getId());
                $ids = array_column($content['ended']['items'], 'id');
            }

            if ($kind === 2) {
                $content['specialEpisodes']['items'] = $this->userSeriesRepository->findSpecialEpisodes($userId, $settings['week'], $this->specialEpisodes[$locale], $locale);
                $content['specialEpisodes']['count'] = count($content['specialEpisodes']['items']);
                $ids = array_column($content['specialEpisodes']['items'], 'id');
            }

            $watchLinks = array_map(function ($wp) use ($providerUrl) {
                $wp['providerLogoPath'] = $this->providerService->getProviderLogoFullPath($wp['providerLogoPath'], $providerUrl);
                return $wp;
            }, $this->userSeriesRepository->availableSeriesWatchLinks($ids));

            $seriesUpToDateIds = array_unique(array_column($upToDateSeries, 'userEpisodeId'));
            $lastEpisodeWithNoVoteArr = array_map(function ($wp) use ($providerUrl) {
                $wp['provider_logo_path'] = $this->providerService->getProviderLogoFullPath($wp['provider_logo_path'], $providerUrl);
                return $wp;
            }, $this->userSeriesRepository->findUpToDateSeriesWithNoVote($userId, $seriesUpToDateIds, $locale));

            $series = [
                'content' => $content,
                'watchLinks' => $watchLinks,
                'tmdbIds' => $tmdbIds,
                'users' => $users,
            ];
            $noVoteArr = $lastEpisodeWithNoVoteArr;
        } else {
            $noVoteArr = []; // Les épisodes non notés ne s'affichent que dans l'onglet « Séries ».
            $series = [
                'content' => [],
                'watchLinks' => [],
                'tmdbIds' => [],
                'users' => [],
            ];
        }

        if ($settings['tab'] === 1) {// movies
            $sort = $settings['movies-sort'] == 0 ? 'm.release_date' : 'um.created_at';
            if ($settings['movies-kind'] == 0) {
                $movies = $this->userMovieRepository->moviesToSee($user, $sort, $locale);
                $movieCount = $this->userMovieRepository->moviesToSeeCount($user);
            } else {
                $movies = $this->userMovieRepository->moviesSeen($user, $sort, $locale);
                $movieCount = $this->userMovieRepository->moviesSeenCount($user);
            }
            $movies = [
                'results' => $movies,
                'count' => $movieCount,
            ];
        }
        if ($settings['tab'] === 2) {// coming
            if ($settings['coming-kind'] == 0) {
                $media = $this->upComingSeriesAndMovies($userId, $locale);
                $actors = [];
            } else {
                $media = [];
                $actors = $this->peopleCreditService->comingActorsWindow($userId, $locale);
            }
            $coming = [
                'media' => $media,
                'actors' => $actors,
            ];
        }
        return [
            'series' => $series,
            'movies' => $movies ?? ['results' => [], 'count' => 0],
            'coming' => $coming ?? ['media' => [], 'actors' => []],
            'noVoteArr' => $noVoteArr,
            'loadCount' => $settings['count'],
            'tab' => $settings['tab'],
            'list' => $settings['list'],
            'series-sort' => $settings['series-sort'],
            'movies-sort' => $settings['movies-sort'],
            'series-kind' => $settings['series-kind'],
            'movies-kind' => $settings['movies-kind'],
            'coming-kind' => $settings['coming-kind'],
            'week' => $settings['week'],
            'remainingSecondes' => $remainingSecondes,
        ];
    }

    /**
     * @throws Exception
     */
    public function seriesNotSeenInAWhile(User $user, string $locale, int $offset = 0): array
    {
        $userId = $user->getId();
        $sort = $this->getTvTimeSort($user, 'series');
        $series = $this->userSeriesRepository->findUpToDateSeriesInAWhile($userId, $sort, $locale, $offset);
        $seriesCount = $this->userSeriesRepository->countUpToDateSeriesInAWhile($userId);
        $watchLinks = $this->getWatchLinks(array_column($series, 'id'));
        return [
            'items' => $series,
            'count' => $seriesCount,
            'wp' => $watchLinks
        ];
    }

    /**
     * @throws Exception
     */
    public function seriesEnded(User $user, string $locale, int $offset = 0): array
    {
        $series = $this->userSeriesRepository->seriesEnded($user->getId(), $locale, $offset);
        $seriesCount = $this->userSeriesRepository->countSeriesEnded($user->getId());
        $watchLinks = $this->getWatchLinks(array_column($series, 'id'));
        return [
            'items' => $series,
            'count' => $seriesCount,
            'wp' => $watchLinks
        ];
    }

    public function getWatchLinks(array $ids): array
    {
        $providerUrl = $this->imageConfiguration->getUrl('logo_sizes', 3);
        return $ids
                |> array_unique(...)
                |> $this->userSeriesRepository->availableSeriesWatchLinks(...)
                |> (fn($x) => array_map(function ($wp) use ($providerUrl) {
                    $wp['providerLogoPath'] = $this->providerService->getProviderLogoFullPath($wp['providerLogoPath'], $providerUrl);
                    return $wp;
                }, $x));
    }

    public function getTvTimeEpisodeShowCast(int $tmdbId, int $seasonNumber, int $episodeNumber): array
    {
        $credits = json_decode($this->tmdbService->getTvEpisodeCredits($tmdbId, $seasonNumber, $episodeNumber, 'en-US'), true);
        return array_merge($credits['cast'], $credits['guest_stars']);
    }

    /**
     * @throws Exception
     */
    private function upComingSeriesAndMovies(int $userId, $locale): array
    {
        $upComingArr = array_merge(
            $this->userSeriesRepository->tvTimeUpComingSeries($userId, $locale),
            $this->userMovieRepository->tvTimeUpComingMovies($userId, $locale));
        usort($upComingArr, fn($a, $b) => $a['date'] <=> $b['date']);

        $upComingArrByDate = [];
        foreach ($upComingArr as $item) {
            $upComingArrByDate[$item['date']][] = $item;
        }

        return $upComingArrByDate;
    }
}