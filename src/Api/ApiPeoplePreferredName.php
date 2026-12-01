<?php

namespace App\Api;

use App\Entity\PeopleUserPreferredName;
use App\Entity\User;
use App\Repository\PeopleUserPreferredNameRepository;
use App\Service\TMDBService;
use Closure;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\DependencyInjection\Attribute\AutowireMethodOf;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/people/preferred-name', name: 'api_people_preferred_name_')]
readonly class ApiPeoplePreferredName
{
    public function __construct(
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure $json,
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure $renderView,
        #[AutowireMethodOf(ControllerHelper::class)]
        private Closure $isCsrfTokenValid,
        private PeopleUserPreferredNameRepository $peopleUserPreferredNameRepository,
        private TMDBService $tmdbService,
    )
    {}

    #[Route('/save', name: 'save', methods: ['POST'])]
    public function save(#[CurrentUser] User $user, Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        if (!($this->isCsrfTokenValid)('people_preferred_name', (string)($data['csrf_token'] ?? ''))) {
            return ($this->json)(['ok' => false, 'message' => 'Invalid CSRF token'], Response::HTTP_FORBIDDEN);
        }

        $id = (int)$data['id'];
        $name = trim($data['name'] ?? '');
        $newName = trim($data['new'] ?? '');

        $peopleUserPreferredName = $this->peopleUserPreferredNameRepository->findOneBy(['user' => $user, 'tmdbId' => $id]);
        $oldName = $peopleUserPreferredName?->getName();
        /* The text input is pre-filled with the current preferred name: it only wins when it has been changed */
        $chosenName = ($newName !== '' && $newName !== $oldName) ? $newName : ($name ?: $newName);

        if ($chosenName === '') {
            return ($this->json)(['ok' => false, 'message' => 'Empty name'], Response::HTTP_BAD_REQUEST);
        }

        if (!$peopleUserPreferredName) {
            $peopleUserPreferredName = new PeopleUserPreferredName($user, $id, $chosenName);
        } else {
            $peopleUserPreferredName->setName($chosenName);
        }
        $this->peopleUserPreferredNameRepository->save($peopleUserPreferredName, true);

        return $this->response($id, $chosenName, $request);
    }

    #[Route('/delete', name: 'delete', methods: ['POST'])]
    public function delete(#[CurrentUser] User $user, Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        if (!($this->isCsrfTokenValid)('people_preferred_name', (string)($data['csrf_token'] ?? ''))) {
            return ($this->json)(['ok' => false, 'message' => 'Invalid CSRF token'], Response::HTTP_FORBIDDEN);
        }
        $id = (int)$data['id'];

        $peopleUserPreferredName = $this->peopleUserPreferredNameRepository->findOneBy(['user' => $user, 'tmdbId' => $id]);
        if ($peopleUserPreferredName) {
            $this->peopleUserPreferredNameRepository->remove($peopleUserPreferredName, true);
        }

        return $this->response($id, null, $request);
    }

    private function response(int $id, ?string $name, Request $request): Response
    {
        $standing = $this->tmdbService->getPerson($id, $request->getLocale());
        $people = json_decode($standing, true);
        $nameBlock = ($this->renderView)('_blocks/people/_preferred_name.html.twig', [
            'people' => $people,
            'preferredName' => $name,
        ]);
        return ($this->json)([
            'ok' => true,
            'block' => $nameBlock,
            'preferred-name' => $name,
        ]);
    }
}
