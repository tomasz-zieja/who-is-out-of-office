<?php

declare(strict_types=1);

namespace App\Infrastructure\Slack\UseCase\Command;

use App\Infrastructure\Slack\Service\SlackMessageTranslator;
use App\Shared\DTO\LeaveRequest\LeaveRequestDTO;
use Symfony\Component\Notifier\Bridge\Slack\SlackOptions;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class NotifyUserLeaveRequestStatusChangeCommandHandler
{
    public function __construct(
        private readonly ChatterInterface $chatter,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly SlackMessageTranslator $messages,
    ) {
    }

    public function handle(LeaveRequestDTO $leaveRequestDTO): void
    {

        $slackMemberId = $leaveRequestDTO->user->slackMemberId;
        if (empty($slackMemberId)) {
            return;
        }

        $approvedByText = $this->generateApprovedByText($leaveRequestDTO);


        $options = new SlackOptions([
            'channel' => $slackMemberId,
            'blocks' => [
                [
                    'type' => 'header',
                    'text' => [
                        'type' => 'plain_text',
                        'text' => $this->messages->trans('request.update.header'),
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
                                $this->messages->trans('request.update.status'),
                                $this->messages->trans('status.'.$leaveRequestDTO->status->value),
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
                        [
                            'type' => 'mrkdwn',
                            'text' => $approvedByText,
                        ],
                    ],
                ],
                [
                    'type' => 'section',
                    'fields' => [
                        [
                            'type' => 'mrkdwn',
                            'text' => sprintf(
                                $this->messages->trans('request.update.view'),
                                $this->urlGenerator->generate(
                                    'app_dashboard_app_leave_request_detail',
                                    ['entityId' => $leaveRequestDTO->id->toString()],
                                    UrlGeneratorInterface::ABSOLUTE_URL
                                ),
                            ),
                        ],
                    ],
                ],
            ],
        ]);

        $this->chatter->send(new ChatMessage($this->messages->trans('request.update.subject'))->options($options));
    }

    public function generateApprovedByText(LeaveRequestDTO $leaveRequestDTO): string
    {
        if (true === $leaveRequestDTO->isAutoApproved) {
            return $this->messages->trans('request.update.auto_approved');
        }

        return $leaveRequestDTO->approvedBy ? sprintf(
            $this->messages->trans('request.update.by'),
            $leaveRequestDTO->approvedBy->firstName,
            $leaveRequestDTO->approvedBy->lastName,
        ) : '-';
    }
}
