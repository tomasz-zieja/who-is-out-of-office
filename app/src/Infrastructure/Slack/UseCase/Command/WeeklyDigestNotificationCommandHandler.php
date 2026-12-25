<?php

declare(strict_types=1);

namespace App\Infrastructure\Slack\UseCase\Command;

use App\Infrastructure\Slack\Service\SlackMessageTranslator;
use App\Infrastructure\Slack\Service\UsersEventsProvider;
use App\Shared\DTO\Holiday\UserPublicHolidaysDTO;
use App\Shared\DTO\LeaveRequest\LeaveRequestDTO;
use App\Shared\DTO\UserDTO;
use App\Shared\Facade\AppSettingsFacadeInterface;
use App\Shared\Facade\UserFacadeInterface;
use App\Shared\Service\Messaging\EmojisProvider;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Notifier\Bridge\Slack\SlackOptions;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

class WeeklyDigestNotificationCommandHandler
{
    public function __construct(
        #[Autowire(env: 'SLACK_AR_HR_DIGEST_CHANNEL_ID')]
        private readonly string $dailyDigestChannelId,
        private readonly ChatterInterface $chatter,
        private readonly UserFacadeInterface $userFacade,
        private readonly UsersEventsProvider $usersEventsProvider,
        private readonly AppSettingsFacadeInterface $appSettingsFacade,
        private readonly TranslatorInterface $translator,
        private readonly SlackMessageTranslator $messages,
    ) {
    }

    public function handle(): void
    {
        $today = new \DateTimeImmutable()->setTime(0, 0, 0);
        $weekDay = (int) $today->format('N');
        $monday = $today->modify('-'.($weekDay - 1).' days');
        $sunday = $monday->modify('+6 days');

        /** @var array{string, LeaveRequestDTO[]|UserPublicHolidaysDTO[]} $mergedEvents */
        $mergedEvents = $this->usersEventsProvider->provideMergedAbsencesPerUser($monday, $sunday);

        if ($this->appSettingsFacade->skipWeekendHolidays()) {
            $mergedEvents = $this->filterWeekendHolidaysFromEvents($mergedEvents);
        }

        $birthdayUsers = $this->userFacade->getUsersWithBirthdaysForDates($monday, $sunday);
        $anniversaryUsers = $this->userFacade->getUsersWithWorkAnniversariesForDates($monday, $sunday);

        $oooSection = $this->generateWhoIsOutSection($mergedEvents);
        $birthdaysSection = $this->generateBirthdaysSection($birthdayUsers);
        $anniversariesSection = $this->generateWorkAnniversariesSection($anniversaryUsers);
        $contextSection = $this->generateHeaderSection();

        if (0 === sizeof($oooSection) && 0 === sizeof($birthdaysSection) && 0 === sizeof($anniversariesSection)) {
            $this->handleNoLeaveAndBirthdaysDigest($contextSection);

            return;
        }

        $options = new SlackOptions([
            'channel' => $this->dailyDigestChannelId,
            'blocks' => [
                ...$contextSection,
                ...$oooSection,
                ...$birthdaysSection,
                ...$anniversariesSection,
            ],
        ]);

        $this->chatter->send(new ChatMessage($this->messages->trans('digest.subject'))->options($options));
    }

