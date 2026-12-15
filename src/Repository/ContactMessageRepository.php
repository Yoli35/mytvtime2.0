<?php

namespace App\Repository;

use App\Entity\ContactMessage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ContactMessage>
 */
class ContactMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly EntityManagerInterface $entityManager)
    {
        parent::__construct($registry, ContactMessage::class);
    }

    public function save(ContactMessage $entity, bool $flush = false): void
    {
        $this->entityManager->persist($entity);

        if ($flush) {
            $this->entityManager->flush();
        }
    }

    public function remove(ContactMessage $message, bool $flush = false): void
    {
        $this->entityManager->remove($message);

        if ($flush) {
            $this->entityManager->flush();
        }
    }

    public function flush(): void
    {
        $this->entityManager->flush();
    }

    /**
     * @throws Exception
     */
    public function getPreviousMessage(?int $getId): array|false
    {
        $params = ['getId' => $getId];
        $types = ['getId' => ParameterType::INTEGER];
        $sql = <<<SQL
                    SELECT id
                    FROM contact_message
                    WHERE id < :getId
                    ORDER BY id DESC
                    LIMIT 1
                SQL;
        return $this->entityManager->getConnection()->fetchAssociative($sql, $params, $types);
    }

    /**
     * @throws Exception
     */
    public function getNextMessage(?int $getId): array|false
    {
        $params = ['getId' => $getId];
        $types = ['getId' => ParameterType::INTEGER];
        $sql = <<<SQL
                    SELECT id
                    FROM contact_message
                    WHERE id > :getId
                    ORDER BY id
                    LIMIT 1
                SQL;
        return $this->entityManager->getConnection()->fetchAssociative($sql, $params, $types);
    }
}