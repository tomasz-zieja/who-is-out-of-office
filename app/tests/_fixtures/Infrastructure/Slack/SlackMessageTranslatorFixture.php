<?php

declare(strict_types=1);

namespace App\Tests\_fixtures\Infrastructure\Slack;

use App\Infrastructure\Slack\Service\SlackMessageTranslator;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

final class SlackMessageTranslatorFixture
{
    public static function create(string $locale = 'en'): SlackMessageTranslator
    {
        $translator = new Translator($locale);
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->setFallbackLocales(['en']);
        foreach (['en', 'pl'] as $language) {
            $translator->addResource('yaml', dirname(__DIR__, 4).'/translations/slack.'.$language.'.yaml', $language, 'slack');
        }

        return new SlackMessageTranslator($translator);
    }
}
