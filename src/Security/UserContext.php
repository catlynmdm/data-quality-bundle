<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Security;

use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\Model\User;
use Catlyn\Security\User\TokenStorageUserResolver;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Wraps the admin user lookup so the fork only has to change this one class.
 */
class UserContext
{
    public const PERMISSION_VIEW = 'catlyn_dq_view';
    public const PERMISSION_MANAGE = 'catlyn_dq_manage';

    public function __construct(private readonly TokenStorageUserResolver $resolver)
    {
    }

    public function getUser(): ?User
    {
        return $this->resolver->getUser();
    }

    public function can(string $permission): bool
    {
        $user = $this->getUser();

        return $user !== null && ($user->isAdmin() || $user->isAllowed($permission));
    }

    public function canView(): bool
    {
        return $this->can(self::PERMISSION_VIEW) || $this->can(self::PERMISSION_MANAGE);
    }

    public function canManage(): bool
    {
        return $this->can(self::PERMISSION_MANAGE);
    }

    public function requireView(): User
    {
        if (!$this->canView()) {
            throw new AccessDeniedHttpException(Texts::t('You don\'t have access to Data Quality. Ask an administrator for the "Data Quality: view" permission.'));
        }

        return $this->getUser();
    }

    public function requireManage(): User
    {
        if (!$this->can(self::PERMISSION_MANAGE)) {
            throw new AccessDeniedHttpException(Texts::t('Only users with the "Data Quality: manage rules" permission can change rules.'));
        }

        return $this->getUser();
    }
}
