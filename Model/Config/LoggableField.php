<?php

namespace Catgento\AdminActivity\Model\Config;

use Magento\Config\Block\System\Config\Form\Field as DefaultRenderer;
use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Config\Model\Config\Backend\Serialized;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\TypePool;
use Magento\Framework\App\Config\ValueInterface;
use Magento\Framework\ObjectManager\ConfigInterface;

class LoggableField
{
    // A custom input or renderer may contain private child fields not described in system.xml.
    private const SCALAR_INPUTS = ['text', 'textarea', 'select', 'radio', 'radios', 'checkbox', 'date', 'allowspecific'];

    private $structure;
    private $typePool;
    private $objectConfig;
    private $allowed = [];

    public function __construct(Structure $structure, TypePool $typePool, ConfigInterface $objectConfig)
    {
        $this->structure = $structure;
        $this->typePool = $typePool;
        $this->objectConfig = $objectConfig;
    }

    public function hasFieldDefinitions()
    {
        return (bool)$this->structure->getFieldPaths();
    }

    /** Only retain known scalar values, checking every form field mapped to the same storage path. */
    public function isAllowed($path)
    {
        $paths = $this->structure->getFieldPaths();
        if (empty($paths[$path]) || $this->typePool->isPresent($path, TypePool::TYPE_SENSITIVE)) {
            return false;
        }
        if (!isset($this->allowed[$path])) {
            $this->allowed[$path] = $this->checkFields($paths[$path]);
        }
        return $this->allowed[$path];
    }

    private function checkFields(array $formPaths)
    {
        foreach ($formPaths as $formPath) {
            $field = $this->structure->getElement($formPath);
            if (!$field instanceof Field
                || $field->getPath() !== $formPath
                || $this->typePool->isPresent($formPath, TypePool::TYPE_SENSITIVE)
                || !in_array($field->getType(), self::SCALAR_INPUTS, true)
                || ltrim($field->getData()['frontend_model'] ?? DefaultRenderer::class, '\\') !== DefaultRenderer::class
                || !$this->isBackendAllowed($field)
            ) {
                return false;
            }
        }
        return true;
    }

    private function isBackendAllowed(Field $field)
    {
        $backend = $field->getData()['backend_model'] ?? '';
        if (!$backend) {
            return true;
        }

        // Resolve preferences and virtual types without constructing third-party backend models during upgrades.
        try {
            $type = $this->objectConfig->getInstanceType($this->objectConfig->getPreference($backend));
            return is_a($type, ValueInterface::class, true)
                && !is_a($type, Encrypted::class, true)
                && !is_a($type, Serialized::class, true);
        } catch (\LogicException $exception) {
            return false;
        }
    }
}
