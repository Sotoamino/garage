<?php

declare(strict_types=1);

namespace OCA\Garage\Controller;

use InvalidArgumentException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;

final class GarageDataController extends OCSController {
    public function __construct(
        string $appName,
        IRequest $request,
        private IDBConnection $db,
        private IUserSession $userSession,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function dashboard(): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();

        $vehicles = $this->selectRows('garage_vehicles', $uid, 'created_at');
        $services = $this->selectRows('garage_services', $uid, 'service_date', 8);
        $fuel = $this->selectRows('garage_fuel', $uid, 'fill_date', 8);
        $expenses = $this->selectRows('garage_expenses', $uid, 'expense_date', 8);
        $reminders = $this->selectRows('garage_reminders', $uid, 'due_date', 30);
        $year = (int)date('Y');
        $yearExpenses = $this->sumForYear($uid, $year);
        $fuelCents = $this->sumForYear($uid, $year, 'garage_fuel', 'fill_date');
        $serviceCents = $this->sumForYear($uid, $year, 'garage_services', 'service_date');
        return new DataResponse([
            'vehicles' => $vehicles,
            'recentServices' => $services,
            'recentFuel' => $fuel,
            'recentExpenses' => $expenses,
            'reminders' => $reminders,
            'stats' => [
                'vehicleCount' => count($vehicles),
                'upcomingReminders' => count(array_filter($reminders, static fn(array $r): bool => ($r['status'] ?? 'open') === 'open')),
                'annualExpensesCents' => $yearExpenses,
                'annualFuelCents' => $fuelCents,
                'annualServiceCents' => $serviceCents,
            ],
        ]);
    }

    #[NoAdminRequired]
    public function services(?int $vehicleId = null): DataResponse {
        return $this->listResponse('garage_services', 'service_date', $vehicleId);
    }

    #[NoAdminRequired]
    public function createService(int $vehicleId, string $serviceDate, string $serviceType, string $title, ?int $odometerKm = null, ?string $provider = null, ?string $description = null, int $laborCents = 0, int $partsCents = 0, ?string $nextDueDate = null, ?int $nextDueKm = null): DataResponse {
        if ($laborCents < 0 || $partsCents < 0 || ($odometerKm !== null && $odometerKm < 0) || ($nextDueKm !== null && $nextDueKm < 0)) return new DataResponse(['message' => 'Vérifiez les montants et les kilométrages.'], Http::STATUS_BAD_REQUEST);
        return $this->createResponse('garage_services', $vehicleId, [
            'service_date' => $serviceDate, 'service_type' => $serviceType, 'title' => $title,
            'odometer_km' => $odometerKm, 'provider' => $provider, 'description' => $description,
            'labor_cents' => $laborCents, 'parts_cents' => $partsCents,
            'total_cents' => $laborCents + $partsCents, 'next_due_date' => $nextDueDate,
            'next_due_km' => $nextDueKm, 'budget_transaction_id' => null, 'file_id' => null,
        ]);
    }

    #[NoAdminRequired]
    public function updateService(int $id, int $vehicleId, string $serviceDate, string $serviceType, string $title, ?int $odometerKm = null, ?string $provider = null, ?string $description = null, int $laborCents = 0, int $partsCents = 0, ?string $nextDueDate = null, ?int $nextDueKm = null): DataResponse {
        if ($laborCents < 0 || $partsCents < 0 || ($odometerKm !== null && $odometerKm < 0)) return new DataResponse(['message' => 'Vérifiez les montants et le kilométrage.'], Http::STATUS_BAD_REQUEST);
        return $this->updateResponse('garage_services', $id, $vehicleId, [
            'service_date' => $serviceDate, 'service_type' => $serviceType, 'title' => $title,
            'odometer_km' => $odometerKm, 'provider' => $provider, 'description' => $description,
            'labor_cents' => $laborCents, 'parts_cents' => $partsCents, 'total_cents' => $laborCents + $partsCents,
            'next_due_date' => $nextDueDate, 'next_due_km' => $nextDueKm,
        ]);
    }

