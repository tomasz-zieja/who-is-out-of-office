<?php

declare(strict_types=1);

namespace App\Module\Admin\Twig\Components;

use App\Shared\DTO\Dashboard\DailyAbsenceSummaryDTO;
use App\Shared\Facade\LeaveRequestFacadeInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent('AbsenceWeekView', template: '@AppAdmin/component/AbsenceWeekView.html.twig')]
class AbsenceWeekView
{
    use DefaultActionTrait;

    #[LiveProp(writable: true)]
    public ?string $weekStart = null;

    public function __construct(
        private readonly LeaveRequestFacadeInterface $leaveRequestFacade,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[LiveAction]
    public function prev(): void
    {
        $this->weekStart = $this->getWeekStartDate()->modify('-7 days')->format('Y-m-d');
    }

    #[LiveAction]
    public function next(): void
    {
        $this->weekStart = $this->getWeekStartDate()->modify('+7 days')->format('Y-m-d');
    }

    /**
     * @return DailyAbsenceSummaryDTO[]
     */
    public function getDays(): array
    {
        return $this->leaveRequestFacade->getDailyAbsenceSummary($this->getWeekStartDate());
    }

    public function isCurrentWeek(): bool
    {
        return $this->getWeekStartDate()->format('Y-m-d') === new \DateTimeImmutable('monday this week')->format('Y-m-d');
    }

    public function getFormattedDateRange(): string
    {
        $monday = $this->getWeekStartDate();
        $friday = $monday->modify('+4 days');

        $range = match (true) {
            $monday->format('Y-m') === $friday->format('Y-m') => 'same_month',
            $monday->format('Y') === $friday->format('Y') => 'same_year',
            default => 'different_years',
        };

        $prefix = 'dashboard.week_strip.date_range.'.$range;

        return sprintf(
            '%s%s%s',
            $monday->format($this->translator->trans($prefix.'.start', domain: 'admin')),
            $this->translator->trans($prefix.'.separator', domain: 'admin'),
            $friday->format($this->translator->trans($prefix.'.end', domain: 'admin')),
        );
    }

    private function getWeekStartDate(): \DateTimeImmutable
    {
        return null !== $this->weekStart
            ? new \DateTimeImmutable($this->weekStart)
            : new \DateTimeImmutable('monday this week');
    }
}
