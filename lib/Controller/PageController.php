<?php

declare(strict_types=1);

namespace OCA\Garage\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;

final class PageController extends Controller {
    public function __construct(string $appName, IRequest $request) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): TemplateResponse {
        $response = new TemplateResponse($this->appName, 'main');
        $policy = new ContentSecurityPolicy();
        $policy->addAllowedImageDomain('https://upload.wikimedia.org');
        return $response->setContentSecurityPolicy($policy);
    }
}
