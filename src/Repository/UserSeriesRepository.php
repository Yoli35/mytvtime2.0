<?php /** @noinspection PhpMultipleClassDeclarationsInspection */

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserSeries;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserSeries>
 *
 * @method UserSeries|null find($id, $lockMode = null, $lockVersion = null)
 * @method UserSeries|null findOneBy(array $criteria, array $orderBy = null)
 * @method UserSeries[]    findAll()
 * @method UserSeries[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class UserSeriesRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly EntityManagerInterface $em,
    )
    {
        parent::__construct($registry, UserSeries::class);
    }

    public function save(UserSeries $userSeries, bool $flush = false): void
    {
        $this->em->persist($userSeries);

        if ($flush) {
            $this->em->flush();
        }
    }

    public function flush(): void
    {
        $this->em->flush();
    }

    /**
     * @throws Exception
     */
    public function userSeriesTMDBIds(User $user): array
    {
        $userId = $user->getId();
        $sql = <<<SQL
                SELECT s.tmdb_id AS id
                FROM series s
                         INNER JOIN user_series us ON s.id = us.series_id
                WHERE us.user_id=:userId
            SQL;

        return $this->getAll($sql, ["userId" => $userId], ['userId' => ParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function userSeriesByTMDBIds(User $user, array $ids): array
    {
        $userId = $user->getId();
        $sql = <<<SQL
                SELECT s.tmdb_id AS id
                FROM series s
                         INNER JOIN user_series us ON s.id = us.series_id
                WHERE us.user_id=:userId
                  AND s.tmdb_id IN (:ids)
            SQL;

        return $this->getAll($sql, ["userId" => $userId, "ids" => $ids], ['userId' => ParameterType::INTEGER, "ids" => ArrayParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function getUserSeries(User $user, string $locale, int $page = 1, int $limit = 20): array
    {
        $params = [
            "userId" => $user->getId(),
            "locale" => $locale,
            "offset" => (($page - 1) * $limit),
            "limit" => $limit,
        ];
        $types = [
            "userId" => ParameterType::INTEGER,
            "locale" => ParameterType::STRING,
            "offset" => ParameterType::INTEGER,
            "limit" => ParameterType::INTEGER,
        ];
        $sql = <<<SQL
                SELECT DISTINCT
                    s.`id`                              AS id,
                    s.`name`                            AS name,
                    s.`poster_path`                     AS poster_path, 
                    s.`tmdb_id`                         AS tmdbId,
                    s.`slug`                            AS slug,
                    s.status                            AS status,
                    s.`first_air_date`                  AS first_air_date,
                    (s.first_air_date <= NOW())         AS released,
                    us.`user_id`                        AS user_id, 
                    us.`progress`                       AS progress,
                    us.`favorite`                       AS favorite, 
                    sln.`name`                          AS localized_name,
                    sln.`slug`                          AS localized_slug,
                   (SELECT COUNT(*)
                          FROM `user_list_series` uls
                              INNER JOIN `user_list` ul ON ul.`user_id`=:userId AND uls.`user_list_id`=ul.`id`
                          WHERE uls.`series_id`=s.`id`) AS is_series_in_list 
                FROM `user_series` us 
                    INNER JOIN `series` s ON s.`id` = us.`series_id` 
                    LEFT JOIN `series_localized_name` sln ON s.`id` = sln.`series_id` AND sln.locale = :locale 
                WHERE us.user_id = :userId 
                ORDER BY s.`first_air_date` DESC 
                LIMIT :limit OFFSET :offset
            SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function getUserSeriesStatus(User $user): array
    {
        $sql = <<<SQL
                SELECT s.`status`, COUNT(s.`status`) AS count
                FROM `series` s
                    INNER JOIN `user_series` us ON s.id = us.series_id
                WHERE us.user_id = :userId
                GROUP BY s.`status`
            SQL;

        return $this->getAll($sql, ["userId" => $user->getId()], ['userId' => ParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function getUserEpisodeByProvider(User $user, ?string $startDate = null, ?string $endDate = null): array
    {
        if (!$startDate && !$endDate) {
            $sql = <<<SQL
                -- Plateformes par ordre d'épisodes vus (1 mois)
                SELECT ue.`provider_id`,
                    wp.`provider_name`,
                    wp.`logo_path`,
                    COUNT(ue.`provider_id`) AS count
                FROM `user_episode` ue
                    LEFT JOIN `watch_provider` wp ON wp.`provider_id`=ue.`provider_id`
                WHERE ue.`user_id`=:userId AND ue.`provider_id` IS NOT NULL AND DATE(ue.`watched_at`) > SUBDATE(CURDATE(), INTERVAL 1 MONTH)
                GROUP BY ue.`provider_id`,
                    wp.`provider_name`,
                    wp.`logo_path`
                ORDER BY count DESC;
            SQL;

            return $this->getAll($sql, ["userId" => $user->getId()], ['userId' => ParameterType::INTEGER]);
        }
        $sql = <<<SQL
                -- Plateformes par ordre d'épisodes vus (1 mois)
                SELECT ue.`provider_id`,
                    wp.`provider_name`,
                    wp.`logo_path`,
                    COUNT(ue.`provider_id`) AS count
                FROM `user_episode` ue
                    LEFT JOIN `watch_provider` wp ON wp.`provider_id`=ue.`provider_id`
                WHERE ue.`user_id`=:userId AND ue.`provider_id` IS NOT NULL AND DATE(ue.`watched_at`) > :startDate AND DATE(ue.`watched_at`) <= :endDate
                GROUP BY ue.`provider_id`,
                    wp.`provider_name`,
                    wp.`logo_path`
                ORDER BY count DESC;
            SQL;

        return $this->getAll($sql, ["userId" => $user->getId(), "startDate" => $startDate, "endDate" => $endDate], ['userId' => ParameterType::INTEGER, 'startDate' => ParameterType::STRING, 'endDate' => ParameterType::STRING]);
    }

    /**
     * @throws Exception
     */
    public function getUserAllEpisodeByProvider(User $user, ?string $rankingEndString = null): array
    {
        if ($rankingEndString === null) {
            $sql = <<<SQL
                -- Plateformes par ordre d'épisodes vus (tout)
                SELECT ue.`provider_id`,
                    wp.`provider_name`,
                    wp.`logo_path`,
                    COUNT(ue.`provider_id`) AS count
                FROM `user_episode` ue
                    LEFT JOIN `watch_provider` wp ON wp.`provider_id`=ue.`provider_id`
                WHERE ue.`user_id`=:userId AND ue.`provider_id` IS NOT NULL
                GROUP BY ue.`provider_id`, wp.`provider_name`, wp.`logo_path`
                ORDER BY count DESC;
            SQL;
            return $this->getAll($sql, ["userId" => $user->getId()], ['userId' => ParameterType::INTEGER]);

        }
        else {
            $sql = <<<SQL
                -- Plateformes par ordre d'épisodes vus depuis firstDate
                SELECT ue.`provider_id`,
                    wp.`provider_name`,
                    wp.`logo_path`,
                    COUNT(ue.`provider_id`) AS count
                FROM `user_episode` ue
                    LEFT JOIN `watch_provider` wp ON wp.`provider_id`=ue.`provider_id`
                WHERE ue.`user_id`=:userId AND ue.`air_date` <= :rankingEndString AND ue.`provider_id` IS NOT NULL
                GROUP BY ue.`provider_id`, wp.`provider_name`, wp.`logo_path`
                ORDER BY count DESC;
            SQL;
            return $this->getAll($sql, ["userId" => $user->getId(), "rankingEndString" => $rankingEndString], ['userId' => ParameterType::INTEGER, 'firstDate' => ParameterType::STRING]);
        }
    }

    /**
     * @throws Exception
     */
    public function getFirstDate(User $user): ?string
    {
        $sql = <<<SQL
                SELECT MIN(ue.`air_date`) AS first_date
                FROM `user_episode` ue
                WHERE ue.`user_id` = :userId AND ue.`provider_id` IS NOT NULL AND ue.`air_date` IS NOT NULL;
            SQL;

        return $this->getOne($sql, ['userId' => $user->getId()], ['userId' => ParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function seriesToStart(User $user, string $locale, string $sort, string $order): array
    {
        $userId = $user->getId();
        match ($sort) {
            'addedAt' => $sort = 'us.`added_at`',
            default => $sort = 's.`first_air_date`'
        };
        $params = ['userId' => $userId, 'locale' => $locale, 'sort' => $sort];
        $types = [
            'userId' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
            'sort' => ParameterType::STRING,
        ];
        $sql = <<<SQL
                SELECT s.id                                              AS id,
                       s.tmdb_id                                         AS tmdb_id,
                       s.`name`                                          AS name,
                       sln.`name`	                                     AS sln_name,
                       IF(sln.`slug` IS NOT NULL, sln.`slug`, s.`slug`)  AS slug,
                       s.`poster_path`                                   AS poster_path,
                       s.`first_air_date`                                AS final_air_date,
                       us.`added_at`                                     AS added_at,
                       swl.`name`	                                     AS link_name,
                       wp.`logo_path`                                    AS provider_logo_path,
                       wp.`provider_name`                                AS provider_name,
                       (SELECT COUNT(*)
                            FROM `user_episode` ue
                            WHERE ue.`user_series_id`=us.id)             AS number_of_episode,
                       (SELECT COUNT(*)
                       		  FROM `user_list_series` uls
                       		      INNER JOIN `user_list` ul ON ul.`user_id` = :userId AND uls.`user_list_id`=ul.`id`
                       		  WHERE uls.`series_id`=s.`id`)              AS is_series_in_list
                FROM `series` s
                INNER JOIN `user_series` us ON us.series_id=s.id AND us.`progress`=0
                LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.id AND sln.`locale` = :locale
                LEFT JOIN `series_watch_link` swl ON swl.`series_id`=s.id
                LEFT JOIN `watch_provider` wp ON wp.`provider_id`=swl.`provider_id`
                WHERE s.`first_air_date` <= NOW() AND us.user_id = :userId
                ORDER BY :sort $order
            SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function upComingSeries(User $user, string $locale, string $sort): array
    {
        $userId = $user->getId();
        match ($sort) {
            'addedAt' => $sort = 'us.`added_at`',
            default => $sort = 's.`first_air_date`'
        };
        $params = ['userId' => $userId, 'locale' => $locale, 'sort' => $sort];
        $types = [
            'userId' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
            'sort' => ParameterType::STRING,
        ];

        $sql = <<<SQL
                SELECT s.id                                              AS id,
                       s.tmdb_id                                         AS tmdb_id,
                       s.`name`                                          AS name,
                       sln.`name`	                                     AS sln_name,
                       IF(sln.`slug` IS NOT NULL, sln.`slug`, s.`slug`)  AS slug,
                       s.`poster_path`                                   AS poster_path,
                       s.`first_air_date`                                AS final_air_date
                FROM `series` s
                INNER JOIN `user_series` us ON us.series_id=s.id
                LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.id AND sln.`locale` = :locale
                WHERE (s.`first_air_date` > NOW() OR s.first_air_date IS NULL) AND us.user_id = :userId
                ORDER BY :sort DESC
            SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function rankingByVote(User $user, string $locale): array
    {
        $params = ['userId' => $user->getId(), 'locale' => $locale];
        $types = [
            'userId' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
        ];

        $sql = <<<SQL
                SELECT 
                       s.id                                                 AS id,
                       s.tmdb_id                                            AS tmdb_id,
                       s.`name`                                             AS name,
                       sln.`name`	                                        AS sln_name,
                       IF(sln.`slug` IS NOT NULL, sln.`slug`, s.`slug`)     AS slug,
                       s.`poster_path`                                      AS poster_path,
                       s.`first_air_date`                                   AS final_air_date,
                       (SELECT AVG(IF(ue.`vote`, ue.`vote`, 0))
                                FROM `user_episode` ue
                                WHERE ue.`user_series_id`=us.`id`
                                  AND ue.`vote` > 0
                                  AND ue.`previous_occurrence_id` IS NULL)  AS average_vote,
                       (SELECT COUNT(*)
                               FROM `user_episode` ue
                           WHERE ue.`user_series_id`=us.`id`
                             AND ue.`vote`>0
                             AND ue.`previous_occurrence_id` IS NULL)       AS episode_count
                FROM `user_series` us
                    INNER JOIN `series` s ON us.`series_id`=s.`id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale` = :locale
                WHERE us.`user_id` = :userId
                ORDER BY average_vote DESC
            SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function favoriteSeries(User $user, string $locale): array
    {
        $params = ['userId' => $user->getId(), 'locale' => $locale];
        $types = [
            'userId' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
        ];

        $sql = <<<SQL
                SELECT 
                       s.id                                             AS id,
                       s.tmdb_id                                        AS tmdb_id,
                       s.`name`                                         AS name,
                       sln.`name`	                                    AS sln_name,
                       IF(sln.`slug` IS NOT NULL, sln.`slug`, s.`slug`) AS slug,
                       IF(sln.`slug` IS NOT NULL, sln.`slug`, s.`slug`) AS slug,
                       s.`poster_path`                                  AS poster_path,
                       s.`backdrop_path`                                AS backdrop_path,
                       s.overview                                       AS overview,
                       s.`first_air_date`                               AS final_air_date
                FROM `user_series` us
                    INNER JOIN `series` s ON us.`series_id`=s.`id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale` = :locale
                WHERE us.`user_id`=:userId AND us.`favorite`=1
                ORDER BY final_air_date DESC
            SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function seriesNotSeenInAWhile(User $user, string $locale, string $date): array
    {
        $params = ['userId' => $user->getId(), 'locale' => $locale, 'date' => $date];
        $types = [
            'userId' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
            'date' => ParameterType::STRING,
        ];

        $sql = <<<SQL
                SELECT DISTINCT 
                    s.id                                                                      AS `id`,
                    s.tmdb_id                                                                 AS `tmdb_id`,
                    IF(sln.`name` IS NOT NULL, CONCAT(sln.`name`, ' - ', s.`name`), s.`name`) AS `name`,
                    IF(sln.`slug` IS NOT NULL, sln.`slug`, s.`slug`)                          AS `slug`,
                    s.`poster_path`                                                           AS `poster_path`,
                    us.`last_season`                                                          AS `last_season`,
                    us.`last_episode`                                                         AS `last_episode`,
                    us.`last_watched_at`                                                        AS `last_viewed_at`
                FROM `user_series` us
                LEFT JOIN `series` s ON us.`series_id`=s.`id`
                LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.locale = :locale
                WHERE us.`user_id` = :userId
                    AND us.`progress` > 0
                    AND us.`progress` < 100
                    AND us.`last_watched_at` <= :date
                ORDER BY us.`last_watched_at` DESC
            SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function getAllSeries(
        User  $user,
        array $localisation,
        array $filters,
        bool  $includeFirstEpisode = false
    ): array
    {
        $page = intval($filters['page'] ?? 1);
        $limit = intval($filters['limit'] ?? 20);
        $sort = $filters['sort'] ?? 'firstAirDate';
        $order = $filters['order'] ?? 'ASC';
        $network = $filters['network'];

        $sort = match ($sort) {
            'lastWatched' => 'us.`last_watched_at`',
            'episodeAirDate' => 'last_episode_air_date',/*'lue.`air_date`',*/
            'name' => 's.`name`',
            'addedAt' => 'us.`added_at`',
            'finalAirDate' => 'IF(sbd.id IS NULL, nue.`air_date`, sbd.`date`)',
            default => 's.`first_air_date`',
        };
        if ($network !== 'all') {
//            $params['network'] = intval($network);
//            $types['network'] = ParameterType::INTEGER;
            $innerJoin = " INNER JOIN series_network sn ON sn.`network_id` = $network AND sn.`series_id` = us.`series_id` ";
        } else {
            $innerJoin = '';
        }

        $params = [
            'userId' => $user->getId(),
            'locale' => $localisation['locale'],
            'offset' => ($page - 1) * $limit,
            'limit' => $limit,
        ];
        $types = [
            'userId' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
            'offset' => ParameterType::INTEGER,
            'limit' => ParameterType::INTEGER,
        ];

        // Si on inclut le premier épisode, on fait un LEFT JOIN pour récupérer les séries à commencer
        // Sinon, on fait un INNER JOIN pour ne récupérer que les séries commencées
        // Cela permet de filtrer les séries en fonction de la progression de l'utilisateur
        // et d'éviter d'afficher des séries que l'utilisateur n'a pas encore commencé à regarder.
        // Menu Séries en cours ($includeFirstEpisode = false) : afficher les séries commencées
        // Bouton "Que regarder ensuite" ($includeFirstEpisode = true) : afficher toutes les séries.

        $lastEpisodeInnerJoin = !$includeFirstEpisode ? " INNER JOIN `user_episode` lue ON lue.`id`=us.`last_user_episode_id` " : " LEFT JOIN `user_episode` lue ON lue.`id`=us.`last_user_episode_id` ";

        $sql = <<<SQL
                SELECT DISTINCT
                    s.`id`                                           AS id,
                    s.`name`                                         AS name,
                    s.`poster_path`                                  AS poster_path, 
                    s.`tmdb_id`                                      AS tmdb_id,
                    s.`slug`                                         AS slug,
                    s.`status`                                       AS status,
                    (s.first_air_date <= NOW())                      AS released,
                    us.`user_id`                                     AS user_id, 
                    us.`added_at`                                    AS added_at,
                    us.`progress`                                    AS progress,
                    us.`favorite`                                    AS favorite, 
                    us.`last_watched_at`                               AS last_watched_at, 
                    sln.`name`                                       AS sln_name,
                    sln.`slug`                                       AS sln_slug,
                    nue.air_date                                     AS next_episode_air_date,
                    nue.season_number                                AS next_episode_season_number,
                    nue.episode_number                               AS next_episode_episode_number,
                    IF(nsbd.id IS NULL, nue.`air_date`, nsbd.`date`) AS final_air_date,
                    IF(lsbd.id IS NULL, lue.`air_date`, lsbd.`date`) AS last_episode_air_date,
                    (SELECT COUNT(*)
                        FROM user_episode ue2
                        WHERE ue2.user_series_id = us.id
                          AND ue2.season_number > 0
                          AND ue2.`watched_at` IS NULL)               AS remainingEpisodes,
                    (SELECT COUNT(*)
                        FROM `user_list_series` uls
                            INNER JOIN `user_list` ul ON ul.`user_id` = :userId AND uls.`user_list_id`=ul.`id`
                        WHERE uls.`series_id`=s.`id`)               AS is_series_in_list
                FROM `user_series` us
                    $lastEpisodeInnerJoin
                    INNER JOIN `user_episode` nue ON nue.`id`=us.`next_user_episode_id` AND nue.`air_date` IS NOT NULL
                    $innerJoin
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale` = :locale 
                    LEFT JOIN `series_broadcast_date` nsbd ON nsbd.`episode_id`=nue.`episode_id`
                    LEFT JOIN `series_broadcast_date` lsbd ON lsbd.`episode_id`=lue.`episode_id`
                WHERE us.`user_id` = :userId
                    AND IF(nsbd.`date`, DATE(nsbd.`date`)<=NOW(), nue.`air_date`<=NOW())
                    AND nue.`season_number`>0
                ORDER BY $sort $order
                LIMIT :limit OFFSET :offset
            SQL;

        return $this->getAll($sql, $params, $types);
    }


    /**
     * @throws Exception
     */
    public function countAllSeries(
        User  $user,
        array $filters,
        bool  $includeFirstEpisode = false): int
    {
        $network = $filters['network'];
        if ($network !== 'all') {
            $params['network'] = $network;
            $types['network'] = ParameterType::STRING;
            $innerJoin = " INNER JOIN series_network sn ON sn.`network_id` = $network AND sn.`series_id` = us.`series_id` ";
        } else {
            $innerJoin = '';
        }
        $params['userId'] = $user->getId();
        $types['userId'] = ParameterType::STRING;

        $lastEpisodeInnerJoin = !$includeFirstEpisode ? " INNER JOIN `user_episode` lue ON lue.`id`=us.`last_user_episode_id` " : " LEFT JOIN `user_episode` lue ON lue.`id`=us.`last_user_episode_id` ";

        $sql = <<<SQL
                SELECT COUNT(*)
                FROM `user_series` us
                    $lastEpisodeInnerJoin
                    INNER JOIN `user_episode` nue ON nue.`id`=us.`next_user_episode_id` AND nue.`air_date` IS NOT NULL
                    $innerJoin
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN series_broadcast_schedule sbs ON s.id = sbs.series_id AND sbs.season_number = nue.season_number AND IF(sbs.multi_part, nue.episode_number BETWEEN sbs.season_part_first_episode AND (sbs.season_part_first_episode + sbs.season_part_episode_count - 1), 1)
                    LEFT JOIN `series_broadcast_date` sbd ON sbd.series_broadcast_schedule_id = sbs.id AND sbd.`episode_id`=nue.`episode_id`
                WHERE us.`user_id` = :userId
                    AND IF(sbd.`date`, DATE(sbd.`date`)<=NOW(), nue.`air_date`<=NOW())
                    AND nue.`season_number`>0
            SQL;
        $count = $this->getOne($sql, $params, $types);

        return $count ?: 0;
    }

    /**
     * @throws Exception
     */
    public function searchSeries(User $user, mixed $query, string $locale): array
    {
        $params = [
            'userId' => $user->getId(),
            'query' => "%$query%",
            'locale' => $locale,
        ];
        $types = [
            'userId' => ParameterType::INTEGER,
            'query' => ParameterType::STRING,
            'locale' => ParameterType::STRING,
        ];
        $sql = <<<SQL
                SELECT s.`id`                                     AS id,
                       s.`tmdb_id`                                AS tmdb_id,
                       s.`poster_path`                            AS poster_path,
                       IF(sln.name IS NOT NULL, sln.name, s.name) AS display_name,
                       IF(sln.name IS NOT NULL, sln.slug, s.slug) AS display_slug
                FROM `user_series` us
                         INNER JOIN `series` s ON s.`id` = us.`series_id`
                         LEFT JOIN `series_localized_name` sln ON s.`id` = sln.`series_id` AND sln.locale = :locale
                WHERE us.user_id = :userId
                  AND (s.name LIKE :query OR s.original_name LIKE :query OR sln.name LIKE :query)
                ORDER BY s.`first_air_date` DESC
                LIMIT 20
            SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function seriesByCountry(User $user, string $country, string $locale): array
    {
        $userId = $user->getId();
        $params = [
            'userId' => $userId,
            'country' => "%$country%",
            'locale' => $locale,
        ];
        $types = [
            'userId' => ParameterType::INTEGER,
            'country' => ParameterType::STRING,
            'locale' => ParameterType::STRING,
        ];

        $sql = <<<SQL
                SELECT s.id                                                                      AS id,
                   s.tmdb_id                                                                 AS tmdb_id,
                   s.`name`                                                                  AS name,
                   sln.`name`                                                                AS sln_name,
                   IF(sln.`slug` IS NOT NULL, sln.`slug`, s.`slug`)                          AS slug,
                   s.`poster_path`                                                           AS poster_path,
                   s.`first_air_date`                                                        AS final_air_date,
                   us.`progress`                                                             AS progress,
                   s.first_air_date <= NOW()                                                 AS released,
                   s.status                                                                  AS status,
                   (SELECT count(*)
                    FROM user_episode cue
                        LEFT JOIN series_broadcast_schedule sbs ON s.id = sbs.series_id AND sbs.season_number = cue.season_number AND IF(sbs.multi_part, cue.episode_number BETWEEN sbs.season_part_first_episode AND (sbs.season_part_first_episode + sbs.season_part_episode_count - 1), 1)
                        LEFT JOIN series_broadcast_date sbd ON sbd.series_broadcast_schedule_id = sbs.id AND sbd.episode_id = cue.episode_id
                    WHERE cue.user_series_id = us.id
                      AND cue.season_number > 0
                      AND IF(sbs.`override`, DATE(sbd.date) <= CURDATE(), cue.air_date <= CURDATE())
                      AND cue.watched_at IS NOT NULL)                                          AS watched_aired_episode_count,
                   (SELECT count(*)
                    FROM user_episode cue
                        LEFT JOIN series_broadcast_schedule sbs ON s.id = sbs.series_id AND sbs.season_number = cue.season_number AND IF(sbs.multi_part, cue.episode_number BETWEEN sbs.season_part_first_episode AND (sbs.season_part_first_episode + sbs.season_part_episode_count - 1), 1)
                        LEFT JOIN series_broadcast_date sbd ON sbd.series_broadcast_schedule_id = sbs.id AND sbd.episode_id = cue.episode_id
                    WHERE cue.user_series_id = us.id
                      AND cue.season_number > 0
                      AND IF(sbs.`override`, DATE(sbd.date) <= CURDATE(), cue.air_date <= CURDATE())
                    )                                                                        AS aired_episode_count,
                   (SELECT COUNT(*)
                        FROM `user_episode` ue
                        WHERE ue.`user_series_id`=us.id)                                     AS number_of_episode,
                   (SELECT CONCAT(ue.`season_number`, '/',ue.`episode_number`)
                        FROM `user_episode` ue
                        WHERE ue.`user_series_id`=us.id AND ue.`season_number`>0 AND ue.`watched_at` IS NULL
                        ORDER BY ue.`episode_number` LIMIT 1)                                AS episode,
                   (SELECT COUNT(*)
                          FROM `user_list_series` uls
                              INNER JOIN `user_list` ul ON ul.`user_id` = :userId AND uls.`user_list_id`=ul.`id`
                          WHERE uls.`series_id`=s.`id`)                                      AS is_series_in_list
                FROM `series` s
                    INNER JOIN `user_series` us ON us.user_id = :userId AND us.series_id=s.id
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.id AND sln.`locale` = :locale
                WHERE s.origin_country LIKE :country
                ORDER BY s.`first_air_date` DESC
            SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function getUserSeriesCountries(User $user): array
    {
        $userId = $user->getId();

        $sql = <<<SQL
                SELECT s.`origin_country`
                FROM user_series us
                         INNER JOIN `series` s ON s.`id` = us.`series_id`
                WHERE us.`user_id`=:userId
                GROUP BY s.`origin_country`
                ORDER BY s.`origin_country`
            SQL;

        return $this->getAll($sql, ['userId' => $userId], ['userId' => ParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function getUserSeriesAround(int $userId, int $userSeriesId, string $locale): array
    {
        $params = [
            'userId' => $userId,
            'userSeriesId' => $userSeriesId,
            'locale' => $locale,
        ];
        $types = [
            'userId' => ParameterType::INTEGER,
            'userSeriesId' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
        ];

        $sql = <<<SQL
                SELECT
                    us.`id`                      AS us_id,
                    s.`id`                       AS id,
                    IFNULL(sln.`name`, s.`name`) AS name,
                    IFNULL(sln.`slug`, s.`slug`) AS slug,
                    s.`poster_path`              AS poster_path,
                    us.progress                  AS progress
                FROM `user_series` us
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale`=:locale
                WHERE us.`user_id`=:userId
                  AND (us.`id`=(
                                SELECT us1.`id` AS previoud_id
                                FROM `user_series` us1
                                WHERE us1.`id`<$userSeriesId AND us1.`user_id` = :userId
                                ORDER BY id DESC
                                LIMIT 1
                            )
                  OR us.`id`=(
                                SELECT us2.`id` AS previoud_id
                                FROM `user_series` us2
                                WHERE us2.`id`>$userSeriesId AND us2.`user_id` = :userId
                                ORDER BY id
                                LIMIT 1
                            ))
            SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function getFirstUserSeries(int $userId, string $locale): array
    {
        $params = [
            'userId' => $userId,
            'locale' => $locale,
        ];
        $types = [
            'userId' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
        ];

        $sql = <<<SQL
                SELECT
                    s.`id`                       AS id,
                    IFNULL(sln.`name`, s.`name`) AS name,
                    IFNULL(sln.`slug`, s.`slug`) AS slug,
                    s.`poster_path`              AS poster_path,
                    us.`progress`                AS progress
                FROM `user_series` us
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale` = :locale
                WHERE us.`user_id` = :userId
                ORDER BY us.`id` LIMIT 1
            SQL;

        return $this->getAssociative($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function getLastUserSeries(int $userId, string $locale): array
    {
        $params = [
            'userId' => $userId,
            'locale' => $locale,
        ];
        $types = [
            'userId' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
        ];

        $sql = <<<SQL
                SELECT
                    s.`id`                       AS id,
                    IFNULL(sln.`name`, s.`name`) AS name,
                    IFNULL(sln.`slug`, s.`slug`) AS slug,
                    s.`poster_path`              AS poster_path,
                    us.`progress`                AS progress
                FROM `user_series` us
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale` = :locale
                WHERE us.`user_id` = :userId
                ORDER BY us.`id` DESC LIMIT 1
            SQL;

        return $this->getAssociative($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function userSeriesWithoutProvider(User $user, string $locale, int $page, int $limit): array
    {
        $params = [
            'id' => $user->getId(),
            'locale' => $locale,
            'offset' => ($page - 1) * $limit,
            'limit' => $limit,
        ];
        $types = [
            'id' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
            'offset' => ParameterType::INTEGER,
            'limit' => ParameterType::INTEGER,
        ];
        $sql = <<<SQL
                SELECT
                    DISTINCT us.`id`                                            AS `user_series_id`,
                    s.`id`                                                      AS id,
                    s.`tmdb_id`                                                 AS tmdb_id,
                    s.`first_air_date`                                          AS first_air_date,
                    IF(sln.`id`, CONCAT(sln.`name`, ' - ', s.`name`), s.`name`) AS display_name,
                    IF(sln.`id`, sln.`slug`, s.`slug`)                          AS slug,
                    s.`poster_path`                                             AS poster_path
                FROM `user_episode` ue
                    LEFT JOIN `user_series` us ON us.`id`=ue.`user_series_id`
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale`=:locale
                WHERE ue.user_id=:id AND ue.`watched_at` IS NOT NULL AND ue.`provider_id` IS NULL
                ORDER BY s.`first_air_date` DESC 
                LIMIT :limit OFFSET :offset;
                SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function userSeriesWithoutProviderCount(User $user): array
    {
        $params = [
            'id' => $user->getId(),
        ];
        $types = [
            'id' => ParameterType::INTEGER,
        ];
        $sql = <<<SQL
                SELECT
                    DISTINCT us.`id`
                FROM `user_episode` ue
                    LEFT JOIN `user_series` us ON us.`id`=ue.`user_series_id`
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                WHERE ue.user_id=:id AND ue.`watched_at` IS NOT NULL AND ue.`provider_id` IS NULL;
                SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function userSeriesWithProvider(User $user, string $locale, int $page, int $limit): array
    {
        $params = [
            'id' => $user->getId(),
            'locale' => $locale,
            'offset' => ($page - 1) * $limit,
            'limit' => $limit,
        ];
        $types = [
            'id' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
            'offset' => ParameterType::INTEGER,
            'limit' => ParameterType::INTEGER,
        ];
        $sql = <<<SQL
                SELECT
                    DISTINCT us.`id`                                             AS `user_series_id`,
                    s.`id`                                                       AS id,
                    s.`tmdb_id`                                                  AS tmdb_id,
                    IF(sln.`id`, CONCAT(sln.`name`, ' - ', s.`name`), s.`name`)  AS display_name,
                    IF(sln.`id`, sln.`slug`, s.`slug`)                           AS slug,
                    s.`poster_path`                                              AS poster_path,
                    us.`last_watched_at`
                FROM `user_episode` ue
                    LEFT JOIN `user_series` us ON us.`id`=ue.`user_series_id`
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale`=:locale
                WHERE ue.user_id=:id AND ue.`provider_id` IS NOT NULL
                ORDER BY us.`last_watched_at` DESC
                LIMIT :limit OFFSET :offset;
                SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function userSeriesWithProviderCount(User $user, string $locale): int
    {
        $params = [
            'id' => $user->getId(),
            'locale' => $locale,
        ];
        $types = [
            'id' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
        ];
        $sql = <<<SQL
                SELECT COUNT(DISTINCT us.`id`) AS count
                FROM `user_episode` ue
                    LEFT JOIN `user_series` us ON us.`id`=ue.`user_series_id`
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale`=:locale
                WHERE ue.user_id=:id AND ue.`provider_id` IS NOT NULL;
                SQL;

        return $this->getOne($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function userSeriesByProvider(User $user, int $provider, string $locale, int $page, int $limit): array
    {
        $params = [
            'id' => $user->getId(),
            'provider' => $provider,
            'locale' => $locale,
            'offset' => ($page - 1) * $limit,
            'limit' => $limit,
        ];
        $types = [
            'id' => ParameterType::INTEGER,
            'provider' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING,
            'offset' => ParameterType::INTEGER,
            'limit' => ParameterType::INTEGER,
        ];
        $sql = <<<SQL
                SELECT
                    DISTINCT us.`id`                                             AS `user_series_id`,
                    s.`id`                                                       AS id,
                    s.`tmdb_id`                                                  AS tmdb_id,
                    IF(sln.`id`, CONCAT(sln.`name`, ' - ', s.`name`), s.`name`)  AS display_name,
                    IF(sln.`id`, sln.`slug`, s.`slug`)                           AS slug,
                    s.`poster_path`                                              AS poster_path,
                    us.`last_watched_at`
                FROM `user_episode` ue
                    LEFT JOIN `user_series` us ON us.`id`=ue.`user_series_id`
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale`=:locale
                WHERE ue.user_id=:id AND ue.`provider_id`=:provider
                ORDER BY us.`last_watched_at` DESC
                LIMIT :limit OFFSET :offset;
                SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function userSeriesByProviderCount(User $user, int $provider, string $locale): int
    {
        $params = [
            'id' => $user->getId(),
            'provider' => $provider,
            'locale' => $locale
        ];
        $types = [
            'id' => ParameterType::INTEGER,
            'provider' => ParameterType::INTEGER,
            'locale' => ParameterType::STRING
        ];
        $sql = <<<SQL
                SELECT
                    COUNT(DISTINCT us.`id`)
                FROM `user_episode` ue
                    LEFT JOIN `user_series` us ON us.`id`=ue.`user_series_id`
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale`=:locale
                WHERE ue.user_id=:id AND ue.`provider_id`=:provider;
                SQL;

        return $this->getOne($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function userSeriesProviders(User $user): array
    {
        $params = [
            'id' => $user->getId(),
        ];
        $types = [
            'id' => ParameterType::INTEGER,
        ];
        $sql = <<<SQL
                    SELECT DISTINCT ue.`provider_id`, wp.`provider_name`, wp.`logo_path`
                    FROM `user_episode` ue
                        LEFT JOIN `watch_provider` wp ON wp.`provider_id`=ue.`provider_id`
                    WHERE ue.`user_id`=:id AND ue.`provider_id` IS NOT NULL
                    ORDER BY wp.`provider_name`;
                SQL;

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function lastAdditions(User $user, string $date, string $locale): array
    {
        $params = [
            'id' => $user->getId(),
            'date' => $date,
            'locale' => $locale,
        ];
        $types = [
            'id' => ParameterType::INTEGER,
            'date' => ParameterType::STRING,
            'locale' => ParameterType::STRING,
        ];
        $sql = <<<SQL
                SELECT 
                    s.`id`                             AS id,
                    IF(sln.`id`, sln.`name`, s.`name`) AS name,
                    IF(sln.`id`, sln.`slug`, s.`slug`) AS slug,
                    s.`poster_path`                    AS poster_path,
                    us.`added_at`                      AS date,
                    s.`origin_country`                 AS origin_country,
                    'series'                           AS type
                FROM `user_series` us
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                     LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale` = :locale
                WHERE us.`user_id` = :id AND us.`added_at` > :date
                ORDER BY us.`id` DESC;
            SQL;
        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function findAvailableSeries(int $userId, string $locale): array
    {
        $sql = <<<SQL
                -- Derniers épisodes disponibles comme sur TV Time
                SELECT DISTINCT
                    s.`id`,
                    s.`tmdb_id`,
                    us.`last_watched_at`,
                    IF(sln.`id`, sln.`name` , s.name) AS name,
                    YEAR(s.first_air_date) AS year,
                    CONCAT('S', LPAD(ue.`season_number`, 2, '0'), 'E', LPAD(ue.`episode_number`, 2, '0')) AS number,
                    s.`poster_path` AS poster_path,
                    REPLACE(sea.`poster_path`, '.jpg', '.webp') AS season_poster_path,
                    ue.`id` AS userEpisodeId,
                    ue.`episode_id`,
                    ue.`season_number`,
                    ue.`episode_number`,
                    e.`name`                             AS episode_name,
                    IFNULL(elo.`overview`, e.`overview`) AS episode_overview,
                    e.`runtime`                          AS episode_runtime,
                    esn.`name`                           AS esn_name,
                    DATEDIFF(IFNULL(sbd.date, ue.air_date), NOW()) * -1 AS sinceDays,
                    (SELECT COUNT(remain.`id`)
                     FROM user_episode remain
                     WHERE remain.`user_series_id`=us.`id`  AND remain.`season_number`=ue.`season_number`  AND remain.`episode_number`>=ue.`episode_number`) AS remainingEpisodeCount,
                    (SELECT COUNT(*)
                    FROM `user_episode` ue3
                    WHERE ue3.`user_season_id`=usa.`id` AND ue3.`watched_at` IS NOT NULL) AS viewedCount,
                    (SELECT COUNT(*)
                    FROM `user_episode` ue4
                    LEFT JOIN `series_broadcast_date` sbd4 ON sbd4.`episode_id`=ue4.`episode_id`
                    WHERE ue4.`user_season_id`=usa.`id` AND IFNULL(sbd4.date, ue4.air_date) <= NOW()) AS airedCount,
                    (SELECT COUNT(*)
                    FROM `user_episode` ue3
                    WHERE ue3.`user_season_id`=usa.`id`) AS episodeCount
                FROM `user_episode` ue
                    INNER JOIN `user_series` us ON us.`next_user_episode_id`=ue.`id`
                    LEFT JOIN `user_season` usa ON usa.`user_series_id`=us.`id` AND usa.`season_number`=ue.`season_number`
                    LEFT JOIN `user_season_series_broadcast_schedule` usa_sbs ON usa_sbs.`user_season_id`=usa.`id`
                    LEFT JOIN `series_broadcast_schedule` sbs ON sbs.id=usa_sbs.`series_broadcast_schedule_id`
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `season` sea ON sea.`series_id`=s.`id` AND sea.`season_number`=ue.`season_number` AND sea.iso_639_1=:locale
                    LEFT JOIN `episode` e ON e.`tmdb_id`=ue.`episode_id`
                    LEFT JOIN `series_broadcast_date` sbd ON sbd.`episode_id`=ue.`episode_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale`=:locale
                    LEFT JOIN `episode_localized_overview` elo ON elo.`episode_id`=ue.`episode_id` AND elo.`locale`=:locale
                    LEFT JOIN `episode_substitute_name` esn ON esn.`episode_id`=ue.`episode_id`
                    LEFT JOIN `user_episode` next ON next.`user_series_id`=us.`id` AND next.`season_number`=ue.`season_number` AND next.`episode_number`=ue.`episode_number`+1
                WHERE ue.`user_id`=:id
                    AND ue.`season_number` > 0
                --  AND us.`progress`>0
                    AND ue.`watched_at` IS NULL
                --  AND IF(sbd.id, DATE(sbd.`date`), ue.`air_date`) <= CURDATE()
                    AND CONCAT(IFNULL(DATE(sbd.`date`), ue.`air_date`), IF(sbs.`air_at`, CONCAT(' ', sbs.`air_at`), '')) <= NOW()
                	AND (
                            us.`last_watched_at` >= SUBDATE(CURDATE(), INTERVAL 3 WEEK)
                         OR
                            (IF(sbd.id, DATE(sbd.`date`), ue.`air_date`) >= SUBDATE(CURDATE(), INTERVAL 3 WEEK) AND ue.`episode_number`=1)
                         OR
                            (us.added_at >= SUBDATE(CURDATE(), INTERVAL 3 WEEK) AND ue.`episode_number`=1)
                	    )
                ORDER BY us.`last_watched_at` DESC;
            SQL;

        return $this->getAll($sql, ['id' => $userId, 'locale' => $locale], ['id' => Types::INTEGER, 'locale' => Types::STRING]);
    }

    /**
     * @throws Exception
     */
    public function findUsersInAvailableSeries(int $userId, array $idList):array
    {
        $sql = <<<SQL
            -- Utilisateurs regardant aussi les séries dont l'id est inclus dans [ids]
            SELECT us.series_id AS seriesId, u.id, u.username, u.avatar
            FROM user u
                INNER JOIN user_series us ON us.user_id = u.id
            WHERE u.id <> :userId AND us.series_id IN (:list)
        SQL;

        return $this->getAll($sql, ['userId' => $userId, 'list' => $idList], ['userId' => ParameterType::INTEGER, 'list' => ArrayParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function findSpecialEpisodes(int $userId, int $week, string $label, string $locale): array
    {
        $sql = <<<SQL
                -- Épisodes spéciaux disponibles comme sur TV Time
                SELECT DISTINCT
                    s.`id`,
                    s.`tmdb_id`,
                    us.`last_watched_at`,
                    IF(sln.`id`, sln.`name` , s.name)    AS name,
                    YEAR(s.first_air_date)               AS year,
                    CONCAT(:label, ue.`episode_number`)  AS number,
                    e.`name`                             AS episode_name,
                    IFNULL(elo.`overview`, e.`overview`) AS episode_overview,
                    e.`runtime`                          AS episode_runtime,
                    s.`poster_path`,
                    NULL                                 AS season_poster_path,
                    ue.`id`                              AS userEpisodeId,
                    ue.`episode_id`,
                    ue.`episode_number`,
                    ue.season_number,
                    esn.`name`                           AS esn_name,
                    DATEDIFF(IFNULL(sbd.date, ue.air_date), NOW()) * -1 AS sinceDays,
                    (SELECT COUNT(remain.`id`)
                     FROM user_episode remain
                     WHERE remain.`user_series_id`=us.`id`  AND remain.`season_number`=ue.`season_number`  AND remain.`episode_number`>=ue.`episode_number`) AS remainingEpisodeCount,
                    (SELECT COUNT(*)
                    FROM `user_episode` ue3
                    WHERE ue3.`user_season_id`=usa.`id` AND ue3.`watched_at` IS NOT NULL) AS viewedCount,
                    (SELECT COUNT(*)
                    FROM `user_episode` ue4
                    LEFT JOIN `series_broadcast_date` sbd4 ON sbd4.`episode_id`=ue4.`episode_id`
                    WHERE ue4.`user_season_id`=usa.`id` AND IFNULL(sbd4.date, ue4.air_date) <= NOW()) AS airedCount,
                    (SELECT COUNT(*)
                    FROM `user_episode` ue3
                    WHERE ue3.`user_season_id`=usa.`id`) AS episodeCount
                FROM `user_episode` ue
                    INNER JOIN `user_series` us ON us.`next_user_episode_id`=ue.`id`
                    LEFT JOIN `user_season` usa ON usa.`user_series_id`=us.`id` AND usa.`season_number`=ue.`season_number`
                    LEFT JOIN `user_season_series_broadcast_schedule` usa_sbs ON usa_sbs.`user_season_id`=usa.`id`
                    LEFT JOIN `series_broadcast_schedule` sbs ON sbs.id=usa_sbs.`series_broadcast_schedule_id`
                    LEFT JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `episode` e ON e.`tmdb_id`=ue.`episode_id`
                    LEFT JOIN `series_broadcast_date` sbd ON sbd.`episode_id`=ue.`episode_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale`=:locale
                    LEFT JOIN `episode_localized_overview` elo ON elo.`episode_id`=ue.`episode_id` AND elo.`locale`=:locale
                    LEFT JOIN `episode_substitute_name` esn ON esn.`episode_id`=ue.`episode_id`
                    LEFT JOIN `user_episode` next ON next.`user_series_id`=us.`id` AND next.`season_number`=ue.`season_number` AND next.`episode_number`=ue.`episode_number`+1
                WHERE ue.`user_id`=:id
                    AND ue.`season_number` = 0
                --  AND us.`progress`>0
                    AND ue.`watched_at` IS NULL
                --  AND IF(sbd.id, DATE(sbd.`date`), ue.`air_date`) <= CURDATE()
                    AND CONCAT(IFNULL(DATE(sbd.`date`), ue.`air_date`), IF(sbs.`air_at`, CONCAT(' ', sbs.`air_at`), '')) <= NOW()
                    AND (us.`last_watched_at` >= SUBDATE(CURDATE(), INTERVAL :week WEEK) or (IFNULL(DATE(sbd.`date`), ue.`air_date`) >= SUBDATE(CURDATE(), INTERVAL :week WEEK) AND ue.`episode_number`=1))
                ORDER BY us.`last_watched_at` DESC;
            SQL;

        return $this->getAll($sql, ['id' => $userId, 'week' => $week, 'label' => $label, 'locale' => $locale], ['id' => Types::INTEGER, 'week' => Types::INTEGER, 'label' => Types::STRING, 'locale' => Types::STRING]);
    }

    /**
     * @throws Exception
     */
    public function availableSeriesWatchLinks(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }
        $sql = <<<SQL
            -- Watch links for available series
            SELECT swl.series_id                    AS seriesId,
                   swl.season_number                AS seasonNumber,
                   swl.url                          AS link,
                   swl.name                         AS dataTitle,
                   wp.provider_name                 AS providerName,
                   wp.logo_path                     AS providerLogoPath,
                   CONCAT('#', wp.color)            AS providerColor,
                   CONCAT('#', wp.background_color) AS providerBackgroundColor
            FROM series_watch_link swl
                LEFT JOIN watch_provider wp ON wp.provider_id=swl.provider_id
            WHERE swl.series_id IN (:ids);
            SQL;
        return $this->getAll($sql, ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function findUpToDateSeries(int $userId, int $sort, string $locale): array
    {
        // Les quatre sous-requêtes corrélées d'origine ne servaient qu'à lire quatre colonnes de la même
        // ligne : une seule sous-requête ramène l'id, le reste est lu par accès à la clé primaire.
        // 'series_broadcast_date` (plusieurs parts de saison par épisode) et
        // `series_localized_name` (lignes en doublon) sont réduits à une ligne par sous-requête,
        // ce qui rend le résultat déterministe et supprime le besoin de DISTINCT.
        $sql = <<<SQL
                -- Derniers épisodes à jours comme sur TV Time
                SELECT
                    s.`id`,
                    s.`tmdb_id`,
                    IFNULL((SELECT sln.`name`
                            FROM `series_localized_name` sln
                            WHERE sln.`series_id`=s.`id` AND sln.`locale`=:locale
                            ORDER BY sln.`id` LIMIT 1), s.`name`)  AS name,
                    YEAR(s.first_air_date) AS year,
                    CONCAT('S', LPAD(ue.`season_number`, 2, '0'), 'E', LPAD(ue.`episode_number`, 2, '0')) AS `number`,
                    us.`last_watched_at`,
                    s.`poster_path`,
                    NULL                                           AS season_poster_path,
                    ue.`episode_id`,
                    ue.`id`                                        AS userEpisodeId,
                    ue.`season_number`,
                    ue.`episode_number`,
                    e.`name`                                       AS episode_name,
                    IFNULL(elo.`overview`, e.`overview`)           AS episode_overview,
                    e.`runtime`                                    AS episode_runtime,
                    esn.`name`                                     AS esn_name,
                    DATEDIFF(IFNULL(sbd.date, ue.air_date), NOW()) AS remainingDays,
                    sbs.air_at,
                    IFNULL(sbd.date, CONCAT(ue.air_date, ' ', IFNULL(sbs.air_at, '00:00:00'))) AS nextEpisodeAirAtDate,
                    prev.`id`                                      AS prev_episode_id,
                    prev.`vote`                                    AS prev_episode_vote,
                    prev.`season_number`                           AS prev_episode_season,
                    prev.`episode_number`                          AS prev_episode_number,
                    (SELECT COUNT(remain.`id`)
                     FROM user_episode remain
                     WHERE remain.`user_series_id`=us.`id`  AND remain.`season_number`=ue.`season_number`  AND remain.`episode_number`>ue.`episode_number`) + 1 AS remainingEpisodeCount
                FROM `user_series` us
                    INNER JOIN `user_episode` ue ON ue.`id`=us.`next_user_episode_id`
                    LEFT JOIN `user_season` usa ON usa.`user_series_id`=us.`id` AND usa.`season_number`=ue.`season_number`
                    LEFT JOIN `user_season_series_broadcast_schedule` usa_sbs ON usa_sbs.`user_season_id`=usa.`id`
                    LEFT JOIN `series_broadcast_schedule` sbs ON sbs.id=usa_sbs.`series_broadcast_schedule_id`
                    LEFT JOIN `series_broadcast_date` sbd ON sbd.`episode_id`=ue.`episode_id`
                    LEFT JOIN `episode_substitute_name` esn ON esn.`episode_id`=ue.`episode_id`
                    LEFT JOIN `episode_localized_overview` elo ON elo.`episode_id`=ue.`episode_id` AND elo.`locale`=:locale
                    INNER JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `episode` e ON e.`tmdb_id`=ue.`episode_id`
                    LEFT JOIN `user_episode` prev ON prev.`id` = (
                        SELECT ue2.`id`
                        FROM `user_episode` ue2
                        WHERE ue2.`user_series_id`=ue.`user_series_id`
                            AND ue2.`id`<ue.`id`
                            AND ue2.`season_number`>0
                        ORDER BY ue2.`id` DESC LIMIT 1)
                WHERE us.`user_id`=:id
                    AND (us.`progress`>0 OR IFNULL(DATE(sbs.`first_air_date`), s.`first_air_date`)>=CURDATE())
                    AND (us.`last_watched_at` >= SUBDATE(CURDATE(), INTERVAL 3 WEEK) OR ue.episode_number=1) -- Nouvelle saison
                    AND ue.`season_number`>0
                    AND CONCAT(IFNULL(DATE(sbd.`date`), ue.`air_date`), IF(sbs.`air_at`, CONCAT(' ', sbs.`air_at`), '')) > NOW()
            SQL;
        match ($sort) {
            1 => $sql .= " ORDER BY us.`last_watched_at` DESC",
            2 => $sql .= " ORDER BY IFNULL(DATE(sbd.`date`), ue.`air_date`) DESC",
            default => $sql .= " ORDER BY remainingDays"
        };

        return $this->getAll($sql, ['id' => $userId, 'sort'=> $sort, 'locale' => $locale], ['id' => Types::INTEGER, 'sort' => Types::STRING, 'locale' => Types::STRING]);
    }

    /**
     * @throws Exception
     */
    public function tvTimeUpComingSeries(int $userId, string $locale): array
    {
        // Les quatre sous-requêtes corrélées d'origine ne servaient qu'à lire quatre colonnes de la même
        // ligne : une seule sous-requête ramène l'id, le reste est lu par accès à la clé primaire.
        // 'series_broadcast_date` (plusieurs parts de saison par épisode) et
        // `series_localized_name` (lignes en doublon) sont réduits à une ligne par sous-requête,
        // ce qui rend le résultat déterministe et supprime le besoin de DISTINCT.
        $sql = <<<SQL
                -- Derniers épisodes à jours comme sur TV Time
                SELECT
                    'tv'                                           AS type,
                    s.`id`                                         AS id,
                    IFNULL(sln.`name`, s.`name`)                   AS name,
                    IFNULL(DATE(sbd.date), ue.air_date)            AS date,
                    sea.`poster_path`                              AS seasonPosterPath,
                    s.`poster_path`                                AS seriesPosterPath,
                    CONCAT('S', LPAD(ue.`season_number`, 2, '0'), 'E', LPAD(ue.`episode_number`, 2, '0'))
                                                                   AS `number`,
                    ue.`season_number`                             AS seasonNumber,
                    ue.`episode_number`                            AS episodeNumber,
                    e.`name`                                       AS episodeName,
                    esn.`name`                                     AS esnName,
                    IFNULL(elo.`overview`, e.`overview`)           AS episodeOverview,
                    e.`runtime`                                    AS episodeRuntime,
                    DATEDIFF(IFNULL(sbd.date, ue.air_date), NOW()) AS remainingDays,
                    sbs.air_at                                     AS airAt
                FROM `user_series` us
                    INNER JOIN `series` s ON s.`id`=us.`series_id`
                    INNER JOIN `user_episode` ue ON ue.`id`=us.`next_user_episode_id`
                    LEFT JOIN `user_season` usa ON usa.`user_series_id`=us.`id` AND usa.`season_number`=ue.`season_number`
                    LEFT JOIN `user_season_series_broadcast_schedule` usa_sbs ON usa_sbs.`user_season_id`=usa.`id`
                    LEFT JOIN `series_broadcast_schedule` sbs ON sbs.id=usa_sbs.`series_broadcast_schedule_id`
                    LEFT JOIN `series_broadcast_date` sbd ON sbd.`episode_id`=ue.`episode_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale`=:locale
                    LEFT JOIN `episode_substitute_name` esn ON esn.`episode_id`=ue.`episode_id`
                    LEFT JOIN `episode_localized_overview` elo ON elo.`episode_id`=ue.`episode_id` AND elo.`locale`=:locale
                    LEFT JOIN `episode` e ON e.`tmdb_id`=ue.`episode_id`
                    LEFT JOIN `season` sea ON sea.`id`=e.`season_id`
                WHERE us.`user_id`=:id
                    AND (us.`progress`>0 OR IFNULL(DATE(sbs.`first_air_date`), s.`first_air_date`)>=CURDATE())
                    AND (us.`last_watched_at` >= SUBDATE(CURDATE(), INTERVAL 3 WEEK) OR ue.episode_number=1) -- Nouvelle saison
                    AND ue.`season_number`>0
                    AND CONCAT(IFNULL(DATE(sbd.`date`), ue.`air_date`), IF(sbs.`air_at`, CONCAT(' ', sbs.`air_at`), '')) > NOW()
                ORDER BY IFNULL(DATE(sbd.`date`), ue.`air_date`)
            SQL;

        return $this->getAll($sql, ['id' => $userId, 'locale' => $locale], ['id' => Types::INTEGER, 'locale' => Types::STRING]);
    }

    /**
     * @throws Exception
     */
    public function findUpToDateEndedSeries(int $userId, int $sort, string $locale, string $path="/series/posters"): array
    {
        $sql = <<<SQL
                -- Séries en cours de visionnage dont la diffusion est terminée
                SELECT
                    s.`id`                               AS id,
                    s.`tmdb_id`                          AS tmdbId,
                    IFNULL(sln.name, s.name)             AS name,
                    YEAR(s.first_air_date)               AS year,
                    DATEDIFF(ue.air_date, NOW())         AS remainingDays,
                    CONCAT(:path, s.`poster_path`)       AS posterPath,
                    NULL                                 AS season_poster_path,
                    CONCAT('S', LPAD(ue.`season_number`, 2, '0'), 'E', LPAD(ue.`episode_number`, 2, '0'))
                                                         AS `number`,
                    ue.`id`                              AS userEpisodeId,
                    ue.`episode_id`                      AS episodeId,
                    ue.`season_number`                   AS seasonNumber,
                    ue.`episode_number`                  AS episodeNumber,
                    ue.`vote`                            AS episodeVote,
                    wp.`logo_path`                       AS providerLogoPath,
                    wp.`provider_name`                   AS providerName,
                    IFNULL(esn.`name`, e.`name`)         AS episodeName,
                    IFNULL(elo.`overview`, e.`overview`) AS episodeOverview,
                    e.`runtime`                          AS episodeRuntime
                FROM user_episode ue
                    INNER JOIN `user_series` us ON us.`last_user_episode_id` = ue.`id` AND us.`next_user_episode_id` IS NOT NULL
                    INNER JOIN series s ON s.id=us.series_id AND (SELECT COUNT(*) FROM episode e2 LEFT JOIN `series_broadcast_date` sbd ON sbd.`episode_id`=e2.`tmdb_id` WHERE e2.series_id=s.id AND IFNULL(sbd.date, e2.air_date)>SUBDATE(CURDATE(), INTERVAL 3 WEEK))=0 -- Diffusion terminée
                    LEFT JOIN user_episode nue ON nue.id=us.next_user_episode_id
                    LEFT JOIN episode e ON e.tmdb_id=ue.episode_id
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id` = s.`id` AND sln.`locale` = :locale
                    LEFT JOIN `episode_substitute_name` esn ON esn.`episode_id` = ue.`episode_id`
                    LEFT JOIN `episode_localized_overview` elo ON elo.`episode_id`=ue.`episode_id` AND elo.`locale`=:locale
                    LEFT JOIN `watch_provider` wp ON wp.provider_id=ue.provider_id
                WHERE ue.user_id=:id
                  AND ue.watched_at >= SUBDATE(CURDATE(), INTERVAL 3 WEEK)
                  AND nue.season_number>0 -- L'épisode suivant ne doit pas être un épisode spécial
                  AND ue.season_number>0 -- Les épisodes spéciaux disponibles sont déjà répertoriés ailleurs
               ;
            SQL;
        match ($sort) {
            1 => $sql .= " ORDER BY us.`last_watched_at` DESC",
            2 => $sql .= " ORDER BY IFNULL(DATE(sbd.`date`), ue.`air_date`) DESC",
            default => $sql .= " ORDER BY remainingDays"
        };

        return $this->getAll($sql, ['id' => $userId, 'sort'=> $sort, 'locale' => $locale, 'path' => $path], ['id' => Types::INTEGER, 'sort' => Types::STRING, 'locale' => Types::STRING, 'path' => Types::STRING]);
    }

    /**
     * @throws Exception
     */
    public function findUpToDateSeriesInAWhile(int $userId, int $sort, string $locale, int $offset = 0, int $limit = 20): array
    {
        $sql = <<<SQL
                -- Derniers épisodes à jours pas vu depuis un moment (3 semaines)
                SELECT
                    s.`id`,
                    s.`tmdb_id`,
                    IFNULL((SELECT sln.`name`
                            FROM `series_localized_name` sln
                            WHERE sln.`series_id`=s.`id` AND sln.`locale`=:locale
                            ORDER BY sln.`id` LIMIT 1), s.`name`) AS name,
                    YEAR(s.first_air_date) AS year,
                    CONCAT('S', LPAD(ue.`season_number`, 2, '0'), 'E', LPAD(ue.`episode_number`, 2, '0')) AS `number`,
                    us.`last_watched_at`,
                    s.`poster_path`,
                    NULL AS season_poster_path,
                    ue.`id` AS userEpisodeId,
                    ue.`episode_id`,
                    ue.`season_number`,
                    ue.`episode_number`,
                    esn.`name`                            AS esn_name,
                    e.`name`                              AS episode_name,
                    IFNULL(elo.`overview`, e.`overview`)  AS episode_overview,
                    e.`runtime`                           AS episode_runtime,
                    DATEDIFF(NOW(), us.`last_watched_at`) AS sinceDays,
                    prev.`id`             AS prev_episode_id,
                    prev.`vote`           AS prev_episode_vote,
                    prev.`season_number`  AS prev_episode_season,
                    prev.`episode_number` AS prev_episode_number,
                    (SELECT COUNT(remain.`id`)
                     FROM user_episode remain
                     WHERE remain.`user_series_id`=us.`id`  AND remain.`season_number`=ue.`season_number`  AND remain.`episode_number`>ue.`episode_number`) + 1 AS remainingEpisodeCount
                FROM `user_series` us
                    INNER JOIN `user_episode` ue ON ue.`id`=us.`next_user_episode_id`
                    LEFT JOIN `user_season` usa ON usa.`user_series_id`=us.`id` AND usa.`season_number`=ue.`season_number`
                    LEFT JOIN `user_season_series_broadcast_schedule` usa_sbs ON usa_sbs.`user_season_id`=usa.`id`
                    LEFT JOIN `series_broadcast_schedule` sbs ON sbs.id=usa_sbs.`series_broadcast_schedule_id`
                    LEFT JOIN `series_broadcast_date` sbd ON sbd.`episode_id`=ue.`episode_id`
                    LEFT JOIN `episode_substitute_name` esn ON esn.`episode_id`=ue.`episode_id`
                    LEFT JOIN `episode_localized_overview` elo ON elo.`episode_id`=ue.`episode_id` AND elo.`locale`=:locale
                    INNER JOIN `series` s ON s.`id`=us.`series_id`
                    LEFT JOIN `episode` e ON e.`tmdb_id`=ue.`episode_id`
                    LEFT JOIN `user_episode` prev ON prev.`id` = (
                        SELECT ue2.`id`
                        FROM `user_episode` ue2
                        WHERE ue2.`user_series_id`=ue.`user_series_id`
                            AND ue2.`id`<ue.`id`
                            AND ue2.`season_number`>0
                        ORDER BY ue2.`id` DESC LIMIT 1)
                WHERE us.`user_id`=:id
                    AND us.`progress`>0
                    AND us.`last_watched_at` < SUBDATE(CURDATE(), INTERVAL 3 WEEK)
                    AND ue.`season_number`>0
                ORDER BY us.`last_watched_at` DESC
                LIMIT :limit OFFSET :offset;
            SQL;

        return $this->getAll(
            $sql,
            ['id' => $userId, 'sort'=> $sort, 'locale' => $locale, 'limit' => $limit, 'offset' => $offset],
            ['id' => Types::INTEGER, 'sort' => Types::STRING, 'locale' => Types::STRING, 'limit' => Types::INTEGER, 'offset' => Types::INTEGER]
        );
    }

    /**
     * @throws Exception
     */
    public function countUpToDateSeriesInAWhile(int $userId): int
    {
        $sql = <<<SQL
                -- Décompte des derniers épisodes à jours pas vu depuis un moment (3 semaines)
                SELECT
                    COUNT(ue.id)
                FROM `user_series` us
                    INNER JOIN `user_episode` ue ON ue.`id`=us.`next_user_episode_id`
                WHERE us.`user_id`=:id
                    AND us.`progress`>0
                    AND us.`last_watched_at` < SUBDATE(CURDATE(), INTERVAL 3 WEEK)
                    AND ue.`season_number`>0;
            SQL;
        return $this->getOne($sql, ['id' => $userId], ['id' => Types::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function findUpToDateSeriesWithNoVote(int $userId, array $ids, string $locale): array
    {
        $sql = <<<SQL
                -- Épisodes pas notés
                 SELECT
                    s.id                                        AS id,
                    s.tmdb_id                                   AS tmdb_id,
                    IFNULL(sln.`name`, s.`name`)                AS name,
                    YEAR(s.first_air_date)                      AS year,
                    s.`poster_path`                             AS poster_path,
                    REPLACE(sea.`poster_path`, '.jpg', '.webp') AS season_poster_path,
                    ue.`id`                                     AS episode_id,
                    ue.`vote`                                   AS episode_vote,
                    ue.`season_number`                          AS episode_season,
                    ue.`episode_number`                         AS episode_number,
                    e.`name`                                    AS episode_name,
                    IFNULL(elo.`overview`, e.`overview`)        AS episode_overview,
                    e.`runtime`                                 AS episode_runtime,
                    wp.provider_name                            AS provider_name,
                    wp.logo_path                                AS provider_logo_path,
                    swl.`url`                                   AS provider_url,
                    esn.`name`                                  AS esn_name,
                    (SELECT COUNT(remain.id)
                     FROM user_episode remain
                     WHERE remain.`user_series_id`=us.`id`  AND remain.`season_number`=ue.`season_number`  AND remain.`episode_number`>ue.`episode_number`)=0 AS isLastEpisode
                FROM `user_episode` ue
                    LEFT JOIN `series_broadcast_date` sbd ON sbd.`episode_id` = ue.`episode_id`
                    LEFT JOIN `user_series` us ON us.`id` = ue.`user_series_id`
                    LEFT JOIN `user_season` usa ON usa.`id` = ue.`user_season_id`
                    LEFT JOIN `series` s ON s.`id` = us.`series_id`
                    LEFT JOIN `season` sea ON sea.`series_id` = s.`id` AND sea.`season_number` = ue.`season_number` AND sea.iso_639_1=:locale
                    LEFT JOIN `episode` e ON e.`tmdb_id`=ue.`episode_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale`=:locale
                    LEFT JOIN `episode_substitute_name` esn ON esn.`episode_id`=ue.`episode_id`
                    LEFT JOIN `episode_localized_overview` elo ON elo.`episode_id`=ue.`episode_id` AND elo.`locale`=:locale
                    LEFT JOIN `watch_provider` wp ON wp.provider_id=ue.provider_id
                    LEFT JOIN `series_watch_link` swl ON swl.`series_id`=s.`id` AND swl.`provider_id`=ue.`provider_id` AND (swl.season_number=ue.season_number OR swl.season_number=-1)
                WHERE ue.user_id = :userId
                  AND ue.vote IS NULL
                  AND (
                          (
                              ue.id IN (:ids)
                           AND 
                              ue.watched_at IS NOT NULL AND IFNULL(sbd.date, ue.air_date) >= SUBDATE(CURDATE(), INTERVAL 3 WEEK)
                          )
                      OR
                          (
                              DATE(ue.watched_at) >= SUBDATE(CURDATE(), INTERVAL 3 WEEK)
                           AND (
                                 (SELECT AVG(ue1.vote)
                                  FROM `user_episode` ue1
                                  WHERE ue1.user_season_id = ue.user_season_id AND ue1.watched_at IS NOT NULL AND ue1.watched_at <= ue.watched_at) > 0
                               OR 
                                 ue.episode_number=1 AND DATEDIFF(NOW(), ue.watched_at) <= 7
                              )
                          )
                      )
                ORDER BY ue.`watched_at` DESC;
            SQL;

        return $this->getAll($sql, ['userId' => $userId, 'ids' => $ids, 'locale' => $locale], ['userId' => ParameterType::INTEGER, 'ids' => ArrayParameterType::INTEGER, 'locale' => ParameterType::STRING]);
    }

    /**
     * @throws Exception
     */
    public function seriesEnded(int $userId, string $locale, int $offset = 0, int $limit = 20): array
    {
        $sql = <<<SQL
              -- Séries terminées
              SELECT
                    s.id                         AS id,
                    s.tmdb_id                    AS tmdb_id,
                    IFNULL(sln.`name`, s.`name`) AS name,
                    s.`poster_path`              AS poster_path,
                    NULL                         AS season_poster_path,
                    YEAR(s.first_air_date)       AS year,
                    nue.episode_number           AS special_number,
                    lue.`episode_id`             AS episode_id,
                    lue.`episode_number`         AS episode_number,
                    lue.season_number            AS season_number,
                    esn.`name`                   AS esn_name,
                    (SELECT AVG(vote) FROM user_episode ue2 WHERE ue2.user_series_id=us.id AND ue2.vote > 0) AS average_vote
              FROM user_series us
                    LEFT JOIN user_episode nue ON nue.id=us.next_user_episode_id
                    LEFT JOIN user_episode lue ON lue.id=us.last_user_episode_id
                    LEFT JOIN `series` s ON s.`id` = us.`series_id`
                    LEFT JOIN `series_localized_name` sln ON sln.`series_id`=s.`id` AND sln.`locale`=:locale
                    LEFT JOIN `episode_substitute_name` esn ON esn.`episode_id`=lue.`episode_id`
                WHERE us.user_id=:userId
                    AND (us.next_user_episode_id IS NULL OR nue.season_number=0)
                ORDER BY us.last_watched_at DESC
                LIMIT :offset, :limit;
            SQL;

        return $this->getAll($sql,
            ['userId' => $userId, 'locale' => $locale, 'offset' => $offset, 'limit' => $limit],
            ['userId' => ParameterType::INTEGER, 'locale' => ParameterType::STRING, 'offset' => ParameterType::INTEGER, 'limit' => ParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function countSeriesEnded(int $userId): int
    {
        $sql = <<<SQL
              -- Décompte des séries terminées
              SELECT COUNT(us.id)
              FROM user_series us
                    LEFT JOIN user_episode ue ON ue.id=us.next_user_episode_id
                WHERE us.user_id=:userId
                    AND (us.next_user_episode_id IS NULL OR ue.season_number=0);
            SQL;
        return $this->getOne($sql, ['userId' => $userId], ['userId' => Types::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function getRandomSeries(?int $userId, string $locale, int $limit): array
    {
        $params = ['userId' => $userId, 'locale' => $locale, 'limit' => $limit];
        $types = ['userId' => Types::INTEGER, 'locale' => Types::STRING, 'limit' => Types::INTEGER];

        $sql = <<<SQL
            SELECT s.id AS id, s.poster_path AS poster_path, IFNULL(sln.name, s.name) AS name
            FROM user_series us
                LEFT JOIN series s ON s.id=us.series_id
                LEFT JOIN series_localized_name sln ON sln.series_id=s.id AND sln.locale=:locale
            WHERE us.user_id=:userId AND s.poster_path IS NOT NULL
            ORDER BY RAND()
            LIMIT :limit;
        SQL;

        return $this->getAll($sql, $params, $types);

    }

    /**
     * @throws Exception
     */
    public function getAll(string $sql, array $params = [], array $types = []): array
    {
        return $this->em->getConnection()->fetchAllAssociative($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function getAssociative(string $sql, array $params = [], array $types = []): array
    {
        return $this->em->getConnection()->fetchAssociative($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function getOne(string $sql, array $params = [], array $types = []): mixed
    {
        return $this->em->getConnection()->fetchOne($sql, $params, $types);
    }

    public function remove(?UserSeries $userSeries): void
    {
        if ($userSeries) {
            $this->em->remove($userSeries);
            $this->em->flush();
        }
    }
}
