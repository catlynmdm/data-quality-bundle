<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Controller;

use Catlyn\DataQualityBundle\CatlynDataQualityBundle;
use Catlyn\DataQualityBundle\I18n\LocaleResolver;
use Catlyn\DataQualityBundle\Security\CsrfGuard;
use Catlyn\DataQualityBundle\Security\UserContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Serves the single-page app. Data goes in through a JSON block so the page works with a strict CSP.
 */
class AppController extends AbstractController
{
    public function __construct(
        private readonly UserContext $user,
        private readonly CsrfGuard $csrf,
        private readonly LocaleResolver $locales,
        #[Autowire('%catlyn_data_quality.object_url_template%')] private readonly ?string $objectUrlTemplate,
    ) {
    }

    #[Route('', name: 'catlyn_dq_app', methods: ['GET'])]
    public function app(Request $request): Response
    {
        return $this->renderApp($request, 'app', null);
    }

    #[Route('/object/{id}', name: 'catlyn_dq_object', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function object(Request $request, int $id): Response
    {
        return $this->renderApp($request, 'object', $id);
    }

    private function renderApp(Request $request, string $mode, ?int $objectId): Response
    {
        $user = $this->user->requireView();
        $embed = $request->query->getBoolean('embed') || $mode === 'object';
        $theme = in_array($request->query->get('theme'), ['light', 'dark'], true) ? $request->query->get('theme') : 'auto';
        // ?lang= from the workspace iframe, else the user's language, else the browser's, else English
        $lang = $this->locales->resolve($request);

        $boot = [
            'mode' => $mode,
            'objectId' => $objectId,
            'embed' => $embed,
            'base' => $this->generateUrl('catlyn_dq_app'),
            'csrf' => $this->csrf->token($request),
            'adminCsrf' => $this->csrf->adminToken($request),
            'user' => ['name' => $user->getName(), 'canManage' => $this->user->canManage()],
            'objectUrlTemplate' => $this->objectUrlTemplate,
            'version' => CatlynDataQualityBundle::assetVersion(),
            'lang' => $lang,
        ];

        $response = $this->render('@CatlynDataQuality/app.html.twig', [
            'boot' => $boot,
            'embed' => $embed,
            'theme' => $theme,
            'lang' => $lang,
            'version' => $boot['version'],
        ]);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }
}
