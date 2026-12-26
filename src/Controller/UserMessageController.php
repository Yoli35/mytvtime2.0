<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\UserMessage;
use App\Form\UserMessageType;
use App\Repository\UserMessageRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
#[Route('/{_locale}/messages', name: 'app_user_message_', requirements: ['_locale' => 'fr|en|es|de|ko'])]
class UserMessageController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface   $translator,
        private readonly UserMessageRepository $userMessageRepository,
    )
    {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('user_message/index.html.twig', [
            'box' => 'received',
            'messages' => $this->userMessageRepository->received($user),
        ]);
    }

    #[Route('/sent', name: 'sent', methods: ['GET'])]
    public function sent(#[CurrentUser] User $user): Response
    {
        return $this->render('user_message/index.html.twig', [
            'box' => 'sent',
            'messages' => $this->userMessageRepository->sent($user),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(#[CurrentUser] User $user, Request $request): Response
    {
        $form = $this->createForm(UserMessageType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            $message = new UserMessage($user, $data['recipient'], $data['subject'], $data['content'], $data['noReply']);

            return $this->send($message);
        }

        return $this->render('user_message/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function show(#[CurrentUser] User $user, Request $request, UserMessage $message): Response
    {
        if (!$message->isParticipant($user)) {
            throw $this->createNotFoundException();
        }

        $conversation = $this->userMessageRepository->conversation($message, $user);

        // On répond au dernier message reçu qui l'autorise
        $replyTo = array_find(array_reverse($conversation), fn(UserMessage $m) => $m->canBeRepliedBy($user));
        $form = $replyTo ? $this->createForm(UserMessageType::class, options: ['reply' => true]) : null;
        $form?->handleRequest($request);

        if ($form?->isSubmitted() && $form->isValid()) {
            $subject = $replyTo->getSubject();
            if (!str_starts_with($subject, 'Re: ')) {
                $subject = 'Re: ' . $subject;
            }

            return $this->send(new UserMessage($user, $replyTo->getSender(), $subject, $form->getData()['content'], replyTo: $replyTo));
        }

        foreach ($conversation as $m) {
            if ($m->getRecipient() === $user) {
                $m->markAsRead();
            }
        }
        $this->userMessageRepository->flush();

        return $this->render('user_message/show.html.twig', [
            'conversation' => $conversation,
            'form' => $form,
        ]);
    }

    private function send(UserMessage $message): Response
    {
        $this->userMessageRepository->save($message, true);
        $this->addFlash('success', $this->translator->trans('Your message has been sent'));

        return $this->redirectToRoute('app_user_message_show', ['id' => $message->getId()]);
    }
}
