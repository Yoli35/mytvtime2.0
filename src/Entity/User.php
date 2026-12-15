<?php

namespace App\Entity;

use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[UniqueEntity(fields: ['username'], message: 'There is already an account with this username')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private ?string $username = null;

    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column(length: 255)]
    private ?string $email = null;

    #[ORM\Column(length: 2, nullable: true)]
    private ?string $country = null;

    #[ORM\Column(length: 2, nullable: true)]
    private ?string $preferredLanguage = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $timezone = null;

    private ?File $avatarFile = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $avatar = null;

    private ?File $bannerFile = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $banner = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isVerified = false;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    #[ORM\Column]
    private ?DateTimeImmutable $createdAt;

    #[ORM\OneToMany(targetEntity: UserSeries::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $series;

    #[ORM\ManyToMany(targetEntity: WatchProvider::class)]
    private Collection $providers;

    #[ORM\OneToMany(targetEntity: UserEpisode::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $userEpisodes;

    /**
     * @var Collection<int, UserEpisodeNotification>
     */
    #[ORM\OneToMany(targetEntity: UserEpisodeNotification::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $userEpisodeNotifications;

    /**
     * @var Collection<int, UserPinnedSeries>
     */
    #[ORM\OneToMany(targetEntity: UserPinnedSeries::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $userPinnedSeries;

    /**
     * @var Collection<int, UserMovie>
     */
    #[ORM\OneToMany(targetEntity: UserMovie::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $userMovies;

    /**
     * @var Collection<int, Settings>
     */
    #[ORM\OneToMany(targetEntity: Settings::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $settings;

    /**
     * @var Collection<int, Network>
     */
    #[ORM\ManyToMany(targetEntity: Network::class)]
    private Collection $networks;

    #[ORM\OneToMany(targetEntity: History::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $history;

    /**
     * @var Collection<int, PeopleUserRating>
     */
    #[ORM\OneToMany(targetEntity: PeopleUserRating::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $peopleUserRatings;

    /**
     * @var Collection<int, PeopleUserPreferredName>
     */
    #[ORM\OneToMany(targetEntity: PeopleUserPreferredName::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $peopleUserPreferredNames;

    /**
     * @var Collection<int, UserVideo>
     */
    #[ORM\OneToMany(targetEntity: UserVideo::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $videos;

    /**
     * @var Collection<int, Album>
     */
    #[ORM\OneToMany(targetEntity: Album::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $albums;

    /**
     * @var Collection<int, Photo>
     */
    #[ORM\OneToMany(targetEntity: Photo::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $photos;

    /**
     * @var Collection<int, UserList>
     */
    #[ORM\OneToMany(targetEntity: UserList::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $userLists;

    /**
     * @var Collection<int, EpisodeComment>
     */
    #[ORM\OneToMany(targetEntity: EpisodeComment::class, mappedBy: 'user', orphanRemoval: true)]
    private Collection $episodeComments;

    /**
     * @var Collection<int, Device>
     */
    #[ORM\ManyToMany(targetEntity: Device::class)]
    private Collection $preferredDevices;

    /**
     * @var Collection<int, FilmingLocation>
     */
    #[ORM\OneToMany(targetEntity: FilmingLocation::class, mappedBy: 'addedByUser')]
    private Collection $filmingLocations;

    /**
     * @var Collection<int, PointOfInterest>
     */
    #[ORM\OneToMany(targetEntity: PointOfInterest::class, mappedBy: 'addedByUser')]
    private Collection $pointOfInterests;

    public function __construct()
    {
        $this->history = new ArrayCollection();
        $this->networks = new ArrayCollection();
        $this->providers = new ArrayCollection();
        $this->series = new ArrayCollection();
        $this->settings = new ArrayCollection();
        $this->userEpisodeNotifications = new ArrayCollection();
        $this->userEpisodes = new ArrayCollection();
        $this->userMovies = new ArrayCollection();
        $this->userPinnedSeries = new ArrayCollection();
        $this->peopleUserRatings = new ArrayCollection();
        $this->peopleUserPreferredNames = new ArrayCollection();
        $this->videos = new ArrayCollection();
        $this->albums = new ArrayCollection();
        $this->photos = new ArrayCollection();
        $this->userLists = new ArrayCollection();
        $this->episodeComments = new ArrayCollection();
        $this->preferredDevices = new ArrayCollection();
        $this->createdAt = new DateTimeImmutable();
        $this->filmingLocations = new ArrayCollection();
        $this->pointOfInterests = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->username;
    }

    /**
     * @see UserInterface
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /**
     * @see UserInterface
     */
    public function eraseCredentials(): void
    {
        // If you store any temporary, sensitive data on the user, clear it here
        // $this->plainPassword = null;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function setCountry(?string $country): static
    {
        $this->country = $country;

        return $this;
    }

    public function getPreferredLanguage(): ?string
    {
        return $this->preferredLanguage;
    }

    public function setPreferredLanguage(?string $preferredLanguage): static
    {
        $this->preferredLanguage = $preferredLanguage;

        return $this;
    }

    public function getTimezone(): ?string
    {
        return $this->timezone;
    }

    public function setTimezone(?string $timezone): static
    {
        $this->timezone = $timezone;

        return $this;
    }

    public function getAvatar(): ?string
    {
        return $this->avatar;
    }

    public function setAvatar(?string $avatar): static
    {
        $this->avatar = $avatar;

        return $this;
    }

    public function getBanner(): ?string
    {
        return $this->banner;
    }

    public function setBanner(?string $banner): static
    {
        $this->banner = $banner;

        return $this;
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setIsVerified(bool $isVerified): static
    {
        $this->isVerified = $isVerified;

        return $this;
    }

    /**
     * @return Collection<int, UserSeries>
     */
    public function getSeries(): Collection
    {
        return $this->series;
    }

    public function addSeries(UserSeries $series): static
    {
        if (!$this->series->contains($series)) {
            $this->series->add($series);
            $series->setUser($this);
        }

        return $this;
    }

    public function removeSeries(UserSeries $series): static
    {
        if ($this->series->removeElement($series)) {
            // set the owning side to null (unless already changed)
            if ($series->getUser() === $this) {
                $series->setUser(null);
            }
        }

        return $this;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?DateTimeImmutable $updatedAt): void
    {
        $this->updatedAt = $updatedAt;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getAvatarFile(): ?File
    {
        return $this->avatarFile;
    }

    public function setAvatarFile(?File $avatarFile): void
    {
        if (null !== $avatarFile) {
            $this->updatedAt = new \DateTimeImmutable();
        }
        $this->avatarFile = $avatarFile;
    }

    public function getBannerFile(): ?File
    {
        return $this->bannerFile;
    }

    public function setBannerFile(?File $bannerFile): void
    {
        if (null !== $bannerFile) {
            $this->updatedAt = new \DateTimeImmutable();
        }
        $this->bannerFile = $bannerFile;
    }

    /**
     * @return Collection<int, WatchProvider>
     */
    public function getProviders(): Collection
    {
        return $this->providers;
    }

    public function addProvider(WatchProvider $provider): static
    {
        if (!$this->providers->contains($provider)) {
            $this->providers->add($provider);
        }

        return $this;
    }

    public function removeProvider(WatchProvider $provider): static
    {
        $this->providers->removeElement($provider);

        return $this;
    }

    /**
     * @return Collection<int, UserEpisode>
     */
    public function getUserEpisodes(): Collection
    {
        return $this->userEpisodes;
    }

    public function addUserEpisode(UserEpisode $userEpisode): static
    {
        if (!$this->userEpisodes->contains($userEpisode)) {
            $this->userEpisodes->add($userEpisode);
            $userEpisode->setUser($this);
        }

        return $this;
    }

    public function removeUserEpisode(UserEpisode $userEpisode): static
    {
        if ($this->userEpisodes->removeElement($userEpisode)) {
            // set the owning side to null (unless already changed)
            if ($userEpisode->getUser() === $this) {
                $userEpisode->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, UserEpisodeNotification>
     */
    public function getUserEpisodeNotifications(): Collection
    {
        return $this->userEpisodeNotifications;
    }

    public function addUserEpisodeNotification(UserEpisodeNotification $userEpisodeNotification): static
    {
        if (!$this->userEpisodeNotifications->contains($userEpisodeNotification)) {
            $this->userEpisodeNotifications->add($userEpisodeNotification);
            $userEpisodeNotification->setUser($this);
        }

        return $this;
    }

    public function removeUserEpisodeNotification(UserEpisodeNotification $userEpisodeNotification): static
    {
        if ($this->userEpisodeNotifications->removeElement($userEpisodeNotification)) {
            if ($userEpisodeNotification->getUser() === $this) {
                $userEpisodeNotification->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, UserPinnedSeries>
     */
    public function getUserPinnedSeries(): Collection
    {
        return $this->userPinnedSeries;
    }

    public function addUserPinnedSeries(UserPinnedSeries $userPinnedSeries): static
    {
        if (!$this->userPinnedSeries->contains($userPinnedSeries)) {
            $this->userPinnedSeries->add($userPinnedSeries);
            $userPinnedSeries->setUser($this);
        }

        return $this;
    }

    public function removeUserPinnedSeries(UserPinnedSeries $userPinnedSeries): static
    {
        if ($this->userPinnedSeries->removeElement($userPinnedSeries)) {
            // set the owning side to null (unless already changed)
            if ($userPinnedSeries->getUser() === $this) {
                $userPinnedSeries->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, UserMovie>
     */
    public function getUserMovies(): Collection
    {
        return $this->userMovies;
    }

    public function addUserMovie(UserMovie $userMovie): static
    {
        if (!$this->userMovies->contains($userMovie)) {
            $this->userMovies->add($userMovie);
            $userMovie->setUser($this);
        }

        return $this;
    }

    public function removeUserMovie(UserMovie $userMovie): static
    {
        $this->userMovies->removeElement($userMovie);
        if ($userMovie->getUser() === $this) {
            $userMovie->setUser(null);
        }

        return $this;
    }

    /**
     * @return Collection<int, Settings>
     */
    public function getSettings(): Collection
    {
        return $this->settings;
    }

    public function addSetting(Settings $setting): static
    {
        if (!$this->settings->contains($setting)) {
            $this->settings->add($setting);
            $setting->setUser($this);
        }

        return $this;
    }

    public function removeSetting(Settings $setting): static
    {
        if ($this->settings->removeElement($setting)) {
            // set the owning side to null (unless already changed)
            if ($setting->getUser() === $this) {
                $setting->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Network>
     */
    public function getNetworks(): Collection
    {
        return $this->networks;
    }

    public function addNetwork(Network $network): static
    {
        if (!$this->networks->contains($network)) {
            $this->networks->add($network);
        }

        return $this;
    }

    public function removeNetwork(Network $network): static
    {
        $this->networks->removeElement($network);

        return $this;
    }

    /**
     * @return Collection<int, History>
     */
    public function getHistory(): Collection
    {
        return $this->history;
    }

    public function addHistory(History $history): static
    {
        if (!$this->history->contains($history)) {
            $this->history->add($history);
            $history->setUser($this);
        }

        return $this;
    }

    public function removeHistory(History $history): static
    {
        if ($this->history->removeElement($history)) {
            // set the owning side to null (unless already changed)
            if ($history->getUser() === $this) {
                $history->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, PeopleUserRating>
     */
    public function getPeopleUserRatings(): Collection
    {
        return $this->peopleUserRatings;
    }

    public function addPeopleUserRating(PeopleUserRating $peopleUserRating): static
    {
        if (!$this->peopleUserRatings->contains($peopleUserRating)) {
            $this->peopleUserRatings->add($peopleUserRating);
            $peopleUserRating->setUser($this);
        }

        return $this;
    }

    public function removePeopleUserRating(PeopleUserRating $peopleUserRating): static
    {
        if ($this->peopleUserRatings->removeElement($peopleUserRating)) {
            // set the owning side to null (unless already changed)
            if ($peopleUserRating->getUser() === $this) {
                $peopleUserRating->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, PeopleUserPreferredName>
     */
    public function getPeopleUserPreferredNames(): Collection
    {
        return $this->peopleUserPreferredNames;
    }

    public function addPeopleUserPreferredName(PeopleUserPreferredName $peopleUserPreferredName): static
    {
        if (!$this->peopleUserPreferredNames->contains($peopleUserPreferredName)) {
            $this->peopleUserPreferredNames->add($peopleUserPreferredName);
            $peopleUserPreferredName->setUser($this);
        }

        return $this;
    }

    public function removePeopleUserPreferredName(PeopleUserPreferredName $peopleUserPreferredName): static
    {
        if ($this->peopleUserPreferredNames->removeElement($peopleUserPreferredName)) {
            // set the owning side to null (unless already changed)
            if ($peopleUserPreferredName->getUser() === $this) {
                $peopleUserPreferredName->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, UserVideo>
     */
    public function getUserVideos(): Collection
    {
        return $this->videos;
    }

    public function addUserVideo(UserVideo $video): static
    {
        if (!$this->videos->contains($video)) {
            $this->videos->add($video);
            $video->setUser($this);
        }

        return $this;
    }

    public function removeUserVideo(UserVideo $video): static
    {
        if ($this->videos->removeElement($video)) {
            // set the owning side to null (unless already changed)
            if ($video->getUser() === $this) {
                $video->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Album>
     */
    public function getAlbums(): Collection
    {
        return $this->albums;
    }

    public function addAlbum(Album $album): static
    {
        if (!$this->albums->contains($album)) {
            $this->albums->add($album);
            $album->setUser($this);
        }

        return $this;
    }

    public function removeAlbum(Album $album): static
    {
        if ($this->albums->removeElement($album)) {
            // set the owning side to null (unless already changed)
            if ($album->getUser() === $this) {
                $album->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Photo>
     */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }

    public function addPhoto(Photo $photo): static
    {
        if (!$this->photos->contains($photo)) {
            $this->photos->add($photo);
            $photo->setUser($this);
        }

        return $this;
    }

    public function removePhoto(Photo $photo): static
    {
        if ($this->photos->removeElement($photo)) {
            // set the owning side to null (unless already changed)
            if ($photo->getUser() === $this) {
                $photo->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, UserList>
     */
    public function getUserLists(): Collection
    {
        return $this->userLists;
    }

    public function addUserList(UserList $userList): static
    {
        if (!$this->userLists->contains($userList)) {
            $this->userLists->add($userList);
            $userList->setUser($this);
        }

        return $this;
    }

    public function removeUserList(UserList $userList): static
    {
        if ($this->userLists->removeElement($userList)) {
            // set the owning side to null (unless already changed)
            if ($userList->getUser() === $this) {
                $userList->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, EpisodeComment>
     */
    public function getEpisodeComments(): Collection
    {
        return $this->episodeComments;
    }

    public function addEpisodeComment(EpisodeComment $episodeComment): static
    {
        if (!$this->episodeComments->contains($episodeComment)) {
            $this->episodeComments->add($episodeComment);
            $episodeComment->setUser($this);
        }

        return $this;
    }

    public function removeEpisodeComment(EpisodeComment $episodeComment): static
    {
        if ($this->episodeComments->removeElement($episodeComment)) {
            // set the owning side to null (unless already changed)
            if ($episodeComment->getUser() === $this) {
                $episodeComment->setUser(null);
            }
        }

        return $this;
    }

    public function isGranted(string $role): bool
    {
        return in_array($role, $this->roles, true);
    }

    /**
     * @return Collection<int, Device>
     */
    public function getPreferredDevices(): Collection
    {
        return $this->preferredDevices;
    }

    public function addPreferredDevice(Device $preferredDevice): static
    {
        if (!$this->preferredDevices->contains($preferredDevice)) {
            $this->preferredDevices->add($preferredDevice);
        }

        return $this;
    }

    public function removePreferredDevice(Device $preferredDevice): static
    {
        $this->preferredDevices->removeElement($preferredDevice);

        return $this;
    }

    /**
     * @return Collection<int, FilmingLocation>
     */
    public function getFilmingLocations(): Collection
    {
        return $this->filmingLocations;
    }

    public function addFilmingLocation(FilmingLocation $filmingLocation): static
    {
        if (!$this->filmingLocations->contains($filmingLocation)) {
            $this->filmingLocations->add($filmingLocation);
            $filmingLocation->setAddedByUser($this);
        }

        return $this;
    }

    public function removeFilmingLocation(FilmingLocation $filmingLocation): static
    {
        if ($this->filmingLocations->removeElement($filmingLocation)) {
            // set the owning side to null (unless already changed)
            if ($filmingLocation->getAddedByUser() === $this) {
                $filmingLocation->setAddedByUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, PointOfInterest>
     */
    public function getPointOfInterests(): Collection
    {
        return $this->pointOfInterests;
    }

    public function addPointOfInterest(PointOfInterest $pointOfInterest): static
    {
        if (!$this->pointOfInterests->contains($pointOfInterest)) {
            $this->pointOfInterests->add($pointOfInterest);
            $pointOfInterest->setAddyByUser($this);
        }

        return $this;
    }

    public function removePointOfInterest(PointOfInterest $pointOfInterest): static
    {
        if ($this->pointOfInterests->removeElement($pointOfInterest)) {
            // set the owning side to null (unless already changed)
            if ($pointOfInterest->getAddyByUser() === $this) {
                $pointOfInterest->setAddyByUser(null);
            }
        }

        return $this;
    }
}
