<?php

namespace App\Api;

use App\Entity\MovieLocalizedOverview;
use App\Entity\User;
use App\Entity\UserMovie;
use App\Repository\MovieLocalizedOverviewRepository;
use App\Repository\MovieRepository;
use App\Service\MovieService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/movie/overview', name: 'api_movie_overview_')]
class ApiMovieOverview extends abstractController
{
    public function __construct(
        private readonly MovieLocalizedOverviewRepository  $movieLocalizedOverviewRepository,
        private readonly MovieRepository                   $movieRepository,
        private readonly MovieService                      $movieService,
    )
    {
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/add/{id}', name: 'add', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function add(#[CurrentUser] User $user, Request $request, UserMovie $userMovie): Response
    {
        $movie = $userMovie->getMovie();
        $data = json_decode($request->getContent(), true);
        // overviewId: -1 (new) or id (edit)
        $overviewId = $data['overviewId'] ?? "";
        $overviewId = $overviewId == "-1" ? null : intval($overviewId);
        $overviewType = $data['type'];
        $overview = $data['overview'];
        $locale = $user->getPreferredLanguage() ?? $data['locale'];

        if ($overviewType == "localized") {
            $id = $this->movieService->saveLocalizedOverview($movie, $overview, $overviewId, $user->getCountry(), $locale);

            return $this->json([
                'success' => $id !== null,
                'id' => $id,
                'source' => null,
            ]);
        }

        return $this->json([
            'success' => false,
            'id' => null,
            'source' => null,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/resolve/{id}', name: 'resolve', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function resolve(Request $request, int $id): Response
    {
        $data = json_decode($request->getContent(), true);
        $choice = $data['choice'] ?? '';
        $tmdbOverview = $data['tmdbOverview'] ?? '';
        $mlo = $this->movieLocalizedOverviewRepository->findOneBy(['id' => $id]);

        if (!$mlo || !in_array($choice, ['keep', 'tmdb'], true) || trim($tmdbOverview) === '') {
            return $this->json([
                'success' => false,
                'overview' => null,
            ]);
        }

        return $this->json([
            'success' => true,
            'overview' => $this->movieService->resolveLocalizedOverviewConflict($mlo, $choice, $tmdbOverview),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/remove/{id}', name: 'remove', requirements: ['id' => Requirement::DIGITS], methods: ['DELETE'])]
    public function remove(Request $request, int $id): Response
    {
        $data = json_decode($request->getContent(), true);
        $overviewType = $data['overviewType'];
        if ($overviewType == "localized") {
            $overview = $this->movieLocalizedOverviewRepository->findOneBy(['id' => $id]);

            if ($overview) {
                $movie = $overview->getMovie();

                $movie->removeMovieLocalizedOverview($overview);
                $this->movieLocalizedOverviewRepository->remove($overview);

                $this->movieRepository->save($movie, true);

                return $this->json([
                    'success' => true,
                    'message' => 'Overview removed',
                ]);
            }
        }

        return $this->json([
            'success' => false,
            'message' => 'Overview not found',
        ]);
    }

}