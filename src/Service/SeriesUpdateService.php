<?php

namespace App\Service;

use App\Entity\Season;
use App\Entity\SeasonTranslations;
use App\Entity\SeriesTranslations;
use App\Repository\SeasonRepository;
use App\Repository\SeasonTranslationsRepository;
use App\Repository\SeriesRepository;
use App\Repository\SeriesTranslationsRepository;
use DateMalformedStringException;
use DateTimeImmutable;
use Symfony\Component\String\Slugger\AsciiSlugger;

readonly class SeriesUpdateService
{
    public function __construct(
        private DateService                  $dateService,
        private ImageConfiguration           $imageConfiguration,
        private ImageService                 $imageService,
        private SeasonRepository             $seasonRepository,
        private SeasonTranslationsRepository $seasonTranslationsRepository,
        private SeriesTranslationsRepository $seriesTranslationsRepository,
        private SeriesRepository             $seriesRepository,
        private TMDBService                  $tmdbService,
    )
    {
    }

    /**
     * @throws DateMalformedStringException
     */
    public function update(array $item, array &$updates, bool $force): array
    {
        $now = $this->dateService->getNowImmutable('UTC');
        $endedSeriesStatus = ['Ended', 'Canceled'];
        $slugger = new AsciiSlugger();

        $posterUrl = $this->imageConfiguration->getUrl('poster_sizes', 5);
        $backdropUrl = $this->imageConfiguration->getUrl('backdrop_sizes', 3);

        $series = $this->seriesRepository->find($item['id']);
        if (!$series) {
            return [
                'check' => 'Not found',
                'id' => $item['id'],
                'name' => 'Unknown in database',
                'localizedName' => '',
                'updates' => [],
                'lastUpdate' => ucfirst($this->dateService->formatDateRelativeLong($now->format('Y-m-d H:i:s'), "Europe/Paris")),
            ];
        }
        $name = $series->getName() ?: 'Unknown Series';
        $lastUpdate = $series->getUpdatedAt();
        $checkStatus = 'Checking';
        $diff = $now->diff($lastUpdate);

        if ($diff->days < 1 && !$force) { // More than 1 day since last update
            $checkStatus = 'Passed';
        }
        if ($series->getStatus() && in_array($series->getStatus(), $endedSeriesStatus)) {
            $checkStatus = 'Ended';
        }

        if ($checkStatus !== 'Checking') {
            return [
                'check' => $checkStatus,
                'id' => $series->getId(),
                'name' => $name,
                'localizedName' => $series->getLocalizedName('fr')?->getName() ?? '',
                'updates' => [],
                'lastUpdate' => ucfirst($this->dateService->formatDateRelativeLong($lastUpdate->format('Y-m-d H:i:s'), "Europe/Paris")),
            ];
        }

        $tvUS = json_decode($this->tmdbService->getTv($item['tmdb_id'], 'en-US', ['translations']), true);
        $seriesTranslations = $tvUS['translations']['translations'] ?? [];

        if (!$tvUS) {
            $checkStatus = 'Not Found';
            $name .= ' - Series not found on TMDB (' . $item['tmdb_id'] . ')';

            return [
                'check' => $checkStatus,
                'id' => $item['id'],
                'name' => $name,
                'localizedName' => '',
                'updates' => [],
                'lastUpdate' => ucfirst($this->dateService->formatDateRelativeLong($lastUpdate->format('Y-m-d H:i:s'), "Europe/Paris")),
            ];
        }

        $firstAirDate = $tvUS['first_air_date'] ?? null;
        $dbFirstAirDate = $series->getFirstAirDate()?->format("Y-m-d");
        if ($firstAirDate && $dbFirstAirDate !== $firstAirDate) {
            $updates[] = ['field' => 'first_air_date', 'label' => 'First air date', 'valueBefore' => $series->getFirstAirDate() ? $series->getFirstAirDate()->format('Y-m-d') : 'No date', 'valueAfter' => $firstAirDate];
            $series->setFirstAirDate($this->dateService->newDateImmutable($firstAirDate, 'Europe/Paris', true));
        }

        $name = $tvFR['name'] ?? $tvUS['name'] ?? null;
        if ($name && $series->getName() !== $name) {
            $updates[] = ['field' => 'name', 'label' => 'Name', 'valueBefore' => $series->getName(), 'valueAfter' => $name];
            $series->setName($name);
            $series->setSlug($slugger->slug($name)->lower()->toString());
        }

        $overview = $tvFR['overview'] ?? $tvUS['overview'] ?? null;
        if ($overview && !$series->getOverview()) {
            $updates[] = ['field' => 'overview', 'label' => 'Overview', 'valueBefore' => $series->getOverview(), 'valueAfter' => $overview];
            $series->setOverview($overview);
        }

        $backdropPath = $tvFR['backdrop_path'] ?? $tvUS['backdrop_path'] ?? null;
        if ($backdropPath && $series->getBackdropPath() !== $backdropPath) {
            $this->imageService->saveImage("backdrops", $backdropPath, $backdropUrl);
            $updates[] = ['field' => 'backdrop_path', 'label' => 'Backdrop', 'valueBefore' => $series->getBackdropPath(), 'valueAfter' => $backdropPath];
            $series->setBackdropPath($backdropPath);
        }

        $posterPath = $tvFR['poster_path'] ?? $tvUS['poster_path'] ?? null;
        if ($posterPath && $series->getPosterPath() !== $posterPath) {
            $this->imageService->saveImage("posters", $posterPath, $posterUrl);
            $updates[] = ['field' => 'poster_path', 'label' => 'Poster', 'valueBefore' => $series->getPosterPath(), 'valueAfter' => $posterPath];
            $series->setPosterPath($posterPath);
        }

        $status = $tvFR['status'] ?? $tvUS['status'] ?? null;
        if ($status && $series->getStatus() !== $status) {
            $updates[] = ['field' => 'status', 'label' => 'Status', 'valueBefore' => $series->getStatus(), 'valueAfter' => $status];
            $series->setStatus($status);
        }

        $seasonNUmber = $tvFR['number_of_seasons'] ?? $tvUS['number_of_seasons'] ?? null;
        if ($seasonNUmber && $series->getNumberOfSeason() !== $seasonNUmber) {
            $updates[] = ['field' => 'number_of_seasons', 'label' => 'Number of seasons', 'valueBefore' => $series->getNumberOfSeason(), 'valueAfter' => $seasonNUmber];
            $series->setNumberOfSeason($seasonNUmber);
        }

        $episodeNumber = $tvFR['number_of_episodes'] ?? $tvUS['number_of_episodes'] ?? null;
        if ($episodeNumber && $series->getNumberOfEpisode() !== $episodeNumber) {
            $updates[] = ['field' => 'number_of_episodes', 'label' => 'Number of episodes', 'valueBefore' => $series->getNumberOfEpisode(), 'valueAfter' => $episodeNumber];
            $series->setNumberOfEpisode($episodeNumber);
        }

        $series->setIso_639_1('en');
        $series->setUpdatedAt($now);
        $this->seriesRepository->save($series, true);

        foreach (['de', 'es', 'fr', 'ko'] as $iso_639_1) {
            $dbSeriesTranslations = $this->seriesTranslationsRepository->findOneBy(['tmdbId' => $series->getTmdbId(), 'iso_639_1' => $iso_639_1]);
            $translation = array_find($seriesTranslations, fn($trans) => $trans['iso_639_1'] == $iso_639_1);
            if (!$dbSeriesTranslations) {
                $dbSeriesTranslations = new SeriesTranslations($series->getTmdbId(), $iso_639_1);
                $updates[] = [
                    'field' => 'series translations',
                    'label' => 'New series translations ("'.$iso_639_1.'")',
                    'valueBefore' => 0,
                    'valueAfter' => 0
                ];
            }
            if ($translation) {
                $dbSeriesTranslations->setName($translation['data']['name'] ?? '');
                $dbSeriesTranslations->setOverview($translation['data']['overview'] ?? '');
                $dbSeriesTranslations->setUpdatedAt($now);
            }
            $this->seriesTranslationsRepository->save($dbSeriesTranslations, true);
        }

        foreach ($tvUS['seasons'] as $season) {
            $dbSeason = $this->seasonRepository->findOneBy(['tmdbId' => $season['id'], 'iso_639_1' => 'en']);

            if ($dbSeason && $now->diff($dbSeason->getUpdatedAt())->days < 1 && !$force)
                continue;

            $seasonUS = json_decode($this->tmdbService->getTvSeason($item['tmdb_id'], $season['season_number'], 'en-US', ['translations']), true);

            if (!$dbSeason) {
                $dbSeason = new Season($series, $season['id'], 'US', 'en', $now);
                $updates[] = [
                    'field' => 'season',
                    'label' => 'New season #' . $season['season_number'] . '("en")',
                    'valueBefore' => 0,
                    'valueAfter' => 0
                ];
            } else {
                $dbSeason->setIso_639_1('en');
                $dbSeason->setIso_3166_1('US');
                $dbSeason->setLocale('en'); // Will be removed
            }
            $dbSeason->setAirDate($season['air_date'] ? new DateTimeImmutable($seasonUS['air_date']) : null);
            $dbSeason->setLocale('en'); // Will be removed
            $dbSeason->setName($seasonUS['name'] ?? null);
            $dbSeason->setOverview($seasonUS['overview'] ?? null);
            $dbSeason->setPosterPath($seasonUS['poster_path'] ?? null);
            $dbSeason->setSeasonNumber($seasonUS['season_number']);
            $dbSeason->setUpdatedAt($now);
            $this->seasonRepository->save($dbSeason, true);

            $seasonTranslation = $seasonUS['translations']['translations'] ?? [];
            foreach (['de' => 'DE', 'es' => 'ES', 'fr' => 'FR', 'ko' => 'KO'] as $iso_639_1 => $iso_3166_1) {
                $dbSeasonTranslations = $this->seasonTranslationsRepository->findOneBy(['tmdbId' => $seasonUS['id'], 'iso_639_1' => $iso_639_1]);
                $translation = array_find($seasonTranslation, fn($trans) => $trans['iso_639_1'] == $iso_639_1);

                if (!$dbSeasonTranslations) {
                    $dbSeasonTranslations = new SeasonTranslations($iso_639_1, $seasonUS['id'], $translation['data']['name']??'', $translation['data']['overview']??'', $seasonUS['poster_path']);
                    $updates[] = [
                        'field' => 'season translations',
                        'label' => 'New translation for season #' . $season['season_number'] . '("' . $iso_639_1 . '")',
                        'valueBefore' => 0,
                        'valueAfter' => 0
                    ];
                } else {
                    $dbSeasonTranslations->setName($translation['data']['name'] ?? null);
                    $dbSeasonTranslations->setOverview($translation['data']['overview'] ?? null);
                    $dbSeasonTranslations->setPosterPath($seasonUS['poster_path']);
                    $dbSeasonTranslations->setUpdatedAt($now);
                }
                $this->seasonTranslationsRepository->save($dbSeasonTranslations, true);
            }
        }

        $lastUpdate = $now;

        if (count($updates)) {
            $checkStatus = 'Updated';
            $a = $diff->format('%a');
            if ($a == 0) {
                $diffString = $diff->format("%H:%I:%S") . ' ago';
            } elseif ($a == 1) {
                $diffString = '1 day ago';
            } else {
                $diffString = $a . ' days ago';
            }
            $since = [
                'field' => 'since',
                'label' => 'Previous update',
                'previous' => $lastUpdate->format('Y-m-d H:i:s'),
                'since' => $diffString
            ];
            // Add the 'since' update to the beginning of the updates array
            array_unshift($updates, $since);
        } else {
            $checkStatus = 'No changes';
        }

        return [
            'check' => $checkStatus,
            'id' => $series->getId(),
            'name' => $name,
            'localizedName' => $series->getLocalizedName('fr')?->getName() ?? '',
            'updates' => $updates,
            'lastUpdate' => ucfirst($this->dateService->formatDateRelativeLong($lastUpdate->format('Y-m-d H:i:s'), "Europe/Paris")),
        ];
    }
}
