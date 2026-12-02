<?php

declare(strict_types=1);

namespace OCA\Garage\Service;

use OCP\Http\Client\IClientService;
use OCP\ILogger;
use RuntimeException;

final class VehiclePhotoService {
    private const API = 'https://commons.wikimedia.org/w/api.php';

    public function __construct(
        private IClientService $clients,
        private ILogger $logger,
    ) {
    }

    /** @return list<array<string, string>> */
    public function search(array $vehicle): array {
        $parts = array_filter([
            trim((string)($vehicle['brand'] ?? '')),
            trim((string)($vehicle['model'] ?? '')),
            !empty($vehicle['year']) ? (string)$vehicle['year'] : '',
            'car',
        ]);
        if (count($parts) < 2) {
            throw new RuntimeException('Renseignez au moins la marque et le modèle pour rechercher une photo.');
        }

        $data = $this->request([
            'action' => 'query',
            'generator' => 'search',
            'gsrsearch' => 'filetype:bitmap ' . implode(' ', $parts),
            'gsrnamespace' => 6,
            'gsrlimit' => 12,
            'prop' => 'imageinfo',
            'iiprop' => 'url|extmetadata|mime',
            'iiurlwidth' => 900,
            'format' => 'json',
            'formatversion' => 2,
        ]);

        $results = [];
        foreach (($data['query']['pages'] ?? []) as $page) {
            $info = $page['imageinfo'][0] ?? null;
            if (!is_array($info) || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
                continue;
            }
            $meta = $info['extmetadata'] ?? [];
            $thumbnail = (string)($info['thumburl'] ?? $info['url'] ?? '');
            $pageUrl = (string)($info['descriptionurl'] ?? '');
            if ($thumbnail === '' || $pageUrl === '') {
                continue;
            }
            $license = $this->meta($meta, 'LicenseShortName');
            if ($license === '') {
                $license = 'Licence non précisée';
            }
            $results[] = [
                'title' => (string)($page['title'] ?? ''),
                'thumbnailUrl' => $thumbnail,
                'pageUrl' => $pageUrl,
                'author' => $this->meta($meta, 'Artist'),
                'license' => $license,
                'licenseUrl' => $this->meta($meta, 'LicenseUrl'),
                'description' => $this->meta($meta, 'ImageDescription'),
                'mime' => (string)$info['mime'],
            ];
        }
        return $results;
    }

    /** @return array<string, string> */
    public function getByTitle(string $title): array {
        $title = trim($title);
        if (!str_starts_with($title, 'File:') || mb_strlen($title) > 255) {
            throw new RuntimeException('Fichier Wikimedia Commons invalide.');
        }
        $data = $this->request([
            'action' => 'query',
            'titles' => $title,
            'prop' => 'imageinfo',
            'iiprop' => 'url|extmetadata|mime',
            'iiurlwidth' => 1200,
            'format' => 'json',
            'formatversion' => 2,
        ]);
        $page = $data['query']['pages'][0] ?? null;
        $info = is_array($page) ? ($page['imageinfo'][0] ?? null) : null;
        if (!is_array($info) || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('Cette image n’est plus disponible ou son format n’est pas pris en charge.');
        }
        $meta = $info['extmetadata'] ?? [];
        $url = (string)($info['thumburl'] ?? $info['url'] ?? '');
        $pageUrl = (string)($info['descriptionurl'] ?? '');
        if ($url === '' || $pageUrl === '') {
            throw new RuntimeException('Les informations de cette image sont incomplètes.');
        }
        return [
            'photo_url' => $url,
            'photo_page_url' => $pageUrl,
            'photo_title' => (string)($page['title'] ?? $title),
            'photo_author' => $this->meta($meta, 'Artist'),
            'photo_license' => $this->meta($meta, 'LicenseShortName'),
            'photo_license_url' => $this->meta($meta, 'LicenseUrl'),
        ];
    }

    private function request(array $parameters): array {
        $url = self::API . '?' . http_build_query($parameters);
        try {
            $response = $this->clients->newClient()->get($url, [
                'timeout' => 15,
                'headers' => [
                    'Accept' => 'application/json',
                    'User-Agent' => 'Nextcloud-Garage/0.7 (vehicle photo lookup)',
                ],
            ]);
        } catch (\Throwable $exception) {
            $this->logger->error('Garage: Wikimedia Commons request failed: ' . $exception->getMessage(), [
                'exception' => $exception,
                'url' => $url,
            ]);
            throw new RuntimeException('Impossible de joindre Wikimedia Commons. Vérifiez les journaux Nextcloud pour le détail de l’erreur.', 0, $exception);
        }
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException('Wikimedia Commons a répondu avec le code HTTP ' . $response->getStatusCode() . '.');
        }
        $data = json_decode($response->getBody(), true);
        if (!is_array($data) || isset($data['error'])) {
            throw new RuntimeException('La réponse de Wikimedia Commons est invalide.');
        }
        return $data;
    }

    private function meta(array $metadata, string $key): string {
        $value = $metadata[$key]['value'] ?? '';
        if (!is_string($value)) {
            return '';
        }
        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
