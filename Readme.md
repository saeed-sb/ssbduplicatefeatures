# Product Feature Copier

PrestaShop module for copying product features from one source product to multiple destination products.

## Version 1.1.1

- Renamed display name to **Product Feature Copier**.
- Added product search for the source product.
- Added multi-product search and selection for destination products.
- Kept manual destination ID entry for bulk copy operations.
- Uses a two-step workflow: preview warnings first, then apply after confirmation.
- Cleaned customer-facing module descriptions and help text.
- Supports copy modes:
  - Replace all destination features
  - Add missing features only
  - Replace matching feature types
- Includes input validation, transaction handling per destination product, and safer feature value duplication.
