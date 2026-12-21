<?php

namespace App\Api;

use App\Entity\Settings;
use App\Entity\UserList;
use App\Repository\SeriesRepository;
use App\Repository\SettingsRepository;
use App\Repository\UserListRepository;
use App\Service\UserListService;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\DependencyInjection\Attribute\AutowireMethodOf;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/api/series/list', name: 'api_series_list_')]
readonly class ApiSeriesList
{
    public function __construct(
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure             $json,
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure             $getUser,
        private TranslatorInterface $translator,
        private SeriesRepository    $seriesRepository,
        private SettingsRepository  $settingsRepository,
        private UserListRepository  $userListRepository,
        private UserListService     $userListService,
    )
    {
    }

    #[Route('/get/lists', name: 'get_lists', methods: ['POST'])]
    public function list(Request $request): Response
    {
        $inputBag = $request->getPayload();
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'get' => false,
            ]);
        }
        $tmdbId = $inputBag->getInt('tmdbId', -1);
        if ($tmdbId === -1) {
            return ($this->json)([
                'ok' => true,
                'get' => false,
                'error' => 'Invalid parameter.',
            ]);
        }
        $series = $this->seriesRepository->findOneBy(['tmdbId' => $tmdbId]);
        $userLists = array_map(function ($list) {
            return [
                'id' => $list->getId(),
                'name' => $list->getName(),
                'description' => $list->getDescription(),
                'updatedAt' => $list->getUpdatedAt()?->format(DATE_ATOM),
            ];
        }, $this->userListRepository->findBy(['user' => $user], ['updatedAt' => 'DESC']));
        $seriesLists = array_map(function ($list) {
            return [
                'id' => $list->getId(),
                'name' => $list->getName(),
                'description' => $list->getDescription(),
                'updatedAt' => $list->getUpdatedAt()?->format(DATE_ATOM),
            ];
        }, $series ? $series->getUserLists()->toArray() : []);

        return ($this->json)([
            'ok' => true,
            'get' => true,
            'userLists' => $userLists,
            'seriesLists' => $seriesLists,
            'seriesListIds' => $series ? array_map(fn($list) => $list->getId(), $series->getUserLists()->toArray()) : [],
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/get/list', name: 'get_list', methods: ['POST'])]
    public function get(Request $request): Response
    {
        $user = ($this->getUser)();
        $locale = $request->getLocale();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'get_list' => false,
                'error' => 'Unauthorized',
            ]);
        }
        $inputBag = $request->getPayload();
        $userListId = $inputBag->getInt('userListId');
        if (!$userListId) {
            return ($this->json)([
                'ok' => true,
                'get_list' => false,
                'error' => 'Invalid parameters',
            ]);
        }

        $result = $this->userListService->getUserList($user, $userListId, $locale);

        return ($this->json)([
            'ok' => true,
            'get_list' => true,
            'infos' => $result['userList'],
            'list' => $result['userListContent'],
            'years' => $result['years'],
            'translations' => [
                'bookmarked' => $this->translator->trans('This series has been added to one or more lists'),
                'li.add' => $this->translator->trans('Add to a list'),
                'li.fav' => $this->translator->trans('Mark as favorite'),
                'li.share' => $this->translator->trans('Share'),
                'All' => $this->translator->trans('All'),
            ]
        ]);
    }

    #[Route('/create', name: 'create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $inputBag = $request->getPayload();
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'create' => false,
                'error' => 'Unauthorized',
            ]);
        }
        $name = $inputBag->get('name', '');
        $description = $inputBag->get('description', '');
        $public = $inputBag->getBoolean('public');
        $add = $inputBag->getBoolean('add');
        $tmdbId = $inputBag->getInt('tmdbId', -1);
        if ($add && $tmdbId === -1) {
            return ($this->json)([
                'ok' => true,
                'create' => false,
                'error' => 'Invalid parameters',
            ]);
        }
        $userList = new UserList($user, $name, $description, $public);
        $this->userListRepository->save($userList, true);

        if ($add) {
            $series = $this->seriesRepository->findOneBy(['tmdbId' => $tmdbId]);
            if ($series) {
                $userList->addSeriesList($series);
                $userList->setUpdatedAt(new DateTimeImmutable());
                $this->userListRepository->save($userList, true);
            }
        }

        return ($this->json)([
            'ok' => true,
            'create' => true,
            'id' => $userList->getId(),
            'final_state' => $add ? $userList->getSeriesList()->contains($series) : null,
        ]);
    }

    #[Route('/update', name: 'update', methods: ['POST'])]
    public function update(Request $request): Response
    {
        $inputBag = $request->getPayload();
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'create' => false,
                'error' => 'Unauthorized',
            ]);
        }
        $name = $inputBag->get('name', '');
        $description = $inputBag->get('description', '');
        $public = $inputBag->getBoolean('public');
        $listId = $inputBag->getInt('listId', -1);
        if ($listId === -1) {
            return ($this->json)([
                'ok' => true,
                'update' => false,
                'error' => 'Invalid parameters',
            ]);
        }
        $userList = $this->userListRepository->find($listId);
        if (!$userList) {
            return ($this->json)([
                'ok' => true,
                'update' => false,
                'error' => 'Unauthorized',
            ]);
        }
        $userList->setName($name);
        $userList->setDescription($description);
        $userList->setPublic($public);
        $userList->setUpdatedAt(new DateTimeImmutable());
        $this->userListRepository->save($userList, true);

        return ($this->json)([
            'ok' => true,
            'update' => true,
            'id' => $userList->getId(),
            'final_state' => null,
        ]);
    }

    #[Route('/toggle', name: 'toggle', methods: ['POST'])]
    public function toggle(Request $request): Response
    {
        $inputBag = $request->getPayload();
        $userListId = $inputBag->getInt('userListId');
        $seriesId = $inputBag->getInt('seriesId');
        if (!$userListId || !$seriesId) {
            return ($this->json)([
                'ok' => true,
                'toggle' => false,
                'error' => 'Invalid parameters',
            ]);
        }
        $userList = $this->userListRepository->find($userListId);
        $series = $this->seriesRepository->findOneBy(['tmdbId' => $seriesId]);
        $user = ($this->getUser)();
        if (!$user || !$userList || $userList->getUser()->getId() !== $user->getId() || !$series) {
            return ($this->json)([
                'ok' => true,
                'toggle' => false,
                'error' => 'Unauthorized',
            ]);
        }
        if ($userList->getSeriesList()->contains($series)) {
            $userList->removeSeriesList($series);
        } else {
            $userList->addSeriesList($series);
        }
        $userList->setUpdatedAt(new DateTimeImmutable());
        $this->userListRepository->save($userList, true);

        return ($this->json)([
            'ok' => true,
            'toggle' => true,
            'final_state' => $userList->getSeriesList()->contains($series),
        ]);
    }

    #[Route('/save', name: 'add', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $user = ($this->getUser)();
        $data = json_decode($request->getContent(), true);
        $listId = $data['list_id'];
        $listYear = $data['list_year'];

        $settings = $this->settingsRepository->findOneBy(['user' => $user, 'key' => 'series_lists']);
        if (!$settings) {
            $settings = new Settings($user, 'series_lists', ['list_id' => 0, 'list_year' => 0]);
        }
        $settings->setValue(['list_id' => $listId, 'list_year' => $listYear]);
        $this->settingsRepository->save($settings, true);

        return ($this->json)([
            'ok' => true,
        ]);
    }

    #[Route('/remove', name: 'remove_from_watch_later', methods: ['GET'])]
    public function remove(Request $request): Response
    {
        $user = ($this->getUser)();
        $seeLaterList = $this->userListRepository->findOneBy(['user' => $user, 'mainMenu' => true]);
        if (!$seeLaterList) {
            return ($this->json)([
                'success' => false,
                'message' => $this->translator->trans('See later list not found'),
            ]);
        }

        $seriesId = $request->query->getInt('s');
        $series = $this->seriesRepository->findOneBy(['id' => $seriesId]);
        if (!$series) {
            return ($this->json)([
                'success' => false,
                'series_id' => $seriesId,
                'message' => $this->translator->trans('Series not found'),
            ]);
        }

        $seeLaterList->removeSeriesList($series);
        $this->userListRepository->save($seeLaterList, true);

        return ($this->json)([
            'success' => true,
            'message' => $this->translator->trans('Series removed from watch later list'),
        ]);
    }
}