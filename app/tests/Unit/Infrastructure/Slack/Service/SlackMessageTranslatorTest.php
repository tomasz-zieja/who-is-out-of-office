<?php

declare(strict_types=1);

use App\Tests\_fixtures\Infrastructure\Slack\SlackMessageTranslatorFixture;
use Symfony\Component\Yaml\Yaml;

it('contains the same keys and sprintf placeholders in English and Polish', function (): void {
    $translations = dirname(__DIR__, 5).'/translations';
    $english = Yaml::parseFile($translations.'/slack.en.yaml');
    $polish = Yaml::parseFile($translations.'/slack.pl.yaml');

    expect(array_keys($polish))->toBe(array_keys($english));
    foreach ($english as $key => $value) {
        expect(substr_count($polish[$key], '%s'))->toBe(substr_count($value, '%s'));
    }
});

it('renders Polish and English Slack messages and dates', function (): void {
    $polish = SlackMessageTranslatorFixture::create('pl');
    $english = SlackMessageTranslatorFixture::create('en');
    $date = new DateTimeImmutable('2027-01-11');

    expect(sprintf($polish->trans('request.new.header'), 'Jan', 'Kowalski'))->toBe('Nowy wniosek o nieobecność – Jan Kowalski')
        ->and($polish->trans('status.approved'))->toBe('Zatwierdzony')
        ->and($polish->trans('digest.header'))->toBe('✨ Podsumowanie tygodnia')
        ->and($date->format($polish->trans('date.full')))->toBe('11.01.2027')
        ->and($date->format($english->trans('date.full')))->toBe('Jan 11, 2027')
        ->and(sprintf($english->trans('request.new.view'), 'https://example.com/request'))->toBe('<https://example.com/request|View request>')
        ->and(sprintf($polish->trans('request.new.view'), 'https://example.com/request'))->toBe('<https://example.com/request|Zobacz wniosek>');
});
