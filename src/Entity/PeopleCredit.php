<?php

namespace App\Entity;

use App\Repository\PeopleCreditRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Cache partagé de la filmographie (combined_credits TMDB) des personnes suivies.
 * Une ligne par credit_id TMDB (un même média peut apparaître en cast et en crew).
 */
#[ORM\Entity(repositoryClass: PeopleCreditRepository::class)]
#[ORM\UniqueConstraint(name: 'people_credit_unique', columns: ['people_id', 'credit_id'])]
#[ORM\Index(name: 'people_credit_date', columns: ['date'])]
#[ORM\Index(name: 'people_credit_next_episode_date', columns: ['next_episode_date'])]
class PeopleCredit
{
    public const string TYPE_CAST = 'cast';
    public const string TYPE_CREW = 'crew';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private People $people;

    #[ORM\Column(length: 32)]
    private string $creditId;

    #[ORM\Column(length: 8)]
    private string $creditType;

    #[ORM\Column(length: 8)]
    private string $mediaType;

    #[ORM\Column]
    private int $mediaTmdbId;

    #[ORM\Column(length: 255)]
    private string $title;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $originalTitle = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $characterName = null;

    #[ORM\Column(length: 128, nullable: true)]
    private ?string $job = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $department = null;

    #[ORM\Column(nullable: true)]
    private ?int $episodeCount = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $genreIds = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $posterPath = null;

    /** release_date (film) ou first_air_date (série) */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $date = null;

    /** Statut TMDB de la série (Returning Series, Ended…), null si jamais vérifié */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $mediaStatus = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $nextEpisodeDate = null;

    #[ORM\Column(nullable: true)]
    private ?int $nextSeasonNumber = null;

    #[ORM\Column(nullable: true)]
    private ?int $nextEpisodeNumber = null;

    #[ORM\Column]
    private DateTimeImmutable $fetchedAt;

    public function __construct(People $people, string $creditId)
    {
        $this->people = $people;
        $this->creditId = $creditId;
        $this->fetchedAt = new DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }

    public function getPeople(): People { return $this->people; }

    public function getCreditId(): string { return $this->creditId; }

    public function getCreditType(): string { return $this->creditType; }

    public function setCreditType(string $creditType): static { $this->creditType = $creditType; return $this; }

    public function getMediaType(): string { return $this->mediaType; }

    public function setMediaType(string $mediaType): static { $this->mediaType = $mediaType; return $this; }

    public function getMediaTmdbId(): int { return $this->mediaTmdbId; }

    public function setMediaTmdbId(int $mediaTmdbId): static { $this->mediaTmdbId = $mediaTmdbId; return $this; }

    public function getTitle(): string { return $this->title; }

    public function setTitle(string $title): static { $this->title = $title; return $this; }

    public function getOriginalTitle(): ?string { return $this->originalTitle; }

    public function setOriginalTitle(?string $originalTitle): static { $this->originalTitle = $originalTitle; return $this; }

    public function getCharacterName(): ?string { return $this->characterName; }

    public function setCharacterName(?string $characterName): static { $this->characterName = $characterName; return $this; }

    public function getJob(): ?string { return $this->job; }

    public function setJob(?string $job): static { $this->job = $job; return $this; }

    public function getDepartment(): ?string { return $this->department; }

    public function setDepartment(?string $department): static { $this->department = $department; return $this; }

    public function getEpisodeCount(): ?int { return $this->episodeCount; }

    public function setEpisodeCount(?int $episodeCount): static { $this->episodeCount = $episodeCount; return $this; }

    public function getGenreIds(): ?array { return $this->genreIds; }

    public function setGenreIds(?array $genreIds): static { $this->genreIds = $genreIds; return $this; }

    public function getPosterPath(): ?string { return $this->posterPath; }

    public function setPosterPath(?string $posterPath): static { $this->posterPath = $posterPath; return $this; }

    public function getDate(): ?DateTimeImmutable { return $this->date; }

    public function setDate(?DateTimeImmutable $date): static { $this->date = $date; return $this; }

    public function getMediaStatus(): ?string { return $this->mediaStatus; }

    public function setMediaStatus(?string $mediaStatus): static { $this->mediaStatus = $mediaStatus; return $this; }

    public function getNextEpisodeDate(): ?DateTimeImmutable { return $this->nextEpisodeDate; }

    public function setNextEpisodeDate(?DateTimeImmutable $nextEpisodeDate): static { $this->nextEpisodeDate = $nextEpisodeDate; return $this; }

    public function getNextSeasonNumber(): ?int { return $this->nextSeasonNumber; }

    public function setNextSeasonNumber(?int $nextSeasonNumber): static { $this->nextSeasonNumber = $nextSeasonNumber; return $this; }

    public function getNextEpisodeNumber(): ?int { return $this->nextEpisodeNumber; }

    public function setNextEpisodeNumber(?int $nextEpisodeNumber): static { $this->nextEpisodeNumber = $nextEpisodeNumber; return $this; }

    public function getFetchedAt(): DateTimeImmutable { return $this->fetchedAt; }

    public function setFetchedAt(DateTimeImmutable $fetchedAt): static { $this->fetchedAt = $fetchedAt; return $this; }
}