    #[NoAdminRequired]
    public function deleteService(int $id): DataResponse {
        return $this->deleteResponse('garage_services', $id);
    }

    #[NoAdminRequired]
    public function fuel(?int $vehicleId = null): DataResponse {
        return $this->listResponse('garage_fuel', 'fill_date', $vehicleId);
    }

    #[NoAdminRequired]
    public function createFuel(int $vehicleId, string $fillDate, int $odometerKm, int $litersMilli, int $unitPriceMilli, int $totalCents, bool $fullTank = false, ?string $station = null, ?string $notes = null): DataResponse {
        if ($litersMilli <= 0 || $unitPriceMilli <= 0 || $totalCents <= 0 || $odometerKm < 0) {
            return new DataResponse(['message' => 'Vérifiez le volume, le prix et le kilométrage.'], Http::STATUS_BAD_REQUEST);
        }
        return $this->createResponse('garage_fuel', $vehicleId, [
            'fill_date' => $fillDate, 'odometer_km' => $odometerKm, 'liters_milli' => $litersMilli,
            'unit_price_milli' => $unitPriceMilli, 'total_cents' => $totalCents,
            'full_tank' => $fullTank ? 1 : 0, 'station' => $station, 'notes' => $notes,
            'budget_transaction_id' => null,
        ]);
    }

    #[NoAdminRequired]
    public function updateFuel(int $id, int $vehicleId, string $fillDate, int $odometerKm, int $litersMilli, int $unitPriceMilli, int $totalCents, bool $fullTank = false, ?string $station = null, ?string $notes = null): DataResponse {
        if ($litersMilli <= 0 || $unitPriceMilli <= 0 || $totalCents <= 0 || $odometerKm < 0) return new DataResponse(['message' => 'Vérifiez le volume, le prix et le kilométrage.'], Http::STATUS_BAD_REQUEST);
        return $this->updateResponse('garage_fuel', $id, $vehicleId, [
            'fill_date' => $fillDate, 'odometer_km' => $odometerKm, 'liters_milli' => $litersMilli,
            'unit_price_milli' => $unitPriceMilli, 'total_cents' => $totalCents,
            'full_tank' => $fullTank ? 1 : 0, 'station' => $station, 'notes' => $notes,
        ]);
    }

