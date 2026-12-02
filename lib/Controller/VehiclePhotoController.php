<?php

declare(strict_types=1);

namespace OCA\\Garage\\Controller;

use OCA\\Garage\\Service\\VehiclePhotoService;
use OCA\\Garage\\Service\\VehicleService;
use OCP\\AppFramework\\Http;
use OCP\\AppFramework\\Http\\Attribute\\NoAdminRequired;
use OCP\\AppFramework\\Http\\DataResponse;
use OCP\\AppFramework\\OCSController;
use OCP\\IRequest;
use OCP\\IUserSession;
use RuntimeException;

final class VehiclePhotoController extends OCSController {
    public function __construct(
        string $appName,
        IRequest $request,
        private VehicleService $vehicles,
        private VehiclePhotoService $photos,
        private IUserSession $userSession,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function search(int $id): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return new DataResponse(['message' => 'Authentification requise.'], Http::STATUS_UNAUTHORIZED);
        try {
            $vehicle = $this->vehicles->findForUser($uid, $id);
            return new DataResponse(['results' => $this->photos->search($vehicle)]);
        } catch (\\Throwable $exception) {
            return new DataResponse(['message' => $exception->getMessage()], Http::STATUS_BAD_REQUEST);
        }
    }

    #[NoAdminRequired]
    public function select(int $id, string $title): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return new DataResponse(['message' => 'Authentification requise.'], Http::STATUS_UNAUTHORIZED);
        try {
            $this->vehicles->findForUser($uid, $id);
            $photo = $this->photos->getByTitle($title);
            return new DataResponse($this->vehicles->updatePhoto($uid, $id, $photo));
        } catch (\\Throwable $exception) {
            return new DataResponse(['message' => $exception->getMessage()], Http::STATUS_BAD_REQUEST);
        }
    }

    #[NoAdminRequired]
    public function remove(int $id): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return new DataResponse(['message' => 'Authentification requise.'], Http::STATUS_UNAUTHORIZED);
        try {
            return new DataResponse($this->vehicles->updatePhoto($uid, $id, [
                'photo_url' => null,
                'photo_page_url' => null,
                'photo_title' => null,
                'photo_author' => null,
                'photo_license' => null,
                'photo_license_url' => null,
            ]));
        } catch (\\Throwable $exception) {
            return new DataResponse(['message' => $exception->getMessage()], Http::STATUS_BAD_REQUEST);
        }
    }

    private function uid(): ?string {
        return $this->userSession->getUser()?->getUID();
    }
}
