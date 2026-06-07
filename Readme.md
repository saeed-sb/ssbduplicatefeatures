# Product Feature Copier

PrestaShop module for copying product features between products and bulk adding one feature value to products in selected categories or selected brands.

## Version 1.3.1

- Fixed manual bulk destination product ID entry so pasted IDs are synced automatically when Preview is clicked.
- Manual product IDs are now merged with selected destination products instead of replacing them.
- Added support for Persian/Arabic digits in manual destination product IDs.
- Preview pages now switch to a locked Review / Confirm state; source, destination, category, brand, feature, and mode fields cannot be changed after preview.
- After applying an operation, the module redirects back to the first page with result messages, preventing accidental duplicate submit on refresh.

## Version 1.3.0

- Added **Add feature to brand products** as a separate bulk workflow.
- Added brand/manufacturer search and multi-brand selection.
- Added brand-operation preview with affected product counts, skip counts, brand column, and warnings.
- Added product filters for brand operations:
  - All products in selected brands
  - Only active products
  - Only active and available-for-order products
- Added conflict modes for brand operations:
  - Skip products that already have the feature
  - Replace the existing value for that feature
- Kept the existing category workflow with category search, optional subcategories, preview, and confirmation.
- Kept the existing product-to-product feature copy workflow with product search, preview, and confirmation.

## Existing copy modes

- Replace all destination features
- Add missing features only
- Replace matching feature types

## Safety

All write operations use validation, preview, explicit confirmation, and transaction handling.
