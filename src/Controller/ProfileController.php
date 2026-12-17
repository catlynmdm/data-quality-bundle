<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Controller;

use Catlyn\DataQualityBundle\Engine\QualityEvaluator;
use Catlyn\DataQualityBundle\Field\FieldCatalog;
use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Model\Profile;
use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Catlyn\DataQualityBundle\Repository\ScoreRepository;
use Catlyn\DataQualityBundle\Security\UserContext;
use Catlyn\DataQualityBundle\Service\ProfileManager;
use Catlyn\DataQualityBundle\Service\Recalculator;
use Catlyn\DataQualityBundle\Service\ValidationFailed;
use Doctrine\DBAL\Connection;
use Catlyn\Model\DataObject\ClassDefinition;
use Catlyn\Model\DataObject\Concrete;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
class ProfileController extends AbstractController
{
    use ApiHelpers;

    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly ScoreRepository $scores,
        private readonly ProfileManager $manager,
        private readonly Recalculator $recalculator,
        private readonly QualityEvaluator $evaluator,
        private readonly FieldCatalog $catalog,
        private readonly UserContext $user,
        private readonly Connection $db,
        #[Autowire('%catlyn_data_quality.sync_recalculate_limit%')] private readonly int $syncLimit,
    ) {
    }

    #[Route('/profiles', name: 'catlyn_dq_api_profiles', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $stats = $this->scores->overview();
        $out = [];
        foreach ($this->profiles->findAll() as $p) {
            $class = ClassDefinition::getById($p->classId);
            $row = $p->toArray();
            unset($row['rules']);
            $row['ruleCount'] = count($p->rules);
            $row['activeRuleCount'] = count($p->getActiveRules());
            $row['className'] = $class ? Texts::label((string) ($class->getTitle() ?: $class->getName())) : null;
            $row['classMissing'] = $class === null;
            $row['stats'] = $stats[$p->id] ?? ['objects' => 0, 'avgScore' => null, 'passing' => 0, 'stale' => 0];
            $out[] = $row;
        }

        return $this->json(['profiles' => $out]);
    }

    #[Route('/profiles', name: 'catlyn_dq_api_profile_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $this->user->requireManage();
        $data = $this->body($request);
        $rules = is_array($data['rules'] ?? null) ? array_values($data['rules']) : [];

        $profile = $this->db->transactional(function () use ($data, $rules): Profile {
            $profile = $this->manager->saveProfile($data);
            if ($rules) {
                $this->manager->addRules($profile, $rules);
            }

            return $profile;
        });

        return $this->json(['profile' => $this->present($this->profileOr404($this->profiles, (int) $profile->id))], 201);
    }

    #[Route('/profiles/{id}', name: 'catlyn_dq_api_profile', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->json(['profile' => $this->present($this->profileOr404($this->profiles, $id))]);
    }

    #[Route('/profiles/{id}', name: 'catlyn_dq_api_profile_update', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function update(Request $request, int $id): JsonResponse
    {
        $this->user->requireManage();
        $profile = $this->manager->saveProfile($this->body($request), $this->profileOr404($this->profiles, $id));

        return $this->json(['profile' => $this->present($this->profileOr404($this->profiles, (int) $profile->id))]);
    }

    #[Route('/profiles/{id}', name: 'catlyn_dq_api_profile_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $this->user->requireManage();
        $this->manager->deleteProfile($this->profileOr404($this->profiles, $id));

        return $this->json(['deleted' => true]);
    }

    #[Route('/profiles/{id}/duplicate', name: 'catlyn_dq_api_profile_duplicate', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function duplicate(Request $request, int $id): JsonResponse
    {
        $this->user->requireManage();
        $source = $this->profileOr404($this->profiles, $id);
        $name = trim((string) ($this->body($request)['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 190) {
            throw new ValidationFailed(['name' => Texts::t('Give the copy a name (190 characters at most).')]);
        }
        $copy = $this->manager->duplicateProfile($source, $name);

        return $this->json(['profile' => $this->present($this->profileOr404($this->profiles, (int) $copy->id))], 201);
    }

    #[Route('/profiles/{id}/rules', name: 'catlyn_dq_api_rule_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addRule(Request $request, int $id): JsonResponse
    {
        $this->user->requireManage();
        $profile = $this->profileOr404($this->profiles, $id);
        $data = $this->body($request);
        if (isset($data['rules']) && is_array($data['rules'])) {
            $this->manager->addRules($profile, array_values($data['rules']));
        } else {
            $this->manager->saveRule($profile, $data);
        }

        return $this->json(['profile' => $this->present($this->profileOr404($this->profiles, $id))], 201);
    }

    #[Route('/profiles/{id}/rules/validate', name: 'catlyn_dq_api_rule_validate', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function validateRule(Request $request, int $id): JsonResponse
    {
        $profile = $this->profileOr404($this->profiles, $id);
        $data = $this->body($request);
        $existing = !empty($data['id']) ? $this->profiles->findRule((int) $data['id']) : null;
        $rule = $this->manager->buildRule($profile, $data, $existing);

        return $this->json(['valid' => true, 'name' => $rule->name]);
    }

    #[Route('/rules/{id}', name: 'catlyn_dq_api_rule_update', requirements: ['id' => '\d+'], methods: ['PUT'])]
    public function updateRule(Request $request, int $id): JsonResponse
    {
        $this->user->requireManage();
        [$profile, $rule] = $this->ruleOr404($this->profiles, $id);
        $this->manager->saveRule($profile, $this->body($request), $rule);

        return $this->json(['profile' => $this->present($this->profileOr404($this->profiles, (int) $profile->id))]);
    }

    #[Route('/rules/{id}', name: 'catlyn_dq_api_rule_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteRule(int $id): JsonResponse
    {
        $this->user->requireManage();
        [$profile, $rule] = $this->ruleOr404($this->profiles, $id);
        $this->manager->deleteRule($profile, $rule);

        return $this->json(['profile' => $this->present($this->profileOr404($this->profiles, (int) $profile->id))]);
    }

    #[Route('/profiles/{id}/rules/reorder', name: 'catlyn_dq_api_rule_reorder', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reorder(Request $request, int $id): JsonResponse
    {
        $this->user->requireManage();
        $profile = $this->profileOr404($this->profiles, $id);
        $ids = array_map('intval', (array) ($this->body($request)['ids'] ?? []));
        $known = array_map(static fn ($r) => (int) $r->id, $profile->rules);
        if (count($ids) !== count($known) || array_diff($known, $ids)) {
            throw new ValidationFailed(['ids' => Texts::t('The rule list changed in the meantime. Reload the page and try again.')]);
        }
        $this->manager->reorder($profile, $ids);

        return $this->json(['profile' => $this->present($this->profileOr404($this->profiles, $id))]);
    }

    #[Route('/profiles/{id}/normalize-weights', name: 'catlyn_dq_api_normalize', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function normalize(int $id): JsonResponse
    {
        $this->user->requireManage();
        $this->manager->normalizeWeights($this->profileOr404($this->profiles, $id));

        return $this->json(['profile' => $this->present($this->profileOr404($this->profiles, $id))]);
    }

    /** Runs a draft rule against one object without saving anything. */
    #[Route('/profiles/{id}/rules/test', name: 'catlyn_dq_api_rule_test', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function test(Request $request, int $id): JsonResponse
    {
        $profile = $this->profileOr404($this->profiles, $id);
        $data = $this->body($request);
        $existing = !empty($data['rule']['id']) ? $this->profiles->findRule((int) $data['rule']['id']) : null;
        $rule = $this->manager->buildRule($profile, (array) ($data['rule'] ?? []), $existing);

        $object = Concrete::getById((int) ($data['objectId'] ?? 0));
        if (!$object instanceof Concrete || (string) $object->getClassId() !== $profile->classId) {
            throw new ValidationFailed(['objectId' => Texts::t('Pick an object of the profile\'s class to test with.')]);
        }
        if (!$object->isAllowed('view', $this->user->getUser())) {
            throw new ValidationFailed(['objectId' => Texts::t('You don\'t have access to this object. Pick another one.')]);
        }

        return $this->json([
            'object' => ['id' => $object->getId(), 'key' => $object->getKey(), 'path' => $object->getRealFullPath()],
            'result' => $this->evaluator->evaluateRule($object, $profile, $rule)->toArray(),
        ]);
    }

    /** Small profiles run inline so users see results at once; big ones go to the queue. */
    #[Route('/profiles/{id}/recalculate', name: 'catlyn_dq_api_recalculate', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function recalculate(Request $request, int $id): JsonResponse
    {
        $this->user->requireManage();
        $profile = $this->profileOr404($this->profiles, $id);
        if (!$profile->active) {
            throw new ValidationFailed(['profile' => Texts::t('Turn the profile on before calculating scores.')]);
        }
        $onlyStale = (bool) ($this->body($request)['onlyStale'] ?? false);
        $total = $this->scores->countObjectsForClass($profile->classId);

        if ($total > $this->syncLimit) {
            $queued = $this->recalculator->queueProfile($profile, $onlyStale);

            return $this->json(['mode' => 'queued', 'queued' => $queued, 'total' => $total]);
        }

        @set_time_limit(300);
        $processed = 0;
        $failed = 0;
        $after = 0;
        while ($ids = $this->scores->objectIdsForClass($profile->classId, $after, 200, $onlyStale, $profile->id)) {
            [$p, $f] = $this->recalculator->recalculateIds($ids, $profile->id);
            $processed += $p;
            $failed += $f;
            $after = (int) end($ids);
        }
        $this->scores->recordSnapshot((int) $profile->id);

        return $this->json(['mode' => 'sync', 'processed' => $processed, 'failed' => $failed, 'total' => $total]);
    }

    private function present(Profile $profile): array
    {
        $data = $profile->toArray();
        $class = ClassDefinition::getById($profile->classId);
        $data['className'] = $class ? Texts::label((string) ($class->getTitle() ?: $class->getName())) : null;
        $data['classMissing'] = $class === null;
        $total = $profile->getTotalWeight();
        foreach ($profile->rules as $i => $rule) {
            $data['rules'][$i]['fieldLabel'] = $rule->fieldPath !== '' ? $this->catalog->label($profile->classId, $rule->fieldPath) : null;
            $data['rules'][$i]['share'] = ($rule->active && $total > 0) ? round($rule->weight / $total * 100, 1) : 0;
        }
        $data['stats'] = $this->scores->summary((int) $profile->id, $profile->classId, $profile->passThreshold);

        return $data;
    }
}
