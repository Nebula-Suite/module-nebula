<?php

declare(strict_types=1);

namespace Nebula\Core\Api\V1;

/**
 * Narrows or replaces the page entries of the Cmd-K command palette for one admin.
 *
 * Runs after the ACL pass, so a filter can only remove or replace what the role may already open;
 * it never needs to restate permissions. Bind filters into the `itemFilters` argument of
 * `Nebula\Core\ViewModel\CommandPalette` via di.xml. Filters run in the alphabetical order of their
 * argument keys, each one receiving the previous one's result.
 */
interface PaletteItemFilterInterface
{
    /**
     * @param array<int, array{label: string, path: string, url: string}> $items
     * @param int $adminUserId id of the logged in admin, 0 when there is none
     * @return array<int, array{label: string, path: string, url: string}>
     */
    public function filter(array $items, int $adminUserId): array;
}
