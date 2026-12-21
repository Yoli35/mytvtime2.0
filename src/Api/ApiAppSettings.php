<?php

namespace App\Api;

use App\Entity\Settings;
use App\Entity\User;
use App\Repository\SettingsRepository;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\DependencyInjection\Attribute\AutowireMethodOf;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/** @method User|null getUser() */
#[Route('/api/settings', name: 'api_settings_')]
readonly class ApiAppSettings
{
    public function __construct(
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure            $json,
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure            $getUser,
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure            $renderView,
        private SettingsRepository $settingsRepository,
    )
    {
    }

    #[Route('/all', name: 'all', methods: ['GET'])]
    public function all(): Response
    {
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'read' => false,
            ]);
        }

        // All settings for user with name starting with 'app_'
        $settings = array_filter($this->settingsRepository->findBy(['user' => $user]), fn ($setting) => str_starts_with($setting->getName(), 'app_'));
        $results = [];
        foreach ($settings as $setting) {
            $results[] = [
                'name' => $setting->getName(),
                'value' => $setting->getData(),
            ];
        }

        return ($this->json)([
            'ok' => true,
            'read' => true,
            'settings' => $results,
        ]);
    }

    #[Route('/accent-color/read', name: 'accent_color_read', methods: ['GET'])]
    public function ACRead(): Response
    {
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'read' => false,
            ]);
        }

        $settings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'app_accent_color']);
        if (!$settings) {
            $settings = new Settings($user, 'app_accent_color', ['accent_color' => "#E0861F", 'default_color' => "#E0861F"]);
            $this->settingsRepository->save($settings, true);
        }
        $accentColor = $settings->getData()['accent_color'] ?? "#E0861F";
        $defaultColor = $settings->getData()['default_color'] ?? "#E0861F";

        return ($this->json)([
            'ok' => true,
            'read' => true,
            'value' => $accentColor,
            'default' => $defaultColor,
        ]);
    }

    #[Route('/accent-color/update', name: 'accent_color_update', methods: ['POST'])]
    public function ACUpdate(Request $request): Response
    {
        $inputBag = $request->getPayload();
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'update' => false,
            ]);
        }

        $settings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'app_accent_color']);
        $accentColor = $inputBag->get("accentColor");

        $data = $settings->getData();
        $data['accent_color'] = $accentColor;
        $settings->setData($data);
        $this->settingsRepository->save($settings, true);

        return ($this->json)([
            'ok' => true,
            'update' => true,
        ]);
    }

    /**
     * Read (GET) or update (POST) the navbar event countdown.
     * Stored under the name "app_event_clock" with data
     * ['display' => bool, 'labels' => ['en' => …, 'fr' => …, 'ko' => …], 'date' => ISO 8601 UTC string or null].
     */
    #[Route('/event-clock', name: 'event_clock', methods: ['GET', 'POST'])]
    public function eventClock(Request $request): Response
    {
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'read' => false,
                'update' => false,
            ]);
        }

        $settings = $this->getEventClockSettings($user);

        if ($request->isMethod('POST')) {
            $inputBag = $request->getPayload();
            $labels = $inputBag->all('labels');
            $date = $inputBag->get('date');

            if ($date) {
                try {
                    $date = new DateTimeImmutable($date)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
                } catch (Exception) {
                    return ($this->json)([
                        'ok' => false,
                        'update' => false,
                        'error' => 'Invalid date value',
                    ]);
                }
            } else {
                $date = null;
            }

            $settings->setData([
                'display' => $inputBag->getBoolean('display'),
                'labels' => [
                    'en' => trim((string)($labels['en'] ?? '')),
                    'fr' => trim((string)($labels['fr'] ?? '')),
                    'ko' => trim((string)($labels['ko'] ?? '')),
                ],
                'date' => $date,
            ]);
            $this->settingsRepository->save($settings, true);
        }

        $data = $settings->getData();

        return ($this->json)([
            'ok' => true,
            'read' => true,
            'update' => $request->isMethod('POST'),
            'display' => $data['display'] ?? true,
            'labels' => $data['labels'] ?? [],
            'date' => $data['date'] ?? null,
        ]);
    }

    /**
     * Event countdown edit form, rendered on demand and appended to the body by Menu.js.
     */
    #[Route('/event-clock/form', name: 'event_clock_form', methods: ['GET'])]
    public function eventClockForm(): Response
    {
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'read' => false,
            ]);
        }

        $data = $this->getEventClockSettings($user)->getData();

        return ($this->json)([
            'ok' => true,
            'read' => true,
            'html' => ($this->renderView)('_blocks/settings/_event_clock.html.twig', [
                'display' => $data['display'] ?? true,
                'labels' => $data['labels'] ?? [],
                'date' => $data['date'] ?? null,
            ]),
        ]);
    }

    private function getEventClockSettings(User $user): Settings
    {
        $settings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'app_event_clock']);
        if (!$settings) {
            $settings = new Settings($user, 'app_event_clock', [
                'display' => true,
                'labels' => [
                    'en' => 'Presidential election result 2027',
                    'fr' => 'Résultat présidentielle 2027',
                    'ko' => '2027년 대통령 선거 결과',
                ],
                'date' => '2027-05-02T20:00:00.000Z',
            ]);
            $this->settingsRepository->save($settings, true);
        }
        return $settings;
    }

    #[Route('/schedule-range/read', name: 'schedule_menu_settings_read', methods: ['GET'])]
    public function SRRead(Request $request): Response
    {
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'read' => false,
            ]);
        }

        $type = $request->query->getAlpha('t', 'values');

        $settings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'app_schedule_menu_settings']);
        if (!$settings) {
            $settings = new Settings($user, 'app_schedule_menu_settings', ['start' => "-2", 'end' => "2", 'default_start' => "-2", 'default_end' => "2", 'link_to' => 'series', 'default_link_to' => 'series']);
            $this->settingsRepository->save($settings, true);
        }
        if ($type === 'default') {
            $start = $settings->getData()['default_start'] ?? "-2";
            $end = $settings->getData()['default_end'] ?? "2";
            $linkTo = $settings->getData()['default_link_to'] ?? 'series';

            return ($this->json)([
                'ok' => true,
                'read' => true,
                'start' => $start,
                'end' => $end,
                'link_to' => $linkTo,
            ]);
        }
        $start = $settings->getData()['start'] ?? "-2";
        $end = $settings->getData()['end'] ?? "2";
        $linkTo = $settings->getData()['link_to'] ?? 'series';

        return ($this->json)([
            'ok' => true,
            'read' => true,
            'start' => $start,
            'end' => $end,
            'link_to' => $linkTo,
        ]);
    }

    /**
     * @throws \Doctrine\DBAL\Exception
     */
    #[Route('/discover/tv/read', name: 'discover_tv_settings_read', methods: ['GET'])]
    public function discoverTvRead(Request $request): Response
    {
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'read' => false,
            ]);
        }

        $locale = $request->getLocale();

        $settings = array_map(fn($setting) => json_decode($setting['data'], true), $this->settingsRepository->getSettingsByName($user->getId(), 'app_home_keyword_list_'));
        if (!$settings) {
            $settings[0] = new Settings($user, 'app_home_keyword_list_0', [
                "list" => 1,
                "order_by" => "popularity.desc"
            ]);
            $this->settingsRepository->save($settings[0]);
            $settings[1] = new Settings($user, 'app_home_keyword_list_1', [
                "id" => 1,
                "pages" => [1, 2, 3],
                "name_en" => "Popular Sci-Fi Series",
                "name_fr" => "Séries SF populaires",
                "name_ko" => "인기 SF 드라마",
                "keywords" => [
                    ["id" => 504, "name" => "science fiction", "keyword_id" => 281358],
                    ["id" => 432, "name" => "distant future", "keyword_id" => 11239],
                    ["id" => 403, "name" => "post-apocalyptic future", "keyword_id" => 4458]
                ]
            ]);
            $this->settingsRepository->save($settings[1], true);
        }
        $list = $settings[0]['list'];
        $orderBy = $settings[0]['order_by'] ?? 'popularity.desc';

        // Retirer le premier élément du tableau
        array_shift($settings);

        return ($this->json)([
            'ok' => true,
            'read' => true,
            'selected_list' => $list,
            'order_by' => $orderBy,
            'lists' => $settings,
        ]);
    }

    #[Route('/schedule-range/update', name: 'schedule_menu_settings_update', methods: ['POST'])]
    public function SRUpdate(Request $request): Response
    {
        $inputBag = $request->getPayload();
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'update' => false,
            ]);
        }

        $settings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'app_schedule_menu_settings']);
        $start = $inputBag->get("start", "-2");
        $end = $inputBag->get("end", "2");
        $linkTo = $inputBag->get("link_to", 'series');

        $data = $settings->getData();
        $data['start'] = $start;
        $data['end'] = $end;
        $data['link_to'] = $linkTo;
        $settings->setData($data);
        $this->settingsRepository->save($settings, true);

        return ($this->json)([
            'ok' => true,
            'update' => true,
        ]);
    }

    /**
     * Persist the chosen text-color theme for a series, season or episode.
     * $type is "series", "season" or "episode" and $id the matching TMDB id;
     * the setting is stored under the name "theme_<type>_<id>" with
     * data ['theme' => 'dark'|'light'].
     */
    #[Route('/theme/update/{type}/{id}', name: 'theme_update', requirements: ['type' => 'series|season|episode', 'id' => Requirement::DIGITS], methods: ['POST'])]
    public function themeUpdate(Request $request, string $type, int $id): Response
    {
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'update' => false,
            ]);
        }

        $theme = (string)$request->getPayload()->get('theme');
        if (!in_array($theme, ['dark', 'light', 'none'], true)) {
            return ($this->json)([
                'ok' => false,
                'update' => false,
                'error' => 'Invalid theme value',
            ]);
        }

        $name = 'theme_' . $type . '_' . $id;

        $settings = $this->settingsRepository->findOneBy(['user' => $user, 'name' => $name]);
        if (!$settings) {
            $settings = new Settings($user, $name, ['theme' => $theme]);
        } else {
            $settings->setData(['theme' => $theme]);
        }
        $this->settingsRepository->save($settings, true);

        return ($this->json)([
            'ok' => true,
            'update' => true,
            'theme' => $theme,
        ]);
    }

    #[Route('/what/next/read', name: 'what_next_read', methods: ['GET'])]
    public function WNRead(Request $request): Response
    {
        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'read' => false,
            ]);
        }

        $type = $request->query->getAlpha('t', 'values');

        $settingsEntity = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'app_series_what_next']);
        $settings = $settingsEntity->getData();

        if ($type === 'default') {
            $settings = [
                'limit' => $settings['default_limit'],
                'sort' => $settings['default_sort'],
                'order' => $settings['default_order'],
                'link_to' => $settings['default_link_to']
            ];
            $settingsEntity->setData($settings);
            $this->settingsRepository->save($settingsEntity, true);

            return ($this->json)([
                'ok' => true,
                'read' => true,
                'limit' => $settings['default_limit'],
                'sort' => $settings['default_sort'],
                'order' => $settings['default_order'],
                'link_to' => $settings['default_link_to']
            ]);
        }
        return ($this->json)([
            'ok' => true,
            'read' => true,
            'limit' => $settings['limit'],
            'sort' => $settings['sort'],
            'order' => $settings['order'],
            'link_to' => $settings['link_to'],
        ]);
    }

    #[Route('/what/next/update', name: 'what_next_update', methods: ['POST'])]
    public function WNUpdate(Request $request): Response
    {
        $inputBag = $request->getPayload();

        $user = ($this->getUser)();
        if (!$user) {
            return ($this->json)([
                'ok' => true,
                'update' => false,
            ]);
        }

        $settingsEntity = $this->settingsRepository->findOneBy(['user' => $user, 'name' => 'app_series_what_next']);
        $settings = $settingsEntity->getData();

        $limit = intval($inputBag->get("limit", $settings['default_limit']));
        $sort = $inputBag->get("sort", $settings['default_sort']);
        $order = $inputBag->get("order", $settings['default_order']);
        $linkTO = $inputBag->get("link_to", $settings['default_link_to']);

        $settings['limit'] = $limit;
        $settings['sort'] = $sort;
        $settings['order'] = $order;
        $settings['link_to'] = $linkTO;

        $settingsEntity->setData($settings);
        $this->settingsRepository->save($settingsEntity, true);
        return ($this->json)([
            'ok' => true,
            'update' => true,
            'limit' => $settings['limit'],
            'sort' => $settings['sort'],
            'order' => $settings['order'],
            'link_to' => $settings['link_to'],
        ]);
    }
}