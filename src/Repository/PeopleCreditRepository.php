<?php

namespace App\Repository;

use App\Entity\People;
use App\Entity\PeopleCredit;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception;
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
     * @throws Exception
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
     *
     * SQL portable MySQL / MariaDB (la prod est en MariaDB) : pas de ANY_VALUE, JSON_ARRAYAGG ni JSON_OVERLAPS.
     * 1re requête : la page de groupes (date, média) ; 2e requête : les personnes de ces groupes.
     * @throws Exception
     */
    public function comingActorsPage(int $userId, string $locale, array $cursor, string $direction, int $limit): array
    {
        $after = $direction === 'after';
        $order = $after ? 'ASC' : 'DESC';
        $conn = $this->getEntityManager()->getConnection();

        $groups = $conn->fetchAllAssociative(
            "SELECT c.d, c.media_type, c.media_tmdb_id,
                    MAX(c.title) AS title, MAX(c.original_title) AS original_title, MAX(c.poster_path) AS poster_path,
                    MAX(c.is_next) AS is_next, MAX(c.next_season_number) AS season_number, MAX(c.next_episode_number) AS episode_number
             FROM (" . self::COMING_ACTORS_CREDITS . ") c
             WHERE (c.d, c.media_type, c.media_tmdb_id) " . ($after ? '>' : '<') . " (:d, :type, :id)
             GROUP BY c.d, c.media_type, c.media_tmdb_id
             ORDER BY c.d $order, c.media_type $order, c.media_tmdb_id $order
             LIMIT " . max(1, $limit),
            ['userId' => $userId, 'd' => $cursor[0], 'type' => $cursor[1], 'id' => $cursor[2]]
        );
        if (!$groups) return [];
        if (!$after) $groups = array_reverse($groups);

        /* Personnes des groupes de la page : intervalle de dates + ids des médias, puis tri exact en PHP */
        $credits = $conn->fetchAllAssociative(
            "SELECT c.d, c.media_type, c.media_tmdb_id, c.people_tmdb_id, c.people_name, c.profile_path,
                    COALESCE(c.character_name, c.job) AS role, c.credit_type
             FROM (" . self::COMING_ACTORS_CREDITS . ") c
             WHERE c.d BETWEEN :first AND :last AND c.media_tmdb_id IN (:ids)
             ORDER BY c.people_name",
            ['userId' => $userId, 'first' => $groups[0]['d'], 'last' => end($groups)['d'], 'ids' => array_values(array_unique(array_column($groups, 'media_tmdb_id')))],
            ['ids' => ArrayParameterType::INTEGER]
        );
        $peopleByGroup = [];
        foreach ($credits as $credit) {
            $key = $credit['d'] . '|' . $credit['media_type'] . '|' . $credit['media_tmdb_id'];
            /* Une même personne peut figurer en cast et en crew : on garde une ligne, le rôle d'acteur en priorité. */
            $existing = $peopleByGroup[$key][$credit['people_tmdb_id']] ?? null;
            if (!$existing || ($existing['type'] !== 'cast' && $credit['credit_type'] === 'cast')) {
                $peopleByGroup[$key][$credit['people_tmdb_id']] = [
                    'id' => (int)$credit['people_tmdb_id'],
                    'name' => $credit['people_name'],
                    'profile' => $credit['profile_path'],
                    'role' => $credit['role'],
                    'type' => $credit['credit_type'],
                ];
            }
        }

        $titles = $this->localizedTitles(
            $locale,
            array_column(array_filter($groups, fn($r) => $r['media_type'] === 'tv'), 'media_tmdb_id'),
            array_column(array_filter($groups, fn($r) => $r['media_type'] === 'movie'), 'media_tmdb_id'),
        );

        return array_map(function ($row) use ($titles, $peopleByGroup) {
            $row['cursor'] = $row['d'] . '|' . $row['media_type'] . '|' . $row['media_tmdb_id'];
            $row['title'] = $titles[$row['media_type'] . '-' . $row['media_tmdb_id']] ?? $row['title'];
            $row['people'] = array_values($peopleByGroup[$row['cursor']] ?? []);
            return $row;
        }, $groups);
    }

    /** Crédits datés et pertinents des personnes suivies par :userId (sous-requête commune aux deux requêtes ci-dessus) */
    private const string COMING_ACTORS_CREDITS = "
        SELECT COALESCE(pc.next_episode_date, pc.date) AS d,
               pc.media_type, pc.media_tmdb_id, pc.title, pc.original_title, pc.poster_path,
               pc.next_episode_date IS NOT NULL AS is_next, pc.next_season_number, pc.next_episode_number,
               pc.character_name, pc.job, pc.credit_type,
               p.tmdb_id AS people_tmdb_id, p.name AS people_name, p.profile_path
        FROM people_credit pc
        JOIN people p ON p.id = pc.people_id
        JOIN user_followed_people ufp ON ufp.people_id = pc.people_id AND ufp.user_id = :userId
        WHERE COALESCE(pc.next_episode_date, pc.date) IS NOT NULL
          AND (pc.character_name IS NULL OR LOWER(pc.character_name) NOT REGEXP '^(self|himself|herself|themselves)([^a-z]|$)')
          AND NOT (COALESCE(JSON_CONTAINS(pc.genre_ids, '10763'), 0)
                   OR COALESCE(JSON_CONTAINS(pc.genre_ids, '10764'), 0)
                   OR COALESCE(JSON_CONTAINS(pc.genre_ids, '10767'), 0))";

    /**
     * Personnes suivies avec leur nombre d'abonnés, de crédits en cache et la date de dernière synchro.
     * @throws Exception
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
                GROUP BY p.id, p.tmdb_id, p.name ' . $having . '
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
