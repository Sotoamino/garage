<?php

declare(strict_types=1);

namespace OCA\Garage\Service;

use OCP\Http\Client\IClientService;
use OCP\IConfig;
use OCP\Security\ICrypto;
use RuntimeException;

final class BudgetApiService {
    public function __construct(
        private IClientService $clients,
        private IConfig $config,
        private ICrypto $crypto,
    ) {
    }

    public function connect(string $uid, string $appPassword): array {
        $appPassword = trim($appPassword);
        if ($appPassword === '') throw new RuntimeException('Le mot de passe d’application est obligatoire.');
        $data = $this->request($uid, $appPassword, 'GET', '/');
        if (!isset($data['user_id']) || $data['user_id'] !== $uid) {
            throw new RuntimeException('Budget a répondu, mais le compte Nextcloud ne correspond pas.');
        }
        $this->config->setUserValue($uid, 'garage', 'budget_app_password', $this->crypto->encrypt($appPassword));
        return [
            'connected' => true,
            'apiVersion' => $data['api_version'] ?? null,
            'appVersion' => $data['app_version'] ?? null,
            'baseCurrency' => $data['base_currency'] ?? 'EUR',
            'features' => $data['features'] ?? [],
        ];
    }

    public function disconnect(string $uid): void {
        $this->config->deleteUserValue($uid, 'garage', 'budget_app_password');
    }

    public function status(string $uid): array {
        return ['connected' => $this->config->getUserValue($uid, 'garage', 'budget_app_password', '') !== ''];
    }

    public function get(string $uid, string $path, array $query = []): array {
        $password = $this->password($uid);
        $suffix = $query ? '?' . http_build_query($query) : '';
        return $this->request($uid, $password, 'GET', $path . $suffix);
    }

    public function post(string $uid, string $path, array $body): array {
        return $this->request($uid, $this->password($uid), 'POST', $path, $body);
    }

    private function password(string $uid): string {
        $encrypted = $this->config->getUserValue($uid, 'garage', 'budget_app_password', '');
        if ($encrypted === '') throw new RuntimeException('Budget n’est pas connecté.');
        try {
            return $this->crypto->decrypt($encrypted);
        } catch (\Throwable $exception) {
            throw new RuntimeException('Le secret Budget ne peut pas être déchiffré. Reconnectez Budget.');
        }
    }

    private function request(string $uid, string $password, string $method, string $path, array $body = []): array {
        // Appels locaux au serveur Nextcloud : évite le détour par le DNS public, TLS et le reverse proxy.
        $base = 'http://127.0.0.1/ocs/v2.php/apps/budget/api/v1';
        $url = $base . '/' . ltrim($path, '/');
        $headers = [
            'Accept' => 'application/json',
            'OCS-APIRequest' => 'true',
            'Authorization' => 'Basic ' . base64_encode($uid . ':' . $password),
        ];
        $options = [
            'headers' => $headers,
            'timeout' => 15,
            'allow_redirects' => ['max' => 0],
            // Autorisation locale limitée à cet appel vers l'API Budget de cette instance.
            'nextcloud' => ['allow_local_address' => true],
        ];
        if ($method === 'POST') {
            $headers['Content-Type'] = 'application/x-www-form-urlencoded';
            $options['headers'] = $headers;
            $options['body'] = http_build_query($body);
        }
        try {
            $response = $this->clients->newClient()->request($method, $url, $options);
        } catch (\Throwable $exception) {
            throw new RuntimeException('Impossible de joindre l’API Budget depuis Nextcloud. Vérifiez la résolution DNS et le routage HTTP interne.');
        }
        $status = $response->getStatusCode();
        $raw = $response->getBody();
        $json = json_decode($raw, true);
        if ($status < 200 || $status >= 300 || !is_array($json)) {
            throw new RuntimeException($status === 401 ? 'Authentification Budget refusée. Vérifiez le mot de passe d’application.' : 'Budget a répondu avec une erreur HTTP ' . $status . '.');
        }
        $meta = $json['ocs']['meta'] ?? [];
        if (($meta['status'] ?? '') === 'failure') {
            throw new RuntimeException((string)($meta['message'] ?? 'Erreur de l’API Budget.'));
        }
        return $json['ocs']['data'] ?? $json['data'] ?? [];
    }
}
