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

        $id = (int)$this->db->lastInsertId('*PREFIX*garage_vehicles');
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
