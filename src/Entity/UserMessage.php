<?php

namespace App\Entity;

use App\Repository\UserMessageRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Message interne entre utilisateurs.
 * sender est null si le message vient du site ou si le compte de l'expéditeur a été supprimé.
 */
#[ORM\Entity(repositoryClass: UserMessageRepository::class)]
#[ORM\Index(name: 'idx_user_message_recipient_read', columns: ['recipient_id', 'read_at'])]
class UserMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $sender;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $recipient;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?self $replyTo;

    #[ORM\Column(length: 255)]
    private string $subject;

    #[ORM\Column(type: Types::TEXT)]
    private string $content;

    #[ORM\Column(options: ['default' => false])]
    private bool $noReply;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $readAt = null;

    public function __construct(?User $sender, User $recipient, string $subject, string $content, bool $noReply = false, ?self $replyTo = null)
    {
        $this->sender = $sender;
        $this->recipient = $recipient;
        $this->subject = mb_substr($subject, 0, 255);
        $this->content = $content;
        $this->noReply = $noReply;
        $this->replyTo = $replyTo;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSender(): ?User
    {
        return $this->sender;
    }

    public function getRecipient(): User
    {
        return $this->recipient;
    }

    public function getReplyTo(): ?self
    {
        return $this->replyTo;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function isNoReply(): bool
    {
        return $this->noReply;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getReadAt(): ?DateTimeImmutable
    {
        return $this->readAt;
    }

    public function markAsRead(): void
    {
        $this->readAt ??= new DateTimeImmutable();
    }

    public function isParticipant(User $user): bool
    {
        return $this->recipient === $user || $this->sender === $user;
    }

    /** Les échanges sont limités à admin ↔ utilisateur. */
    public function canBeRepliedBy(User $user): bool
    {
        return $this->recipient === $user
            && !$this->noReply
            && $this->sender !== null
            && (in_array('ROLE_ADMIN', $user->getRoles(), true) || in_array('ROLE_ADMIN', $this->sender->getRoles(), true));
    }
}
