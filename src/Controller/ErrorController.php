<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\HistoryRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** @method User|null getUser() */
final class ErrorController extends AbstractController
{
    public function __construct(private readonly HistoryRepository $historyRepository)
    {
    }

    #[Route('/error', name: 'app_error')]
    public function show(Request $request): Response
    {
        $attributes = $request->attributes->all();
        $exception = $attributes['exception'] ?? null;
        if ($exception) {
            $message = $exception->getMessage();
            $code = $exception->getCode();
            $file = $exception->getFile();
            $line = $exception->getLine();
        } else {
            $message = 'An unknown error occurred.';
            $code = 500;
            $file = '';
            $line = '';
        }
        $user = $this->getUser();
        $lastVisited = $user ? $this->historyRepository->getLastVisitedBeforeError($user) : null;

        return $this->render('error/index.html.twig', [
            'history' => $lastVisited,
            'message' => $message,
            'code' => $code,
            'file' => $file,
            'line' => $line,
        ]);
    }

    #[Route('/error/tmdb', name: 'app_error_tmdb')]
    public function tmdb(Request $request): Response
    {
        $p = $request->getPayload();
        $query = $request->query->all();

        $series = $query['series'];
        $tv = $query['tv'];
        $tv['response'] = json_decode($tv['response'], true);

        return $this->render('error/tmdb.html.twig', [
            'series' => $series,
            'tv' => $tv,
        ]);
    }
}
