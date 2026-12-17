<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Controller;

use Catlyn\DataQualityBundle\Engine\Evaluation;
use Catlyn\DataQualityBundle\Field\FieldCatalog;
use Catlyn\DataQualityBundle\I18n\Texts;
use Catlyn\DataQualityBundle\Repository\AuditLog;
use Catlyn\DataQualityBundle\Repository\ProfileRepository;
use Catlyn\DataQualityBundle\Repository\ScoreRepository;
use Catlyn\DataQualityBundle\Rule\RuleTypeRegistry;
use Catlyn\DataQualityBundle\Security\UserContext;
use Catlyn\DataQualityBundle\Service\ConfigTransfer;
use Catlyn\DataQualityBundle\Service\Recalculator;
use Catlyn\DataQualityBundle\Service\ValidationFailed;
use Catlyn\Model\DataObject\Concrete;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api')]
class ReportController extends AbstractController
{
    use ApiHelpers;

    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly ScoreRepository $scores,
        private readonly Recalculator $recalculator,
        private readonly FieldCatalog $catalog,
        private readonly RuleTypeRegistry $types,
        private readonly AuditLog $audit,
        private readonly ConfigTransfer $transfer,
        private readonly UserContext $user,
    ) {
    }

    #[Route('/profiles/{id}/dashboard', name: 'catlyn_dq_api_dashboard', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function dashboard(int $id): JsonResponse
    {
        $profile = $this->profileOr404($this->profiles, $id);
        $top = $this->scores->topFailingRules($id, 8);
        foreach ($top as &$row) {
            $row['fieldLabel'] = $row['fieldPath'] ? $this->catalog->label($profile->classId, $row['fieldPath']) : null;
            $row['typeLabel'] = Texts::t($this->types->get($row['type'])?->getLabel() ?? $row['type']);
        }
        unset($row);

        return $this->json([
            'summary' => $this->scores->summary($id, $profile->classId, $profile->passThreshold),
            'distribution' => $this->scores->distribution($id),
            'locales' => $this->scores->localeAverages($id),
            'topFailing' => $top,
            'lowest' => $this->scores->listObjects($id, ['status' => 'failing'], 1, 6, 'score', 'asc')['items'],
            'trend' => $this->scores->snapshots($id, 90),
        ]);
    }

    #[Route('/profiles/{id}/objects', name: 'catlyn_dq_api_objects', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function objects(Request $request, int $id): JsonResponse
    {
        $profile = $this->profileOr404($this->profiles, $id);
        $q = $request->query;
        $locale = (string) $q->get('locale', '');
        if ($locale !== '' && !in_array($locale, $profile->locales ?: \Catlyn\Tool::getValidLanguages(), true)) {
            $locale = '';
        }
        $filters = [
            'q' => mb_substr(trim((string) $q->get('q', '')), 0, 100),
            'min' => self::floatOrNull($q->get('min')),
            'max' => self::floatOrNull($q->get('max')),
            'ruleId' => $q->getInt('ruleId') ?: null,
            'locale' => $locale,
            'status' => (string) $q->get('status', ''),
        ];

        return $this->json($this->scores->listObjects($id, $filters, max(1, $q->getInt('page', 1)), $q->getInt('limit', 50), (string) $q->get('sort', 'score'), (string) $q->get('dir', 'asc')));
    }

    /** Live check of one object for every profile of its class. Nothing is saved. */
    #[Route('/objects/{id}/quality', name: 'catlyn_dq_api_object_quality', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function objectQuality(int $id): JsonResponse
    {
        $object = $this->objectOr404($id);

        return $this->json($this->presentObject($object, $this->recalculator->evaluateObject($object)));
    }

    #[Route('/objects/{id}/recalculate', name: 'catlyn_dq_api_object_recalculate', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function recalculateObject(int $id): JsonResponse
    {
        $object = $this->objectOr404($id);

        return $this->json($this->presentObject($object, $this->recalculator->recalculateObject($object)));
    }

    #[Route('/audit', name: 'catlyn_dq_api_audit', methods: ['GET'])]
    public function audit(Request $request): JsonResponse
    {
        return $this->json($this->audit->list($request->query->getInt('profile') ?: null, max(1, $request->query->getInt('page', 1)), 50));
    }

    #[Route('/profiles/{id}/export.csv', name: 'catlyn_dq_api_export_csv', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function exportCsv(int $id): StreamedResponse
    {
        $profile = $this->profileOr404($this->profiles, $id);
        $response = new StreamedResponse(function () use ($id): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Object ID', 'Path', 'Published', 'Score', 'Passed', 'Failed rules', 'Blocking failures', 'Outdated', 'Calculated at', 'Failing rules']);
            foreach ($this->scores->exportRows($id) as $r) {
                fputcsv($out, array_map([self::class, 'csvSafe'], [
                    $r['object_id'], $r['path'].$r['key'], $r['published'] ? 'yes' : 'no', round((float) $r['score'], 2),
                    $r['passed'] ? 'yes' : 'no', $r['failed_rules'], $r['blocking_failures'], $r['stale'] ? 'yes' : 'no',
                    date('Y-m-d H:i', (int) $r['calculated_at']), (string) $r['failing'],
                ]));
            }
            fclose($out);
        });
        $name = sprintf('data-quality-%s-%s.csv', preg_replace('/[^a-z0-9]+/', '-', strtolower($profile->name)) ?: 'profile', date('Y-m-d'));
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name));

        return $response;
    }

    #[Route('/config/export', name: 'catlyn_dq_api_config_export', methods: ['GET'])]
    public function exportConfig(Request $request): Response
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query->get('profiles', ''))));
        $json = json_encode($this->transfer->export($ids ?: null), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $response = new Response($json, 200, ['Content-Type' => 'application/json']);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'data-quality-config-'.date('Y-m-d').'.json'));

        return $response;
    }

    #[Route('/config/import', name: 'catlyn_dq_api_config_import', methods: ['POST'])]
    public function importConfig(Request $request): JsonResponse
    {
        $this->user->requireManage();
        if (strlen((string) $request->getContent()) > 5 * 1024 * 1024) {
            throw new ValidationFailed(['file' => Texts::t('The file is too large (5 MB at most).')]);
        }

        return $this->json($this->transfer->import($this->body($request)));
    }

    private function objectOr404(int $id): Concrete
    {
        $object = Concrete::getById($id);
        if (!$object instanceof Concrete) {
            throw new NotFoundHttpException(Texts::t('This object no longer exists.'));
        }
        if (!$object->isAllowed('view', $this->user->getUser())) {
            throw new AccessDeniedHttpException(Texts::t('You don\'t have access to this object.'));
        }

        return $object;
    }

    /** @param Evaluation[] $evaluations */
    private function presentObject(Concrete $object, array $evaluations): array
    {
        $classId = (string) $object->getClassId();
        $profiles = [];
        foreach ($evaluations as $evaluation) {
            $data = $evaluation->toArray();
            foreach ($data['results'] as &$r) {
                $r['fieldLabel'] = $r['fieldPath'] ? $this->catalog->label($classId, $r['fieldPath']) : null;
                $r['typeLabel'] = Texts::t($this->types->get($r['type'])?->getLabel() ?? $r['type']);
            }
            unset($r);
            $profiles[] = $data;
        }

        return [
            'object' => [
                'id' => $object->getId(), 'key' => $object->getKey(), 'path' => $object->getRealFullPath(),
                'published' => $object->isPublished(), 'classId' => $classId, 'className' => $object->getClassName(),
            ],
            'profiles' => $profiles,
            'stored' => array_values(array_map(static fn (array $s) => [
                'profileId' => (int) $s['profile_id'], 'score' => (float) $s['score'], 'stale' => (bool) $s['stale'], 'calculatedAt' => (int) $s['calculated_at'],
            ], $this->scores->scoresForObject((int) $object->getId()))),
        ];
    }

    /** Stops spreadsheet apps from running cell values as formulas. */
    private static function csvSafe(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
    }
}
