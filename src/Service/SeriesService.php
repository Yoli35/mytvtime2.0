<?php

namespace App\Service;

use App\Entity\ContactMessage;
use App\Entity\FilmingLocation;
use App\Entity\Network;
use App\Entity\PointOfInterest;
use App\Entity\Series;
use App\Entity\SeriesBroadcastSchedule;
use App\Entity\SeriesImage;
use App\Entity\SeriesLocalizedName;
use App\Entity\SeriesLocalizedOverview;
use App\Entity\SeriesVideo;
use App\Entity\Settings;
use App\Entity\User;
use App\Entity\UserEpisode;
use App\Entity\UserSeason;
use App\Entity\UserSeries;
use App\Form\AddBackdropType;
use App\Form\SeriesVideoType;
use App\Repository\ContactMessageRepository;
use App\Repository\CountryRepository;
use App\Repository\FilmingLocationRepository;
use App\Repository\NetworkRepository;
use App\Repository\SeriesBroadcastScheduleRepository;
use App\Repository\SeriesImageRepository;
use App\Repository\SeriesLocalizedNameRepository;
use App\Repository\SeriesLocalizedOverviewRepository;
use App\Repository\SeriesRepository;
use App\Repository\SeriesVideoRepository;
use App\Repository\SettingsRepository;
use App\Repository\SourceRepository;
use App\Repository\UserEpisodeRepository;
use App\Repository\UserSeasonRepository;
use App\Repository\UserSeriesRepository;
use Closure;
use DateMalformedStringException;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Psr\Log\LoggerInterface as MonologLogger;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\DependencyInjection\Attribute\AutowireMethodOf;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @method User|null getUser() */
readonly class SeriesService
{
    public function __construct(
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure                           $addFlash,
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure                           $createForm,
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure                           $generateUrl,
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure                           $getParameter,
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure                           $getUser,
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure                           $isGranted,
        private ContactMessageRepository          $contactMessageRepository,
        private CountryRepository                 $countryRepository,
        private DateService                       $dateService,
        private FilmingLocationRepository         $filmingLocationRepository,
        private ImageConfiguration                $imageConfiguration,
        private ImageService                      $imageService,
        private KeywordService                    $keywordService,
        private MonologLogger                     $logger,
        private MailerInterface                   $mailer,
        private NetworkRepository                 $networkRepository,
        private ProviderService                   $providerService,
        private RequestStack                      $requestStack,
        private SeasonService                     $seasonService,
        private SeriesBroadcastScheduleRepository $seriesBroadcastScheduleRepository,
        private SeriesImageRepository             $seriesImageRepository,
        private SeriesLocalizedNameRepository     $seriesLocalizedNameRepository,
        private SeriesLocalizedOverviewRepository $seriesLocalizedOverviewRepository,
        private SeriesRepository                  $seriesRepository,
        private SeriesVideoRepository             $seriesVideoRepository,
        private SettingsRepository                $settingsRepository,
        private SourceRepository                  $sourceRepository,
        private TMDBService                       $tmdbService,
        private TranslatorInterface               $translator,
        private UserEpisodeRepository             $userEpisodeRepository,
        private UserSeasonRepository              $userSeasonRepository,
        private UserSeriesRepository              $userSeriesRepository,
    )
    {
    }

    public function getTv(Series $series, string $country, string $locale): null|array
    {
        $seriesTmdbId = $series->getTmdbId();
        $tv = json_decode($this->tmdbService->getTv($seriesTmdbId, $locale, [
            "changes",
            "aggregate_credits",
            "credits",
            "external_ids",
            "images",
            "keywords",
            "lists",
            "similar",
            "translations",
            "videos",
            "watch/providers",
        ]), true);

        if (key_exists('error', $tv)) {
            $this->logger->error("TMDB TV show not found", ['series_id' => $series->getId(), 'tmdb_id' => $seriesTmdbId]);
            return $tv;
        }

        if (!$tv) {
            return null;
        }
        if ($tv['lists']['total_results'] == 0) {
            // Get with en-US language to get the lists
            $tv['lists'] = json_decode($this->tmdbService->getTvLists($seriesTmdbId), true);
        }
        if ($tv['similar']['total_results'] == 0) {
            // Get with en-US language to get the similar series
            $tv['similar'] = json_decode($this->tmdbService->getTvSimilar($seriesTmdbId), true);
        }
        $posterUrl = $this->imageConfiguration->getUrl('poster_sizes', 5);
        $backdropUrl = $this->imageConfiguration->getUrl('backdrop_sizes', 3);
        $tv['similar']['results'] = $this->getSimilarSeries($tv['similar']['results'], $posterUrl);

        $this->imageService->saveImage("posters", $tv['poster_path'], $posterUrl);
        $this->imageService->saveImage("backdrops", $tv['backdrop_path'], $backdropUrl);

        $tv['overview'] = $this->buildOverview($tv);

        $tv['seasons'] = $this->seasonService->posters($tv['seasons'], $series->getId(), $tv['id'], $posterUrl);
        $tv['additional_overviews'] = $series->getSeriesAdditionalLocaleOverviews($locale);
        $tv['translations'] = $this->getTranslations($tv['translations']['translations'], $country, $locale);
        $tv['localized_name'] = $this->getTvLocalizedName($tv['name'], $tv['translations'], $series, $locale);
        $tv['localized_overviews'] = $series->getLocalizedOverviews($locale);
        $tv['keywords']['results'] = $this->keywordService->saveKeywords($tv['keywords']['results'], 'controller');
        $tv['missing_translations'] = $this->keywordService->keywordsTranslation($tv['keywords']['results'], $locale);
        $tv['networks'] = $this->networks($tv);
        $tv['sources'] = $this->sourceRepository->findAll();
        $tv['last_episode_to_air'] = $this->getEpisodeToAir($tv['last_episode_to_air'], $series);
        $tv['next_episode_to_air'] = $this->getEpisodeToAir($tv['next_episode_to_air'], $series);
        $tv['average_episode_run_time'] = $this->getEpisodeRunTime($tv['episode_run_time']);

        if ($tv['localized_name']) {
            $tv['display_name'] = $tv['localized_name']->getName();
        } elseif ($tv['translations'] && $tv['translations']['data'] && strlen($tv['translations']['data']['name'])) {
            $tv['display_name'] = $tv['translations']['data']['name'];
        } else {
            $tv['display_name'] = $tv['name'];
        }

        $this->keywordService->addKeywords($series, $tv['keywords']['results']);

        return $tv;
    }

    public function getTvMini(int $tmdbId): ?array
    {
        $tv = json_decode($this->tmdbService->getTv($tmdbId, 'fr-FR'), true);

        if (key_exists('error', $tv)) {
            return null;
        }

        if (!$tv) {
            return null;
        }

        return $tv;
    }

    public function handleSerieBackdropForm(User $user, Request $request, Series $series): FormView
    {
        $addBackdropForm = ($this->createForm)(AddBackdropType::class);
        $addBackdropForm->handleRequest($request);
        if ($addBackdropForm->isSubmitted() && $addBackdropForm->isValid()) {
            $data = $addBackdropForm->getData();
            $this->addBackdrop($user, $series, $data['file']);
        }
        return $addBackdropForm->createView();
    }

    public function handleSerieVideoForm(Request $request, Series $series): FormView
    {
        $addVideoForm = ($this->createForm)(SeriesVideoType::class, new SeriesVideo($series, "", ""));
        $addVideoForm->handleRequest($request);
        if ($addVideoForm->isSubmitted() && $addVideoForm->isValid()) {
            $data = $addVideoForm->getData();
            $this->addVideo($data);
        }
        return $addVideoForm->createView();
    }

    private function addBackdrop(User $user, Series $series, UploadedFile $backdropFile): void
    {
        $source = $backdropFile->getPathname();
        $serverPath = '/public/series/backdrops/';
        $iso_639_1 = $user->getPreferredLanguage() ?? null;
        $iso_3166_1 = $user->getCountry() ?? null;
        $destination = ($this->getParameter)('kernel.project_dir') . $serverPath . $backdropFile->getClientOriginalName();
        if (copy($source, $destination)) {
            $seriesImage = new SeriesImage($series, "backdrop", '/' . $backdropFile->getClientOriginalName(), $iso_639_1, $iso_3166_1);
            $this->seriesImageRepository->save($seriesImage, true);
            ($this->addFlash)('success', 'The backdrop has been added.');
        }
    }

    private function addVideo(SeriesVideo $video): void
    {
        $this->seriesVideoRepository->save($video, true);
    }

    public function updateSeries(Series $series, array $tv, array $seriesImages): Series
    {
        $slugger = new AsciiSlugger();
        $series->setUpdates([]);
        if ($tv['name'] != $series->getName()) {
            $series->setName($tv['name']);
            $series->setSlug($slugger->slug($tv['name']));
            $series->addUpdate($this->translator->trans('Name updated'));
        }
        $slug = $slugger->slug($tv['name'])->lower()->toString();
        if ($series->getSlug() != $slug) {
            $series->setSlug($slugger->slug($slug));
            $series->addUpdate($this->translator->trans('Slug updated'));
        }

        if ($tv['original_name'] != $series->getOriginalName()) {
            $series->setOriginalName($tv['original_name']);
            $series->addUpdate($this->translator->trans('Original name updated'));
        }
        if ($tv['first_air_date'] && !$series->getFirstAirDate()) {
            $series->setFirstAirDate($this->dateService->newDateImmutable($tv['first_air_date'], "Europe/Paris", true));
//            $series->setFirstAirDate(new DatePoint($tv['first_air_date']));
            $series->addUpdate($this->translator->trans('First air date updated'));
        }

        if ($tv['overview'] && strlen($tv['overview']) && strcmp($tv['overview'], $series->getOverview())) {
            $series->setOverview($tv['overview']);
            $series->addUpdate($this->translator->trans('Overview updated'));
        }

        if ($tv['status'] != $series->getStatus()) {
            $series->setStatus($tv['status']);
            $series->addUpdate($this->translator->trans('New status') . ' → ' . $this->translator->trans($tv['status']));
        }

        $dbNextEpisodeAirDate = $series->getNextEpisodeAirDate()?->format('Y-m-d');
        if ($tv['next_episode_to_air'] && $tv['next_episode_to_air']['air_date']) {
            $tvNextEpisodeAirDate = $tv['next_episode_to_air']['air_date'];
        } else {
            $tvNextEpisodeAirDate = null;
        }
        if ($tvNextEpisodeAirDate != $dbNextEpisodeAirDate) {
            $nextEpisodeAirDate = $tvNextEpisodeAirDate ? $this->date($tvNextEpisodeAirDate . " 00:00:00") : null;
            $series->setNextEpisodeAirDate($nextEpisodeAirDate);
            $series->addUpdate($this->translator->trans('Next episode air date updated') . ' → ' . $nextEpisodeAirDate?->format('d-m-Y'));
        }

        if (count($seriesImages)) {
            $sizes = ['backdrops' => 3, 'logos' => 5, 'posters' => 5];
            /*$seriesImages = $series->getSeriesImages()->toArray();*/
            foreach ($seriesImages as $seriesImage) {
                $type = $seriesImage->getType();
                $imageConfigType = $type . '_sizes';
                $type .= 's';
                $url = $this->imageConfiguration->getUrl($imageConfigType, $sizes[$type]);
                $this->imageService->saveImage($type, $seriesImage->getImagePath(), $url);
            }

            if (!$this->inImages($tv['poster_path'], $seriesImages)) {
                $this->addSeriesImage($series, $tv['poster_path'], "poster", $this->imageConfiguration->getUrl("poster_sizes", $sizes["posters"]));
            }
            if (!$this->inImages($tv['backdrop_path'], $seriesImages)) {
                $this->addSeriesImage($series, $tv['backdrop_path'], "backdrop", $this->imageConfiguration->getUrl("backdrop_sizes", $sizes["backdrops"]));
            }

            foreach (['backdrops', 'logos', 'posters'] as $type) {
                $dbType = substr($type, 0, -1);
                $imageConfigType = $dbType . '_sizes';
                $url = $this->imageConfiguration->getUrl($imageConfigType, $sizes[$type]);
                foreach ($tv['images'][$type] as $img) {
                    if (!$this->inImages($img['file_path'], $seriesImages)) {
                        $this->addSeriesImage($series, $img['file_path'], $dbType, $url);
                    }
                }
                $tv['images'][$type] = array_map(function ($image) use ($type, $sizes, $imageConfigType) {
                    return '/series/' . $type . $image['file_path'];
                }, $tv['images'][$type]);
            }
        }

        if ($tv['poster_path'] != $series->getPosterPath()) {
            $series->setPosterPath($tv['poster_path']);
            $series->addUpdate($this->translator->trans('Poster updated'));
        }
        if ($tv['backdrop_path'] != $series->getBackdropPath()) {
            $series->setBackdropPath($tv['backdrop_path']);
            $series->addUpdate($this->translator->trans('Backdrop updated'));
        }
        if ($series->getNumberOfSeason() != $tv['number_of_seasons']) {
            $series->setNumberOfSeason($tv['number_of_seasons']);
            $series->setNewSeason(true);
            $series->addUpdate($this->translator->trans('Number of seasons updated'));
        }
        if ($series->getNumberOfEpisode() != $tv['number_of_episodes']) {
            $series->setNumberOfEpisode($tv['number_of_episodes']);
            $series->addUpdate($this->translator->trans('Number of episodes updated'));
        }

        $series->setVisitNumber($series->getVisitNumber() + 1);
        $this->seriesRepository->save($series, true);

        return $series;
    }

    public function inImages(?string $image, array $images): bool
    {
        if (!$image) return true;
        return array_any($images, fn($img) => $img->getimagePath() == $image);
    }

    public function addSeriesImage(Series $series, string $imagePath, string $imageType, string $imageUrl): void
    {
        $seriesImage = new SeriesImage($series, $imageType, $imagePath);
        $this->seriesImageRepository->save($seriesImage, true);
        $this->imageService->saveImage($imageType . "s", $imagePath, $imageUrl);
        $series->addUpdate($this->translator->trans(ucfirst($imageType) . ' added'));
    }

    /**
     * Synchronise les saisons basées sur les premiers épisodes.
     * Compare DB vs TMDB et met à jour si diffs.
     * Méthode silencieuse sauf pour admins.
     *
     * @return array Logs (visibles seulement pour admins)
     * @throws Exception
     */
    public function syncSeasonsFromEpisodesOne(User $user, bool $next7Days = true, ?string $startDate = null, ?string $endDate = null): array
    {
        $episodesOne = $this->userEpisodeRepository->episodesOneOfTheDay($user, $next7Days, $startDate, $endDate);
        $syncResults = [];

        foreach ($episodesOne as $ep) {
            $seriesId = $ep['series_id'];
            $tmdbId = $ep['tmdb_id'];
            $seasonNumber = $ep['season_number'];
            $dbAirDate = $ep['date'];
            $isCustomDate = $ep['is_custom_date'] !== null;

            // Appel TMDB
            $tmdbSeason = json_decode($this->tmdbService->getTvSeason($tmdbId, $seasonNumber, 'fr-FR'), true);
            $tmdbEpisodeCount = $tmdbSeason['episode_count'] ?? 0;
            $tmdbFirstAirDate = $tmdbSeason['episodes'][0]['air_date'] ?? null;

            // Vérifications
            $needsSync = false;
            if ($ep['db_episode_count'] != $tmdbEpisodeCount) {
                $needsSync = true;
                $syncResults[] = "Saison $seasonNumber de série $seriesId : Nombre épisodes diffère (DB: {$ep['db_episode_count']} vs TMDB: $tmdbEpisodeCount)";
            }
            if (!$isCustomDate && $dbAirDate != $tmdbFirstAirDate) {
                $needsSync = true;
                $syncResults[] = "Saison $seasonNumber de série $seriesId : Date diffère sans custom (DB: $dbAirDate vs TMDB: $tmdbFirstAirDate)";
            }

            if ($needsSync) {
                $userSeries = $this->userSeriesRepository->findOneBy(['series' => $seriesId, 'user' => $user]);
                $userEpisodes = $this->userEpisodeRepository->findBy(['userSeries' => $userSeries, 'seasonNumber' => $seasonNumber, 'previousOccurrence' => null]);
                if ($userSeries) {
                    // Sync via votre méthode
                    $this->addSeasonToUser($user, $userSeries, $seasonNumber, $userEpisodes, []);
                    $syncResults[] = "Saison $seasonNumber synchronisée pour série $seriesId";
                }
            }
        }

        // Logs visibles seulement pour admins
        if ($user->isGranted('ROLE_ADMIN')) {
            foreach ($syncResults as $log) {
                $this->logger->info($log);  // Ou addFlash si dans controller
            }
        }

        return $syncResults;  // Retourne pour usage interne (ex. : tests)
    }

    /**
     * Ajoute une série (TMDB id) à la liste de suivi de l'utilisateur.
     * Utilisé par la route app_series_add et par l'api (ajout depuis les champs de recherche).
     *
     * @return array{series: Series, userSeries: UserSeries, alreadyAdded: bool, localizedSlug: ?string, oldSeries: bool}
     */
    public function addSeriesToWatchlist(User $user, int $tmdbId): array
    {
        $date = $this->dateService->newDateImmutable('now', $user->getTimezone() ?: 'Europe/Paris');
        $locale = $user->getPreferredLanguage() ?: 'fr';
        $language = $locale . '-' . ($user->getCountry() ?: 'FR');

        $result = $this->addSeries($tmdbId, $date, $locale, $language);
        $tv = $result['tv'];
        $series = $result['series'];

        $userSeries = $this->userSeriesRepository->findOneBy(['user' => $user, 'series' => $series]);
        $alreadyAdded = $userSeries !== null;
        if (!$alreadyAdded) {
            $userSeries = new UserSeries($user, $series, $date);
            $this->userSeriesRepository->save($userSeries, true);
        }

        foreach ($tv['seasons'] as $season) {
            $this->addSeasonToUser($user, $userSeries, $season['season_number'], [], $season);
        }

        if (!$alreadyAdded) {
            $this->sendMail('New addition', $this->prepareMail($userSeries, $result['localizedName'], $result['localizedOverview']), $userSeries, $result['localizedName'], $result['localizedOverview']);
        }

        $firstAirDate = $tv['first_air_date'] ? $this->dateService->newDateImmutable($tv['first_air_date'], 'Europe/Paris', true) : null;
        $oldSeries = $firstAirDate && $date->format('Y') - $firstAirDate->format('Y') > 2;

        return [
            'series' => $series,
            'userSeries' => $userSeries,
            'alreadyAdded' => $alreadyAdded,
            'localizedSlug' => $result['localizedSlug'],
            'oldSeries' => $oldSeries,
        ];
    }

    public function addSeries(int $id, DateTimeImmutable $date, string $locale, string $language): array
    {
        $series = $this->seriesRepository->findOneBy(['tmdbId' => $id]);

        $slugger = new AsciiSlugger();
        $tv = json_decode($this->tmdbService->getTv($id, $language, ['translations']), true);

        if (!$series) $series = new Series();

        $posterUrl = $this->imageConfiguration->getUrl('poster_sizes', 5);
        $backdropUrl = $this->imageConfiguration->getUrl('backdrop_sizes', 3);
        $this->imageService->saveImage("posters", $tv['poster_path'], $posterUrl);
        $this->imageService->saveImage("backdrops", $tv['backdrop_path'], $backdropUrl);

        $series->setBackdropPath($tv['backdrop_path']);
        $series->setCreatedAt($date);
        $series->setFirstAirDate($tv['first_air_date'] ? $this->dateService->newDateImmutable($tv['first_air_date'], "Europe/Paris", true) : null);
        $series->setName($tv['name']);
        $series->setOriginalName($tv['original_name']);
        $series->setOriginCountry($tv['origin_country']);
        $series->setOverview($tv['overview']);
        $series->setPosterPath($tv['poster_path']);
        $series->setSlug($slugger->slug($tv['name']));
        $series->setStatus($tv['status']);
        $series->setTmdbId($id);
        $series->setUpdatedAt($date);
        $series->setVisitNumber(0);
        $this->seriesRepository->save($series, true);

        $localization = $this->getSeriesLocalization($tv);
        $this->localizeSeries($series, $localization, $locale);

        return [
            'series' => $this->seriesRepository->findOneBy(['tmdbId' => $id]),
            'localizedName' => $localization['localizedName'],
            'localizedSlug' => $localization['localizedSlug'],
            'localizedOverview' => $localization['localizedOverview'],
            'tv' => $tv,
        ];
    }

    public function getSeriesLocalization(array $tv): array
    {
        $localizedName = null;
        $localizedSlug = null;
        $localizedOverview = null;
        $translations = array_find($tv['translations']['translations'], function ($item) {
            return $item['iso_639_1'] == 'en';
        });
        if ($translations) {
            $localizedName = $this->getLatinPart($tv['name']);
            if ($this->hasNoLatinChars($tv['name'])) {
                $localizedName = $translations['data']['name'];
            }
            $localizedOverview = $translations['data']['overview'];
            $localizedSlug = new AsciiSlugger()->slug($localizedName)->lower()->toString();
        }
        return [
            'localizedName' => $localizedName,
            'localizedOverview' => $localizedOverview,
            'localizedSlug' => $localizedSlug,
        ];
    }

    public function prepareMail(UserSeries $userSeries, ?string $localizedName, ?string $localizedOverview): ContactMessage
    {
        $user = $userSeries->getUser();
        $series = $userSeries->getSeries();
        $sln = $series->getLocalizedName($user->getPreferredLanguage() ?: 'fr');

        $message = new ContactMessage();
        $message->setName($user->getUsername());
        $message->setEmail($user->getEmail());
        $message->setSubject('Nouvel ajout par ' . $user->getUsername() . "(" . $user->getId() . ")" . " - " . ($sln ? $sln->getName() : $series->getName()));
        $message->setMessage(
            "IDs : " . $series->getId() . " / " . $userSeries->getId() . "\n\n"
            . "Nom : " . $series->getName() . ($localizedName ? " - " . $localizedName : '') . "\n\n"
            . ($sln ? "Nom localisé : " . $sln->getName() . "\n\n" : "")
            . "Résumé : " . ($localizedOverview ?: $series->getOverview()) . "\n\n"
        );

        return $message;
    }

    public function sendMail(string $title, ContactMessage $message, UserSeries $userSeries, ?string $localizedName = null, ?string $localizedOverview = null): void
    {
        $this->contactMessageRepository->save($message, true);

        $context = $this->getNewSeriesMailContext($userSeries->getUser(), $userSeries->getSeries(), $localizedName, $localizedOverview, $this->getAppUrl(), $userSeries);
        $context['title'] = $title;

        $mail = new TemplatedEmail()
            ->from($message->getEmail())
            ->to('contact@mytvtime.fr')
            ->subject($this->translator->trans('Contact form') . ' - ' . $message->getSubject())
            ->htmlTemplate('emails/new_series.html.twig')
            ->context($context)
            ->locale('fr');
        try {
            $this->mailer->send($mail);
        } catch (TransportExceptionInterface) {
            $this->logger->error("Error sending email (serie {$userSeries->getSeries()->getTmdbId()}) new addition by {$userSeries->getUser()->getUsername()})");
        }
    }

    /**
     * Données du template emails/new_series.html.twig (mail envoyé et aperçu ToolsController::cssMail).
     * Les URLs doivent être absolues pour être affichées par les clients mail.
     */
    public function getNewSeriesMailContext(User $user, Series $series, ?string $localizedName, ?string $localizedOverview, string $appUrl, ?UserSeries $userSeries = null): array
    {
        $appUrl = rtrim($appUrl, '/');
        $posterPath = $series->getPosterPath();
        $backdropPath = $series->getBackdropPath();
        $blurredPoster = $this->imageService->blurPoster($posterPath, 'series', 8);
        $name = $localizedName ?: $series->getName();

        return [
            'title' => 'New addition',
            'user' => [
                'id' => $user->getId(),
                'username' => $user->getUsername(),
                'email' => $user->getEmail(),
            ],
            'series' => [
                'id' => $series->getId(),
                'userSeriesId' => $userSeries?->getId(),
                'name' => $series->getName(),
                'localizedName' => $localizedName,
                'firstAirDate' => $series->getFirstAirDate(),
                'overview' => $series->getOverview(),
                'localizedOverview' => $localizedOverview,
                'backgroundUrl' => $blurredPoster ? $appUrl . '/series/posters_blurred' . $blurredPoster : null,
                'posterUrl' => $posterPath ? $appUrl . '/series/posters' . $posterPath : null,
                'posterAlt' => $name,
                'backdropUrl' => $backdropPath ? $appUrl . '/series/backdrops' . $backdropPath : null,
                'backdropAlt' => $name,
            ],
        ];
    }

    private function getAppUrl(): string
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request) {
            return $request->getSchemeAndHttpHost();
        }
        return $_SERVER['DEFAULT_URI'] ?? $_ENV['DEFAULT_URI'] ?? 'https://mytvtime.fr';
    }

    /**
     * Message flash réservé aux administrateurs (informations techniques de synchronisation).
     */
    public function adminFlash(string $type, string $message): void
    {
        if (($this->getUser)() && ($this->isGranted)('ROLE_ADMIN')) {
            ($this->addFlash)($type, $message);
        }
    }

    /**
     * @throws Exception
     */
    public function addSeasonToUser(User $user, UserSeries $userSeries, int $seasonNumber, array $userEpisodes, array $season): array
    {
        $reloadUserEpisodes = false;
        $series = $userSeries->getSeries();
        $locale = $user->getPreferredLanguage() ?? "fr";
        $language = $locale . "-" . $user->getCountry() ?? $this->getDefaultRegion($locale);
        $tvSeason = json_decode($this->tmdbService->getTvSeason($series->getTmdbId(), $seasonNumber, $language), true);
        $newEpisodeCount = 0;
        if (!$tvSeason) {
            return [0, false];
        }

        $userSeason = $this->userSeasonRepository->findOneBy(['userSeries' => $userSeries, 'seasonNumber' => $seasonNumber]);
        if (!$userSeason) {
            $userSeason = new UserSeason($userSeries, $seasonNumber);
            $this->userSeasonRepository->save($userSeason, true);
        }

        // S'il existe un calendrier de sortie pour la saison (SeriesBroadcastSchedule),
        // il faut l'activer en créant un nouvel élément dans la table user_season_series_broadcast_schedule (userSeason, seriesBroadcastSchedule)
        $sbs = $this->seriesBroadcastScheduleRepository->findOneBy(['series' => $series, 'seasonNumber' => $seasonNumber]);
        if ($sbs) {
            $userSeason->addBroadcastSchedule($sbs);
            $this->userSeasonRepository->save($userSeason, true);
        }

        if (!isset($tvSeason['episodes']) || count($tvSeason['episodes']) == 0) {
            return [0, false];
        }

        $seasonNumber = $tvSeason['season_number'];
        if (key_exists('skip_trim', $season) && $season['season_number'] == $seasonNumber)
            $finaleEpisodeNumber = $season['episode_count'];
        else
            $finaleEpisodeNumber = $this->getFinaleEpisodeNumber($tvSeason);

        $tmdbEpisodeIds = array_column($tvSeason['episodes'], 'id');
        $newEpisodeLabels = [];
        $replacedEpisodeLabels = [];

        foreach ($tvSeason['episodes'] as $episode) {
            $dbUserEpisode = array_find($userEpisodes, fn($e) => $e->getEpisodeId() == $episode['id']);
            if ($dbUserEpisode) {
                // Episode already exists in user's series
                continue;
            }
            $label = sprintf("S%02dE%02d", $seasonNumber, $episode['episode_number']);
            if ($episode['episode_number'] > $finaleEpisodeNumber) {
                $this->adminFlash('warning', "// Skip episode " . $label . " after a finale");
                continue;
            }
            // Épisode recréé par TMDB avec un nouvel id : on met à jour l'épisode existant
            // plutôt que d'en créer un nouveau (pas de doublon, données de l'utilisateur conservées)
            $replacedUserEpisode = $this->userEpisodeRepository->findReplacedUserEpisode($userEpisodes, $seasonNumber, $episode['episode_number'], $tmdbEpisodeIds);
            if ($replacedUserEpisode) {
                $airDate = $episode['air_date'] ? $this->date($episode['air_date'], true) : null;
                $this->userEpisodeRepository->replaceEpisodeId($userSeries, $replacedUserEpisode->getEpisodeId(), $episode['id'], $airDate);
                $replacedEpisodeLabels[] = $label;
                continue;
            }
            $newEpisodeCount += $this->addEpisodeToUser($userSeries, $userSeason, $episode, $seasonNumber);
            $newEpisodeLabels[] = $label;
        }

        if (count($replacedEpisodeLabels)) {
            $this->userEpisodeRepository->flush();
            $reloadUserEpisodes = true;
            $this->adminFlash('info', $this->translator->trans('Episodes replaced by TMDB: %list%', ['%list%' => implode(', ', $replacedEpisodeLabels)]));
        }
        $this->announceNewEpisodes($newEpisodeLabels);

        if ($newEpisodeCount || count($replacedEpisodeLabels)) {
            $this->userEpisodeRepository->flush();
            $ueIds = array_column($this->userEpisodeRepository->getSeasonEpisodeIds($userSeries->getId(), $seasonNumber), 'episode_id');
        } else {
            $ueIds = array_filter($userEpisodes, fn($e) => $e->getSeasonNumber() == $seasonNumber);
            $ueIds = array_map(fn($e) => $e->getEpisodeId(), $ueIds);
//            dd(['user episodes' => $userEpisodes, 'ue ids' => $ueIds]);
        }

        $epIds = $tvSeason['episodes'] ? array_map(fn($e) => $e['id'], $tvSeason['episodes']) : [];
        $removedEpisodeIds = array_values(array_diff($ueIds, $epIds));
        $updatedEpisodeIds = array_values(array_intersect($ueIds, $epIds));
        $removedEpisodeCount = count($removedEpisodeIds);

        if ($removedEpisodeCount) {
            if ($removedEpisodeCount == 1) {
                $this->adminFlash('info', $this->translator->trans('An episode has been removed from the series (%id%)', ['%id%' => $removedEpisodeIds[0]]));
            } else {
                $this->adminFlash('info', $this->translator->trans('%count% episodes have been removed from the series (%list%)', ['%count%' => $removedEpisodeCount, '%list%' => implode(', ', $removedEpisodeIds)]));
            }
            $this->userEpisodeRepository->removeByEpisodeIds($userSeries, $removedEpisodeIds);
            $this->userEpisodeRepository->flush();
            $reloadUserEpisodes = true;
            $saveCount = 0;

            // Get TMDB info for remaining episodes
            foreach ($updatedEpisodeIds as $episodeId) {
                /** @var UserEpisode $dbUserEpisode */
                $dbUserEpisode = array_find($userEpisodes, fn($e) => $e->getEpisodeId() == $episodeId);
                if ($dbUserEpisode) {
                    $episode = array_find($tvSeason['episodes'], fn($e) => $e['id'] == $episodeId);
                    if ($episode) {
                        $airDate = $episode['air_date'] ? $this->date($episode['air_date'], true) : null;
                        $dbUserEpisode->setAirDate($airDate);
                        $dbUserEpisode->setEpisodeNumber($episode['episode_number']);
                        $this->userEpisodeRepository->save($dbUserEpisode);
                        $saveCount++;
                        $this->adminFlash('info', $this->translator->trans('Episode %number% has been updated', ['%number%' => sprintf('S%02dE%02d', $seasonNumber, $episode['episode_number'])]));
                    }
                }
            }

            if ($saveCount) {
                $this->userEpisodeRepository->flush();
            }
        }

        return [$newEpisodeCount, $reloadUserEpisodes];
    }

    /**
     * Annonce à l'utilisateur les nouveaux épisodes ajoutés à sa série.
     *
     * @param string[] $labels ex. : ['S02E05', 'S02E06']
     */
    public function announceNewEpisodes(array $labels): void
    {
        $count = count($labels);
        if (!$count) {
            return;
        }
        $message = $count == 1
            ? $this->translator->trans('New episode available: %list%', ['%list%' => $labels[0]])
            : $this->translator->trans('%count% new episodes available: %list%', ['%count%' => $count, '%list%' => implode(', ', $labels)]);
        ($this->addFlash)('success', $message);
    }

    public function checkUserSeasons(array $userEpisodes): void
    {
        $userSeries = array_first($userEpisodes)->getUserSeries();
        $series = $userSeries->getSeries();
        // Get list of season from episode's season number
        $seasonNumbers = array_map(fn($episode) => $episode->getSeasonNumber(), $userEpisodes)
                |> array_unique(...)
                |> array_values(...);
        foreach ($seasonNumbers as $seasonNumber) {
            $userSeason = $this->userSeasonRepository->findOneBy(['userSeries' => $userSeries, 'seasonNumber' => $seasonNumber]);
            if (!$userSeason) {
                $userSeason = new UserSeason($userSeries, $seasonNumber);
                $this->userSeasonRepository->save($userSeason, true);
                // Get user episodes for this season
                $userEpisodesForSeason = array_filter($userEpisodes, fn($episode) => $episode->getSeasonNumber() === $seasonNumber);
                // Add user episodes to user season
                foreach ($userEpisodesForSeason as $userEpisode) {
                    $userSeason->addUserEpisode($userEpisode);
                }
                // Look for series broadcast schedules (by series id and season number)
                $seriesBroadcastSchedules = $this->seriesBroadcastScheduleRepository->findBy(['series' => $series, 'seasonNumber' => $seasonNumber]);
                foreach ($seriesBroadcastSchedules as $seriesBroadcastSchedule) {
                    $userSeason->addBroadcastSchedule($seriesBroadcastSchedule);
                }
                $this->userSeasonRepository->save($userSeason, true);
            }
        }
    }

    public function removeUserEpisodes(UserSeries $userSeries, int $seasonNumber): void
    {
        if (!$this->userEpisodeRepository->removeSeason($userSeries, $seasonNumber)) {
            ($this->addFlash)('error', $this->translator->trans('Failed to remove season %number% from user series', ['%number%' => $seasonNumber]));
            return;
        }
        $this->userEpisodeRepository->flush();
    }

    public function getFinaleEpisodeNumber(array $tvSeason): int
    {
        $finaleEpisodeNumber = count($tvSeason['episodes']);
        foreach ($tvSeason['episodes'] as $episode) {
            if (key_exists("episode_type", $episode)) {
                if ($episode['episode_type'] == "finale") {
                    return $episode['episode_number'];
                }
            }
        }
        return $finaleEpisodeNumber;
    }

    /*public function seriesInfos(int $tvId, array $seasons): array
    {
        $seriesInfos = $this->settingsRepository->findOneBy(['name' => 'series_infos_' . $tvId]);
        if (!$seriesInfos) {
            return $seasons;
        }
        $data = $seriesInfos->getData();
        $items = $data['items'];
        foreach ($items as $item) {
            $type = $item['type'];
            $value = $item['value'];
            switch ($type) {
                case 'season_episode_count':
                    $seasonNumber = $value['season_number'];
                    $seasons[$seasonNumber - 1]['skip_trim'] = true;
                    $seasons[$seasonNumber - 1]['episode_count'] = $value['value'];
                    break;
            }
        }
        ($this->addFlash)('success', 'Series infos updated');
        return $seasons;
    }*/

    public function cacheSeasonPoster(?string $seasonPosterPath, Series $series): ?string
    {
        if (!$seasonPosterPath) {
            return $series->getPosterPath();
        }
        $seriesImages = $series->getSeriesImages()->toArray();

        if (!$this->inImages($seasonPosterPath, $seriesImages)) {
            $this->addSeriesImage($series, $seasonPosterPath, 'poster', $this->imageConfiguration->getUrl('poster_sizes', 5));
        }

        return $seasonPosterPath;
    }

    public function getDefaultRegion(string $locale): string
    {
        // $locale: 'fr|en|ko'
        return match ($locale) {
            'en' => 'US',
            'ko' => 'KR',
            default => 'FR',
        };
    }

    public function addEpisodeToUser(UserSeries $userSeries, UserSeason $userSeason, array $episode, int $seasonNumber): int
    {
        $userEpisode = new UserEpisode($userSeries, $episode['id'], $seasonNumber, $episode['episode_number'], null);
        $userEpisode->setUserSeason($userSeason);
        $airDate = $episode['air_date'] ? $this->date($episode['air_date'], true) : null;
        $userEpisode->setAirDate($airDate);
        $this->userEpisodeRepository->save($userEpisode, true);
        if ($seasonNumber == 0) {
            return 1;
        }
        // Épisode suivant nul ou spécial → premier épisode régulier non vu
        $nextUserEpisode = $this->userEpisodeRepository->updateNextUserEpisodeIfNeeded($userSeries);
        if ($nextUserEpisode) {
            ($this->addFlash)('info', $this->translator->trans('Next episode to watch is %episode%', ['%episode%' => sprintf('S%02dE%02d', $nextUserEpisode->getSeasonNumber(), $nextUserEpisode->getEpisodeNumber())]));
        }
        return 1;
    }

    public function localizeSeries(Series $series, array $localization, string $locale): void
    {
        $localizedName = $localization['localizedName'];
        $localizedOverview = $localization['localizedOverview'];
        $localizedSlug = $localization['localizedSlug'];
        if ($localizedName && !$series->getLocalizedName($locale)) {
            $newLocalizedName = new SeriesLocalizedName($series, $localizedName, $localizedSlug, $locale);
            $this->seriesLocalizedNameRepository->save($newLocalizedName, true);
        }
        if ($localizedOverview && !$series->getLocalizedOverview($locale)) {
            $newLocalizedOverview = new SeriesLocalizedOverview($series, $localizedOverview, $locale);
            $this->seriesLocalizedOverviewRepository->save($newLocalizedOverview, true);
        }
    }

    public function seasonsPosterPath(array $seasons): array
    {
        $posterUrl = $this->imageConfiguration->getUrl('poster_sizes', 5);
        return array_map(function ($season) use ($posterUrl) {
            $season['poster_path'] = $season['poster_path'] ? $posterUrl . $season['poster_path'] : null;
            return $season;
        }, $seasons);
    }

    public function getTranslations(array $translations, string $country, string $locale): ?array
    {
        $translation = null;

        foreach ($translations as $t) {
            if ($t['iso_3166_1'] == $country && $t['iso_639_1'] == $locale) {
                $translation = $t;
                break;
            }
        }
        if ($translation == null) {
            foreach ($translations as $t) {
                if ($t['iso_3166_1'] == $country) {
                    $translation = $t;
                    break;
                }
            }
        }
        if ($translation == null) {
            foreach ($translations as $t) {
                if ($t['iso_639_1'] == $locale) {
                    $translation = $t;
                    break;
                }
            }
        }
        // get en-Us if null
        if ($translation == null) {
            foreach ($translations as $t) {
                if ($t['iso_3166_1'] == 'US' && $t['iso_639_1'] == 'en') {
                    $translation = $t;
                    break;
                }
            }
        }
        return $translation;
    }

    /**
     * @throws Exception
     */
    public function getUserSeriesAround(int $userId, int $userSeriesId, string $locale): array
    {
        $seriesAround = $this->userSeriesRepository->getUserSeriesAround($userId, $userSeriesId, $locale);

        $previousSeries = null;
        $nextSeries = null;
        if (count($seriesAround) == 2) {
            $previousSeries = $seriesAround[0];
            $nextSeries = $seriesAround[1];
        }
        if (count($seriesAround) == 1 and $seriesAround[0]['us_id'] < $userSeriesId) {
            $previousSeries = $seriesAround[0];
            $nextSeries = $this->userSeriesRepository->getFirstUserSeries($userId, $locale);
        }
        if (count($seriesAround) == 1 and $seriesAround[0]['us_id'] > $userSeriesId) {
            $previousSeries = $this->userSeriesRepository->getLastUserSeries($userId, $locale);
            $nextSeries = $seriesAround[0];
        }
        return [
            'previous' => $previousSeries,
            'next' => $nextSeries,
        ];
    }

    /**
     * @throws Exception
     */
    public function getSeriesAround(int $id, string $locale): array
    {
        $seriesAround = $this->seriesRepository->getSeriesAround($id, $locale);
        $previousSeries = null;
        $nextSeries = null;
        if (count($seriesAround) == 2) {
            $previousSeries = $seriesAround[0];
            $nextSeries = $seriesAround[1];
        }
        if (count($seriesAround) == 1 and $seriesAround[0]['id'] < $id) {
            $previousSeries = $seriesAround[0];
            $nextSeries = $this->seriesRepository->getFirstSeries($locale);
        }
        if (count($seriesAround) == 1 and $seriesAround[0]['id'] > $id) {
            $previousSeries = $this->seriesRepository->getLastSeries($locale);
            $nextSeries = $seriesAround[0];
        }
        return [
            'previous' => $previousSeries,
            'next' => $nextSeries,
        ];
    }

    public function getSimilarSeries(array $tvSimilarResults, string $posterUrl): array
    {
        return array_map(function ($s) use ($posterUrl) {
            $s['poster_path'] = $s['poster_path'] ? $posterUrl . $s['poster_path'] : null;
            $s['tmdb'] = true;
            $s['slug'] = new AsciiSlugger()->slug($s['name']);
            return $s;
        }, $tvSimilarResults);
    }

    public function getSeriesShowTranslations(): array
    {
        return [
            "and" => $this->translator->trans('and'),
            'Add to favorites' => $this->translator->trans('Add to favorites'),
            'Add' => $this->translator->trans('Add'),
            'Additional overviews' => $this->translator->trans('Additional overviews'),
            'After tomorrow' => $this->translator->trans('After tomorrow'),
            'Available' => $this->translator->trans('Available'),
            'Delete' => $this->translator->trans('Delete'),
            'Edit' => $this->translator->trans('Edit'),
            'Ended' => $this->translator->trans('Ended'),
            'Localized overviews' => $this->translator->trans('Localized overviews'),
            'No backdrop' => $this->translator->trans('No backdrop'),
            'No logo' => $this->translator->trans('No logo'),
            'No poster' => $this->translator->trans('No poster'),
            'Not a valid file type. Update your selection' => $this->translator->trans('Not a valid file type. Update your selection'),
            'Now' => $this->translator->trans('Now'),
            'One backdrop' => $this->translator->trans('One backdrop'),
            'One logo' => $this->translator->trans('One logo'),
            'One poster' => $this->translator->trans('One poster'),
            'Remove from favorites' => $this->translator->trans('Remove from favorites'),
            'Season completed' => $this->translator->trans('Season completed'),
            'Since' => $this->translator->trans('Since'),
            'That\'s all!' => $this->translator->trans('That\'s all!'),
            'This field is required' => $this->translator->trans('This field is required'),
            'To be continued' => $this->translator->trans('To be continued'),
            'Today' => $this->translator->trans('Today'),
            'Tomorrow' => $this->translator->trans('Tomorrow'),
            'Up to date' => $this->translator->trans('Up to date'),
            'Update' => $this->translator->trans('Update'),
            'Watch on' => $this->translator->trans('Watch on'),
            'Watch season' => $this->translator->trans('Watch season'),
            'Watch specials' => $this->translator->trans('Watch specials'),
            'Watch' => $this->translator->trans('Watch'),
            'available' => $this->translator->trans('available'),
            'backdrops' => $this->translator->trans('backdrops'),
            'day' => $this->translator->trans('day'),
            'days' => $this->translator->trans('days'),
            'logos' => $this->translator->trans('logos'),
            'months' => $this->translator->trans('months'),
            'month' => $this->translator->trans('month'),
            'on' => $this->translator->trans('on'),
            'posters' => $this->translator->trans('posters'),
            'season' => $this->translator->trans('season.number'),
            'since' => $this->translator->trans('since'),
            'special episode' => $this->translator->trans('special.episode'),
            'special episodes' => $this->translator->trans('special.episodes'),
            'special.episodes' => $this->translator->trans('special.episodes'),
            'years' => $this->translator->trans('years'),
            'year' => $this->translator->trans('year'),
        ];
    }

    public function getSeasonShowTranslations(): array
    {
        return [
            'Add a comment' => $this->translator->trans('Add a comment'),
            'Add a comment or reply to it for the episode' => $this->translator->trans('Add a comment or reply to it for the episode'),
            'Add answer' => $this->translator->trans('Add answer'),
            'Add images' => $this->translator->trans('Add images'),
            'Add to favorites' => $this->translator->trans('Add to favorites'),
            'Add' => $this->translator->trans('Add'),
            'Additional overviews' => $this->translator->trans('Additional overviews'),
            'After tomorrow' => $this->translator->trans('After tomorrow'),
            'Available' => $this->translator->trans('Available'),
            'Delete' => $this->translator->trans('Delete'),
            'Desktop' => $this->translator->trans('Desktop'),
            'Edit' => $this->translator->trans('Edit'),
            'Ended' => $this->translator->trans('Ended'),
            'Laptop' => $this->translator->trans('Laptop'),
            'Localized overviews' => $this->translator->trans('Localized overviews'),
            'Mobile' => $this->translator->trans('Mobile'),
            'No votes' => $this->translator->trans('No votes'),
            'Not a valid file type. Update your selection' => $this->translator->trans('Not a valid file type. Update your selection'),
            'Now' => $this->translator->trans('Now'),
            'Remove from favorites' => $this->translator->trans('Remove from favorites'),
            'Search' => $this->translator->trans('Search'),
            'Season completed' => $this->translator->trans('Season completed'),
            'Send your comment' => $this->translator->trans('Send your comment'),
            'Since' => $this->translator->trans('Since'),
            'Tablet' => $this->translator->trans('Tablet'),
            'Television' => $this->translator->trans('Television'),
            'That\'s all!' => $this->translator->trans('That\'s all!'),
            'This field is required' => $this->translator->trans('This field is required'),
            'To be continued' => $this->translator->trans('To be continued'),
            'Today' => $this->translator->trans('Today'),
            'Tomorrow' => $this->translator->trans('Tomorrow'),
            'Up to date' => $this->translator->trans('Up to date'),
            'Update' => $this->translator->trans('Update'),
            'Watch on' => $this->translator->trans('Watch on'),
            'add' => $this->translator->trans('Add'),
            'additional' => $this->translator->trans('No overview'),
            "and" => $this->translator->trans('and'),
            'available' => $this->translator->trans('available'),
            'click' => $this->translator->trans('Click here to add an image'),
            'copied' => $this->translator->trans('The link has been copied to your clipboard'),
            'day' => $this->translator->trans('day'),
            'days' => $this->translator->trans('days'),
            'device' => $this->translator->trans('Choose a device'),
            'hour' => $this->translator->trans('hour'),
            'hours' => $this->translator->trans('hours'),
            'loading' => $this->translator->trans('Loading filming locations…'),
            'markAsWatched' => $this->translator->trans('Mark this episode as seen'),
            'minute' => $this->translator->trans('minute'),
            'minutes' => $this->translator->trans('minutes'),
            'now' => $this->translator->trans('Now'),
            'paste' => $this->translator->trans('Paste your image here (green)'),
            'poiToggler' => $this->translator->trans('Points of Interest toggle display'),
            'provider' => $this->translator->trans('Choose a provider'),
            'rating' => $this->translator->trans('Give a rating'),
            'second' => $this->translator->trans('second'),
            'seconds' => $this->translator->trans('seconds'),
            'since' => $this->translator->trans('since'),
        ];
    }

    public function getEpisodeShowTranslations(): array
    {
        return [
            'Add' => $this->translator->trans('Add'),
            'Add answer' => $this->translator->trans('Add answer'),
            'Add images' => $this->translator->trans('Add images'),
            'Back to the season' => $this->translator->trans('Back to the season'),
            'Desktop' => $this->translator->trans('Desktop'),
            'Laptop' => $this->translator->trans('Laptop'),
            'Mobile' => $this->translator->trans('Mobile'),
            'Not a valid file type. Update your selection' => $this->translator->trans('Not a valid file type. Update your selection'),
            'Send your comment' => $this->translator->trans('Send your comment'),
            'Tablet' => $this->translator->trans('Tablet'),
            'Television' => $this->translator->trans('Television'),
            'This field is required' => $this->translator->trans('This field is required'),
            'Update' => $this->translator->trans('Update'),
            'hour' => $this->translator->trans('hour'),
            'hours' => $this->translator->trans('hours'),
            'minute' => $this->translator->trans('minute'),
            'minutes' => $this->translator->trans('minutes'),
            'now' => $this->translator->trans('Now'),
            'rating' => $this->translator->trans('Give a rating'),
            'second' => $this->translator->trans('second'),
            'seconds' => $this->translator->trans('seconds'),
        ];
    }

    public function getSeriesVideoList(Series $series): array
    {
        return array_map(function ($v) {
            $vArr['title'] = $v->getTitle();
            $link = $v->getLink();
            if (strlen($link) === 11) {
                $vArr['link'] = 'https://www.youtube.com/embed/' . $link;
                $vArr['iframe'] = true;
            } else {
                $vArr['link'] = $link;
                $vArr['iframe'] = false;
            }
            return $vArr;
        }, $series->getSeriesVideos()->toArray());
    }

    public function isVideoListFolded(int $videoCount, User $user): bool
    {
        if ($videoCount) {
            $settings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'series_video_list_folded']);
            if (!$settings) {
                $settings = new Settings($user, 'series_video_list_folded', ['folded' => true]);
                $this->settingsRepository->save($settings, true);
            }
            return $settings->getData()['folded'];
        }
        return true;
    }

    public function getTvLocalizedName(string $name, array $translations, Series $series, string $locale): ?SeriesLocalizedName
    {
        $newLocalizedName = $series->getLocalizedName($locale);

        if (!$newLocalizedName && $translations && $name != $translations['data']['name']) {
            if (strlen($translations['data']['name'])) {
                $slugger = new AsciiSlugger();
                $slug = $slugger->slug($translations['data']['name'])->lower()->toString();
                $newLocalizedName = new SeriesLocalizedName($series, $translations['data']['name'], $slug, $locale);
                $this->seriesLocalizedNameRepository->save($newLocalizedName, true);
                ($this->addFlash)('success', 'The series name “' . $newLocalizedName->getName() . '” has been added to the database.');
            }
        }
        return $newLocalizedName;
    }

    public function hasNoLatinChars(?string $value): bool
    {
        if ($value === null || $value === '') {
            return true; // à ajuster selon ton besoin (vide = "pas de latin")
        }

        return preg_match('/\p{Latin}/u', $value) !== 1;
    }

    public function getLatinPart(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        return preg_replace('/[^a-zA-Z0-9\s]/', '', $value);
    }

    public function getEpisodeToAir(?array $ep, Series $series): ?array
    {
        if (!$ep) return null;

        $ep['still_path'] = $ep['still_path'] ? $this->imageConfiguration->getUrl('still_sizes', 2) . $ep['still_path'] : null;
        $ep['url'] = ($this->generateUrl)('app_tv_season', [
                'id' => $series->getId(),
                'slug' => $series->getSlug(),
                'seasonNumber' => $ep['season_number'],
            ]) . "#episode-" . $ep['season_number'] . '-' . $ep['episode_number'];

        return $ep;
    }

    public function getEpisodeRuntime(array $episodeRuntimeArray): int
    {
        $c = count($episodeRuntimeArray);
        return $c ? array_reduce($episodeRuntimeArray, function ($carry, $item) {
                return $carry + $item;
            }, 0) / $c : 0;
    }

    public function networks(array $tv): array
    {
        if (!count($tv['networks'])) return [];

        $logoUrl = $this->imageConfiguration->getUrl('logo_sizes', 5);
        $ids = array_column($tv['networks'], 'id');
        $networkDbs = $this->networkRepository->findBy(['networkId' => $ids]);

        $now = $this->now();

        foreach ($tv['networks'] as $tvNetwork) {
            $id = $tvNetwork['id'];
            /** @var Network $networkDb */
            $arr = array_filter($networkDbs, fn($n) => $n->getNetworkId() == $id);//$this->networkRepository->findOneBy(['networkId' => $id]);
            $networkDb = array_values($arr)[0] ?? null;

            if (!$networkDb) {
                $tmdbNetwork = json_decode($this->tmdbService->getNetworkDetails($id), true);

                if (!$tmdbNetwork) {
                    ($this->addFlash)('error', $this->translator->trans('network.not_found') . ' → ' . $tvNetwork['name'] . ' (ID: ' . $id . ')');
                    continue;
                }
                $networkDb = new Network($tmdbNetwork['headquarters'], $tmdbNetwork['logo_path'], $tmdbNetwork['name'], $id, $tmdbNetwork['origin_country'], $now);
                $networkDb->setHeadquarters($tmdbNetwork['headquarters']);
                $networkDb->setHomepage($tmdbNetwork['homepage']);
                $this->networkRepository->save($networkDb);
                ($this->addFlash)('success', $this->translator->trans('network.added') . ' → ' . $networkDb->getName());
            } else {
                $isUpdateNeed = false;
                if (!$networkDb->getUpdatedAt()) {
                    $isUpdateNeed = true;
                } else {
                    $diff = $networkDb->getUpdatedAt()->diff($now);
                    if ($diff->days > 30) {
                        $isUpdateNeed = true;
                    }
                }
                if ($isUpdateNeed) {
                    $tmdbNetwork = json_decode($this->tmdbService->getNetworkDetails($networkDb->getNetworkId()), true);

                    if (!$tmdbNetwork) {
                        ($this->addFlash)('error', $this->translator->trans('network.not_found') . ' → ' . $networkDb->getName() . ' (ID: ' . $networkDb->getNetworkId() . ')');
                        continue;
                    }
                    $networkDb->setHeadquarters($tmdbNetwork['headquarters']);
                    $networkDb->setHomepage($tmdbNetwork['homepage']);
                    $networkDb->setLogoPath($tmdbNetwork['logo_path']);
                    $networkDb->setName($tmdbNetwork['name'] ?? 'The name was null');
                    $networkDb->setOriginCountry($tmdbNetwork['origin_country']);
                    $networkDb->setUpdatedAt($now);
                    $this->networkRepository->save($networkDb);
                    ($this->addFlash)('success', $this->translator->trans('network.updated') . ' → ' . $networkDb->getName());
                }
            }
        }

//        $dbNetworks = $this->networkRepository->findBy(['networkId' => $ids]);
        return array_map(function ($network) use ($logoUrl, $networkDbs) {
            $network['logo_path'] = $network['logo_path'] ? $logoUrl . $network['logo_path'] : null; // w92
            $dbNetwork = array_values(array_filter($networkDbs, fn($n) => $n->getNetworkId() == $network['id']))[0] ?? null;
            if ($dbNetwork) {
                $network['headquarters'] = $dbNetwork->getHeadquarters();
                $network['homepage'] = $dbNetwork->getHomepage();
            } else {
                $network['headquarters'] = null;
                $network['homepage'] = null;
            }
            return $network;
        }, $tv['networks']);
    }

    public function getUserVotes(array $tvSeasons, array $userEpisodes): array
    {
        $userVotes = [];
        foreach ($userEpisodes as $ue) {
            $userVotes[$ue->getSeasonNumber()]['ues'][] = $ue;
            $userVotes[$ue->getSeasonNumber()]['avs'][] = 0;
        }
        foreach ($tvSeasons as $season) {
            if (key_exists('vote_average', $season)) {
                $userVotes[$season['season_number']]['avs'] = array_fill(0, $season['episode_count'], $season['vote_average']);
            } else {
                $userVotes[$season['season_number']]['avs'] = array_fill(0, $season['episode_count'], 0);
            }
            if (!key_exists('ues', $userVotes[$season['season_number']])) {
                $userVotes[$season['season_number']]['ues'] = $season['episode_count'] ? [] : array_fill(0, $season['episode_count'], null);
            }
        }
        return $userVotes;
    }

    public function alternateSchedules(array $tvSeasons, Series $series, array $userEpisodes): array
    {
        $alternateSchedules = array_map(/**
         * @throws Exception
         */ function ($s) use ($tvSeasons, $userEpisodes) {
            // Ajouter la "user" séries pour les épisodes vus
            return $this->getAlternateSchedule($s, $tvSeasons, array_filter($userEpisodes, function ($ue) use ($s) {
                return $ue->getSeasonNumber() == $s->getSeasonNumber();
            }));
        }, $series->getSeriesBroadcastSchedules()->toArray());
        foreach ($alternateSchedules as &$s) {
            $s['airDays'] = array_map(function ($day) use ($s, $series) {
                $day['url'] = ($this->generateUrl)('app_tv_season', [
                        'id' => $series->getId(),
                        'slug' => $series->getSlug(),
                        'seasonNumber' => $s['seasonNumber'],
                    ]) . "#episode-" . $s['seasonNumber'] . '-' . $day['episodeNumber'];
                return $day;
            }, $s['airDays']);
        }
        return $alternateSchedules;
    }

    /**
     * @throws Exception
     */
    public function getAlternateSchedule(SeriesBroadcastSchedule $schedule, array $tvSeasons, array $userEpisodes): array
    {
        $seasonNumber = $schedule->getSeasonNumber();
        if (empty($userEpisodes)) {
            return ['override' => false, 'seasonNumber' => $seasonNumber, 'multiPart' => false, 'seasonPart' => 0, 'airDays' => []];
        }
        $ue = array_first($userEpisodes);
        $userSeason = $ue->getUserSeason();
        $isScheduleActive = $this->userSeasonRepository->isScheduleActive($userSeason, $schedule);
        $errorArr = ['override' => false, 'seasonNumber' => 0, 'multiPart' => false, 'seasonPart' => 0, 'airDays' => []];
        $now = $this->now();
        $override = $schedule->isOverride();
        $multiPart = $schedule->isMultiPart();
        $seasonPart = $schedule->getSeasonPart();

        if (!count($tvSeasons)) {
            $dayArr = [];
            $episodeNumber = 1;
            $airAt = $schedule->getAirAt();
            foreach ($userEpisodes as $userEpisode) {
                $ue = $userEpisode;
                $date = $ue->getAirDate()->setTime($airAt->format('H'), $airAt->format('i'));
                $dayArr[] = ['date' => $date, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $episodeNumber), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $episodeNumber), 'future' => $now < $date];
                $episodeNumber++;
            }
            return ['override' => false, 'seasonNumber' => $seasonNumber, 'multiPart' => false, 'seasonPart' => 0, 'airDays' => $dayArr];
        }
        /*if (!$seasonNumber) {
            return $errorArr;
        }*/
        $frequency = $schedule->getFrequency();
        $firstAirDate = $schedule->getFirstAirDate();
        $airAt = $schedule->getAirAt();
        $daysOfWeek = $schedule->getDaysOfWeek();
        $providerId = $schedule->getProviderId();

        if ($schedule->isMultiPart()) {
            $firstEpisode = $schedule->getSeasonPartFirstEpisode();
            $episodeCount = $schedule->getSeasonPartEpisodeCount();
            $lastEpisode = $firstEpisode + $episodeCount - 1;
        } else {
            $firstEpisode = 1;
            $season = array_find($tvSeasons, fn($season) => $season['season_number'] === $seasonNumber);
            $episodeCount = $season['episode_count'];
            $lastEpisode = $episodeCount;
        }
        // Frequency values:
        //  1 - All at once
        //  2 - Daily
        //  3 - Weekly, one at a time
        //  4 - Weekly, two at a time
        //  5 - Weekly, three at a time
        // 11 - Weekly, four at a time
        //  6 - Weekly, two, then one
        //  7 - Weekly, three, then one
        // 13 - Weekly, three, then two
        //  8 - Weekly, four, then one
        //  9 - Weekly, four, then two
        // 10 - Weekly, selected days
        // 12 - Selected days, then weekly, one at a time

        $firstAirDate = $firstAirDate->setTime($airAt->format('H'), $airAt->format('i'));
        $date = $firstAirDate;
        $dayArr = [];
        switch ($frequency) {
            case 1: // All at once
                for ($i = $firstEpisode; $i <= $lastEpisode; $i++) {
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                }
                break;
            case 2: //
                $n = array_reduce($daysOfWeek, function ($carry, $day) {
                    return $carry + $day;
                }, 0);
                if ($n) {
                    // day of week of first air date
                    $firstAirDayOfWeek = intval($firstAirDate->format('w'));
                    $weekNumber = 0;
                    $episodeIndex = $firstEpisode;
                    /*$this->addFlash('success',
                        'date: ' . $firstAirDate->format('Y-m-d')
                        . ' firstAirDayOfWeek: ' . $firstAirDayOfWeek
                        . ' daysOfWeek: ' . implode(',', $daysOfWeek),
                    );*/
                    while ($episodeIndex <= $lastEpisode) {
                        /*$this->addFlash('success', 'weekNumber: ' . $weekNumber);*/
                        for ($i = 0; $i < 7 && $episodeIndex <= $lastEpisode; $i++) {
                            for ($j = 0; $j < $daysOfWeek[$i] && $episodeIndex <= $lastEpisode; $j++) {
                                $date = $this->dateModify($firstAirDate, '+' . (($i - $firstAirDayOfWeek + 7) % 7) . ' days');
                                $date = $this->dateModify($date, "+$weekNumber week");
                                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $episodeIndex), 'episodeNumber' => $episodeIndex, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $episodeIndex), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $episodeIndex), 'future' => $now < $date];
                                $episodeIndex++;
                                /*$this->addFlash('success', 'episode index: ' . $episodeIndex);*/
                            }
                        }
                        $weekNumber++;
                    }
                } else {
                    for ($i = $firstEpisode; $i <= $lastEpisode; $i++) {
                        $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                        $date = $this->dateModify($date, '+1 day');
                    }
                }
                break;
            case 3: // Weekly, one at a time
                for ($i = $firstEpisode; $i <= $lastEpisode; $i++) {
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                    $date = $this->dateModify($date, '+1 week');
                }
                break;
            case 4: // Weekly, two at a time
                for ($i = $firstEpisode; $i <= $lastEpisode; $i += 2) {
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i + 1), 'episodeNumber' => $i + 1, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i + 1), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i + 1), 'future' => $now < $date];
                    $date = $this->dateModify($date, '+1 week');
                }
                break;
            case 5: // Weekly, three at a time
                for ($i = $firstEpisode; $i <= $lastEpisode; $i += 3) {
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i + 1), 'episodeNumber' => $i + 1, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i + 1), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i + 1), 'future' => $now < $date];
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i + 2), 'episodeNumber' => $i + 2, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i + 2), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i + 2), 'future' => $now < $date];
                    $date = $this->dateModify($date, '+1 week');
                }
                break;
            case 11: // Weekly, four at a time
                for ($i = $firstEpisode; $i <= $lastEpisode; $i += 4) {
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i + 1), 'episodeNumber' => $i + 1, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i + 1), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i + 1), 'future' => $now < $date];
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i + 2), 'episodeNumber' => $i + 2, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i + 2), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i + 2), 'future' => $now < $date];
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i + 3), 'episodeNumber' => $i + 3, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i + 3), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i + 3), 'future' => $now < $date];
                    $date = $this->dateModify($date, '+1 week');
                }
                break;
            case 6: // Weekly, two, then one
                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $firstEpisode), 'episodeNumber' => $firstEpisode, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $firstEpisode), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $firstEpisode), 'future' => $now < $date];
                for ($i = $firstEpisode + 1; $i <= $lastEpisode; $i++) {
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                    $date = $this->dateModify($date, '+1 week');
                }
                break;
            case 7: // Weekly, three, then one
                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $firstEpisode), 'episodeNumber' => $firstEpisode, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $firstEpisode), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $firstEpisode), 'future' => $now < $date];
                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $firstEpisode + 1), 'episodeNumber' => $firstEpisode + 1, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $firstEpisode + 1), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $firstEpisode + 1), 'future' => $now < $date];
                for ($i = $firstEpisode + 2; $i <= $lastEpisode; $i++) {
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                    $date = $this->dateModify($date, '+1 week');
                }
                break;
            case 13: // 3, then 2
                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $firstEpisode), 'episodeNumber' => $firstEpisode, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $firstEpisode), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $firstEpisode), 'future' => $now < $date];
                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $firstEpisode + 1), 'episodeNumber' => $firstEpisode + 1, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $firstEpisode + 1), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $firstEpisode + 1), 'future' => $now < $date];
                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $firstEpisode + 2), 'episodeNumber' => $firstEpisode + 2, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $firstEpisode + 2), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $firstEpisode + 2), 'future' => $now < $date];
                $date = $this->dateModify($date, '+1 week');
                for ($i = $firstEpisode + 3; $i <= $lastEpisode; $i += 2) {
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                    if ($i + 1 <= $lastEpisode) {
                        $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i + 1), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i + 1), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i + 1), 'future' => $now < $date];
                    }
                    $date = $this->dateModify($date, '+1 week');
                }
                break;
            case 8: // 4, then 1
                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $firstEpisode), 'episodeNumber' => $firstEpisode, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $firstEpisode), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $firstEpisode), 'future' => $now < $date];
                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $firstEpisode + 1), 'episodeNumber' => $firstEpisode + 1, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $firstEpisode + 1), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $firstEpisode + 1), 'future' => $now < $date];
                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $firstEpisode + 2), 'episodeNumber' => $firstEpisode + 2, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $firstEpisode + 2), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $firstEpisode + 2), 'future' => $now < $date];
                for ($i = $firstEpisode + 3; $i <= $lastEpisode; $i++) {
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                    $date = $this->dateModify($date, '+1 week');
                }
                break;
            case 9: // 4, then 2
                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $firstEpisode), 'episodeNumber' => $firstEpisode, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $firstEpisode), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $firstEpisode), 'future' => $now < $date];
                $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $firstEpisode + 1), 'episodeNumber' => $firstEpisode + 1, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $firstEpisode + 1), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $firstEpisode + 1), 'future' => $now < $date];
                for ($i = $firstEpisode + 2; $i <= $lastEpisode; $i += 2) {
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                    if ($i + 1 <= $lastEpisode) {
                        $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i + 1), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i + 1), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i + 1), 'future' => $now < $date];
                    }
                    $date = $this->dateModify($date, '+1 week');
                }
                break;
            case 10:
                $firstDayOfWeek = intval($date->format('w'));
                $selectedDayCount = array_reduce($daysOfWeek, function ($carry, $day) {
                    return $carry + ($day > 0);
                }, 0);
                $selectedEpisodeCount = array_reduce($daysOfWeek, function ($carry, $day) {
                    return $carry + $day;
                }, 0);
                if (!$this->isValidDaysOfWeek($daysOfWeek, $selectedDayCount, $firstDayOfWeek)) {
                    return $errorArr;
                }
                // First  day of week: 5
                // DaysOfWeek: [1,0,0,0,0,1,1], [1,1,0,0,0,1,1], [1,1,1,0,0,0,1], [1,1,1,1,0,0,0]
                //$dayIndexArr = array_keys($daysOfWeek, 1);
                // → dayIndexArr: [0,5,6], [0,1,5,6], [0,1,2,6], [0,1,2,3]
                //for ($i = 0; $i < $selectedDayCount; $i++) {
                //    if ($dayIndexArr[$i] < $firstDayOfWeek) {
                //        $dayIndexArr[$i] += 7;
                //    }
                //}
                // → dayIndexArr: [7,5,6], [7,1,5,6], [7,1,2,6], [7,1,2,3]
                //sort($dayIndexArr);
                // → dayIndexArr: [5,6,7], [1,5,6,7], [1,2,6,7], [1,2,3,7]*/
                $dayIndexArr = $this->daysOfWeekToDayIndexArr($daysOfWeek, $selectedDayCount, $firstDayOfWeek);

                for ($i = $firstEpisode, $k = 1; $i <= $lastEpisode; $i += $selectedEpisodeCount, $k++) {
                    $j = $i;
                    $firstDateOfWeek = $date;
                    foreach ($dayIndexArr as $day) {
                        if ($j <= $lastEpisode) {
                            $d = $day - $firstDayOfWeek;
                            if ($d < 0) $d += 7;
                            if ($d) $date = $this->dateModify($firstDateOfWeek, '+' . $d . ' day');
                            for ($jj = 0; $jj < $daysOfWeek[$day]; $jj++) { // $jj → number of episodes on this day
                                if ($j <= $lastEpisode) {
                                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $j), 'episodeNumber' => $j, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $j), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $j), 'future' => $now < $date];
                                    $j++;
                                }
                            }
