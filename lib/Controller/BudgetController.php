<?php

declare(strict_types=1);

namespace OCA\Garage\Controller;

use OCA\Garage\Service\BudgetApiService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

final class BudgetController extends OCSController {
    public function __construct(
        string $appName,
        IRequest $request,
        private BudgetApiService $budget,
        private IUserSession $userSession,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function status(): DataResponse {
        $uid = $this->uid();
        return $uid === null ? $this->unauthorized() : new DataResponse($this->budget->status($uid));
    }

    #[NoAdminRequired]
    public function connect(string $appPassword, string $loginName = ''): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        if (trim($appPassword) === '') return new DataResponse(['message' => 'Le mot de passe d’application est obligatoire.'], Http::STATUS_BAD_REQUEST);
        try {
            return new DataResponse($this->budget->connect($uid, $loginName, $appPassword));
        } catch (RuntimeException $exception) {
            return new DataResponse(['message' => $exception->getMessage()], Http::STATUS_BAD_GATEWAY);
        } catch (\Throwable $exception) {
            return new DataResponse(['message' => 'Erreur interne pendant la connexion Budget. Consultez le journal Garage Budget.'], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
    }

    #[NoAdminRequired]
    public function disconnect(): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        $this->budget->disconnect($uid);
        return new DataResponse(['connected' => false]);
    }

    #[NoAdminRequired]
    public function accounts(): DataResponse { return $this->read('accounts'); }

    #[NoAdminRequired]
    public function categories(): DataResponse { return $this->read('categories', ['type' => 'expense']); }

    #[NoAdminRequired]
    public function transactions(?string $search = null, int $limit = 50, int $offset = 0): DataResponse {
        $query = ['limit' => max(1, min(200, $limit)), 'offset' => max(0, $offset), 'type' => 'debit'];
        if ($search !== null && trim($search) !== '') $query['search'] = trim($search);
        return $this->read('transactions', $query);
    }

    #[NoAdminRequired]
    public function createTransaction(int $accountId, ?int $categoryId, string $date, string $amount, string $description, ?string $vendor = null, ?string $notes = null, ?string $idempotencyKey = null): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        if (!preg_match('/^\d+(\.\d{1,2})?$/', $amount) || (float)$amount <= 0) return new DataResponse(['message' => 'Montant Budget invalide.'], Http::STATUS_BAD_REQUEST);
        $body = [
            'account_id' => $accountId, 'date' => $date, 'amount' => $amount, 'type' => 'debit',
            'description' => $description, 'vendor' => $vendor ?? '', 'notes' => $notes ?? '',
            'idempotency_key' => $idempotencyKey ?? bin2hex(random_bytes(16)),
        ];
        if ($categoryId !== null) $body['category_id'] = $categoryId;
        try {
            return new DataResponse($this->budget->post($uid, '/transactions', $body), Http::STATUS_CREATED);
        } catch (RuntimeException $exception) {
            return new DataResponse(['message' => $exception->getMessage()], Http::STATUS_BAD_GATEWAY);
        }
    }

    private function read(string $path, array $query = []): DataResponse {
        $uid = $this->uid();
        if ($uid === null) return $this->unauthorized();
        try {
            return new DataResponse($this->budget->get($uid, '/' . $path, $query));
        } catch (RuntimeException $exception) {
            return new DataResponse(['message' => $exception->getMessage()], Http::STATUS_BAD_GATEWAY);
        }
    }

    private function unauthorized(): DataResponse {
        return new DataResponse(['message' => 'Authentification requise.'], Http::STATUS_UNAUTHORIZED);
    }

    private function uid(): ?string {
        return $this->userSession->getUser()?->getUID();
    }
}
