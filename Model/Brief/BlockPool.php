<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Brief;

use Magento\Framework\AuthorizationInterface;
use Nebula\Core\Api\V1\BriefBlockProviderInterface;
use Nebula\Core\Api\V1\BriefScopeInterface;
use Psr\Log\LoggerInterface;

/**
 * Collects the Morning Brief blocks the current admin may see. A provider the admin has
 * no ACL for is never asked, and a provider that throws is logged and skipped, so one
 * bad source cannot take the whole tab down. A role preset may hide blocks and reorder them.
 */
class BlockPool
{
    /**
     * @param array<string, BriefBlockProviderInterface> $providers keyed by block id
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly LoggerInterface $logger,
        private readonly array $providers = []
    ) {
    }

    /**
     * @return string[] every registered block id
     */
    public function getKnownIds(): array
    {
        return array_map(
            static fn (BriefBlockProviderInterface $provider): string => $provider->getId(),
            $this->providers()
        );
    }

    /**
     * @return string[] ids of the blocks the current admin may see
     */
    public function getAllowedIds(): array
    {
        return array_map(
            static fn (BriefBlockProviderInterface $provider): string => $provider->getId(),
            $this->allowed()
        );
    }

    /**
     * @param BriefScopeInterface $scope
     * @param Preset|null $preset hides and orders blocks; null keeps every block in sort order
     * @return array<int, array{id: string, title: string, rows: array<int, array<string, mixed>>}>
     *         blocks with at least one row, in order
     */
    public function getBlocks(BriefScopeInterface $scope, ?Preset $preset = null): array
    {
        $allowed = $this->allowed();
        if ($preset !== null) {
            $allowed = array_values(array_filter(
                $allowed,
                static fn (BriefBlockProviderInterface $provider): bool => $preset->shows($provider->getId())
            ));
        }
        $position = static fn (BriefBlockProviderInterface $provider): int => $preset
            ? $preset->position($provider->getId(), $provider->getSortOrder())
            : $provider->getSortOrder();
        usort(
            $allowed,
            static fn (BriefBlockProviderInterface $a, BriefBlockProviderInterface $b): int
                => $position($a) <=> $position($b)
        );

        $blocks = [];
        foreach ($allowed as $provider) {
            try {
                $rows = $provider->getRows($scope);
            } catch (\Throwable $e) {
                $this->logger->warning('Morning Brief block failed', [
                    'block' => $provider->getId(),
                    'exception' => $e,
                ]);
                continue;
            }
            if ($rows !== []) {
                $blocks[] = ['id' => $provider->getId(), 'title' => $provider->getTitle(), 'rows' => $rows];
            }
        }

        return $blocks;
    }

    /**
     * @return BriefBlockProviderInterface[]
     */
    private function providers(): array
    {
        return array_values(array_filter(
            $this->providers,
            static fn ($provider): bool => $provider instanceof BriefBlockProviderInterface
        ));
    }

    /**
     * @return BriefBlockProviderInterface[] providers the current admin has the ACL for
     */
    private function allowed(): array
    {
        return array_values(array_filter(
            $this->providers(),
            fn (BriefBlockProviderInterface $provider): bool => $provider->getAclResource() === null
                || $this->authorization->isAllowed($provider->getAclResource())
        ));
    }
}
