<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\UserMessage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserMessage>
 */
class UserMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserMessage::class);
    }

    public function save(UserMessage $message, bool $flush = false): void
    {
        $this->getEntityManager()->persist($message);

        if ($flush) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        $this->getEntityManager()->flush();
    }

    public function unreadCount(User $user): int
    {
        return $this->count(['recipient' => $user, 'readAt' => null]);
    }

    /** @return UserMessage[] */
    public function received(User $user): array
    {
        return $this->mailbox('recipient', $user);
    }

    /** @return UserMessage[] */
    public function sent(User $user): array
    {
        return $this->mailbox('sender', $user);
    }

    /**
     * Toute la conversation à laquelle appartient le message, du plus ancien au plus récent.
     *
     * @return UserMessage[]
     */
    public function conversation(UserMessage $message, User $user): array
    {
        $root = $message;
        while ($root->getReplyTo()?->isParticipant($user)) {
            $root = $root->getReplyTo();
        }

        $conversation = $level = [$root];
        while ($level = $this->findBy(['replyTo' => $level])) {
            array_push($conversation, ...$level);
        }
        $conversation = array_filter($conversation, fn(UserMessage $m) => $m->isParticipant($user));
        usort($conversation, fn(UserMessage $a, UserMessage $b) => $a->getId() <=> $b->getId());

        return $conversation;
    }

    /** @return UserMessage[] */
    private function mailbox(string $side, User $user): array
    {
        return $this->createQueryBuilder('m')
            ->addSelect('s', 'r')
            ->leftJoin('m.sender', 's')
            ->innerJoin('m.recipient', 'r')
            ->where("m.$side = :user")
            ->setParameter('user', $user)
            ->orderBy('m.id', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
