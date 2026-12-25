<?php

declare(strict_types=1);

namespace App\Infrastructure\Slack\Service;

use Symfony\Contracts\Translation\TranslatorInterface;

final class SlackMessageTranslator
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function trans(string $id): string
    {
        return $this->translator->trans($id, domain: 'slack');
    }
}