    /**
     * @param array{string, array{int, LeaveRequestDTO|UserPublicHolidaysDTO}}|void[] $events
     *
     * @return array{string, string|array{string, string}}|void[]
     */
    private function generateWhoIsOutSection(array $events): array
    {
        if (0 === sizeof($events)) {
            return [];
        }

        $text = '';
        /** @var array{int, LeaveRequestDTO|UserPublicHolidaysDTO} $userEvents */
        foreach ($events as $userEvents) {

            /** @var LeaveRequestDTO|UserPublicHolidaysDTO $firstAbsenceDTO */
            $firstAbsenceDTO = $userEvents[0];

            $user = $firstAbsenceDTO->user;
            $text .= sprintf(
                "*%s %s*\n",
                $user->firstName,
                $user->lastName,
            );

            /** @var LeaveRequestDTO|UserPublicHolidaysDTO $event */
            foreach ($userEvents as $event) {

                if ($event instanceof LeaveRequestDTO) {

                    $startDate = $event->startDate->format($this->messages->trans('date.short'));
                    $endDate = $event->endDate->format($this->messages->trans('date.short'));

                    $datesPart = $startDate !== $endDate
                        ? sprintf($this->messages->trans('digest.dates'), $startDate, $endDate)
                        : $startDate;

                    $text .= sprintf(
                        "    ‣ %s %s _(%s)_\n",
                        $event->leaveType->icon,
                        $event->leaveType->name,
                        $datesPart,
                    );
                }

                if ($event instanceof UserPublicHolidaysDTO) {
                    foreach ($event->holidays as $holiday) {
                        $regionSuffix = $this->resolveRegionSuffix($holiday->isGlobal, $event->user->subdivisionCode);

                        $text .= sprintf(
                            $this->messages->trans('digest.public_holiday'),
                            $holiday->date->format($this->messages->trans('date.short')),
                            $holiday->description,
                            EmojisProvider::getFlagEmojiCode($holiday->countryCode),
                            $regionSuffix,
                        );
                    }
                }
            }

            $text .= "\n";
        }

        return [
            ['type' => 'divider'],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => $this->messages->trans('digest.who_is_out')]],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => $text]],
        ];
    }

    /**
     * @param UserDTO[] $birthdayUserDTOs
     *
     * @return array{string, string|array{string, string}}|void[]
     */
    private function generateBirthdaysSection(array $birthdayUserDTOs): array
    {

        if (0 === sizeof($birthdayUserDTOs)) {
            return [];
        }

        $text = '';
        foreach ($birthdayUserDTOs as $userDTO) {
            $text .= sprintf(
                "    ‣ *%s %s* - %s\n",
                $userDTO->firstName,
                $userDTO->lastName,
                $userDTO->birthDate?->format($this->messages->trans('date.short')) ?? '',
            );
        }

        return [
            ['type' => 'divider'],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => $this->messages->trans('digest.birthdays').$text]],
        ];
    }

    /**
     * @param UserDTO[] $anniversaryUserDTOs
     *
     * @return array<array{type: string, text?: array{type: string, text: string}}>
     */
    private function generateWorkAnniversariesSection(array $anniversaryUserDTOs): array
    {
        $text = '';
        foreach ($anniversaryUserDTOs as $userDTO) {
            if (null === $userDTO->contractStartedAt) {
                continue;
            }

            $currentYear = (int) new \DateTimeImmutable()->format('Y');
            $startYear = (int) $userDTO->contractStartedAt->format('Y');
            $years = $currentYear - $startYear;

            $yearText = $years ? sprintf(' (%d %s)', $years, 1 === $years ? $this->messages->trans('digest.anniversary_year.one') : $this->messages->trans('digest.anniversary_year.other')) : '';

            $text .= sprintf(
                "    ‣ *%s %s* - %s%s\n",
                $userDTO->firstName,
                $userDTO->lastName,
                $userDTO->contractStartedAt->format($this->messages->trans('date.short')),
                $yearText,
            );
        }

        if (0 === sizeof($anniversaryUserDTOs) || empty($text)) {
            return [];
        }

        return [
            ['type' => 'divider'],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => $this->messages->trans('digest.anniversaries').$text]],
        ];
    }

    /**
     * @return array{int, array{string, string[]}}
     */
    private function generateHeaderSection(): array
    {
        return[
            [
                'type' => 'header',
                'text' => [
                    'type' => 'plain_text',
                    'text' => $this->messages->trans('digest.header'),
                    'emoji' => true,
                ],
            ],
            [
                'type' => 'context',
                'elements' => [
                    'text' => [
                        'type' => 'mrkdwn',
                        'text' => sprintf('*%s* | %s', new \DateTimeImmutable()->format($this->messages->trans('date.header')), $this->messages->trans('digest.context')),
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array{int, array{string, string[]}}
     */
    private function generateEmptyDigestMessage(): array
    {
        return[
            [
                'type' => 'context',
                'elements' => [
                    'text' => [
                        'type' => 'mrkdwn',
                        'text' => $this->messages->trans('digest.empty'),
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array{int, array{string, string[]}} $contextSection
     */
    private function handleNoLeaveAndBirthdaysDigest(array $contextSection): void
    {
        $options = new SlackOptions([
            'channel' => $this->dailyDigestChannelId,
            'blocks' => [
                ...$contextSection,
                ...$this->generateEmptyDigestMessage(),
            ],
        ]);

        $this->chatter->send(new ChatMessage($this->messages->trans('digest.subject'))->options($options));
    }

    private function resolveRegionSuffix(bool $isGlobal, ?string $subdivisionCode): string
    {
        if ($isGlobal || null === $subdivisionCode) {
            return '';
        }

        $translationKey = sprintf('subdivision.%s', $subdivisionCode);
        $regionName = $this->translator->trans($translationKey, domain: 'admin');

        if ($regionName === $translationKey) {
            return '';
        }

        return sprintf('  ·  %s', $regionName);
    }

    /**
     * @param array{string, array{int, LeaveRequestDTO|UserPublicHolidaysDTO}}|void[] $events
     *
     * @return array{string, array{int, LeaveRequestDTO|UserPublicHolidaysDTO}}|void[]
     */
    private function filterWeekendHolidaysFromEvents(array $events): array
    {
        $holidayEntries = [];

        foreach ($events as $userId => $userEvents) {
            foreach ($userEvents as $event) {
                if ($event instanceof UserPublicHolidaysDTO) {
                    $holidayEntries[$userId] = $event;
                }
            }
        }

        $filteredHolidays = $this->usersEventsProvider->filterWeekendHolidays($holidayEntries);

        foreach ($events as $userId => $userEvents) {
            $events[$userId] = array_values(array_filter(
                $userEvents,
                fn (LeaveRequestDTO|UserPublicHolidaysDTO $event) => !$event instanceof UserPublicHolidaysDTO,
            ));

            if (isset($filteredHolidays[$userId])) {
                $events[$userId][] = $filteredHolidays[$userId];
            }

            if ([] === $events[$userId]) {
                unset($events[$userId]);
            }
        }

        return $events;
    }
}
