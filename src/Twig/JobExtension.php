<?php

namespace App\Twig;

use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Twig\Attribute\AsTwigFilter;

readonly class JobExtension
{
    public const string DOMAIN = 'jobs';

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /*
     * Traduit un poste TMDB (domaine « jobs ») :
     * clé genrée « job.<Job>.she|he » si elle existe, sinon la clé simple « <Job> »,
     * sinon l'intitulé anglais d'origine.
     * Genre TMDB : 1 = femme, 2 = homme, 0/3 = non précisé / non binaire.
     */
    #[AsTwigFilter('job')]
    public function job(?string $job, ?int $gender = null): string
    {
        if (!$job) {
            return '';
        }
        if ($this->translator instanceof TranslatorBagInterface) {
            $catalogue = $this->translator->getCatalogue();
            $keys = $gender === 1 ? ["job.$job.she", "job.$job.he"] : ["job.$job.he"];
            foreach ($keys as $key) {
                if ($catalogue->defines($key, self::DOMAIN)) {
                    return $this->translator->trans($key, [], self::DOMAIN);
                }
            }
        }
        return $this->translator->trans($job, [], self::DOMAIN);
    }

    #[AsTwigFilter('department')]
    public function department(?string $department): string
    {
        return $department ? $this->translator->trans($department, [], self::DOMAIN) : '';
    }
}
