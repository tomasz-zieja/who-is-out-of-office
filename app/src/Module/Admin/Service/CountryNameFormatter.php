<?php

declare(strict_types=1);

namespace App\Module\Admin\Service;

use Symfony\Component\Intl\Countries;
use Symfony\Contracts\Translation\TranslatorInterface;

class CountryNameFormatter
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function format(string $countryCode, string $fallback): string
    {
        return Countries::exists($countryCode)
            ? Countries::getName($countryCode, $this->translator->getLocale())
            : $fallback;
    }
}