    #[NoAdminRequired]
    public function linkFuelBudget(int $id, int $budgetTransactionId): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        $query = $this->db->getQueryBuilder();
        $query->update('garage_fuel')
            ->set('budget_transaction_id', $query->createNamedParameter($budgetTransactionId))
            ->set('updated_at', $query->createNamedParameter(time()))
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))
            ->andWhere($query->expr()->eq('uid', $query->createNamedParameter($uid)));
        return $query->executeStatement() > 0
            ? new DataResponse(['linked' => true])
            : new DataResponse(['message' => 'Plein introuvable.'], Http::STATUS_NOT_FOUND);
    }

    #[NoAdminRequired]
    public function deleteFuel(int $id): DataResponse {
        return $this->deleteResponse('garage_fuel', $id);
    }

    #[NoAdminRequired]
    public function expenses(?int $vehicleId = null): DataResponse {
        return $this->listResponse('garage_expenses', 'expense_date', $vehicleId);
    }

    #[NoAdminRequired]
    public function createExpense(int $vehicleId, string $expenseDate, string $category, string $description, int $amountCents, ?string $notes = null): DataResponse {
        if ($amountCents <= 0) return new DataResponse(['message' => 'Le montant doit être supérieur à zéro.'], Http::STATUS_BAD_REQUEST);
        return $this->createResponse('garage_expenses', $vehicleId, [
            'expense_date' => $expenseDate, 'category' => $category, 'description' => $description,
            'amount_cents' => $amountCents, 'budget_transaction_id' => null, 'file_id' => null, 'notes' => $notes,
        ]);
    }

    #[NoAdminRequired]
    public function updateExpense(int $id, int $vehicleId, string $expenseDate, string $category, string $description, int $amountCents, ?string $notes = null): DataResponse {
        if ($amountCents <= 0) return new DataResponse(['message' => 'Le montant doit être supérieur à zéro.'], Http::STATUS_BAD_REQUEST);
        return $this->updateResponse('garage_expenses', $id, $vehicleId, [
            'expense_date' => $expenseDate, 'category' => $category, 'description' => $description,
            'amount_cents' => $amountCents, 'notes' => $notes,
        ]);
    }

    #[NoAdminRequired]
    public function deleteExpense(int $id): DataResponse {
        return $this->deleteResponse('garage_expenses', $id);
    }

    #[NoAdminRequired]
    public function reminders(?int $vehicleId = null): DataResponse {
        return $this->listResponse('garage_reminders', 'due_date', $vehicleId);
    }

    #[NoAdminRequired]
    public function createReminder(int $vehicleId, string $title, string $reminderType, ?string $dueDate = null, ?int $dueOdometerKm = null, ?string $notes = null): DataResponse {
        if ($dueOdometerKm !== null && $dueOdometerKm < 0) return new DataResponse(['message' => 'Le kilométrage d’échéance ne peut pas être négatif.'], Http::STATUS_BAD_REQUEST);
        if ($dueDate === null && $dueOdometerKm === null) {
            return new DataResponse(['message' => 'Indiquez une échéance par date ou par kilométrage.'], Http::STATUS_BAD_REQUEST);
        }
        return $this->createResponse('garage_reminders', $vehicleId, [
            'title' => $title, 'reminder_type' => $reminderType, 'due_date' => $dueDate,
            'due_odometer_km' => $dueOdometerKm, 'status' => 'open', 'notes' => $notes,
        ]);
    }

    #[NoAdminRequired]
    public function updateReminder(int $id, int $vehicleId, string $title, string $reminderType, ?string $dueDate = null, ?int $dueOdometerKm = null, ?string $notes = null, string $status = 'open'): DataResponse {
        if ($dueDate === null && $dueOdometerKm === null) return new DataResponse(['message' => 'Indiquez une échéance par date ou par kilométrage.'], Http::STATUS_BAD_REQUEST);
        if ($dueOdometerKm !== null && $dueOdometerKm < 0) return new DataResponse(['message' => 'Le kilométrage d’échéance ne peut pas être négatif.'], Http::STATUS_BAD_REQUEST);
        if (!in_array($status, ['open', 'done'], true)) return new DataResponse(['message' => 'Statut de rappel invalide.'], Http::STATUS_BAD_REQUEST);
        return $this->updateResponse('garage_reminders', $id, $vehicleId, [
            'title' => $title, 'reminder_type' => $reminderType, 'due_date' => $dueDate,
            'due_odometer_km' => $dueOdometerKm, 'notes' => $notes, 'status' => $status,
        ]);
    }

    #[NoAdminRequired]
    public function deleteReminder(int $id): DataResponse {
        return $this->deleteResponse('garage_reminders', $id);
    }

    private function listResponse(string $table, string $dateColumn, ?int $vehicleId): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        $query = $this->db->getQueryBuilder();
        $query->select('*')->from($table)
            ->where($query->expr()->eq('uid', $query->createNamedParameter($uid)))
            ->orderBy($dateColumn, 'DESC')->addOrderBy('id', 'DESC');
        if ($vehicleId !== null) {
            $query->andWhere($query->expr()->eq('vehicle_id', $query->createNamedParameter($vehicleId)));
        }
        $result = $query->executeQuery();
        try {
            return new DataResponse($result->fetchAllAssociative());
        } finally {
            $result->closeCursor();
        }
    }

    private function createResponse(string $table, int $vehicleId, array $fields): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        if (!$this->ownsVehicle($uid, $vehicleId)) {
            return new DataResponse(['message' => 'Véhicule introuvable.'], Http::STATUS_NOT_FOUND);
        }
        foreach ($fields as $key => $value) {
            if (is_string($value) && trim($value) === '') $fields[$key] = null;
        }
        $validationError = $this->validateFields($table, $fields);
        if ($validationError !== null) return new DataResponse(['message' => $validationError], Http::STATUS_BAD_REQUEST);
        if (isset($fields['title']) && $fields['title'] === null) {
            return new DataResponse(['message' => 'Le titre est obligatoire.'], Http::STATUS_BAD_REQUEST);
        }
        if (isset($fields['description']) && strlen((string)$fields['description']) > 5000) {
            return new DataResponse(['message' => 'La description est trop longue.'], Http::STATUS_BAD_REQUEST);
        }
        $fields['uid'] = $uid;
        $fields['vehicle_id'] = $vehicleId;
        $fields['created_at'] = time();
        $fields['updated_at'] = time();
        $query = $this->db->getQueryBuilder();
        $query->insert($table);
        foreach ($fields as $key => $value) {
            $query->setValue($key, $query->createNamedParameter($value));
        }
        $query->executeStatement();
        $id = $query->getLastInsertId();
        $read = $this->db->getQueryBuilder();
        $read->select('*')->from($table)
            ->where($read->expr()->eq('id', $read->createNamedParameter($id)))
            ->andWhere($read->expr()->eq('uid', $read->createNamedParameter($uid)));
        $result = $read->executeQuery();
        try {
            $row = $result->fetchAssociative();
            return new DataResponse($row === false ? ['id' => $id] : $row, Http::STATUS_CREATED);
        } finally {
            $result->closeCursor();
        }
    }

    private function validateFields(string $table, array $fields): ?string {
        $limits = [
            'garage_services' => ['service_type' => 64, 'title' => 160, 'provider' => 160, 'description' => 5000],
            'garage_fuel' => ['station' => 160, 'notes' => 5000],
            'garage_expenses' => ['category' => 64, 'description' => 180, 'notes' => 5000],
            'garage_reminders' => ['title' => 160, 'reminder_type' => 64, 'notes' => 5000],
        ];
        foreach ($limits[$table] ?? [] as $field => $limit) {
            if (isset($fields[$field]) && mb_strlen((string)$fields[$field]) > $limit) {
                return 'Le champ ' . $field . ' dépasse la longueur maximale autorisée (' . $limit . ').';
            }
        }
        return null;
    }

    private function updateResponse(string $table, int $id, int $vehicleId, array $fields): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        if (!$this->ownsVehicle($uid, $vehicleId)) return new DataResponse(['message' => 'Véhicule introuvable.'], Http::STATUS_NOT_FOUND);

        $allowed = [
            'garage_services' => ['service_date','service_type','title','odometer_km','provider','description','labor_cents','parts_cents','total_cents','next_due_date','next_due_km'],
            'garage_fuel' => ['fill_date','odometer_km','liters_milli','unit_price_milli','total_cents','full_tank','station','notes'],
            'garage_expenses' => ['expense_date','category','description','amount_cents','notes'],
            'garage_reminders' => ['title','reminder_type','due_date','due_odometer_km','notes','status'],
        ];
        if (!isset($allowed[$table])) return new DataResponse(['message' => 'Type d’opération invalide.'], Http::STATUS_BAD_REQUEST);
        foreach ($fields as $key => $value) {
            if (!in_array($key, $allowed[$table], true)) unset($fields[$key]);
            elseif (is_string($value) && trim($value) === '') $fields[$key] = null;
        }
        $validationError = $this->validateFields($table, $fields);
        if ($validationError !== null) return new DataResponse(['message' => $validationError], Http::STATUS_BAD_REQUEST);
        $requiredByTable = [
            'garage_services' => ['title', 'service_type'],
            'garage_fuel' => [],
            'garage_expenses' => ['description', 'category'],
            'garage_reminders' => ['title', 'reminder_type'],
        ];
        foreach ($requiredByTable[$table] as $required) {
            if (!isset($fields[$required]) || trim((string)$fields[$required]) === '') {
                return new DataResponse(['message' => 'Un champ obligatoire est manquant.'], Http::STATUS_BAD_REQUEST);
            }
        }
        if (isset($fields['description']) && strlen((string)$fields['description']) > 5000) return new DataResponse(['message' => 'La description est trop longue.'], Http::STATUS_BAD_REQUEST);
        $exists = $this->db->getQueryBuilder();
        $exists->select('id')->from($table)
            ->where($exists->expr()->eq('id', $exists->createNamedParameter($id)))
            ->andWhere($exists->expr()->eq('uid', $exists->createNamedParameter($uid)));
        $existsResult = $exists->executeQuery();
        try { $found = $existsResult->fetchOne() !== false; }
        finally { $existsResult->closeCursor(); }
        if (!$found) return new DataResponse(['message' => 'Opération introuvable.'], Http::STATUS_NOT_FOUND);

        $query = $this->db->getQueryBuilder();
        $query->update($table);
        foreach ($fields as $key => $value) $query->set($key, $query->createNamedParameter($value));
        $query->set('vehicle_id', $query->createNamedParameter($vehicleId))
            ->set('updated_at', $query->createNamedParameter(time()))
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))
            ->andWhere($query->expr()->eq('uid', $query->createNamedParameter($uid)));
        $query->executeStatement();

        $read = $this->db->getQueryBuilder();
        $read->select('*')->from($table)
            ->where($read->expr()->eq('id', $read->createNamedParameter($id)))
            ->andWhere($read->expr()->eq('uid', $read->createNamedParameter($uid)));
        $result = $read->executeQuery();
        try { return new DataResponse($result->fetchAssociative() ?: ['id' => $id]); }
        finally { $result->closeCursor(); }
    }

    private function deleteResponse(string $table, int $id): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        $query = $this->db->getQueryBuilder();
        $query->delete($table)
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))
            ->andWhere($query->expr()->eq('uid', $query->createNamedParameter($uid)));
        $deleted = $query->executeStatement();
        return $deleted > 0
            ? new DataResponse(['deleted' => true])
            : new DataResponse(['message' => 'Élément introuvable.'], Http::STATUS_NOT_FOUND);
    }

    private function ownsVehicle(string $uid, int $vehicleId): bool {
        $query = $this->db->getQueryBuilder();
        $query->select('id')->from('garage_vehicles')
            ->where($query->expr()->eq('id', $query->createNamedParameter($vehicleId)))
            ->andWhere($query->expr()->eq('uid', $query->createNamedParameter($uid)))
            ->andWhere($query->expr()->isNull('deleted_at'));
        $result = $query->executeQuery();
        try {
            return $result->fetchOne() !== false;
        } finally {
            $result->closeCursor();
        }
    }

    private function selectRows(string $table, string $uid, string $order, int $limit = 100): array {
        $query = $this->db->getQueryBuilder();
        $query->select('*')->from($table)
            ->where($query->expr()->eq('uid', $query->createNamedParameter($uid)))
            ->orderBy($order, 'DESC')->addOrderBy('id', 'DESC')
            ->setMaxResults($limit);
        if ($table === 'garage_vehicles') {
            $query->andWhere($query->expr()->isNull('deleted_at'));
        }
        $result = $query->executeQuery();
        try {
            return $result->fetchAllAssociative();
        } finally {
            $result->closeCursor();
        }
    }

    private function sumForYear(string $uid, int $year, string $table = 'garage_expenses', string $dateColumn = 'expense_date'): int {
        $query = $this->db->getQueryBuilder();
        $amountColumn = in_array($table, ['garage_fuel', 'garage_services'], true) ? 'total_cents' : 'amount_cents';
        $query->selectAlias($query->func()->sum($amountColumn), 'total')
            ->from($table)
            ->where($query->expr()->eq('uid', $query->createNamedParameter($uid)))
            ->andWhere($query->expr()->gte($dateColumn, $query->createNamedParameter($year . '-01-01')))
            ->andWhere($query->expr()->lte($dateColumn, $query->createNamedParameter($year . '-12-31')));
        $result = $query->executeQuery();
        try {
            return (int)($result->fetchOne() ?: 0);
        } finally {
            $result->closeCursor();
        }
    }

    private function unauthorized(): DataResponse {
        return new DataResponse(['message' => 'Authentification requise.'], Http::STATUS_UNAUTHORIZED);
    }

    private function uid(): ?string {
        return $this->userSession->getUser()?->getUID();
    }
}
