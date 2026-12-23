<?php

namespace App\Api;

use App\Entity\User;
use App\Entity\UserMessage;
use App\Repository\SeriesRepository;
use App\Repository\UserMessageRepository;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

#[IsGranted('ROLE_ADMIN')]
#[Route('/api/admin/series', name: 'api_admin_series_')]
readonly class ApiAdminSeriesDelete
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface        $logger,
        private MailerInterface        $mailer,
        private SeriesRepository       $seriesRepository,
        private TranslatorInterface    $translator,
        private UserMessageRepository  $userMessageRepository,
        #[Autowire('%kernel.project_dir%')]
        private string                 $projectDir,
    )
    {
    }

    #[Route('/delete', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, #[CurrentUser] User $admin): JsonResponse
    {
        $payload = $request->getPayload();
        $id = $payload->getInt('id');
        $notify = $payload->getBoolean('notify');
        $reason = trim($payload->getString('reason'));

        $series = $this->seriesRepository->find($id);
        if (!$series) {
            return new JsonResponse(['status' => 'error', 'message' => 'Series not found'], 404);
        }

        try {
            // À lire avant la suppression : ensuite, ces données n'existent plus
            $recipients = [];
            foreach ($this->seriesRepository->usersAffectedByDeletion($id) as $user) {
                $user['locale'] = $user['preferred_language'] ?: 'fr';
                $user['series_name'] = $series->getLocalizedName($user['locale'])?->getName() ?? $series->getName();
                $recipients[] = $user;
            }
            // Suppression et messages internes dans la même transaction : tout passe, ou rien
            $result = $this->entityManager->wrapInTransaction(function () use ($id, $admin, $recipients, $reason): array {
                $result = $this->seriesRepository->delete($id);
                foreach ($recipients as $recipient) {
                    $this->userMessageRepository->save($this->createMessage($admin, $recipient, $reason));
                }

                return $result;
            });
        } catch (ForeignKeyConstraintViolationException $e) {
            // Le message SQL nomme la table et la contrainte qui bloquent
            return new JsonResponse(['status' => 'error', 'message' => $e->getMessage()], 409);
        } catch (DbalException $e) {
            return new JsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
        }

        if ($result['deleted']['series'] === 0) {
            return new JsonResponse(['status' => 'error', 'message' => 'Series not found'], 404);
        }

        try {
            new Filesystem()->remove(array_map(
                fn(string $path) => $this->projectDir . '/public/images/comments/' . ltrim($path, '/'),
                $result['commentImagePaths']
            ));
        } catch (IOException $e) {
            // La série est déjà supprimée : un fichier restant n'est pas un échec
            $this->logger->warning('Series {id} deleted, but comment images remain: {message}', ['id' => $id, 'message' => $e->getMessage()]);
        }

        $sent = 0;
        foreach ($notify ? $recipients : [] as $recipient) {
            $sent += (int)$this->sendMail($recipient, $reason);
        }
        $failed = $notify ? count($recipients) - $sent : 0;

        // Affiché après la redirection vers la liste des séries
        $locale = $admin->getPreferredLanguage() ?: 'fr';
        $flashBag = $request->getSession()->getFlashBag();
        $flashBag->add('success', $this->translator->trans('Series deleted. Messages: %messages%, emails sent: %emails%', ['%messages%' => count($recipients), '%emails%' => $sent], locale: $locale));
        if ($failed) {
            $flashBag->add('error', $this->translator->trans('Emails not sent: %count%', ['%count%' => $failed], locale: $locale));
        }

        return new JsonResponse([
            'status' => 'success',
            'message' => 'Series deleted successfully',
            'deleted' => array_filter($result['deleted']),
            'messages' => count($recipients),
            'mails' => ['sent' => $sent, 'failed' => $failed],
        ]);
    }

    private function createMessage(User $admin, array $recipient, string $reason): UserMessage
    {
        $locale = $recipient['locale'];
        $content = $this->translator->trans('The series "%name%" has been deleted from My TvTime, along with your viewing history and comments for it.', ['%name%' => $recipient['series_name']], locale: $locale);
        if ($reason !== '') {
            $content .= "\n\n" . $this->translator->trans('Reason:', locale: $locale) . "\n" . $reason;
        }

        return new UserMessage(
            $admin,
            $this->entityManager->getReference(User::class, $recipient['id']),
            $this->translator->trans('Series deleted', locale: $locale) . ' - ' . $recipient['series_name'],
            $content,
            noReply: true
        );
    }

    private function sendMail(array $recipient, string $reason): bool
    {
        try {
            $this->mailer->send(new TemplatedEmail()
                ->from(new Address('contact@mytvtime.fr', 'My TvTime'))
                ->to($recipient['email'])
                ->subject($this->translator->trans('Series deleted', locale: $recipient['locale']) . ' - ' . $recipient['series_name'])
                ->htmlTemplate('emails/series_deleted.html.twig')
                ->context([
                    'username' => $recipient['username'],
                    'seriesName' => $recipient['series_name'],
                    'reason' => $reason,
                ])
                ->locale($recipient['locale']));
        } catch (Throwable $e) {
            // La série est déjà supprimée : un mail en échec ne doit pas bloquer les suivants
            $this->logger->error('Series deletion email to user {id} failed: {message}', ['id' => $recipient['id'], 'message' => $e->getMessage()]);
            return false;
        }

        return true;
    }
}
