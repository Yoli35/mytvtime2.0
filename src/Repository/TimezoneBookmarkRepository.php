<?php

namespace App\Repository;

use App\Entity\TimezoneBookmark;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\DBAL\Exception;

/**
 * @extends ServiceEntityRepository<TimezoneBookmark>
 */
class TimezoneBookmarkRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry                         $registry,
        private readonly EntityManagerInterface $em,
    )
    {
        parent::__construct($registry, TimezoneBookmark::class);
    }

    public function save(TimezoneBookmark $timezoneBookmark, bool $flush = false): void
    {
        $this->em->persist($timezoneBookmark);
        if ($flush) $this->em->flush();
    }

    public function remove(TimezoneBookmark $timezoneBookmark, bool $flush = false): void
    {
        $this->em->remove($timezoneBookmark);
        if ($flush) $this->em->flush();
    }

    /**
     * @throws Exception
     */
    public function listAll(string $locale = 'fr'): array
    {
        $sql = match ($locale) {
            'fr' => <<<SQL
                    SELECT code, name_fr AS name FROM timezone_bookmark ORDER BY name_fr
                SQL,
            'ko' => <<<SQL
                    SELECT code, name_ko AS name FROM timezone_bookmark ORDER BY name_ko
                SQL,
            default => <<<SQL
                    SELECT code, name_en AS name FROM timezone_bookmark ORDER BY name_en
                SQL,
        };

        return $this->getAll($sql, [], ['name' => 'string']);
    }

    /**
     * @throws Exception
     */
    public function getAll($sql, array $params = [], array $types = []): array
    {
        return $this->em->getConnection()->fetchAllAssociative($sql, $params, $types);
    }
}
