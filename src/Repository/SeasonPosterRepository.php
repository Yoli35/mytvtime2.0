<?php

namespace App\Repository;

use App\Entity\SeasonPoster;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SeasonPoster>
 */
class SeasonPosterRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry                         $registry,
        private readonly EntityManagerInterface $em,
    )
    {
        parent::__construct($registry, SeasonPoster::class);
    }

    public function save(SeasonPoster $seasonPoster, bool $flush = false): void
    {
        $this->em->persist($seasonPoster);

        if ($flush) {
            $this->em->flush();
        }
    }

    public function flush(): void
    {
        $this->em->flush();
    }
}