//                            $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $j), 'episodeNumber' => $j, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $j), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $j), 'future' => $now < $date];
//                            $j++;
                        }
                    }
//                    $date = $firstAirDate->modify('+' . $k . ' week');
                    $date = $this->dateModify($firstAirDate, '+' . $k . ' week');
                }
                break;
            case 12: // Selected days, then weekly, one at a time
                $firstDayOfWeek = intval($date->format('w'));
                $selectedDayCount = array_reduce($daysOfWeek, function ($carry, $day) {
                    return $carry + ($day > 0);
                }, 0);
                if (!$this->isValidDaysOfWeek($daysOfWeek, $selectedDayCount, $firstDayOfWeek)) {
                    return $errorArr;
                }
                $dayIndexArr = $this->daysOfWeekToDayIndexArr($daysOfWeek, $selectedDayCount, $firstDayOfWeek);
                $j = $firstEpisode;
                foreach ($dayIndexArr as $day) {
                    $d = $day - $firstDayOfWeek;
                    if ($d < 0) $d += 7;
                    if ($d) $date = $this->dateModify($date, '+' . $d . ' day');
                    for ($jj = 0; $jj < $daysOfWeek[$day]; $jj++) { // number of episodes on this day
                        if ($j <= $lastEpisode) {
                            $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $j), 'episodeNumber' => $j, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $j), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $j), 'future' => $now < $date];
                            $j++;
                        }
                    }
                }
                $secondAirDate = $this->dateModify($firstAirDate, '+' . ($dayIndexArr[$selectedDayCount - 1] - $dayIndexArr[0]) . ' day');
                for ($i = $selectedDayCount + 1; $i <= $lastEpisode; $i++) { // $i → episode number
                    $date = $this->dateModify($secondAirDate, '+' . $i - $selectedDayCount . ' week');
                    $dayArr[] = ['date' => $date, 'episodeId' => $this->getEpisodeId($userEpisodes, $seasonNumber, $i), 'episodeNumber' => $i, 'episode' => sprintf('S%02dE%02d', $seasonNumber, $i), 'watched' => $this->isEpisodeWatched($userEpisodes, $seasonNumber, $i), 'future' => $now < $date];
                }
                break;
        }
        return [
            'isScheduleActive' => $isScheduleActive,
            'override' => $override,
            'seasonNumber' => $seasonNumber,
            'multiPart' => $multiPart,
            'seasonPart' => $seasonPart,
            'airDays' => $dayArr,
            'provider' => $this->providerService->getOneWithLogo($providerId)
        ];
    }

    private function isValidDaysOfWeek(array $daysOfWeek, int $selectedDayCount, int $firstDayOfWeek): bool
    {
        if (!$selectedDayCount) {
            // No selected days of the week
            ($this->addFlash)('error', $this->translator->trans('No selected days of week.'));
            return false;
        }

        if (!$daysOfWeek[$firstDayOfWeek]) {
            $dayStrings = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
            $selectedDaysString = '';
            foreach ($daysOfWeek as $key => $day) {
                if ($day) {
                    $selectedDaysString .= $this->translator->trans($dayStrings[$key]) . ', ';
                }
            }
            $selectedDaysString = rtrim($selectedDaysString, ', ');
            $firstDayString = $this->translator->trans($dayStrings[$firstDayOfWeek]);
            ($this->addFlash)('error', $this->translator->trans('The first day of the week must be in the selected days of the week.')
                . '<br>' . $this->translator->trans('Selected days of the week → %days%', ['%days%' => $selectedDaysString])
                . '<br>' . $this->translator->trans('First day of the week → %day%', ['%day%' => $firstDayString]));
            return false;
        }
        return true;
    }

    private function daysOfWeekToDayIndexArr(array $daysOfWeek, int $selectedDayCount, int $firstDayOfWeek): array
    {
        // First  day of week: 5
        // DaysOfWeek: [1,0,0,0,0,1,1], [1,1,0,0,0,1,1], [1,1,1,0,0,0,1], [1,1,1,1,0,0,0]
        $dayIndexArr = [];
        foreach ($daysOfWeek as $key => $day) {
            if ($day) {
                $dayIndexArr[] = $key;
            }
        }
        // → dayIndexArr: [0,5,6], [0,1,5,6], [0,1,2,6], [0,1,2,3]
        for ($i = 0; $i < $selectedDayCount; $i++) {
            if ($dayIndexArr[$i] < $firstDayOfWeek) {
                $dayIndexArr[$i] = ($dayIndexArr[$i] + 7) % 7;
            }
        }
        // → dayIndexArr: [7,5,6], [7,1,5,6], [7,1,2,6], [7,1,2,3]
        sort($dayIndexArr);
        // → dayIndexArr: [5,6,7], [1,5,6,7], [1,2,6,7], [1,2,3,7]

        return $this->reorderDayIndexArr($dayIndexArr, $firstDayOfWeek);
    }

    private function reorderDayIndexArr(array $dayIndexArr, int $firstDayOfWeek): array
    {
        $first = ($firstDayOfWeek % 7 + 7) % 7;
        // normaliser en 0..6
        $normalized = array_map(fn($v) => ($v % 7 + 7) % 7, $dayIndexArr);
        // garder les valeurs uniques
        $unique = array_values(array_unique($normalized));
        // trier par distance cyclique depuis $first
        usort($unique, function (int $a, int $b) use ($first) {
            $da = ($a - $first + 7) % 7;
            $db = ($b - $first + 7) % 7;
            return $da <=> $db;
        });
        return $unique;
    }

    public function getEpisodeByDayString(int $episodeNumber, ?SeriesBroadcastSchedule $schedule, ?string $seasonAirDate, string $locale): ?array
    {
        $str = null;
        if (!$schedule && !$seasonAirDate) {
            return null;
        }
        if (!$schedule && $seasonAirDate) {
            $firstAirDate = $this->dateService->newDateImmutable($seasonAirDate, null, true);
            $dayName = strtolower($this->translator->trans($firstAirDate->format('l')));
            $str = $this->translator->trans("%N% episode%s% every %day%", ['%N%' => 1, '%s%' => '', '%day%' => $dayName]);
            return ['string' => $str, 'providerLogo' => null, 'providerName' => null];
        }
        $frequency = $schedule->getFrequency();
        $firstAirDate = $schedule->getFirstAirDate();
        $airAt = $schedule->getAirAt();
        $dayName = strtolower($this->translator->trans($firstAirDate->format('l')));

        switch ($frequency) {
            case 1: // All at once
                $str = $this->translator->trans("All at once");
                break;
            case 2: // Daily
                $str = $this->translator->trans('1 episode every day');
                break;
            case 3: // Weekly, one at a time
                $str = $this->translator->trans("%N% episode%s% every %day%", ['%N%' => 1, '%s%' => '', '%day%' => $dayName]);
                break;
            case 4: // Weekly, two at a time
                $str = $this->translator->trans("%N% episode%s% every %day%", ['%N%' => 2, '%s%' => 's', '%day%' => $dayName]);
                break;
            case 5: // Weekly, three at a time
                $str = $this->translator->trans("%N% episode%s% every %day%", ['%N%' => 3, '%s%' => 's', '%day%' => $dayName]);
                break;
            case 11: // Weekly, four at a time
                $str = $this->translator->trans("%N% episode%s% every %day%", ['%N%' => 4, '%s%' => 's', '%day%' => $dayName]);
                break;
            case 6: // Weekly, two, then one
                if ($episodeNumber <= 2) { // 2 episodes this day
                    $str = $this->translator->trans("%N% episode%s% this %day%", ['%N%' => 2, '%s%' => 's', '%day%' => $dayName]);
                } else { // 1 episode this day
                    $str = $this->translator->trans("%N% episode%s% every %day%", ['%N%' => 1, '%s%' => '', '%day%' => $dayName]);
                }
                break;
            case 7: // Weekly, three, then one
                if ($episodeNumber <= 3) { // 3 episodes this day
                    $str = $this->translator->trans("%N% episode%s% this %day%", ['%N%' => 3, '%s%' => 's', '%day%' => $dayName]);
                } else { // 1 episode this day
                    $str = $this->translator->trans("%N% episode%s% every %day%", ['%N%' => 1, '%s%' => '', '%day%' => $dayName]);
                }
                break;
            case 13: // Weekly, three, then two
                if ($episodeNumber <= 3) { // 3 episodes this day
                    $str = $this->translator->trans("%N% episode%s% this %day%", ['%N%' => 3, '%s%' => 's', '%day%' => $dayName]);
                } else { // 2 episodes this day
                    $str = $this->translator->trans("%N% episode%s% every %day%", ['%N%' => 2, '%s%' => 's', '%day%' => $dayName]);
                }
                break;
            case 8: // Weekly, four, then one
                if ($episodeNumber <= 4) { // 4 episodes this day
                    $str = $this->translator->trans("%N% episode%s% this %day%", ['%N%' => 4, '%s%' => 's', '%day%' => $dayName]);
                } else { // 1 episode this day
                    $str = $this->translator->trans("%N% episode%s% every %day%", ['%N%' => 1, '%s%' => '', '%day%' => $dayName]);
                }
                break;
            case 9: // Weekly, four, then two
                if ($episodeNumber <= 4) { // 4 episodes this day
                    $str = $this->translator->trans("%N% episode%s% this %day%", ['%N%' => 4, '%s%' => 's', '%day%' => $dayName]);
                } else { // 2 episodes this day
                    $str = $this->translator->trans("%N% episode%s% every %day%", ['%N%' => 2, '%s%' => 's', '%day%' => $dayName]);
                }
                break;
            case 10: // Weekly, selected days
                $arr = $this->getDaysString($schedule, $firstAirDate, $locale);
                $episodeCount = $arr['episodeCount'];
                $finalDayString = $arr['finalDayString'];
                $str = $this->translator->trans("%N% episode%s% every %day%", ['%N%' => $episodeCount, '%s%' => 's', '%day%' => $finalDayString]);
                break;
            case 12: // Selected days, then weekly, one at a time
                $arr = $this->getDaysString($schedule, $firstAirDate, $locale);
                $count = $arr['count'];
                $finalDayString = $arr['finalDayString'];
                $str = $this->translator->trans("%N% first episode%s% on %day%, then one episode every week", ['%N%' => $count, '%day%' => $finalDayString]);
                break;
        }
        if ($airAt && $airAt != "00:00") {
            $str .= " " . $this->translator->trans("starting at") . " <span>" . $airAt->format('H:i') . "</span>";
        }
        if ($pId = $schedule->getProviderId()) {
            $provider = $this->providerService->getOneWithLogo($pId);
            $str .= " " . $this->translator->trans("on") . " <span>" . $provider['providerName'] . "</span>.";
            $providerLogo = $provider['logoPath'];
        } else {
            $provider = null;
            $providerLogo = null;
        }
        return ['string' => $str, 'providerLogo' => $providerLogo, 'providerName' => $provider ? $provider['providerName'] : null];
    }

    private function getDaysString(SeriesBroadcastSchedule $schedule, DateTimeImmutable $firstAirDate, string $locale): array
    {
        $and = ['fr' => ' et ', 'en' => ' and ', 'ko' => ' '];
        $daysOfWeek = $schedule->getDaysOfWeek();
        $firstOfSelectedDays = $firstAirDate->format('N');
        $dayStrings = [];
        $episodeCount = 0;
        foreach ($daysOfWeek as $key => $value) {
            if ($value) {
                $dayName = $this->translator->trans('day_of_week_' . $key);
                // on ajoute le nom du jour au tableau dayStrings à la fin sauf si c'est le premier jour
                if ($key != $firstOfSelectedDays) {
                    $dayStrings[] = $dayName;
                } else { // on ajoute le nomdu jour au début
                    array_unshift($dayStrings, $dayName);
                }
                $episodeCount += $value;
            }
        }
        $finalDayString = implode(', ', $dayStrings);
        // On remplace la dernière virgule par "et".
        $finalDayString = preg_replace('/, ([^,]*)$/', $and[$locale] . ' $1', $finalDayString);

        return [
            'dayCount' => count($dayStrings),
            'episodeCount' => $episodeCount,
            'finalDayString' => $finalDayString,
        ];
    }

    public function isEpisodeWatched(array $episodes, int $seasonNumber, int $episodeNumber): bool
    {
        /** @var UserEpisode $episode */
        foreach ($episodes as $episode) {
            if ($episode->getSeasonNumber() == $seasonNumber && $episode->getEpisodeNumber() == $episodeNumber) {
                return $episode->getWatchedAt() != null;
            }
        }
        return false;
    }

    public function getEpisodeId(array $episodes, int $seasonNumber, int $episodeNumber): ?int
    {
        /** @var UserEpisode $episode */
        foreach ($episodes as $episode) {
            if ($episode->getSeasonNumber() == $seasonNumber && $episode->getEpisodeNumber() == $episodeNumber) {
                return $episode->getEpisodeId();
            }
        }
        return null;
    }

    public function emptySchedule(): array
    {
        $now = $this->now();
        $dayArrEmpty = array_fill(0, 7, 0);
        return [
            'airAt' => "00:00",
            'before' => null,
            'dayArr' => $dayArrEmpty,
            'dayList' => [],
            'firstAirDate' => $now,
            'frequency' => 3, // Weekly, one at a time
            'id' => 0,
            'multiPart' => false,
            'multiple' => null,
            'override' => false,
            'providerId' => null,
            'providerLogo' => null,
            'providerName' => null,
            'seasonNumber' => 1,
            'seasonPart' => 1,
            'seasonPartEpisodeCount' => 1,
            'seasonPartFirstEpisode' => 1,
            'targetTimestamp' => null,
            'timezone' => ($this->getUser)()->getTimezone() ?? 'UTC',
            'tmdbStatus' => null,
            'toBeContinued' => null,
            'tvLastEpisode' => null,
            'tvNextEpisode' => null,
            'userLastEpisode' => null,
            'userLastNextEpisode' => null,
            'userNextEpisode' => null,
        ];
    }

    /**
     * @throws Exception
     */
    public function getFilmingLocations(User $user, Series $series, ?SeriesLocalizedName $sln, ?int $seasonNumber = null, ?int $episodeNumber = null): array
    {
        $tmdbId = $series->getTmdbId();
        $filmingLocations = $this->filmingLocationRepository->locations($tmdbId, $seasonNumber, $episodeNumber);
        $emptyLocation = $this->newLocation($user, $series, $sln);
        if (count($filmingLocations) == 0) {
            return [
                'filmingLocations' => [],
                'emptyLocation' => $emptyLocation,
                'bounds' => []
            ];
        }
        $filmingLocationIds = array_column($filmingLocations, 'id');
        $filmingLocationImages = $this->filmingLocationRepository->locationImages($filmingLocationIds);
        $flImages = [];
        foreach ($filmingLocationImages as $image) {
            $flImages[$image['filming_location_id']][] = $image;
        }
        foreach ($filmingLocations as &$location) {
            $location['filmingLocationImages'] = $flImages[$location['id']] ?? [];
        }
        // Bounding box → center
        if (count($filmingLocations) == 1) {
            $loc = $filmingLocations[0];
            $bounds = [[$loc['longitude'] + .1, $loc['latitude'] + .1], [$loc['longitude'] - .1, $loc['latitude'] - .1]];
        } else {
            $minLat = min(array_column($filmingLocations, 'latitude'));
            $maxLat = max(array_column($filmingLocations, 'latitude'));
            $minLng = min(array_column($filmingLocations, 'longitude'));
            $maxLng = max(array_column($filmingLocations, 'longitude'));
            $bounds = [[$maxLng + .1, $maxLat + .1], [$minLng - .1, $minLat - .1]];
        }

        return [
            'filmingLocations' => $filmingLocations,
            'emptyLocation' => $emptyLocation,
            'bounds' => $bounds
        ];
    }

    private function newLocation(User $user, Series $series, ?SeriesLocalizedName $sln): array
    {
        $uuid = Uuid::v4()->toString();
        $now = $this->now();
        $tmdbId = $series->getTmdbId();
        $title = $sln ? $sln->getName() : $series->getName();
        $emptyLocation = new FilmingLocation($user, $uuid, $tmdbId, $title, "", "", 0, 0, null, 0, 0, "", "", $now, true);
        $emptyLocation->setOriginCountry($series->getOriginCountry());
        return $emptyLocation->toArray();
    }

    public function newPoi(User $user): array
    {
        $now = $this->now();
        $emptyPoi = new PointOfInterest($user, 'New point of interest', '', '', '', '', 0, 0, $now);
        return $emptyPoi->toArray();
    }

    public function getLocationFormData(int $tvId, int $seriesId, array $originCountries = []): array
    {
        $list = array_column($this->filmingLocationRepository->getSourceList(), "source_name");
        // Limites du pays d'origine de la série pour centrer la carte du formulaire
        $country = $originCountries ? $this->countryRepository->findOneBy(['code' => $originCountries[0]]) : null;
        return [
            'mapBounds' => $country?->getBounds(),
            'hiddenFields' => [
                ['item' => 'hidden', 'name' => 'series-id', 'value' => $seriesId],
                ['item' => 'hidden', 'name' => 'tmdb-id', 'value' => $tvId],
                ['item' => 'hidden', 'name' => 'crud-type', 'value' => 'create'],
                ['item' => 'hidden', 'name' => 'crud-id', 'value' => 0],
            ],
            'rows' => [
                [
                    ['item' => 'input', 'name' => 'title', 'label' => 'Title', 'type' => 'text', 'required' => true],
                ],
                [
                    ['item' => 'input', 'name' => 'location', 'label' => 'Location', 'type' => 'text', 'required' => false],
                    [
                        'item' => 'row',
                        'fields' => [
                            ['item' => 'input', 'name' => 'season-number', 'label' => 'Season number', 'type' => 'text', 'required' => false],
                            ['item' => 'input', 'name' => 'episode-number', 'label' => 'Episode number', 'type' => 'text', 'required' => false],
                        ]
                    ],
                ],
                [
                    ['item' => 'textarea', 'name' => 'description', 'label' => 'Description', 'rows' => '5', 'required' => false],
                ],
                [
                    ['item' => 'input_list', 'name' => 'source-name', 'label' => 'Source', 'type' => 'text', 'class' => 'flex-1', 'list' => $list, 'required' => false],
                    ['item' => 'input', 'name' => 'source-url', 'label' => 'Url', 'type' => 'text', 'class' => 'flex-2', 'required' => false],
                ]
            ],
        ];
    }

    public function now(): DateTimeImmutable
    {
        $user = ($this->getUser)();
        $timezone = $user?->getTimezone() ?? 'Europe/Paris';
        return $this->dateService->newDateImmutable('now', $timezone);
    }

    public function date(string $dateString, bool $allDays = false): DateTimeImmutable
    {
        $user = ($this->getUser)();
        $timezone = $user ? $user->getTimezone() : 'Europe/Paris';
        return $this->dateService->newDateImmutable($dateString, $timezone, $allDays);
    }

    public function dateModify(DateTimeImmutable $date, string $modify): DateTimeImmutable
    {
        try {
            return $date->modify($modify);
        } catch (DateMalformedStringException $e) {
            $this->logger->error($e->getMessage());
            return $date;
        }
    }

    private function buildOverview(array $tv): string
    {
        $overview = '';
        if (key_exists('overview', $tv) && $tv['overview'] && strlen($tv['overview'])) {
            $overview = $tv['overview'];
        } elseif (key_exists('translations', $tv)) {
            $arr = $tv['translations']['translations'];
            $translations = array_find($arr, fn($t) => $t['iso_639_1'] === 'en' && key_exists('data', $t) && key_exists('overview', $t['data']) && $t['data']['overview'] && strlen($t['data']['overview']));
            $overview = $translations ? $translations['data']['overview'] : '';
        }
        return $overview;
    }

    public function getSeries(int $id, string $locale): array
    {
        $series = $this->seriesRepository->find($id);

        $posterUrl = $this->imageConfiguration->getUrl('poster_sizes', 5);
        $backdropUrl = $this->imageConfiguration->getUrl('backdrop_sizes', 3);
        $this->imageService->saveImage("posters", $series->getPosterPath(), $posterUrl);
        $this->imageService->saveImage("backdrops", $series->getBackdropPath(), $backdropUrl);
        $blurredPoster = $this->imageService->blurPoster($series->getPosterPath(), 'series', 8);

        return [
            'series' => $series,
            'blurredPoster' => $blurredPoster,
            'localizedName' => $this->seriesLocalizedNameRepository->findOneBy(['series' => $id, 'locale' => $locale]),
            'localizedOverview' => $this->seriesLocalizedOverviewRepository->findOneBy(['series' => $id, 'locale' => $locale]),
        ];
    }

    /**
     * @throws Exception
     */
    public function getRandomSeries(User $user, string $locale, int $limit): array
    {
        return $this->userSeriesRepository->getRandomSeries($user->getId(), $locale, $limit);
    }
}