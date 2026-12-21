<?php

namespace App\Repository;

use App\Entity\MovieCommentImage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MovieCommentImage>
 */
class MovieCommentImageRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly EntityManagerInterface $em,
    )
    {
        parent::__construct($registry, MovieCommentImage::class);
    }

    public function save(MovieCommentImage $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @throws Exception
     */
    public function findByMovieCommentIds(array $ids): array
    {
        if (!count($ids)) {
            return [];
        }
        $params = [
            'ids' => $ids,
        ];
        $types = [
            'ids' => ArrayParameterType::INTEGER,
        ];
        $sql = <<<SQL
            SELECT mci.`movie_comment_id`, mci.`path`
            FROM movie_comment_image mci
            WHERE mci.movie_comment_id IN (:ids)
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
}
