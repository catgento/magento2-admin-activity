<?php
namespace Catgento\AdminActivity\Test\Unit\Model\Activity;

use Catgento\AdminActivity\Model\Activity;
use Catgento\AdminActivity\Model\Activity\RevertAuthorization;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Section;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

class RevertAuthorizationTest extends TestCase
{
    private function policy(array $resources, $structure = null)
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(function ($resource) use ($resources) {
            return in_array($resource, $resources, true);
        });
        return new RevertAuthorization($authorization, $structure ?: $this->createStub(Structure::class));
    }

    private function activity($action)
    {
        $activity = (new \ReflectionClass(Activity::class))->newInstanceWithoutConstructor();
        return $activity->setData('fullaction', $action);
    }

    public function testControllerAndDataProviderResourcesAgree(): void
    {
        $base = dirname(__DIR__, 4);
        $resources = [
            'admin_activity_listing' => \Catgento\AdminActivity\Controller\Adminhtml\Activity\Log::ADMIN_RESOURCE,
            'login_activity_listing' => \Catgento\AdminActivity\Controller\Adminhtml\Login\Index::ADMIN_RESOURCE
        ];
        self::assertSame('Catgento_AdminActivity::activity', $resources['admin_activity_listing']);
        self::assertSame('Catgento_AdminActivity::login_activity', $resources['login_activity_listing']);
        self::assertSame('Catgento_AdminActivity::revert',
            \Catgento\AdminActivity\Controller\Adminhtml\Activity\Revert::ADMIN_RESOURCE);
        foreach ($resources as $listing => $resource) {
            $xml = simplexml_load_file($base . '/view/adminhtml/ui_component/' . $listing . '.xml');
            $nodes = $xml->xpath(
                '/listing/dataSource/argument[@name="dataProvider"]/argument[@name="data"]'
                . '/item[@name="config"]/item[@name="aclResource"]'
            );
            self::assertCount(1, $nodes);
            self::assertSame($resource, (string)$nodes[0]);
        }
    }

    public function testBothAuditPermissionsAndTheTargetWritePermissionAreRequired(): void
    {
        $resources = ['Catgento_AdminActivity::activity', 'Catgento_AdminActivity::revert', 'Magento_Cms::block'];
        $activity = $this->activity('Cms/Block/Save');
        $class = 'Magento\Cms\Model\Block\Interceptor';
        $logs = [new DataObject(['field_name' => 'title'])];
        self::assertTrue($this->policy($resources)->isAllowed($activity, $class, $logs));
        foreach ($resources as $required) {
            self::assertFalse($this->policy(array_diff($resources, [$required]))->isAllowed($activity, $class, $logs));
        }
        $resources[] = 'Magento_Backend::admin';
        self::assertFalse($this->policy($resources)->isAllowed($activity, 'Custom\Model\Block', $logs));
        $resources[] = 'Magento_Backend::all';
        self::assertTrue($this->policy($resources)->isAllowed($activity, 'Custom\Model\Block', $logs));
    }

    public function testDesignChangesRequireTheDesignPermission(): void
    {
        $resources = ['Catgento_AdminActivity::activity', 'Catgento_AdminActivity::revert', 'Magento_Cms::save'];
        $policy = $this->policy($resources);
        $activity = $this->activity('Cms/Page/Save');
        $class = 'Magento\Cms\Model\Page';
        self::assertTrue($policy->isAllowed($activity, $class, [new DataObject(['field_name' => 'title'])]));
        $design = [new DataObject(['field_name' => 'page_layout'])];
        self::assertFalse($policy->isAllowed($activity, $class, $design));
        $resources[] = 'Magento_Cms::save_design';
        self::assertTrue($this->policy($resources)->isAllowed($activity, $class, $design));
    }

    public function testEveryConfigFieldAndAliasMustBelongToAnAllowedSection(): void
    {
        $allowedSection = $this->createStub(Section::class);
        $allowedSection->method('isAllowed')->willReturn(true);
        $otherSection = $this->createStub(Section::class);
        $otherSection->method('isAllowed')->willReturn(false);
        $structure = $this->createStub(Structure::class);
        $structure->method('getFieldPaths')->willReturn([
            'general/display/title' => ['alias/group/title'],
            'general/display/name' => ['alias/group/name', 'other/group/name']
        ]);
        $structure->method('getElement')->willReturnMap([['alias', $allowedSection], ['other', $otherSection]]);
        $policy = $this->policy(['Catgento_AdminActivity::activity', 'Catgento_AdminActivity::revert'], $structure);
        $activity = $this->activity('Adminhtml/System/Config/Save');
        $class = 'Magento\Framework\App\Config\Value\Interceptor';
        $logs = [new DataObject(['field_name' => 'general/display/title'])];
        self::assertTrue($policy->isAllowed($activity, $class, $logs));
        $logs[] = new DataObject(['field_name' => 'general/display/name']);
        self::assertFalse($policy->isAllowed($activity, $class, $logs));
        self::assertFalse($policy->isAllowed($activity, $class, [new DataObject(['field_name' => 'unknown'])]));
    }
}
