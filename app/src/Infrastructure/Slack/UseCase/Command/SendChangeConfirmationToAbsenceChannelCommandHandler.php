<?php

declare(strict_types=1);

namespace App\Infrastructure\Slack\UseCase\Command;

use App\Infrastructure\Slack\DTO\Slack\InteractiveNotificationDTO;
use App\Infrastructure\Slack\Service\SlackMessageTranslator;
use App\Shared\DTO\LeaveRequest\LeaveRequestDTO;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class SendChangeConfirmationToAbsenceChannelCommandHandler
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly SlackMessageTranslator $messages,
    ) {
    }

    public function handle(LeaveRequestDTO $leaveRequestDTO, InteractiveNotificationDTO $notificationDTO): void
    {
        if (null === $notificationDTO->responseUrl) {
            return;
        }

        $userDTO = $leaveRequestDTO->user;

        $messageReply = sprintf(
            $this->messages->trans('request.confirmation.summary'),
            $this->messages->trans('status.'.$notificationDTO->status->value),
            $userDTO->firstName,
            $userDTO->lastName,
            $leaveRequestDTO->startDate->format($this->messages->trans('date.full')),
            $leaveRequestDTO->endDate->format($this->messages->trans('date.full'))
        );

        if (!is_null($leaveRequestDTO->approvedBy)) {
            $messageReply .= sprintf(
                $this->messages->trans('request.confirmation.by'),
                $leaveRequestDTO->approvedBy->firstName,
                $leaveRequestDTO->approvedBy->lastName,
            );
        }

        if (true === $leaveRequestDTO->isAutoApproved) {
            $messageReply = sprintf(
                $this->messages->trans('request.confirmation.auto_approved'),
                $userDTO->firstName,
                $userDTO->lastName,
                $leaveRequestDTO->startDate->format($this->messages->trans('date.full')),
                $leaveRequestDTO->endDate->format($this->messages->trans('date.full'))
            );
        }

        $messageReply .= sprintf(
            $this->messages->trans('common.details_link'),
            $this->urlGenerator->generate(
                'app_dashboard_app_leave_request_detail',
                ['entityId' => $leaveRequestDTO->id->toString()],
                UrlGeneratorInterface::ABSOLUTE_URL
            ),
        );

        $this->httpClient->request(
            method: Request::METHOD_POST,
            url: $notificationDTO->responseUrl,
            options: [
                'json' => [
                    'text' => $messageReply,
                    'replace_original' => true,
                ],
            ]
        );
    }
}
