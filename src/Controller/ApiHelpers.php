<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Controller;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Model\Profile;
use Catlyn\DataQualityBundle\Model\Rule;
use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

trait ApiHelpers
{
    private function body(Request $request): array
    {
        $content = (string) $request->getContent();
        if ($content === '') {
            return [];
        }
        try {
            $data = json_decode($content, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new BadRequestHttpException(Texts::t('The request body is not valid JSON.'));
        }

        return is_array($data) ? $data : [];
    }

    private function profileOr404(ProfileRepository $profiles, int $id): Profile
    {
        return $profiles->find($id) ?? throw new NotFoundHttpException(Texts::t('This quality profile no longer exists. Reload the page.'));
    }

    /** @return array{0: Profile, 1: Rule} */
    private function ruleOr404(ProfileRepository $profiles, int $id): array
    {
        $rule = $profiles->findRule($id) ?? throw new NotFoundHttpException(Texts::t('This rule no longer exists. Reload the page.'));

        return [$this->profileOr404($profiles, $rule->profileId), $rule];
    }

    private static function floatOrNull(mixed $v): ?float
    {
        return ($v === null || $v === '' || !is_numeric($v)) ? null : (float) $v;
    }
}
