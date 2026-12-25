<?php

declare(strict_types=1);

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

beforeEach(function (): void {
    static::bootKernel();
    $this->router = static::getContainer()->get('router');
});

it('builds absolute invitation URLs from the configured base URL when there is no request', function (): void {
    $url = $this->router->generate(
        'app_user_invitation',
        ['token' => 'some-token'],
        UrlGeneratorInterface::ABSOLUTE_URL,
    );

    expect($url)->toBe('https://whoisooo.test/invitation/some-token');
});

it('never falls back to localhost for absolute URLs', function (): void {
    $url = $this->router->generate(
        'app_dashboard',
        [],
        UrlGeneratorInterface::ABSOLUTE_URL,
    );

    expect($url)->toStartWith('https://whoisooo.test/')
        ->and($url)->not->toContain('localhost');
});

it('builds an absolute leave request detail URL for Slack notifications', function (): void {
    $id = '123e4567-e89b-12d3-a456-426614174000';
    $url = $this->router->generate(
        'app_dashboard_app_leave_request_detail',
        ['entityId' => $id],
        UrlGeneratorInterface::ABSOLUTE_URL,
    );

    expect($url)->toStartWith('https://whoisooo.test/')
        ->and($url)->toContain($id);
});

it('does not expose the Slack interactive approval endpoint in the notification-only deployment', function (): void {
    expect($this->router->getRouteCollection()->get('app_api_slack_interactive_endpoint'))->toBeNull();
});
