<?php

declare(strict_types=1);

namespace App\Infrastructure\Slack\UseCase\Command;

use App\Infrastructure\Slack\Exception\SlackNotificationPersistenceException;
use App\Infrastructure\Slack\Repository\LeaveRequestSlackNotificationRepositoryInterface;
use App\Infrastructure\Slack\Service\SlackMessageTranslator;
use App\Shared\DTO\LeaveRequest\LeaveRequestDTO;
use App\Shared\Enum\LeaveRequestStatusEnum;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Notifier\Bridge\Slack\SlackOptions;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class NotifyNewLeaveRequestCommandHandler
{
    public function __construct(
        #[Autowire(env: 'SLACK_AR_APPROVE_CHANNEL_ID')]
        private readonly string $requestsApproveChannelId,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ChatterInterface $chatter,
        private readonly LeaveRequestSlackNotificationRepositoryInterface $slackNotificationRepository,
        private readonly SlackMessageTranslator $messages,
    ) {
    }

    public function handle(LeaveRequestDTO $leaveRequestDTO): void
    {
        $options = new SlackOptions([
            'channel' => $this->requestsApproveChannelId,
            'blocks' => [
                [
                    'type' => 'header',
                    'text' => [
                        'type' => 'plain_text',
                        'text' => sprintf(
                            $this->messages->trans('request.new.header'),
                            $leaveRequestDTO->user->firstName,
                            $leaveRequestDTO->user->lastName
                        ),
                        'emoji' => true,
                    ],
                ],
                [
                    'type' => 'divider',
                ],
                [
                    'type' => 'section',
                    'fields' => [
                        [
                            'type' => 'mrkdwn',
                            'text' => sprintf($this->messages->trans('common.type'), $leaveRequestDTO->leaveType->name),
                        ],
                        [
                            'type' => 'mrkdwn',
                            'text' => sprintf(
                                $this->messages->trans('request.new.created_by'),
                                $this->urlGenerator->generate(
                                    'app_dashboard_app_users_detail',
                                    ['entityId' => $leaveRequestDTO->user->id],
                                    UrlGeneratorInterface::ABSOLUTE_URL
                                ),
                                $leaveRequestDTO->user->firstName,
                                $leaveRequestDTO->user->lastName
                            ),
                        ],
                    ],
                ],
                [
                    'type' => 'section',
                    'fields' => [
                        [
                            'type' => 'mrkdwn',
                            'text' => sprintf(
                                $this->messages->trans('common.when'),
                                $leaveRequestDTO->startDate->format($this->messages->trans('date.full')),
                                $leaveRequestDTO->endDate->format($this->messages->trans('date.full'))
                            ),
                        ],
                    ],
                ],
                [
                    'type' => 'actions',
                    'elements' => [
                        [
                            'type' => 'button',
                            'text' => ['type' => 'plain_text', 'text' => $this->messages->trans('request.new.approve'), 'emoji' => true],
                            'style' => 'primary',
                            'value' => sprintf(
                                'leave-request_%s_%s',
                                LeaveRequestStatusEnum::Approved->value,
                                $leaveRequestDTO->id->toString()
                            ),
                        ],
                        [
                            'type' => 'button',
                            'text' => ['type' => 'plain_text', 'text' => $this->messages->trans('request.new.reject'), 'emoji' => true],
                            'value' => sprintf(
                                'leave-request_%s_%s',
                                LeaveRequestStatusEnum::Rejected->value,
                                $leaveRequestDTO->id->toString()
                            ),
                        ],
                    ],
                ],
            ],
        ]);

        $sentMessage = $this->chatter->send(new ChatMessage($this->messages->trans('request.new.subject'))->options($options));

        if (null !== $sentMessage && null !== $sentMessage->getMessageId()) {
            try {
                $this->slackNotificationRepository->save(
                    $leaveRequestDTO->id->toString(),
                    $this->requestsApproveChannelId,
                    $sentMessage->getMessageId(),
                );
            } catch (\Throwable $exception) {
                throw new SlackNotificationPersistenceException($exception);
            }
        }
    }
}
