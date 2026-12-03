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
use OCP\Files\IRootFolder;
use OCP\IUserSession;

final class GarageDataController extends OCSController {
    public function __construct(
        string $appName,
        IRequest $request,
        private IDBConnection $db,
        private IUserSession $userSession,
        private IRootFolder $rootFolder,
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
    public function documents(?int $vehicleId = null): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        $query = $this->db->getQueryBuilder();
        $query->select('*')->from('garage_documents')
            ->where($query->expr()->eq('uid', $query->createNamedParameter($uid)))
            ->orderBy('created_at', 'DESC');
        if ($vehicleId !== null) $query->andWhere($query->expr()->eq('vehicle_id', $query->createNamedParameter($vehicleId)));
        $result = $query->executeQuery();
        try { $documents = $result->fetchAllAssociative(); }
        finally { $result->closeCursor(); }
        $userFolder = $this->rootFolder->getUserFolder($uid);
        foreach ($documents as &$document) {
            try {
                $node = $userFolder->getById((int)$document['file_id']);
                $document['file_available'] = $node instanceof \\OCP\\Files\\File;
            } catch (\\OCP\\Files\\NotFoundException) {
                $document['file_available'] = false;
            } catch (\\Throwable) {
                $document['file_available'] = false;
            }
        }
        unset($document);
        return new DataResponse($documents);
    }

