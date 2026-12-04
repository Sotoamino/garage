<?php

declare(strict_types=1);

namespace OCA\Garage\Service;

use InvalidArgumentException;
use OCA\Garage\Db\VehicleMapper;
use OCA\Garage\Exception\VehicleNotFoundException;
use OCP\IDBConnection;

final class VehicleService {
    public function __construct(
        private VehicleMapper $mapper,
        private IDBConnection $db,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function allForUser(string $uid): array {
        return $this->mapper->findAllByUid($uid);
    }

    /** @return array<string, mixed> */
    public function findForUser(string $uid, int $id): array {
        return $this->mapper->findOwned($uid, $id) ?? throw new VehicleNotFoundException('Véhicule introuvable.');
    }

    /** @return array<string, mixed> */
    public function create(string $uid, string $name, ?string $registration, ?int $year): array {
        [$name, $registration, $year] = $this->validate($name, $registration, $year);

        $query = $this->db->getQueryBuilder();
        $query->insert('garage_vehicles')->values([
            'uid' => $query->createNamedParameter($uid),
            'name' => $query->createNamedParameter($name),
            'registration' => $query->createNamedParameter($registration),
            'year' => $query->createNamedParameter($year),
            'created_at' => $query->createNamedParameter(time()),
            'updated_at' => $query->createNamedParameter(time()),
        ])->executeStatement();

        $id = $query->getLastInsertId();
        return $this->findForUser($uid, $id);
    }

    /** @return array<string, mixed> */
    public function update(string $uid, int $id, string $name, ?string $registration, ?int $year): array {
        $this->findForUser($uid, $id);
        [$name, $registration, $year] = $this->validate($name, $registration, $year);

        $query = $this->db->getQueryBuilder();
        $query->update('garage_vehicles')
            ->set('name', $query->createNamedParameter($name))
            ->set('registration', $query->createNamedParameter($registration))
            ->set('year', $query->createNamedParameter($year))
            ->set('updated_at', $query->createNamedParameter(time()))
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))
            ->andWhere($query->expr()->eq('uid', $query->createNamedParameter($uid)))
            ->andWhere($query->expr()->isNull('deleted_at'))
            ->executeStatement();

        return $this->findForUser($uid, $id);
    }

    public function updateDetails(
        string $uid,
        int $id,
        ?string $brand,
        ?string $model,
        ?string $fuelType,
        ?string $engine,
        ?string $vin,
        ?string $firstRegistration,
        ?string $purchaseDate,
        ?int $purchasePriceCents,
        ?int $currentOdometerKm,
        ?string $notes,
    ): array {
        $this->findForUser($uid, $id);
        $values = [
            'brand' => $brand,
            'model' => $model,
            'fuel_type' => $fuelType,
            'engine' => $engine,
            'vin' => $vin,
            'first_registration' => $firstRegistration,
            'purchase_date' => $purchaseDate,
            'purchase_price_cents' => $purchasePriceCents,
            'current_odometer_km' => $currentOdometerKm,
            'notes' => $notes,
        ];
        foreach (['brand' => 80, 'model' => 100, 'fuel_type' => 32, 'engine' => 100, 'vin' => 32] as $field => $limit) {
            if ($values[$field] !== null && mb_strlen($values[$field]) > $limit) {
                throw new InvalidArgumentException('Le champ ' . $field . ' est trop long.');
            }
        }
        if ($currentOdometerKm !== null && $currentOdometerKm < 0) {
            throw new InvalidArgumentException('Le kilométrage ne peut pas être négatif.');
        }
        if ($purchasePriceCents !== null && $purchasePriceCents < 0) {
            throw new InvalidArgumentException('Le prix d’achat ne peut pas être négatif.');
        }

        $query = $this->db->getQueryBuilder();
        $query->update('garage_vehicles');
        foreach ($values as $field => $value) {
            $query->set($field, $query->createNamedParameter($value));
        }
        $query->set('updated_at', $query->createNamedParameter(time()))
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))
            ->andWhere($query->expr()->eq('uid', $query->createNamedParameter($uid)))
            ->andWhere($query->expr()->isNull('deleted_at'))
            ->executeStatement();

        return $this->findForUser($uid, $id);
    }

    public function updatePhoto(string $uid, int $id, array $photo): array {
        $this->findForUser($uid, $id);
        $query = $this->db->getQueryBuilder();
        $query->update('garage_vehicles');
        foreach (['photo_url', 'photo_page_url', 'photo_title', 'photo_author', 'photo_license', 'photo_license_url'] as $field) {
            $query->set($field, $query->createNamedParameter($photo[$field] ?? null));
        }
        $query->set('updated_at', $query->createNamedParameter(time()))
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))
            ->andWhere($query->expr()->eq('uid', $query->createNamedParameter($uid)))
            ->andWhere($query->expr()->isNull('deleted_at'))
            ->executeStatement();
        return $this->findForUser($uid, $id);
    }

    public function softDelete(string $uid, int $id): void {
        $this->findForUser($uid, $id);

        $query = $this->db->getQueryBuilder();
        $query->update('garage_vehicles')
            ->set('deleted_at', $query->createNamedParameter(time()))
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))
            ->andWhere($query->expr()->eq('uid', $query->createNamedParameter($uid)))
            ->andWhere($query->expr()->isNull('deleted_at'))
            ->executeStatement();
    }

    /** @return array{string, ?string, ?int} */
    private function validate(string $name, ?string $registration, ?int $year): array {
        $name = trim($name);
        $registration = $registration !== null ? trim($registration) : null;
        $registration = $registration === '' ? null : $registration;

        if ($name === '' || mb_strlen($name) > 128) {
            throw new InvalidArgumentException('Le nom est obligatoire et ne doit pas dépasser 128 caractères.');
        }
        if ($registration !== null && mb_strlen($registration) > 32) {
            throw new InvalidArgumentException('L’immatriculation ne doit pas dépasser 32 caractères.');
        }
        if ($year !== null && ($year < 1886 || $year > ((int)date('Y') + 1))) {
            throw new InvalidArgumentException('L’année du véhicule est invalide.');
        }

        return [$name, $registration, $year];
    }
}
