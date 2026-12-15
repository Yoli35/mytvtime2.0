<?php

namespace App\Repository;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

/**
 * Journalise les erreurs SQL attrapées par les helpers getAll() / getOne()… des repositories,
 * qui renvoient une valeur vide au lieu de laisser remonter l'exception.
 * Propriété dédiée ($dbalLogger) : certains repositories ont déjà leur propre $logger.
 */
trait DbalErrorLoggerTrait
{
    private ?LoggerInterface $dbalLogger = null;

    #[Required]
    public function setDbalLogger(LoggerInterface $logger): void
    {
        $this->dbalLogger = $logger;
    }

    private function logDbalError(Throwable $e): void
    {
        /* [0] = logDbalError, [1] = helper (getAll…), [2] = méthode du repository qui a lancé la requête */
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
        $this->dbalLogger?->error('SQL error in {repository}::{method}: {message}', [
            'repository' => static::class,
            'method' => $trace[2]['function'] ?? $trace[1]['function'] ?? '?',
            'message' => $e->getMessage(),
            'exception' => $e,
        ]);
    }
}
