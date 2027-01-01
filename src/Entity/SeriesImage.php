<?php

namespace App\Entity;

use App\Repository\SeriesImageRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SeriesImageRepository::class)]
class SeriesImage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16)]
    private ?string $type;

    #[ORM\Column(length: 255)]
    private ?string $image_path;

    #[ORM\ManyToOne(inversedBy: 'seriesImages')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Series $series;

    #[ORM\Column(nullable: true)]
    private ?bool $hideThis;

    #[ORM\Column(length: 2, nullable: true)]
    private ?string $iso_639_1;

    #[ORM\Column(length: 2, nullable: true)]
    private ?string $iso_3166_1;

    public function __construct(Series $series, string $type, string $image_path, ?string $iso_639_1 = null, ?string $iso_3166_1 = null)
    {
        $this->series = $series;
        $this->type = $type;
        $this->image_path = $image_path;
        $this->iso_639_1 = $iso_639_1;
        $this->iso_3166_1 = $iso_3166_1;
        $this->hideThis = false;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getImagePath(): ?string
    {
        return $this->image_path;
    }

    public function setImagePath(string $image_path): static
    {
        $this->image_path = $image_path;

        return $this;
    }

    public function getSeries(): ?Series
    {
        return $this->series;
    }

    public function setSeries(?Series $series): static
    {
        $this->series = $series;

        return $this;
    }

    public function isHideThis(): ?bool
    {
        return $this->hideThis;
    }

    public function setHideThis(?bool $hideThis): static
    {
        $this->hideThis = $hideThis;

        return $this;
    }

    public function getIso_639_1(): ?string
    {
        return $this->iso_639_1;
    }

    public function setIso_639_1(string $iso_639_1): static
    {
        $this->iso_639_1 = $iso_639_1;

        return $this;
    }

    public function getIso_3166_1(): ?string
    {
        return $this->iso_3166_1;
    }

    public function setIso_3166_1(?string $iso_3166_1): static
    {
        $this->iso_3166_1 = $iso_3166_1;

        return $this;
    }
}
