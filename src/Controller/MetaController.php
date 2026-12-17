<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Controller;

use Catlyn\DataQualityBundle\Field\FieldCatalog;
use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Catlyn\DataQualityBundle\Repository\ScoreRepository;
use Catlyn\DataQualityBundle\Rule\ObjectRuleRegistry;
use Catlyn\DataQualityBundle\Rule\RuleTypeRegistry;
use Catlyn\DataQualityBundle\Security\UserContext;
use Catlyn\DataQualityBundle\Service\RuleSuggester;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Tool;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
class MetaController extends AbstractController
{
    public function __construct(
        private readonly RuleTypeRegistry $types,
        private readonly ObjectRuleRegistry $objectRules,
        private readonly FieldCatalog $catalog,
        private readonly RuleSuggester $suggester,
        private readonly ProfileRepository $profiles,
        private readonly ScoreRepository $scores,
        private readonly UserContext $user,
        #[Autowire('%catlyn_data_quality.recalculate_on_save%')] private readonly string $recalculateOnSave,
        #[Autowire('%catlyn_data_quality.sync_recalculate_limit%')] private readonly int $syncLimit,
    ) {
    }

    #[Route('/meta', name: 'catlyn_dq_api_meta', methods: ['GET'])]
    public function meta(Request $request): JsonResponse
    {
        $classes = [];
        $listing = new ClassDefinition\Listing();
        foreach ($listing->load() as $class) {
            $classes[] = ['id' => (string) $class->getId(), 'name' => (string) $class->getName(), 'title' => Texts::label($class->getTitle() ?: (string) $class->getName()), 'group' => $class->getGroup() ? Texts::label((string) $class->getGroup()) : $class->getGroup()];
        }
        usort($classes, static fn ($a, $b) => strcasecmp($a['title'], $b['title']));

        $display = $this->user->getUser()?->getLanguage() ?: 'en';
        $languages = [];
        foreach (Tool::getValidLanguages() as $code) {
            $name = class_exists(\Locale::class) ? \Locale::getDisplayName($code, $display) : $code;
            $languages[] = ['code' => $code, 'name' => $name ?: $code];
        }

        $objectRules = [];
        foreach ($this->objectRules->all() as $rule) {
            $objectRules[] = ['name' => $rule->getName(), 'label' => Texts::t($rule->getLabel()), 'options' => $rule->getOptionFields(), 'classIds' => $rule->getSupportedClassIds()];
        }

        return $this->json([
            'ruleTypes' => $this->types->describe(),
            'objectRules' => $objectRules,
            'classes' => $classes,
            'languages' => $languages,
            'permissions' => ['view' => $this->user->canView(), 'manage' => $this->user->canManage()],
            'settings' => ['recalculateOnSave' => $this->recalculateOnSave, 'syncLimit' => $this->syncLimit],
        ]);
    }

    #[Route('/classes/{classId}/fields', name: 'catlyn_dq_api_fields', methods: ['GET'])]
    public function fields(string $classId): JsonResponse
    {
        $this->classOr404($classId);
        $fields = [];
        foreach ($this->catalog->forClass($classId) as $path => $f) {
            $fields[] = ['path' => $path] + $f;
        }

        return $this->json(['fields' => $fields]);
    }

    #[Route('/classes/{classId}/suggestions', name: 'catlyn_dq_api_suggestions', methods: ['GET'])]
    public function suggestions(Request $request, string $classId): JsonResponse
    {
        $this->classOr404($classId);
        $existing = [];
        if ($profileId = $request->query->getInt('profile')) {
            $existing = $this->profiles->find($profileId)?->rules ?? [];
        }

        return $this->json(['suggestions' => $this->suggester->suggest($classId, $existing)]);
    }

    #[Route('/classes/{classId}/objects', name: 'catlyn_dq_api_class_objects', methods: ['GET'])]
    public function objects(Request $request, string $classId): JsonResponse
    {
        $this->classOr404($classId);

        return $this->json(['items' => $this->scores->searchObjects($classId, (string) $request->query->get('q', ''), 20)]);
    }

    private function classOr404(string $classId): ClassDefinition
    {
        return ClassDefinition::getById($classId) ?? throw new NotFoundHttpException(Texts::t('This class no longer exists.'));
    }
}
