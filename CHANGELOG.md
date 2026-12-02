# Changelog

## 0.3.0 - 2026-12-02

### Added
- Nextcloud app metadata and navigation entry.
- OCS API v1 for listing, creating, reading, updating and archiving vehicles.
- Per-user vehicle isolation and soft deletion.
- Initial garage_vehicles schema migration.
- Vue 3 interface with a Vite build that emits the Nextcloud JavaScript asset.

### Changed
- Corrected Composer PSR-4 autoload mapping.
- Switched JSON API endpoints to OCS, as recommended by Nextcloud for app APIs.
- Added server-side validation and consistent API error responses.

### Notes
- This is a development baseline, not a production-certified release.
- The migration and HTTP flows still require validation on a disposable Nextcloud 35 instance.
