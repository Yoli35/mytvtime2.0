<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserMovie;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserMovie>
 */
class UserMovieRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly EntityManagerInterface $em)
    {
        parent::__construct($registry, UserMovie::class);
    }

    public function save(UserMovie $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(UserMovie $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @throws Exception
     */
    public function userMoviesByTMDBIds(User $user, array $ids): array
    {
        $userId = $user->getId();
        $sql = <<<SQL
                SELECT m.tmdb_id AS id
                FROM movie m
                         INNER JOIN user_movie um ON m.id = um.movie_id
                WHERE um.user_id=:userId
                  AND m.tmdb_id IN (:ids)
            SQL;

        return $this->getAll($sql, ["userId" => $userId, "ids" => $ids], ['userId' => ParameterType::INTEGER, "ids" => ArrayParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function lastViewedMovies(int $userId, int $limit = 20): array
    {
        $params = ['userId' => $userId, 'limit' => $limit];
        $types = [
            'userId' => ParameterType::INTEGER,
            'limit' => ParameterType::INTEGER,
        ];

        $sql = "SELECT um.`id` as userMovieId,
                    m.`title` as title,
                    m.`poster_path` as posterPath,
                    m.`release_date` as releaseDate,
                    um.`last_viewed_at` as lastViewedAt,
                    um.`favorite` as favorite,
                    um.`rating`,
                    um.`viewed`
                FROM `movie` m
                    INNER JOIN `user_movie` um ON um.`movie_id`=m.`id`
                WHERE um.`user_id`=:userId AND um.`last_viewed_at` IS NOT NULL
                ORDER BY um.`last_viewed_at` DESC
                LIMIT :limit OFFSET 0";

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function searchMoviesByTitle(User $getUser, string $query): array
    {
        $params = [
            'userId' => $getUser->getId(),
            'query' => "%$query%",
        ];
        $types = [
            'userId' => ParameterType::INTEGER,
            'query' => ParameterType::STRING,
        ];
        $sql = "SELECT um.`id` as id,
                    m.`title` as title,
                    m.original_title as original_title,
                    mln.`name` as localized_name,
                    m.`poster_path` as poster_path,
                    m.`release_date` as release_date
                FROM `movie` m
                    INNER JOIN `user_movie` um ON um.`movie_id`=m.`id`
                    LEFT JOIN `movie_localized_name` mln on m.id = mln.movie_id
                WHERE um.`user_id`=:userId AND (m.`title` LIKE :query OR m.`original_title` LIKE :query OR mln.`name` LIKE :query)
                ORDER BY m.`title`, m.original_title, mln.`name`
                LIMIT 100 OFFSET 0";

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
                    um.`id`                             AS id,
                    IF(mln.`id`, mln.`name`, m.`title`) AS name,
                    m.`poster_path`                     AS poster_path,
                    um.`created_at`                     AS date,
                    m.`origin_country`                  AS origin_country,
                    'movie'                             AS type
                FROM `user_movie` um
                    LEFT JOIN `movie` m ON m.`id`=um.`movie_id`
                    LEFT JOIN `movie_localized_name` mln ON mln.`movie_id`=m.`id` AND mln.`locale` = :locale
                WHERE um.user_id = :id AND um.`created_at` > :date
                ORDER BY um.`id` DESC;
            SQL;
        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function moviesToSee(User $user, string $sort, string $locale, int $limit = 100, $offset = 0): array
    {
        $userId = $user->getId();
        $sql = <<<SQL
                SELECT um.id                                     AS userMovieId,
                       m.id                                      AS id,
                       IFNULL(mln.name, m.title)                 AS title,
                       IFNULL((SELECT mlo.overview FROM movie_localized_overview mlo
                               WHERE mlo.movie_id=m.id AND mlo.iso_639_1=LEFT(:locale, 2)
                               ORDER BY mlo.updated_at DESC LIMIT 1), m.overview) AS overview,
                       m.poster_path                             AS posterPath,
                       CONCAT('/',:locale,'/movie/show/', um.id) AS link,
                       m.release_date                            AS releaseDate,
                       um.rating                                 AS rating,
                       YEAR(m.release_date)                      AS year
                FROM user_movie um
                    LEFT JOIN movie m ON um.movie_id=m.id
                    LEFT JOIN movie_localized_name mln ON mln.movie_id=m.id AND mln.locale=:locale
                WHERE um.user_id=:userId
                    AND m.release_date <= CURDATE()
                    AND um.last_viewed_at IS NULL
                ORDER BY $sort DESC
                LIMIT :limit OFFSET :offset;
                SQL;

        return $this->getAll($sql, ['userId' => $userId, 'locale' => $locale, 'limit' => $limit, 'offset' => $offset], ['userId' => ParameterType::INTEGER, 'locale' => ParameterType::STRING, 'limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function moviesToSeeCount(User $user): int
    {
        $userId = $user->getId();
        $sql = <<<SQL
                SELECT COUNT(*) AS count
                FROM user_movie um
                    LEFT JOIN movie m ON um.movie_id=m.id
                WHERE um.user_id=:userId
                    AND m.release_date <= CURDATE()
                    AND um.last_viewed_at IS NULL;
                SQL;

        return $this->getOne($sql, ['userId' => $userId], ['userId' => ParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function moviesSeen(User $user, string $sort, string $locale, int $limit = 100, $offset = 0): array
    {
        $userId = $user->getId();
        $sql = <<<SQL
                SELECT um.id                                     AS userMovieId,
                       m.id                                      AS id,
                       IFNULL(mln.name, m.title)                 AS title,
                       IFNULL((SELECT mlo.overview FROM movie_localized_overview mlo
                               WHERE mlo.movie_id=m.id AND mlo.iso_639_1=LEFT(:locale, 2)
                               ORDER BY mlo.updated_at DESC LIMIT 1), m.overview) AS overview,
                       m.poster_path                             AS posterPath,
                       CONCAT('/',:locale,'/movie/show/', um.id) AS link,
                       m.release_date                            AS releaseDate,
                       um.rating                                 AS rating,
                       YEAR(m.release_date)                      AS year
                FROM user_movie um
                    LEFT JOIN movie m ON um.movie_id=m.id
                    LEFT JOIN movie_localized_name mln ON mln.movie_id=m.id AND mln.locale=:locale
                WHERE um.user_id=:userId
                    AND m.release_date <= CURDATE()
                    AND um.last_viewed_at IS NOT NULL
                ORDER BY $sort DESC
                LIMIT :limit OFFSET :offset;
                SQL;

        return $this->getAll($sql, ['userId'=>$userId, 'locale'=>$locale, 'limit'=>$limit, 'offset'=>$offset], ['userId'=>ParameterType::INTEGER, 'locale'=>ParameterType::STRING, 'limit'=>ParameterType::INTEGER, 'offset'=>ParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function moviesSeenCount(User $user): int
    {
        $userId = $user->getId();
        $sql = <<<SQL
                SELECT COUNT(*) AS count
                FROM user_movie um
                    LEFT JOIN movie m ON um.movie_id=m.id
                WHERE um.user_id=:userId
                    AND m.release_date <= CURDATE()
                    AND um.last_viewed_at IS NOT NULL;
                SQL;

        return $this->getOne($sql, ['userId' => $userId], ['userId' => ParameterType::INTEGER]);
    }

    /**
     * @throws Exception
     */
    public function findPreviousUserMovie(int $userId, int $id): array
    {
        $sqlPrevious = <<<SQL
                SELECT um.id, m.title, YEAR(m.release_date) AS year, m.poster_path
                FROM user_movie um
                    INNER JOIN movie m ON um.movie_id=m.id
                WHERE um.user_id=:userId AND um.id < :id
                ORDER BY um.id DESC
                LIMIT 1;
            SQL;
        $sqlLast = <<<SQL
                SELECT um.id, m.title, YEAR(m.release_date) AS year, m.poster_path
                FROM user_movie um
                    INNER JOIN movie m ON um.movie_id=m.id
                WHERE um.user_id=:userId
                ORDER BY um.id DESC
                LIMIT 1;
            SQL;

        $prev = $this->getAssociative($sqlPrevious, ['userId' => $userId, 'id' => $id], ['userId' => ParameterType::INTEGER, 'id' => ParameterType::INTEGER]);
        if ($prev === false)
            return $this->getAssociative($sqlLast, ['userId' => $userId, 'id' => $id], ['userId' => ParameterType::INTEGER, 'id' => ParameterType::INTEGER]) ?: [];

        return $prev;
    }

    /**
     * @throws Exception
     */
    public function findNextUserMovie(int $userId, int $id): array
    {
        $sqlNext = <<<SQL
                SELECT um.id, m.title, YEAR(m.release_date) AS year, m.poster_path
                FROM user_movie um
                    INNER JOIN movie m ON um.movie_id=m.id
                WHERE um.user_id=:userId AND um.id > :id
                ORDER BY um.id
                LIMIT 1;
            SQL;
        $sqlFirst = <<<SQL
                SELECT um.id, m.title, YEAR(m.release_date) AS year, m.poster_path
                FROM user_movie um
                    INNER JOIN movie m ON um.movie_id=m.id
                WHERE um.user_id=:userId
                ORDER BY um.id
                LIMIT 1;
            SQL;

        $next = $this->getAssociative($sqlNext, ['userId' => $userId, 'id' => $id], ['userId' => ParameterType::INTEGER, 'id' => ParameterType::INTEGER]);
        if ($next === false)
            return $this->getAssociative($sqlFirst, ['userId' => $userId, 'id' => $id], ['userId' => ParameterType::INTEGER, 'id' => ParameterType::INTEGER]) ?: [];

        return $next;
    }

    /**
     * @throws Exception
     */
    public function tvTimeUpComingMovies(int $userId, mixed $locale): array
    {
        $sql = <<<SQL
            SELECT 
                'movie'                          AS type,
                um.id                            AS id, 
                IFNULL(mln.name, m.title)        AS name,
                m.release_date                   AS date,
                m.poster_path                    AS posterPath,
                IFNULL(mlo.overview, m.overview) AS overview
            FROM user_movie um
                INNER JOIN movie m ON um.movie_id=m.id
                LEFT JOIN movie_localized_name mln ON m.id=mln.movie_id AND mln.locale=:locale
                LEFT JOIN movie_localized_overview mlo ON m.id=mlo.movie_id AND mlo.iso_639_1=:locale
            WHERE um.user_id=:userId
              AND m.`release_date`>=NOW() -- OR m.`release_date` IS NULL
            ORDER BY m.release_date
            SQL;

        return $this->getAll($sql, ['userId' => $userId, 'locale' => $locale], ['userId' => ParameterType::INTEGER, 'locale' => ParameterType::STRING]);
    }

    /*
     * Pas de try/catch : une requête invalide est un bug, l'exception doit remonter
     * (page d'erreur + profiler en dev, log "critical" de Monolog en prod).
     */
    /**
     * @throws Exception
     */
    public function getAll($sql, array $params = [], array $types = []): array
    {
        return $this->em->getConnection()->fetchAllAssociative($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function getAssociative($sql, array $params = [], array $types = []): array|false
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
}
