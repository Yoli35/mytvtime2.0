<?php

namespace App\Repository;

use App\Entity\People;
use App\Entity\PeopleCredit;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PeopleCredit>
 */
class PeopleCreditRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PeopleCredit::class);
    }

    public function save(PeopleCredit $peopleCredit, bool $flush = false): void
    {
        $this->getEntityManager()->persist($peopleCredit);
        if ($flush) $this->getEntityManager()->flush();
    }

    /**
     * @return array<string, PeopleCredit> indexé par credit_id
     */
    public function findByPeopleIndexed(People $people): array
    {
        return $this->createQueryBuilder('pc', 'pc.creditId')
            ->where('pc.people = :people')
            ->setParameter('people', $people)
            ->getQuery()
            ->getResult();
    }

    /**
     * Noms localisés connus en base (series_localized_name / movie_localized_name).
     *
     * @return array<string, string> indexé par "tv-{tmdbId}" ou "movie-{tmdbId}"
     */
    public function localizedTitles(string $locale, array $tvTmdbIds, array $movieTmdbIds): array
    {
        $locale = substr($locale, 0, 2);
        $conn = $this->getEntityManager()->getConnection();
        $titles = [];
        if ($tvTmdbIds) {
            $rows = $conn->fetchAllAssociative(
                'SELECT s.tmdb_id, sln.name FROM series s JOIN series_localized_name sln ON sln.series_id = s.id AND sln.locale = :locale WHERE s.tmdb_id IN (:ids)',
                ['locale' => $locale, 'ids' => array_values(array_unique($tvTmdbIds))],
                ['ids' => ArrayParameterType::INTEGER]
            );
            foreach ($rows as $row) $titles['tv-' . $row['tmdb_id']] = $row['name'];
        }
        if ($movieTmdbIds) {
            $rows = $conn->fetchAllAssociative(
                'SELECT m.tmdb_id, mln.name FROM movie m JOIN movie_localized_name mln ON mln.movie_id = m.id AND mln.locale = :locale WHERE m.tmdb_id IN (:ids)',
                ['locale' => $locale, 'ids' => array_values(array_unique($movieTmdbIds))],
                ['ids' => ArrayParameterType::INTEGER]
            );
            foreach ($rows as $row) $titles['movie-' . $row['tmdb_id']] = $row['name'];
        }
        return $titles;
    }

    /**
     * Onglet « À venir › Acteurs » : crédits datés des personnes suivies par l'utilisateur, regroupés par média et date.
     * Date effective = prochain épisode (séries en cours) sinon date de sortie / première diffusion.
     * Pagination par curseur (date, media_type, media_tmdb_id), strictement après ("after") ou avant ("before").
     * Les apparitions « dans son propre rôle » (making-of, avant-premières, talk-shows) sont exclues.
     */
    public function comingActorsPage(int $userId, string $locale, array $cursor, string $direction, int $limit): array
    {
        $after = $direction === 'after';
        $sql = "SELECT c.d, c.media_type, c.media_tmdb_id,
                       ANY_VALUE(c.title) AS title, ANY_VALUE(c.original_title) AS original_title,
                       ANY_VALUE(c.poster_path) AS poster_path,
                       MAX(c.is_next) AS is_next, MAX(c.next_season_number) AS season_number, MAX(c.next_episode_number) AS episode_number,
                       JSON_ARRAYAGG(JSON_OBJECT('id', c.people_tmdb_id, 'name', c.people_name, 'profile', c.profile_path,
                                                 'role', COALESCE(c.character_name, c.job), 'type', c.credit_type)) AS people
                FROM (
                    SELECT COALESCE(pc.next_episode_date, pc.date) AS d,
                           pc.media_type, pc.media_tmdb_id, pc.title, pc.original_title, pc.poster_path,
                           pc.next_episode_date IS NOT NULL AS is_next, pc.next_season_number, pc.next_episode_number,
                           pc.character_name, pc.job, pc.credit_type,
                           p.tmdb_id AS people_tmdb_id, p.name AS people_name, p.profile_path
                    FROM people_credit pc
                    JOIN people p ON p.id = pc.people_id
                    JOIN user_followed_people ufp ON ufp.people_id = pc.people_id AND ufp.user_id = :userId
                    WHERE COALESCE(pc.next_episode_date, pc.date) IS NOT NULL
                      AND (pc.character_name IS NULL OR pc.character_name NOT REGEXP '^(self|himself|herself|themselves)\\\\b')
                      AND NOT JSON_OVERLAPS(COALESCE(pc.genre_ids, '[]'), '[10763, 10764, 10767]')
                ) c
                WHERE (c.d, c.media_type, c.media_tmdb_id) " . ($after ? '>' : '<') . " (:d, :type, :id)
                GROUP BY c.d, c.media_type, c.media_tmdb_id
                ORDER BY c.d " . ($after ? 'ASC' : 'DESC') . ", c.media_type " . ($after ? 'ASC' : 'DESC') . ", c.media_tmdb_id " . ($after ? 'ASC' : 'DESC') . "
                LIMIT " . max(1, $limit);

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative($sql, [
            'userId' => $userId,
            'd' => $cursor[0],
            'type' => $cursor[1],
            'id' => $cursor[2],
        ]);
        if (!$after) $rows = array_reverse($rows);

        $titles = $this->localizedTitles(
            $locale,
            array_column(array_filter($rows, fn($r) => $r['media_type'] === 'tv'), 'media_tmdb_id'),
            array_column(array_filter($rows, fn($r) => $r['media_type'] === 'movie'), 'media_tmdb_id'),
        );

        return array_map(function ($row) use ($titles) {
            $row['title'] = $titles[$row['media_type'] . '-' . $row['media_tmdb_id']] ?? $row['title'];
            /* Une même personne peut figurer en cast et en crew : on garde une ligne, le rôle d'acteur en priorité */
            $people = [];
            foreach (json_decode($row['people'], true) as $person) {
                $existing = $people[$person['id']] ?? null;
                if (!$existing || ($existing['type'] !== 'cast' && $person['type'] === 'cast')) {
                    $people[$person['id']] = $person;
                }
            }
            $row['people'] = array_values($people);
            $row['cursor'] = $row['d'] . '|' . $row['media_type'] . '|' . $row['media_tmdb_id'];
            return $row;
        }, $rows);
    }

    /**
     * Personnes suivies avec leur nombre d'abonnés, de crédits en cache et la date de dernière synchro.
     */
    public function adminFollowedPeopleList(?int $tmdbId = null, ?int $userId = null, bool $neverSyncedOnly = false): array
    {
        $where = [];
        $params = [];
        if ($tmdbId) {
            $where[] = 'p.tmdb_id = :tmdbId';
            $params['tmdbId'] = $tmdbId;
        }
        if ($userId) {
            $where[] = 'EXISTS (SELECT 1 FROM user_followed_people u WHERE u.people_id = p.id AND u.user_id = :userId)';
            $params['userId'] = $userId;
        }
        $having = $neverSyncedOnly ? 'HAVING credit_count = 0' : '';
        $sql = 'SELECT p.id, p.tmdb_id, p.name,
                       (SELECT COUNT(*) FROM user_followed_people u WHERE u.people_id = p.id) AS follower_count,
                       COUNT(pc.id) AS credit_count,
                       MAX(pc.fetched_at) AS fetched_at
                FROM people p
                LEFT JOIN people_credit pc ON pc.people_id = p.id
                WHERE EXISTS (SELECT 1 FROM user_followed_people f WHERE f.people_id = p.id)'
            . ($where ? ' AND ' . implode(' AND ', $where) : '') . '
                GROUP BY p.id ' . $having . '
                ORDER BY p.name';

        return $this->getEntityManager()->getConnection()->fetchAllAssociative($sql, $params);
    }

    /**
     * Supprime les crédits qui ne sont plus renvoyés par TMDB.
     */
    public function deleteMissing(People $people, array $keptCreditIds): int
    {
        $qb = $this->createQueryBuilder('pc')
            ->delete()
            ->where('pc.people = :people')
            ->setParameter('people', $people);
        if ($keptCreditIds) {
            $qb->andWhere('pc.creditId NOT IN (:ids)')->setParameter('ids', $keptCreditIds);
        }
        return $qb->getQuery()->execute();
    }
}
