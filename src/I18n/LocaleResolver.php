<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\I18n;

use Catlyn\DataQualityBundle\Security\UserContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Picks the UI language: the workspace's ?lang=, then the language the app sends with API calls,
 * then the signed-in user's language, then the browser's, then English.
 */
final class LocaleResolver
{
    public const SUPPORTED = ['en', 'de', 'fr', 'it'];
    public const DEFAULT = 'en';
    public const HEADER = 'X-Catlyn-DQ-Lang';
    private const ATTRIBUTE = '_catlyn_dq_lang';

    public function __construct(
        private readonly RequestStack $requests,
        private readonly ?UserContext $user = null,
    ) {
    }

    /** "de", "de_CH" or "de-CH" become "de"; anything else becomes null. */
    public static function normalize(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $primary = strtolower(explode('_', str_replace('-', '_', trim($value)))[0]);

        return in_array($primary, self::SUPPORTED, true) ? $primary : null;
    }

    public function resolve(?Request $request = null): string
    {
        $request ??= $this->requests->getCurrentRequest();
        if ($request === null) {
            // console and queue workers: only a signed-in user (rare) changes the language
            return self::normalize($this->userLanguage()) ?? self::DEFAULT;
        }
        $cached = $request->attributes->get(self::ATTRIBUTE);
        if (is_string($cached)) {
            return $cached;
        }

        $lang = self::normalize($request->query->all()['lang'] ?? null)
            ?? self::normalize($request->headers->get(self::HEADER))
            ?? self::normalize($this->userLanguage())
            ?? self::fromBrowser($request)
            ?? self::DEFAULT;
        $request->attributes->set(self::ATTRIBUTE, $lang);

        return $lang;
    }

    private function userLanguage(): ?string
    {
        try {
            return $this->user?->getUser()?->getLanguage();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function fromBrowser(Request $request): ?string
    {
        foreach ($request->getLanguages() as $language) {
            if ($lang = self::normalize($language)) {
                return $lang;
            }
        }

        return null;
    }
}
