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

    const CAT_CONFLICT_SKIP = 'skip_existing';
    const CAT_CONFLICT_REPLACE = 'replace_existing';
    const CAT_FILTER_ALL = 'all';
    const CAT_FILTER_ACTIVE = 'active';
    const CAT_FILTER_ORDERABLE = 'orderable';

    public function __construct()
    {
        $this->name = 'ssbduplicatefeatures';
        $this->tab = 'administration';
        $this->version = '1.3.3';
        $this->author = 'Saeed Sattar Beglou';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Product Feature Copier');
        $this->description = $this->l('Copy product features between products and bulk add features to category or brand products with preview and safety checks.');
        $this->ps_versions_compliancy = array('min' => '1.7.0.0', 'max' => _PS_VERSION_);
    }

    public function getContent()
    {
        if ((int) Tools::getValue('ajax') === 1 && Tools::getValue('action') === 'searchProducts') {
            $this->ajaxSearchProducts();
        }
        if ((int) Tools::getValue('ajax') === 1 && Tools::getValue('action') === 'searchCategories') {
            $this->ajaxSearchCategories();
        }
        if ((int) Tools::getValue('ajax') === 1 && Tools::getValue('action') === 'searchManufacturers') {
            $this->ajaxSearchManufacturers();
        }

        $output = $this->renderHeader();
        $output .= $this->renderFlashMessages();
        $values = $this->getSubmittedValues();
        $preview = null;
        $categoryValues = $this->getSubmittedCategoryValues();
        $categoryPreview = null;
        $brandValues = $this->getSubmittedBrandValues();
        $brandPreview = null;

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
                $selectedProductIds = $this->parseSelectedProductIds('copy_selected_product_ids');
                $destinationIds = $this->filterProductIdsBySelection($validation['destination_ids'], $selectedProductIds);
                if (empty($destinationIds)) {
                    $output .= $this->renderMessages(array($this->l('Select at least one product from the preview before applying changes.')), 'error');
                    $preview = $this->buildPreview($validation['source_id'], $validation['destination_ids'], $values['mode']);
                } else {
                    $result = $this->processDuplication($validation['source_id'], $destinationIds, $values['mode']);
                    $this->redirectToMainPageWithFlash($result);
                }
            }
        }

        if (Tools::isSubmit('submitSsbduplicatefeaturesCategoryPreview')) {
            $validation = $this->validateCategoryInput($categoryValues);
            if (!$validation['success']) {
                $output .= $this->renderMessages($validation['errors'], 'error');
            } else {
                $categoryPreview = $this->buildCategoryPreview($validation);
                if (!empty($categoryPreview['warnings'])) {
                    $output .= $this->renderMessages($categoryPreview['warnings'], 'warning');
                }
            }
        }

        if (Tools::isSubmit('submitSsbduplicatefeaturesCategoryApply')) {
            $validation = $this->validateCategoryInput($categoryValues);
            if (!$validation['success']) {
                $output .= $this->renderMessages($validation['errors'], 'error');
            } elseif (!Tools::getValue('confirm_category_apply')) {
                $output .= $this->renderMessages(array($this->l('Please confirm that you have reviewed the category preview and warnings before applying changes.')), 'error');
                $categoryPreview = $this->buildCategoryPreview($validation);
            } else {
                $validation['selected_product_ids'] = $this->parseSelectedProductIds('category_selected_product_ids');
                if (empty($validation['selected_product_ids'])) {
                    $output .= $this->renderMessages(array($this->l('Select at least one product from the preview before applying changes.')), 'error');
                    $categoryPreview = $this->buildCategoryPreview($validation);
                } else {
                    $result = $this->processCategoryFeatureAddition($validation);
                    $this->redirectToMainPageWithFlash($result);
                }
            }
        }

        if (Tools::isSubmit('submitSsbduplicatefeaturesBrandPreview')) {
            $validation = $this->validateBrandInput($brandValues);
            if (!$validation['success']) {
                $output .= $this->renderMessages($validation['errors'], 'error');
            } else {
                $brandPreview = $this->buildBrandPreview($validation);
                if (!empty($brandPreview['warnings'])) {
                    $output .= $this->renderMessages($brandPreview['warnings'], 'warning');
                }
            }
        }

        if (Tools::isSubmit('submitSsbduplicatefeaturesBrandApply')) {
            $validation = $this->validateBrandInput($brandValues);
            if (!$validation['success']) {
                $output .= $this->renderMessages($validation['errors'], 'error');
            } elseif (!Tools::getValue('confirm_brand_apply')) {
                $output .= $this->renderMessages(array($this->l('Please confirm that you have reviewed the brand preview and warnings before applying changes.')), 'error');
                $brandPreview = $this->buildBrandPreview($validation);
            } else {
                $validation['selected_product_ids'] = $this->parseSelectedProductIds('brand_selected_product_ids');
                if (empty($validation['selected_product_ids'])) {
                    $output .= $this->renderMessages(array($this->l('Select at least one product from the preview before applying changes.')), 'error');
                    $brandPreview = $this->buildBrandPreview($validation);
                } else {
                    $result = $this->processBrandFeatureAddition($validation);
                    $this->redirectToMainPageWithFlash($result);
                }
            }
        }

        if (is_array($preview)) {
            $output .= $this->renderForm($values, $preview);
            return $output;
        }
        if (is_array($categoryPreview)) {
            $output .= $this->renderCategoryFeatureForm($categoryValues, $categoryPreview);
            return $output;
        }
        if (is_array($brandPreview)) {
            $output .= $this->renderBrandFeatureForm($brandValues, $brandPreview);
            return $output;
        }

        $output .= $this->renderForm($values, null);
        $output .= $this->renderCategoryFeatureForm($categoryValues, null);
        $output .= $this->renderBrandFeatureForm($brandValues, null);

        return $output;
    }

    protected function getModuleConfigureUrl()
    {
        return $this->context->link->getAdminLink('AdminModules', true)
            . '&configure=' . urlencode($this->name)
            . '&tab_module=' . urlencode($this->tab)
            . '&module_name=' . urlencode($this->name);
    }

    protected function redirectToMainPageWithFlash(array $result)
    {
        $payload = array(
            'success' => !empty($result['success']) ? array_values($result['success']) : array(),
            'warning' => !empty($result['warnings']) ? array_values($result['warnings']) : array(),
            'error' => !empty($result['errors']) ? array_values($result['errors']) : array(),
        );
        $this->context->cookie->ssbdf_flash = json_encode($payload);
        $this->context->cookie->write();
        Tools::redirectAdmin($this->getModuleConfigureUrl());
    }

    protected function renderFlashMessages()
    {
        $raw = isset($this->context->cookie->ssbdf_flash) ? (string) $this->context->cookie->ssbdf_flash : '';
        if ($raw === '') {
            return '';
        }

        unset($this->context->cookie->ssbdf_flash);
        $this->context->cookie->write();

        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            return '';
        }

        $html = '';
        if (!empty($payload['success']) && is_array($payload['success'])) {
            $html .= $this->renderMessages($payload['success'], 'success');
        }
        if (!empty($payload['warning']) && is_array($payload['warning'])) {
            $html .= $this->renderMessages($payload['warning'], 'warning');
        }
        if (!empty($payload['error']) && is_array($payload['error'])) {
            $html .= $this->renderMessages($payload['error'], 'error');
        }

        return $html;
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

    protected function parseSelectedProductIds($fieldName)
    {
        $raw = Tools::getValue($fieldName, array());
        if (!is_array($raw)) {
            $raw = explode(',', (string) $raw);
        }

        $ids = array();
        foreach ($raw as $idProduct) {
            $idProduct = (int) $idProduct;
            if ($idProduct > 0 && !in_array($idProduct, $ids, true)) {
                $ids[] = $idProduct;
            }
        }

        return $ids;
    }

    protected function filterProductIdsBySelection(array $productIds, array $selectedProductIds)
    {
        if (empty($selectedProductIds)) {
            return array();
        }

        $selectedMap = array_flip(array_map('intval', $selectedProductIds));
        $filtered = array();
        foreach ($productIds as $idProduct) {
            $idProduct = (int) $idProduct;
            if (isset($selectedMap[$idProduct]) && !in_array($idProduct, $filtered, true)) {
                $filtered[] = $idProduct;
            }
        }

        return $filtered;
    }

    protected function filterProductsBySelectedIds(array $products, array $selectedProductIds)
    {
        if (empty($selectedProductIds)) {
            return array();
        }

        $selectedMap = array_flip(array_map('intval', $selectedProductIds));
        $filtered = array();
        foreach ($products as $product) {
            $idProduct = (int) $product['id_product'];
            if (isset($selectedMap[$idProduct])) {
                $filtered[] = $product;
            }
        }

        return $filtered;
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

    protected function normalizeDigits($value)
    {
        return strtr((string) $value, array(
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ));
    }

    protected function parseDestinationIds($rawValue)
    {
        $rawValue = trim($this->normalizeDigits((string) $rawValue));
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
            throw new Exception(sprintf($this->l('Feature value #%d was not found.'), (int) $featureRow['id_feature_value']));
        }

        $idFeatureValue = (int) $featureRow['id_feature_value'];

        if (!empty($featureValue['custom'])) {
            $oldIdFeatureValue = (int) $featureValue['id_feature_value'];
            unset($featureValue['id_feature_value']);

            if (!Db::getInstance()->insert('feature_value', $featureValue)) {
                throw new Exception($this->buildDbErrorMessage($this->l('Could not create the custom feature value copy.')));
            }

            $idFeatureValue = (int) Db::getInstance()->Insert_ID();
            if ($idFeatureValue <= 0) {
                throw new Exception($this->l('Could not read the new custom feature value ID.')) ;
            }

            $langRows = Db::getInstance()->executeS('
                SELECT *
                FROM `' . _DB_PREFIX_ . 'feature_value_lang`
                WHERE `id_feature_value` = ' . (int) $oldIdFeatureValue
            );

            if (!is_array($langRows)) {
                throw new Exception($this->buildDbErrorMessage($this->l('Could not read custom feature translations.')));
            }

            foreach ($langRows as $langRow) {
                $langRow['id_feature_value'] = (int) $idFeatureValue;
                if (!Db::getInstance()->insert('feature_value_lang', $langRow)) {
                    throw new Exception($this->buildDbErrorMessage($this->l('Could not copy custom feature translations.')));
                }
            }
        }

        $insertRow = array(
            'id_feature' => (int) $featureRow['id_feature'],
            'id_product' => (int) $destinationId,
            'id_feature_value' => (int) $idFeatureValue,
        );

        if (!Db::getInstance()->insert('feature_product', $insertRow, false, true, Db::INSERT_IGNORE)) {
            throw new Exception($this->buildDbErrorMessage($this->l('Could not attach the feature value to the destination product.')));
        }

        return true;
    }

    protected function buildDbErrorMessage($fallbackMessage)
    {
        $error = Db::getInstance()->getMsgError();
        if ($error) {
            return $fallbackMessage . ' ' . sprintf($this->l('Database error: %s'), $error);
        }

        return $fallbackMessage;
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
        $idLang = (int) $this->context->language->id;
        $rows = Db::getInstance()->executeS('
            SELECT fp.`id_feature`, fp.`id_product`, fp.`id_feature_value`, fv.`custom`, fvl.`value`
            FROM `' . _DB_PREFIX_ . 'feature_product` fp
            LEFT JOIN `' . _DB_PREFIX_ . 'feature_value` fv ON (fv.`id_feature_value` = fp.`id_feature_value`)
            LEFT JOIN `' . _DB_PREFIX_ . 'feature_value_lang` fvl ON (fvl.`id_feature_value` = fp.`id_feature_value` AND fvl.`id_lang` = ' . $idLang . ')
            WHERE fp.`id_product` = ' . (int) $idProduct . '
            ORDER BY fp.`id_feature` ASC, fp.`id_feature_value` ASC'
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
            if ((int) $existingFeature['id_feature'] !== (int) $featureRow['id_feature']) {
                continue;
            }

            if ((int) $existingFeature['id_feature_value'] === (int) $featureRow['id_feature_value']) {
                return true;
            }

            if (!empty($existingFeature['custom']) && !empty($featureRow['custom'])) {
                if ((string) $existingFeature['value'] === (string) $featureRow['value']) {
                    return true;
                }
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


    protected function getSubmittedCategoryValues()
    {
        $conflictMode = (string) Tools::getValue('category_conflict_mode', self::CAT_CONFLICT_SKIP);
        if (!in_array($conflictMode, $this->getAllowedCategoryConflictModes(), true)) {
            $conflictMode = self::CAT_CONFLICT_SKIP;
        }

        $productFilter = (string) Tools::getValue('category_product_filter', self::CAT_FILTER_ALL);
        if (!in_array($productFilter, $this->getAllowedCategoryProductFilters(), true)) {
            $productFilter = self::CAT_FILTER_ALL;
        }

        return array(
            'category_ids' => trim((string) Tools::getValue('category_ids', '')),
            'include_subcategories' => (int) Tools::getValue('include_subcategories', 1),
            'id_feature' => (int) Tools::getValue('category_id_feature', 0),
            'id_feature_value' => (int) Tools::getValue('category_id_feature_value', 0),
            'custom_value' => trim((string) Tools::getValue('category_custom_value', '')),
            'conflict_mode' => $conflictMode,
            'product_filter' => $productFilter,
        );
    }

    protected function getAllowedCategoryConflictModes()
    {
        return array(self::CAT_CONFLICT_SKIP, self::CAT_CONFLICT_REPLACE);
    }

    protected function getAllowedCategoryProductFilters()
    {
        return array(self::CAT_FILTER_ALL, self::CAT_FILTER_ACTIVE, self::CAT_FILTER_ORDERABLE);
    }

    protected function parseCategoryIds($rawValue)
    {
        $rawValue = trim($this->normalizeDigits((string) $rawValue));
        if ($rawValue === '') {
            return array();
        }

        $parts = preg_split('/[\s,;،]+/u', $rawValue, -1, PREG_SPLIT_NO_EMPTY);
        $ids = array();
        foreach ($parts as $part) {
            if (preg_match('/^[0-9]+$/', trim($part))) {
                $ids[] = (int) $part;
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    protected function validateCategoryInput(array $values)
    {
        $errors = array();
        $categoryIds = $this->parseCategoryIds($values['category_ids']);
        $idFeature = (int) $values['id_feature'];
        $idFeatureValue = (int) $values['id_feature_value'];
        $customValue = trim((string) $values['custom_value']);

        if (empty($categoryIds)) {
            $errors[] = $this->l('Select at least one category.');
        }

        foreach ($categoryIds as $idCategory) {
            if (!$this->categoryExists($idCategory)) {
                $errors[] = sprintf($this->l('Category #%d does not exist.'), $idCategory);
            }
        }

        if ($idFeature <= 0 || !$this->featureExists($idFeature)) {
            $errors[] = $this->l('Select a valid feature.');
        }

        if ($idFeatureValue <= 0 && $customValue === '') {
            $errors[] = $this->l('Select an existing feature value or enter a custom value.');
        }

        if ($idFeatureValue > 0 && !$this->featureValueBelongsToFeature($idFeatureValue, $idFeature)) {
            $errors[] = $this->l('The selected feature value does not belong to the selected feature.');
        }

        if ($idFeatureValue > 0 && $customValue !== '') {
            $errors[] = $this->l('Use either an existing feature value or a custom value, not both.');
        }

        if (!in_array($values['conflict_mode'], $this->getAllowedCategoryConflictModes(), true)) {
            $errors[] = $this->l('Invalid conflict mode selected.');
        }

        if (!in_array($values['product_filter'], $this->getAllowedCategoryProductFilters(), true)) {
            $errors[] = $this->l('Invalid product filter selected.');
        }

        return array(
            'success' => empty($errors),
            'errors' => array_unique($errors),
            'category_ids' => $categoryIds,
            'include_subcategories' => (bool) $values['include_subcategories'],
            'id_feature' => $idFeature,
            'id_feature_value' => $idFeatureValue,
            'custom_value' => $customValue,
            'conflict_mode' => $values['conflict_mode'],
            'product_filter' => $values['product_filter'],
        );
    }

    protected function buildCategoryPreview(array $validation)
    {
        $products = $this->getProductsByCategories($validation['category_ids'], $validation['include_subcategories'], $validation['product_filter']);
        $rows = array();
        $alreadyHasFeature = 0;
        $willUpdate = 0;
        $willReplace = 0;
        $willSkip = 0;

        foreach ($products as $product) {
            $hasFeature = $this->productHasFeature((int) $product['id_product'], (int) $validation['id_feature']);
            $action = $this->l('Add');
            if ($hasFeature && $validation['conflict_mode'] === self::CAT_CONFLICT_SKIP) {
                $action = $this->l('Skip');
                $willSkip++;
            } elseif ($hasFeature && $validation['conflict_mode'] === self::CAT_CONFLICT_REPLACE) {
                $action = $this->l('Replace');
                $willReplace++;
                $willUpdate++;
            } else {
                $willUpdate++;
            }
            if ($hasFeature) {
                $alreadyHasFeature++;
            }
            $rows[] = array(
                'id_product' => (int) $product['id_product'],
                'name' => (string) $product['name'],
                'reference' => (string) $product['reference'],
                'has_feature' => $hasFeature,
                'action' => $action,
            );
        }

        $warnings = array();
        if ($validation['conflict_mode'] === self::CAT_CONFLICT_REPLACE) {
            $warnings[] = $this->l('Replace mode will remove the existing value of this feature from matching products before adding the selected value.');
        } else {
            $warnings[] = $this->l('Skip mode is safe: products that already have this feature will not be changed.');
        }
        if (empty($products)) {
            $warnings[] = $this->l('No products matched the selected categories and filters.');
        }

        return array(
            'warnings' => array_unique($warnings),
            'category_ids' => $validation['category_ids'],
            'category_names' => $this->getCategoryNames($validation['category_ids']),
            'feature_name' => $this->getFeatureName($validation['id_feature']),
            'value_name' => $validation['id_feature_value'] > 0 ? $this->getFeatureValueName($validation['id_feature_value']) : $validation['custom_value'],
            'total_products' => count($products),
            'already_has_feature' => $alreadyHasFeature,
            'will_update' => $willUpdate,
            'will_replace' => $willReplace,
            'will_skip' => $willSkip,
            'rows' => $rows,
        );
    }

    protected function processCategoryFeatureAddition(array $validation)
    {
        $errors = array();
        $warnings = array();
        $success = array();
        $products = $this->getProductsByCategories($validation['category_ids'], $validation['include_subcategories'], $validation['product_filter']);
        if (!empty($validation['selected_product_ids'])) {
            $products = $this->filterProductsBySelectedIds($products, $validation['selected_product_ids']);
        }
        $idFeatureValue = (int) $validation['id_feature_value'];

        if ($idFeatureValue <= 0 && $validation['custom_value'] !== '') {
            Db::getInstance()->execute('START TRANSACTION');
            try {
                $idFeatureValue = $this->createCustomFeatureValue($validation['id_feature'], $validation['custom_value']);
                Db::getInstance()->execute('COMMIT');
            } catch (Exception $e) {
                Db::getInstance()->execute('ROLLBACK');
                return array('errors' => array($e->getMessage()), 'warnings' => array(), 'success' => array());
            }
        }

        $updated = 0;
        $skipped = 0;
        foreach ($products as $product) {
            $idProduct = (int) $product['id_product'];
            Db::getInstance()->execute('START TRANSACTION');
            try {
                $hasFeature = $this->productHasFeature($idProduct, $validation['id_feature']);
                if ($hasFeature && $validation['conflict_mode'] === self::CAT_CONFLICT_SKIP) {
                    $skipped++;
                    Db::getInstance()->execute('COMMIT');
                    continue;
                }
                if ($hasFeature && $validation['conflict_mode'] === self::CAT_CONFLICT_REPLACE) {
                    if (!$this->deleteFeaturesByFeatureIds($idProduct, array((int) $validation['id_feature']))) {
                        throw new Exception($this->buildDbErrorMessage($this->l('Could not remove the existing feature value.')));
                    }
                }
                if (!$this->attachFeatureValueToProduct($idProduct, $validation['id_feature'], $idFeatureValue)) {
                    throw new Exception($this->buildDbErrorMessage($this->l('Could not attach the selected feature value.')));
                }
                Db::getInstance()->execute('COMMIT');
                $updated++;
            } catch (Exception $e) {
                Db::getInstance()->execute('ROLLBACK');
                $errors[] = sprintf($this->l('Product #%d was not updated. Error: %s'), $idProduct, $e->getMessage());
            }
        }

        if (empty($errors)) {
            $success[] = sprintf($this->l('Category feature operation completed. Updated products: %d. Skipped products: %d.'), $updated, $skipped);
        } else {
            $warnings[] = sprintf($this->l('Partial result: updated products: %d. Skipped products: %d.'), $updated, $skipped);
        }

        return array('errors' => $errors, 'warnings' => $warnings, 'success' => $success);
    }

    protected function createCustomFeatureValue($idFeature, $value)
    {
        $row = array('id_feature' => (int) $idFeature, 'custom' => 1);
        if (!Db::getInstance()->insert('feature_value', $row)) {
            throw new Exception($this->buildDbErrorMessage($this->l('Could not create the custom feature value.')));
        }
        $idFeatureValue = (int) Db::getInstance()->Insert_ID();
        if ($idFeatureValue <= 0) {
            throw new Exception($this->l('Could not read the new custom feature value ID.'));
        }

        $languages = Language::getLanguages(false);
        foreach ($languages as $language) {
            $langRow = array(
                'id_feature_value' => $idFeatureValue,
                'id_lang' => (int) $language['id_lang'],
                'value' => (string) $value,
            );
            if (!Db::getInstance()->insert('feature_value_lang', $langRow)) {
                throw new Exception($this->buildDbErrorMessage($this->l('Could not save the custom feature value translations.')));
            }
        }

        return $idFeatureValue;
    }

    protected function attachFeatureValueToProduct($idProduct, $idFeature, $idFeatureValue)
    {
        return (bool) Db::getInstance()->insert('feature_product', array(
            'id_feature' => (int) $idFeature,
            'id_product' => (int) $idProduct,
            'id_feature_value' => (int) $idFeatureValue,
        ), false, true, Db::INSERT_IGNORE);
    }

    protected function getProductsByCategories(array $categoryIds, $includeSubcategories, $productFilter)
    {
        $allCategoryIds = $categoryIds;
        if ($includeSubcategories) {
            foreach ($categoryIds as $idCategory) {
                $allCategoryIds = array_merge($allCategoryIds, $this->getChildCategoryIds($idCategory));
            }
        }
        $allCategoryIds = array_values(array_unique(array_map('intval', $allCategoryIds)));
        if (empty($allCategoryIds)) {
            return array();
        }

        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $shopJoin = '';
        $shopWhere = '';
        $activeSelect = 'p.`active`';
        $orderableSelect = 'p.`available_for_order`';
        if (Shop::isFeatureActive()) {
            $shopJoin = ' INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON (ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShop . ') ';
            $shopWhere = ' AND pl.`id_shop` = ' . $idShop;
            $activeSelect = 'ps.`active`';
            $orderableSelect = 'ps.`available_for_order`';
        }

        $where = array('cp.`id_category` IN (' . implode(',', $allCategoryIds) . ')');
        if ($productFilter === self::CAT_FILTER_ACTIVE) {
            $where[] = $activeSelect . ' = 1';
        } elseif ($productFilter === self::CAT_FILTER_ORDERABLE) {
            $where[] = $activeSelect . ' = 1';
            $where[] = $orderableSelect . ' = 1';
        }

        $rows = Db::getInstance()->executeS('
            SELECT DISTINCT p.`id_product`, p.`reference`, pl.`name`
            FROM `' . _DB_PREFIX_ . 'category_product` cp
            INNER JOIN `' . _DB_PREFIX_ . 'product` p ON (p.`id_product` = cp.`id_product`)
            ' . $shopJoin . '
            INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . $shopWhere . ')
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY p.`id_product` ASC'
        );

        return is_array($rows) ? $rows : array();
    }

    protected function getChildCategoryIds($idCategory)
    {
        $bounds = Db::getInstance()->getRow('
            SELECT `nleft`, `nright`
            FROM `' . _DB_PREFIX_ . 'category`
            WHERE `id_category` = ' . (int) $idCategory
        );
        if (!$bounds || !isset($bounds['nleft'], $bounds['nright'])) {
            return array();
        }

        $rows = Db::getInstance()->executeS('
            SELECT `id_category`
            FROM `' . _DB_PREFIX_ . 'category`
            WHERE `nleft` > ' . (int) $bounds['nleft'] . '
            AND `nright` < ' . (int) $bounds['nright']
        );
        if (!is_array($rows)) {
            return array();
        }

        $ids = array();
        foreach ($rows as $row) {
            $ids[] = (int) $row['id_category'];
        }
        return $ids;
    }

    protected function productHasFeature($idProduct, $idFeature)
    {
        return (bool) Db::getInstance()->getValue('
            SELECT `id_feature`
            FROM `' . _DB_PREFIX_ . 'feature_product`
            WHERE `id_product` = ' . (int) $idProduct . '
            AND `id_feature` = ' . (int) $idFeature
        );
    }

    protected function categoryExists($idCategory)
    {
        return (bool) Db::getInstance()->getValue('
            SELECT `id_category`
            FROM `' . _DB_PREFIX_ . 'category`
            WHERE `id_category` = ' . (int) $idCategory
        );
    }

    protected function featureExists($idFeature)
    {
        return (bool) Db::getInstance()->getValue('
            SELECT `id_feature`
            FROM `' . _DB_PREFIX_ . 'feature`
            WHERE `id_feature` = ' . (int) $idFeature
        );
    }

    protected function featureValueBelongsToFeature($idFeatureValue, $idFeature)
    {
        return (bool) Db::getInstance()->getValue('
            SELECT `id_feature_value`
            FROM `' . _DB_PREFIX_ . 'feature_value`
            WHERE `id_feature_value` = ' . (int) $idFeatureValue . '
            AND `id_feature` = ' . (int) $idFeature
        );
    }

    protected function getFeatureOptions()
    {
        $idLang = (int) $this->context->language->id;
        $rows = Db::getInstance()->executeS('
            SELECT f.`id_feature`, fl.`name`
            FROM `' . _DB_PREFIX_ . 'feature` f
            INNER JOIN `' . _DB_PREFIX_ . 'feature_lang` fl ON (fl.`id_feature` = f.`id_feature` AND fl.`id_lang` = ' . $idLang . ')
            ORDER BY fl.`name` ASC'
        );
        return is_array($rows) ? $rows : array();
    }

    protected function getFeatureValueOptions()
    {
        $idLang = (int) $this->context->language->id;
        $rows = Db::getInstance()->executeS('
            SELECT fv.`id_feature_value`, fv.`id_feature`, fvl.`value`, fl.`name` AS feature_name
            FROM `' . _DB_PREFIX_ . 'feature_value` fv
            INNER JOIN `' . _DB_PREFIX_ . 'feature_value_lang` fvl ON (fvl.`id_feature_value` = fv.`id_feature_value` AND fvl.`id_lang` = ' . $idLang . ')
            LEFT JOIN `' . _DB_PREFIX_ . 'feature_lang` fl ON (fl.`id_feature` = fv.`id_feature` AND fl.`id_lang` = ' . $idLang . ')
            ORDER BY fl.`name` ASC, fvl.`value` ASC'
        );
        return is_array($rows) ? $rows : array();
    }

    protected function getFeatureName($idFeature)
    {
        $name = Db::getInstance()->getValue('
            SELECT `name`
            FROM `' . _DB_PREFIX_ . 'feature_lang`
            WHERE `id_feature` = ' . (int) $idFeature . '
            AND `id_lang` = ' . (int) $this->context->language->id
        );
        return $name ? $name : sprintf($this->l('Feature #%d'), (int) $idFeature);
    }

    protected function getFeatureValueName($idFeatureValue)
    {
        $name = Db::getInstance()->getValue('
            SELECT `value`
            FROM `' . _DB_PREFIX_ . 'feature_value_lang`
            WHERE `id_feature_value` = ' . (int) $idFeatureValue . '
            AND `id_lang` = ' . (int) $this->context->language->id
        );
        return $name ? $name : sprintf($this->l('Feature value #%d'), (int) $idFeatureValue);
    }

    protected function getCategoryNames(array $categoryIds)
    {
        $names = array();
        foreach ($categoryIds as $idCategory) {
            $names[] = '#' . (int) $idCategory . ' - ' . $this->getCategoryName($idCategory);
        }
        return $names;
    }

    protected function getCategoryName($idCategory)
    {
        $shopRestriction = '';
        if (Shop::isFeatureActive()) {
            $shopRestriction = ' AND `id_shop` = ' . (int) $this->context->shop->id;
        }
        $name = Db::getInstance()->getValue('
            SELECT `name`
            FROM `' . _DB_PREFIX_ . 'category_lang`
            WHERE `id_category` = ' . (int) $idCategory . '
            AND `id_lang` = ' . (int) $this->context->language->id .
            $shopRestriction
        );
        return $name ? $name : sprintf($this->l('Category #%d'), (int) $idCategory);
    }

    protected function getSelectedCategoriesData(array $ids)
    {
        $categories = array();
        foreach ($ids as $idCategory) {
            if ($this->categoryExists($idCategory)) {
                $categories[] = array('id_category' => (int) $idCategory, 'name' => $this->getCategoryName($idCategory));
            }
        }
        return $categories;
    }

    protected function ajaxSearchCategories()
    {
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->context || !$this->context->employee || !$this->context->employee->id) {
            die(json_encode(array('categories' => array())));
        }
        $query = trim((string) Tools::getValue('q', ''));
        if (Tools::strlen($query) < 2) {
            die(json_encode(array('categories' => array())));
        }
        die(json_encode(array('categories' => $this->searchCategories($query))));
    }

    protected function searchCategories($query)
    {
        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $querySql = pSQL($query);
        $where = array('cl.`name` LIKE \'%' . $querySql . '%\'');
        if (preg_match('/^[0-9]+$/', $query)) {
            $where[] = 'c.`id_category` = ' . (int) $query;
        }
        $shopWhere = Shop::isFeatureActive() ? ' AND cl.`id_shop` = ' . $idShop : '';
        $rows = Db::getInstance()->executeS('
            SELECT c.`id_category`, cl.`name`
            FROM `' . _DB_PREFIX_ . 'category` c
            INNER JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON (cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang . $shopWhere . ')
            WHERE (' . implode(' OR ', $where) . ')
            ORDER BY c.`id_category` ASC
            LIMIT 20'
        );
        if (!is_array($rows)) {
            return array();
        }
        $categories = array();
        foreach ($rows as $row) {
            $categories[] = array('id_category' => (int) $row['id_category'], 'name' => (string) $row['name']);
        }
        return $categories;
    }


    protected function getSubmittedBrandValues()
    {
        $conflictMode = (string) Tools::getValue('brand_conflict_mode', self::CAT_CONFLICT_SKIP);
        if (!in_array($conflictMode, $this->getAllowedCategoryConflictModes(), true)) {
            $conflictMode = self::CAT_CONFLICT_SKIP;
        }

        $productFilter = (string) Tools::getValue('brand_product_filter', self::CAT_FILTER_ALL);
        if (!in_array($productFilter, $this->getAllowedCategoryProductFilters(), true)) {
            $productFilter = self::CAT_FILTER_ALL;
        }

        return array(
            'manufacturer_ids' => trim((string) Tools::getValue('manufacturer_ids', '')),
            'id_feature' => (int) Tools::getValue('brand_id_feature', 0),
            'id_feature_value' => (int) Tools::getValue('brand_id_feature_value', 0),
            'custom_value' => trim((string) Tools::getValue('brand_custom_value', '')),
            'conflict_mode' => $conflictMode,
            'product_filter' => $productFilter,
        );
    }

    protected function parseManufacturerIds($rawValue)
    {
        $rawValue = trim($this->normalizeDigits((string) $rawValue));
        if ($rawValue === '') {
            return array();
        }

        $parts = preg_split('/[\s,;،]+/u', $rawValue, -1, PREG_SPLIT_NO_EMPTY);
        $ids = array();
        foreach ($parts as $part) {
            if (preg_match('/^[0-9]+$/', trim($part))) {
                $ids[] = (int) $part;
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }

    protected function validateBrandInput(array $values)
    {
        $errors = array();
        $manufacturerIds = $this->parseManufacturerIds($values['manufacturer_ids']);
        $idFeature = (int) $values['id_feature'];
        $idFeatureValue = (int) $values['id_feature_value'];
        $customValue = trim((string) $values['custom_value']);

        if (empty($manufacturerIds)) {
            $errors[] = $this->l('Select at least one brand.');
        }

        foreach ($manufacturerIds as $idManufacturer) {
            if (!$this->manufacturerExists($idManufacturer)) {
                $errors[] = sprintf($this->l('Brand #%d does not exist.'), $idManufacturer);
            }
        }

        if ($idFeature <= 0 || !$this->featureExists($idFeature)) {
            $errors[] = $this->l('Select a valid feature.');
        }

        if ($idFeatureValue <= 0 && $customValue === '') {
            $errors[] = $this->l('Select an existing feature value or enter a custom value.');
        }

        if ($idFeatureValue > 0 && !$this->featureValueBelongsToFeature($idFeatureValue, $idFeature)) {
            $errors[] = $this->l('The selected feature value does not belong to the selected feature.');
        }

        if ($idFeatureValue > 0 && $customValue !== '') {
            $errors[] = $this->l('Use either an existing feature value or a custom value, not both.');
        }

        if (!in_array($values['conflict_mode'], $this->getAllowedCategoryConflictModes(), true)) {
            $errors[] = $this->l('Invalid conflict mode selected.');
        }

        if (!in_array($values['product_filter'], $this->getAllowedCategoryProductFilters(), true)) {
            $errors[] = $this->l('Invalid product filter selected.');
        }

        return array(
            'success' => empty($errors),
            'errors' => array_unique($errors),
            'manufacturer_ids' => $manufacturerIds,
            'id_feature' => $idFeature,
            'id_feature_value' => $idFeatureValue,
            'custom_value' => $customValue,
            'conflict_mode' => $values['conflict_mode'],
            'product_filter' => $values['product_filter'],
        );
    }

    protected function buildBrandPreview(array $validation)
    {
        $products = $this->getProductsByManufacturers($validation['manufacturer_ids'], $validation['product_filter']);
        $rows = array();
        $alreadyHasFeature = 0;
        $willUpdate = 0;
        $willReplace = 0;
        $willSkip = 0;

        foreach ($products as $product) {
            $hasFeature = $this->productHasFeature((int) $product['id_product'], (int) $validation['id_feature']);
            $action = $this->l('Add');
            if ($hasFeature && $validation['conflict_mode'] === self::CAT_CONFLICT_SKIP) {
                $action = $this->l('Skip');
                $willSkip++;
            } elseif ($hasFeature && $validation['conflict_mode'] === self::CAT_CONFLICT_REPLACE) {
                $action = $this->l('Replace');
                $willReplace++;
                $willUpdate++;
            } else {
                $willUpdate++;
            }
            if ($hasFeature) {
                $alreadyHasFeature++;
            }
            $rows[] = array(
                'id_product' => (int) $product['id_product'],
                'name' => (string) $product['name'],
                'reference' => (string) $product['reference'],
                'manufacturer_name' => (string) $product['manufacturer_name'],
                'has_feature' => $hasFeature,
                'action' => $action,
            );
        }

        $warnings = array();
        if ($validation['conflict_mode'] === self::CAT_CONFLICT_REPLACE) {
            $warnings[] = $this->l('Replace mode will remove the existing value of this feature from matching brand products before adding the selected value.');
        } else {
            $warnings[] = $this->l('Skip mode is safe: products that already have this feature will not be changed.');
        }
        if (empty($products)) {
            $warnings[] = $this->l('No products matched the selected brand and filters.');
        }

        return array(
            'warnings' => $warnings,
            'manufacturer_names' => $this->getManufacturerNames($validation['manufacturer_ids']),
            'feature_name' => $this->getFeatureName($validation['id_feature']),
            'value_name' => $validation['id_feature_value'] > 0 ? $this->getFeatureValueName($validation['id_feature_value']) : $validation['custom_value'],
            'total_products' => count($products),
            'already_has_feature' => $alreadyHasFeature,
            'will_update' => $willUpdate,
            'will_replace' => $willReplace,
            'will_skip' => $willSkip,
            'rows' => $rows,
        );
    }

    protected function processBrandFeatureAddition(array $validation)
    {
        $errors = array();
        $warnings = array();
        $success = array();
        $products = $this->getProductsByManufacturers($validation['manufacturer_ids'], $validation['product_filter']);
        if (!empty($validation['selected_product_ids'])) {
            $products = $this->filterProductsBySelectedIds($products, $validation['selected_product_ids']);
        }
        $idFeatureValue = (int) $validation['id_feature_value'];

        if ($idFeatureValue <= 0 && $validation['custom_value'] !== '') {
            Db::getInstance()->execute('START TRANSACTION');
            try {
                $idFeatureValue = $this->createCustomFeatureValue($validation['id_feature'], $validation['custom_value']);
                Db::getInstance()->execute('COMMIT');
            } catch (Exception $e) {
                Db::getInstance()->execute('ROLLBACK');
                return array('errors' => array($e->getMessage()), 'warnings' => array(), 'success' => array());
            }
        }

        $updated = 0;
        $skipped = 0;
        foreach ($products as $product) {
            $idProduct = (int) $product['id_product'];
            Db::getInstance()->execute('START TRANSACTION');
            try {
                $hasFeature = $this->productHasFeature($idProduct, $validation['id_feature']);
                if ($hasFeature && $validation['conflict_mode'] === self::CAT_CONFLICT_SKIP) {
                    $skipped++;
                    Db::getInstance()->execute('COMMIT');
                    continue;
                }
                if ($hasFeature && $validation['conflict_mode'] === self::CAT_CONFLICT_REPLACE) {
                    if (!$this->deleteFeaturesByFeatureIds($idProduct, array((int) $validation['id_feature']))) {
                        throw new Exception($this->buildDbErrorMessage($this->l('Could not remove the existing feature value.')));
                    }
                }
                if (!$this->attachFeatureValueToProduct($idProduct, $validation['id_feature'], $idFeatureValue)) {
                    throw new Exception($this->buildDbErrorMessage($this->l('Could not attach the selected feature value.')));
                }
                Db::getInstance()->execute('COMMIT');
                $updated++;
            } catch (Exception $e) {
                Db::getInstance()->execute('ROLLBACK');
                $errors[] = sprintf($this->l('Product #%d was not updated. Error: %s'), $idProduct, $e->getMessage());
            }
        }

        if (empty($errors)) {
            $success[] = sprintf($this->l('Brand feature operation completed. Updated products: %d. Skipped products: %d.'), $updated, $skipped);
        } else {
            $warnings[] = sprintf($this->l('Partial result: updated products: %d. Skipped products: %d.'), $updated, $skipped);
        }

        return array('errors' => $errors, 'warnings' => $warnings, 'success' => $success);
    }

    protected function getProductsByManufacturers(array $manufacturerIds, $productFilter)
    {
        $manufacturerIds = array_values(array_unique(array_map('intval', $manufacturerIds)));
        if (empty($manufacturerIds)) {
            return array();
        }

        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $shopJoin = '';
        $shopWhere = '';
        $activeSelect = 'p.`active`';
        $orderableSelect = 'p.`available_for_order`';
        if (Shop::isFeatureActive()) {
            $shopJoin = ' INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON (ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShop . ') ';
            $shopWhere = ' AND pl.`id_shop` = ' . $idShop;
            $activeSelect = 'ps.`active`';
            $orderableSelect = 'ps.`available_for_order`';
        }

        $where = array('p.`id_manufacturer` IN (' . implode(',', $manufacturerIds) . ')');
        if ($productFilter === self::CAT_FILTER_ACTIVE) {
            $where[] = $activeSelect . ' = 1';
        } elseif ($productFilter === self::CAT_FILTER_ORDERABLE) {
            $where[] = $activeSelect . ' = 1';
            $where[] = $orderableSelect . ' = 1';
        }

        $rows = Db::getInstance()->executeS('
            SELECT DISTINCT p.`id_product`, p.`reference`, pl.`name`, m.`name` AS manufacturer_name
            FROM `' . _DB_PREFIX_ . 'product` p
            INNER JOIN `' . _DB_PREFIX_ . 'manufacturer` m ON (m.`id_manufacturer` = p.`id_manufacturer`)
            ' . $shopJoin . '
            INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . $shopWhere . ')
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY m.`name` ASC, p.`id_product` ASC'
        );

        return is_array($rows) ? $rows : array();
    }

    protected function manufacturerExists($idManufacturer)
    {
        return (bool) Db::getInstance()->getValue('
            SELECT `id_manufacturer`
            FROM `' . _DB_PREFIX_ . 'manufacturer`
            WHERE `id_manufacturer` = ' . (int) $idManufacturer
        );
    }

    protected function getManufacturerName($idManufacturer)
    {
        $name = Db::getInstance()->getValue('
            SELECT `name`
            FROM `' . _DB_PREFIX_ . 'manufacturer`
            WHERE `id_manufacturer` = ' . (int) $idManufacturer
        );
        return $name ? $name : sprintf($this->l('Brand #%d'), (int) $idManufacturer);
    }

    protected function getManufacturerNames(array $manufacturerIds)
    {
        $names = array();
        foreach ($manufacturerIds as $idManufacturer) {
            $names[] = '#' . (int) $idManufacturer . ' - ' . $this->getManufacturerName($idManufacturer);
        }
        return $names;
    }

    protected function getSelectedManufacturersData(array $ids)
    {
        $manufacturers = array();
        foreach ($ids as $idManufacturer) {
            if ($this->manufacturerExists($idManufacturer)) {
                $manufacturers[] = array('id_manufacturer' => (int) $idManufacturer, 'name' => $this->getManufacturerName($idManufacturer));
            }
        }
        return $manufacturers;
    }

    protected function ajaxSearchManufacturers()
    {
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->context || !$this->context->employee || !$this->context->employee->id) {
            die(json_encode(array('manufacturers' => array())));
        }
        $query = trim((string) Tools::getValue('q', ''));
        if (Tools::strlen($query) < 2) {
            die(json_encode(array('manufacturers' => array())));
        }
        die(json_encode(array('manufacturers' => $this->searchManufacturers($query))));
    }

    protected function searchManufacturers($query)
    {
        $querySql = pSQL($query);
        $where = array('m.`name` LIKE \'%' . $querySql . '%\'');
        if (preg_match('/^[0-9]+$/', $query)) {
            $where[] = 'm.`id_manufacturer` = ' . (int) $query;
        }
        $rows = Db::getInstance()->executeS('
            SELECT m.`id_manufacturer`, m.`name`
            FROM `' . _DB_PREFIX_ . 'manufacturer` m
            WHERE (' . implode(' OR ', $where) . ')
            ORDER BY m.`name` ASC
            LIMIT 20'
        );
        if (!is_array($rows)) {
            return array();
        }
        $manufacturers = array();
        foreach ($rows as $row) {
            $manufacturers[] = array('id_manufacturer' => (int) $row['id_manufacturer'], 'name' => (string) $row['name']);
        }
        return $manufacturers;
    }

    protected function renderBrandFeatureForm(array $values, $preview)
    {
        $action = $this->getModuleConfigureUrl();
        $ajaxUrl = $action . '&ajax=1&action=searchManufacturers';
        if (is_array($preview)) {
            return $this->renderBrandReviewForm($values, $preview, $action);
        }
        $selectedManufacturers = $this->getSelectedManufacturersData($this->parseManufacturerIds($values['manufacturer_ids']));
        $features = $this->getFeatureOptions();
        $featureValues = $this->getFeatureValueOptions();

        $html = '<div class="panel ssbdf-panel ssbdf-brand-panel">';
        $html .= '<div class="panel-heading"><i class="icon-briefcase"></i> ' . $this->escape($this->l('Add feature to brand products')) . '</div>';
        $html .= '<form method="post" action="' . $this->escape($action) . '" class="form-horizontal" id="ssbdf-brand-form">';
        $html .= '<div class="alert alert-info"><strong>' . $this->escape($this->l('Bulk workflow:')) . '</strong> ' . $this->escape($this->l('Select brands, choose one feature value, preview affected products, then apply after confirmation.')) . '</div>';

        $html .= '<div class="ssbdf-grid">';
        $html .= '<div class="ssbdf-card ssbdf-search-card"><label>' . $this->escape($this->l('Brands')) . '</label>';
        $html .= '<div class="ssbdf-search-wrap"><input type="text" id="ssbdf-brand-search" class="form-control" autocomplete="off" placeholder="' . $this->escape($this->l('Search brand by name or ID')) . '" /><div id="ssbdf-brand-results" class="ssbdf-results"></div></div>';
        $html .= '<input type="hidden" name="manufacturer_ids" id="ssbdf-brand-ids" value="' . $this->escape($values['manufacturer_ids']) . '" />';
        $html .= '<div id="ssbdf-brand-selected" class="ssbdf-selected ssbdf-selected-list">';
        if (!empty($selectedManufacturers)) {
            foreach ($selectedManufacturers as $manufacturer) {
                $html .= $this->renderSelectedManufacturer($manufacturer);
            }
        } else {
            $html .= '<span class="ssbdf-empty">' . $this->escape($this->l('No brand selected.')) . '</span>';
        }
        $html .= '</div></div>';

        $html .= '<div class="ssbdf-card"><label>' . $this->escape($this->l('Feature and value')) . '</label>';
        $html .= '<select name="brand_id_feature" id="ssbdf-brand-feature" class="form-control"><option value="0">' . $this->escape($this->l('Select feature')) . '</option>';
        foreach ($features as $feature) {
            $selected = (int) $values['id_feature'] === (int) $feature['id_feature'] ? ' selected="selected"' : '';
            $html .= '<option value="' . (int) $feature['id_feature'] . '"' . $selected . '>' . $this->escape($feature['name']) . ' (#' . (int) $feature['id_feature'] . ')</option>';
        }
        $html .= '</select>';
        $html .= '<select name="brand_id_feature_value" id="ssbdf-brand-feature-value" class="form-control ssbdf-spaced"><option value="0">' . $this->escape($this->l('Select a feature first')) . '</option></select>';
        $html .= '<input type="text" name="brand_custom_value" id="ssbdf-brand-custom-value" class="form-control ssbdf-spaced" value="' . $this->escape($values['custom_value']) . '" placeholder="' . $this->escape($this->l('Or enter custom value')) . '" />';
        $html .= '<p class="help-block">' . $this->escape($this->l('Choose one existing value or enter one custom value. Existing values are filtered after selecting the feature.')) . '</p>';
        $html .= '</div></div>';

        $html .= '<div class="ssbdf-modes ssbdf-brand-modes">';
        foreach ($this->getCategoryConflictOptions() as $mode => $option) {
            $checked = $values['conflict_mode'] === $mode ? ' checked="checked"' : '';
            $html .= '<label class="ssbdf-mode"><input type="radio" name="brand_conflict_mode" value="' . $this->escape($mode) . '"' . $checked . ' />';
            $html .= '<span class="ssbdf-mode-title">' . $this->escape($option['title']) . '</span><span class="ssbdf-mode-desc">' . $this->escape($option['desc']) . '</span></label>';
        }
        foreach ($this->getCategoryProductFilterOptions() as $filter => $option) {
            $checked = $values['product_filter'] === $filter ? ' checked="checked"' : '';
            $html .= '<label class="ssbdf-mode"><input type="radio" name="brand_product_filter" value="' . $this->escape($filter) . '"' . $checked . ' />';
            $html .= '<span class="ssbdf-mode-title">' . $this->escape($option['title']) . '</span><span class="ssbdf-mode-desc">' . $this->escape($option['desc']) . '</span></label>';
        }
        $html .= '</div>';

        $html .= '<div class="ssbdf-actions"><button type="submit" name="submitSsbduplicatefeaturesBrandPreview" class="btn btn-default"><i class="icon-search"></i> ' . $this->escape($this->l('Preview brand changes')) . '</button></div>';
        if (is_array($preview)) {
            $html .= $this->renderBrandPreview($preview, $values);
        }
        $html .= '</form></div>';
        $html .= $this->renderBrandSearchScript($ajaxUrl, $selectedManufacturers, $featureValues, (int) $values['id_feature_value']);
        return $html;
    }

    protected function renderSelectedManufacturer(array $manufacturer)
    {
        return '<div class="ssbdf-selected-product" data-id-manufacturer="' . (int) $manufacturer['id_manufacturer'] . '"><div class="ssbdf-selected-main"><strong>#' . (int) $manufacturer['id_manufacturer'] . '</strong> ' . $this->escape($manufacturer['name']) . '</div><button type="button" class="btn btn-default btn-xs ssbdf-remove-brand" data-id-manufacturer="' . (int) $manufacturer['id_manufacturer'] . '"><i class="icon-remove"></i></button></div>';
    }

    protected function renderBrandPreview(array $preview, array $values)
    {
        $html = '<div class="ssbdf-preview"><h3><i class="icon-list"></i> ' . $this->escape($this->l('Brand preview')) . '</h3>';
        $html .= '<div class="alert alert-info">' . sprintf($this->escape($this->l('Brands: %s. Feature: %s. Value: %s. Matched products: %d. Will update: %d. Will skip: %d.')),
            $this->escape(implode(', ', $preview['manufacturer_names'])), $this->escape($preview['feature_name']), $this->escape($preview['value_name']), (int) $preview['total_products'], (int) $preview['will_update'], (int) $preview['will_skip']) . '</div>';
        $html .= '<div class="ssbdf-preview-toolbar"><label><input type="checkbox" class="ssbdf-select-all-products" data-target="brand_selected_product_ids[]" checked="checked" /> ' . $this->escape($this->l('Select all updatable products')) . '</label></div>';
        $html .= '<div class="table-responsive"><table class="table ssbdf-table"><thead><tr><th class="ssbdf-col-check">' . $this->escape($this->l('Apply')) . '</th><th>' . $this->escape($this->l('Product')) . '</th><th>' . $this->escape($this->l('Brand')) . '</th><th>' . $this->escape($this->l('Reference')) . '</th><th>' . $this->escape($this->l('Has feature')) . '</th><th>' . $this->escape($this->l('Action')) . '</th></tr></thead><tbody>';
        $limit = 1000000;
        $count = 0;
        foreach ($preview['rows'] as $row) {
            if ($count >= $limit) {
                break;
            }
            $canApply = $row['action'] !== $this->l('Skip');
            $checkbox = $canApply ? '<input type="checkbox" class="ssbdf-product-apply-checkbox" name="brand_selected_product_ids[]" value="' . (int) $row['id_product'] . '" checked="checked" />' : '<span class="text-muted">—</span>';
            $html .= '<tr><td class="ssbdf-col-check">' . $checkbox . '</td><td><strong>#' . (int) $row['id_product'] . '</strong> - ' . $this->escape($row['name']) . '</td><td>' . $this->escape($row['manufacturer_name']) . '</td><td>' . $this->escape($row['reference']) . '</td><td>' . ($row['has_feature'] ? $this->escape($this->l('Yes')) : $this->escape($this->l('No'))) . '</td><td>' . $this->escape($row['action']) . '</td></tr>';
            $count++;
        }
        if (count($preview['rows']) > $limit) {
            $html .= '<tr><td colspan="6">' . sprintf($this->escape($this->l('Showing first %d products only.')), $limit) . '</td></tr>';
        }
        $html .= '</tbody></table></div>';
        $html .= $this->renderProductSelectionScript();
        $html .= '<div class="alert alert-warning ssbdf-confirm-box"><label><input type="checkbox" name="confirm_brand_apply" value="1" /> ' . $this->escape($this->l('I reviewed the brand preview and warnings. Apply these changes now.')) . '</label></div>';
        foreach ($values as $key => $value) {
            $fieldName = $key;
            if ($key === 'id_feature') {
                $fieldName = 'brand_id_feature';
            } elseif ($key === 'id_feature_value') {
                $fieldName = 'brand_id_feature_value';
            } elseif ($key === 'custom_value') {
                $fieldName = 'brand_custom_value';
            } elseif ($key === 'conflict_mode') {
                $fieldName = 'brand_conflict_mode';
            } elseif ($key === 'product_filter') {
                $fieldName = 'brand_product_filter';
            }
            $html .= '<input type="hidden" name="' . $this->escape($fieldName) . '" value="' . $this->escape($value) . '" />';
        }
        $html .= '<div class="ssbdf-actions"><button type="submit" name="submitSsbduplicatefeaturesBrandApply" class="btn btn-primary"><i class="icon-check"></i> ' . $this->escape($this->l('Apply brand changes')) . '</button></div></div>';
        return $html;
    }

    protected function renderBrandSearchScript($ajaxUrl, array $selectedManufacturers, array $featureValues, $selectedFeatureValue)
    {
        return '<script type="text/javascript">
            (function($) {
                if (!$) { return; }
                var ajaxUrl = ' . json_encode($ajaxUrl) . ';
                var brands = ' . json_encode(array_values($selectedManufacturers)) . ';
                var featureValues = ' . json_encode(array_values($featureValues)) . ';
                var selectedFeatureValue = ' . (int) $selectedFeatureValue . ';
                var textNoResults = ' . json_encode($this->l('No brand found.')) . ';
                var textSearching = ' . json_encode($this->l('Searching...')) . ';
                var textNoBrand = ' . json_encode($this->l('No brand selected.')) . ';
                var textSelectValue = ' . json_encode($this->l('Select existing value')) . ';
                var textSelectFeatureFirst = ' . json_encode($this->l('Select a feature first')) . ';
                var textNoValueForFeature = ' . json_encode($this->l('No existing value is available for this feature. You can enter a custom value.')) . ';
                var timer = null;
                function escapeHtml(value) { return String(value || "").replace(/[&<>\"\"]/g, function(chr) { return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[chr]; }); }
                function renderBrands() {
                    var html = "";
                    if (!brands.length) { html = "<span class=\"ssbdf-empty\">" + escapeHtml(textNoBrand) + "</span>"; }
                    $.each(brands, function(_, brand) {
                        html += "<div class=\"ssbdf-selected-product\" data-id-manufacturer=\"" + parseInt(brand.id_manufacturer,10) + "\"><div class=\"ssbdf-selected-main\"><strong>#" + parseInt(brand.id_manufacturer,10) + "</strong> " + escapeHtml(brand.name || "") + "</div><button type=\"button\" class=\"btn btn-default btn-xs ssbdf-remove-brand\" data-id-manufacturer=\"" + parseInt(brand.id_manufacturer,10) + "\"><i class=\"icon-remove\"></i></button></div>";
                    });
                    $("#ssbdf-brand-selected").html(html);
                    $("#ssbdf-brand-ids").val($.map(brands, function(brand) { return parseInt(brand.id_manufacturer,10); }).join(","));
                }
                function renderResults(items) {
                    if (!items || !items.length) { $("#ssbdf-brand-results").html("<div class=\"ssbdf-result-empty\">" + escapeHtml(textNoResults) + "</div>").show(); return; }
                    var html = "";
                    $.each(items, function(_, brand) { html += "<button type=\"button\" class=\"ssbdf-brand-result ssbdf-result\" data-id=\"" + parseInt(brand.id_manufacturer,10) + "\" data-name=\"" + escapeHtml(brand.name || "") + "\">#" + parseInt(brand.id_manufacturer,10) + " - " + escapeHtml(brand.name || "") + "</button>"; });
                    $("#ssbdf-brand-results").html(html).show();
                }
                $(document).on("keyup", "#ssbdf-brand-search", function() {
                    var q = $.trim($(this).val() || "");
                    clearTimeout(timer);
                    if (q.length < 2) { $("#ssbdf-brand-results").hide().empty(); return; }
                    timer = setTimeout(function() {
                        $("#ssbdf-brand-results").html("<div class=\"ssbdf-result-empty\">" + escapeHtml(textSearching) + "</div>").show();
                        $.ajax({url: ajaxUrl, method: "POST", dataType: "json", data: {q:q}, success: function(res){ renderResults(res && res.manufacturers ? res.manufacturers : []); }, error: function(){ renderResults([]); }});
                    }, 250);
                });
                $(document).on("click", ".ssbdf-brand-result", function() {
                    var id = parseInt($(this).data("id"), 10);
                    var found = false;
                    $.each(brands, function(_, brand) { if (parseInt(brand.id_manufacturer,10) === id) { found = true; } });
                    if (!found) { brands.push({id_manufacturer:id, name:$(this).data("name") || ""}); }
                    $("#ssbdf-brand-search").val("");
                    $("#ssbdf-brand-results").hide().empty();
                    renderBrands();
                });
                $(document).on("click", ".ssbdf-remove-brand", function() {
                    var id = parseInt($(this).data("id-manufacturer"), 10);
                    brands = $.grep(brands, function(brand) { return parseInt(brand.id_manufacturer,10) !== id; });
                    renderBrands();
                });
                function renderFeatureValues() {
                    var select = $("#ssbdf-brand-feature-value");
                    var idFeature = parseInt($("#ssbdf-brand-feature").val(), 10) || 0;
                    var current = parseInt(select.val(), 10) || selectedFeatureValue || 0;
                    var html = "<option value=\"0\">" + escapeHtml(idFeature > 0 ? textSelectValue : textSelectFeatureFirst) + "</option>";
                    var count = 0;
                    if (idFeature > 0) {
                        $.each(featureValues, function(_, value) {
                            if ((parseInt(value.id_feature, 10) || 0) === idFeature) {
                                count++;
                                var idValue = parseInt(value.id_feature_value, 10) || 0;
                                var label = (value.value || "") + " (#" + idValue + ")";
                                html += "<option value=\"" + idValue + "\"" + (idValue === current ? " selected=\"selected\"" : "") + ">" + escapeHtml(label) + "</option>";
                            }
                        });
                    }
                    select.html(html);
                    if (idFeature > 0 && count === 0) {
                        select.append("<option value=\"0\" disabled=\"disabled\">" + escapeHtml(textNoValueForFeature) + "</option>");
                    }
                    if (parseInt(select.val(), 10) > 0) {
                        $("#ssbdf-brand-custom-value").val("");
                    }
                    selectedFeatureValue = parseInt(select.val(), 10) || 0;
                }
                $(document).on("change", "#ssbdf-brand-feature", function() { selectedFeatureValue = 0; renderFeatureValues(); });
                $(document).on("input", "#ssbdf-brand-custom-value", function() { if ($.trim($(this).val() || "") !== "") { selectedFeatureValue = 0; $("#ssbdf-brand-feature-value").val("0"); } });
                $(document).on("change", "#ssbdf-brand-feature-value", function() { selectedFeatureValue = parseInt($(this).val(),10) || 0; if (selectedFeatureValue > 0) { $("#ssbdf-brand-custom-value").val(""); } });
                renderBrands();
                renderFeatureValues();
            })(window.jQuery);
        </script>';
    }

    protected function renderCategoryFeatureForm(array $values, $preview)
    {
        $action = $this->getModuleConfigureUrl();
        $ajaxUrl = $action . '&ajax=1&action=searchCategories';
        if (is_array($preview)) {
            return $this->renderCategoryReviewForm($values, $preview, $action);
        }
        $selectedCategoryIds = $this->parseCategoryIds($values['category_ids']);
        $selectedCategories = $this->getSelectedCategoriesData($selectedCategoryIds);
        $features = $this->getFeatureOptions();
        $featureValues = $this->getFeatureValueOptions();

        $html = '<div class="panel ssbdf-panel ssbdf-category-panel">';
        $html .= '<div class="panel-heading"><i class="icon-tags"></i> ' . $this->escape($this->l('Add feature to category products')) . '</div>';
        $html .= '<form method="post" action="' . $this->escape($action) . '" class="form-horizontal" id="ssbdf-category-form">';
        $html .= '<div class="alert alert-info"><strong>' . $this->escape($this->l('Bulk workflow:')) . '</strong> ' . $this->escape($this->l('Select categories, choose one feature value, preview affected products, then apply after confirmation.')) . '</div>';

        $html .= '<div class="ssbdf-grid">';
        $html .= '<div class="ssbdf-card ssbdf-search-card"><label>' . $this->escape($this->l('Categories')) . '</label>';
        $html .= '<p class="help-block">' . $this->escape($this->l('Select one or more categories from the tree.')) . '</p>';
        $html .= '<input type="hidden" name="category_ids" id="ssbdf-category-ids" value="' . $this->escape(implode(',', $selectedCategoryIds)) . '" />';
        $html .= $this->renderCategoryTree($selectedCategoryIds);
        $html .= '<div id="ssbdf-category-selected" class="ssbdf-selected ssbdf-selected-list">';
        if (!empty($selectedCategories)) {
            foreach ($selectedCategories as $category) {
                $html .= $this->renderSelectedCategory($category);
            }
        } else {
            $html .= '<span class="ssbdf-empty">' . $this->escape($this->l('No category selected.')) . '</span>';
        }
        $html .= '</div>';
        $html .= '<label class="ssbdf-check"><input type="checkbox" name="include_subcategories" value="1"' . ((int) $values['include_subcategories'] ? ' checked="checked"' : '') . ' /> ' . $this->escape($this->l('Include subcategories')) . '</label>';
        $html .= '</div>';

        $html .= '<div class="ssbdf-card"><label>' . $this->escape($this->l('Feature and value')) . '</label>';
        $html .= '<select name="category_id_feature" id="ssbdf-category-feature" class="form-control"><option value="0">' . $this->escape($this->l('Select feature')) . '</option>';
        foreach ($features as $feature) {
            $selected = (int) $values['id_feature'] === (int) $feature['id_feature'] ? ' selected="selected"' : '';
            $html .= '<option value="' . (int) $feature['id_feature'] . '"' . $selected . '>' . $this->escape($feature['name']) . ' (#' . (int) $feature['id_feature'] . ')</option>';
        }
        $html .= '</select>';
        $html .= '<select name="category_id_feature_value" id="ssbdf-category-feature-value" class="form-control ssbdf-spaced"><option value="0">' . $this->escape($this->l('Select a feature first')) . '</option></select>';
        $html .= '<input type="text" name="category_custom_value" id="ssbdf-category-custom-value" class="form-control ssbdf-spaced" value="' . $this->escape($values['custom_value']) . '" placeholder="' . $this->escape($this->l('Or enter custom value')) . '" />';
        $html .= '<p class="help-block">' . $this->escape($this->l('Choose one existing value or enter one custom value. Existing values are filtered after selecting the feature.')) . '</p>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<div class="ssbdf-modes ssbdf-category-modes">';
        foreach ($this->getCategoryConflictOptions() as $mode => $option) {
            $checked = $values['conflict_mode'] === $mode ? ' checked="checked"' : '';
            $html .= '<label class="ssbdf-mode"><input type="radio" name="category_conflict_mode" value="' . $this->escape($mode) . '"' . $checked . ' />';
            $html .= '<span class="ssbdf-mode-title">' . $this->escape($option['title']) . '</span><span class="ssbdf-mode-desc">' . $this->escape($option['desc']) . '</span></label>';
        }
        foreach ($this->getCategoryProductFilterOptions() as $filter => $option) {
            $checked = $values['product_filter'] === $filter ? ' checked="checked"' : '';
            $html .= '<label class="ssbdf-mode"><input type="radio" name="category_product_filter" value="' . $this->escape($filter) . '"' . $checked . ' />';
            $html .= '<span class="ssbdf-mode-title">' . $this->escape($option['title']) . '</span><span class="ssbdf-mode-desc">' . $this->escape($option['desc']) . '</span></label>';
        }
        $html .= '</div>';

        $html .= '<div class="ssbdf-actions"><button type="submit" name="submitSsbduplicatefeaturesCategoryPreview" class="btn btn-default"><i class="icon-search"></i> ' . $this->escape($this->l('Preview category changes')) . '</button></div>';
        if (is_array($preview)) {
            $html .= $this->renderCategoryPreview($preview, $values);
        }
        $html .= '</form></div>';
        $html .= $this->renderCategorySearchScript($selectedCategories, $featureValues, (int) $values['id_feature_value']);
        return $html;
    }

    protected function renderCategoryTree(array $selectedCategoryIds)
    {
        $children = $this->getCategoryTreeChildren();
        if (empty($children)) {
            return '<div class="alert alert-warning">' . $this->escape($this->l('No category found.')) . '</div>';
        }

        $rootParent = 0;
        if (empty($children[$rootParent])) {
            $rootParent = (int) key($children);
        }

        $html = '<div class="ssbdf-category-tree">';
        $html .= $this->renderCategoryTreeBranch($rootParent, $children, array_flip($selectedCategoryIds), 0);
        $html .= '</div>';

        return $html;
    }

    protected function getCategoryTreeChildren()
    {
        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $shopWhere = Shop::isFeatureActive() ? ' AND cl.`id_shop` = ' . $idShop : '';

        $rows = Db::getInstance()->executeS('
            SELECT c.`id_category`, c.`id_parent`, c.`level_depth`, cl.`name`
            FROM `' . _DB_PREFIX_ . 'category` c
            INNER JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON (cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang . $shopWhere . ')
            ORDER BY c.`nleft` ASC'
        );

        if (!is_array($rows)) {
            return array();
        }

        $children = array();
        foreach ($rows as $row) {
            $parentId = (int) $row['id_parent'];
            if (!isset($children[$parentId])) {
                $children[$parentId] = array();
            }
            $children[$parentId][] = array(
                'id_category' => (int) $row['id_category'],
                'id_parent' => $parentId,
                'level_depth' => (int) $row['level_depth'],
                'name' => (string) $row['name'],
            );
        }

        return $children;
    }

    protected function renderCategoryTreeBranch($parentId, array $children, array $selectedMap, $level)
    {
        if (empty($children[$parentId])) {
            return '';
        }

        $html = '<ul class="ssbdf-tree-level ssbdf-tree-level-' . (int) $level . '">';
        foreach ($children[$parentId] as $category) {
            $idCategory = (int) $category['id_category'];
            $hasChildren = !empty($children[$idCategory]);
            $checked = isset($selectedMap[$idCategory]) ? ' checked="checked"' : '';
            $html .= '<li class="ssbdf-tree-item' . ($hasChildren ? ' ssbdf-tree-has-children' : '') . '">';
            $html .= '<div class="ssbdf-tree-row">';
            if ($hasChildren) {
                $html .= '<button type="button" class="ssbdf-tree-toggle" aria-label="toggle">−</button>';
            } else {
                $html .= '<span class="ssbdf-tree-toggle-placeholder"></span>';
            }
            $html .= '<label><input type="checkbox" class="ssbdf-category-checkbox" value="' . $idCategory . '" data-name="' . $this->escape($category['name']) . '"' . $checked . ' /> ';
            $html .= '<span class="ssbdf-tree-category-name">' . $this->escape($category['name']) . '</span> <span class="ssbdf-tree-category-id">#' . $idCategory . '</span></label>';
            $html .= '</div>';
            if ($hasChildren) {
                $html .= $this->renderCategoryTreeBranch($idCategory, $children, $selectedMap, $level + 1);
            }
            $html .= '</li>';
        }
        $html .= '</ul>';

        return $html;
    }

    protected function renderSelectedCategory(array $category)
    {
        return '<div class="ssbdf-selected-product" data-id-category="' . (int) $category['id_category'] . '"><div class="ssbdf-selected-main"><strong>#' . (int) $category['id_category'] . '</strong> ' . $this->escape($category['name']) . '</div><button type="button" class="btn btn-default btn-xs ssbdf-remove-category" data-id-category="' . (int) $category['id_category'] . '"><i class="icon-remove"></i></button></div>';
    }

    protected function getCategoryConflictOptions()
    {
        return array(
            self::CAT_CONFLICT_SKIP => array('title' => $this->l('Skip products that already have this feature'), 'desc' => $this->l('Safest option. Existing feature values are kept and only missing products are updated.')),
            self::CAT_CONFLICT_REPLACE => array('title' => $this->l('Replace existing value for this feature'), 'desc' => $this->l('Removes this feature from products that already have it, then adds the selected value.')),
        );
    }

    protected function getCategoryProductFilterOptions()
    {
        return array(
            self::CAT_FILTER_ALL => array('title' => $this->l('All products in selected categories'), 'desc' => $this->l('Includes active and inactive products.')),
            self::CAT_FILTER_ACTIVE => array('title' => $this->l('Only active products'), 'desc' => $this->l('Skips disabled products.')),
            self::CAT_FILTER_ORDERABLE => array('title' => $this->l('Only active and available-for-order products'), 'desc' => $this->l('Useful when the value should only be applied to sellable catalog items.')),
        );
    }

    protected function renderCategoryPreview(array $preview, array $values)
    {
        $html = '<div class="ssbdf-preview"><h3><i class="icon-list"></i> ' . $this->escape($this->l('Category preview')) . '</h3>';
        $html .= '<div class="alert alert-info">' . sprintf($this->escape($this->l('Categories: %s. Feature: %s. Value: %s. Matched products: %d. Will update: %d. Will skip: %d.')),
            $this->escape(implode(', ', $preview['category_names'])), $this->escape($preview['feature_name']), $this->escape($preview['value_name']), (int) $preview['total_products'], (int) $preview['will_update'], (int) $preview['will_skip']) . '</div>';
        $html .= '<div class="ssbdf-preview-toolbar"><label><input type="checkbox" class="ssbdf-select-all-products" data-target="category_selected_product_ids[]" checked="checked" /> ' . $this->escape($this->l('Select all updatable products')) . '</label></div>';
        $html .= '<div class="table-responsive"><table class="table ssbdf-table"><thead><tr><th class="ssbdf-col-check">' . $this->escape($this->l('Apply')) . '</th><th>' . $this->escape($this->l('Product')) . '</th><th>' . $this->escape($this->l('Reference')) . '</th><th>' . $this->escape($this->l('Has feature')) . '</th><th>' . $this->escape($this->l('Action')) . '</th></tr></thead><tbody>';
        $limit = 1000000;
        $count = 0;
        foreach ($preview['rows'] as $row) {
            if ($count >= $limit) {
                break;
            }
            $canApply = $row['action'] !== $this->l('Skip');
            $checkbox = $canApply ? '<input type="checkbox" class="ssbdf-product-apply-checkbox" name="category_selected_product_ids[]" value="' . (int) $row['id_product'] . '" checked="checked" />' : '<span class="text-muted">—</span>';
            $html .= '<tr><td class="ssbdf-col-check">' . $checkbox . '</td><td><strong>#' . (int) $row['id_product'] . '</strong> - ' . $this->escape($row['name']) . '</td><td>' . $this->escape($row['reference']) . '</td><td>' . ($row['has_feature'] ? $this->escape($this->l('Yes')) : $this->escape($this->l('No'))) . '</td><td>' . $this->escape($row['action']) . '</td></tr>';
            $count++;
        }
        if (count($preview['rows']) > $limit) {
            $html .= '<tr><td colspan="5">' . sprintf($this->escape($this->l('Showing first %d products only.')), $limit) . '</td></tr>';
        }
        $html .= '</tbody></table></div>';
        $html .= $this->renderProductSelectionScript();
        $html .= '<div class="alert alert-warning ssbdf-confirm-box"><label><input type="checkbox" name="confirm_category_apply" value="1" /> ' . $this->escape($this->l('I reviewed the category preview and warnings. Apply these changes now.')) . '</label></div>';
        foreach ($values as $key => $value) {
            $fieldName = $key;
            if ($key === 'id_feature') {
                $fieldName = 'category_id_feature';
            } elseif ($key === 'id_feature_value') {
                $fieldName = 'category_id_feature_value';
            } elseif ($key === 'custom_value') {
                $fieldName = 'category_custom_value';
            } elseif ($key === 'conflict_mode') {
                $fieldName = 'category_conflict_mode';
            } elseif ($key === 'product_filter') {
                $fieldName = 'category_product_filter';
            }
            $html .= '<input type="hidden" name="' . $this->escape($fieldName) . '" value="' . $this->escape($value) . '" />';
        }
        $html .= '<div class="ssbdf-actions"><button type="submit" name="submitSsbduplicatefeaturesCategoryApply" class="btn btn-primary"><i class="icon-check"></i> ' . $this->escape($this->l('Apply category changes')) . '</button></div></div>';
        return $html;
    }

    protected function renderCategorySearchScript(array $selectedCategories, array $featureValues, $selectedFeatureValue)
    {
        return '<script type="text/javascript">
            (function($) {
                if (!$) { return; }
                var categories = ' . json_encode(array_values($selectedCategories)) . ';
                var featureValues = ' . json_encode(array_values($featureValues)) . ';
                var selectedFeatureValue = ' . (int) $selectedFeatureValue . ';
                var textNoCategory = ' . json_encode($this->l('No category selected.')) . ';
                var textSelectValue = ' . json_encode($this->l('Select existing value')) . ';
                var textSelectFeatureFirst = ' . json_encode($this->l('Select a feature first')) . ';
                var textNoValueForFeature = ' . json_encode($this->l('No existing value is available for this feature. You can enter a custom value.')) . ';
                function escapeHtml(value) { return String(value || "").replace(/[&<>\"]/g, function(chr) { return {"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;"}[chr]; }); }
                function normalizeCategoryList() {
                    var unique = {};
                    var normalized = [];
                    $.each(categories, function(_, cat) {
                        var id = parseInt(cat.id_category, 10) || 0;
                        if (id > 0 && !unique[id]) {
                            unique[id] = true;
                            normalized.push({id_category: id, name: cat.name || ("Category #" + id)});
                        }
                    });
                    categories = normalized;
                }
                function renderCategories() {
                    normalizeCategoryList();
                    var html = "";
                    if (!categories.length) { html = "<span class=\"ssbdf-empty\">" + escapeHtml(textNoCategory) + "</span>"; }
                    $.each(categories, function(_, cat) {
                        html += "<div class=\"ssbdf-selected-product\" data-id-category=\"" + parseInt(cat.id_category,10) + "\"><div class=\"ssbdf-selected-main\"><strong>#" + parseInt(cat.id_category,10) + "</strong> " + escapeHtml(cat.name || "") + "</div><button type=\"button\" class=\"btn btn-default btn-xs ssbdf-remove-category\" data-id-category=\"" + parseInt(cat.id_category,10) + "\"><i class=\"icon-remove\"></i></button></div>";
                    });
                    $("#ssbdf-category-selected").html(html);
                    $("#ssbdf-category-ids").val($.map(categories, function(cat) { return parseInt(cat.id_category,10); }).join(","));
                    $(".ssbdf-category-checkbox").each(function() {
                        var checkbox = $(this);
                        var id = parseInt(checkbox.val(), 10) || 0;
                        var checked = false;
                        $.each(categories, function(_, cat) { if (parseInt(cat.id_category,10) === id) { checked = true; } });
                        checkbox.prop("checked", checked);
                    });
                }
                $(document).on("change", ".ssbdf-category-checkbox", function() {
                    var checkbox = $(this);
                    var id = parseInt(checkbox.val(), 10) || 0;
                    if (id <= 0) { return; }
                    if (checkbox.is(":checked")) {
                        var found = false;
                        $.each(categories, function(_, cat) { if (parseInt(cat.id_category,10) === id) { found = true; } });
                        if (!found) { categories.push({id_category: id, name: checkbox.data("name") || ("Category #" + id)}); }
                    } else {
                        categories = $.grep(categories, function(cat) { return parseInt(cat.id_category,10) !== id; });
                    }
                    renderCategories();
                });
                $(document).on("click", ".ssbdf-remove-category", function() {
                    var id = parseInt($(this).data("id-category"), 10);
                    categories = $.grep(categories, function(cat) { return parseInt(cat.id_category,10) !== id; });
                    renderCategories();
                });
                $(document).on("click", ".ssbdf-tree-toggle", function() {
                    var item = $(this).closest(".ssbdf-tree-item");
                    item.toggleClass("ssbdf-tree-collapsed");
                    $(this).text(item.hasClass("ssbdf-tree-collapsed") ? "+" : "−");
                });
                function renderFeatureValues() {
                    var select = $("#ssbdf-category-feature-value");
                    var idFeature = parseInt($("#ssbdf-category-feature").val(), 10) || 0;
                    var current = parseInt(select.val(), 10) || selectedFeatureValue || 0;
                    var html = "<option value=\"0\">" + escapeHtml(idFeature > 0 ? textSelectValue : textSelectFeatureFirst) + "</option>";
                    var count = 0;
                    if (idFeature > 0) {
                        $.each(featureValues, function(_, value) {
                            if ((parseInt(value.id_feature, 10) || 0) === idFeature) {
                                count++;
                                var idValue = parseInt(value.id_feature_value, 10) || 0;
                                var label = (value.value || "") + " (#" + idValue + ")";
                                html += "<option value=\"" + idValue + "\"" + (idValue === current ? " selected=\"selected\"" : "") + ">" + escapeHtml(label) + "</option>";
                            }
                        });
                    }
                    select.html(html);
                    if (idFeature > 0 && count === 0) {
                        select.append("<option value=\"0\" disabled=\"disabled\">" + escapeHtml(textNoValueForFeature) + "</option>");
                    }
                    if (parseInt(select.val(), 10) > 0) {
                        $("#ssbdf-category-custom-value").val("");
                    }
                    selectedFeatureValue = parseInt(select.val(), 10) || 0;
                }
                $(document).on("change", "#ssbdf-category-feature", function() { selectedFeatureValue = 0; renderFeatureValues(); });
                $(document).on("input", "#ssbdf-category-custom-value", function() { if ($.trim($(this).val() || "") !== "") { selectedFeatureValue = 0; $("#ssbdf-category-feature-value").val("0"); } });
                $(document).on("change", "#ssbdf-category-feature-value", function() { selectedFeatureValue = parseInt($(this).val(),10) || 0; if (selectedFeatureValue > 0) { $("#ssbdf-category-custom-value").val(""); } });
                renderCategories();
                renderFeatureValues();
            })(window.jQuery);
        </script>';
    }

    protected function renderHeader()
    {
        return '<div class="panel ssbdf-panel">'
            . '<h2><i class="icon-copy"></i> ' . $this->escape($this->displayName) . '</h2>'
            . '<p class="help-block">' . $this->escape($this->l('Use this tool to copy features from one source product to destinations, or bulk add a feature to category or brand products. Review previews and warnings before applying changes.')) . '</p>'
            . '</div>';
    }

    protected function renderForm(array $values, $preview)
    {
        $action = $this->getModuleConfigureUrl();
        $ajaxUrl = $action . '&ajax=1&action=searchProducts';

        if (is_array($preview)) {
            return $this->renderCopyReviewForm($values, $preview, $action);
        }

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

    protected function renderCopyReviewForm(array $values, array $preview, $action)
    {
        $html = $this->renderInlineStyles();
        $html .= '<div class="panel ssbdf-panel ssbdf-review-panel">';
        $html .= '<div class="panel-heading"><i class="icon-lock"></i> ' . $this->escape($this->l('Review and confirm copy operation')) . '</div>';
        $html .= '<form method="post" action="' . $this->escape($action) . '" class="form-horizontal" id="ssbdf-review-form">';
        $html .= '<div class="alert alert-info"><strong>' . $this->escape($this->l('Review mode:')) . '</strong> ' . $this->escape($this->l('Selections are locked. Use Back / Edit selection to change source, destinations, or copy mode.')) . '</div>';
        $html .= $this->renderPreview($preview, $values);
        $html .= '<a class="btn btn-default" href="' . $this->escape($action) . '"><i class="icon-arrow-left"></i> ' . $this->escape($this->l('Back / Edit selection')) . '</a>';
        $html .= '</form></div>';
        return $html;
    }

    protected function renderCategoryReviewForm(array $values, array $preview, $action)
    {
        $html = $this->renderInlineStyles();
        $html .= '<div class="panel ssbdf-panel ssbdf-review-panel">';
        $html .= '<div class="panel-heading"><i class="icon-lock"></i> ' . $this->escape($this->l('Review and confirm category operation')) . '</div>';
        $html .= '<form method="post" action="' . $this->escape($action) . '" class="form-horizontal" id="ssbdf-category-review-form">';
        $html .= '<div class="alert alert-info"><strong>' . $this->escape($this->l('Review mode:')) . '</strong> ' . $this->escape($this->l('Selections are locked. Use Back / Edit selection to change categories, feature, value, filters, or conflict mode.')) . '</div>';
        $html .= $this->renderCategoryPreview($preview, $values);
        $html .= '<a class="btn btn-default" href="' . $this->escape($action) . '"><i class="icon-arrow-left"></i> ' . $this->escape($this->l('Back / Edit selection')) . '</a>';
        $html .= '</form></div>';
        return $html;
    }

    protected function renderBrandReviewForm(array $values, array $preview, $action)
    {
        $html = $this->renderInlineStyles();
        $html .= '<div class="panel ssbdf-panel ssbdf-review-panel">';
        $html .= '<div class="panel-heading"><i class="icon-lock"></i> ' . $this->escape($this->l('Review and confirm brand operation')) . '</div>';
        $html .= '<form method="post" action="' . $this->escape($action) . '" class="form-horizontal" id="ssbdf-brand-review-form">';
        $html .= '<div class="alert alert-info"><strong>' . $this->escape($this->l('Review mode:')) . '</strong> ' . $this->escape($this->l('Selections are locked. Use Back / Edit selection to change brands, feature, value, filters, or conflict mode.')) . '</div>';
        $html .= $this->renderBrandPreview($preview, $values);
        $html .= '<a class="btn btn-default" href="' . $this->escape($action) . '"><i class="icon-arrow-left"></i> ' . $this->escape($this->l('Back / Edit selection')) . '</a>';
        $html .= '</form></div>';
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
                function normalizeDigits(value) {
                    var fa = "۰۱۲۳۴۵۶۷۸۹";
                    var ar = "٠١٢٣٤٥٦٧٨٩";
                    return String(value || "").replace(/[۰-۹٠-٩]/g, function(ch) {
                        var faIndex = fa.indexOf(ch);
                        if (faIndex >= 0) { return String(faIndex); }
                        var arIndex = ar.indexOf(ch);
                        if (arIndex >= 0) { return String(arIndex); }
                        return ch;
                    });
                }

                function addDestinationById(id) {
                    id = parseInt(id, 10);
                    if (id > 0) {
                        destinationProducts.push({ id_product: id, name: "Product #" + id, reference: "" });
                    }
                }

                function loadManualDestinationIds(replaceList) {
                    var raw = normalizeDigits($("#ssbdf-manual-destination-ids").val() || "");
                    var ids = raw.split(/[\s,;،]+/);
                    if (replaceList) {
                        destinationProducts = [];
                    }
                    $.each(ids, function(_, part) {
                        addDestinationById(part);
                    });
                    renderDestinations();
                }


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
                    loadManualDestinationIds(false);
                });

                $(document).on("submit", "#ssbdf-form", function() {
                    var manualValue = $.trim($("#ssbdf-manual-destination-ids").val() || "");
                    var hiddenValue = $.trim($("#ssbdf-destination-ids").val() || "");
                    if (manualValue && manualValue !== hiddenValue) {
                        loadManualDestinationIds(false);
                    } else {
                        renderDestinations();
                    }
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
        $html .= '<div class="ssbdf-preview-toolbar"><label><input type="checkbox" class="ssbdf-select-all-products" data-target="copy_selected_product_ids[]" checked="checked" /> ' . $this->escape($this->l('Select all products')) . '</label></div>';
        $html .= '<div class="table-responsive"><table class="table ssbdf-table">';
        $html .= '<thead><tr>';
        $html .= '<th class="ssbdf-col-check">' . $this->escape($this->l('Apply')) . '</th>';
        $html .= '<th>' . $this->escape($this->l('Destination product')) . '</th>';
        $html .= '<th>' . $this->escape($this->l('Current features')) . '</th>';
        $html .= '<th>' . $this->escape($this->l('Features to delete')) . '</th>';
        $html .= '<th>' . $this->escape($this->l('Features to copy')) . '</th>';
        $html .= '</tr></thead><tbody>';

        foreach ($preview['rows'] as $row) {
            $html .= '<tr>';
            $html .= '<td class="ssbdf-col-check"><input type="checkbox" class="ssbdf-product-apply-checkbox" name="copy_selected_product_ids[]" value="' . (int) $row['id_product'] . '" checked="checked" /></td>';
            $html .= '<td><strong>#' . (int) $row['id_product'] . '</strong> - ' . $this->escape($row['name']) . '</td>';
            $html .= '<td>' . (int) $row['current_count'] . '</td>';
            $html .= '<td>' . (int) $row['delete_count'] . '</td>';
            $html .= '<td>' . (int) $row['copy_count'] . '</td>';
            $html .= '</tr>';
        }

        $html .= '</tbody></table></div>';
        $html .= $this->renderProductSelectionScript();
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

    protected function renderProductSelectionScript()
    {
        return '<script type="text/javascript">
            (function($) {
                if (!$) { return; }
                $(document).off("change.ssbdfSelectAll").on("change.ssbdfSelectAll", ".ssbdf-select-all-products", function() {
                    var targetName = $(this).data("target");
                    var checked = $(this).is(":checked");
                    if (!targetName) { return; }
                    $("input.ssbdf-product-apply-checkbox[name=\"" + targetName + "\"]").prop("checked", checked);
                });
                $(document).off("change.ssbdfProductApply").on("change.ssbdfProductApply", ".ssbdf-product-apply-checkbox", function() {
                    var name = $(this).attr("name");
                    var boxes = $("input.ssbdf-product-apply-checkbox[name=\"" + name + "\"]");
                    var checkedBoxes = boxes.filter(":checked");
                    $(".ssbdf-select-all-products[data-target=\"" + name + "\"]").prop("checked", boxes.length > 0 && checkedBoxes.length === boxes.length);
                });
            })(window.jQuery);
        </script>';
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
            .ssbdf-category-tree { max-height: 360px; overflow: auto; background: #fff; border: 1px solid #d6dce4; border-radius: 6px; padding: 8px; }
            .ssbdf-tree-level { list-style: none; margin: 0; padding-left: 18px; }
            .ssbdf-tree-level-0 { padding-left: 0; }
            .ssbdf-tree-row { display: flex; align-items: center; min-height: 30px; border-radius: 4px; padding: 3px 4px; }
            .ssbdf-tree-row:hover { background: #f0f7ff; }
            .ssbdf-tree-row label { display: inline-flex; align-items: center; gap: 6px; margin: 0; font-weight: 400; cursor: pointer; }
            .ssbdf-tree-toggle, .ssbdf-tree-toggle-placeholder { width: 22px; height: 22px; margin-right: 4px; display: inline-flex; align-items: center; justify-content: center; }
            .ssbdf-tree-toggle { border: 1px solid #bbcddc; border-radius: 3px; background: #fff; color: #2e3a46; line-height: 1; padding: 0; }
            .ssbdf-tree-collapsed > .ssbdf-tree-level { display: none; }
            .ssbdf-tree-category-id { color: #8a98a7; font-size: 12px; }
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
            .ssbdf-preview-toolbar { margin: 10px 0 12px; padding: 10px 12px; background: #f8fbff; border: 1px solid #dce8f5; border-radius: 5px; }
            .ssbdf-preview-toolbar label { margin: 0; font-weight: 700; }
            .ssbdf-col-check { width: 70px; text-align: center; }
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
