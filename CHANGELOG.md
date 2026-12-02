# Changelog

## 0.5.0 - 2026-12-02

### Added
- Dashboard overview with live fleet indicators based on saved vehicle data.
- Fleet cards with vehicle identification, model year and creation date.
- Vehicle search and sorting by date, name or model year.
- Add/edit dialog instead of expanding forms inside vehicle cards.
- Responsive two-column dashboard with a compact mobile layout.
- Explicit scroll container for the Nextcloud app content.
- Nextcloud navigation metadata using the supported `navigations/navigation` structure.
- App icon in the expected `img/app.svg` directory.

### Fixed
- Garage now registers its launcher entry using the Nextcloud 35 metadata schema.
- The dashboard no longer relies on a tall inline edit card that can extend below the viewport.
- Scroll is explicitly enabled on the Garage app content area.

## 0.4.0 - 2026-12-02

### Added
- Vehicle search by name, registration or year.
- Inline vehicle editing through the existing OCS update endpoint.
- Manual list refresh and clearer loading, empty, success and error states.
- Responsive vehicle cards and improved mobile layout.
- Reduced-motion support and keyboard focus indicators.

### Fixed
- Frontend API handling now tolerates successful OCS write responses with an empty body.
- The vehicle list rejects malformed non-array responses instead of silently displaying an empty garage.
- Editing and archiving now provide explicit progress and completion feedback.
- App version bump refreshes Nextcloud's static asset version after the frontend update.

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
