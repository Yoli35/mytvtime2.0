<?php

namespace App\Command;

use App\Repository\UserFollowedPeopleRepository;
use App\Service\PeopleCreditService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:people:credits',
    description: 'Synchronise la filmographie (combined_credits TMDB) des personnes suivies',
)]
class PeopleCreditsCommand
{
    public function __construct(
        private readonly PeopleCreditService          $peopleCreditService,
        private readonly UserFollowedPeopleRepository $userFollowedPeopleRepository,
    )
    {
    }

    public function __invoke(
        SymfonyStyle                  $io,
        #[Option(shortcut: 'p')] ?int $people = null,
        #[Option(shortcut: 'd')] bool $dryRun = false,
        #[Option(description: 'Langue des titres localisés', shortcut: 'l')] string $locale = 'fr',
        #[Option(description: 'Lister les crédits à venir', shortcut: 'u')] bool $upcoming = false,
    ): int
    {
        $t0 = microtime(true);

        $allPeople = $this->userFollowedPeopleRepository->findDistinctPeople($people);
        if (!$allPeople) {
            $io->warning($people ? "La personne $people n'est suivie par personne." : 'Aucune personne suivie.');
            return Command::SUCCESS;
        }
        $io->title(sprintf('Filmographie de %d personne(s) suivie(s)%s', count($allPeople), $dryRun ? ' — dry run' : ''));

        $totals = ['credits' => 0, 'new' => 0, 'deleted' => 0, 'upcoming' => 0, 'tmdbCalls' => 0];

        foreach ($allPeople as $person) {
            $io->write(sprintf('%s (%d)', $person->getName(), $person->getTmdbId()));
            $result = $this->peopleCreditService->syncPerson($person, $dryRun, $locale);
            $totals['tmdbCalls'] += $result['tmdbCalls'];
            if ($result['status'] === 'error') {
                $io->writeln(' 🚫 ' . $result['message']);
                continue;
            }
            $upcomingCount = count($result['upcoming']);
            $io->writeln(sprintf(' ✅ %d crédits, %d nouveaux, %d supprimés, %d à venir', $result['credits'], $result['new'], $result['deleted'], $upcomingCount));
            if ($upcoming) {
                foreach ($result['upcoming'] as $credit) {
                    $io->writeln(sprintf('    %s %s%s — %s%s', $credit['mediaType'] === 'tv' ? '📺' : '🎬', $credit['date'],
                        $credit['episode'] ? ' ' . $credit['episode'] : '', $credit['title'], $credit['role'] ? ' — ' . $credit['role'] : ''));
                }
            }
            $totals['credits'] += $result['credits'];
            $totals['new'] += $result['new'];
            $totals['deleted'] += $result['deleted'];
            $totals['upcoming'] += $upcomingCount;
        }

        $io->newLine();
        $io->success(sprintf(
            '%d crédits (%d nouveaux, %d supprimés), %d à venir — %d appels TMDB en %.1f s',
            $totals['credits'], $totals['new'], $totals['deleted'], $totals['upcoming'],
            $totals['tmdbCalls'], microtime(true) - $t0
        ));

        return Command::SUCCESS;
    }
}
