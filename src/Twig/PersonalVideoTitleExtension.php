<?php

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

final class PersonalVideoTitleExtension
{
    #[AsTwigFilter('pvAuthor', isSafe: ['html'])]
    public function author(string $title): ?string
    {
        if (str_starts_with($title, '@')) {
            $parts = explode(' - ', $title, 2);
            if (count($parts)) {
                return $parts[0];
            }
        }
        return null;
    }

    #[AsTwigFilter('pvTitle', isSafe: ['html'])]
    public function title(string $title): ?string
    {
        if (str_starts_with($title, '@')) {
            $parts = explode(' - ', $title, 2);
            if (count($parts) === 2) {
                return $parts[1];
            }
        }
        return $title;
    }
}
