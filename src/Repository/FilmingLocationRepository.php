<?php

namespace App\Repository;

use App\Entity\FilmingLocation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use InvalidArgumentException;

/**
 * @extends ServiceEntityRepository<FilmingLocation>
 */
class FilmingLocationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly EntityManagerInterface $em)
    {
        parent::__construct($registry, FilmingLocation::class);
    }

    public function save(FilmingLocation $filmingLocation, bool $flush = false): void
    {
        $this->em->persist($filmingLocation);

        if ($flush) {
            $this->em->flush();
        }
    }

    public function remove(FilmingLocation $filmingLocation, bool $flush = false): void
    {
        $this->em->remove($filmingLocation);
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
    public function allLocations(string $order = 'title', int $page = 1, int $limit = 50): array
    {
        $sql = "SELECT
                    fl.*,
                    fli.path as still_path,
                    u.username as added_by_user,
                    u.id as added_by_user_id, 
                    u.avatar as added_by_user_avatar
                FROM filming_location fl
                    LEFT JOIN filming_location_image fli ON fl.`still_id` = fli.`id`
                    LEFT JOIN user u ON fl.added_by_user_id = u.id
                WHERE fl.is_series = 1";

        match ($order) {
            'creation' => $sql .= " ORDER BY fl.created_at DESC LIMIT $limit OFFSET " . ($page - 1) * $limit,
            'update' => $sql .= " ORDER BY fl.updated_at DESC LIMIT $limit OFFSET " . ($page - 1) * $limit,
            default => $sql .= " ORDER BY fl.title, fl.still_id",
        };

        return $this->getAll($sql);
    }

    /**
     * @throws Exception
     */
    public function locations(?int $tmdbId, ?int $seasonNumber = null, ?int $episodeNumber = null): array
    {
        $andWhere = "";
        if ($seasonNumber && $episodeNumber) {
            $andWhere = " AND fl.season_number = $seasonNumber AND fl.episode_number = $episodeNumber";
        } elseif ($seasonNumber && !$episodeNumber) {
            $andWhere = " AND fl.season_number = $seasonNumber";
        } elseif ($seasonNumber === null && $episodeNumber) { // Devrait lever une exception
            throw new InvalidArgumentException('Episode number cannot be provided without season number');
        }
        $sql = "SELECT
                    fl.*,
                    fli.path   AS still_path,
                    u.username AS added_by_user,
                    u.id       AS added_by_user_id, 
                    u.avatar   AS added_by_user_avatar
                FROM filming_location fl
                    LEFT JOIN filming_location_image fli ON fl.`still_id` = fli.`id`
                    LEFT JOIN user u ON fl.added_by_user_id = u.id
                WHERE tmdb_id = $tmdbId $andWhere
                ORDER BY fl.season_number, fl.episode_number";

        return $this->getAll($sql);
    }

    /**
     * @throws Exception
     */
    public function location(?int $tmdbId): array|false
    {
        $sql = "SELECT
                    fl.*,
                    fli.path as still_path,
                    u.username as added_by_user,
                    u.id as added_by_user_id, 
                    u.avatar as added_by_user_avatar
                FROM filming_location fl
                    LEFT JOIN filming_location_image fli ON fl.`still_id` = fli.`id`
                    LEFT JOIN user u ON fl.added_by_user_id = u.id
                WHERE tmdb_id = $tmdbId";

        return $this->getOne($sql);
    }

    /**
     * @throws Exception
     */
    public function locationImages(array $filmingLocationIds): array
    {
        $filmingLocationIds = implode(',', $filmingLocationIds);
        $sql = "SELECT fli.id as id, fli.filming_location_id as filming_location_id, fli.path as path
                FROM `filming_location_image` fli
                WHERE fli.filming_location_id IN ($filmingLocationIds)";

        return $this->getAll($sql);
    }

    /**
     * @throws Exception
     */
    public function seriesCount(): int
    {
        $sql = "SELECT COUNT(*)
                FROM `filming_location` fl
                GROUP BY fl.`tmdb_id`";

        return count($this->getAll($sql));
    }

    /**
     * @throws Exception
     */
    public function adminLocations(int $page, string $sort, string $order, int $limit): array
    {
        $offset = ($page - 1) * $limit;
        $sql = "SELECT
                    fl.`id`,
                    fl.`tmdb_id`,
                    fl.`title`,
                    fl.`location`,
                    fl.`origin_country`,
                    fl.`created_at`,
                    fl.`updated_at`,
                    fli.path as still_path,
                    u.username as added_by_user,
                    u.id as added_by_user_id, 
                    u.avatar as added_by_user_avatar
                FROM filming_location fl
                    LEFT JOIN filming_location_image fli ON fl.`still_id` = fli.`id`
                    LEFT JOIN user u ON fl.added_by_user_id = u.id
                WHERE fl.is_series = 1
                ORDER BY $sort $order LIMIT $limit OFFSET $offset";

        return $this->getAll($sql);
    }

    /**
     * @throws Exception
     */
    public function getSourceList(): array
    {
        $sql = "SELECT DISTINCT source_name
                FROM filming_location
                WHERE source_name IS NOT NULL AND source_name!=''
                ORDER BY source_name";
        return $this->getAll($sql);
    }

    /**
     * @throws Exception
     */
    public function lastId(): int
    {
        $sql = "SELECT MAX(id) as id FROM filming_location";
        return $this->getOne($sql)['id'];
    }

    /**
     * @throws Exception
     */
    public function findLatestLocations(int $lastId): array
    {
        $params = [
            'lastId' => $lastId,
        ];
        $types = [
            'lastId' => ParameterType::INTEGER,
        ];
        $sql = <<<SQL
            SELECT 
                fl.*,
                fli.path AS still_path,
                u.username as added_by_user,
                u.id as added_by_user_id, 
                u.avatar as added_by_user_avatar
            FROM filming_location fl
                LEFT JOIN filming_location_image fli ON fl.`still_id` = fli.`id`
                LEFT JOIN user u ON fl.added_by_user_id = u.id
            WHERE fl.id > :lastId
            ORDER BY fl.id DESC
        SQL;

        return $this->getAll($sql, $params, $types);
    }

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
    public function getOne($sql): array|false
    {
        return $this->em->getConnection()->fetchAssociative($sql);
    }
}
