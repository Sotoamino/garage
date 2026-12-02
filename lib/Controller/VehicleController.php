<?php

declare(strict_types=1);

namespace OCA\Garage\Controller;

use InvalidArgumentException;
use OCA\Garage\Exception\VehicleNotFoundException;
use OCA\Garage\Service\VehicleService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;

final class VehicleController extends OCSController {
    public function __construct(
        string $appName,
        IRequest $request,
        private VehicleService $service,
        private IUserSession $userSession,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function index(): DataResponse {
        $uid = $this->uid();
        return $uid === null
            ? new DataResponse(['message' => 'Authentification requise.'], Http::STATUS_UNAUTHORIZED)
            : new DataResponse($this->service->allForUser($uid));
    }

    #[NoAdminRequired]
    public function create(string $name, ?string $registration = null, ?int $year = null, ?string $brand = null, ?string $model = null, ?string $fuelType = null, ?string $engine = null, ?string $vin = null, ?string $firstRegistration = null, ?string $purchaseDate = null, ?int $purchasePriceCents = null, ?int $currentOdometerKm = null, ?string $notes = null): DataResponse {
        $uid = $this->uid();
        if ($uid === null) {
            return new DataResponse(['message' => 'Authentification requise.'], Http::STATUS_UNAUTHORIZED);
        }

        try {
            $vehicle = $this->service->create($uid, $name, $registration, $year);
            $vehicle = $this->service->updateDetails($uid, (int)$vehicle['id'], $brand, $model, $fuelType, $engine, $vin, $firstRegistration, $purchaseDate, $purchasePriceCents, $currentOdometerKm, $notes);
            return new DataResponse($vehicle, Http::STATUS_CREATED);
        } catch (InvalidArgumentException $exception) {
            return new DataResponse(['message' => $exception->getMessage()], Http::STATUS_BAD_REQUEST);
        }
    }

    #[NoAdminRequired]
    public function show(int $id): DataResponse {
        $uid = $this->uid();
        if ($uid === null) {
            return new DataResponse(['message' => 'Authentification requise.'], Http::STATUS_UNAUTHORIZED);
        }

        try {
            return new DataResponse($this->service->findForUser($uid, $id));
        } catch (VehicleNotFoundException) {
            return new DataResponse(['message' => 'Véhicule introuvable.'], Http::STATUS_NOT_FOUND);
        }
    }

    #[NoAdminRequired]
    public function update(int $id, string $name, ?string $registration = null, ?int $year = null, ?string $brand = null, ?string $model = null, ?string $fuelType = null, ?string $engine = null, ?string $vin = null, ?string $firstRegistration = null, ?string $purchaseDate = null, ?int $purchasePriceCents = null, ?int $currentOdometerKm = null, ?string $notes = null): DataResponse {
        $uid = $this->uid();
        if ($uid === null) {
            return new DataResponse(['message' => 'Authentification requise.'], Http::STATUS_UNAUTHORIZED);
        }

        try {
            $this->service->update($uid, $id, $name, $registration, $year);
            return new DataResponse($this->service->updateDetails($uid, $id, $brand, $model, $fuelType, $engine, $vin, $firstRegistration, $purchaseDate, $purchasePriceCents, $currentOdometerKm, $notes));
        } catch (VehicleNotFoundException) {
            return new DataResponse(['message' => 'Véhicule introuvable.'], Http::STATUS_NOT_FOUND);
        } catch (InvalidArgumentException $exception) {
            return new DataResponse(['message' => $exception->getMessage()], Http::STATUS_BAD_REQUEST);
        }
    }

    #[NoAdminRequired]
    public function destroy(int $id): DataResponse {
        $uid = $this->uid();
        if ($uid === null) {
            return new DataResponse(['message' => 'Authentification requise.'], Http::STATUS_UNAUTHORIZED);
        }

        try {
            $this->service->softDelete($uid, $id);
            return new DataResponse(['deleted' => true]);
        } catch (VehicleNotFoundException) {
            return new DataResponse(['message' => 'Véhicule introuvable.'], Http::STATUS_NOT_FOUND);
        }
    }

    private function uid(): ?string {
        return $this->userSession->getUser()?->getUID();
    }
}
