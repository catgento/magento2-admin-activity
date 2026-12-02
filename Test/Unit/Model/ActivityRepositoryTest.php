<?php
namespace Catgento\AdminActivity\Test\Unit\Model;

use Catgento\AdminActivity\Model\Activity;
use Catgento\AdminActivity\Model\Activity\RevertAuthorization;
use Catgento\AdminActivity\Model\Activity\SystemConfig;
use Catgento\AdminActivity\Model\ActivityRepository;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

class ActivityRepositoryTest extends TestCase
{
    public function testOnlyConfigChangesWithANativeRowIdCanBeRestored(): void
    {
        $repository = $this->getMockBuilder(ActivityRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getActivityDetail', 'getActivityLog'])
            ->getMock();
        $authorization = $this->createStub(RevertAuthorization::class);
        $authorization->method('isAllowed')->willReturn(true);
        $property = new \ReflectionProperty(ActivityRepository::class, 'revertAuthorization');
        $property->setValue($repository, $authorization);
        $detail = new DataObject(['model_class' => 'Magento\Framework\App\Config\Value\Interceptor']);
        $repository->expects(self::exactly(4))->method('getActivityDetail')->willReturn($detail);
        $changes = [new DataObject(['field_name' => 'general/store_information/name'])];
        $repository->method('getActivityLog')->willReturn($changes);
        $writer = $this->createMock(SystemConfig::class);
        $writer->expects(self::once())->method('revertData')->with($changes, 2, 'stores')->willReturn(true);
        $repository->systemConfig = $writer;
        $activity = (new \ReflectionClass(Activity::class))->newInstanceWithoutConstructor();
        $activity->setData(['fullaction' => 'Adminhtml/System/Config/Save', 'store_id' => 2, 'scope' => 'stores']);
        foreach (['general', 0, null] as $legacyId) {
            $detail->setItemId($legacyId);
            self::assertFalse($repository->revertActivity($activity));
        }
        $detail->setItemId('42');
        self::assertTrue($repository->revertActivity($activity));
    }
}
