<?php

namespace Catgento\AdminActivity\Setup;

use Catgento\AdminActivity\Model\Activity\SystemConfig;
use Catgento\AdminActivity\Model\Config\LoggableField;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\UpgradeDataInterface;

class UpgradeData implements UpgradeDataInterface
{
    private $loggableField;

    public function __construct(LoggableField $loggableField)
    {
        $this->loggableField = $loggableField;
    }

    public function upgrade(ModuleDataSetupInterface $setup, ModuleContextInterface $context)
    {
        if (version_compare((string)$context->getVersion(), '1.1.6', '>=')) {
            return;
        }

        $connection = $setup->getConnection();
        $logTable = $setup->getTable('catgento_activity_log');
        $activityTable = $setup->getTable('catgento_activity');
        $lastId = 0;
        do {
            // Read only row IDs and paths. Old installations can also have unqualified names such as "value".
            $query = $connection->select()
                ->from(['log' => $logTable], ['entity_id', 'field_name'])
                ->joinInner(['activity' => $activityTable], 'activity.entity_id = log.activity_id', [])
                ->where(
                    $connection->quoteInto('activity.fullaction IN (?)', SystemConfig::LOG_ACTIONS)
                    . ' OR ' . $connection->quoteInto('activity.module = ?', 'System Configuration')
                )
                ->where('log.entity_id > ?', $lastId)
                ->order('log.entity_id ASC')
                ->limit(1000);
            $rows = $connection->fetchAll($query);
            if ($rows && $lastId === 0 && !$this->loggableField->hasFieldDefinitions()) {
                throw new LocalizedException(__('Cannot clean configuration history until admin field definitions are available.'));
            }
            $discard = [];
            foreach ($rows as $row) {
                $lastId = (int)$row['entity_id'];
                if (!$this->loggableField->isAllowed($row['field_name'])) {
                    $discard[] = $lastId;
                }
            }
            if ($discard) {
                $connection->delete($logTable, ['entity_id IN (?)' => $discard]);
            }
        } while (count($rows) === 1000);
    }
}
