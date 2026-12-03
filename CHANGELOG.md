# Changelog

## 0.8.0 - 2026-12-04

### Improved
- Refined the dark interface with clearer hierarchy, stronger contrast, responsive vehicle cards and a prominent edit action on every vehicle.
- Display the selected vehicle photo on the dashboard and preserve a graceful vehicle fallback when remote images fail.
- Allow only the official Wikimedia upload domain in the page image Content Security Policy.
- Search Commons for the exact make/model first, then broaden the search only when needed; remove the generic `car` term that polluted results with unrelated images.
- Improve photo preview layout, image fit, attribution readability and broken-image feedback.

### Notes
- External Wikimedia image delivery still depends on browser access to `upload.wikimedia.org`.
- The supplied log's `dirty table reads` entries were emitted during Nextcloud's own `occ upgrade`; the `/appinfo/app.php` deprecation entries identify `admin_notifications`, not Garage.

## 0.7.0 - 2026-12-02

### Added
- Search vehicle photos automatically by make, model and year using Wikimedia Commons.
- Preview candidate images and explicitly select the correct vehicle photo.
- Store the image URL, source page, title, author and license metadata on the vehicle profile.
- Display vehicle photos in the fleet cards with attribution and source links.

### Notes
- Images are served by Wikimedia Commons; Garage does not copy or rehost the image files.
- Photo search requires outbound HTTPS access from the Nextcloud server to Wikimedia Commons.
- PHP syntax, frontend build and runtime API behavior still require validation on the target Nextcloud instance.

## 0.6.0 - 2026-12-02

### Added
- Full-width dark Garage workspace with persistent left navigation and responsive layout.
- Vehicle profiles with brand, model, engine, fuel type, VIN, registration, purchase details, current odometer and notes.
- Maintenance records with service type, provider, odometer, labor/parts costs and next due date or mileage.
- Fuel log with liters, unit price, total, full-tank flag, station and odometer.
- Expense ledger and vehicle reminders.
- Dashboard indicators, recent service history and cost breakdown based on stored records.
- Budget for Nextcloud REST API connection using a dedicated Nextcloud app password encrypted with Nextcloud's server crypto.
- Optional creation of a Budget expense when a fuel fill-up is recorded, with the Budget transaction ID linked back to Garage.

### Notes
- Budget retains bank synchronization. Garage does not connect to banks or store banking credentials.
- Budget integration and all database migrations require runtime validation on a backed-up test instance before production use.
- Document file picker/attachments, edit flows for service/fuel/expense records, odometer log history and import/matching of existing Budget fuel transactions remain to be completed.

## 0.5.0 - 2026-12-02

### Added
- Dashboard overview, vehicle search and responsive fleet cards.
- Nextcloud navigation metadata and app icon.

## 0.4.0 - 2026-12-02

### Added
- Vehicle search, inline editing, responsive layout and improved OCS response handling.

## 0.3.0 - 2026-12-02

### Added
- Initial Nextcloud app, OCS vehicle CRUD, per-user isolation, soft deletion and first vehicle schema migration.
