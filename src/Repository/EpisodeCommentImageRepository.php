<?php

namespace App\Repository;

use App\Entity\EpisodeCommentImage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EpisodeCommentImage>
 */
class EpisodeCommentImageRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly EntityManagerInterface $em,
    )
    {
        parent::__construct($registry, EpisodeCommentImage::class);
    }

    public function save(EpisodeCommentImage $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @throws Exception
     */
    public function findByEpisodeCommentIds(array $ids): array
    {
        $params = [
            'ids' => $ids,
        ];
        $types = [
            'ids' => ArrayParameterType::INTEGER,
        ];
        $sql = <<<SQL
            SELECT eci.`episode_comment_id`, eci.`path`
            FROM episode_comment_image eci
            WHERE eci.episode_comment_id IN (:ids)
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
