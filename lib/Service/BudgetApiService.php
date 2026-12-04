<?php

declare(strict_types=1);

namespace OCA\Garage\Service;

use OCP\Http\Client\IClientService;
use OCP\IConfig;
use OCP\Log\ILogFactory;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class BudgetApiService {
    private LoggerInterface $logger;

    public function __construct(
        private IClientService $clients,
        private IConfig $config,
        private ICrypto $crypto,
        ILogFactory $logFactory,
        LoggerInterface $logger,
    ) {
        $this->logger = $logger;
        try {
            $dataDirectory = rtrim((string)$this->config->getSystemValue('datadirectory', ''), '/');
            if ($dataDirectory !== '') {
                $this->logger = $logFactory->getCustomPsrLogger($dataDirectory . '/garage-budget.log', 'file', 'Garage Budget');
            }
        } catch (Throwable $exception) {
            $logger->warning('Garage Budget: unable to initialize dedicated log file', ['exception' => $exception]);
        }
    }

    public function connect(string $uid, string $loginName, string $appPassword): array {
        $appPassword = trim($appPassword);
        $loginName = trim($loginName) !== '' ? trim($loginName) : $uid;
        if ($appPassword === '') throw new RuntimeException('Le mot de passe d’application est obligatoire.');
        $data = $this->request($uid, $loginName, $appPassword, 'GET', '/');
        if (!isset($data['user_id']) || $data['user_id'] !== $uid) {
            throw new RuntimeException('Budget a répondu, mais le compte Nextcloud ne correspond pas.');
        }
        $this->config->setUserValue($uid, 'garage', 'budget_app_password', $this->crypto->encrypt($appPassword));
        $this->config->setUserValue($uid, 'garage', 'budget_login_name', $loginName);
        $this->logger->info('Budget credentials validated and encrypted', ['uid' => $uid, 'login_name' => $loginName, 'operation' => 'connect']);
        return [
            'connected' => true, 'loginName' => $loginName,
            'apiVersion' => $data['api_version'] ?? null, 'appVersion' => $data['app_version'] ?? null,
            'baseCurrency' => $data['base_currency'] ?? 'EUR', 'features' => $data['features'] ?? [],
        ];
    }

    public function disconnect(string $uid): void {
        $this->config->deleteUserValue($uid, 'garage', 'budget_app_password');
        $this->config->deleteUserValue($uid, 'garage', 'budget_login_name');
        $this->logger->info('Budget integration disconnected', ['uid' => $uid]);
    }

    public function status(string $uid): array {
        $encrypted = $this->config->getUserValue($uid, 'garage', 'budget_app_password', '');
        $loginName = $this->config->getUserValue($uid, 'garage', 'budget_login_name', $uid);
        return ['connected' => $encrypted !== '', 'uid' => $uid, 'loginName' => $loginName !== '' ? $loginName : $uid];
    }

    public function get(string $uid, string $path, array $query = []): array {
        $suffix = $query ? '?' . http_build_query($query) : '';
        return $this->request($uid, $this->loginName($uid), $this->password($uid), 'GET', $path . $suffix);
    }

    public function post(string $uid, string $path, array $body): array {
        return $this->request($uid, $this->loginName($uid), $this->password($uid), 'POST', $path, $body);
    }

    private function loginName(string $uid): string {
        $loginName = trim($this->config->getUserValue($uid, 'garage', 'budget_login_name', $uid));
        return $loginName !== '' ? $loginName : $uid;
    }

    private function password(string $uid): string {
        $encrypted = $this->config->getUserValue($uid, 'garage', 'budget_app_password', '');
        if ($encrypted === '') throw new RuntimeException('Budget n’est pas connecté.');
        try {
            return $this->crypto->decrypt($encrypted);
        } catch (Throwable $exception) {
            $diagnosticId = bin2hex(random_bytes(6));
            $this->logger->error('Budget app password decryption failed', ['diagnostic_id' => $diagnosticId, 'uid' => $uid, 'exception' => $exception]);
            throw new RuntimeException('Le secret Budget ne peut pas être déchiffré. Reconnectez Budget. Référence : ' . $diagnosticId);
        }
    }

    private function request(string $uid, string $loginName, string $password, string $method, string $path, array $body = []): array {
        $diagnosticId = bin2hex(random_bytes(6));
        $startedAt = microtime(true);
        $url = 'http://127.0.0.1/ocs/v2.php/apps/budget/api/v1/' . ltrim($path, '/');
        $safePath = parse_url($url, PHP_URL_PATH) ?: '/';
        $this->logger->debug('Budget HTTP request started', [
            'diagnostic_id' => $diagnosticId, 'uid' => $uid, 'login_name' => $loginName,
            'method' => $method, 'path' => $safePath, 'body_fields' => array_keys($body), 'host' => '127.0.0.1',
        ]);
        $headers = [
            'Accept' => 'application/json', 'OCS-APIRequest' => 'true',
            'Authorization' => 'Basic ' . base64_encode($loginName . ':' . $password),
        ];
        $options = [
            'headers' => $headers, 'timeout' => 20, 'connect_timeout' => 5,
            'allow_redirects' => ['max' => 0],
            'nextcloud' => ['allow_local_address' => true],
        ];
        if ($method === 'POST') {
            $headers['Content-Type'] = 'application/x-www-form-urlencoded';
            $options['headers'] = $headers;
            $options['body'] = http_build_query($body);
        }
        try {
            $response = $this->clients->newClient()->request($method, $url, $options);
        } catch (Throwable $exception) {
            $durationMs = (int)round((microtime(true) - $startedAt) * 1000);
            $this->logger->error('Budget HTTP transport failed', [
                'diagnostic_id' => $diagnosticId, 'uid' => $uid, 'login_name' => $loginName,
                'method' => $method, 'path' => $safePath, 'duration_ms' => $durationMs, 'exception' => $exception,
            ]);
            throw new RuntimeException($this->transportErrorMessage($exception) . ' Référence : ' . $diagnosticId);
        }

        $status = $response->getStatusCode();
        $raw = $response->getBody();
        $durationMs = (int)round((microtime(true) - $startedAt) * 1000);
        $json = json_decode($raw, true);
        $meta = is_array($json) ? ($json['ocs']['meta'] ?? []) : [];
        $context = [
            'diagnostic_id' => $diagnosticId, 'uid' => $uid, 'login_name' => $loginName,
            'method' => $method, 'path' => $safePath, 'http_status' => $status,
            'duration_ms' => $durationMs, 'response_bytes' => strlen($raw), 'json_valid' => is_array($json),
            'ocs_status' => $meta['status'] ?? null, 'ocs_statuscode' => $meta['statuscode'] ?? null,
            'ocs_message' => isset($meta['message']) ? mb_substr((string)$meta['message'], 0, 500) : null,
        ];

        if ($status < 200 || $status >= 300) {
            $this->logger->error('Budget API returned an HTTP error', $context);
            if ($status === 401 || $status === 403) {
                throw new RuntimeException('Authentification Budget refusée. Vérifiez le mot de passe d’application et surtout l’identifiant utilisé lors de sa création (UID ou adresse e-mail). Référence : ' . $diagnosticId);
            }
            if ($status >= 300 && $status < 400) {
                throw new RuntimeException('Budget a redirigé la requête interne (HTTP ' . $status . '). Vérifiez l’URL OCS locale et la configuration du proxy. Référence : ' . $diagnosticId);
            }
            throw new RuntimeException('L’API Budget a répondu avec HTTP ' . $status . '. Consultez le journal Garage Budget. Référence : ' . $diagnosticId);
        }
        if (!is_array($json)) {
            $this->logger->error('Budget API returned invalid JSON', $context);
            throw new RuntimeException('Budget a répondu, mais sa réponse JSON est invalide. Référence : ' . $diagnosticId);
        }
        if (($meta['status'] ?? '') === 'failure') {
            $this->logger->error('Budget OCS API reported a failure', $context);
            $ocsMessage = trim((string)($meta['message'] ?? ''));
            throw new RuntimeException(($ocsMessage !== '' ? 'Budget : ' . $ocsMessage : 'L’API OCS de Budget a signalé un échec.') . ' Référence : ' . $diagnosticId);
        }
        $data = $json['ocs']['data'] ?? $json['data'] ?? null;
        if (!is_array($data)) {
            $this->logger->error('Budget API response has no data object', $context + ['top_level_keys' => array_keys($json)]);
            throw new RuntimeException('La réponse de Budget ne contient pas les données attendues. Référence : ' . $diagnosticId);
        }
        $this->logger->debug('Budget HTTP request completed', $context);
        return $data;
    }

    private function transportErrorMessage(Throwable $exception): string {
        $message = strtolower($exception->getMessage());
        if (str_contains($message, 'local access rules') || str_contains($message, 'allow_local')) return 'Nextcloud bloque encore l’accès HTTP local à Budget. Vérifiez l’autorisation locale propre à cette requête.';
        if (str_contains($message, 'timed out') || str_contains($message, 'timeout')) return 'Le délai de connexion à Budget a expiré. Vérifiez que le service Budget répond depuis le conteneur Nextcloud.';
        if (str_contains($message, 'resolve') || str_contains($message, 'name or service not known')) return 'La résolution du nom de l’hôte a échoué pendant la connexion à Budget.';
        if (str_contains($message, 'connection refused')) return 'La connexion HTTP locale a été refusée. Vérifiez que Nextcloud et Budget partagent le même service web.';
        return 'Nextcloud n’a pas pu établir la requête HTTP vers Budget. Consultez le journal Garage Budget pour le détail technique.';
    }
}
