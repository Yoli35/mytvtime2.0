<?php

namespace App\Entity;

use App\Repository\UserFollowedPeopleRepository;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UserFollowedPeopleRepository::class)]
#[ORM\UniqueConstraint(name: 'user_people_unique', columns: ['user_id', 'people_id'])]
class UserFollowedPeople
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private People $people;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(User $user, People $people)
    {
        $this->user = $user;
        $this->people = $people;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getPeople(): People
    {
        return $this->people;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
