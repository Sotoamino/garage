<?php

declare(strict_types=1);

namespace OCA\Garage\Service;

use OCP\Http\Client\IClientService;
use RuntimeException;

final class VehiclePhotoService {
    private const API = 'https://commons.wikimedia.org/w/api.php';

    public function __construct(private IClientService $clients) {
    }

    /** @return list<array<string, string>> */
    public function search(array $vehicle): array {
        $brand = trim((string)($vehicle['brand'] ?? ''));
        $model = trim((string)($vehicle['model'] ?? ''));
        $year = !empty($vehicle['year']) ? (string)$vehicle['year'] : '';
        if ($brand === '' || $model === '') {
            throw new RuntimeException('Renseignez la marque et le modèle du véhicule pour obtenir des résultats pertinents.');
        }

        // Search the exact make/model first. The generic word "car" previously
        // polluted results with unrelated racing and classic-car photographs.
        $phrase = trim($brand . ' ' . $model);
        $pages = $this->searchPages('filetype:bitmap "' . $phrase . '"');
        if (count($pages) < 8) {
            $queries = ['filetype:bitmap ' . $phrase];
            if ($year !== '') {
                $queries[] = 'filetype:bitmap "' . $phrase . '" ' . $year;
            }
            foreach ($queries as $query) {
                foreach ($this->searchPages($query) as $page) {
                    $title = (string)($page['title'] ?? '');
                    if ($title !== '') $pages[$title] = $page;
                }
                if (count($pages) >= 20) break;
            }
        }

        $results = [];
        foreach ($pages as $page) {
            $info = $page['imageinfo'][0] ?? null;
            if (!is_array($info) || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) continue;
            $meta = $info['extmetadata'] ?? [];
            $thumbnail = (string)($info['thumburl'] ?? $info['url'] ?? '');
            $pageUrl = (string)($info['descriptionurl'] ?? '');
            if ($thumbnail === '' || $pageUrl === '') continue;
            $description = $this->meta($meta, 'ImageDescription');
            $title = (string)($page['title'] ?? '');
            $haystack = mb_strtolower($title . ' ' . $description);
            $score = 0;
            foreach ([$brand, $model] as $term) {
                $term = mb_strtolower(trim($term));
                if ($term !== '' && mb_strpos($haystack, $term) !== false) $score += 10;
            }
            if ($year !== '' && mb_strpos($haystack, $year) !== false) $score += 2;
            $license = $this->meta($meta, 'LicenseShortName') ?: 'Licence non précisée';
            $results[] = [
                'title' => $title,
                'thumbnailUrl' => $thumbnail,
                'pageUrl' => $pageUrl,
                'author' => $this->meta($meta, 'Artist'),
                'license' => $license,
                'licenseUrl' => $this->meta($meta, 'LicenseUrl'),
                'description' => $description,
                'mime' => (string)$info['mime'],
                '_score' => $score,
            ];
        }
        usort($results, static fn(array $a, array $b): int => $b['_score'] <=> $a['_score']);
        return array_map(static function (array $result): array {
            unset($result['_score']);
            return $result;
        }, array_slice($results, 0, 12));
    }

    /** @return array<string, array<string, mixed>> */
    private function searchPages(string $query): array {
        $data = $this->request([
            'action' => 'query',
            'generator' => 'search',
            'gsrsearch' => $query,
            'gsrnamespace' => 6,
            'gsrlimit' => 20,
            'prop' => 'imageinfo',
            'iiprop' => 'url|extmetadata|mime',
            'iiurlwidth' => 1000,
            'format' => 'json',
            'formatversion' => 2,
        ]);
        $pages = [];
        foreach (($data['query']['pages'] ?? []) as $page) {
            $title = (string)($page['title'] ?? '');
            if ($title !== '') $pages[$title] = $page;
        }
        return $pages;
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
            throw new RuntimeException('Échec de la requête Wikimedia Commons : ' . $exception->getMessage(), 0, $exception);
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
