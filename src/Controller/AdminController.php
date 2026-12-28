<?php

namespace App\Controller;

use App\Entity\ContactMessage;
use App\Entity\PointOfInterest;
use App\Entity\PointOfInterestImage;
use App\Entity\Season;
use App\Entity\Settings;
use App\Entity\User;
use App\Repository\ContactMessageRepository;
use App\Repository\FilmingLocationRepository;
use App\Repository\KeywordRepository;
use App\Repository\MovieRepository;
use App\Repository\PeopleCreditRepository;
use App\Repository\PeopleRepository;
use App\Repository\PointOfInterestCategoryRepository;
use App\Repository\PointOfInterestImageRepository;
use App\Repository\PointOfInterestRepository;
use App\Repository\SeasonRepository;
use App\Repository\SeriesRepository;
use App\Repository\SettingsRepository;
use App\Repository\UserRepository;
use App\Repository\UserSeriesRepository;
use App\Repository\VideoCategoryRepository;
use App\Repository\VideoRepository;
use App\Repository\WatchProviderRepository;
use App\Service\ContactBlocklistService;
use App\Service\DateService;
use App\Service\ImageConfiguration;
use App\Service\ImageService;
use App\Service\KeywordService;
use App\Service\PeopleCreditService;
use App\Service\ProviderService;
use App\Service\SeasonService;
use App\Service\SeriesService;
use App\Service\TMDBService;
use App\Service\UserEpisodeCheckService;
use DateMalformedStringException;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Languages as Languages;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** @method User|null getUser() */
#[IsGranted('ROLE_ADMIN')]
#[Route('/{_locale}/admin', name: 'admin_', requirements: ['_locale' => 'fr|en|es|de|ko'])]
class AdminController extends AbstractController
{

    public function __construct(
        private readonly ContactMessageRepository          $contactMessageRepository,
        private readonly ContactBlocklistService           $contactBlocklistService,
        private readonly DateService                       $dateService,
        private readonly FilmingLocationRepository         $filmingLocationRepository,
        private readonly ImageConfiguration                $imageConfiguration,
        private readonly ImageService                      $imageService,
        private readonly KeywordRepository                 $keywordRepository,
        private readonly KeywordService                    $keywordService,
        private readonly MovieRepository                   $movieRepository,
        private readonly PeopleCreditRepository            $peopleCreditRepository,
        private readonly PeopleCreditService               $peopleCreditService,
        private readonly PeopleRepository                  $peopleRepository,
        private readonly PointOfInterestCategoryRepository $pointOfInterestCategoryRepository,
        private readonly PointOfInterestImageRepository    $pointOfInterestImageRepository,
        private readonly PointOfInterestRepository         $pointOfInterestRepository,
        private readonly ProviderService                   $providerService,
        private readonly SeriesRepository                  $seriesRepository,
        private readonly SeasonRepository                  $seasonRepository,
        private readonly SeasonService                     $seasonService,
        private readonly SeriesService                     $seriesService,
        private readonly SettingsRepository                $settingsRepository,
        private readonly TMDBService                       $tmdbService,
        private readonly TranslatorInterface               $translator,
        private readonly UserEpisodeCheckService           $userEpisodeCheckService,
        private readonly UserRepository                    $userRepository,
        private readonly UserSeriesRepository              $userSeriesRepository,
        private readonly VideoCategoryRepository           $categoryRepository,
        private readonly YoutubeController                 $youtubeController,
        private readonly VideoRepository                   $videoRepository,
        private readonly WatchProviderRepository           $watchProviderRepository
    )
    {
    }

    #[Route('/', name: 'index')]
    public function index(): Response
    {
        return $this->redirectToRoute('admin_users');
    }

    /**
     * @throws Exception
     */
    #[Route('/users', name: 'users')]
    public function adminUsers(Request $request): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        $users = $this->userRepository->adminUsers($page, $limit, $sort, $order);
        $userCount = $this->userRepository->count();
        $pageCount = ceil($userCount / $limit);

        $paginationLinks = $this->generateLinks($pageCount, $page, $this->generateUrl('admin_series'), [
            's' => $sort,
            'o' => $order,
            'l' => $limit,
        ]);

