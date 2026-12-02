<?php
/**
 * Catgento
 *
 * @category   Catgento
 * @package    Catgento_AdminActivity
 */
namespace Catgento\AdminActivity\Model\Activity;

use Catgento\AdminActivity\Api\Activity\ModelInterface;
use Catgento\AdminActivity\Model\Config\LoggableField;
use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Config\Model\Config\Backend\Serialized;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\Config\ValueFactory;
use Magento\Framework\DataObject;

class SystemConfig implements ModelInterface
{
    const LOG_ACTIONS = ['Adminhtml/System/Config/Save', 'Adminhtml/System/Currencysymbol/Save'];

    public $dataObject;
    public $valueFactory;
    public $configWriter;
    private $loggableField;

    public function __construct(
        DataObject $dataObject,
        ValueFactory $valueFactory,
        WriterInterface $configWriter,
        LoggableField $loggableField
    ) {
        $this->dataObject = $dataObject;
        $this->valueFactory = $valueFactory;
        $this->configWriter = $configWriter;
        $this->loggableField = $loggableField;
    }

    public static function isConfigAction($action)
    {
        return in_array($action, self::LOG_ACTIONS, true);
    }

    public static function getPath($model)
    {
        $field = $model->getData('field_config');
        return explode('/', $field['path'] ?? (string)$model->getData('path'))[0];
    }

    /** Capture the existing value for this exact path and scope before it is saved. */
    public function getOldData($model)
    {
        $data = [];
        if ($this->canLogModel($model)) {
            $rows = $this->valueFactory->create()->getCollection()
                ->addFieldToFilter('config_id', $model->getId())
                ->addFieldToFilter('path', $model->getPath())
                ->getData();
            if ($rows) {
                $data['value'] = $rows[0]['value'];
            }
        }
        return $this->dataObject->setData($data);
    }

    public function getAddData($model)
    {
        return $this->canLogModel($model) ? $this->change($model, '', $model->getValue()) : [];
    }

    public function getEditData($model, $fieldArray)
    {
        if (!$this->canLogModel($model) || !array_key_exists('value', (array)$model->getOrigData())) {
            return [];
        }
        return $this->change($model, $model->getOrigData('value'), $model->getValue());
    }

    public function getDeleteData($model)
    {
        return $this->canLogModel($model) ? $this->change($model, $model->getOldValue(), '') : [];
    }

    private function canLogModel($model)
    {
        $field = $model->getData('field');
        return !$model instanceof Encrypted
            && !$model instanceof Serialized
            && ($field === null || !is_array($model->getFieldsetDataValue($field)))
            && $this->loggableField->isAllowed((string)$model->getPath());
    }

    private function change($model, $oldValue, $newValue)
    {
        if ((!is_scalar($oldValue) && $oldValue !== null) || (!is_scalar($newValue) && $newValue !== null)
            || (string)$oldValue === (string)$newValue
        ) {
            return [];
        }
        $model->setConfig('System Configuration');
        return [$model->getPath() => ['old_value' => (string)$oldValue, 'new_value' => (string)$newValue]];
    }

    public function revertData($logData, $scopeId, $scope = ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
    {
        // Older versions used the singular scope name or recorded "default" for scoped values.
        if ($scope === 'website') {
            $scope = 'websites';
        }
        if (!in_array($scope, ['default', 'websites', 'stores'], true)
            || ($scope === 'default') !== ((int)$scopeId === 0)
        ) {
            return false;
        }

        $changed = false;
        foreach ($logData as $log) {
            $path = $log->getFieldName();
            if ($this->loggableField->isAllowed($path)) {
                $this->configWriter->save($path, $log->getOldValue(), $scope, $scopeId);
                $changed = true;
            }
        }
        return $changed;
    }
}
