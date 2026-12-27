<?php

namespace App\Api;

use App\Entity\Settings;
use App\Entity\UserSeries;
use App\Repository\SeriesRepository;
use App\Repository\SettingsRepository;
use App\Service\DateService;
use App\Service\ImageConfiguration;
use App\Service\SeriesUpdateService;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[Route('/api/series', name: 'api_series_')]
class ApiSeriesUpdates extends AbstractController
{
    public function __construct(
        private readonly DateService           $dateService,
//        private readonly ImageConfiguration    $imageConfiguration,
        private readonly SeriesRepository      $seriesRepository,
        private readonly SeriesUpdateService   $seriesUpdateService,
        private readonly SettingsRepository    $settingsRepository,
    )
    {
    }

    /**
     * @throws \DateMalformedStringException
     * @throws Exception
     */
    #[Route('/batch/update', name: 'update_series', methods: ['POST'])]
    public function update(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $ids = $data['ids'];
        $force = $data['force'] ?? false;
        $units = $data['units'];
        $following = $data['following'] ?? false;
        $blockStart = intval($data['blockStart']);
        $blockEnd = intval($data['blockEnd']);

        $results = [];

        if ($following && count($ids) > 1) {
            return $this->json(['error' => 'Following is only available for one series']);
        }
        if ($following) {
            $first = array_first($ids);
            $id = $first['id'];
            $ids = $this->seriesRepository->followingSeries($id);
            $blockStart = 0;
            $blockEnd = count($ids) - 1;
//            return $this->json(['debug' => 'Following result', 'first' => $first, 'ids' => $ids, 'blockStart' => $blockStart, 'blockEnd' => $blockEnd]);
        }

        $progress = !$blockStart ? 0 : $blockEnd;
        if (!$progress) {
            $data = $this->getDates($progress);
        }

        foreach ($ids as $item) {
            $now = $this->dateService->getNowImmutable('UTC');

            $updates = [];
            $series = $this->seriesRepository->find($item['id']);
            if (!$series) {
                $results[] = [
                    'check' => 'Not found',
                    'id' => $item['id'],
                    'name' => 'Unknown in database',
                    'localizedName' => '',
                    'updates' => [],
                    'lastUpdate' => ucfirst($this->dateService->formatDateRelativeLong($now->format('Y-m-d H:i:s'), "Europe/Paris")),
                ];
                continue;
            }

            $results[] = $this->seriesUpdateService->update($item,  $updates, $force);
        }

        if ($progress) {
            $data = $this->getDates($progress);
        }

        $lastUpdate = $this->dateService->newDateFromTimestamp((int)($data['end date'] / 1000) ?? 0, "UTC")->format("Y-m-d H:i:s");
        $lastUpdateString = $this->dateService->formatDateRelativeLong($lastUpdate, "Europe/Paris", $request->getLocale());
        $lastDuration = (int)($data['end date'] - $data['start date']) / 1000;
        $lastDurationString = $this->dateService->getDurationString($lastDuration, $units);

        return new JsonResponse([
            'status' => 'success',
            'results' => $results,
            'progressInfos' => [
                'progress' => $progress,
                'endDate' => $lastUpdateString,
                'duration' => $lastDurationString,
            ]
        ]);
    }

    /**
     * @throws Exception
     */
    #[Route('/batch/ids', name: 'update_ids', methods: ['GET'])]
    public function get(): JsonResponse
    {
        return new JsonResponse(['ids' => $this->seriesRepository->getSeriesIdsForUpdates()]);
    }

    private function getDates(int $progress): array
    {
        $settings = $this->settingsRepository->findOneBy(['name' => 'series updates']);
        if (!$settings) {
            $settings = new Settings(null, 'series updates', ['start date' => null, 'end date' => null]);
        }

        $date = new DateTimeImmutable();
        $milli = (int)$date->format('Uv');

        if ($progress == 0) {
            $settings->setData(['start date' => $milli, 'end date' => null]);
        } else {
            $settings->setData(['start date' => $settings->getData()['start date'], 'end date' => $milli]);
        }
        $this->settingsRepository->save($settings, true);

        return $settings->getData();
    }

//    private function userToHTML(UserSeries $us): string
//    {
//        $user = $us->getUser();
//        $username = htmlspecialchars($user->getUsername() ?: 'Unknown User');
//        $userId = $user->getId() ?: 0;
//        $avatar = '/images/users/avatars/' . $user->getAvatar() ?: 'default.png';
//        return '<div class="user"><div class="avatar"><img src="' . $avatar . '" alt="' . $username . '"></div><div class="name">' . $username . '</div><div class="badge" data-title="User ID: ' . $userId . '">' . $userId . '</div></div>';
//    }
}