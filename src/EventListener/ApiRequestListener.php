<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\EventListener;

use Catlyn\DataQualityBundle\Security\CsrfGuard;
use Catlyn\DataQualityBundle\Security\UserContext;
use Catlyn\DataQualityBundle\Service\ValidationFailed;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Twig\Environment;

/**
 * Permission and CSRF checks for every bundle route, and JSON errors for the API.
 */
final class ApiRequestListener
{
    public function __construct(
        private readonly UserContext $user,
        private readonly CsrfGuard $csrf,
        private readonly Environment $twig,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[AsEventListener(event: KernelEvents::CONTROLLER, priority: 10)]
    public function onController(ControllerEvent $event): void
    {
        $route = (string) $event->getRequest()->attributes->get('_route');
        if (!str_starts_with($route, 'catlyn_dq_')) {
            return;
        }
        $this->user->requireView();
        if (str_starts_with($route, 'catlyn_dq_api_')) {
            $this->csrf->check($event->getRequest());
        }
    }

    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 10)]
    public function onException(ExceptionEvent $event): void
    {
        $route = (string) $event->getRequest()->attributes->get('_route');
        if (!str_starts_with($route, 'catlyn_dq_')) {
            return;
        }
        $e = $event->getThrowable();

        // the firewall turns these into the login redirect (or its own 403); answering here would hide that
        for ($inner = $e; $inner !== null; $inner = $inner->getPrevious()) {
            if ($inner instanceof AccessDeniedException || $inner instanceof AuthenticationException) {
                return;
            }
        }

        if ($e instanceof ValidationFailed) {
            $status = 422;
            $message = $e->getMessage();
        } elseif ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $message = $e->getMessage() ?: Response::$statusTexts[$status] ?? 'Request failed.';
        } else {
            $status = 500;
            $message = 'Something went wrong on the server. Try again, and if it keeps happening ask your administrator to check the logs.';
            $this->logger->error('Data quality request failed: {error}', ['error' => $e->getMessage(), 'exception' => $e]);
        }

        if (str_starts_with($route, 'catlyn_dq_api_')) {
            $body = ['error' => $message];
            if ($e instanceof ValidationFailed) {
                $body['errors'] = $e->errors;
            }
            $event->setResponse(new JsonResponse($body, $status));

            return;
        }

        $event->setResponse(new Response(
            $this->twig->render('@CatlynDataQuality/error.html.twig', ['status' => $status, 'message' => $message]),
            $status,
        ));
    }
}