        return $this->render('admin/index.html.twig', [
            'users' => $users,
            'pagination' => $paginationLinks,
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/user/{id}', name: 'user_detail', requirements: ['id' => Requirement::DIGITS])]
    public function user(User $user): Response
    {
        $userId = $user->getId();

        return $this->render('admin/index.html.twig', [
            'detailUser' => $user,
            'stats' => $this->userRepository->adminUserStats($userId),
            'lastSeries' => $this->userRepository->adminUserLastSeries($userId),
            'lastMovies' => $this->userRepository->adminUserLastMovies($userId),
            'messages' => $this->contactMessageRepository->findBy(['email' => $user->getEmail()], ['date' => 'DESC']),
            'previous' => $this->userRepository->getPreviousUserId($userId),
            'next' => $this->userRepository->getNextUserId($userId),
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/keywords', name: 'keywords')]
    public function keywords(Request $request): Response
    {
        $firsts = ['other', '0-9', 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o', 'p', 'q', 'r', 's', 't', 'u', 'v', 'w', 'x', 'y', 'z'];
        $first = $request->query->get('first', 'a');
        $keywords = $this->keywordRepository->get($first);
        $missingTranslations = $this->keywordService->keywordsTranslation($keywords, $request->getLocale());
        $translations = [
            'An error has occurred' => $this->translator->trans('An error has occurred'),
            'Keywords updated successfully' => $this->translator->trans('Keywords updated successfully'),
            'Only one translation left!' => $this->translator->trans('Only one translation left!'),
            'Cancel' => $this->translator->trans('Cancel'),
            'Save' => $this->translator->trans('Save'),
        ];

        return $this->render('admin/index.html.twig', [
            'first' => $first,
            'firsts' => $firsts,
            'keywords' => $keywords,
            'missingTranslations' => $missingTranslations,
            'language' => $request->getLocale(),
            'translations' => $translations,
        ]);
    }

    #[Route('/messages', name: 'messages')]
    public function messages(): Response
    {
        $messages = $this->contactMessageRepository->findBy([], ['date' => 'DESC']);

        return $this->render('admin/index.html.twig', [
            'messages' => $messages,
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/message/{id}', name: 'message_detail', requirements: ['id' => Requirement::DIGITS])]
    public function message(ContactMessage $message): Response
    {
        if ($message->isMessageRead() === false) {
            $message->setMessageRead(true);
            $this->contactMessageRepository->save($message, true);
        }
        return $this->render('admin/index.html.twig', [
            'message' => $message,
            'previous' => $this->contactMessageRepository->getPreviousMessage($message->getId()),
            'next' => $this->contactMessageRepository->getNextMessage($message->getId()),
            'nameBlocked' => $this->contactBlocklistService->isBlockedName($message->getName() ?? ''),
            'emailBlocked' => $this->contactBlocklistService->isBlockedEmail($message->getEmail() ?? ''),
        ]);
    }

    #[Route('/message/delete/{id}', name: 'message_delete', requirements: ['id' => Requirement::DIGITS])]
    public function messageDelete(ContactMessage $message): Response
    {
        $this->contactMessageRepository->remove($message, true);

        return $this->redirectToRoute('admin_messages');
    }

    #[Route('/messages/action', name: 'messages_action', methods: ['POST'])]
    public function messagesAction(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin_messages_action', (string)$request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $action = (string)$request->request->get('action');
        $ids = array_map('intval', $request->request->all('ids'));

        $messages = match ($action) {
            'read_all' => $this->contactMessageRepository->findBy(['messageRead' => false]),
            'read', 'unread', 'delete' => $ids ? $this->contactMessageRepository->findBy(['id' => $ids]) : [],
            default => throw $this->createNotFoundException(),
        };

        foreach ($messages as $message) {
            if ($action === 'delete') {
                $this->contactMessageRepository->remove($message);
            } else {
                $message->setMessageRead($action !== 'unread');
                $this->contactMessageRepository->save($message);
            }
        }
        $this->contactMessageRepository->flush();

        if (count($messages)) {
            $this->addFlash('success', $this->translator->trans($action === 'delete' ? 'Messages deleted' : 'Messages updated') . ' (' . count($messages) . ')');
        }

        return $this->redirectToRoute('admin_messages');
    }

    #[Route('/message/block/name/{id}', name: 'message_block_name', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function messageBlockName(ContactMessage $message, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin_message_block_name_' . $message->getId(), (string)$request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $blocked = $this->contactBlocklistService->addNameNeedle($message->getName() ?? '');
        $this->addFlash('success', $blocked ? $this->translator->trans('Added to blocked list') : $this->translator->trans('Already in blocked list'));

        return $this->redirectToRoute('admin_message_detail', ['id' => $message->getId()]);
    }

    #[Route('/message/unblock/name/{id}', name: 'message_unblock_name', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function messageUnlockName(ContactMessage $message, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin_message_unblock_name_' . $message->getId(), (string)$request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $removed = $this->contactBlocklistService->removeNameNeedle($message->getName() ?? '');
        $this->addFlash('success', $removed ? $this->translator->trans('Removed from blocked list') : $this->translator->trans('Still in blocked list'));

        return $this->redirectToRoute('admin_message_detail', ['id' => $message->getId()]);
    }

    #[Route('/message/block/email/{id}', name: 'message_block_email', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function messageBlockEmail(ContactMessage $message, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin_message_block_email_' . $message->getId(), (string)$request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $blocked = $this->contactBlocklistService->addEmailNeedle($message->getEmail() ?? '');
        $this->addFlash('success', $blocked ? $this->translator->trans('Added to blocked list') : $this->translator->trans('Already in blocked list'));

        return $this->redirectToRoute('admin_message_detail', ['id' => $message->getId()]);
    }

    #[Route('/message/unblock/email/{id}', name: 'message_unblock_email', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function messageUnblockEmail(ContactMessage $message, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('admin_message_unblock_email_' . $message->getId(), (string)$request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $removed = $this->contactBlocklistService->removeEmailNeedle($message->getEmail() ?? '');
        $this->addFlash('success', $removed ? $this->translator->trans('Removed from blocked list') : $this->translator->trans('Still in blocked list'));

        return $this->redirectToRoute('admin_message_detail', ['id' => $message->getId()]);
    }

    #[Route('/tools', name: 'tools')]
    public function tools(): Response
    {
        return $this->render('admin/index.html.twig', [
            'startDay' => $this->getStartDay(),
        ]);
    }

    private function getStartDay(): int
    {
        $settingsArr = $this->settingsRepository->findBy(['name' => 'app_schedule_menu_settings']);
        if (empty($settingsArr)) {
            return 2;
        } else {
            $startDay = 0;
            foreach ($settingsArr as $settings) {
                $start = intval($settings->getData()['start']);
                $startDay = min($start, $startDay);
            }
        }
        return $startDay;
    }

    /**
     * @throws DateMalformedStringException
     * @throws Exception
     */
    #[Route('/tools/check/posters/adjust', name: 'tools_check_posters_adjust', methods: ['POST'])]
    public function toolsCheckPostersAdjust(Request $request): Response
    {
        $data = $request->getPayload();
        $startDay = $data->getInt('startDay', $this->getStartDay());
        $startDate = $this->dateService->getNow('UTC', true)->modify($startDay . ' days')->format('Y-m-d');
        $seriesArr = $this->seriesRepository->getAiringSeries($startDate);

        return $this->json([
            'status' => 'success',
            'seriesArr' => $seriesArr,
        ]);
    }

    #[Route('/tools/check/posters/check', name: 'tools_check_posters_check', methods: ['POST'])]
    public function toolsCheckPostersCheck(Request $request): Response
    {
        $data = $request->toArray();
        $series = $data['series'];
        $optionDry = $data['optionDry'];

        $posterUrl = $this->imageConfiguration->getUrl('poster_sizes', 5);
        $tmdbCalls = 0;
        $updatedSeries = false;
        $updatedSeason = false;
        $createdSeasons = 0;

        $tv = $this->seriesService->getTvMini($series['tmdb_id']);
        if (!$tv) {
            return $this->json([
                'error' => 'TV not found',
            ]);
        }
        $dbSeries = $this->seriesRepository->find($series['id']);

        if ($dbSeries && $tv['poster_path'] != $series['poster_path']) {
            if (!$optionDry) {
                $this->imageService->saveImage("posters", $tv['poster_path'], $posterUrl);

                $dbSeries->setPosterPath($tv['poster_path']);
                $this->seriesRepository->save($dbSeries);
            }
            $updatedSeries = true;
        }
        if (!$optionDry && $updatedSeries) {
            $this->seriesRepository->flush();
        }

        $seasons = $tv['seasons'];
        $seasonUpdates = [];
        foreach ($seasons as $season) {
            $dbSeason = $this->seasonRepository->findOneBy(['tmdbId' => $season['id']]);
            if (!$dbSeason) {
                if (!$optionDry) {
                    $tmdbSeason = json_decode($this->tmdbService->getTvSeason($series['tmdb_id'], $season['season_number'], 'fr-FR'), true);
                    $tmdbCalls++;
                    if (key_exists('error', $tmdbSeason))
                        continue;
                    $now = new DateTimeImmutable();
                    //TODO: Gérer les différentes locales
                    $dbSeason = new Season($dbSeries, $tmdbSeason['id'], 'FR', 'fr', $now);
                    $dbSeason->update($tmdbSeason, $now);
                    $this->seasonRepository->save($dbSeason, true);
                }
                $seasonUpdates[] = [
                    'status' => $optionDry ? 'Must be created' : 'Created',
                    'season_id' => $season['id'],
                    'season_number' => $season['season_number'],
                    'poster_path' => $season['poster_path'] ? $posterUrl . $season['poster_path'] : null,
                ];
                $createdSeasons++;
            }
            if ($dbSeason && $dbSeason->getPosterPath() && $dbSeason->getPosterPath() != $season['poster_path']) {
                if (!$optionDry) {
                    $dbSeason->setPosterPath($season['poster_path']);
                    $this->seasonRepository->save($dbSeason);
                    $updatedSeason = true;
                }
                $seasonUpdates[] = [
                    'status' => 'Updated',
                    'season_id' => $season['id'],
                    'season_number' => $season['season_number'],
                    'poster_path' => $season['poster_path'] ? $posterUrl . $season['poster_path'] : null,
                ];
            }
        }
        if (!$optionDry) $this->seasonService->posters($seasons, $dbSeries->getId(), $tv['id'], $posterUrl);

        if ($updatedSeason) {
            $this->seasonRepository->flush();
        }

        return $this->json([
            'status' => 'success',
            'update' => $updatedSeries,
            'poster_path' => $posterUrl . $tv['poster_path'],
            'seasons' => $seasonUpdates,
            'tmdb_calls' => $tmdbCalls,
            'created_seasons' => $createdSeasons,
        ]);
    }

    #[Route('/api', name: 'api')]
    public function api(): Response
    {
        return $this->render('admin/index.html.twig');
    }

    #[Route('/api/modules', name: 'api_modules', methods: ['GET'])]
    public function apiModules(#[CurrentUser] User $user): JsonResponse
    {
        $settings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'api data.nantes.metropole.fr']);
        if (!$settings) {
            $modules = [
                'catalog' => [
                    'label' => 'Catalog - API to enumerate datasets',
                    'value' => 'catalog',
                    'menu' => [
                        ['value' => '/catalog/datasets', 'label' => 'Query catalog datasets', 'fields' => []],
                        ['value' => '/catalog/exports', 'label' => 'List export formats', 'fields' => []],
                        ['value' => '/catalog/exports/{format}', 'label' => 'Export catalog in specified format', 'fields' => ['format']],
                        ['value' => '/catalog/exports/csv', 'label' => 'Export catalog in CSV format', 'fields' => []],
                        ['value' => '/catalog/exports/dcat{dcat_ap_format}', 'label' => 'Export a catalog in RDF/XML (DCAT)', 'fields' => ['dcat_ap_format']],
                        ['value' => '/catalog/facets', 'label' => 'List facet values', 'fields' => []],
                        ['value' => '/catalog/datasets/{dataset_id}', 'label' => 'Show dataset information', 'fields' => ['dataset_id']],
                    ],
                    "selected_item" => '/catalog/datasets',
                ],
                'datasets' => [
                    'label' => 'Dataset - API to work on records',
                    'value' => 'dataset',
                    'menu' => [
                        ['value' => '/catalog/datasets/{dataset_id}/records', 'label' => 'Query dataset records', 'fields' => ['dataset_id']],
                        ['value' => '/catalog/datasets/{dataset_id}/exports', 'label' => 'List export formats for a dataset', 'fields' => ['dataset_id']],
                        ['value' => '/catalog/datasets/{dataset_id}/exports/{format}', 'label' => 'Export a dataset', 'fields' => ['dataset_id', 'format']],
                        ['value' => '/catalog/datasets/{dataset_id}/exports/csv', 'label' => 'Export a dataset in CSV format', 'fields' => ['dataset_id']],
                        ['value' => '/catalog/datasets/{dataset_id}/exports/parquet', 'label' => 'Export a dataset in Parquet', 'fields' => ['dataset_id']],
                        ['value' => '/catalog/datasets/{dataset_id}/exports/gpx', 'label' => 'Export a dataset in GPX format', 'fields' => ['dataset_id']],
                        ['value' => '/catalog/datasets/{dataset_id}/facets', 'label' => 'List facet values for a dataset', 'fields' => ['dataset_id']],
                        ['value' => '/catalog/datasets/{dataset_id}/attachments', 'label' => 'List dataset attachments', 'fields' => ['dataset_id']],
                        ['value' => '/catalog/datasets/{dataset_id}/records/{record_id}', 'label' => 'Read a dataset record', 'fields' => ['dataset_id', 'record_id']],
                    ],
                    "selected_item" => '/catalog/datasets/{dataset_id}/records',
                ],
            ];
            $settings = new Settings($user, 'api data.nantes.metropole.fr', $modules);
            $this->settingsRepository->save($settings, true);
        }
        $modules = $settings->getData();
        $block = $this->render('_blocks/admin/_api_modules.html.twig', [
            'baseUrl' => "https://data.nantesmetropole.fr/api/explore/v2.1/catalog/datasets",
            'modules' => $modules,
        ]);
        return $this->json([
            'modules' => $modules,
            'block' => $block->getContent(),
        ]);
    }

    #[Route('/api/data/gouv', name: 'api_data_gouv', methods: ['GET'])]
    public function apiDataGouv(#[CurrentUser] User $user): JsonResponse
    {
        $settings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'api data.gouv.fr']);
        if (!$settings) {
            $data = [
                'base' => 'https://tabular-api.data.gouv.fr',
                'api' => '/api/resources/',
                'health' => '/health',
                'swagger' => [
                    'metadata' => [
                        'name' => 'Metadata',
                        'value' => '/',
                    ],
                    'profile' => [
                        'name' => 'Profile',
                        'value' => '/profile/',
                    ],
                    'spec' => [
                        'name' => 'Swagger',
                        'value' => '/swagger/',
                    ],
                    'data json' => [
                        'name' => 'Data (json)',
                        'value' => '/data/',
                    ],
                    'data csv' => [
                        'name' => 'Data (csv)',
                        'value' => '/data/cvs/',
                    ],
                    'data json stream' => [
                        'name' => 'Data (json stream)',
                        'value' => '/data/json/',
                    ],
                ],
                'recents' => [
                    [
                        'name' => 'VigiEau',
                        'rid' => '0391a8b8-c850-45c7-a372-1f95bd204159', // https://www.sandre.eaufrance.fr/atlas/srv/fre/catalog.search#/metadata/0391a8b8-c850-45c7-a372-1f95bd204159
                    ],
                ]
            ];
            $settings = new Settings($user, 'api data.gouv.fr', $data);
            $this->settingsRepository->save($settings, true);
        }
        $data = $settings->getData();
        $block = $this->renderView('_blocks/admin/_api_data_gouv.html.twig', [
            'baseUrl' => "https://data.nantesmetropole.fr/api/explore/v2.1/catalog/datasets",
            'data' => $data,
        ]);
        $url = $data['base'] . $data['api'] . array_last($data['recents'])['rid'] . $data['swagger']['data json']['value'];

        return $this->json([
            'data' => $data,
            'block' => $block,
            'url' => $url,
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/series', name: 'series')]
    public function adminSeries(Request $request): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        $series = $this->seriesRepository->adminSeries($request->getLocale(), $page, $sort, $order, $limit);
        $seriesCount = $this->seriesRepository->count();
        $pageCount = ceil($seriesCount / $limit);

        $logoUrl = $this->imageConfiguration->getUrl('logo_sizes', 3);
        $series = array_map(function ($s) use ($logoUrl) {
            $s['origin_country'] = json_decode($s['origin_country'], true);
            $p1 = $s['logo1'] ? explode('|', $s['logo1']) : [null, null];
            $p2 = $s['logo2'] ? explode('|', $s['logo2']) : [null, null];

            $s['provider_logo'] = $this->providerService->getProviderLogoFullPath($p1[0] ?? $p2[0], $logoUrl);
            $s['provider_name'] = $p1[1] ?? $p2[1];
            return $s;
        }, $series);

        $seriesArr = [];
        foreach ($series as $s) {
            if (!key_exists($s['id'], $seriesArr)) {
                $seriesArr[$s['id']] = $s;
            }
        }

        $paginationLinks = $this->generateLinks($pageCount, $page, $this->generateUrl('admin_series'), [
            's' => $sort,
            'o' => $order,
            'l' => $limit,
        ]);

        return $this->render('admin/index.html.twig', [
            'series' => $seriesArr,
            'pagination' => $paginationLinks,
            'seriesCount' => $seriesCount,
            'page' => $page,
            'limit' => $limit,
            'pageCount' => $pageCount,
            'sort' => $sort,
            'order' => $order,
        ]);
    }

    #[Route('/series/append', name: 'series_append', methods: ['POST'])]
    public function adminSeriesAppend(Request $request): Response
    {
        $data = $request->request->all();

        $seriesId = $data['id'];
        $extra = $data['append_to_response'];

        $param = '';
        $invalidRequest = false;
        switch ($extra) {
            case 'changes':
                $page = $data['page'] ?? null;
                $endDate = $data['end_date'] ?? null;
                $startDate = $data['start_date'] ?? null;
                $param = "page=$page&start_date=$startDate&end_date=$endDate";
                $invalidRequest = !$endDate || !$startDate;
                break;
            case 'credits':
            case 'aggregate_credits':
            case 'videos':
                $language = $data['language'] ?? null;
                $param = ($language ? "language=$language" : "");
                break;
            case 'images':
                $language = $data['language'] ?? null;
                $include_image_language = $data['include_image_language'] ?? null;
                $param = ($include_image_language ? "include_image_language=$include_image_language" : "") . ($language ? "language=$language" : "");
                break;
            case 'lists':
            case 'reviews':
                $page = $data['page'] ?? null;
                $language = $data['language'] ?? null;
                $param = "page=$page" . ($language ? "&language=$language" : "");
                break;
        }

        if ($invalidRequest) {
            return $this->json([
                'error' => $this->translator->trans("Invalid request"),
                'status' => 400,
            ]);
        } else {
            $results = json_decode($this->tmdbService->getSeriesExtras($seriesId, $extra, $param), true);
        }

        return $this->render('_blocks/admin/_series_append_results.html.twig', [
                'extra' => $extra,
                'results' => $results,
                'urls' => [
                    'backdrop' => $this->imageConfiguration->getUrl('backdrop_sizes', 2),//w1280
                    'logo' => $this->imageConfiguration->getUrl('logo_sizes', 5), // w500
                    'poster' => $this->imageConfiguration->getUrl('poster_sizes', 5), // w780
                    'still' => $this->imageConfiguration->getUrl('still_sizes', 2), // w300
                    'profile' => $this->imageConfiguration->getUrl('profile_sizes', 2), // h632
                ],
            ]
        );
    }

    /**
     * @throws DateMalformedStringException
     * @throws Exception
     */
    #[Route('/series/{id}', name: 'series_edit')]
    public function adminSeriesEdit(Request $request, int $id): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        $series = $this->seriesRepository->adminSeriesById($id);
        if (!$series) {
            throw $this->createNotFoundException('Series not found');
        }

        $tmdbSeries = json_decode(
            $this->tmdbService->getTv(
                $series['tmdb_id'],
                $request->getLocale()
            /*, ["images", "videos", "credits", "watch/providers", "content/ratings", "keywords", "similar", "translations"]*/),
            true);

        $logoUrl = $this->imageConfiguration->getUrl('logo_sizes', 3);
        $series['origin_country'] = json_decode($series['origin_country'], true);

        $seriesAdditionalOverviews = $this->seriesRepository->seriesAdditionalOverviews($id);
        $seriesBroadcastSchedules = $this->seriesRepository->seriesBroadcastSchedules($id);
        foreach ($seriesBroadcastSchedules as &$sbs) {
            $sbs['provider_logo'] = $this->providerService->getProviderLogoFullPath($sbs['provider_logo'], $logoUrl);
            $sbs['broadcast_dates'] = $this->seriesRepository->seriesBroadcastDates($sbs['id']);
        }
        $seriesImages = $this->seriesRepository->seriesImagesById($id);
        $seriesLocalizedNames = $this->seriesRepository->seriesLocalizedNames($id);
        $seriesLocalizedOverviews = $this->seriesRepository->seriesLocalizedOverviews($id);
        $seriesNetworks = $this->seriesRepository->seriesNetworks($id);
        $seriesNetworks = array_map(function ($sn) use ($logoUrl) {
            $sn['logo_path'] = $this->providerService->getProviderLogoFullPath($sn['logo_path'], $logoUrl);
            return $sn;
        }, $seriesNetworks);
        $seriesWatchLinks = array_map(function ($swl) use ($logoUrl) {
            $swl['provider_logo'] = $this->providerService->getProviderLogoFullPath($swl['provider_logo'], $logoUrl);
            return $swl;
        }, $this->seriesRepository->seriesWatchLinks($id));

        $now = $this->dateService->getNowImmutable("Europe/Paris", true);
        $start = $now->modify('-14 days');
        $series['append_to_response'] = 'translations';
        $appendToResponse = [
            'Alternative Titles' => ['value' => 'alternative_titles', 'extra_fields' => []],
            'Changes' => ['value' => 'changes', 'extra_fields' => ['end_date' => $now->format("Y-m-d"), 'start_date' => $start->format("Y-m-d"), 'page' => 1]], // +page
            'Credits' => ['value' => 'credits', 'extra_fields' => ['language' => 'en-US']], // +language
            'Agregate credits' => ['value' => 'aggregate_credits', 'extra_fields' => ['language' => 'en-US']], // +language
            'External IDs' => ['value' => 'external_ids', 'extra_fields' => []],
            'Images' => ['value' => 'images', 'extra_fields' => ['include_image_language' => 'fr,null', 'language' => 'en-US']], // +include_image_language (specify a comma-separated list of ISO-639-1 values to query, for example, en,null), language
            'Keywords' => ['value' => 'keywords', 'extra_fields' => []],
            'Lists' => ['value' => 'lists', 'extra_fields' => ['language' => 'en-US', 'page' => 1]], // +language, page
            'Reviews' => ['value' => 'reviews', 'extra_fields' => ['language' => 'en-US', 'page' => 1]], // +language, page
            'Translations' => ['value' => 'translations', 'extra_fields' => []],
            'Videos' => ['value' => 'videos', 'extra_fields' => ['language' => 'en-US']], // +language
            'Watch Providers' => ['value' => 'watch/providers', 'extra_fields' => []],
        ];

        $seriesLink = $this->generateAdminUrl($this->generateUrl('admin_series'), [
            'l' => $limit,
            'o' => $order,
            'p' => $page,
            's' => $sort,
        ]);

        return $this->render('admin/index.html.twig', [
            'seriesLink' => $seriesLink,
            'series' => $series,
            'tmdbSeries' => $tmdbSeries,
            'seriesAdditionalOverviews' => $seriesAdditionalOverviews,
            'seriesBroadcastSchedule' => $seriesBroadcastSchedules,
            'seriesImages' => $seriesImages,
            'seriesLocalizedNames' => $seriesLocalizedNames,
            'seriesLocalizedOverviews' => $seriesLocalizedOverviews,
            'seriesNetworks' => $seriesNetworks,
            'seriesWatchLinks' => $seriesWatchLinks,
            'affectedUsers' => $this->seriesRepository->usersAffectedByDeletion($id),
            'appendToResponse' => $appendToResponse,
            'appendToResponseDates' => ['end_date' => $now->format("Y-m-d"), 'start_date' => $start->format("Y-m-d")],
            'languages' => Languages::getNames(),
            'posterUrl' => $this->imageConfiguration->getUrl('poster_sizes', 5),
            'backdropUrl' => $this->imageConfiguration->getUrl('backdrop_sizes', 3)
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/series/search/id', name: 'series_search_by_id')]
    public function adminSeriesSearchById(Request $request): Response
    {
        $id = $request->query->get('id');
        if (!$id) {
            throw $this->createNotFoundException('TMDB ID not found');
        }
        $tmdbIds = array_column($this->seriesRepository->adminSeriesTmdbId(), 'tmdb_id');
        if (in_array($id, $tmdbIds)) {
            return $this->redirectToRoute('admin_series_edit', [
                'id' => $this->seriesRepository->adminSeriesByTmdbId($id)['id'],
            ]);
        }
        $tmdbSeries = json_decode(
            $this->tmdbService->getTv($id, 'en-US'),
            true
        );

        if (!$tmdbSeries) {
            throw $this->createNotFoundException('TMDB Series not found');
        }

        return $this->render('admin/index.html.twig', [
            'series' => $tmdbSeries,
            'posterUrl' => $this->imageConfiguration->getUrl('poster_sizes', 3),
            'backdropUrl' => $this->imageConfiguration->getUrl('backdrop_sizes', 3),
        ]);
    }

    #[Route('/series/search/name', name: 'series_search_by_name')]
    public function adminSeriesSearchByName(Request $request): Response
    {
        $name = $request->query->get('name', '');
        $page = $request->query->getInt('p', 1);

        if (!$name) {
            throw $this->createNotFoundException('TMDB ID not found');
        }

        $tmdbSeries = json_decode(
            $this->tmdbService->searchTv("query=$name&include_adult=false&page=$page"),
            true
        );

        if (!$tmdbSeries) {
            throw $this->createNotFoundException('TMDB Series not found');
        }

        if ($tmdbSeries['total_results'] == 1) {
            return $this->redirectToRoute('admin_series_search_by_id', [
                'id' => $tmdbSeries['results'][0]['id'],
            ]);
        }

        $pagination = $this->generateLinks($tmdbSeries['total_pages'], $page, $this->generateUrl('admin_series_search_by_name'), [
            'name' => $name,
        ]);

        return $this->render('admin/index.html.twig', [
            'name' => $name,
            'seriesList' => $tmdbSeries,
            'pagination' => $pagination,
            'posterUrl' => $this->imageConfiguration->getUrl('poster_sizes', 3),
            'backdropUrl' => $this->imageConfiguration->getUrl('backdrop_sizes', 3),
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/series/check/updates', name: 'series_check_updates')]
    public function adminSeriesCheckUpdates(Request $request): Response
    {
        $units = [
            'second' => $this->translator->trans('second'),
            'seconds' => $this->translator->trans('seconds'),
            'minute' => $this->translator->trans('minute'),
            'minutes' => $this->translator->trans('minutes'),
            'hour' => $this->translator->trans('hour'),
            'hours' => $this->translator->trans('hours'),
        ];
        $idsForUpdates = $this->seriesRepository->getSeriesIdsForUpdates();
        $settings = $this->settingsRepository->findOneBy(['name' => 'series updates']);

        if ($settings && $settings->getData()) {
            $data = $settings->getData();
            $lastUpdate = $this->dateService->newDateFromTimestamp((int)($data['end date'] / 1000) ?? 0, "UTC")->format("Y-m-d H:i:s");
            $lastUpdateString = $this->dateService->formatDateRelativeLong($lastUpdate, "Europe/Paris", $request->getLocale());
            $lastDuration = (int)($data['end date'] - $data['start date']) / 1000;
            $lastDurationString = $this->dateService->getDurationString($lastDuration, $units);
        } else {
            $lastUpdateString = null;
            $lastDurationString = null;
        }

        return $this->render('admin/index.html.twig', [
            'ids' => $idsForUpdates,
            'lastUpdateString' => $lastUpdateString,
            'lastDurationString' => $lastDurationString,
            'units' => $units,
            'urls' => [
                'posterUrl' => [
                    'low' => $this->imageConfiguration->getUrl('poster_sizes', 2),
                    'high' => $this->imageConfiguration->getUrl('poster_sizes', 5),
                ],
                'backdropUrl' => [
                    'low' => $this->imageConfiguration->getUrl('backdrop_sizes', 0),
                    'high' => $this->imageConfiguration->getUrl('backdrop_sizes', 2),
                ],
            ],
        ]);
    }

    #[Route('/episodes/check', name: 'episodes_check')]
    public function adminEpisodesCheck(#[CurrentUser] User $user): Response
    {
        return $this->render('admin/index.html.twig', [
            'currentUserId' => $user->getId(),
        ]);
    }

    /**
     * Liste des séries d'utilisateurs à vérifier (filtrée par série / utilisateur / série d'utilisateur / période d'ajout),
     * éventuellement limitée à un lot (offset / limit). "total" : nombre de séries correspondant aux filtres, hors lot.
     */
    #[Route('/episodes/check/list', name: 'episodes_check_list', methods: ['POST'])]
    public function adminEpisodesCheckList(Request $request): JsonResponse
    {
        $data = $request->getPayload();
        $filters = [
            'userSeriesId' => $data->getInt('userSeriesId') ?: null,
            'seriesId' => $data->getInt('seriesId') ?: null,
            'userId' => $data->getInt('userId') ?: null,
            'period' => $data->getString('period') ?: null,
            'date' => $data->getString('date') ?: null,
        ];
        $offset = max(0, $data->getInt('offset'));
        $limit = $data->getInt('limit') ?: null;

        try {
            $total = $this->userEpisodeCheckService->countUserSeries($filters);
            $list = $this->userEpisodeCheckService->getUserSeriesList($filters, $offset, $limit);
        } catch (InvalidArgumentException $e) {
            return $this->json(['status' => 'error', 'message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        return $this->json([
            'status' => 'success',
            'total' => $total,
            'offset' => $offset,
            'list' => $list,
        ]);
    }

    /**
     * Vérifie (et corrige si "apply") une série d'utilisateur : appelé en boucle par le JS, une série par requête.
     */
    #[Route('/episodes/check/run', name: 'episodes_check_run', methods: ['POST'])]
    public function adminEpisodesCheckRun(Request $request): JsonResponse
    {
        $data = $request->getPayload();
        $userSeries = $this->userSeriesRepository->find($data->getInt('id'));
        if (!$userSeries) {
            return $this->json(['status' => 'error', 'message' => 'User series not found'], Response::HTTP_NOT_FOUND);
        }
        $result = $this->userEpisodeCheckService->checkUserSeries($userSeries, $data->getBoolean('apply'), $data->getBoolean('deep'));

        return $this->json([
            'status' => 'success',
            'result' => $result,
        ]);
    }

    #[Route('/people/credits', name: 'people_credits')]
    public function adminPeopleCredits(#[CurrentUser] User $user): Response
    {
        return $this->render('admin/index.html.twig', [
            'currentUserId' => $user->getId(),
        ]);
    }

    /**
     * Personnes suivies à synchroniser (filtrées par personne TMDB / utilisateur / jamais synchronisée).
     * @throws Exception
     */
    #[Route('/people/credits/list', name: 'people_credits_list', methods: ['POST'])]
    public function adminPeopleCreditsList(Request $request): JsonResponse
    {
        $data = $request->getPayload();
        $list = $this->peopleCreditRepository->adminFollowedPeopleList(
            $data->getInt('tmdbId') ?: null,
            $data->getInt('userId') ?: null,
            $data->getBoolean('neverSyncedOnly'),
        );

        return $this->json([
            'status' => 'success',
            'total' => count($list),
            'list' => $list,
        ]);
    }

    /**
     * Synchronise la filmographie d'une personne : appelé en boucle par le JS, une personne par requête.
     */
    #[Route('/people/credits/run', name: 'people_credits_run', methods: ['POST'])]
    public function adminPeopleCreditsRun(Request $request): JsonResponse
    {
        $data = $request->getPayload();
        $people = $this->peopleRepository->find($data->getInt('id'));
        if (!$people) {
            return $this->json(['status' => 'error', 'message' => 'People not found'], Response::HTTP_NOT_FOUND);
        }

        return $this->json([
            'status' => 'success',
            'result' => $this->peopleCreditService->syncPerson($people, $data->getBoolean('dryRun'), $request->getLocale()),
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/movies', name: 'movies')]
    public function adminMovies(Request $request): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        $movies = $this->movieRepository->adminMovies($request->getLocale(), $page, $sort, $order, $limit);
        $movieCount = $this->movieRepository->count();
        $pageCount = ceil($movieCount / $limit);

        $logoUrl = $this->imageConfiguration->getUrl('logo_sizes', 3);
        $movies = array_map(function ($m) use ($logoUrl) {
            $m['origin_country'] = json_decode($m['origin_country'], true);
            $p = $m['provider'] ? explode('|', $m['provider']) : [null, null];

            $m['provider_logo'] = $this->providerService->getProviderLogoFullPath($p[1], $logoUrl);
            $m['provider_name'] = $p[0];
            return $m;
        }, $movies);

        $pagination = $this->generateLinks($pageCount, $page, $this->generateUrl('admin_movies'), [
            's' => $sort,
            'o' => $order,
            'l' => $limit,
        ]);

        return $this->render('admin/index.html.twig', [
            'movies' => $movies,
            'movieCount' => $movieCount,
            'pagination' => $pagination,
            'page' => $page,
            'limit' => $limit,
            'pageCount' => $pageCount,
            'sort' => $sort,
            'order' => $order,
        ]);
    }

    #[Route('/movie/append', name: 'movie_append', methods: ['POST'])]
    public function adminMovieAppend(Request $request): Response
    {
        $data = $request->request->all();

        $movieId = $data['id'];
        $extra = $data['append_to_response'];
        $page = $data['page'] ?? null;
        $include_image_language = $data['include_image_language'] ?? null;
        $language = $data['language'] ?? null;

        $params = "";
        switch ($extra) {
            case 'changes':
                $endDate = $data['end_date'] ?? null;
                $startDate = $data['start_date'] ?? null;
                $params = "page=$page&start_date=$startDate&end_date=$endDate";
                break;
            case 'videos':
            case 'credits':
                $params = ($language ? "language=$language" : "");
                break;
            case 'images':
                $params = ($include_image_language ? "include_image_language=$include_image_language" : "") . ($language ? "language=$language" : "");
                break;
            case 'lists':
            case 'reviews':
                $params = "page=$page" . ($language ? "&language=$language" : "");
                break;
        }

        $results = json_decode($this->tmdbService->getMovieExtras($movieId, $extra, $params), true);

        return $this->render('_blocks/admin/_movie_append_results.html.twig', [
                'extra' => $extra,
                'results' => $results,
                'urls' => [
                    'backdrop' => $this->imageConfiguration->getUrl('backdrop_sizes', 2),//w1280
                    'logo' => $this->imageConfiguration->getUrl('logo_sizes', 5), // w500
                    'poster' => $this->imageConfiguration->getUrl('poster_sizes', 5), // w780
                    'still' => $this->imageConfiguration->getUrl('still_sizes', 2), // w300
                    'profile' => $this->imageConfiguration->getUrl('profile_sizes', 2), // h632
                ],
            ]
        );
    }

    /**
     * @throws DateMalformedStringException
     * @throws Exception
     */
    #[Route('/movie/{id}', name: 'movie_edit')]
    public function adminMovieEdit(Request $request, int $id): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        $movie = $this->movieRepository->adminMovieById($id);
        if (!$movie) {
            throw $this->createNotFoundException('Series not found');
        }

        $tmdbMovie = json_decode(
            $this->tmdbService->getMovie(
                $movie['tmdb_id'],
                $request->getLocale()
            /*, ["images", "videos", "credits", "watch/providers", "content/ratings", "keywords", "similar", "translations"]*/),
            true);

        $logoUrl = $this->imageConfiguration->getUrl('logo_sizes', 3);
        $movie['origin_country'] = json_decode($movie['origin_country'], true);

        $movieImages = $this->movieRepository->movieImagesById($id);
        $movieLocalizedNames = $this->movieRepository->movieLocalizedNames($id);
        $movieLocalizedOverviews = $this->movieRepository->movieLocalizedOverviews($id);
        $movieDirectLinks = array_map(function ($swl) use ($logoUrl) {
            $swl['provider_logo'] = $this->providerService->getProviderLogoFullPath($swl['provider_logo'], $logoUrl);
            return $swl;
        }, $this->movieRepository->movieDirectLinks($id));

        $movieLink = $this->generateAdminUrl($this->generateUrl('admin_movies'), [
            'l' => $limit,
            'o' => $order,
            'p' => $page,
            's' => $sort,
        ]);
        $movie['release_types'] = [
            '1' => 'Premiere',
            '2' => 'Theatrical (limited)',
            '3' => 'Theatrical',
            '4' => 'Digital',
            '5' => 'Physical',
            '6' => 'TV',
        ];
        $now = $this->dateService->getNowImmutable("Europe/Paris", true);
        $start = $now->modify('-14 days');
        $movie['append_to_response'] = 'translations';
        $appendToResponse = [
            'Changes' => ['value' => 'changes', 'extra_fields' => ['end_date' => $now->format("Y-m-d"), 'start_date' => $start->format("Y-m-d"), 'page' => 1]], // +page
            'Credits' => ['value' => 'credits', 'extra_fields' => ['language' => 'en-US']], // +language
            'External IDs' => ['value' => 'external_ids', 'extra_fields' => []],
            'Images' => ['value' => 'images', 'extra_fields' => ['include_image_language' => 'fr,null', 'language' => '']], // +include_image_language (specify a comma-separated list of ISO-639-1 values to query, for example, en,null), language
            'Keywords' => ['value' => 'keywords', 'extra_fields' => []],
            'Lists' => ['value' => 'lists', 'extra_fields' => ['language' => 'en-US', 'page' => 1]], // +language, page
            'Release Dates' => ['value' => 'release_dates', 'extra_fields' => []], // see $movie['release_types']
            'Reviews' => ['value' => 'reviews', 'extra_fields' => ['language' => 'en-US', 'page' => 1]], // +language, page
            'Translations' => ['value' => 'translations', 'extra_fields' => []],
            'Videos' => ['value' => 'videos', 'extra_fields' => ['language' => 'en-US']], // +language
            'Watch Providers' => ['value' => 'watch/providers', 'extra_fields' => []],
        ];

        return $this->render('admin/index.html.twig', [
            'movieLink' => $movieLink,
            'movie' => $movie,
            'tmdbMovie' => $tmdbMovie,
            'movieImages' => $movieImages,
            'movieLocalizedNames' => $movieLocalizedNames,
            'movieLocalizedOverviews' => $movieLocalizedOverviews,
            'movieDirectLinks' => $movieDirectLinks,
            'appendToResponse' => $appendToResponse,
            'appendToResponseDates' => ['end_date' => $now->format("Y-m-d"), 'start_date' => $start->format("Y-m-d")],
            'languages' => Languages::getNames(),
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/providers', name: 'providers')]
    public function adminProviders(Request $request): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        $providers = $this->watchProviderRepository->adminProviders($page, $sort, $order, $limit);
        $providerCount = $this->watchProviderRepository->count();
        $pageCount = ceil($providerCount / $limit);
        $logoUrl = $this->imageConfiguration->getUrl('logo_sizes', 3);
        $providers = array_map(function ($p) use ($logoUrl) {
            $p['custom_provider'] = str_starts_with($p['logo_path'], '+');
            $p['logo_path'] = $this->providerService->getProviderLogoFullPath($p['logo_path'], $logoUrl);
            $p['display_priorities'] = json_decode($p['display_priorities'], true);
            return $p;
        }, $providers);
        $pagination = $this->generateLinks($pageCount, $page, $this->generateUrl('admin_providers'), [
            's' => $sort,
            'o' => $order,
            'l' => $limit,
        ]);

        return $this->render('admin/index.html.twig', [
            'providers' => $providers,
            'providerCount' => $providerCount,
            'pagination' => $pagination,
            'page' => $page,
            'limit' => $limit,
            'pageCount' => $pageCount,
            'sort' => $sort,
            'order' => $order,
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/provider/{id}', name: 'provider_edit')]
    public function adminProviderEdit(Request $request, int $id): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        $provider = $this->watchProviderRepository->adminProviderById($id);
        if (!$provider) {
            throw $this->createNotFoundException('Provider not found');
        }

        $logoUrl = $this->imageConfiguration->getUrl('logo_sizes', 5); // w500
        $provider['custom_provider'] = str_starts_with($provider['logo_path'], '+');
        $provider['logo_path'] = $this->providerService->getProviderLogoFullPath($provider['logo_path'], $logoUrl);
        $provider['display_priorities'] = json_decode($provider['display_priorities'], true);

        $tvProviderList = json_decode(
            $this->tmdbService->getTvWatchProviderList($request->getLocale()),
            true
        );
        $tvProvider = array_find($tvProviderList['results'], function ($p) use ($provider) {
            return $p['provider_id'] === $provider['provider_id'];
        });
        if ($tvProvider) {
            $tvProvider['logo_path'] = $this->providerService->getProviderLogoFullPath($tvProvider['logo_path'], $logoUrl);
        }

        $providersLink = $this->generateAdminUrl($this->generateUrl('admin_providers'), [
            'l' => $limit,
            'o' => $order,
            'p' => $page,
            's' => $sort,
        ]);

        return $this->render('admin/index.html.twig', [
            'providersLink' => $providersLink,
            'provider' => $provider,
            'tvProvider' => $tvProvider,
            'logoUrl' => $logoUrl,
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/filming/locations', name: 'filming_locations')]
    public function adminFilmingLocations(Request $request): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        // Implement the logic to fetch filming locations from the database or an API.
        // For now, we will return an empty array as a placeholder.
        $locations = $this->filmingLocationRepository->adminLocations($page, $sort, $order, $limit);
        $locationCount = $this->filmingLocationRepository->count(['isSeries' => true]);
        $pageCount = ceil($locationCount / $limit);

        $locations = array_map(function ($l) {
            $l['created_at'] = $this->dateService->formatDateRelativeMedium($l['created_at'], 'UTC') . " " . $this->translator->trans('at') . " " . substr($l['created_at'], 11, 5);
            if (!is_numeric($l['created_at'][0])) $l['created_at'] = ucfirst($l['created_at']);
            $l['updated_at'] = $this->dateService->formatDateRelativeMedium($l['updated_at'], 'UTC') . " " . $this->translator->trans('at') . " " . substr($l['updated_at'], 11, 5);
            if (!is_numeric($l['updated_at'][0])) $l['updated_at'] = ucfirst($l['updated_at']);
            $l['origin_country'] = json_decode($l['origin_country'], true);
            return $l;
        }, $locations);

        $pagination = $this->generateLinks($pageCount, $page, $this->generateUrl('admin_filming_locations'), [
            's' => $sort,
            'o' => $order,
            'l' => $limit,
        ]);

        return $this->render('admin/index.html.twig', [
            'locations' => $locations,
            'locationCount' => $locationCount,
            'pagination' => $pagination,
            'page' => $page,
            'limit' => $limit,
            'pageCount' => $pageCount,
            'sort' => $sort,
            'order' => $order,
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/filming/location/{id}', name: 'filming_location_edit')]
    public function adminFilmingLocationEdit(Request $request, int $id): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        $location = $this->filmingLocationRepository->getOne("SELECT fl.*, fli.path as still_path FROM filming_location fl LEFT JOIN filming_location_image fli on fl.id = fli.filming_location_id WHERE fl.id = $id");
        if (!$location) {
            throw $this->createNotFoundException('Filming location not found');
        }
        $location['origin_country'] = json_decode($location['origin_country'], true);
        $location['created_at'] = $this->dateService->formatDateRelativeShort($location['created_at'], 'Europe/Paris') . " " . $this->translator->trans('at') . " " . substr($location['created_at'], 11, 5);
        if (!is_numeric($location['created_at'][0])) {
            $location['created_at'] = ucfirst($location['created_at']);
        }
        $location['updated_at'] = $this->dateService->formatDateRelativeShort($location['updated_at'], 'Europe/Paris') . " " . $this->translator->trans('at') . " " . substr($location['updated_at'], 11, 5);
        if (!is_numeric($location['updated_at'][0])) {
            $location['updated_at'] = ucfirst($location['updated_at']);
        }

        $locationImages = $this->filmingLocationRepository->locationImages([$id]);
        $location['images'] = array_map(function ($img) {
            return [
                'id' => $img['id'],
                'path' => $img['path'],
            ];
        }, $locationImages);

        $filmingLocationsLink = $this->generateAdminUrl($this->generateUrl('admin_filming_locations'), [
            'l' => $limit,
            'o' => $order,
            'p' => $page,
            's' => $sort,
        ]);

        return $this->render('admin/index.html.twig', [
            'filmingLocationsLink' => $filmingLocationsLink,
            'location' => $location,
            'images' => $location['images'],
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/points-of-interest', name: 'points_of_interest')]
    public function adminPointOfInterests(#[CurrentUser] User $user, Request $request): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        // Implement the logic to fetch filming locations from the database or an API.
        // For now, we will return an empty array as a placeholder.
        $pois = $this->pointOfInterestRepository->adminPointsOfInterest($page, $sort, $order, $limit);
        $poiCount = $this->pointOfInterestRepository->count();
        $pageCount = ceil($poiCount / $limit);

        $pointOfInterestImages = $this->pointOfInterestImageRepository->poiImages(array_column($pois, 'id'));
        $pointOfInterestCategories = $this->pointOfInterestCategoryRepository->poiCategories(array_column($pois, 'id'));
        $poiImages = [];
        foreach ($pointOfInterestImages as $image) {
            $poiImages[$image['point_of_interest_id']][] = $image;
        }
        $poiCategories = [];
        foreach ($pointOfInterestCategories as $category) {
            $poiCategories[$category['point_of_interest_id']][] = $category;
        }

        // Bounding box → center
        if (count($pois) == 1) {
            $loc = $pois[0];
            $bounds = [[$loc['longitude'] + .1, $loc['latitude'] + .1], [$loc['longitude'] - .1, $loc['latitude'] - .1]];
        } else {
            $boundsArr = array_slice($pois, 0, 5);
            $minLat = min(array_column($boundsArr, 'latitude'));
            $maxLat = max(array_column($boundsArr, 'latitude'));
            $minLng = min(array_column($boundsArr, 'longitude'));
            $maxLng = max(array_column($boundsArr, 'longitude'));
            $bounds = [[$maxLng + .1, $maxLat + .1], [$minLng - .1, $minLat - .1]];
        }
        foreach ($pois as &$poi) {
            $poi['created_at_string'] = $this->dateService->formatDateRelativeMedium($poi['created_at'], 'UTC') . " " . $this->translator->trans('at') . " " . substr($poi['created_at'], 11, 5);
            if (!is_numeric($poi['created_at_string'][0])) $poi['created_at_string'] = ucfirst($poi['created_at_string']);
            $poi['updated_at_string'] = $this->dateService->formatDateRelativeMedium($poi['updated_at'], 'UTC') . " " . $this->translator->trans('at') . " " . substr($poi['updated_at'], 11, 5);
            if (!is_numeric($poi['updated_at_string'][0])) $poi['updated_at_string'] = ucfirst($poi['updated_at_string']);
            $poi['images'] = $poiImages[$poi['id']] ?? [];
            $poi['categories'] = $poiCategories[$poi['id']] ?? [];
        }

        $pagination = $this->generateLinks($pageCount, $page, $this->generateUrl('admin_points_of_interest'), [
            's' => $sort,
            'o' => $order,
            'l' => $limit,
        ]);

//        $form = $this->createForm(PointOfInterestForm::class, null, [
//            'action' => $this->generateUrl('admin_points_of_interest'),
//            'method' => 'POST',
//        ]);
        $data = [
            'hiddenFields' => [
                ['item' => 'hidden', 'name' => 'crud-type', 'value' => 'create'],
                ['item' => 'hidden', 'name' => 'crud-id', 'value' => 0],
            ],
            'rows' => [
                [
                    ['item' => 'input', 'name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
                    ['item' => 'input', 'name' => 'city', 'label' => 'City', 'type' => 'text', 'required' => true],
                ],
                [
                    ['item' => 'input', 'name' => 'address', 'label' => 'Address', 'type' => 'text', 'required' => true],
                    ['item' => 'select', 'name' => 'country', 'label' => 'Country', 'options' => Countries::getNames(), 'placeholder' => 'Select a country', 'required' => true],
                ],
                [
                    ['item' => 'textarea', 'name' => 'description', 'label' => 'Description', 'rows' => '5', 'required' => false],
                ],
            ],
        ];
        $addLocationForm = $this->renderView('_blocks/forms/_add_location_form.html.twig', $data);
        $editLocationImagesForm = $this->renderView('_blocks/forms/_edit_location_images_form.html.twig', $data);
        $emptyPoi = $this->seriesService->newPoi($user);

        return $this->render('admin/index.html.twig', [
            'pois' => [
                'list' => $pois,
                'count' => $poiCount,
                'bounds' => $bounds,
                'emptyPoi' => $emptyPoi,
            ],
            'mapSettings' => $this->settingsRepository->findOneBy(['name' => 'mapbox']),
            'addLocationForm' => $addLocationForm,
            'editLocationImagesForm' => $editLocationImagesForm,
            'emptyPoi' => $emptyPoi,
            'categories' => $this->getPoiCategories(),
            'countries' => $this->getPoiCountries($pois),
            'pagination' => $pagination,
            'page' => $page,
            'limit' => $limit,
            'pageCount' => $pageCount,
            'sort' => $sort,
            'order' => $order,
        ]);
    }

    #[Route('/point-of-interest/edit/{id}', name: 'point_of_interest_edit')]
    public function adminPointOfInterestEdit(Request $request, int $id): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        $poi = $this->pointOfInterestRepository->adminPointOfInterest($id);
        if (!$poi) {
            throw $this->createNotFoundException('Point of Interest not found');
        }
        $poi['created_at'] = $this->dateService->formatDateRelativeShort($poi['created_at'], 'Europe/Paris') . " " . $this->translator->trans('at') . " " . substr($poi['created_at'], 11, 5);
        if (!is_numeric($poi['created_at'][0])) {
            $poi['created_at'] = ucfirst($poi['created_at']);
        }
        $poi['updated_at'] = $this->dateService->formatDateRelativeShort($poi['updated_at'], 'Europe/Paris') . " " . $this->translator->trans('at') . " " . substr($poi['updated_at'], 11, 5);
        if (!is_numeric($poi['updated_at'][0])) {
            $poi['updated_at'] = ucfirst($poi['updated_at']);
        }
        $poiImages = $this->pointOfInterestRepository->adminPointOfInterestImages($id);
        $poi['images'] = array_map(function ($img) {
            return [
                'id' => $img['id'],
                'path' => $img['path'],
            ];
        }, $poiImages);
        $poiLink = $this->generateAdminUrl($this->generateUrl('admin_points_of_interest'), [
            'l' => $limit,
            'o' => $order,
            'p' => $page,
            's' => $sort,
        ]);
        return $this->render('admin/index.html.twig', [
            'poiLink' => $poiLink,
            'poi' => $poi,
            'images' => $poiImages,
        ]);
    }

    #[Route('/point-of-interest/add', name: 'point_of_interest_add', methods: ['POST'])]
    public function adminPointOfInterestAdd(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $inputBag = $request->getPayload()->all();
        $files = $request->files->all();

        $messages = [];

        if (empty($inputBag) && empty($files)) {
            return new JsonResponse([
                'status' => 'success',
                'message' => $this->translator->trans('No data received'),
            ]);
        }

        $imageFiles = [];
        foreach ($files as $key => $file) {
            if ($file instanceof UploadedFile) {
                // Est-ce qu'il s'agit d'une image ?
                $mimeType = $file->getMimeType();
                if (str_starts_with($mimeType, 'image')) {
                    $imageFiles[$key] = $file;
                }
            }
        }

        $inputBag = array_filter($inputBag, fn($key) => $key != "google-map-url", ARRAY_FILTER_USE_KEY);

        $crudType = $inputBag['crud-type'];
        $new = $crudType === 'create';
        $crudId = $inputBag['crud-id'];
        $now = $this->dateService->getNowImmutable("Europe/Paris");

        if (!$new)
            $poi = $this->pointOfInterestRepository->findOneBy(['id' => $crudId]);
        else
            $poi = null;

        $inputBag['latitude'] = str_replace(',', '.', $inputBag['latitude']);
        $inputBag['longitude'] = str_replace(',', '.', $inputBag['longitude']);

        $address = $inputBag['address'] ?? '';
        $city = $inputBag['city'] ?? '';
        $description = $inputBag['description'] ?? '';
        $latitude = $inputBag['latitude'] = floatval($inputBag['latitude']);
        $longitude = $inputBag['longitude'] = floatval($inputBag['longitude']);
        $name = $inputBag['name'];
        $originCountry = $inputBag['country'] ?? 'FR';

        if ($crudType === 'create') {// Toutes les images
            $images = array_filter($inputBag, fn($key) => str_contains($key, 'image-url'), ARRAY_FILTER_USE_KEY);
        } else { // Images supplémentaires (voyez le '-' dans le nom de la clé)
            $images = array_filter($inputBag, fn($key) => str_contains($key, 'image-url-'), ARRAY_FILTER_USE_KEY);
        }
        $images = array_filter($images, fn($image) => $image != '' and $image != "undefined");
// TODO: Vérifier le code suivant
        $firstImageIndex = 1;
        if ($poi) {
            // Récupérer les images existantes et les compter
            $existingAdditionalImages = $this->pointOfInterestImageRepository->findBy(['pointOfInterest' => $poi]);
            $firstImageIndex += count($existingAdditionalImages);
        }
// Fin du code à vérifier

        if (!$poi) {
            $poi = new PointOfInterest($user, $name, $address, $city, $originCountry, $description, $latitude, $longitude, $now);
        } else {
            $poi->update($name, $address, $city, $originCountry, $description, $latitude, $longitude, $now);
        }
        $this->pointOfInterestRepository->save($poi, true);

        $n = $firstImageIndex;
        /****************************************************************************************
         * En mode dev, on peut ajouter des FilmingLocationImage sans passer par le             *
         * téléversement : "~/some picture.webp"                                                *
         * SINON :                                                                              *
         * Images ajoutées avec Url (https://website/some-pisture.png)                          *
         * ou par glisser-déposer ("blob:https://website/71698467-714e-4b2e-b6b3-a285619ea272") *
         ****************************************************************************************/
        foreach ($images as $fieldName => $imageUrl) {
            if (str_starts_with($imageUrl, '~/')) {
                $image = str_replace('~/', '/', $imageUrl);
            } else {
                if (str_starts_with('blob:', $imageUrl)) {
//                    $this->blobs[$name . '-blob'] = $data[$name . '-blob'];
                    $image = $this->imageService->blobToWebp2($inputBag[$fieldName . '-blob'], $name, $city, $n, '/public/images/poi/');
                } else {
                    $image = $this->imageService->urlToWebp($imageUrl, $name, $city, $n, '/public/images/poi/');
                }
            }
            if ($image) {
                $poiImage = new PointOfInterestImage($poi, $image, "", $now);
                $this->pointOfInterestImageRepository->save($poiImage, true);

                if ($crudType === 'create' && $n == 1) {
                    $poi->setStill($poiImage);
                    $this->pointOfInterestRepository->save($poi, true);
                }
                $n++;
            }
        }

        /******************************************************************************
         * Images ajoutées depuis des fichiers locaux (type : UploadedFile)           *
         ******************************************************************************/
        foreach ($imageFiles as $key => $file) {
            $image = $this->imageService->fileToWebp($file, $name, $city, $n, '/images/poi/');
            if ($image) {
                $poiImage = new PointOfInterestImage($poi, $image, "", $now);
                $this->pointOfInterestImageRepository->save($poiImage, true);

                if ($key === 'image-file') { // la vignette
                    $poi->setStill($poiImage);
                    $this->pointOfInterestRepository->save($poi, true);
                }
                $n++;
            }
        }

        $messages[0] = $this->translator->trans('Point of interest added successfully');
        if ($n > $firstImageIndex) {
            $addedImageCount = $n - $firstImageIndex;
            $messages[] = $addedImageCount . $addedImageCount > 1 ? ' images ajoutées' : ' image ajoutée';
        }

        return new JsonResponse([
            'status' => 'success',
            'messages' => $messages,
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/videos/youtube', name: 'videos_youtube')]
    public function videos(Request $request): Response
    {
        list($sort, $order, $page, $limit) = $this->getParameters($request);

        // Implement the logic to fetch filming locations from the database or an API.
        // For now, we will return an empty array as a placeholder.
        $videos = $this->videoRepository->adminVideos($page, $sort, $order, $limit);
        $videoCount = $this->videoRepository->count();
        $pageCount = ceil($videoCount / $limit);

        $videos = array_map(function ($v) {
            $v['published_at'] = $this->dateService->formatDateRelativeMedium($v['published_at'], 'UTC') . " " . $this->translator->trans('at') . " " . substr($v['published_at'], 11, 5);
            if (!is_numeric($v['published_at'][0])) $v['published_at'] = ucfirst($v['published_at']);
            $v['updated_at'] = $this->dateService->formatDateRelativeMedium($v['updated_at'], 'UTC') . " " . $this->translator->trans('at') . " " . substr($v['updated_at'], 11, 5);
            if (!is_numeric($v['updated_at'][0])) $v['updated_at'] = ucfirst($v['updated_at']);
            $v['duration'] = $this->youtubeController->formatDuration($v['duration']);
            return $v;
        }, $videos);

        $pagination = $this->generateLinks($pageCount, $page, $this->generateUrl('admin_videos_youtube'), [
            's' => $sort,
            'o' => $order,
            'l' => $limit,
        ]);

        return $this->render('admin/index.html.twig', [
            'videos' => $videos,
            'videoCount' => $videoCount,
            'pagination' => $pagination,
            'page' => $page,
            'limit' => $limit,
            'pageCount' => $pageCount,
            'sort' => $sort,
            'order' => $order,
        ]);
    }

    #[Route('/youtube/{id}', name: 'video_youtube_edit')]
    public function videoEdit(int $id): Response
    {
        $video = $this->videoRepository->find($id);
        if (!$video) {
            throw $this->createNotFoundException('Video not found');
        }
        $categories = $this->categoryRepository->findAll();

        $publishedDate = $video->getPublishedAt();
        $publishedAt = $this->dateService->formatDateRelativeShort($publishedDate->format('Y-m-d H:i:s'), 'Europe/Paris');
        if (is_numeric($publishedAt[0])) {
            $publishedAt = $this->translator->trans("Published at") . ' ' . $publishedAt;
        } else {
            $publishedAt = $this->translator->trans("Published") . ' ' . $publishedAt;
        }

        return $this->render('youtube/show.html.twig', [
            'userVideo' => null,
            'video' => $video,
            'publishedAt' => $publishedAt,
            'categories' => $categories,
            'previousVideo' => null,
            'nextVideo' => null,
        ]);
    }

    private function getPoiCategories(): array
    {
        $categories = array_map(function ($category) {
            $category['name'] = $this->translator->trans($category['name']);
            return $category;
        }, $this->pointOfInterestCategoryRepository->all());
        usort($categories, function ($a, $b) {
            return $a['name'] <=> $b['name'];
        });
        return $categories;
    }

    private function getPoiCountries(array $pois): array
    {
        $countries = [];
        foreach (array_unique(array_column($pois, 'origin_country')) as $c) {
            $countries[] = [
                'code' => $c,
                'name' => Countries::getName($c)
            ];
        }
        usort($countries, function ($a, $b) {
            return $a['name'] <=> $b['name'];
        });
        return $countries;
    }

    private function getParameters(Request $request): array
    {
        return [
            $request->query->get('s', 'id'),
            $request->query->get('o', 'desc'),
            $request->query->getInt('p', 1),
            $request->query->getInt('l', 25) // Default limit is 25,
        ];
    }

    public function generateLinks(int $totalPages, int $currentPage, string $route, array $queryParams = []): string
    {
        if ($totalPages <= 1) {
            return ''; // No need to display pagination if there's only one page.
        }

        $paginationHtml = '<div class="pagination">';

        // Add "Previous" button
        if ($currentPage > 1) {
            $paginationHtml .= $this->generateLink($currentPage - 1, $this->translator->trans('Previous page'), $route, $queryParams);
        }

        // Display pages 1-4
        for ($page = 1; $page <= min(4, $totalPages); $page++) {
            $activeClass = ($page === $currentPage) ? ' active' : '';
            $paginationHtml .= $this->generateLink($page, (string)$page, $route, $queryParams, $activeClass);
        }

        // If we're past page 4, add an ellipsis
        if ($totalPages > 4 && $currentPage > 4) {
            $paginationHtml .= '<span>...</span>';
        }

        // Add the current page and a couple of neighbors if we're past page 4
        $startPage = max(5, $currentPage);
        $endPage = min($currentPage + 1, $totalPages - 1);  // Stop one before the last page

        for ($page = $startPage; $page <= $endPage; $page++) {
            $activeClass = ($page === $currentPage) ? ' active' : '';
            $paginationHtml .= $this->generateLink($page, (string)$page, $route, $queryParams, $activeClass);
        }

        // Add ellipsis before the last page, if necessary
        if ($endPage < $totalPages - 1) {
            $paginationHtml .= '<span>...</span>';
        }

        // Add the last page link
        if ($totalPages > 4) {
            $activeClass = ($totalPages === $currentPage) ? ' active' : '';
            $paginationHtml .= $this->generateLink($totalPages, (string)$totalPages, $route, $queryParams, $activeClass);
        }

        // Add "Next" button
        if ($currentPage < $totalPages) {
            $paginationHtml .= $this->generateLink($currentPage + 1, $this->translator->trans('Next page'), $route, $queryParams);
        }

        $paginationHtml .= '</div>';

        return $paginationHtml;
    }

    private function generateLink(int $page, string $label, string $route, array $queryParams, string $activeClass = ''): string
    {
        $queryParams['p'] = $page;
        $url = $route . '?' . http_build_query($queryParams);
        return '<a href="' . $url . '" class="page' . $activeClass . '">' . $label . '</a>';
    }

    private function generateAdminUrl(string $route, array $queryParams): string
    {
        return $route . '?' . http_build_query($queryParams);
    }
}
