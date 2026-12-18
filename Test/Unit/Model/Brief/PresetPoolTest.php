<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Brief;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\DataObject;
use Nebula\Core\Model\Brief\PresetPool;
use PHPUnit\Framework\TestCase;

class PresetPoolTest extends TestCase
{
    private const KNOWN = ['headline', 'orders', 'low_stock', 'reviews', 'store_health'];

    private const PRESETS = [
        'merchant' => ['label' => 'Merchant'],
        'sales' => [
            'label' => 'Sales',
            'positions' => ['reviews' => 10],
            'hidden' => ['low_stock' => 'low_stock', 'store_health' => 'store_health'],
        ],
        'technical' => [
            'label' => 'Technical',
            'hidden' => ['headline' => 'headline', 'orders' => 'orders', 'low_stock' => 'low_stock', 'reviews' => 'reviews'],
        ],
    ];

    private ?DataObject $user = null;

    /**
     * @param array<string, mixed>|null $extra
     * @return PresetPool
     */
    private function pool(?array $extra = null): PresetPool
    {
        $this->user = new class ($extra) extends DataObject {
            public int $saves = 0;

            /** @param array<string, mixed>|null $extra */
            public function __construct(private ?array $extra)
            {
                parent::__construct();
            }

            /** @return array<string, mixed>|null */
            public function getExtra(): ?array
            {
                return $this->extra;
            }

            /** @param array<string, mixed> $extra */
            public function setExtra(array $extra): void
            {
                $this->extra = $extra;
            }

            /** @param array<string, mixed> $extra */
            public function saveExtra(array $extra): void
            {
                $this->saves++;
            }
        };
        $session = new class ($this->user) extends Session {
            public function __construct(private ?DataObject $user)
            {
            }

            public function getUser(): ?DataObject
            {
                return $this->user;
            }
        };

        return new PresetPool($session, self::PRESETS);
    }

    public function testFullAdminGetsTheFirstPreset(): void
    {
        $this->assertSame('merchant', $this->pool()->resolve(self::KNOWN, self::KNOWN)->getId());
    }

    public function testNarrowRoleGetsThePresetItCoversBest(): void
    {
        $allowed = ['headline', 'orders', 'reviews'];

        $this->assertSame('sales', $this->pool()->resolve(self::KNOWN, $allowed)->getId());
        $this->assertSame('technical', $this->pool()->resolve(self::KNOWN, ['store_health'])->getId());
    }

    public function testPresetShowingNothingIsNoOption(): void
    {
        $ids = array_keys($this->pool()->getOptions(['low_stock']));

        $this->assertSame(['merchant'], $ids);
    }

    public function testRequestedPresetIsRememberedOnlyWhenAllowed(): void
    {
        $pool = $this->pool(['other' => 1]);

        $this->assertSame('technical', $pool->resolve(self::KNOWN, self::KNOWN, 'technical', true)->getId());
        $this->assertSame(['other' => 1, PresetPool::EXTRA_KEY => 'technical'], $this->user->getExtra());
        $this->assertSame(1, $this->user->saves);
        $this->assertSame('technical', $this->pool($this->user->getExtra())->resolve(self::KNOWN, self::KNOWN)->getId());
    }

    public function testRequestWithoutFormKeyIsNotStored(): void
    {
        $pool = $this->pool();

        $this->assertSame('sales', $pool->resolve(self::KNOWN, self::KNOWN, 'sales', false)->getId());
        $this->assertSame(0, $this->user->saves);
    }

    public function testUnknownOrUnusablePresetFallsBack(): void
    {
        $pool = $this->pool([PresetPool::EXTRA_KEY => 'technical']);

        $this->assertSame('sales', $pool->resolve(self::KNOWN, ['orders'], 'nope', true)->getId());
        $this->assertSame(0, $this->user->saves);
    }

    public function testNoPresetsShowsEverything(): void
    {
        $session = $this->createStub(Session::class);
        $preset = (new PresetPool($session))->resolve(self::KNOWN, self::KNOWN);

        $this->assertTrue($preset->shows('anything'));
    }
}
