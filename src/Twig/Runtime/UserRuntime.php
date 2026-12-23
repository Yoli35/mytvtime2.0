<?php

namespace App\Twig\Runtime;

use App\Entity\User;
use App\Repository\UserMessageRepository;
use App\Repository\UserRepository;
use Twig\Extension\RuntimeExtensionInterface;

readonly class UserRuntime implements RuntimeExtensionInterface
{
    public function __construct(
        private UserRepository        $repository,
        private UserMessageRepository $userMessageRepository,
    )
    {
    }

    public function getUsers(): array
    {
        return $this->repository->findAll();
    }

    public function unreadMessageCount(User $user): int
    {
        return $this->userMessageRepository->unreadCount($user);
    }
}
