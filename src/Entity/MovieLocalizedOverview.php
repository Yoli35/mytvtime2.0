<?php

namespace App\Entity;

use App\Repository\MovieLocalizedOverviewRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MovieLocalizedOverviewRepository::class)]
class MovieLocalizedOverview
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'movieLocalizedOverviews')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Movie $movie;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $overview;

    /* Dernière version TMDB connue : si elle diffère de $overview, le résumé a été corrigé à la main */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $tmdbOverview = null;

    #[ORM\Column]
    private ?DateTimeImmutable $updatedAt;

    #[ORM\Column(length: 2)]
    private ?string $iso_3166_1;

    #[ORM\Column(length: 2)]
    private ?string $iso_639_1;

    public function __construct(Movie $movie, string $overview, string $iso_3166_1, string $iso_639_1)
    {
        $this->movie = $movie;
        $this->overview = $overview;
        $this->iso_3166_1 = $iso_3166_1;
        $this->iso_639_1 = $iso_639_1;
        $this->updatedAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMovie(): ?Movie
    {
        return $this->movie;
    }

    public function setMovie(?Movie $movie): static
    {
        $this->movie = $movie;

        return $this;
    }

    public function getOverview(): ?string
    {
        return $this->overview;
    }

    public function setOverview(string $overview): static
    {
        $this->overview = $overview;

        return $this;
    }

    public function getTmdbOverview(): ?string
    {
        return $this->tmdbOverview;
    }

    public function setTmdbOverview(?string $tmdbOverview): static
    {
        $this->tmdbOverview = $tmdbOverview;

        return $this;
    }

    public function isManual(): bool
    {
        return $this->overview !== $this->tmdbOverview;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    public function getIso_3166_1(): string
    {
        return $this->iso_3166_1;
    }

    public function setIso_3166_1(string $iso_3166_1): static
    {
        $this->iso_3166_1 = $iso_3166_1;

        return $this;
    }

    public function getIso_639_1(): string
    {
        return $this->iso_639_1;
    }

    public function setIso_639_1(string $iso_639_1): static
    {
        $this->iso_639_1 = $iso_639_1;

        return $this;
    }
}
