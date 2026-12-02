<?php

namespace Catgento\AdminActivity\Test\Unit\Model\Activity;

use Catgento\AdminActivity\Model\Activity\SystemConfig;
use Catgento\AdminActivity\Model\Config\LoggableField;
use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Config\Model\Config\Backend\Serialized\ArraySerialized;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\TypePool;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\App\Config\ValueFactory;
use Magento\Framework\DataObject;
use Magento\Framework\ObjectManager\ConfigInterface;
use PHPUnit\Framework\TestCase;

class SystemConfigTest extends TestCase
{
    public function testConfigFieldsAndAllAliasesAreChecked()
    {
        $fields = [];
        $types = ['obscure' => 'obscure', 'password' => 'password', 'custom' => 'Vendor\\Module\\Composite'];
        $models = ['encrypted' => 'encrypted_alias', 'unavailable' => 'removed_model', 'serialized' => 'row_values'];
        foreach (['text', 'obscure', 'password', 'encrypted', 'listed', 'unavailable', 'serialized', 'rows', 'custom'] as $name) {
            $path = 'general/example/' . $name;
            $field = $this->createStub(Field::class);
            $field->method('getPath')->willReturn($path);
            $field->method('getType')->willReturn($types[$name] ?? 'text');
            $field->method('getData')->willReturn([
                'backend_model' => $models[$name] ?? '',
                'frontend_model' => $name === 'rows' ? AbstractFieldArray::class : null,
            ]);
            $fields[$path] = $field;
        }
        $structure = $this->createStub(Structure::class);
        $paths = [];
        foreach (array_keys($fields) as $path) {
            $paths[$path] = [$path];
        }
        $paths['general/example/alias'] = ['general/example/text', 'general/example/obscure'];
        $structure->method('getFieldPaths')->willReturn($paths);
        $structure->method('getElement')->willReturnCallback(function ($path) use ($fields) {
            return $fields[$path];
        });
        $objectConfig = $this->createStub(ConfigInterface::class);
        $objectConfig->method('getPreference')->willReturnArgument(0);
        $objectConfig->method('getInstanceType')->willReturnMap([
            ['encrypted_alias', Encrypted::class],
            ['row_values', ArraySerialized::class],
            ['removed_model', 'Acme\\DisabledModule\\MissingBackend']
        ]);
        $policy = new LoggableField($structure, new TypePool(['general/example/listed' => 1]), $objectConfig);
        self::assertTrue($policy->isAllowed('general/example/text'));
        foreach (['obscure', 'password', 'encrypted', 'listed', 'alias', 'removed', 'unavailable', 'serialized', 'rows', 'custom'] as $name) {
            self::assertFalse($policy->isAllowed('general/example/' . $name));
        }
    }

    public function testAddEditAndDeleteOnlyLogThePersistedField()
    {
        $allowed = 'general/example/title';
        $model = $this->getMockBuilder(Value::class)->disableOriginalConstructor()
            ->onlyMethods(['getOldValue'])->getMock();
        $model->expects(self::once())->method('getOldValue')->willReturn('previous');
        $model->setPath($allowed)->setValue('next')->setOrigData('value', 'previous');
        $model->setGroups(['example' => ['fields' => ['sibling' => ['value' => 'sample']]]]);
        $policy = $this->createStub(LoggableField::class);
        $policy->method('isAllowed')->willReturnCallback(function ($path) use ($allowed) {
            return $path === $allowed;
        });
        $config = new SystemConfig(new DataObject(), $this->createStub(ValueFactory::class),
            $this->createStub(WriterInterface::class), $policy);
        self::assertSame([$allowed => ['old_value' => '', 'new_value' => 'next']], $config->getAddData($model));
        self::assertSame([$allowed => ['old_value' => 'previous', 'new_value' => 'next']], $config->getEditData($model, []));
        self::assertSame([$allowed => ['old_value' => 'previous', 'new_value' => '']], $config->getDeleteData($model));
        // A custom backend may have converted the submitted array to a string before model_save_after.
        $model->setField('title')->setFieldsetData(['title' => [['label' => 'sample']]]);
        $model->setValue('[{"label":"sample"}]');
        self::assertSame([], $config->getAddData($model));
        self::assertSame([], $config->getEditData($model, []));
        $model->unsetData('fieldset_data');
        $model->setPath('general/example/sibling');
        self::assertSame([], $config->getAddData($model));
        self::assertSame([], $config->getEditData($model, []));
        self::assertSame([], $config->getDeleteData($model));
        self::assertSame([], $config->getOldData($model)->getData());
    }

    public function testRevertSkipsUnknownFieldsAndPreservesScope()
    {
        $allowed = 'general/example/title';
        $policy = $this->createStub(LoggableField::class);
        $policy->method('isAllowed')->willReturnCallback(function ($path) use ($allowed) {
            return $path === $allowed;
        });
        $writer = $this->createMock(WriterInterface::class);
        $writer->expects(self::once())->method('save')->with($allowed, 'previous', 'websites', 2);
        $config = new SystemConfig(new DataObject(), $this->createStub(ValueFactory::class), $writer, $policy);
        $unknown = new DataObject(['field_name' => 'value', 'old_value' => 'sample']);
        $known = new DataObject(['field_name' => $allowed, 'old_value' => 'previous']);
        self::assertFalse($config->revertData([$known], 2, 'default'));
        self::assertFalse($config->revertData([$unknown], 2, 'website'));
        self::assertTrue($config->revertData([$unknown, $known], 2, 'website'));
    }
}
