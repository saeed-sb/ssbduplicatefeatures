# Product Feature Copier for PrestaShop

`ssbduplicatefeatures` is a Back Office module for copying product features between products and assigning a feature value in bulk to products selected by category or brand. Every workflow includes validation, a review step, an explicit confirmation, and per-product controls before data is changed.

## Highlights

- Copy every feature from one source product to one or many destination products.
- Add one existing or custom feature value to products in multiple categories.
- Add one existing or custom feature value to products from multiple brands.
- Preview affected products, deletions, additions, conflicts, and warnings before applying.
- Select or deselect individual products directly in each preview table.
- Use Persian and Arabic numerals when pasting destination product IDs.
- Use the included Persian module metadata and Back Office translations.

## Requirements

| Requirement | Supported value |
| --- | --- |
| PrestaShop | 1.7.0.0 or later |
| Module version | 1.3.4 |
| Area | Back Office / Administration |
| Module name | `ssbduplicatefeatures` |

The maximum supported PrestaShop version follows the version of the shop where the module is installed.

## Workflows

### 1. Copy features between products

Choose one source product and any number of destination products. Products can be searched by name, product ID, reference, EAN, or UPC.

For large batches, destination IDs can also be pasted manually. Accepted separators are commas, Persian commas, semicolons, spaces, and line breaks. Western, Persian, and Arabic digits are normalized automatically. Manually entered IDs are merged with products already selected through search.

Three copy modes are available:

| Mode | Behavior |
| --- | --- |
| Replace all destination features | Deletes all current features from each selected destination, then copies the source features. |
| Add missing features only | Keeps existing features and copies only feature/value pairs that are not already present. |
| Replace matching feature types | Deletes only destination features whose feature type exists on the source, then copies the source values for those feature types. |

The preview reports the current feature count and the number of features to delete and copy for every destination. Before applying, individual destinations can be excluded or selected again with the **Select all products** control.

Custom feature values are supported. In add-missing mode, equal custom values for the same feature are recognized to avoid unnecessary duplicates.

### 2. Add a feature to category products

- Select one or more categories from a hierarchical multi-select category tree.
- Optionally include all subcategories.
- Choose a feature and an existing value, or enter a custom value.
- Feature values are regenerated after the feature changes, so unrelated values cannot be selected accidentally.
- Preview every matched product and its planned action.
- Apply the operation only to checked products; rows marked **Skip** remain visible but cannot be selected.

### 3. Add a feature to brand products

- Search brands by name or ID and select multiple brands.
- Choose a feature and an existing value, or enter a custom value.
- Preview the product, brand, reference, current feature state, and planned action.
- Apply the operation only to checked products; rows marked **Skip** remain visible but cannot be selected.

## Bulk-operation options

Category and brand workflows share these product filters:

| Filter | Included products |
| --- | --- |
| All products | Active and inactive products in the selected categories or brands. |
| Only active products | Disabled products are excluded. |
| Active and available for order | Only active products that can currently be ordered are included. |

They also share these conflict modes:

| Conflict mode | Behavior when the feature already exists |
| --- | --- |
| Skip existing | Keeps the current value and does not update that product. |
| Replace existing | Removes the current value for that feature, then attaches the selected value. |

## Safety and data handling

- All submitted products, categories, brands, features, and feature values are validated before use.
- The preview displays affected counts, per-product actions, and destructive-mode warnings.
- After preview, the workflow switches to a locked review screen so the underlying selection cannot change unnoticed.
- Applying changes requires an explicit confirmation checkbox and at least one selected product.
- Database changes are wrapped in transactions; a failed product operation is rolled back and reported.
- Results are displayed after redirecting back to the module page, which prevents accidental duplicate submission when the browser is refreshed.

> Back up the shop database before running a large bulk operation, especially when using either replace mode.

## Installation

1. Download `ssbduplicatefeatures_v1_3_4.zip` from the [v1.3.4 release](https://github.com/saeed-sb/ssbduplicatefeatures/releases/tag/v1.3.4).
2. In PrestaShop Back Office, open **Modules > Module Manager**.
3. Select **Upload a module** and upload the ZIP file without extracting it.
4. After installation, select **Configure** to open Product Feature Copier.

The installable archive must contain the `ssbduplicatefeatures` directory at its root.

## Usage

1. Open **Modules > Module Manager > Product Feature Copier > Configure**.
2. Choose the product-copy, category, or brand workflow.
3. Select the source scope, destination scope, feature options, and desired mode.
4. Select **Preview** and review every warning and planned action.
5. Uncheck any product that should not be changed.
6. Confirm the review and apply the operation.

## Package structure

```text
ssbduplicatefeatures/
├── .gitattributes
├── .gitignore
├── .htaccess
├── README.md
├── config.xml
├── config_fa.xml
├── index.php
├── logo.gif
├── logo.png
├── ssbduplicatefeatures.php
└── translations/
    ├── fa.php
    └── index.php
```

## Release history

### 1.3.4

- Consolidated the complete distributable package with the stabilized `main` implementation.
- Preserved custom-feature duplicate detection by comparing both feature IDs and translated custom values.
- Preserved Persian and Arabic digit normalization for product, category, and brand identifiers.
- Preserved safe custom-value storage without double escaping translated values.
- Included the complete Persian translation set, standard README, logos, access rules, and repository metadata files.

### 1.3.3

- Added per-product checkboxes to product-copy, category, and brand preview tables.
- Added select-all controls to all three workflows.
- Changed apply operations to process only products selected during review.
- Kept skipped category and brand rows visible while making them non-selectable.
- Completed the Persian translations required by the current review and selection interface.
- Preserved the latest custom-feature duplicate detection and input-normalization fixes from `main`.

### 1.3.2

- Replaced category search with a hierarchical multi-select category tree.
- Rebuilt category feature-value selection from the selected feature.
- Applied the same feature-value rebuilding behavior to the brand workflow.

### 1.3.1

- Fixed synchronization of manually pasted destination IDs when previewing.
- Merged manual destination IDs with products selected through search.
- Added Persian and Arabic digit normalization.
- Added locked review screens and post-apply redirects.
- Improved handling of duplicate custom feature values.

### 1.3.0

- Added the brand-based bulk workflow.
- Added brand search, multi-brand selection, product filters, conflict modes, preview, and confirmation.
- Retained the existing product-copy and category workflows.

## Author

Developed by **Saeed Sattar Beglou**.

## License

This repository does not currently include a license file. Contact the author before redistributing or modifying the module for distribution.
