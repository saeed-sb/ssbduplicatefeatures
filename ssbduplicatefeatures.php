<?php
/**
 * 2007-2024 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 *  @author    PrestaShop SA <contact@prestashop.com>
 *  @copyright 2007-2024 PrestaShop SA
 *  @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 *  International Registered Trademark & Property of PrestaShop SA
 */

if (!defined('_PS_VERSION_')) {
	exit;
}

class Ssbduplicatefeatures extends Module
{
    protected $config_form = false;

    public function __construct()
    {
        $this->name = 'ssbduplicatefeatures';
        $this->tab = 'quick_bulk_update';
        $this->version = '1.2.1';
        $this->author = 'Saeed Sattar Beglou';
        $this->need_instance = 0;
	    
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Product Feature Duplication');
        $this->description = $this->l('Product Feature Duplication simplifies product management in Prestashop by allowing seamless duplication of product features across multiple products.');

        $this->ps_versions_compliancy = array('min' => '1.7', 'max' => _PS_VERSION_);
    }

    public function getContent()
    {
        $output = '';
	    
        if (((bool)Tools::isSubmit('submitSsbduplicatefeaturesModule')) == true) {
            $output.= $this->postProcess();
        }
	    
        return $output.$this->renderForm();
    }

    protected function renderForm()
    {
        $helper = new HelperForm();

        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = $this->context->language->id;
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG', 0);

        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitSsbduplicatefeaturesModule';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            .'&configure='.$this->name.'&tab_module='.$this->tab.'&module_name='.$this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');

        return $helper->generateForm(array($this->getConfigForm()));
    }
	
    protected function getConfigForm()
    {
        return array(
            'form' => array(
                'legend' => array(
                'title' => $this->l('Product Feature Duplication'),
                'icon' => 'icon-cogs',
                ),
                'input' => array(
                    array(
                        'col' => 3,
                        'type' => 'text',
                        'name' => 'old_id',
                        'label' => $this->l('Source product ID'),
                    ),
                    array(
                        'col' => 3,
                        'type' => 'text',
                        'desc' => $this->l('Separate with Comma'),
                        'name' => 'new_ids',
                        'label' => $this->l('Destination products ID'),
                    ),
	                array(
		                'type' => 'switch',
		                'label' => $this->l('Clear features from destination products before duplicate'),
		                'name' => 'delete_before',
		                'is_bool' => true,
		                'values' => array(
			                array(
				                'id' => 'delete_on',
				                'value' => true,
				                'label' => $this->l('Yes'),
			                ),
			                array(
				                'id' => 'delete_off',
				                'value' => false,
				                'label' => $this->l('No'),
			                ),
		                ),
	                ),
                ),
                'submit' => array(
                    'title' => $this->l('Save'),
                ),
            ),
        );
    }
	
    protected function postProcess()
    {
        $id_product_old = Tools::getValue('old_id');
        $ids_product_new = Tools::getValue('new_ids');
        
        if ($id_product_old == null) {
            return $this->displayError($this->l('Source product ID not set.'));
        }

	    $ids_product_new = explode(",", $ids_product_new);
	    if ($ids_product_new == null) {
            return $this->displayError($this->l('Destination product IDs not set.'));
        }

        $invalid_products = array();
	    foreach ($ids_product_new as $item) {
	    	$product = new Product($item);
        	if (is_null($product->id)) {
        		$invalid_products[] = $item;
	        }
	    }
	    if (!empty($invalid_products)) {
		    return $this->displayError($this->l(sprintf('Destination product(s) (ID: %s) not find.', implode(',', $invalid_products))));
	    }

        foreach ($ids_product_new as $id_product_new) {
        	if (Tools::getValue('delete_before')) {
		        $this->deleteFeatures($id_product_new);
	        }
            $this->duplicateFeatures($id_product_old, $id_product_new);
        }

        return $this->displayConfirmation($this->l('Features duplicated.'));
    }

    public function deleteFeatures($id_product) {
        $sql = 'DELETE FROM `' . _DB_PREFIX_ . 'feature_product` WHERE `id_product` = ' . $id_product;
        return Db::getInstance()->execute($sql);
    }

    /**
     * Duplicate features when duplicating a product.
     *
     * @param int $id_product_old Old Product identifier
     * @param int $id_product_new New Product identifier
     *
     * @return bool
     */
    public function duplicateFeatures($id_product_old, $id_product_new)
    {
        $return = true;

        $result = Db::getInstance()->executeS('
        SELECT *
        FROM `' . _DB_PREFIX_ . 'feature_product`
        WHERE `id_product` = ' . (int) $id_product_old);
        foreach ($result as $row) {
            $result2 = Db::getInstance()->getRow('
            SELECT *
            FROM `' . _DB_PREFIX_ . 'feature_value`
            WHERE `id_feature_value` = ' . (int) $row['id_feature_value']);
            // Custom feature value, need to duplicate it
            if ($result2['custom']) {
                $old_id_feature_value = $result2['id_feature_value'];
                unset($result2['id_feature_value']);
                $return &= Db::getInstance()->insert('feature_value', $result2);
                $max_fv = Db::getInstance()->getRow('
                    SELECT MAX(`id_feature_value`) AS nb
                    FROM `' . _DB_PREFIX_ . 'feature_value`');
                $new_id_feature_value = $max_fv['nb'];

                foreach (Language::getIDs(false) as $id_lang) {
                    $result3 = Db::getInstance()->getRow('
                    SELECT *
                    FROM `' . _DB_PREFIX_ . 'feature_value_lang`
                    WHERE `id_feature_value` = ' . (int) $old_id_feature_value . '
                    AND `id_lang` = ' . (int) $id_lang);

                    if ($result3) {
                        $result3['id_feature_value'] = (int) $new_id_feature_value;
                        $result3['value'] = pSQL($result3['value']);
                        $return &= Db::getInstance()->insert('feature_value_lang', $result3);
                    }
                }
                $row['id_feature_value'] = $new_id_feature_value;
            }

            $row['id_product'] = (int) $id_product_new;
            $return &= Db::getInstance()->insert('feature_product', $row);
        }

        return $return;
    }
}
