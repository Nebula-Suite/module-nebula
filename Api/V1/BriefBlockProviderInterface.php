<?php

declare(strict_types=1);

namespace Nebula\Core\Api\V1;

/**
 * Supplies one block of the Morning Brief, the first tab of the Nebula dashboard.
 * A block is a titled list of rows, each with a number or text and an optional
 * action. Bind providers into `Nebula\Core\Model\Brief\BlockPool` through its
 * `providers` argument in di.xml, keyed by block id.
 *
 * Row shape (all keys optional except `label`):
 *  - label  string, what the row is
 *  - value  string, the figure or short text, already formatted for display
 *  - detail string, one quiet line under or beside the row
 *  - status 'ok'|'warn'|'err'|'info', renders a status chip; any other value renders none
 *  - url    string, where the row links to
 *  - action array{label: string, url: string}, one call to action for the row
 *  - trend  list<int|float>, one value per day of the period, oldest first; drawn as a
 *           small bar chart beside the row when it has two or more values and one above 0
 *
 * Frozen for V1: no method is added or changed here. A change goes to a V2 interface.
 *
 * @api
 */
interface BriefBlockProviderInterface
{
    /**
     * @return string stable machine id, lower case with underscores
     */
    public function getId(): string;

    /**
     * @return string block heading, already translated
     */
    public function getTitle(): string;

    /**
     * @return string|null ACL resource the viewer needs; null means any admin
     */
    public function getAclResource(): ?string;

    /**
     * @return int default order on the tab, lower comes first
     */
    public function getSortOrder(): int;

    /**
     * Rows for this block. Return [] when there is nothing to show; an empty block is
     * left out of the page. Must not throw for missing optional modules;
     * BlockPool still catches and logs a throw, and leaves the block out.
     *
     * @param BriefScopeInterface $scope
     * @return array<int, array{
     *     label: string,
     *     value?: string,
     *     detail?: string,
     *     status?: 'ok'|'warn'|'err'|'info',
     *     url?: string,
     *     action?: array{label: string, url: string},
     *     trend?: list<int|float>
     * }>
     */
    public function getRows(BriefScopeInterface $scope): array;
}
