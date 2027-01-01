<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\ViewModel;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Core\Api\V1\BriefScopeInterface;
use Nebula\Core\Model\Brief\BlockPool;
use Nebula\Core\Model\Brief\Headline;
use Nebula\Core\Model\Brief\Preset;
use Nebula\Core\Model\Brief\PresetPool;
use Nebula\Core\Model\Brief\ScopeFactory;
use Nebula\Core\ViewModel\Brief;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BriefTest extends TestCase
{
    /**
     * @return Brief getTrendBars reads no dependency, so none are built
     */
    private function brief(): Brief
    {
        return (new \ReflectionClass(Brief::class))->newInstanceWithoutConstructor();
    }

    public function testTrendBarsScaleToThePeakAndKeepASliverForZero(): void
    {
        $bars = $this->brief()->getTrendBars([0, 2, 4, 1]);

        self::assertCount(4, $bars);
        self::assertSame(1.5, $bars[0]['height']);
        self::assertEqualsWithDelta(16.0, $bars[1]['height'], 0.001);
        self::assertEqualsWithDelta(Brief::TREND_HEIGHT, $bars[2]['height'], 0.001);
        self::assertEqualsWithDelta(0.0, $bars[2]['y'], 0.001);
        self::assertEqualsWithDelta(3.75, $bars[0]['x'], 0.001);
        self::assertEqualsWithDelta(17.5, $bars[0]['width'], 0.001);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function noChartProvider(): array
    {
        return [
            'missing' => [null],
            'not a list' => ['1,2,3'],
            'one value' => [[5]],
            'all zero' => [[0, 0, 0]],
            'negative only' => [[-1, -2]],
        ];
    }

    /**
     * @param mixed $trend
     */
    #[DataProvider('noChartProvider')]
    public function testTrendBarsDrawNothingWithoutTwoValuesAndOneAboveZero(mixed $trend): void
    {
        self::assertSame([], $this->brief()->getTrendBars($trend));
    }

    public function testAdminWithoutTheSalesRightGetsNoRevenueInHeadlineOrKpis(): void
    {
        $scope = $this->createMock(BriefScopeInterface::class);
        $scope->method('getStoreIds')->willReturn([1]);
        $scope->method('getPeriodDays')->willReturn(30);
        $scope->method('getPeriodEnd')->willReturn(new \DateTimeImmutable('2026-12-17 08:00:00'));
        $scopeFactory = $this->createMock(ScopeFactory::class);
        $scopeFactory->method('create')->willReturn($scope);

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn ($resource): bool => $resource !== 'Magento_Sales::sales'
        );
        $blockPool = $this->createMock(BlockPool::class);
        $blockPool->method('getAllowedIds')->willReturn([]);
        $blockPool->method('getKnownIds')->willReturn([]);
        $blockPool->method('getBlocks')->willReturn([]);
        $preset = $this->createMock(Preset::class);
        $preset->method('shows')->willReturn(true);
        $preset->method('getId')->willReturn('owner');
        $presetPool = $this->createMock(PresetPool::class);
        $presetPool->method('resolve')->willReturn($preset);
        $formKeyValidator = $this->createMock(FormKeyValidator::class);
        $formKeyValidator->method('validate')->willReturn(false);
        $headline = $this->createMock(Headline::class);
        $headline->expects(self::never())->method('getFigures');
        $formKey = $this->createMock(FormKey::class);
        $formKey->method('getFormKey')->willReturn('key');
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn(false);
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->method('serialize')->willReturn('{}');

        $brief = new Brief(
            $blockPool,
            $presetPool,
            $authorization,
            $formKeyValidator,
            $scopeFactory,
            $headline,
            $this->createMock(RequestInterface::class),
            $this->createMock(StoreManagerInterface::class),
            $this->createMock(PriceCurrencyInterface::class),
            $this->createMock(AuthSession::class),
            $formKey,
            $cache,
            $serializer,
            $this->createMock(\Psr\Log\LoggerInterface::class)
        );

        self::assertSame('', $brief->getHeadline());
        self::assertSame([], $brief->getKpis());
    }
}
