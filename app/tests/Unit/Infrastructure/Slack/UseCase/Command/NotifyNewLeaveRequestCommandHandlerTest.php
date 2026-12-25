<?php

declare(strict_types=1);

use App\Infrastructure\Slack\Exception\SlackNotificationPersistenceException;
use App\Infrastructure\Slack\Repository\LeaveRequestSlackNotificationRepositoryInterface;
use App\Infrastructure\Slack\UseCase\Command\NotifyNewLeaveRequestCommandHandler;
use App\Shared\Enum\LeaveRequestStatusEnum;
use App\Tests\_fixtures\Infrastructure\Slack\SlackMessageTranslatorFixture;
use App\Tests\_fixtures\Shared\DTO\LeaveRequest\LeaveRequestDTOFixture;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Notifier\Bridge\Slack\SlackOptions;
use Symfony\Component\Notifier\Bridge\Slack\SlackSentMessage;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

beforeEach(function (): void {
    $this->requestsApproveChannelId = 'C1234567890';
    $this->urlGenerator = mock(UrlGeneratorInterface::class);
    $this->chatter = mock(ChatterInterface::class);
    $this->slackNotificationRepository = mock(LeaveRequestSlackNotificationRepositoryInterface::class);

    $this->handler = new NotifyNewLeaveRequestCommandHandler(
        requestsApproveChannelId: $this->requestsApproveChannelId,
        urlGenerator: $this->urlGenerator,
        chatter: $this->chatter,
        slackNotificationRepository: $this->slackNotificationRepository,
        messages: SlackMessageTranslatorFixture::create(),
    );
});

it('sends slack notification with correct message structure', function () {
    $leaveRequestDTO = LeaveRequestDTOFixture::create([
        'id' => Uuid::fromString('123e4567-e89b-12d3-a456-426614174000'),
        'status' => LeaveRequestStatusEnum::Pending,
        'approvedBy' => null,
    ]);

    $expectedUrl = 'https://example.com/app/dashboard/users/detail/'.$leaveRequestDTO->user->id;
    $expectedRequestUrl = 'https://example.com/app/dashboard/leave-request/'.$leaveRequestDTO->id->toString();

    $this->urlGenerator
        ->expects('generate')
        ->once()
        ->with(
            'app_dashboard_app_users_detail',
            ['entityId' => $leaveRequestDTO->user->id],
            UrlGeneratorInterface::ABSOLUTE_URL
        )
        ->andReturn($expectedUrl);

    $this->urlGenerator
        ->expects('generate')
        ->once()
        ->with(
            'app_dashboard_app_leave_request_detail',
            ['entityId' => $leaveRequestDTO->id->toString()],
            UrlGeneratorInterface::ABSOLUTE_URL
        )
        ->andReturn($expectedRequestUrl);

    $sentMessage = new SlackSentMessage(
        new ChatMessage('test'),
        'slack',
        $this->requestsApproveChannelId,
        '1234567890.123456',
    );

    $this->chatter
        ->expects('send')
        ->once()
        ->withArgs(function (ChatMessage $message) use ($leaveRequestDTO, $expectedUrl, $expectedRequestUrl) {
            $options = $message->getOptions();

            expect($options)->toBeInstanceOf(SlackOptions::class);

            $blocks = $options->toArray()['blocks'];

            expect($blocks[0]['type'])->toBe('header')
                ->and($blocks[0]['text']['type'])->toBe('plain_text')
                ->and($blocks[0]['text']['text'])->toBe(sprintf(
                    'New absence request from %s %s',
                    $leaveRequestDTO->user->firstName,
                    $leaveRequestDTO->user->lastName
                ))
                ->and($blocks[0]['text']['emoji'])->toBeTrue()
                ->and($blocks[1]['type'])->toBe('divider')
                ->and($blocks[2]['type'])->toBe('section')
                ->and($blocks[2]['fields'][0]['type'])->toBe('mrkdwn')
                ->and($blocks[2]['fields'][0]['text'])->toBe(sprintf('*Type:* %s', $leaveRequestDTO->leaveType->name))
                ->and($blocks[2]['fields'][1]['type'])->toBe('mrkdwn')
                ->and($blocks[2]['fields'][1]['text'])->toBe(sprintf(
                    '*Created by:* <%s|%s %s>',
                    $expectedUrl,
                    $leaveRequestDTO->user->firstName,
                    $leaveRequestDTO->user->lastName
                ))
                ->and($blocks[3]['type'])->toBe('section')
                ->and($blocks[3]['fields'][0]['type'])->toBe('mrkdwn')
                ->and($blocks[3]['fields'][0]['text'])->toBe(sprintf(
                    '*When:* %s - %s',
                    $leaveRequestDTO->startDate->format('M d, Y'),
                    $leaveRequestDTO->endDate->format('M d, Y')
                ))
                ->and($blocks[4]['type'])->toBe('section')
                ->and($blocks[4]['text']['type'])->toBe('mrkdwn')
                ->and($blocks[4]['text']['text'])->toBe(sprintf('<%s|View request>', $expectedRequestUrl))
                ->and(array_column($blocks, 'type'))->not->toContain('actions')
                ->and(count($blocks))->toBe(5)
                ->and($options->toArray()['channel'])->toBe($this->requestsApproveChannelId)
                ->and($message->getSubject())->toBe('Absence Approval Request');

            return true;
        })
        ->andReturn($sentMessage);

    $this->slackNotificationRepository
        ->expects('save')
        ->once()
        ->with(
            $leaveRequestDTO->id->toString(),
            $this->requestsApproveChannelId,
            '1234567890.123456',
        );

    $this->handler->handle($leaveRequestDTO);
});

