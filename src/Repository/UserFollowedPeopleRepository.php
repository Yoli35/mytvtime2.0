<?php

namespace App\Repository;

use App\Entity\People;
use App\Entity\User;
use App\Entity\UserFollowedPeople;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserFollowedPeople>
 */
class UserFollowedPeopleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserFollowedPeople::class);
    }

    public function save(UserFollowedPeople $userFollowedPeople, bool $flush = false): void
    {
        $this->getEntityManager()->persist($userFollowedPeople);
        if ($flush) $this->getEntityManager()->flush();
    }

    public function remove(UserFollowedPeople $userFollowedPeople, bool $flush = false): void
    {
        $this->getEntityManager()->remove($userFollowedPeople);
        if ($flush) $this->getEntityManager()->flush();
    }

    /**
     * Personnes suivies par au moins un utilisateur (sans doublon).
     *
     * @return People[]
     */
    public function findDistinctPeople(?int $tmdbId = null): array
    {
        $qb = $this->getEntityManager()->createQueryBuilder()
            ->select('p')
            ->from(People::class, 'p')
            ->where('EXISTS (SELECT 1 FROM ' . UserFollowedPeople::class . ' ufp WHERE ufp.people = p)')
            ->orderBy('p.id');
        if ($tmdbId) {
            $qb->andWhere('p.tmdbId = :tmdbId')->setParameter('tmdbId', $tmdbId);
        }
        return $qb->getQuery()->getResult();
    }

    public function findOneByUserAndTmdbId(User $user, int $tmdbId): ?UserFollowedPeople
    {
        return $this->createQueryBuilder('ufp')
            ->join('ufp.people', 'p')
            ->where('ufp.user = :user')
            ->andWhere('p.tmdbId = :tmdbId')
            ->setParameter('user', $user)
            ->setParameter('tmdbId', $tmdbId)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
