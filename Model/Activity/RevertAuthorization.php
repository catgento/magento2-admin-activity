<?php
namespace Catgento\AdminActivity\Model\Activity;

use Catgento\AdminActivity\Helper\Data;
use Catgento\AdminActivity\Model\Activity;
use Catgento\AdminActivity\Model\ActivityRepository;
use Magento\Config\Model\Config\Structure;
use Magento\Framework\AuthorizationInterface;

class RevertAuthorization
{
    /** Magento write permissions for entities that can be restored by saving a single model. */
    private const MODEL_RESOURCES = [
        'Magento\Catalog\Model\Product' => 'Magento_Catalog::products',
        'Magento\Catalog\Model\Category' => 'Magento_Catalog::categories',
        'Magento\Customer\Model\Customer' => 'Magento_Customer::manage',
        'Magento\Customer\Model\Address' => 'Magento_Customer::manage',
        'Magento\Newsletter\Model\Subscriber' => 'Magento_Customer::manage',
        'Magento\Customer\Model\Group' => 'Magento_Customer::group',
        'Magento\CatalogRule\Model\Rule' => 'Magento_CatalogRule::promo_catalog',
        'Magento\SalesRule\Model\Rule' => 'Magento_SalesRule::quote',
        'Magento\Email\Model\Template' => 'Magento_Email::template',
        'Magento\Newsletter\Model\Template' => 'Magento_Newsletter::template',
        'Magento\Cms\Model\Page' => 'Magento_Cms::save',
        'Magento\Cms\Model\Block' => 'Magento_Cms::block',
        'Magento\Widget\Model\Widget\Instance' => 'Magento_Widget::widget_instance',
        'Magento\Theme\Model\Design' => 'Magento_Backend::schedule',
        'Magento\Store\Model\Store' => 'Magento_Backend::store',
        'Magento\Store\Model\Website' => 'Magento_Backend::store',
        'Magento\Store\Model\Group' => 'Magento_Backend::store',
        'Magento\Catalog\Model\ResourceModel\Eav\Attribute' => 'Magento_Catalog::attributes_attributes',
        'Magento\Eav\Model\Entity\Attribute\Set' => 'Magento_Catalog::sets',
        'Magento\Review\Model\Rating' => 'Magento_Review::ratings',
        'Magento\Review\Model\Review' => 'Magento_Review::reviews_all',
        'Magento\Tax\Model\Calculation\Rule' => 'Magento_Tax::manage_tax',
        'Magento\Tax\Model\Calculation\Rate' => 'Magento_Tax::manage_tax',
        'Magento\UrlRewrite\Model\UrlRewrite' => 'Magento_UrlRewrite::urlrewrite',
        'Magento\Search\Model\Query' => 'Magento_Search::search',
        'Magento\Search\Model\SynonymGroup' => 'Magento_Search::synonyms',
        'Magento\Sitemap\Model\Sitemap' => 'Magento_Sitemap::sitemap',
        'Magento\CheckoutAgreements\Model\Agreement' => 'Magento_CheckoutAgreements::checkoutagreement',
        'Magento\Sales\Model\Order\Address' => 'Magento_Sales::actions_edit',
        'Magento\Sales\Model\Order\Status' => 'Magento_Sales::order_statuses'
    ];

    /** These entities have independent design permissions in addition to the base write permission. */
    private const DESIGN_RESOURCES = [
        'Magento\Catalog\Model\Product' => 'Magento_Catalog::edit_product_design',
        'Magento\Catalog\Model\Category' => 'Magento_Catalog::edit_category_design',
        'Magento\Cms\Model\Page' => 'Magento_Cms::save_design'
    ];

    private const DESIGN_FIELDS = [
        'custom_design', 'page_layout', 'options_container', 'custom_layout_update', 'custom_design_from',
        'custom_design_to', 'custom_layout_update_file', 'custom_apply_to_products', 'custom_use_parent_settings',
        'layout_update_xml', 'custom_theme', 'custom_layout_update_xml', 'custom_theme_from', 'custom_theme_to',
        'custom_layout_update_selected', 'layout_update_selected'
    ];

    /** @var AuthorizationInterface */
    private $authorization;

    /** @var Structure */
    private $structure;

    public function __construct(AuthorizationInterface $authorization, Structure $structure)
    {
        $this->authorization = $authorization;
        $this->structure = $structure;
    }

    public function isAllowed(Activity $activity, $modelClass, $logs)
    {
        if (!$this->authorization->isAllowed('Catgento_AdminActivity::activity')
            || !$this->authorization->isAllowed('Catgento_AdminActivity::revert')) {
            return false;
        }
        // Unrestricted administrators can also restore custom models and changes made through multi-step workflows.
        if ($this->authorization->isAllowed('Magento_Backend::all')) {
            return true;
        }

        $action = $activity->getFullaction();
        if (SystemConfig::isConfigAction($action)) {
            return $this->canRestoreConfig($action, $logs);
        }
        if ($modelClass && Data::isWildCardModel($modelClass)) {
            return $activity->getModule() === ActivityRepository::THEME_MODULE
                && $action === 'Theme/Design/Config/Save'
                && $this->authorization->isAllowed('Magento_Config::config_design');
        }

        // Match the model actually being written. Unknown models, including custom preferences, fail closed.
        $class = preg_replace('/\\\\Interceptor$/', '', ltrim((string)$modelClass, '\\'));
        if (!isset(self::MODEL_RESOURCES[$class]) || !$this->authorization->isAllowed(self::MODEL_RESOURCES[$class])) {
            return false;
        }
        if ($action === 'Catalog/Product/Action/Attribute/Save'
            && !$this->authorization->isAllowed('Magento_Catalog::update_attributes')) {
            return false;
        }
        if ($class === 'Magento\Customer\Model\Customer') {
            // The generic writer must not restore account credentials or authentication state.
            $accountFields = ['password', 'password_hash', 'rp_token', 'rp_token_created_at', 'confirmation',
                'failures_num', 'first_failure', 'lock_expires'];
            foreach ($logs as $log) {
                if (in_array($log->getFieldName(), $accountFields, true)) {
                    return false;
                }
            }
        }
        if (isset(self::DESIGN_RESOURCES[$class]) && !$this->authorization->isAllowed(self::DESIGN_RESOURCES[$class])) {
            foreach ($logs as $log) {
                if (in_array($log->getFieldName(), self::DESIGN_FIELDS, true)) {
                    return false;
                }
            }
        }
        return true;
    }

    private function canRestoreConfig($action, $logs)
    {
        $fieldPaths = $this->structure->getFieldPaths();
        $hasFields = false;
        foreach ($logs as $log) {
            $hasFields = true;
            $path = $log->getFieldName();
            if ($action === 'Adminhtml/System/Currencysymbol/Save') {
                if ($path !== 'currency/options/customsymbol'
                    || !$this->authorization->isAllowed('Magento_CurrencySymbol::symbols')) {
                    return false;
                }
                continue;
            }
            // One storage key can be shared by fields declared in different system.xml sections.
            if (empty($fieldPaths[$path])) {
                return false;
            }
            foreach ($fieldPaths[$path] as $fieldPath) {
                $section = $this->structure->getElement(explode('/', $fieldPath)[0]);
                if (!$section || !$section->isAllowed()) {
                    return false;
                }
            }
        }
        return $hasFields;
    }
}