it('does not save notification when chatter returns null', function () {
    $leaveRequestDTO = LeaveRequestDTOFixture::create([
        'id' => Uuid::fromString('123e4567-e89b-12d3-a456-426614174000'),
        'status' => LeaveRequestStatusEnum::Pending,
        'approvedBy' => null,
    ]);

    $this->urlGenerator
        ->expects('generate')
        ->twice()
        ->andReturn('https://example.com/test');

    $this->chatter
        ->expects('send')
        ->once()
        ->andReturn(null);

    $this->slackNotificationRepository
        ->expects('save')
        ->never();

    $this->handler->handle($leaveRequestDTO);
});

it('wraps notification persistence failures after sending', function (): void {
    $leaveRequestDTO = LeaveRequestDTOFixture::create([
        'id' => Uuid::fromString('123e4567-e89b-12d3-a456-426614174000'),
        'status' => LeaveRequestStatusEnum::Pending,
        'approvedBy' => null,
    ]);
    $exception = new RuntimeException('Notification persistence failed.');

    $this->urlGenerator
        ->expects('generate')
        ->twice()
        ->andReturn('https://example.com/test');
    $this->chatter
        ->expects('send')
        ->once()
        ->andReturn(new SlackSentMessage(new ChatMessage('test'), 'slack', $this->requestsApproveChannelId, '1234567890.123456'));
    $this->slackNotificationRepository
        ->expects('save')
        ->once()
        ->andThrow($exception);

    expect(function () use ($leaveRequestDTO): void {
        $this->handler->handle($leaveRequestDTO);
    })
        ->toThrow(SlackNotificationPersistenceException::class, $exception->getMessage());
});

it('sends a Polish request notification when Polish is selected', function (): void {
    $leaveRequest = LeaveRequestDTOFixture::create([
        'startDate' => new DateTimeImmutable('2027-01-11'),
        'endDate' => new DateTimeImmutable('2027-01-15'),
    ]);
    $handler = new NotifyNewLeaveRequestCommandHandler(
        requestsApproveChannelId: $this->requestsApproveChannelId,
        urlGenerator: $this->urlGenerator,
        chatter: $this->chatter,
        slackNotificationRepository: $this->slackNotificationRepository,
        messages: SlackMessageTranslatorFixture::create('pl'),
    );
    $this->urlGenerator->expects('generate')->once()->with(
        'app_dashboard_app_users_detail',
        ['entityId' => $leaveRequest->user->id],
        UrlGeneratorInterface::ABSOLUTE_URL
    )->andReturn('https://example.com/user');
    $this->urlGenerator->expects('generate')->once()->with(
        'app_dashboard_app_leave_request_detail',
        ['entityId' => $leaveRequest->id->toString()],
        UrlGeneratorInterface::ABSOLUTE_URL
    )->andReturn('https://example.com/request');
    $this->chatter->expects('send')->once()->withArgs(function (ChatMessage $message): bool {
        $options = $message->getOptions();
        expect($options)->toBeInstanceOf(SlackOptions::class);
        $blocks = $options->toArray()['blocks'];
        expect($message->getSubject())->toBe('Wniosek o nieobecność do zatwierdzenia')
            ->and($blocks[0]['text']['text'])->toStartWith('Nowy wniosek o nieobecność')
            ->and($blocks[3]['fields'][0]['text'])->toBe('*Termin:* 11.01.2027 – 15.01.2027')
            ->and($blocks[4]['type'])->toBe('section')
            ->and($blocks[4]['text']['text'])->toBe('<https://example.com/request|Zobacz wniosek>')
            ->and(array_column($blocks, 'type'))->not->toContain('actions');

        return true;
    })->andReturnNull();
    $handler->handle($leaveRequest);
});
