<?php

namespace App\Service;

use App\Entity\People;
use App\Entity\PeopleCredit;
use App\Repository\PeopleCreditRepository;
use DateMalformedStringException;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;

/**
 * Synchronisation de la filmographie (combined_credits TMDB) d'une personne suivie dans PeopleCredit.
 * Utilisé par la commande app:people:credits et par l'outil d'administration.
 */
class PeopleCreditService
{
    private const string LOCALE = 'fr-FR';
    /** Séries terminées : plus de prochain épisode à chercher */
    private const array ENDED_STATUS = ['Ended', 'Canceled'];
    /** Talk-shows / infos / télé-réalité : un passage ne dit rien du prochain épisode */
    private const array SKIP_NEXT_EPISODE_GENRES = [10763, 10764, 10767];
    /** Au-delà, une série est considérée comme une ancienne participation */
    private const string NEXT_EPISODE_MAX_AGE = '-2 years';

    /** Onglet « À venir › Acteurs » : profondeur du passé affiché d'emblée, taille des pages */
    private const string COMING_PAST_WINDOW = '-3 weeks';
    private const int COMING_MIN_ITEMS = 20;
    public const int COMING_PAGE_SIZE = 20;

    /** Détails des séries déjà récupérés (partagés entre personnes pendant un même run) */
    private array $tvCache = [];
    private int $tmdbCalls = 0;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PeopleCreditRepository $peopleCreditRepository,
        private readonly TMDBService            $tmdbService,
    )
    {
    }

    /**
     * @return array{status: string, message?: string, credits: int, new: int, deleted: int, upcoming: array, tmdbCalls: int}
     * @throws DateMalformedStringException|ORMException
     * @throws Exception
     */
    public function syncPerson(People $person, bool $dryRun = false, string $locale = 'fr'): array
    {
        $this->tmdbCalls = 0;
        $today = new DateTimeImmutable('today');

        $data = json_decode($this->tmdbService->getPerson($person->getTmdbId(), self::LOCALE, 'combined_credits'), true);
        $this->tmdbCalls++;
        if (!is_array($data) || !isset($data['combined_credits'])) {
            return ['status' => 'error', 'message' => 'TMDB error', 'credits' => 0, 'new' => 0, 'deleted' => 0, 'upcoming' => [], 'tmdbCalls' => $this->tmdbCalls];
        }

        $existing = $this->peopleCreditRepository->findByPeopleIndexed($person);
        $seen = [];
        $new = 0;
        $upcoming = [];
        $minNextEpisodeDate = $today->modify(self::NEXT_EPISODE_MAX_AGE);

        foreach ([PeopleCredit::TYPE_CAST, PeopleCredit::TYPE_CREW] as $creditType) {
            foreach ($data['combined_credits'][$creditType] ?? [] as $credit) {
                $creditId = $credit['credit_id'] ?? null;
                $mediaType = $credit['media_type'] ?? null;
                if (!$creditId || !in_array($mediaType, ['movie', 'tv']) || isset($seen[$creditId])) continue;
                $seen[$creditId] = true;

                $peopleCredit = $existing[$creditId] ?? null;
                if (!$peopleCredit) {
                    $peopleCredit = new PeopleCredit($person, $creditId);
                    $new++;
                }
                $this->hydrate($peopleCredit, $credit, $creditType, $mediaType);

                if ($mediaType === 'tv' && $this->needsNextEpisode($peopleCredit, $minNextEpisodeDate)) {
                    $this->updateNextEpisode($peopleCredit);
                }

                $date = $peopleCredit->getNextEpisodeDate() ?? $peopleCredit->getDate();
                if ($date && $date >= $today) {
                    $upcoming[] = $this->summary($peopleCredit, $date);
                }

                if (!$dryRun) $this->em->persist($peopleCredit);
            }
        }

        if ($dryRun) {
            $deleted = count(array_diff_key($existing, $seen));
            /* Rien ne doit être écrit : on oublie les nouvelles entités et les modifications */
            foreach ($existing as $peopleCredit) $this->em->refresh($peopleCredit);
        } else {
            $this->em->flush();
            $deleted = $this->peopleCreditRepository->deleteMissing($person, array_keys($seen));
        }

        usort($upcoming, fn($a, $b) => $a['date'] <=> $b['date']);
        $upcoming = $this->localize($upcoming, $locale);

        return [
            'status' => 'ok',
            'credits' => count($seen),
            'new' => $new,
            'deleted' => $deleted,
            'upcoming' => $upcoming,
            'tmdbCalls' => $this->tmdbCalls,
        ];
    }

    /**
     * Fenêtre initiale de l'onglet « À venir › Acteurs » : 3 semaines de passé + le futur,
     * complétée par le passé plus ancien quand le futur est trop maigre.
     *
     * @return array{past: array, future: array, before: string, after: string}
     * @throws DateMalformedStringException
     */
    public function comingActorsWindow(int $userId, string $locale): array
    {
        $today = new DateTimeImmutable('today');
        $future = $this->peopleCreditRepository->comingActorsPage($userId, $locale, self::todayCursor('after'), 'after', 2 * self::COMING_PAGE_SIZE);
        $past = $this->peopleCreditRepository->comingActorsPage($userId, $locale, self::todayCursor('before'), 'before', 2 * self::COMING_PAGE_SIZE);

        $windowStart = $today->modify(self::COMING_PAST_WINDOW)->format('Y-m-d');
        $recent = array_values(array_filter($past, fn($item) => $item['d'] >= $windowStart));
        $missing = self::COMING_MIN_ITEMS - count($future);
        if (count($recent) < $missing) {
            $recent = array_slice($past, -$missing);
        }

        return [
            'past' => $recent,
            'future' => $future,
            'before' => $recent ? $recent[0]['cursor'] : implode('|', self::todayCursor('before')),
            'after' => $future ? end($future)['cursor'] : implode('|', self::todayCursor('after')),
        ];
    }

    /**
     * Curseur "aujourd'hui" : avant = strictement avant aujourd'hui, après = à partir d'aujourd'hui.
     */
    public static function todayCursor(string $direction): array
    {
        return $direction === 'after'
            ? [new DateTimeImmutable('yesterday')->format('Y-m-d'), '~', PHP_INT_MAX]
            : [new DateTimeImmutable('today')->format('Y-m-d'), '', 0];
    }

    /**
     * "2026-12-21|tv|123" → ['2026-12-21', 'tv', 123], null si invalide.
     */
    public static function parseCursor(string $cursor): ?array
    {
        if (!preg_match('/^(\d{4}-\d{2}-\d{2})\|(movie|tv|~|)\|(\d+)$/', $cursor, $m)) return null;
        return [$m[1], $m[2], (int)$m[3]];
    }

    public function comingActorsPage(int $userId, string $locale, array $cursor, string $direction): array
    {
        return $this->peopleCreditRepository->comingActorsPage($userId, $locale, $cursor, $direction, self::COMING_PAGE_SIZE);
    }

    private function hydrate(PeopleCredit $peopleCredit, array $credit, string $creditType, string $mediaType): void
    {
        $isTv = $mediaType === 'tv';
        $title = $isTv ? ($credit['name'] ?? null) : ($credit['title'] ?? null);
        $originalTitle = $isTv ? ($credit['original_name'] ?? null) : ($credit['original_title'] ?? null);
        $character = $credit['character'] ?? null;

        $peopleCredit
            ->setCreditType($creditType)
            ->setMediaType($mediaType)
            ->setMediaTmdbId($credit['id'])
            ->setTitle(mb_substr($title ?: $originalTitle ?: '?', 0, 255))
            ->setOriginalTitle($originalTitle ?: null)
            ->setCharacterName($character ? mb_substr($character, 0, 255) : null)
            ->setJob($credit['job'] ?? null)
            ->setDepartment($credit['department'] ?? null)
            ->setEpisodeCount($credit['episode_count'] ?? null)
            ->setGenreIds($credit['genre_ids'] ?? null)
            ->setPosterPath($credit['poster_path'] ?? null)
            ->setDate($this->toDate($isTv ? ($credit['first_air_date'] ?? null) : ($credit['release_date'] ?? null)))
            ->setFetchedAt(new DateTimeImmutable());
    }

    /**
     * Une série mérite un appel /tv/{id} si elle peut avoir un prochain épisode pertinent pour cette personne.
     */
    private function needsNextEpisode(PeopleCredit $credit, DateTimeImmutable $minDate): bool
    {
        if (in_array($credit->getMediaStatus(), self::ENDED_STATUS)) return false;
        if (array_intersect($credit->getGenreIds() ?? [], self::SKIP_NEXT_EPISODE_GENRES)) return false;
        $date = $credit->getDate();
        return $date === null || $date >= $minDate;
    }

    private function updateNextEpisode(PeopleCredit $credit): void
    {
        $tmdbId = $credit->getMediaTmdbId();
        if (!array_key_exists($tmdbId, $this->tvCache)) {
            $tv = json_decode($this->tmdbService->getTv($tmdbId, self::LOCALE), true);
            $this->tmdbCalls++;
            $this->tvCache[$tmdbId] = is_array($tv) && isset($tv['id']) ? $tv : null;
        }
        $tv = $this->tvCache[$tmdbId];
        if (!$tv) return;

        $next = $tv['next_episode_to_air'] ?? null;
        $credit
            ->setMediaStatus($tv['status'] ?? null)
            ->setNextEpisodeDate($this->toDate($next['air_date'] ?? null))
            ->setNextSeasonNumber($next['season_number'] ?? null)
            ->setNextEpisodeNumber($next['episode_number'] ?? null);
        if (!$credit->getDate()) {
            $credit->setDate($this->toDate($tv['first_air_date'] ?? null));
        }
        if (!$credit->getPosterPath()) {
            $credit->setPosterPath($tv['poster_path'] ?? null);
        }
    }

    private function summary(PeopleCredit $credit, DateTimeImmutable $date): array
    {
        $episode = $credit->getNextEpisodeDate()
            ? sprintf('S%02dE%02d', $credit->getNextSeasonNumber(), $credit->getNextEpisodeNumber())
            : null;
        return [
            'date' => $date->format('Y-m-d'),
            'mediaType' => $credit->getMediaType(),
            'mediaTmdbId' => $credit->getMediaTmdbId(),
            'title' => $credit->getTitle(),
            'role' => $credit->getCharacterName() ?? $credit->getJob(),
            'episode' => $episode,
        ];
    }

    /**
     * Remplace le titre TMDB par le nom localisé connu en base, s'il existe.
     * @throws Exception
     */
    private function localize(array $upcoming, string $locale): array
    {
        $ids = ['tv' => [], 'movie' => []];
        foreach ($upcoming as $credit) $ids[$credit['mediaType']][] = $credit['mediaTmdbId'];
        $titles = $this->peopleCreditRepository->localizedTitles($locale, $ids['tv'], $ids['movie']);
        return array_map(function ($credit) use ($titles) {
            $credit['title'] = $titles[$credit['mediaType'] . '-' . $credit['mediaTmdbId']] ?? $credit['title'];
            return $credit;
        }, $upcoming);
    }

    private function toDate(?string $date): ?DateTimeImmutable
    {
        if (!$date) return null;
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $d ?: null;
    }
}
