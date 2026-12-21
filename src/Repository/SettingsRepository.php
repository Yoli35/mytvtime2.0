<?php

namespace App\Repository;

use App\Entity\Settings;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Settings>
 */
class SettingsRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly EntityManagerInterface $em
    )
    {
        parent::__construct($registry, Settings::class);
    }

    public function save(Settings $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @throws Exception
     */
    public function getSettingsByName(int $userId, $like): array
    {
        $sql = <<<SQL
                    SELECT data
                    FROM settings
                    WHERE user_id = :userId AND name LIKE :like
                SQL;
        $params = ['userId' => $userId, 'like' => '%' . $like . '%'];
        $types = [
            'userId' => ParameterType::INTEGER,
            'like' => ParameterType::STRING,
        ];

        return $this->getAll($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function getAll(string $sql, array $params = [], array $types = []): array
    {
        return $this->em->getConnection()->fetchAllAssociative($sql, $params, $types);
    }
}
