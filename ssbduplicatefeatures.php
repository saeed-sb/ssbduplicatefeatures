<?php
/**
 * Product Feature Copier for PrestaShop.
 *
 * @author Saeed Sattar Beglou
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class Ssbduplicatefeatures extends Module
{
    const MODE_REPLACE_ALL = 'replace_all';
    const MODE_ADD_MISSING = 'add_missing';
    const MODE_REPLACE_SOURCE_FEATURES = 'replace_source_features';

    public function __construct()
    {
        $this->name = 'ssbduplicatefeatures';
        $this->tab = 'administration';
        $this->version = '1.1.1';
        $this->author = 'Saeed Sattar Beglou';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Product Feature Copier');
        $this->description = $this->l('Copy product features from one product to multiple destination products with preview and safety checks.');
        $this->ps_versions_compliancy = array('min' => '1.7.0.0', 'max' => _PS_VERSION_);
    }

    public function getContent()
    {
        if ((int) Tools::getValue('ajax') === 1 && Tools::getValue('action') === 'searchProducts') {
            $this->ajaxSearchProducts();
        }

        $output = $this->renderHeader();
        $values = $this->getSubmittedValues();
        $preview = null;

        if (Tools::isSubmit('submitSsbduplicatefeaturesPreview')) {
            $validation = $this->validateInput($values);
            if (!$validation['success']) {
                $output .= $this->renderMessages($validation['errors'], 'error');
            } else {
                $preview = $this->buildPreview($validation['source_id'], $validation['destination_ids'], $values['mode']);
                if (!empty($preview['errors'])) {
                    $output .= $this->renderMessages($preview['errors'], 'error');
                }
                if (!empty($preview['warnings'])) {
                    $output .= $this->renderMessages($preview['warnings'], 'warning');
                }
            }
        }

        if (Tools::isSubmit('submitSsbduplicatefeaturesApply')) {
            $validation = $this->validateInput($values);
            if (!$validation['success']) {
                $output .= $this->renderMessages($validation['errors'], 'error');
            } elseif (!Tools::getValue('confirm_apply')) {
                $output .= $this->renderMessages(array($this->l('Please confirm that you have reviewed the warnings before applying changes.')), 'error');
                $preview = $this->buildPreview($validation['source_id'], $validation['destination_ids'], $values['mode']);
            } else {
                $result = $this->processDuplication($validation['source_id'], $validation['destination_ids'], $values['mode']);
                if (!empty($result['errors'])) {
                    $output .= $this->renderMessages($result['errors'], 'error');
                }
                if (!empty($result['warnings'])) {
                    $output .= $this->renderMessages($result['warnings'], 'warning');
                }
                if (!empty($result['success'])) {
                    $output .= $this->renderMessages($result['success'], 'success');
                }
                $preview = $this->buildPreview($validation['source_id'], $validation['destination_ids'], $values['mode']);
            }
        }

        $output .= $this->renderForm($values, $preview);

        return $output;
    }

    protected function getSubmittedValues()
    {
        $mode = (string) Tools::getValue('copy_mode', self::MODE_REPLACE_ALL);
        if (!in_array($mode, $this->getAllowedModes(), true)) {
            $mode = self::MODE_REPLACE_ALL;
        }

        return array(
            'source_id' => trim((string) Tools::getValue('source_id', Tools::getValue('old_id', ''))),
            'destination_ids' => trim((string) Tools::getValue('destination_ids', Tools::getValue('new_ids', ''))),
            'mode' => $mode,
        );
    }

    protected function getAllowedModes()
    {
        return array(self::MODE_REPLACE_ALL, self::MODE_ADD_MISSING, self::MODE_REPLACE_SOURCE_FEATURES);
    }

    protected function validateInput(array $values)
    {
        $errors = array();
        $sourceId = (int) $values['source_id'];
        $destinationIds = $this->parseDestinationIds($values['destination_ids']);

        if ($sourceId <= 0 || !Validate::isUnsignedId($sourceId)) {
            $errors[] = $this->l('Source product ID is required and must be a positive number.');
        } elseif (!$this->productExists($sourceId)) {
            $errors[] = sprintf($this->l('Source product #%d does not exist.'), $sourceId);
        }

        if (empty($destinationIds)) {
            $errors[] = $this->l('Enter at least one valid destination product ID.');
        }

        foreach ($destinationIds as $idProduct) {
            if ($idProduct <= 0 || !Validate::isUnsignedId($idProduct)) {
                $errors[] = sprintf($this->l('Invalid destination product ID: %s'), (string) $idProduct);
                continue;
            }
            if ($idProduct === $sourceId) {
                $errors[] = sprintf($this->l('Destination product #%d is the same as the source product.'), $idProduct);
                continue;
            }
            if (!$this->productExists($idProduct)) {
                $errors[] = sprintf($this->l('Destination product #%d does not exist.'), $idProduct);
            }
        }

        if (!in_array($values['mode'], $this->getAllowedModes(), true)) {
            $errors[] = $this->l('Invalid copy mode selected.');
        }

        return array(
            'success' => empty($errors),
            'errors' => array_unique($errors),
            'source_id' => $sourceId,
            'destination_ids' => $destinationIds,
        );
    }

    protected function parseDestinationIds($rawValue)
    {
        $rawValue = trim((string) $rawValue);
        if ($rawValue === '') {
            return array();
        }

        $parts = preg_split('/[\s,;،]+/u', $rawValue, -1, PREG_SPLIT_NO_EMPTY);
        $ids = array();

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (!preg_match('/^[0-9]+$/', $part)) {
                $ids[] = 0;
                continue;
            }
            $ids[] = (int) $part;
        }

        return array_values(array_unique($ids));
    }

    protected function buildPreview($sourceId, array $destinationIds, $mode)
    {
        $sourceFeatures = $this->getProductFeatures($sourceId);
        $sourceFeatureIds = $this->extractFeatureIds($sourceFeatures);
        $warnings = array();
        $errors = array();
        $rows = array();

        if (empty($sourceFeatures)) {
            $warnings[] = $this->l('The source product has no features. Applying this operation may remove destination features depending on the selected mode.');
        }

        if ($mode === self::MODE_REPLACE_ALL) {
            $warnings[] = $this->l('Replace mode will delete all existing features from every destination product before copying source features.');
        } elseif ($mode === self::MODE_REPLACE_SOURCE_FEATURES) {
            $warnings[] = $this->l('Smart replace mode will delete only destination features whose feature type also exists in the source product.');
        } else {
            $warnings[] = $this->l('Add missing mode keeps existing destination features and skips duplicate feature/value pairs.');
        }

        foreach ($destinationIds as $idProduct) {
            $existingFeatures = $this->getProductFeatures($idProduct);
            $toDelete = $this->countFeaturesToDelete($existingFeatures, $sourceFeatureIds, $mode);
            $toCopy = $this->countFeaturesToCopy($sourceFeatures, $existingFeatures, $mode);
            $rows[] = array(
                'id_product' => $idProduct,
                'name' => $this->getProductName($idProduct),
                'current_count' => count($existingFeatures),
                'delete_count' => $toDelete,
                'copy_count' => $toCopy,
            );
        }

        return array(
            'errors' => $errors,
            'warnings' => array_unique($warnings),
            'source' => array(
                'id_product' => $sourceId,
                'name' => $this->getProductName($sourceId),
                'feature_count' => count($sourceFeatures),
            ),
            'mode' => $mode,
            'rows' => $rows,
        );
    }

    protected function processDuplication($sourceId, array $destinationIds, $mode)
    {
        $errors = array();
        $warnings = array();
        $success = array();
        $sourceFeatures = $this->getProductFeatures($sourceId);

        if (empty($sourceFeatures) && $mode !== self::MODE_ADD_MISSING) {
            $warnings[] = $this->l('The source product has no features. Destination features may have been removed according to the selected mode.');
        }

        foreach ($destinationIds as $destinationId) {
            Db::getInstance()->execute('START TRANSACTION');
            try {
                $existingFeatures = $this->getProductFeatures($destinationId);
                $sourceFeatureIds = $this->extractFeatureIds($sourceFeatures);

                if ($mode === self::MODE_REPLACE_ALL) {
                    if (!$this->deleteAllFeatures($destinationId)) {
                        throw new Exception($this->l('Could not delete destination features.'));
                    }
                    $existingFeatures = array();
                } elseif ($mode === self::MODE_REPLACE_SOURCE_FEATURES) {
                    if (!$this->deleteFeaturesByFeatureIds($destinationId, $sourceFeatureIds)) {
                        throw new Exception($this->l('Could not delete matching destination features.'));
                    }
                    $existingFeatures = $this->removeExistingFeaturesByFeatureIds($existingFeatures, $sourceFeatureIds);
                }

                $copied = 0;
                foreach ($sourceFeatures as $featureRow) {
                    if ($mode === self::MODE_ADD_MISSING && $this->hasSameFeatureValue($existingFeatures, $featureRow)) {
                        continue;
                    }

                    if (!$this->copyFeatureRow($featureRow, $destinationId)) {
                        throw new Exception($this->l('Could not copy one or more features.'));
                    }
                    $copied++;
                }

                Db::getInstance()->execute('COMMIT');
                $success[] = sprintf($this->l('Product #%d updated successfully. Copied features: %d.'), $destinationId, $copied);
            } catch (Exception $e) {
                Db::getInstance()->execute('ROLLBACK');
                $errors[] = sprintf($this->l('Product #%d was not updated. Error: %s'), $destinationId, $e->getMessage());
            }
        }

        return array(
            'errors' => $errors,
            'warnings' => $warnings,
            'success' => $success,
        );
    }

    protected function copyFeatureRow(array $featureRow, $destinationId)
    {
        $featureValue = Db::getInstance()->getRow('
            SELECT *
            FROM `' . _DB_PREFIX_ . 'feature_value`
            WHERE `id_feature_value` = ' . (int) $featureRow['id_feature_value']
        );

        if (!$featureValue) {
            return false;
        }

        $idFeatureValue = (int) $featureRow['id_feature_value'];

        if (!empty($featureValue['custom'])) {
            $oldIdFeatureValue = (int) $featureValue['id_feature_value'];
            unset($featureValue['id_feature_value']);

            if (!Db::getInstance()->insert('feature_value', $featureValue, false, true, Db::INSERT, false)) {
                return false;
            }

            $idFeatureValue = (int) Db::getInstance()->Insert_ID();
            if ($idFeatureValue <= 0) {
                return false;
            }

            $langRows = Db::getInstance()->executeS('
                SELECT *
                FROM `' . _DB_PREFIX_ . 'feature_value_lang`
                WHERE `id_feature_value` = ' . (int) $oldIdFeatureValue
            );

            foreach ($langRows as $langRow) {
                $langRow['id_feature_value'] = (int) $idFeatureValue;
                if (!Db::getInstance()->insert('feature_value_lang', $langRow, false, true, Db::INSERT, false)) {
                    return false;
                }
            }
        }

        $insertRow = array(
            'id_feature' => (int) $featureRow['id_feature'],
            'id_product' => (int) $destinationId,
            'id_feature_value' => (int) $idFeatureValue,
        );

        return (bool) Db::getInstance()->insert('feature_product', $insertRow, false, true, Db::INSERT_IGNORE, false);
    }

    public function deleteFeatures($idProduct)
    {
        return $this->deleteAllFeatures((int) $idProduct);
    }

    protected function deleteAllFeatures($idProduct)
    {
        return (bool) Db::getInstance()->delete('feature_product', '`id_product` = ' . (int) $idProduct);
    }

    protected function deleteFeaturesByFeatureIds($idProduct, array $featureIds)
    {
        if (empty($featureIds)) {
            return true;
        }

        return (bool) Db::getInstance()->delete(
            'feature_product',
            '`id_product` = ' . (int) $idProduct . ' AND `id_feature` IN (' . implode(',', array_map('intval', $featureIds)) . ')'
        );
    }

    public function duplicateFeatures($idProductOld, $idProductNew)
    {
        $features = $this->getProductFeatures((int) $idProductOld);
        $return = true;
        foreach ($features as $featureRow) {
            $return = $return && $this->copyFeatureRow($featureRow, (int) $idProductNew);
        }

        return $return;
    }

    protected function getProductFeatures($idProduct)
    {
        $rows = Db::getInstance()->executeS('
            SELECT `id_feature`, `id_product`, `id_feature_value`
            FROM `' . _DB_PREFIX_ . 'feature_product`
            WHERE `id_product` = ' . (int) $idProduct . '
            ORDER BY `id_feature` ASC, `id_feature_value` ASC'
        );

        return is_array($rows) ? $rows : array();
    }

    protected function extractFeatureIds(array $features)
    {
        $ids = array();
        foreach ($features as $feature) {
            $ids[] = (int) $feature['id_feature'];
        }

        return array_values(array_unique($ids));
    }

    protected function countFeaturesToDelete(array $existingFeatures, array $sourceFeatureIds, $mode)
    {
        if ($mode === self::MODE_REPLACE_ALL) {
            return count($existingFeatures);
        }

        if ($mode !== self::MODE_REPLACE_SOURCE_FEATURES || empty($sourceFeatureIds)) {
            return 0;
        }

        $count = 0;
        foreach ($existingFeatures as $feature) {
            if (in_array((int) $feature['id_feature'], $sourceFeatureIds, true)) {
                $count++;
            }
        }

        return $count;
    }

    protected function countFeaturesToCopy(array $sourceFeatures, array $existingFeatures, $mode)
    {
        if ($mode !== self::MODE_ADD_MISSING) {
            return count($sourceFeatures);
        }

        $count = 0;
        foreach ($sourceFeatures as $featureRow) {
            if (!$this->hasSameFeatureValue($existingFeatures, $featureRow)) {
                $count++;
            }
        }

        return $count;
    }

    protected function hasSameFeatureValue(array $existingFeatures, array $featureRow)
    {
        foreach ($existingFeatures as $existingFeature) {
            if ((int) $existingFeature['id_feature'] === (int) $featureRow['id_feature']
                && (int) $existingFeature['id_feature_value'] === (int) $featureRow['id_feature_value']) {
                return true;
            }
        }

        return false;
    }

    protected function removeExistingFeaturesByFeatureIds(array $existingFeatures, array $featureIds)
    {
        $filtered = array();
        foreach ($existingFeatures as $feature) {
            if (!in_array((int) $feature['id_feature'], $featureIds, true)) {
                $filtered[] = $feature;
            }
        }

        return $filtered;
    }

    protected function ajaxSearchProducts()
    {
        header('Content-Type: application/json; charset=utf-8');

        if (!$this->context || !$this->context->employee || !$this->context->employee->id) {
            die(json_encode(array('products' => array())));
        }

        $query = trim((string) Tools::getValue('q', ''));
        if (Tools::strlen($query) < 2) {
            die(json_encode(array('products' => array())));
        }

        die(json_encode(array('products' => $this->searchProducts($query))));
    }

    protected function searchProducts($query)
    {
        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $where = array();
        $querySql = pSQL($query);

        if (preg_match('/^[0-9]+$/', $query)) {
            $where[] = 'p.`id_product` = ' . (int) $query;
        }

        $where[] = 'pl.`name` LIKE \'%' . $querySql . '%\'';
        $where[] = 'p.`reference` LIKE \'%' . $querySql . '%\'';
        $where[] = 'p.`ean13` LIKE \'%' . $querySql . '%\'';
        $where[] = 'p.`upc` LIKE \'%' . $querySql . '%\'';

        $shopJoin = '';
        $shopWhere = '';
        if (Shop::isFeatureActive()) {
            $shopJoin = ' INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON (ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShop . ') ';
            $shopWhere = ' AND pl.`id_shop` = ' . $idShop;
        }

        $rows = Db::getInstance()->executeS('
            SELECT p.`id_product`, p.`reference`, pl.`name`
            FROM `' . _DB_PREFIX_ . 'product` p
            ' . $shopJoin . '
            INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . $shopWhere . ')
            WHERE (' . implode(' OR ', $where) . ')
            ORDER BY p.`id_product` DESC
            LIMIT 20
        ');

        if (!is_array($rows)) {
            return array();
        }

        $products = array();
        foreach ($rows as $row) {
            $products[] = array(
                'id_product' => (int) $row['id_product'],
                'name' => (string) $row['name'],
                'reference' => (string) $row['reference'],
            );
        }

        return $products;
    }

    protected function getProductSearchRow($idProduct)
    {
        if ((int) $idProduct <= 0 || !$this->productExists((int) $idProduct)) {
            return array();
        }

        $reference = Db::getInstance()->getValue('
            SELECT `reference`
            FROM `' . _DB_PREFIX_ . 'product`
            WHERE `id_product` = ' . (int) $idProduct
        );

        return array(
            'id_product' => (int) $idProduct,
            'name' => $this->getProductName((int) $idProduct),
            'reference' => (string) $reference,
        );
    }

    protected function getSelectedProductsData(array $ids)
    {
        $products = array();
        foreach ($ids as $idProduct) {
            $product = $this->getProductSearchRow((int) $idProduct);
            if (!empty($product)) {
                $products[] = $product;
            } elseif ((int) $idProduct > 0) {
                $products[] = array(
                    'id_product' => (int) $idProduct,
                    'name' => sprintf($this->l('Product #%d'), (int) $idProduct),
                    'reference' => '',
                );
            }
        }

        return $products;
    }

    protected function productExists($idProduct)
    {
        return (bool) Db::getInstance()->getValue('
            SELECT `id_product`
            FROM `' . _DB_PREFIX_ . 'product`
            WHERE `id_product` = ' . (int) $idProduct
        );
    }

    protected function getProductName($idProduct)
    {
        $shopRestriction = '';
        if (Shop::isFeatureActive()) {
            $shopRestriction = ' AND `id_shop` = ' . (int) $this->context->shop->id;
        }

        $name = Db::getInstance()->getValue('
            SELECT `name`
            FROM `' . _DB_PREFIX_ . 'product_lang`
            WHERE `id_product` = ' . (int) $idProduct . '
            AND `id_lang` = ' . (int) $this->context->language->id .
            $shopRestriction
        );

        if (!$name) {
            $name = Db::getInstance()->getValue('
                SELECT `name`
                FROM `' . _DB_PREFIX_ . 'product_lang`
                WHERE `id_product` = ' . (int) $idProduct . '
                ORDER BY `id_lang` ASC'
            );
        }

        return $name ? $name : sprintf($this->l('Product #%d'), (int) $idProduct);
    }

    protected function renderHeader()
    {
        return '<div class="panel ssbdf-panel">'
            . '<h2><i class="icon-copy"></i> ' . $this->escape($this->displayName) . '</h2>'
            . '<p class="help-block">' . $this->escape($this->l('Use this tool to copy features from one source product to one or more destination products. Review the preview and warnings before applying changes.')) . '</p>'
            . '</div>';
    }

    protected function renderForm(array $values, $preview)
    {
        $action = $this->context->link->getAdminLink('AdminModules', true)
            . '&configure=' . urlencode($this->name)
            . '&tab_module=' . urlencode($this->tab)
            . '&module_name=' . urlencode($this->name);
        $ajaxUrl = $action . '&ajax=1&action=searchProducts';

        $sourceProduct = array();
        if ((int) $values['source_id'] > 0) {
            $sourceProduct = $this->getProductSearchRow((int) $values['source_id']);
        }
        $destinationProducts = $this->getSelectedProductsData($this->parseDestinationIds($values['destination_ids']));

        $html = $this->renderInlineStyles();
        $html .= '<div class="panel ssbdf-panel">';
        $html .= '<div class="panel-heading"><i class="icon-cogs"></i> ' . $this->escape($this->l('Copy settings')) . '</div>';
        $html .= '<form method="post" action="' . $this->escape($action) . '" class="form-horizontal" id="ssbdf-form">';

        $html .= '<div class="alert alert-info ssbdf-top-note">';
        $html .= '<strong>' . $this->escape($this->l('Workflow:')) . '</strong> ';
        $html .= $this->escape($this->l('Search and select the source product, add destination products, preview all warnings, then apply changes.'));
        $html .= '</div>';

        $html .= '<div class="ssbdf-grid">';
        $html .= '<div class="ssbdf-card ssbdf-search-card">';
        $html .= '<label>' . $this->escape($this->l('Source product')) . '</label>';
        $html .= '<div class="ssbdf-search-wrap">';
        $html .= '<input type="text" id="ssbdf-source-search" class="form-control ssbdf-product-search" autocomplete="off" placeholder="' . $this->escape($this->l('Search by name, ID, reference, EAN or UPC')) . '" />';
        $html .= '<div id="ssbdf-source-results" class="ssbdf-results"></div>';
        $html .= '</div>';
        $html .= '<input type="hidden" name="source_id" id="ssbdf-source-id" value="' . $this->escape($values['source_id']) . '" />';
        $html .= '<div id="ssbdf-source-selected" class="ssbdf-selected ssbdf-selected-single">';
        if (!empty($sourceProduct)) {
            $html .= $this->renderSelectedProduct($sourceProduct, false);
        } else {
            $html .= '<span class="ssbdf-empty">' . $this->escape($this->l('No source product selected.')) . '</span>';
        }
        $html .= '</div>';
        $html .= '<p class="help-block">' . $this->escape($this->l('Features will be copied from this product.')) . '</p>';
        $html .= '</div>';

        $html .= '<div class="ssbdf-card ssbdf-search-card">';
        $html .= '<label>' . $this->escape($this->l('Destination products')) . '</label>';
        $html .= '<div class="ssbdf-search-wrap">';
        $html .= '<input type="text" id="ssbdf-destination-search" class="form-control ssbdf-product-search" autocomplete="off" placeholder="' . $this->escape($this->l('Search and add multiple products')) . '" />';
        $html .= '<div id="ssbdf-destination-results" class="ssbdf-results"></div>';
        $html .= '</div>';
        $html .= '<input type="hidden" name="destination_ids" id="ssbdf-destination-ids" value="' . $this->escape($values['destination_ids']) . '" />';
        $html .= '<div id="ssbdf-destination-selected" class="ssbdf-selected ssbdf-selected-list">';
        if (!empty($destinationProducts)) {
            foreach ($destinationProducts as $product) {
                $html .= $this->renderSelectedProduct($product, true);
            }
        } else {
            $html .= '<span class="ssbdf-empty">' . $this->escape($this->l('No destination products selected.')) . '</span>';
        }
        $html .= '</div>';
        $html .= '<p class="help-block">' . $this->escape($this->l('Use search for normal work. For bulk operations, paste IDs below.')) . '</p>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<div class="ssbdf-manual-box">';
        $html .= '<button type="button" class="btn btn-default btn-sm" id="ssbdf-toggle-manual"><i class="icon-list"></i> ' . $this->escape($this->l('Manual destination ID entry')) . '</button>';
        $html .= '<div id="ssbdf-manual-panel" class="ssbdf-manual-panel">';
        $html .= '<label>' . $this->escape($this->l('Paste destination product IDs')) . '</label>';
        $html .= '<textarea id="ssbdf-manual-destination-ids" class="form-control" rows="3" placeholder="124, 125, 126">' . $this->escape($values['destination_ids']) . '</textarea>';
        $html .= '<p class="help-block">' . $this->escape($this->l('Separate IDs with comma, Persian comma, semicolon, space, or new line. This field updates the selected destination list.')) . '</p>';
        $html .= '<button type="button" class="btn btn-default btn-sm" id="ssbdf-apply-manual"><i class="icon-refresh"></i> ' . $this->escape($this->l('Load IDs into destination list')) . '</button>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<div class="ssbdf-modes">';
        foreach ($this->getModeOptions() as $mode => $option) {
            $checked = $values['mode'] === $mode ? ' checked="checked"' : '';
            $html .= '<label class="ssbdf-mode">';
            $html .= '<input type="radio" name="copy_mode" value="' . $this->escape($mode) . '"' . $checked . ' />';
            $html .= '<span class="ssbdf-mode-title">' . $this->escape($option['title']) . '</span>';
            $html .= '<span class="ssbdf-mode-desc">' . $this->escape($option['desc']) . '</span>';
            $html .= '</label>';
        }
        $html .= '</div>';

        $html .= '<div class="ssbdf-actions">';
        $html .= '<button type="submit" name="submitSsbduplicatefeaturesPreview" class="btn btn-default"><i class="icon-search"></i> ' . $this->escape($this->l('Preview changes')) . '</button>';
        $html .= '</div>';

        if (is_array($preview)) {
            $html .= $this->renderPreview($preview, $values);
        }

        $html .= '</form>';
        $html .= '</div>';
        $html .= $this->renderProductSearchScript($ajaxUrl, $sourceProduct, $destinationProducts);

        return $html;
    }

    protected function renderSelectedProduct(array $product, $removable)
    {
        $html = '<div class="ssbdf-selected-product" data-id-product="' . (int) $product['id_product'] . '">';
        $html .= '<div class="ssbdf-selected-main">';
        $html .= '<strong>#' . (int) $product['id_product'] . '</strong> ' . $this->escape($product['name']);
        if (!empty($product['reference'])) {
            $html .= '<span class="ssbdf-reference">' . $this->escape($this->l('Ref:')) . ' ' . $this->escape($product['reference']) . '</span>';
        }
        $html .= '</div>';
        if ($removable) {
            $html .= '<button type="button" class="btn btn-default btn-xs ssbdf-remove-destination" data-id-product="' . (int) $product['id_product'] . '"><i class="icon-remove"></i></button>';
        } else {
            $html .= '<button type="button" class="btn btn-default btn-xs" id="ssbdf-clear-source"><i class="icon-remove"></i></button>';
        }
        $html .= '</div>';

        return $html;
    }

    protected function renderProductSearchScript($ajaxUrl, array $sourceProduct, array $destinationProducts)
    {
        $sourceJson = json_encode($sourceProduct ? $sourceProduct : null);
        $destJson = json_encode(array_values($destinationProducts));
        $textNoResults = json_encode($this->l('No product found.'));
        $textSearching = json_encode($this->l('Searching...'));
        $textNoSource = json_encode($this->l('No source product selected.'));
        $textNoDestination = json_encode($this->l('No destination products selected.'));
        $textRef = json_encode($this->l('Ref:'));

        return '<script type="text/javascript">
            (function($) {
                if (!$) { return; }
                var ajaxUrl = ' . json_encode($ajaxUrl) . ';
                var sourceProduct = ' . $sourceJson . ';
                var destinationProducts = ' . $destJson . ';
                var textNoResults = ' . $textNoResults . ';
                var textSearching = ' . $textSearching . ';
                var textNoSource = ' . $textNoSource . ';
                var textNoDestination = ' . $textNoDestination . ';
                var textRef = ' . $textRef . ';
                var timers = {};

                function escapeHtml(value) {
                    return String(value || "").replace(/[&<>"\"]/g, function(chr) {
                        return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[chr];
                    });
                }

                function productLabel(product) {
                    var label = "#" + parseInt(product.id_product, 10) + " - " + escapeHtml(product.name || "");
                    if (product.reference) {
                        label += " <span class=\"ssbdf-reference\">" + escapeHtml(textRef) + " " + escapeHtml(product.reference) + "</span>";
                    }
                    return label;
                }

                function renderResults($box, products, type) {
                    if (!products || !products.length) {
                        $box.html("<div class=\"ssbdf-result-empty\">" + escapeHtml(textNoResults) + "</div>").show();
                        return;
                    }
                    var html = "";
                    $.each(products, function(_, product) {
                        html += "<button type=\"button\" class=\"ssbdf-result\" data-type=\"" + type + "\" data-id=\"" + parseInt(product.id_product, 10) + "\" data-name=\"" + escapeHtml(product.name || "") + "\" data-reference=\"" + escapeHtml(product.reference || "") + "\">" + productLabel(product) + "</button>";
                    });
                    $box.html(html).show();
                }

                function searchProducts(query, $box, type) {
                    query = $.trim(query || "");
                    if (query.length < 2) {
                        $box.hide().empty();
                        return;
                    }
                    $box.html("<div class=\"ssbdf-result-empty\">" + escapeHtml(textSearching) + "</div>").show();
                    $.ajax({
                        url: ajaxUrl,
                        method: "POST",
                        dataType: "json",
                        data: { q: query },
                        success: function(response) {
                            renderResults($box, response && response.products ? response.products : [], type);
                        },
                        error: function() {
                            renderResults($box, [], type);
                        }
                    });
                }

                function renderSource() {
                    if (!sourceProduct || !sourceProduct.id_product) {
                        $("#ssbdf-source-id").val("");
                        $("#ssbdf-source-selected").html("<span class=\"ssbdf-empty\">" + escapeHtml(textNoSource) + "</span>");
                        return;
                    }
                    $("#ssbdf-source-id").val(parseInt(sourceProduct.id_product, 10));
                    $("#ssbdf-source-selected").html("<div class=\"ssbdf-selected-product\" data-id-product=\"" + parseInt(sourceProduct.id_product, 10) + "\"><div class=\"ssbdf-selected-main\"><strong>#" + parseInt(sourceProduct.id_product, 10) + "</strong> " + escapeHtml(sourceProduct.name || "") + (sourceProduct.reference ? "<span class=\"ssbdf-reference\">" + escapeHtml(textRef) + " " + escapeHtml(sourceProduct.reference) + "</span>" : "") + "</div><button type=\"button\" class=\"btn btn-default btn-xs\" id=\"ssbdf-clear-source\"><i class=\"icon-remove\"></i></button></div>");
                }

                function uniqueDestinations() {
                    var seen = {};
                    destinationProducts = $.grep(destinationProducts, function(product) {
                        var id = parseInt(product.id_product, 10);
                        if (!id || seen[id]) { return false; }
                        seen[id] = true;
                        return true;
                    });
                }

                function renderDestinations() {
                    uniqueDestinations();
                    var ids = [];
                    var html = "";
                    $.each(destinationProducts, function(_, product) {
                        var id = parseInt(product.id_product, 10);
                        ids.push(id);
                        html += "<div class=\"ssbdf-selected-product\" data-id-product=\"" + id + "\"><div class=\"ssbdf-selected-main\"><strong>#" + id + "</strong> " + escapeHtml(product.name || ("Product #" + id)) + (product.reference ? "<span class=\"ssbdf-reference\">" + escapeHtml(textRef) + " " + escapeHtml(product.reference) + "</span>" : "") + "</div><button type=\"button\" class=\"btn btn-default btn-xs ssbdf-remove-destination\" data-id-product=\"" + id + "\"><i class=\"icon-remove\"></i></button></div>";
                    });
                    if (!html) {
                        html = "<span class=\"ssbdf-empty\">" + escapeHtml(textNoDestination) + "</span>";
                    }
                    $("#ssbdf-destination-selected").html(html);
                    $("#ssbdf-destination-ids").val(ids.join(","));
                    $("#ssbdf-manual-destination-ids").val(ids.join(","));
                }

                function bindSearch(inputSelector, resultsSelector, type) {
                    $(document).on("keyup", inputSelector, function() {
                        var key = inputSelector;
                        var $input = $(this);
                        clearTimeout(timers[key]);
                        timers[key] = setTimeout(function() {
                            searchProducts($input.val(), $(resultsSelector), type);
                        }, 250);
                    });
                    $(document).on("focus", inputSelector, function() {
                        if ($(this).val().length >= 2) {
                            searchProducts($(this).val(), $(resultsSelector), type);
                        }
                    });
                }

                bindSearch("#ssbdf-source-search", "#ssbdf-source-results", "source");
                bindSearch("#ssbdf-destination-search", "#ssbdf-destination-results", "destination");

                $(document).on("click", ".ssbdf-result", function() {
                    var product = {
                        id_product: parseInt($(this).data("id"), 10),
                        name: $(this).data("name") || "",
                        reference: $(this).data("reference") || ""
                    };
                    if ($(this).data("type") === "source") {
                        sourceProduct = product;
                        renderSource();
                        $("#ssbdf-source-search").val("");
                        $("#ssbdf-source-results").hide().empty();
                    } else {
                        destinationProducts.push(product);
                        renderDestinations();
                        $("#ssbdf-destination-search").val("");
                        $("#ssbdf-destination-results").hide().empty();
                    }
                });

                $(document).on("click", "#ssbdf-clear-source", function() {
                    sourceProduct = null;
                    renderSource();
                });

                $(document).on("click", ".ssbdf-remove-destination", function() {
                    var id = parseInt($(this).data("id-product"), 10);
                    destinationProducts = $.grep(destinationProducts, function(product) {
                        return parseInt(product.id_product, 10) !== id;
                    });
                    renderDestinations();
                });

                $(document).on("click", "#ssbdf-toggle-manual", function() {
                    $("#ssbdf-manual-panel").slideToggle(120);
                });

                $(document).on("click", "#ssbdf-apply-manual", function() {
                    var raw = $("#ssbdf-manual-destination-ids").val() || "";
                    var ids = raw.split(/[\s,;،]+/);
                    destinationProducts = [];
                    $.each(ids, function(_, part) {
                        var id = parseInt(part, 10);
                        if (id > 0) {
                            destinationProducts.push({ id_product: id, name: "Product #" + id, reference: "" });
                        }
                    });
                    renderDestinations();
                });

                $(document).on("click", function(e) {
                    if (!$(e.target).closest(".ssbdf-search-wrap").length) {
                        $(".ssbdf-results").hide();
                    }
                });

                renderSource();
                renderDestinations();
            })(window.jQuery);
        </script>';
    }

    protected function getModeOptions()
    {
        return array(
            self::MODE_REPLACE_ALL => array(
                'title' => $this->l('Replace all destination features'),
                'desc' => $this->l('Deletes all current destination features, then copies source features. Use when destinations must exactly match the source.'),
            ),
            self::MODE_ADD_MISSING => array(
                'title' => $this->l('Add missing features only'),
                'desc' => $this->l('Keeps current destination features and copies only feature/value pairs that are not already present.'),
            ),
            self::MODE_REPLACE_SOURCE_FEATURES => array(
                'title' => $this->l('Replace matching feature types'),
                'desc' => $this->l('Deletes destination features only when the same feature type exists in the source, then copies source features.'),
            ),
        );
    }

    protected function renderPreview(array $preview, array $values)
    {
        $html = '<div class="ssbdf-preview">';
        $html .= '<h3><i class="icon-list"></i> ' . $this->escape($this->l('Preview')) . '</h3>';
        $html .= '<div class="alert alert-info">';
        $html .= sprintf(
            $this->escape($this->l('Source: #%d - %s. Source feature count: %d.')),
            (int) $preview['source']['id_product'],
            $this->escape($preview['source']['name']),
            (int) $preview['source']['feature_count']
        );
        $html .= '</div>';
        $html .= '<div class="table-responsive"><table class="table ssbdf-table">';
        $html .= '<thead><tr>';
        $html .= '<th>' . $this->escape($this->l('Destination product')) . '</th>';
        $html .= '<th>' . $this->escape($this->l('Current features')) . '</th>';
        $html .= '<th>' . $this->escape($this->l('Features to delete')) . '</th>';
        $html .= '<th>' . $this->escape($this->l('Features to copy')) . '</th>';
        $html .= '</tr></thead><tbody>';

        foreach ($preview['rows'] as $row) {
            $html .= '<tr>';
            $html .= '<td><strong>#' . (int) $row['id_product'] . '</strong> - ' . $this->escape($row['name']) . '</td>';
            $html .= '<td>' . (int) $row['current_count'] . '</td>';
            $html .= '<td>' . (int) $row['delete_count'] . '</td>';
            $html .= '<td>' . (int) $row['copy_count'] . '</td>';
            $html .= '</tr>';
        }

        $html .= '</tbody></table></div>';
        $html .= '<div class="alert alert-warning ssbdf-confirm-box">';
        $html .= '<label><input type="checkbox" name="confirm_apply" value="1" /> ';
        $html .= $this->escape($this->l('I reviewed the preview and warnings. Apply these changes now.'));
        $html .= '</label>';
        $html .= '</div>';
        $html .= '<input type="hidden" name="source_id" value="' . $this->escape($values['source_id']) . '" />';
        $html .= '<input type="hidden" name="destination_ids" value="' . $this->escape($values['destination_ids']) . '" />';
        $html .= '<input type="hidden" name="copy_mode" value="' . $this->escape($values['mode']) . '" />';
        $html .= '<div class="ssbdf-actions">';
        $html .= '<button type="submit" name="submitSsbduplicatefeaturesApply" class="btn btn-primary"><i class="icon-check"></i> ' . $this->escape($this->l('Apply changes')) . '</button>';
        $html .= '</div>';
        $html .= '</div>';

        return $html;
    }

    protected function renderMessages(array $messages, $type)
    {
        if (empty($messages)) {
            return '';
        }

        $class = 'alert-info';
        if ($type === 'error') {
            $class = 'alert-danger';
        } elseif ($type === 'warning') {
            $class = 'alert-warning';
        } elseif ($type === 'success') {
            $class = 'alert-success';
        }

        $html = '<div class="alert ' . $class . '"><ul class="ssbdf-message-list">';
        foreach ($messages as $message) {
            $html .= '<li>' . $this->escape($message) . '</li>';
        }
        $html .= '</ul></div>';

        return $html;
    }

    protected function renderInlineStyles()
    {
        return '<style>
            .ssbdf-panel h2 { margin-top: 0; }
            .ssbdf-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-bottom: 16px; }
            .ssbdf-card { background: #f8fbff; border: 1px solid #dce8f5; border-radius: 6px; padding: 14px; }
            .ssbdf-card label, .ssbdf-manual-panel label { display: block; font-weight: 700; margin-bottom: 8px; }
            .ssbdf-top-note { margin-bottom: 18px; }
            .ssbdf-search-wrap { position: relative; }
            .ssbdf-results { display: none; position: absolute; left: 0; right: 0; top: 100%; z-index: 2000; max-height: 260px; overflow: auto; background: #fff; border: 1px solid #bbcddc; border-radius: 0 0 6px 6px; box-shadow: 0 8px 20px rgba(0,0,0,.12); }
            .ssbdf-result { display: block; width: 100%; border: 0; border-bottom: 1px solid #edf1f5; background: #fff; padding: 10px 12px; text-align: left; color: #2e3a46; }
            .ssbdf-result:hover { background: #f0f7ff; }
            .ssbdf-result-empty { padding: 10px 12px; color: #697783; }
            .ssbdf-selected { margin-top: 12px; min-height: 42px; }
            .ssbdf-selected-product { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 9px 10px; background: #fff; border: 1px solid #d6dce4; border-radius: 5px; margin-bottom: 8px; }
            .ssbdf-selected-main { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
            .ssbdf-reference { display: inline-block; margin-left: 8px; color: #697783; font-size: 12px; }
            .ssbdf-empty { display: inline-block; color: #8a98a7; padding: 10px 0; }
            .ssbdf-manual-box { margin: 4px 0 18px; }
            .ssbdf-manual-panel { display: none; margin-top: 10px; background: #fffdf5; border: 1px solid #f0dc9c; border-radius: 6px; padding: 12px; }
            .ssbdf-modes { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin: 18px 0; }
            .ssbdf-mode { display: block; min-height: 120px; padding: 14px; border: 1px solid #d6dce4; border-radius: 6px; background: #fff; cursor: pointer; }
            .ssbdf-mode input { margin-right: 6px; }
            .ssbdf-mode-title { display: block; font-weight: 700; margin: 8px 0 6px; color: #2e3a46; }
            .ssbdf-mode-desc { display: block; color: #697783; line-height: 1.45; }
            .ssbdf-actions { margin-top: 16px; text-align: right; }
            .ssbdf-preview { margin-top: 24px; border-top: 1px solid #e5e5e5; padding-top: 18px; }
            .ssbdf-table th, .ssbdf-table td { vertical-align: middle !important; }
            .ssbdf-confirm-box label { font-weight: 700; }
            .ssbdf-message-list { margin-bottom: 0; }
            @media (max-width: 992px) { .ssbdf-grid, .ssbdf-modes { grid-template-columns: 1fr; } }
        </style>';
    }

    protected function escape($value)
    {
        return Tools::safeOutput((string) $value);
    }
}