    #[NoAdminRequired]
    public function uploadDocument(): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        $vehicleId = (int)$this->request->getParam('vehicleId');
        $targetType = (string)$this->request->getParam('targetType', 'vehicle');
        $targetId = $this->request->getParam('targetId');
        $label = trim((string)$this->request->getParam('label', ''));
        if (!$this->ownsVehicle($uid, $vehicleId)) return new DataResponse(['message' => 'Véhicule introuvable.'], Http::STATUS_NOT_FOUND);
        if (!in_array($targetType, ['vehicle', 'service', 'expense'], true)) return new DataResponse(['message' => 'Type de rattachement invalide.'], Http::STATUS_BAD_REQUEST);
        if ($targetType !== 'vehicle') {
            $table = $targetType === 'service' ? 'garage_services' : 'garage_expenses';
            $check = $this->db->getQueryBuilder();
            $check->select('id')->from($table)
                ->where($check->expr()->eq('id', $check->createNamedParameter((int)$targetId)))
                ->andWhere($check->expr()->eq('uid', $check->createNamedParameter($uid)))
                ->andWhere($check->expr()->eq('vehicle_id', $check->createNamedParameter($vehicleId)));
            $result = $check->executeQuery();
            try { $exists = $result->fetchOne() !== false; }
            finally { $result->closeCursor(); }
            if (!$exists) return new DataResponse(['message' => 'Opération introuvable pour ce véhicule.'], Http::STATUS_NOT_FOUND);
        }
        if ($targetType !== 'vehicle' && (!$targetId || (int)$targetId <= 0)) return new DataResponse(['message' => 'Sélectionnez une opération à laquelle rattacher le document.'], Http::STATUS_BAD_REQUEST);
        $upload = $this->request->getUploadedFile('file');
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($upload['tmp_name']) || !is_uploaded_file($upload['tmp_name'])) {
            return new DataResponse(['message' => 'Fichier manquant ou transfert interrompu.'], Http::STATUS_BAD_REQUEST);
        }
        $size = (int)($upload['size'] ?? 0);
        if ($size <= 0 || $size > 15 * 1024 * 1024) return new DataResponse(['message' => 'Le fichier doit peser entre 1 octet et 15 Mo.'], Http::STATUS_BAD_REQUEST);
        $originalName = basename((string)($upload['name'] ?? 'document'));
        $originalName = preg_replace('/[^\pL\pN ._()\-]/u', '_', $originalName) ?: 'document';
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']) ?: 'application/octet-stream';
        $allowed = ['application/pdf','image/jpeg','image/png','image/webp','image/heic','text/plain','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/msword','application/vnd.ms-excel'];
        if (!in_array($mime, $allowed, true)) return new DataResponse(['message' => 'Format non autorisé. Utilisez PDF, image, texte ou document bureautique courant.'], Http::STATUS_BAD_REQUEST);
        $file = null;
        try {
            $userFolder = $this->rootFolder->getUserFolder($uid);
            $garageFolder = $userFolder->nodeExists('Garage') ? $userFolder->get('Garage') : $userFolder->newFolder('Garage');
            $vehicleFolderName = 'vehicule-' . $vehicleId;
            $vehicleFolder = $garageFolder->nodeExists($vehicleFolderName) ? $garageFolder->get($vehicleFolderName) : $garageFolder->newFolder($vehicleFolderName);
            $extension = pathinfo($originalName, PATHINFO_EXTENSION);
            $storedName = bin2hex(random_bytes(8)) . ($extension !== '' ? '.' . strtolower($extension) : '');
            $file = $vehicleFolder->newFile($storedName);
            $content = file_get_contents($upload['tmp_name']);
            if ($content === false) throw new \RuntimeException('Lecture du fichier temporaire impossible.');
            $file->putContent($content);
            $path = 'Garage/' . $vehicleFolderName . '/' . $storedName;
            $now = time();
            $insert = $this->db->getQueryBuilder();
            $insert->insert('garage_documents')
                ->setValue('uid', $insert->createNamedParameter($uid))
                ->setValue('vehicle_id', $insert->createNamedParameter($vehicleId))
                ->setValue('target_type', $insert->createNamedParameter($targetType))
                ->setValue('target_id', $insert->createNamedParameter($targetType === 'vehicle' ? null : (int)$targetId))
                ->setValue('label', $insert->createNamedParameter($label !== '' ? mb_substr($label, 0, 160) : null))
                ->setValue('file_id', $insert->createNamedParameter($file->getId()))
                ->setValue('file_path', $insert->createNamedParameter($path))
                ->setValue('file_name', $insert->createNamedParameter(mb_substr($originalName, 0, 255)))
                ->setValue('mime_type', $insert->createNamedParameter($mime))
                ->setValue('file_size', $insert->createNamedParameter($size))
                ->setValue('created_at', $insert->createNamedParameter($now))
                ->executeStatement();
            $id = $insert->getLastInsertId();
            return new DataResponse(['id' => $id, 'vehicle_id' => $vehicleId, 'target_type' => $targetType, 'target_id' => $targetType === 'vehicle' ? null : (int)$targetId, 'label' => $label, 'file_id' => $file->getId(), 'file_path' => $path, 'file_name' => $originalName, 'mime_type' => $mime, 'file_size' => $size, 'created_at' => $now], Http::STATUS_CREATED);
        } catch (\Throwable $e) {
            if ($file !== null) { try { $file->delete(); } catch (\Throwable) {} }
            return new DataResponse(['message' => 'Impossible d’enregistrer le document dans Nextcloud Files. Vérifiez les permissions et l’espace disponible.'], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    #[NoAdminRequired]
    public function deleteDocument(int $id): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        $query = $this->db->getQueryBuilder();
        $query->delete('garage_documents')
            ->where($query->expr()->eq('id', $query->createNamedParameter($id)))
            ->andWhere($query->expr()->eq('uid', $query->createNamedParameter($uid)));
        return $query->executeStatement() > 0
            ? new DataResponse(['deleted' => true, 'fileDeleted' => false])
            : new DataResponse(['message' => 'Document introuvable.'], Http::STATUS_NOT_FOUND);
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
        if ($laborCents < 0 || $partsCents < 0 || ($odometerKm !== null && $odometerKm < 0) || ($nextDueKm !== null && $nextDueKm < 0)) return new DataResponse(['message' => 'Vérifiez les montants et les kilométrages.'], Http::STATUS_BAD_REQUEST);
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
        $validationError = $this->validateFields($table, $fields) ?? $this->validateDateFields($fields);
        if ($validationError !== null) return new DataResponse(['message' => $validationError], Http::STATUS_BAD_REQUEST);
        $requiredByTable = [
            'garage_services' => ['title', 'service_type'],
            'garage_fuel' => [],
            'garage_expenses' => ['description', 'category'],
            'garage_reminders' => ['title', 'reminder_type'],
        ];
        foreach ($requiredByTable[$table] ?? [] as $required) {
            if (!isset($fields[$required]) || trim((string)$fields[$required]) === '') {
                return new DataResponse(['message' => 'Un champ obligatoire est manquant.'], Http::STATUS_BAD_REQUEST);
            }
        }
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
        $this->syncVehicleOdometer($uid, $vehicleId, $fields['odometer_km'] ?? null);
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

    private function validateDateFields(array $fields): ?string {
        foreach (['service_date', 'fill_date', 'expense_date', 'due_date', 'next_due_date'] as $field) {
            if (!array_key_exists($field, $fields) || $fields[$field] === null || $fields[$field] === '') continue;
            $value = (string)$fields[$field];
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
                return 'La date ' . $field . ' doit être au format AAAA-MM-JJ et correspondre à une date valide.';
            }
        }
        return null;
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
        $this->syncVehicleOdometer($uid, $vehicleId, $fields['odometer_km'] ?? null);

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

    private function syncVehicleOdometer(string $uid, int $vehicleId, mixed $odometerKm): void {
        if ($odometerKm === null || !is_numeric($odometerKm) || (int)$odometerKm < 0) return;
        $current = $this->db->getQueryBuilder();
        $current->select('current_odometer_km')->from('garage_vehicles')
            ->where($current->expr()->eq('id', $current->createNamedParameter($vehicleId)))
            ->andWhere($current->expr()->eq('uid', $current->createNamedParameter($uid)))
            ->andWhere($current->expr()->isNull('deleted_at'));
        $result = $current->executeQuery();
        try { $stored = $result->fetchOne(); }
        finally { $result->closeCursor(); }
        if ($stored !== false && $stored !== null && (int)$stored >= (int)$odometerKm) return;
        $update = $this->db->getQueryBuilder();
        $update->update('garage_vehicles')
            ->set('current_odometer_km', $update->createNamedParameter((int)$odometerKm))
            ->set('updated_at', $update->createNamedParameter(time()))
            ->where($update->expr()->eq('id', $update->createNamedParameter($vehicleId)))
            ->andWhere($update->expr()->eq('uid', $update->createNamedParameter($uid)))
            ->andWhere($update->expr()->isNull('deleted_at'))
            ->executeStatement();
    }

    private function unauthorized(): DataResponse {
        return new DataResponse(['message' => 'Authentification requise.'], Http::STATUS_UNAUTHORIZED);
    }

    private function uid(): ?string {
        return $this->userSession->getUser()?->getUID();
    }
}
