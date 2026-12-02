<?php

declare(strict_types=1);

namespace OCA\Garage\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;

/** @extends QBMapper<array<string, mixed>> */
final class VehicleMapper extends QBMapper {
    public function __construct(IDBConnection $db) {
        parent::__construct($db, 'garage_vehicles');
    }

    /** @return list<array<string, mixed>> */
    public function findAllByUid(string $uid): array {
        $query = $this->db->getQueryBuilder();
        $query->select('*')
            ->from($this->getTableName())
            ->where($query->expr()->eq('uid', $query->createNamedParameter($uid)))
            ->andWhere($query->expr()->isNull('deleted_at'))
            ->orderBy('created_at', 'DESC')
            ->addOrderBy('id', 'DESC');

        $result = $query->executeQuery();

        try {
            return $result->fetchAllAssociative();
        } finally {
            $result->closeCursor();
        }
    }

    /** @return array<string, mixed>|null */
    public function findOwned(string $uid, int $id): ?array {
        $query = $this->db->getQueryBuilder();
        $query->select('*')
            ->from($this->getTableName())
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))
            ->andWhere($query->expr()->eq('uid', $query->createNamedParameter($uid)))
            ->andWhere($query->expr()->isNull('deleted_at'));

        $result = $query->executeQuery();

        try {
            $row = $result->fetchAssociative();
            return $row === false ? null : $row;
        } finally {
            $result->closeCursor();
        }
    }
}
