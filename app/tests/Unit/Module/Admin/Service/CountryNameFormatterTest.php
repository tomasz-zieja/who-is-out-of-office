<?php

declare(strict_types=1);

use App\Module\Admin\Service\CountryNameFormatter;
use Symfony\Component\Translation\Translator;

it('localizes a country name without changing the imported name', function (): void {
    $translator = new Translator('pl');
    $formatter = new CountryNameFormatter($translator);

    expect($formatter->format('PL', 'Poland'))->toBe('Polska');

    $translator->setLocale('en');
    expect($formatter->format('PL', 'Poland'))->toBe('Poland');
});

it('preserves the original name if the country code is unknown', function (): void {
    $formatter = new CountryNameFormatter(new Translator('pl'));

    expect($formatter->format('ZZZ', 'Original name'))->toBe('Original name');
});
