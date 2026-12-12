<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Tests\Unit\EventListener;

use Catlyn\DataQualityBundle\EventListener\ApiRequestListener;
use Catlyn\DataQualityBundle\Security\CsrfGuard;
use Catlyn\DataQualityBundle\Security\UserContext;
use Catlyn\DataQualityBundle\Service\ValidationFailed;
use Catlyn\Model\User;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Twig\Environment;

final class ApiRequestListenerTest extends TestCase
{
    private function handle(\Throwable $e, string $route = 'catlyn_dq_api_profiles', ?User $signedIn = null): ExceptionEvent
    {
        $request = new Request();
        $request->attributes->set('_route', $route);
        $event = new ExceptionEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $e);

        $twig = $this->createStub(Environment::class);
        $twig->method('render')->willReturn('error page');
        $users = $this->createStub(UserContext::class);
        $users->method('getUser')->willReturn($signedIn);
        (new ApiRequestListener($users, new CsrfGuard(), $twig, new NullLogger()))->onException($event);

        return $event;
    }

    public function testPagesLeaveFirewallExceptionsToTheFirewall(): void
    {
        // not signed in: the firewall must be able to send the login redirect
        self::assertNull($this->handle(new AccessDeniedException(), 'catlyn_dq_app')->getResponse());
        self::assertNull($this->handle(new AuthenticationCredentialsNotFoundException(), 'catlyn_dq_object')->getResponse());
        self::assertNull($this->handle(new \RuntimeException('wrapped', 0, new AccessDeniedException()), 'catlyn_dq_app')->getResponse());
    }

    public function testApiAnswersWithJsonWhenNotSignedIn(): void
    {
        $response = $this->handle(new AccessDeniedException())->getResponse();

        self::assertSame(401, $response?->getStatusCode());
        self::assertStringContainsString('session ended', (string) $response->getContent());
        self::assertSame(401, $this->handle(new AuthenticationCredentialsNotFoundException())->getResponse()?->getStatusCode());
    }

    public function testApiAnswersForbiddenWhenSignedIn(): void
    {
        $response = $this->handle(new AccessDeniedException(), 'catlyn_dq_api_profiles', new User())->getResponse();

        self::assertSame(403, $response?->getStatusCode());
    }

    public function testOtherErrorsStillGetAnAnswer(): void
    {
        self::assertSame(422, $this->handle(new ValidationFailed(['name' => 'Required.']))->getResponse()?->getStatusCode());
        self::assertSame(500, $this->handle(new \RuntimeException('boom'))->getResponse()?->getStatusCode());
        self::assertSame(500, $this->handle(new \RuntimeException('boom'), 'catlyn_dq_app')->getResponse()?->getStatusCode());
    }

    public function testOtherRoutesAreIgnored(): void
    {
        self::assertNull($this->handle(new \RuntimeException('boom'), 'some_other_route')->getResponse());
    }
}
