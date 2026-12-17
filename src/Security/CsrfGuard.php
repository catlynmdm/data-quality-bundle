<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Security;

use Catlyn\Bundle\AdminBundle\Security\CsrfProtectionHandler;
use Catlyn\DataQualityBundle\I18n\Texts;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Session token for state-changing API calls; works for both the classic admin and the new UI.
 */
final class CsrfGuard
{
    public const HEADER = 'X-Catlyn-DQ-Token';
    private const SESSION_KEY = '_catlyn_dq_csrf';

    public function __construct(private readonly ?CsrfProtectionHandler $adminCsrf = null)
    {
    }

    /** The classic admin checks its own token on every POST under /admin, so the UI sends both. */
    public function adminToken(Request $request): ?string
    {
        if (!$this->adminCsrf || !$request->hasSession()) {
            return null;
        }
        $this->adminCsrf->generateCsrfToken($request->getSession());

        return $this->adminCsrf->getCsrfToken($request->getSession());
    }

    public function token(Request $request): string
    {
        $session = $request->getSession();
        $token = $session->get(self::SESSION_KEY);
        if (!is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(32));
            $session->set(self::SESSION_KEY, $token);
        }

        return $token;
    }

    public function check(Request $request): void
    {
        if (in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $expected = $request->hasSession() ? $request->getSession()->get(self::SESSION_KEY) : null;
        $given = (string) $request->headers->get(self::HEADER, '');
        if (!is_string($expected) || $expected === '' || !hash_equals($expected, $given)) {
            throw new AccessDeniedHttpException(Texts::t('Your session expired. Reload the page and try again.'));
        }
    }
}
