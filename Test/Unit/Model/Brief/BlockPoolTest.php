<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Brief;

use Magento\Framework\AuthorizationInterface;
use Nebula\Core\Api\V1\BriefBlockProviderInterface;
use Nebula\Core\Api\V1\BriefScopeInterface;
use Nebula\Core\Model\Brief\BlockPool;
use Nebula\Core\Model\Brief\Preset;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class BlockPoolTest extends TestCase
{
    /**
     * @param string $id
     * @param int $order
     * @param string|null $acl
     * @param array<int, array<string, string>>|\Throwable $rows
     * @return BriefBlockProviderInterface
     */
    private function provider(string $id, int $order, ?string $acl, array|\Throwable $rows): BriefBlockProviderInterface
    {
        $provider = $this->createStub(BriefBlockProviderInterface::class);
        $provider->method('getId')->willReturn($id);
        $provider->method('getTitle')->willReturn(strtoupper($id));
        $provider->method('getSortOrder')->willReturn($order);
        $provider->method('getAclResource')->willReturn($acl);
        if ($rows instanceof \Throwable) {
            $provider->method('getRows')->willThrowException($rows);
        } else {
            $provider->method('getRows')->willReturn($rows);
        }

        return $provider;
    }

    /**
     * @param string[] $denied
     * @param array<string, BriefBlockProviderInterface> $providers
     * @param LoggerInterface|null $logger
     * @return BlockPool
     */
    private function pool(array $denied, array $providers, ?LoggerInterface $logger = null): BlockPool
    {
        $auth = $this->createStub(AuthorizationInterface::class);
        $auth->method('isAllowed')->willReturnCallback(
            static fn (?string $resource): bool => !in_array($resource, $denied, true)
        );

        return new BlockPool($auth, $logger ?? $this->createStub(LoggerInterface::class), $providers);
    }

    public function testBlocksComeBackInSortOrder(): void
    {
        $row = [['label' => 'x']];
        $pool = $this->pool([], [
            'b' => $this->provider('b', 20, null, $row),
            'a' => $this->provider('a', 10, null, $row),
        ]);

        $ids = array_column($pool->getBlocks($this->createStub(BriefScopeInterface::class)), 'id');

        $this->assertSame(['a', 'b'], $ids);
    }

    public function testBlockWithoutAclIsNeverAsked(): void
    {
        $denied = $this->createMock(BriefBlockProviderInterface::class);
        $denied->method('getAclResource')->willReturn('Magento_Sales::actions_view');
        $denied->expects($this->never())->method('getRows');
        $pool = $this->pool(['Magento_Sales::actions_view'], ['sales' => $denied]);

        $this->assertSame([], $pool->getBlocks($this->createStub(BriefScopeInterface::class)));
    }

    public function testEmptyBlockIsLeftOut(): void
    {
        $pool = $this->pool([], ['a' => $this->provider('a', 1, null, [])]);

        $this->assertSame([], $pool->getBlocks($this->createStub(BriefScopeInterface::class)));
    }

    public function testThrowingProviderIsLoggedAndSkipped(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');
        $pool = $this->pool([], [
            'bad' => $this->provider('bad', 1, null, new \RuntimeException('boom')),
            'ok' => $this->provider('ok', 2, null, [['label' => 'x']]),
        ], $logger);

        $ids = array_column($pool->getBlocks($this->createStub(BriefScopeInterface::class)), 'id');

        $this->assertSame(['ok'], $ids);
    }

    public function testPresetHidesAndReordersButKeepsUnnamedBlocks(): void
    {
        $row = [['label' => 'x']];
        $hidden = $this->createMock(BriefBlockProviderInterface::class);
        $hidden->method('getId')->willReturn('hidden');
        $hidden->expects($this->never())->method('getRows');
        $pool = $this->pool([], [
            'a' => $this->provider('a', 10, null, $row),
            'b' => $this->provider('b', 20, null, $row),
            'third_party' => $this->provider('third_party', 15, null, $row),
            'hidden' => $hidden,
        ]);
        $preset = new Preset('p', 'P', ['b' => 5], ['hidden']);

        $ids = array_column($pool->getBlocks($this->createStub(BriefScopeInterface::class), $preset), 'id');

        $this->assertSame(['b', 'a', 'third_party'], $ids);
    }

    public function testAllowedIdsFollowAcl(): void
    {
        $pool = $this->pool(['Magento_Sales::sales_order'], [
            'a' => $this->provider('a', 1, 'Magento_Sales::sales_order', []),
            'b' => $this->provider('b', 2, null, []),
        ]);

        $this->assertSame(['a', 'b'], $pool->getKnownIds());
        $this->assertSame(['b'], $pool->getAllowedIds());
    }
}
