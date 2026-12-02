<?php

namespace Catgento\AdminActivity\Test\Unit\Block\Adminhtml;

use Catgento\AdminActivity\Api\ActivityRepositoryInterface;
use Catgento\AdminActivity\Block\Adminhtml\ActivityLogListing;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\TemplateEngine\Php;
use PHPUnit\Framework\TestCase;

class ActivityLogTemplateTest extends TestCase
{
    public function testAuditValuesAreRenderedAsText()
    {
        $block = $this->createStub(ActivityLogListing::class);
        $block->activityRepository = $this->createStub(ActivityRepositoryInterface::class);
        $block->activityRepository->method('isFieldProtected')->willReturn(false);
        $block->method('escapeHtml')->willReturnCallback([new Escaper(), 'escapeHtml']);
        $block->method('getAdminDetails')->willReturn([
            'username' => '<audit-user>',
            'name' => '<audit-name>',
            'module' => '<audit-module>',
            'fullaction' => '<audit-action>',
            'browser' => '<strong>Browser:</strong> Example<br/>Desktop',
            'date' => '<audit-date>'
        ]);
        $block->method('getLogListing')->willReturn([[
            'field_name' => '<audit-field>',
            'old_value' => '<audit-old>',
            'new_value' => '<audit-new>'
        ]]);
        $engine = new Php($this->createStub(ObjectManagerInterface::class));
        $html = $engine->render($block, dirname(__DIR__, 4) . '/view/adminhtml/templates/log_listing.phtml');

        foreach (['user', 'name', 'module', 'action', 'date', 'field', 'old', 'new'] as $value) {
            self::assertStringContainsString('&lt;audit-' . $value . '&gt;', $html);
            self::assertStringNotContainsString('<audit-' . $value . '>', $html);
        }
        self::assertStringContainsString('<strong>Browser:</strong> Example', $html);
    }
}
